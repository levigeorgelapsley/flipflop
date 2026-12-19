<?php
declare(strict_types=1);

// Module 2: Patient records – medical history, diagnoses, treatments and prescriptions (Figure 56, Tables 37–38).
// Veterinarians write records; clinic staff can read them; owners see their own pets' records in the portal.

const RECORD_TYPES = ['checkup' => 'Checkup', 'vaccination' => 'Vaccination', 'treatment' => 'Treatment', 'surgery' => 'Surgery'];
const RECORD_STATUSES = ['active' => 'Active', 'follow-up' => 'Needs follow-up', 'completed' => 'Completed'];

function medical_record_rules(): array
{
    return [
        'pet_id' => ['pet', 'required|exists:pets.pet_id'],
        'veterinarian_id' => ['attending veterinarian', "required|exists:users.user_id,role=veterinarian"],
        'visit_date' => ['visit date', 'required|date|not_future'],
        'record_type' => ['record type', 'required|in:' . implode(',', array_keys(RECORD_TYPES))],
        'weight_kg' => ['weight', 'decimal'],
        'temperature_c' => ['temperature', 'decimal'],
        'symptoms' => ['chief complaint', 'required|max:5000'],
        'diagnosis' => ['diagnosis', 'max:5000'],
        'treatment' => ['treatment or procedure', 'max:5000'],
        'notes' => ['veterinarian notes', 'max:5000'],
        'status' => ['status', 'required|in:' . implode(',', array_keys(RECORD_STATUSES))],
    ];
}

/** Non-empty prescription lines from prescriptions[]. */
function parse_prescriptions(array $input): array
{
    $out = [];
    foreach ((array) ($input['prescriptions'] ?? []) as $line) {
        $line = trim((string) $line);
        if ($line === '') {
            continue;
        }
        if (mb_strlen($line) > 1000) {
            throw new UserError('Please fix the highlighted fields.', ['prescriptions' => 'Keep each prescription to 1000 characters or fewer.']);
        }
        $out[] = $line;
    }
    return $out;
}

function save_medical_record(array $input, ?int $id = null): int
{
    $v = validate($input, medical_record_rules());
    // Weight and temperature at the visit. Both optional.
    $range = [];
    if ($v['weight_kg'] !== null && ((float) $v['weight_kg'] <= 0 || (float) $v['weight_kg'] > 2000)) {
        $range['weight_kg'] = 'Enter the weight in kilograms, between 0.01 and 2000.';
    }
    if ($v['temperature_c'] !== null && ((float) $v['temperature_c'] < 25 || (float) $v['temperature_c'] > 45)) {
        $range['temperature_c'] = 'Enter the temperature in °C, between 25 and 45.';
    }
    if ($range) {
        throw new UserError('Please fix the highlighted fields.', $range);
    }
    $rx = parse_prescriptions($input);
    return transaction(function () use ($v, $rx, $id) {
        $data = $v;
        $data['pet_id'] = (int) $v['pet_id'];
        $data['veterinarian_id'] = (int) $v['veterinarian_id'];
        if ($id === null) {
            $id = insert('medical_records', $data);
        } else {
            update('medical_records', $data, 'record_id = ?', [$id]);
            q('DELETE FROM prescriptions WHERE record_id = ?', [$id]);
        }
        foreach ($rx as $line) {
            insert('prescriptions', ['record_id' => $id, 'prescription_details' => $line]);
        }
        return $id;
    });
}

