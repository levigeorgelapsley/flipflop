<?php
// Copy to config/config.php (bin/install.php does this for you). config.php is gitignored:
// it holds this machine's database password and, later, the clinic's SMTP login.
// Never commit real credentials, and never put them anywhere else in the code.

return [
    'app' => [
        // Used to sign email-confirmation links. bin/install.php fills in a random value.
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
    // Leave host empty until the clinic supplies its SMTP account; emails are then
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

    // Overrides used by the automated tests. Selected with the PAWS_ENV environment variable.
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
