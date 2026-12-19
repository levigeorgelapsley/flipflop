<?php

return [
    'app' => [
        'secret' => '',
        // Full address of the site, used in links inside emails.
        'base_url' => 'http://localhost/paws',
    ],

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'paws',
        'user' => 'paws_app',
        'pass' => '',
    ],

    // Outgoing email (appointment confirmations, reminders, receipts).
    // kept in the email log as "queued" and sent once SMTP is set up.
    'mail' => [
        'host' => '',
        'port' => 587,
        'encryption' => 'tls',      // tls (STARTTLS), ssl, or none
        'username' => '',
        'password' => '',
        'from_email' => '',
        'from_name' => 'Paws, Beaks & Hooves Veterinary Clinic',
        'timeout' => 15,
    ],

    'envs' => [
        'test' => [
            'db' => ['name' => 'paws_test'],
            'mail' => ['host' => '127.0.0.1', 'port' => 2525, 'encryption' => 'none', 'username' => '', 'password' => '', 'from_email' => 'clinic@example.test'],
            'app' => ['base_url' => 'http://localhost/paws-e2e'],
        ],
        'e2e' => [
            'db' => ['name' => 'paws_e2e'],
            'mail' => ['host' => '127.0.0.1', 'port' => 2525, 'encryption' => 'none', 'username' => '', 'password' => '', 'from_email' => 'clinic@example.test', 'timeout' => 2],
            'app' => ['base_url' => 'http://localhost/paws-e2e'],
        ],
    ],
];