function find_medical_record(int $id): array
{
    $r = q_row('SELECT mr.*, p.pet_name, p.owner_id, pt.type_name, o.first_name AS owner_first_name, o.last_name AS owner_last_name,
                       v.first_name AS vet_first_name, v.last_name AS vet_last_name
                FROM medical_records mr
                JOIN pets p ON p.pet_id = mr.pet_id JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                JOIN users o ON o.user_id = p.owner_id JOIN users v ON v.user_id = mr.veterinarian_id
                WHERE mr.record_id = ?', [$id]);
    if (!$r) {
        abort(404, 'That medical record was not found.');
    }
    $r['prescriptions'] = array_column(q_all('SELECT prescription_details FROM prescriptions WHERE record_id = ? ORDER BY prescription_id', [$id]), 'prescription_details');
    return $r;
}

function medical_record_list(array $f): array
{
    $where = ['mr.visit_date BETWEEN ? AND ?'];
    $params = [$f['from'], $f['to']];
    if (isset(RECORD_TYPES[$f['type']])) {
        $where[] = 'mr.record_type = ?';
        $params[] = $f['type'];
    }
    if (isset(RECORD_STATUSES[$f['status']])) {
        $where[] = 'mr.status = ?';
        $params[] = $f['status'];
    }
    $rows = q_all('SELECT mr.record_id, mr.visit_date, mr.record_type, mr.diagnosis, mr.status, p.pet_id, p.pet_name, pt.type_name,
                          o.first_name, o.last_name, v.last_name AS vet_last_name
                   FROM medical_records mr JOIN pets p ON p.pet_id = mr.pet_id JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                   JOIN users o ON o.user_id = p.owner_id JOIN users v ON v.user_id = mr.veterinarian_id
                   WHERE ' . implode(' AND ', $where) . ' ORDER BY mr.visit_date DESC, mr.record_id DESC', $params);
    return search_rank($rows, $f['q'], fn($r) => [$r['pet_name'], $r['first_name'] . ' ' . $r['last_name'], (string) $r['diagnosis']], 5000);
}

function pet_options(): array
{
    $out = [];
    foreach (q_all('SELECT p.pet_id, p.pet_name, pt.type_name, o.first_name, o.last_name FROM pets p JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id JOIN users o ON o.user_id = p.owner_id ORDER BY o.last_name, o.first_name, p.pet_name') as $r) {
        $out[$r['last_name'] . ', ' . $r['first_name']][$r['pet_id']] = $r['pet_name'] . ' (' . $r['type_name'] . ')';
    }
    return $out;
}

function date_filters(string $defaultFrom, string $defaultTo): array
{
    $from = query_param('from', $defaultFrom);
    $to = query_param('to', $defaultTo);
    if (!valid_date($from)) {
        $from = $defaultFrom;
    }
    if (!valid_date($to)) {
        $to = $defaultTo;
    }
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    return [$from, $to];
}

// ---------------- Routes ----------------

route('GET', '/medical-records', function () {
    $user = require_staff();
    [$from, $to] = date_filters(date('Y-m-d', strtotime('-90 days')), date('Y-m-d'));
    $f = ['from' => $from, 'to' => $to, 'type' => query_param('type'), 'status' => query_param('status'), 'q' => query_param('q')];
    [$rows, $page, $pages, $total] = paginate(medical_record_list($f));
    return render('medical_records/index', compact('rows', 'page', 'pages', 'total', 'f', 'user') + ['title' => 'Medical records']);
});

$recordForm = function (?int $id = null) {
    $user = require_role(ROLE_VET);
    $record = $id ? find_medical_record($id) : null;
    return with_form(
        function () use ($id) {
            $newId = save_medical_record($_POST, $id);
            flash('success', $id ? 'Medical record saved.' : 'Medical record added.');
            redirect('medical-records/' . $newId);
        },
        fn($errors, $state) => render('medical_records/form', [
            'title' => $id ? 'Edit medical record' : 'Add medical record', 'record' => $record, 'errors' => $errors, 'state' => $state,
            'pets' => pet_options(), 'vets' => vet_options(), 'user' => $user, 'presetPet' => (int) query_param('pet_id'),
            'scripts' => ['item-rows'],
        ])
    );
};
route('GET', '/medical-records/new', fn() => $recordForm());
route('POST', '/medical-records/new', fn() => $recordForm());
route('GET', '/medical-records/{id}/edit', fn($id) => $recordForm((int) $id));
route('POST', '/medical-records/{id}/edit', fn($id) => $recordForm((int) $id));

route('GET', '/medical-records/{id}', function ($id) {
    $user = require_staff();
    $record = find_medical_record((int) $id);
    return render('medical_records/show', ['title' => 'Medical record', 'record' => $record, 'user' => $user]);
});
