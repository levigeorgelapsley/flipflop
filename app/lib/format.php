<?php
declare(strict_types=1);

function peso(mixed $amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function fmt_date(?string $date): string
{
    return $date ? date('M j, Y', strtotime($date)) : '—';
}

function fmt_time(?string $time): string
{
    return $time ? date('g:i A', strtotime($time)) : '—';
}

function fmt_datetime(?string $dt): string
{
    return $dt ? date('M j, Y g:i A', strtotime($dt)) : '—';
}

function full_name(array $row, string $prefix = ''): string
{
    return trim(($row[$prefix . 'first_name'] ?? '') . ' ' . ($row[$prefix . 'last_name'] ?? ''));
}

function pet_age(?string $birthDate): string
{
    if (!$birthDate) {
        return '—';
    }
    $d = (new DateTimeImmutable($birthDate))->diff(new DateTimeImmutable('today'));
    if ($d->y > 0) {
        return $d->y . ' yr' . ($d->y > 1 ? 's' : '') . ($d->m ? ' ' . $d->m . ' mo' : '');
    }
    if ($d->m > 0) {
        return $d->m . ' mo';
    }
    return $d->days . ' day' . ($d->days === 1 ? '' : 's');
}

const BADGE_CLASSES = [
    'attention' => 'text-bg-warning',
    'primary' => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
    'success' => 'text-bg-success',
    'danger' => 'bg-danger-subtle text-body border border-danger',
    'neutral' => 'bg-body-tertiary text-body border',
];

function badge(string $status): string
{
    $tone = match ($status) {
        'pending', 'unpaid', 'unverified', 'low stock', 'queued', 'follow-up' => 'attention',
        'confirmed', 'active', 'partially_paid', 'in stock' => 'primary',
        'completed', 'paid', 'verified', 'sent' => 'success',
        'cancelled', 'no-show', 'inactive', 'out of stock', 'failed', 'expired' => 'danger',
        default => 'neutral',
    };
    $label = ucfirst(str_replace('_', ' ', $status));
    return '<span class="badge rounded-pill ' . BADGE_CLASSES[$tone] . ' badge-' . $tone . '">' . e($label) . '</span>';
}

function code(string $prefix, int|string $id, int $pad = 5): string
{
    return $prefix . '-' . str_pad((string) $id, $pad, '0', STR_PAD_LEFT);
}

function unit_plural(string $unit): string
{
    $u = trim($unit);
    if ($u === '' || preg_match('/[\s\d().\/]/', $u) || !preg_match('/^[a-z-]+$/i', $u)) {
        return $u;
    }
    if (in_array(strtolower($u), ['ml', 'l', 'g', 'mg', 'mcg', 'kg', 'cc', 'iu', 'oz', 'lb', 'pcs', 'pc'], true)) {
        return $u;
    }
    if (preg_match('/s$/i', $u)) {
        return $u;
    }
    if (preg_match('/(x|z|ch|sh)$/i', $u)) {
        return $u . 'es';
    }
    if (preg_match('/[^aeiou]y$/i', $u)) {
        return substr($u, 0, -1) . 'ies';
    }
    return $u . 's';
}

function stock_qty(int|string $n, string $unit): string
{
    $unit = trim($unit);
    $word = (int) $n === 1 && (string) (int) $n === trim((string) $n) ? $unit : unit_plural($unit);
    return trim($n . ' ' . $word);
}

function fmt_weight(?string $kg): string
{
    return $kg === null || $kg === '' ? '—' : rtrim(rtrim(number_format((float) $kg, 2, '.', ','), '0'), '.') . ' kg';
}

function fmt_temp(?string $c): string
{
    return $c === null || $c === '' ? '—' : number_format((float) $c, 1) . ' °C';
}

function clinic_identity(): array
{
    $full = trim(setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic'));
    $name = $full;
    $kind = '';
    if (preg_match('/^(.+?)\s+((?:Veterinary|Vet|Animal|Pet)\b.*)$/iu', $full, $m)) {
        [$name, $kind] = [trim($m[1]), trim($m[2])];
    }
    $parts = array_filter(array_map('trim', explode(',', setting('clinic_address'))), 'strlen');
    return ['name' => $name, 'kind' => $kind, 'city' => $parts ? end($parts) : ''];
}

function clinic_name_html(string $name): string
{
    return str_replace('&amp; ', '&amp;&nbsp;', e($name));
}
