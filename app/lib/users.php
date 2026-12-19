<?php
declare(strict_types=1);

/** A unique username made from the email address, e.g. ana.cruz, ana.cruz2. */
function unique_username(string $email): string
{
    $base = strtolower(preg_replace('/[^a-z0-9._]/i', '', strstr($email, '@', true) ?: $email) ?? 'user');
    $base = substr($base !== '' ? $base : 'user', 0, 44);
    $name = $base;
    for ($i = 2; q_value('SELECT 1 FROM users WHERE username = ?', [$name]); $i++) {
        $name = $base . $i;
    }
    return $name;
}

function veterinarians(bool $activeOnly = true): array
{
    return q_all("SELECT user_id, first_name, last_name FROM users WHERE role = 'veterinarian'" . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY last_name, first_name');
}

function vet_options(): array
{
    $o = [];
    foreach (veterinarians() as $v) {
        $o[$v['user_id']] = 'Dr. ' . full_name($v);
    }
    return $o;
}
