<?php
declare(strict_types=1);

// Module 3: Appointment Management (Tables 17–19, Figures 22, 31 and 53).
// Booking checks the clinic's hours, the veterinarian's free time and the pet's other bookings inside one
// transaction, so two people cannot take the same slot. Owners are emailed on booking and on significant changes.

const APPT_ACTIVE = ['pending', 'confirmed'];
const APPT_TRANSITIONS = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['completed', 'cancelled', 'no-show'],
];
const APPT_STATUS_LABELS = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no-show' => 'No-show'];

function appt_status_id(string $name): int
{
    $id = q_value('SELECT status_id FROM appointment_status WHERE status_name = ?', [$name]);
    if (!$id) {
        throw new InvalidArgumentException("Unknown appointment status $name");
    }
    return (int) $id;
}

/** "09:30" or "09:30:00" → minutes after midnight. */
function tmin(string $t): int
{
    [$h, $m] = array_map('intval', explode(':', $t));
    return $h * 60 + $m;
}

function min_to_time(int $m): string
{
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

function clinic_hours(): array
{
    $days = array_values(array_filter(array_map('intval', explode(',', setting('open_days', '1,2,3,4,5,6'))), fn($d) => $d >= 1 && $d <= 7));
    $open = tmin(setting('opening_time', '08:00'));
    $close = tmin(setting('closing_time', '17:00'));
    // Each day uses the usual hours unless it has its own (hours_N = "08:00-19:00"; Saturdays run longer).
    $byDay = [];
    foreach (range(1, 7) as $n) {
        $own = day_hours_setting($n);
        $byDay[$n] = $own ?? ['open' => $open, 'close' => $close];
    }
    return [
        'open' => $open,
        'close' => $close,
        'days' => $days,
        'by_day' => $byDay,
        'slot' => max(5, (int) setting('appointment_duration', '30')),
    ];
}

/** A day's own hours from hours_N, in minutes, or null when the day uses the usual hours. */
function day_hours_setting(int $n): ?array
{
    if (!preg_match('/^(\d{2}:\d{2})-(\d{2}:\d{2})$/', setting("hours_$n"), $m)) {
        return null;
    }
    return ['open' => tmin($m[1]), 'close' => tmin($m[2])];
}

/** Opening and closing minute on a date, or null if the clinic is closed that day. */
function hours_on(string $date): ?array
{
    $h = clinic_hours();
    $dow = (int) date('N', strtotime($date));
    return in_array($dow, $h['days'], true) ? $h['by_day'][$dow] : null;
}

/** The week's open hours in words, days with the same hours grouped: "Mon–Fri 9 AM–6 PM · Sat 8 AM–7 PM".
 *  Closed days are left out of the words; they stay closed for booking. */
function hours_summary(): string
{
    $h = clinic_hours();
    $label = fn(int $n) => substr(WEEKDAYS[$n], 0, 3);
    $time = fn(int $m) => date($m % 60 ? 'g:i A' : 'g A', strtotime(min_to_time($m)));
    $groups = [];
    foreach (range(1, 7) as $n) {
        $text = in_array($n, $h['days'], true)
            ? $time($h['by_day'][$n]['open']) . '–' . $time($h['by_day'][$n]['close'])
            : 'closed';
        $last = array_key_last($groups);
        if ($last !== null && $groups[$last]['text'] === $text && $groups[$last]['to'] === $n - 1) {
            $groups[$last]['to'] = $n;
        } else {
            $groups[] = ['from' => $n, 'to' => $n, 'text' => $text];
        }
    }
    $open = array_filter($groups, fn($g) => $g['text'] !== 'closed');
    return implode(' · ', array_map(fn($g) => $label($g['from']) . ($g['to'] > $g['from'] ? '–' . $label($g['to']) : '') . ' ' . $g['text'], $open));
}

/** How long a visit with these services takes: the services' total, at least one slot. */
function services_length(array $serviceIds): int
{
    $slot = clinic_hours()['slot'];
    if (!$serviceIds) {
        return $slot;
    }
    $sum = (int) q_value('SELECT COALESCE(SUM(duration), 0) FROM services WHERE service_id IN (' . implode(',', array_fill(0, count($serviceIds), '?')) . ')', array_values($serviceIds));
    return max($slot, $sum);
}

/**
 * Pending and confirmed appointments on a date, with start minute and length.
 * A new time the clinic proposed also holds its slot until the owner answers, so both times count.
 */
function day_bookings(string $date, ?int $excludeId = null): array
{
    $slot = clinic_hours()['slot'];
    $rows = [];
    foreach (['a.appointment_date' => 'a.appointment_time', 'a.proposed_date' => 'a.proposed_time'] as $dateCol => $timeCol) {
        $rows = array_merge($rows, q_all("SELECT a.appointment_id, $timeCol AS appointment_time, a.veterinarian_id, a.pet_id, p.pet_name, COALESCE(SUM(s.duration), 0) AS len
                   FROM appointments a
                   JOIN appointment_status st ON st.status_id = a.status_id
                   JOIN pets p ON p.pet_id = a.pet_id
                   LEFT JOIN appointment_services x ON x.appointment_id = a.appointment_id
                   LEFT JOIN services s ON s.service_id = x.service_id
                   WHERE $dateCol = ? AND st.status_name IN ('pending', 'confirmed') AND a.appointment_id <> ?
                   GROUP BY a.appointment_id", [$date, $excludeId ?? 0]));
    }
    foreach ($rows as &$r) {
        $r['start'] = tmin($r['appointment_time']);
        $r['end'] = $r['start'] + max($slot, (int) $r['len']);
    }
    return $rows;
}

/**
 * Why this time cannot be booked, in plain words, or null if it can.
 * With no veterinarian chosen, the time is free while at least one active veterinarian is free.
 * $bookings and $vets (active veterinarians' ids) can be passed in when checking many times on one day.
 */
function slot_problem(string $date, int $start, int $length, ?int $vetId, ?int $petId, ?int $excludeId = null, ?array $bookings = null, bool $allowPast = false, ?array $vets = null): ?string
{
    $h = clinic_hours();
    $dow = (int) date('N', strtotime($date));
    if (!in_array($dow, $h['days'], true)) {
        return 'The clinic is closed on ' . date('l', strtotime($date)) . 's. Choose another day.';
    }
    $now = (int) date('G') * 60 + (int) date('i');
    if (!$allowPast && ($date < date('Y-m-d') || ($date === date('Y-m-d') && $start <= $now))) {
        return 'This time has already passed. Choose a later time.';
    }
    $day = $h['by_day'][$dow];
    if ($start < $day['open'] || $start + $length > $day['close']) {
        return sprintf('On %ss the clinic is open from %s to %s, and this visit takes %d minutes. Choose a time that ends by %s.',
            date('l', strtotime($date)), fmt_time(min_to_time($day['open'])), fmt_time(min_to_time($day['close'])), $length, fmt_time(min_to_time($day['close'])));
    }
    $bookings ??= day_bookings($date, $excludeId);
    $overlaps = array_filter($bookings, fn($b) => $b['start'] < $start + $length && $start < $b['end']);
    foreach ($overlaps as $b) {
        if ($petId && (int) $b['pet_id'] === $petId) {
            return "{$b['pet_name']} already has an appointment at " . fmt_time($b['appointment_time']) . ' that day.';
        }
    }
    $vets ??= active_vet_ids();
    if (!$vets) {
        return 'There is no active veterinarian to see this pet. Ask the administrator to add one.';
    }
    if ($vetId) {
        foreach ($overlaps as $b) {
            if ((int) $b['veterinarian_id'] === $vetId) {
                return 'The veterinarian already has an appointment from ' . fmt_time(min_to_time($b['start'])) . ' to ' . fmt_time(min_to_time($b['end'])) . '. Choose another time or veterinarian.';
            }
        }
    } else {
        // Unassigned requests also need a veterinarian, so count every overlapping booking.
        $busy = count($overlaps);
        if ($busy >= count($vets)) {
            return 'Every veterinarian is booked at this time. Choose another time.';
        }
    }
    return null;
}

/** @return int[] */
function active_vet_ids(): array
{
    return array_map('intval', array_column(veterinarians(), 'user_id'));
}

/** Start times ("09:30") that can still be booked on a date for a visit of this length. */
function available_slots(string $date, int $length, ?int $vetId = null, ?int $petId = null, ?int $excludeId = null): array
{
    if (!valid_date($date)) {
        return [];
    }
    $day = hours_on($date);
    if ($day === null) {
        return [];
    }
    $step = clinic_hours()['slot'];
    $bookings = day_bookings($date, $excludeId);
    $vets = active_vet_ids();
    $out = [];
    for ($m = $day['open']; $m + $length <= $day['close']; $m += $step) {
        if (slot_problem($date, $m, $length, $vetId, $petId, $excludeId, $bookings, false, $vets) === null) {
            $out[] = min_to_time($m);
        }
    }
    return $out;
}

/** Service ids from services[]: active services only, at least one. */
function parse_appointment_services(array $input): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($input['services'] ?? [])))));
    if (!$ids) {
        throw new UserError('Please fix the highlighted fields.', ['services' => 'Choose at least one service.']);
    }
    $found = array_map('intval', array_column(q_all("SELECT service_id FROM services WHERE status = 'active' AND service_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'service_id'));
    if (count($found) !== count($ids)) {
        throw new UserError('Please fix the highlighted fields.', ['services' => 'One of the chosen services is no longer offered. Choose again.']);
    }
    return $ids;
}

/**
 * Validate and save a booking (new or rescheduled). $actor decides what may be chosen:
 * staff choose owner, veterinarian and status; owners book for their own pets and their request starts as pending.
 */
function save_appointment(array $input, array $actor, ?int $id = null): int
{
    $isOwner = $actor['role'] === ROLE_OWNER;
    $rules = [
        'pet_id' => ['pet', 'required|exists:pets.pet_id'],
        'appointment_date' => ['date', 'required|date|not_past'],
        'appointment_time' => ['time', 'required|time'],
        'veterinarian_id' => ['veterinarian', 'exists:users.user_id,role=veterinarian'],
        'notes' => ['notes', 'max:2000'],
    ];
    if ($isOwner) {
        // the owner may name a veterinarian they would like. It is a preference only:
        // it does not narrow the times offered, and the clinic can assign someone else.
        $rules['preferred_vet_id'] = ['preferred veterinarian', 'exists:users.user_id,role=veterinarian,status=active'];
        unset($rules['veterinarian_id']);
    } else {
        $rules = ['owner_id' => ['owner', 'required|exists:users.user_id,role=owner']] + $rules;
        if ($id === null) {
            $rules['status'] = ['status', 'required|in:pending,confirmed'];
        }
    }
    $errors = [];
    try {
        $v = validate($input, $rules);
    } catch (UserError $e) {
        $errors = $e->fieldErrors;
        $v = null;
    }
    try {
        $services = parse_appointment_services($input);
    } catch (UserError $e) {
        $errors += $e->fieldErrors;
        $services = [];
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }

    $ownerId = $isOwner ? (int) $actor['user_id'] : (int) $v['owner_id'];
    $pet = q_row('SELECT pet_id, owner_id, pet_name FROM pets WHERE pet_id = ?', [(int) $v['pet_id']]);
    if ((int) $pet['owner_id'] !== $ownerId) {
        throw new UserError('Please fix the highlighted fields.', ['pet_id' => $isOwner ? 'Choose one of your own pets.' : 'This pet belongs to another owner. Choose the owner first, then their pet.']);
    }

    $existing = null;
    if ($id !== null) {
        $existing = find_appointment($id);
        if (!in_array($existing['status_name'], APPT_ACTIVE, true)) {
            throw new UserError('Only pending or confirmed appointments can be changed.');
        }
        if ($isOwner && (int) $existing['owner_id'] !== (int) $actor['user_id']) {
            abort(404, 'That appointment was not found.');
        }
    }
    $status = $existing ? $existing['status_name'] : ($isOwner ? 'pending' : $v['status']);
    // Owners never assign a veterinarian: a new request has none, and a change keeps the clinic's choice.
    $vetId = $isOwner
        ? ($existing && $existing['veterinarian_id'] !== null ? (int) $existing['veterinarian_id'] : null)
        : ($v['veterinarian_id'] !== null ? (int) $v['veterinarian_id'] : null);
    if ($status === 'confirmed' && $vetId === null) {
        throw new UserError('Please fix the highlighted fields.', ['veterinarian_id' => 'Choose the veterinarian for a confirmed appointment.']);
    }

    $date = $v['appointment_date'];
    $start = tmin($v['appointment_time']);
    $length = services_length($services);
    // when the clinic moves an appointment, the new time is proposed to the owner.
    // The current time stands until the owner approves it in the portal.
    $propose = $existing !== null && !$isOwner && ($existing['appointment_date'] !== $date || tmin($existing['appointment_time']) !== $start);

    $newId = transaction(function () use ($id, $date, $start, $length, $vetId, $pet, $ownerId, $status, $services, $v, $actor, $isOwner, $existing, $propose) {
        // One booking at a time: lock the veterinarians so two people cannot take the same slot.
        q("SELECT user_id FROM users WHERE role = 'veterinarian' FOR UPDATE");
        $problem = slot_problem($date, $start, $length, $vetId, (int) $pet['pet_id'], $id);
        if ($problem !== null) {
            throw new UserError('Please fix the highlighted fields.', ['appointment_time' => $problem]);
        }
        $data = [
            'pet_id' => (int) $pet['pet_id'], 'owner_id' => $ownerId, 'veterinarian_id' => $vetId,
            'appointment_date' => $date, 'appointment_time' => min_to_time($start) . ':00', 'notes' => $v['notes'],
        ];
        if ($propose) {
            // The other changes (veterinarian, services, notes) apply now, so they must also fit the current time.
            $now = slot_problem($existing['appointment_date'], tmin($existing['appointment_time']), $length, $vetId, (int) $pet['pet_id'], $id, null, true);
            if ($now !== null) {
                throw new UserError('Please fix the highlighted fields.', ['veterinarian_id' => 'Until the owner approves the new time, the appointment stays at '
                    . fmt_time($existing['appointment_time']) . ' on ' . fmt_date($existing['appointment_date']) . ', and the changes do not fit there: ' . $now]);
            }
            unset($data['appointment_date'], $data['appointment_time']);
            $data += ['proposed_date' => $date, 'proposed_time' => min_to_time($start) . ':00', 'proposed_at' => date('Y-m-d H:i:s')];
        }
        if ($id === null) {
            $data['preferred_vet_id'] = $isOwner && $v['preferred_vet_id'] !== null ? (int) $v['preferred_vet_id'] : null;
            $id = insert('appointments', $data + ['status_id' => appt_status_id($status), 'created_by' => (int) $actor['user_id']]);
        } else {
            update('appointments', $data, 'appointment_id = ?', [$id]);
            q('DELETE FROM appointment_services WHERE appointment_id = ?', [$id]);
        }
        foreach ($services as $sid) {
            insert('appointment_services', ['appointment_id' => $id, 'service_id' => $sid]);
        }
        return $id;
    });

    if ($existing === null) {
        notify_appointment($newId, $status === 'confirmed' ? 'confirmed' : 'requested');
    } elseif ($propose) {
        notify_appointment($newId, 'proposed');
    }
    return $newId;
}

/**
 * The owner answers a new time the clinic proposed. Approved: the appointment moves and the owner
 * gets the usual "moved" email. Declined: the original time stands. Either way the answer is noted on the appointment.
 */
function answer_proposed_time(int $id, bool $approve, array $owner): string
{
    $a = find_appointment($id);
    if ((int) $a['owner_id'] !== (int) $owner['user_id']) {
        abort(404, 'That appointment was not found.');
    }
    if ($a['proposed_date'] === null || !in_array($a['status_name'], APPT_ACTIVE, true)) {
        throw new UserError('There is no new time waiting for your answer on this appointment.');
    }
    $newWhen = fmt_date($a['proposed_date']) . ' at ' . fmt_time($a['proposed_time']);
    $clear = ['proposed_date' => null, 'proposed_time' => null, 'proposed_at' => null];
    $note = fn(string $what) => trim(($a['notes'] ?? '') . "\n" . sprintf('[%s, new time %s %s by the owner]', date('M j, Y g:i A'), $newWhen, $what));
    if (!$approve) {
        update('appointments', $clear + ['notes' => $note('declined')], 'appointment_id = ?', [$id]);
        return 'declined';
    }
    $moved = transaction(function () use ($a, $id, $clear, $note) {
        q("SELECT user_id FROM users WHERE role = 'veterinarian' FOR UPDATE");
        $problem = slot_problem($a['proposed_date'], tmin($a['proposed_time']), $a['length'], $a['veterinarian_id'] !== null ? (int) $a['veterinarian_id'] : null, (int) $a['pet_id'], $id);
        if ($problem !== null) {
            // The time cannot be taken any more (it has passed, or the hours changed): drop it and keep the original.
            update('appointments', $clear + ['notes' => $note('could not be used')], 'appointment_id = ?', [$id]);
            return false;
        }
        update('appointments', $clear + ['appointment_date' => $a['proposed_date'], 'appointment_time' => $a['proposed_time'], 'notes' => $note('approved')], 'appointment_id = ?', [$id]);
        return true;
    });
    if (!$moved) {
        throw new UserError('That new time is no longer available, so your appointment stays at ' . fmt_date($a['appointment_date']) . ' at ' . fmt_time($a['appointment_time']) . '. The clinic will contact you.');
    }
    notify_appointment($id, 'rescheduled');
    return 'approved';
}

/** The clinic takes back a new time it proposed; the appointment keeps its current time. */
function withdraw_proposed_time(int $id, array $actor): void
{
    $a = find_appointment($id);
    if ($a['proposed_date'] === null) {
        return;
    }
    $line = sprintf('[%s, proposed time %s withdrawn by %s]', date('M j, Y g:i A'), fmt_date($a['proposed_date']) . ' at ' . fmt_time($a['proposed_time']), full_name($actor));
    update('appointments', ['proposed_date' => null, 'proposed_time' => null, 'proposed_at' => null, 'notes' => trim(($a['notes'] ?? '') . "\n" . $line)], 'appointment_id = ?', [$id]);
}

/**
 * Move an appointment along its workflow (Table 19). Returns the new status.
 * pending → confirmed (needs a veterinarian) or cancelled; confirmed → completed, cancelled or no-show.
 */
function change_appointment_status(int $id, string $to, array $actor, ?int $vetId = null, string $reason = ''): string
{
    $a = find_appointment($id);
    $from = $a['status_name'];
    $isOwner = $actor['role'] === ROLE_OWNER;
    if ($isOwner && ((int) $a['owner_id'] !== (int) $actor['user_id'] || $to !== 'cancelled')) {
        abort(403, 'You can only cancel your own appointments.');
    }
    if (!in_array($to, APPT_TRANSITIONS[$from] ?? [], true)) {
        throw new UserError(sprintf('A %s appointment cannot be marked %s.', mb_strtolower(APPT_STATUS_LABELS[$from]), mb_strtolower(APPT_STATUS_LABELS[$to] ?? $to)));
    }
    $start = strtotime($a['appointment_date'] . ' ' . $a['appointment_time']);
    if ($to === 'completed' && $a['appointment_date'] > date('Y-m-d')) {
        throw new UserError('This appointment is on a later day. It can be marked completed on the day of the visit.');
    }
    if ($to === 'no-show' && $start > time()) {
        throw new UserError('The appointment time has not come yet, so it cannot be marked as a no-show.');
    }
    if ($to === 'cancelled' && $isOwner && $start <= time()) {
        throw new UserError('This appointment has already started. Please call the clinic.');
    }
    if (mb_strlen($reason) > 500) {
        throw new UserError('Please fix the highlighted fields.', ['reason' => 'Keep the reason to 500 characters or fewer.']);
    }

    transaction(function () use ($a, $id, $to, $vetId, $reason, $actor) {
        $data = ['status_id' => appt_status_id($to)];
        if (!in_array($to, APPT_ACTIVE, true)) {
            // A proposed new time means nothing once the visit is cancelled, done or missed.
            $data += ['proposed_date' => null, 'proposed_time' => null, 'proposed_at' => null];
        }
        if ($to === 'confirmed') {
            $vetId = $vetId ?: ($a['veterinarian_id'] !== null ? (int) $a['veterinarian_id'] : null);
            if (!$vetId || !q_value("SELECT 1 FROM users WHERE user_id = ? AND role = 'veterinarian' AND status = 'active'", [$vetId])) {
                throw new UserError('Please fix the highlighted fields.', ['veterinarian_id' => 'Choose the veterinarian who will see this pet.']);
            }
            q("SELECT user_id FROM users WHERE role = 'veterinarian' FOR UPDATE");
            $len = services_length(array_map('intval', array_column($a['services'], 'service_id')));
            $problem = slot_problem($a['appointment_date'], tmin($a['appointment_time']), $len, $vetId, (int) $a['pet_id'], $id);
            if ($problem !== null) {
                throw new UserError('Please fix the highlighted fields.', ['veterinarian_id' => $problem]);
            }
            $data['veterinarian_id'] = $vetId;
        }
        if ($to === 'cancelled' || trim($reason) !== '') {
            $who = ($actor['role'] === ROLE_OWNER ? 'the owner' : full_name($actor));
            $line = sprintf('[%s, %s by %s]%s', date('M j, Y g:i A'), mb_strtolower(APPT_STATUS_LABELS[$to]), $who, trim($reason) !== '' ? ' ' . trim($reason) : '');
            $data['notes'] = trim(($a['notes'] ?? '') . "\n" . $line);
        }
        update('appointments', $data, 'appointment_id = ?', [$id]);
    });

    // owners are emailed on confirmed, cancelled, rescheduled and no-show;
    // not on completed, since the owner was there and the bill carries the summary.
    if (in_array($to, ['confirmed', 'cancelled', 'no-show'], true)) {
        notify_appointment($id, $to, trim($reason));
    }
    return $to;
}

function find_appointment(int $id): array
{
    $a = q_row('SELECT a.*, st.status_name, p.pet_name, p.verification_status, pt.type_name,
                       o.first_name AS owner_first_name, o.last_name AS owner_last_name, o.email AS owner_email, o.contact_number AS owner_contact,
                       v.first_name AS vet_first_name, v.last_name AS vet_last_name,
                       pv.first_name AS pref_first_name, pv.last_name AS pref_last_name,
                       c.first_name AS creator_first_name, c.last_name AS creator_last_name, c.role AS creator_role
                FROM appointments a
                JOIN appointment_status st ON st.status_id = a.status_id
                JOIN pets p ON p.pet_id = a.pet_id JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                JOIN users o ON o.user_id = a.owner_id
                LEFT JOIN users v ON v.user_id = a.veterinarian_id
                LEFT JOIN users pv ON pv.user_id = a.preferred_vet_id
                JOIN users c ON c.user_id = a.created_by
                WHERE a.appointment_id = ?', [$id]);
    if (!$a) {
        abort(404, 'That appointment was not found.');
    }
    $a['services'] = q_all('SELECT s.service_id, s.service_name, s.price, s.duration FROM appointment_services x JOIN services s ON s.service_id = x.service_id WHERE x.appointment_id = ? ORDER BY s.service_name', [$id]);
    $a['estimate'] = number_format(array_sum(array_map('floatval', array_column($a['services'], 'price'))), 2, '.', '');
    $a['length'] = max(clinic_hours()['slot'], array_sum(array_map('intval', array_column($a['services'], 'duration'))));
    return $a;
}

/** Appointments matching the schedule filters (Table 18), sorted by date and time. */
function appointment_list(string $from, string $to, ?int $vetId = null, string $status = '', string $term = ''): array
{
    $where = ['a.appointment_date BETWEEN ? AND ?'];
    $params = [$from, $to];
    if ($vetId === -1) {
        $where[] = 'a.veterinarian_id IS NULL';
    } elseif ($vetId) {
        $where[] = 'a.veterinarian_id = ?';
        $params[] = $vetId;
    }
    if (isset(APPT_STATUS_LABELS[$status])) {
        $where[] = 'st.status_name = ?';
        $params[] = $status;
    }
    $rows = q_all("SELECT a.appointment_id, a.appointment_date, a.appointment_time, st.status_name, p.pet_id, p.pet_name, pt.type_name,
                          o.user_id AS owner_id, o.first_name, o.last_name, o.contact_number, v.last_name AS vet_last_name,
                          (SELECT GROUP_CONCAT(s.service_name ORDER BY s.service_name SEPARATOR ', ') FROM appointment_services x JOIN services s ON s.service_id = x.service_id WHERE x.appointment_id = a.appointment_id) AS services
                   FROM appointments a JOIN appointment_status st ON st.status_id = a.status_id
                   JOIN pets p ON p.pet_id = a.pet_id JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                   JOIN users o ON o.user_id = a.owner_id LEFT JOIN users v ON v.user_id = a.veterinarian_id
                   WHERE " . implode(' AND ', $where) . ' ORDER BY a.appointment_date, a.appointment_time, p.pet_name', $params);
    if ($term !== '') {
        $rows = search_rank($rows, $term, fn($r) => [$r['pet_name'], $r['first_name'] . ' ' . $r['last_name'], (string) $r['contact_number'], (string) $r['services']], 5000);
        usort($rows, fn($x, $y) => [$x['appointment_date'], $x['appointment_time']] <=> [$y['appointment_date'], $y['appointment_time']]);
    }
    return $rows;
}

/**
 * Requests waiting to be confirmed: pending visits from today on, soonest first.
 * Shown at the top of the Dashboard and Appointments. "online" marks a request the owner made in the portal.
 */
function appointment_requests(): array
{
    return q_all("SELECT a.appointment_id, a.appointment_date, a.appointment_time, a.created_at, (a.created_by = a.owner_id) AS online,
                         p.pet_name, pt.type_name, o.first_name, o.last_name, v.last_name AS vet_last_name, pv.last_name AS pref_last_name,
                         (SELECT GROUP_CONCAT(s.service_name ORDER BY s.service_name SEPARATOR ', ') FROM appointment_services x JOIN services s ON s.service_id = x.service_id WHERE x.appointment_id = a.appointment_id) AS services
                  FROM appointments a JOIN appointment_status st ON st.status_id = a.status_id
                  JOIN pets p ON p.pet_id = a.pet_id JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                  JOIN users o ON o.user_id = a.owner_id LEFT JOIN users v ON v.user_id = a.veterinarian_id
                  LEFT JOIN users pv ON pv.user_id = a.preferred_vet_id
                  WHERE st.status_name = 'pending' AND a.appointment_date >= CURDATE()
                  ORDER BY a.appointment_date, a.appointment_time, a.appointment_id");
}

/** Changes whenever any appointment is added or changed: lets open schedules know to refresh. */
function schedule_stamp(): string
{
    $r = q_row('SELECT COUNT(*) AS n, COALESCE(MAX(updated_at), \'\') AS u, COALESCE(MAX(appointment_id), 0) AS m FROM appointments');
    return substr(md5(implode('|', $r)), 0, 16);
}

// ---------------- Email (Figure 27) ----------------

/** Email the owner about their appointment. $event: requested, confirmed, rescheduled, cancelled, reminder. */
function notify_appointment(int $id, string $event, string $reason = ''): ?int
{
    $settingKey = match ($event) {
        'requested', 'confirmed' => 'notify_confirmations',
        'reminder' => 'notify_reminders',
        default => 'notify_status_changes',
    };
    if (setting($settingKey, '1') !== '1') {
        return null;
    }
    $a = find_appointment($id);
    $when = fmt_date($a['appointment_date']) . ' at ' . fmt_time($a['appointment_time']);
    $details = "Pet: {$a['pet_name']} ({$a['type_name']})\nDate: " . date('l, F j, Y', strtotime($a['appointment_date'])) . "\nTime: " . fmt_time($a['appointment_time'])
        . ($a['vet_last_name'] ? "\nVeterinarian: Dr. {$a['vet_first_name']} {$a['vet_last_name']}" : '')
        . "\nServices: " . implode(', ', array_column($a['services'], 'service_name'))
        . "\nEstimated cost: " . peso($a['estimate']) . ' (paid in cash at the clinic)';
    $link = 'You can see your appointments at ' . absolute_url('portal/appointments') . '.';
    [$type, $subject, $paras] = match ($event) {
        'requested' => ['appointment_confirmation', "We received your appointment request for {$a['pet_name']}",
            ["Thank you for booking with us. We received your request for $when. The clinic will confirm it soon and email you again.", $details, $link]],
        'confirmed' => ['appointment_confirmation', "Appointment confirmed: {$a['pet_name']} on $when",
            ["Your appointment is confirmed.", $details, 'Please arrive 10 minutes early. If you cannot come, cancel online or call the clinic so another pet can have the slot.', $link]],
        'rescheduled' => ['appointment_status', "Appointment moved: {$a['pet_name']} is now on $when",
            ["Your appointment has a new date or time.", $details, $link]],
        'proposed' => ['appointment_status', "New time proposed for {$a['pet_name']}: " . fmt_date((string) $a['proposed_date']) . ' at ' . fmt_time($a['proposed_time']),
            ["The clinic would like to move {$a['pet_name']}'s appointment from $when to " . date('l, F j, Y', strtotime((string) $a['proposed_date'])) . ' at ' . fmt_time($a['proposed_time']) . '.',
             "Your appointment stays on $when until you approve the new time. Please approve or decline it at " . absolute_url('portal/appointments') . '.',
             $details]],
        'cancelled' => ['appointment_status', "Appointment cancelled: {$a['pet_name']} on $when",
            ["The appointment for {$a['pet_name']} on $when has been cancelled." . ($reason !== '' ? " Reason: $reason" : ''), 'You are welcome to book another time online or by calling the clinic.']],
        'no-show' => ['appointment_status', "We missed {$a['pet_name']} on $when",
            ["The clinic has marked {$a['pet_name']}'s appointment on $when as missed, because no one came in.",
             'If ' . $a['pet_name'] . ' still needs the visit, please book a new time online at ' . absolute_url('portal/appointments') . (setting('clinic_contact_number') !== '' ? ' or call the clinic at ' . setting('clinic_contact_number') : ' or call the clinic') . '.',
             'If you did come in, or this is a mistake, please let the clinic know.']],
        'reminder' => ['appointment_reminder', "Reminder: {$a['pet_name']}'s appointment on $when",
            ["This is a reminder of {$a['pet_name']}'s appointment.", $details, 'If you cannot come, please cancel online or call the clinic.']],
    };
    return send_email($type, (int) $a['owner_id'], $a['owner_email'], $subject, email_body($a['owner_first_name'], $paras), $id);
}

/** Send reminders for confirmed appointments starting within the reminder window that have not had one. */
function send_due_reminders(): int
{
    if (setting('notify_reminders', '1') !== '1') {
        return 0;
    }
    $hours = max(1, (int) setting('reminder_hours_before', '24'));
    $rows = q_all("SELECT a.appointment_id FROM appointments a JOIN appointment_status st ON st.status_id = a.status_id
                   WHERE st.status_name = 'confirmed'
                     AND TIMESTAMP(a.appointment_date, a.appointment_time) BETWEEN NOW() AND NOW() + INTERVAL ? HOUR
                     AND NOT EXISTS (SELECT 1 FROM email_logs e WHERE e.email_type = 'appointment_reminder' AND e.reference_id = a.appointment_id)",
        [$hours]);
    foreach ($rows as $r) {
        notify_appointment((int) $r['appointment_id'], 'reminder');
    }
    return count($rows);
}

// ---------------- Form data ----------------

/** Pets grouped by owner id for the booking form: {ownerId: [{id, name}]} */
function pets_by_owner(): array
{
    $out = [];
    foreach (q_all('SELECT p.pet_id, p.owner_id, p.pet_name, pt.type_name FROM pets p JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id ORDER BY p.pet_name') as $p) {
        $out[$p['owner_id']][] = ['id' => (int) $p['pet_id'], 'name' => $p['pet_name'] . ' (' . $p['type_name'] . ')'];
    }
    return $out;
}

/** Active services with price and duration, grouped by category, for the checkboxes. */
function bookable_services(): array
{
    $out = [];
    foreach (q_all("SELECT s.service_id, s.service_name, s.price, s.duration, c.category_name FROM services s JOIN service_categories c ON c.category_id = s.category_id WHERE s.status = 'active' ORDER BY c.category_name, s.service_name") as $s) {
        $out[$s['category_name']][] = $s;
    }
    return $out;
}

function booking_form_data(array $user, ?array $appt, array $state): array
{
    $old = $GLOBALS['__old'] ?? [];
    $isOwner = $user['role'] === ROLE_OWNER;
    $presetPet = (int) query_param('pet_id');
    $petRow = $presetPet ? q_row('SELECT pet_id, owner_id FROM pets WHERE pet_id = ?', [$presetPet]) : null;
    $sel = [
        'owner_id' => (string) ($old['owner_id'] ?? ($appt['owner_id'] ?? ($isOwner ? $user['user_id'] : ($petRow['owner_id'] ?? query_param('owner_id'))))),
        'pet_id' => (string) ($old['pet_id'] ?? ($appt['pet_id'] ?? ($petRow['pet_id'] ?? ''))),
        'date' => (string) ($old['appointment_date'] ?? ($appt['appointment_date'] ?? (query_param('date') ?: date('Y-m-d')))),
        'time' => substr((string) ($old['appointment_time'] ?? ($appt['appointment_time'] ?? query_param('time'))), 0, 5),
        'vet' => (string) ($old['veterinarian_id'] ?? ($appt['veterinarian_id'] ?? ($user['role'] === ROLE_VET ? $user['user_id'] : ''))),
        'services' => array_map('strval', (array) ($old['services'] ?? ($appt ? array_column($appt['services'], 'service_id') : []))),
        'status' => (string) ($old['status'] ?? 'confirmed'),
        'preferred' => (string) ($old['preferred_vet_id'] ?? ''),
        'notes' => (string) ($old['notes'] ?? ($appt['notes'] ?? '')),
    ];
    $petsByOwner = pets_by_owner();
    if ($isOwner) {
        $petsByOwner = [$user['user_id'] => $petsByOwner[$user['user_id']] ?? []];
    }
    // Smart default: an owner with one pet has it chosen already.
    if ($sel['pet_id'] === '' && $sel['owner_id'] !== '' && count($petsByOwner[$sel['owner_id']] ?? []) === 1) {
        $sel['pet_id'] = (string) $petsByOwner[$sel['owner_id']][0]['id'];
    }
    $ids = array_map('intval', $sel['services']);
    $slots = valid_date($sel['date']) ? available_slots($sel['date'], services_length($ids), $sel['vet'] !== '' ? (int) $sel['vet'] : null, $sel['pet_id'] !== '' ? (int) $sel['pet_id'] : null, $appt['appointment_id'] ?? null) : [];
    return [
        'sel' => $sel, 'slots' => $slots, 'petsByOwner' => $petsByOwner, 'services' => bookable_services(),
        'owners' => $isOwner ? [] : owner_options(), 'vets' => vet_options(), 'hours' => clinic_hours(), 'isOwner' => $isOwner,
    ];
}

// ---------------- Routes ----------------

route('GET', '/appointments', function () {
    $user = require_staff();
    $view = in_array(query_param('view'), ['day', 'week', 'month', 'list'], true) ? query_param('view') : 'day';
    $date = valid_date(query_param('date')) ? query_param('date') : date('Y-m-d');
    $vet = query_param('vet') === 'none' ? -1 : ((int) query_param('vet') ?: null);
    $status = query_param('status');
    $term = query_param('q');
    switch ($view) {
        case 'week':
            $from = date('Y-m-d', strtotime('monday this week', strtotime($date)));
            $to = date('Y-m-d', strtotime("$from +6 days"));
            break;
        case 'month':
            $from = date('Y-m-01', strtotime($date));
            $to = date('Y-m-t', strtotime($date));
            break;
        case 'list':
            [$from, $to] = date_filters(date('Y-m-d'), date('Y-m-d', strtotime('+30 days')));
            break;
        default:
            $from = $to = $date;
    }
    $rows = appointment_list($from, $to, $vet, $status, $term);
    return render('appointments/index', compact('rows', 'view', 'date', 'from', 'to', 'vet', 'status', 'term', 'user') + [
        'title' => 'Appointments', 'vets' => vet_options(), 'stamp' => schedule_stamp(), 'scripts' => ['schedule'], 'requests' => appointment_requests(),
    ]);
});

route('GET', '/appointments/stamp', function () {
    require_staff();
    return json_response(['stamp' => schedule_stamp()]);
});

/** Free start times for the booking form (real-time slot check, Table 17). */
route('GET', '/appointments/slots', function () {
    $user = require_login();
    $date = query_param('date');
    $ids = array_values(array_filter(array_map('intval', (array) ($_GET['services'] ?? []))));
    $vet = (int) query_param('vet') ?: null;
    $pet = (int) query_param('pet') ?: null;
    if ($pet && $user['role'] === ROLE_OWNER && (int) q_value('SELECT owner_id FROM pets WHERE pet_id = ?', [$pet]) !== (int) $user['user_id']) {
        $pet = null;
    }
    $exclude = (int) query_param('exclude') ?: null;
    if ($exclude && $user['role'] === ROLE_OWNER && (int) q_value('SELECT owner_id FROM appointments WHERE appointment_id = ?', [$exclude]) !== (int) $user['user_id']) {
        $exclude = null;
    }
    if (!valid_date($date)) {
        return json_response(['slots' => [], 'message' => 'Choose a date.']);
    }
    if ($date < date('Y-m-d')) {
        return json_response(['slots' => [], 'message' => 'This date has already passed.']);
    }
    $length = services_length($ids);
    $slots = available_slots($date, $length, $vet, $pet, $exclude);
    $h = clinic_hours();
    $message = '';
    if (!in_array((int) date('N', strtotime($date)), $h['days'], true)) {
        $message = 'The clinic is closed on ' . date('l', strtotime($date)) . 's.';
    } elseif (!$slots) {
        $message = 'No free times left on this day' . ($vet ? ' for this veterinarian' : '') . '. Try another day' . ($vet ? ' or veterinarian' : '') . '.';
    }
    return json_response(['slots' => array_map(fn($s) => ['value' => $s, 'label' => fmt_time($s)], $slots), 'length' => $length, 'message' => $message]);
});

$apptForm = function (?int $id = null) {
    $user = require_staff();
    $appt = $id ? find_appointment($id) : null;
    if ($appt && !in_array($appt['status_name'], APPT_ACTIVE, true)) {
        flash('error', 'Only pending or confirmed appointments can be changed.');
        redirect('appointments/' . $id);
    }
    return with_form(
        function () use ($id, $user) {
            $before = last_email_id();
            $newId = save_appointment($_POST, $user, $id);
            $proposed = $id ? find_appointment($newId) : null;
            $msg = $proposed && $proposed['proposed_date'] !== null && $proposed['proposed_date'] . ' ' . $proposed['proposed_time'] !== ($appt['proposed_date'] ?? '') . ' ' . ($appt['proposed_time'] ?? '')
                ? 'New time sent to the owner to approve. The appointment stays at its current time until they do.'
                : ($id ? 'Appointment updated.' : 'Appointment added.');
            flash('success', $msg . email_note($before));
            redirect('appointments/' . $newId);
        },
        fn($errors, $state) => render('appointments/form', booking_form_data($user, $appt, $state) + [
            'title' => $id ? 'Reschedule appointment' : 'Add appointment', 'appt' => $appt, 'errors' => $errors, 'state' => $state,
            'action' => $id ? url("appointments/$id/edit") : url('appointments/new'), 'cancel' => $id ? url("appointments/$id") : url('appointments'),
            'scripts' => ['booking'],
        ])
    );
};
route('GET', '/appointments/new', fn() => $apptForm());
route('POST', '/appointments/new', fn() => $apptForm());
route('GET', '/appointments/{id}/edit', fn($id) => $apptForm((int) $id));
route('POST', '/appointments/{id}/edit', fn($id) => $apptForm((int) $id));

route('GET', '/appointments/{id}', function ($id) {
    $user = require_staff();
    $appt = find_appointment((int) $id);
    $emails = q_all("SELECT email_type, subject, status, created_at, error_message FROM email_logs WHERE reference_id = ? AND email_type IN ('appointment_confirmation','appointment_status','appointment_reminder') ORDER BY email_log_id DESC", [(int) $id]);
    return render('appointments/show', ['title' => 'Appointment', 'appt' => $appt, 'user' => $user, 'emails' => $emails, 'vets' => vet_options()]);
});

route('POST', '/appointments/{id}/proposal/withdraw', function ($id) {
    $user = require_staff();
    withdraw_proposed_time((int) $id, $user);
    flash('success', 'The new time was withdrawn. The appointment keeps its current time.');
    redirect('appointments/' . (int) $id);
});

route('POST', '/appointments/{id}/status', function ($id) {
    $user = require_staff();
    $to = (string) input('to');
    if (!isset(APPT_STATUS_LABELS[$to])) {
        abort(400, 'Choose a status.');
    }
    try {
        $before = last_email_id();
        change_appointment_status((int) $id, $to, $user, (int) input('veterinarian_id') ?: null, (string) input('reason'));
        if ($to === 'completed') {
            // Completing a visit bills it straight away.
            [$billId, $why] = auto_bill_appointment((int) $id, $user);
            if ($billId) {
                flash('success', 'Marked as completed. Bill ' . invoice_code($billId) . ' was created for this visit.' . email_note($before));
                redirect('billing/' . $billId);
            }
            flash('error', 'Marked as completed, but the bill could not be made automatically: ' . $why . ' Use Create bill to make it by hand.');
            redirect('appointments/' . (int) $id);
        }
        $msg = ['confirmed' => 'Appointment confirmed.', 'cancelled' => 'Appointment cancelled.', 'no-show' => 'Marked as a no-show.'][$to];
        flash('success', $msg . email_note($before));
    } catch (UserError $e) {
        flash('error', $e->fieldErrors ? implode(' ', $e->fieldErrors) : $e->getMessage());
    }
    redirect('appointments/' . (int) $id);
});
