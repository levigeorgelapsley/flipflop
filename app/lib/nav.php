<?php
declare(strict_types=1);

/** Navigation by role. The server still checks the role on every route; this only decides what is shown. */
function nav_items(array $user): array
{
    if ($user['role'] === ROLE_OWNER) {
        return [
            '' => [
                ['portal', 'home', 'Home'],
                ['portal/pets', 'paw', 'My pets'],
                ['portal/appointments', 'calendar', 'Appointments'],
                ['portal/bills', 'receipt', 'Bills'],
                ['portal/profile', 'user', 'My account'],
            ],
        ];
    }
    $items = [
        '' => [
            ['dashboard', 'dashboard', 'Dashboard'],
            ['appointments', 'calendar', 'Appointments'],
        ],
        'Records' => [
            ['pets', 'paw', 'Pets'],
            ['owners', 'users', 'Owners'],
            ['medical-records', 'record', 'Medical records'],
            ['services', 'service', 'Services'],
            ['medications', 'pill', 'Medications'],
        ],
        'Clinic' => [
            ['billing', 'receipt', 'Billing'],
            ['inventory', 'box', 'Inventory'],
        ],
    ];
    if (can_see_earnings($user)) {
        $items['Clinic'][] = ['reports', 'chart', 'Reports'];
    }
    if ($user['role'] === ROLE_VET) {
        $items['Administration'] = [['settings', 'settings', 'Settings']];
    } else {
        $items['Account'] = [['settings/profile', 'user', 'My account']];
    }
    return $items;
}

function is_current_nav(string $path): bool
{
    $req = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $req = '/' . trim(substr($req, strlen(base_path())), '/');
    $target = '/' . trim($path, '/');
    if ($target === '/portal') {
        return $req === '/portal';
    }
    return $req === $target || str_starts_with($req, $target . '/');
}

function role_label(string $role): string
{
    return match ($role) {
        ROLE_VET => 'Veterinarian · Administrator',
        ROLE_STAFF => 'Clinic staff',
        ROLE_OWNER => 'Pet owner',
        default => $role,
    };
}
