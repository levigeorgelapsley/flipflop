<?php
declare(strict_types=1);

/**
 * Local setup for XAMPP. Creates config/config.php (once), the databases and the app's database user,
 * and loads the schema and reference data.
 *
 *   php bin/install.php                 set up the paws database (keeps existing data, applies database/upgrade.sql)
 *   php bin/install.php --fresh=paws_test   drop and rebuild one database (used by the tests)
 *
 * Connects as the local MySQL root user (XAMPP default: no password). Override with
 * MYSQL_ROOT_USER / MYSQL_ROOT_PASS environment variables.
 */

const ROOT = __DIR__ . '/..';
$configFile = ROOT . '/config/config.php';

if (!is_file($configFile)) {
    $tpl = file_get_contents(ROOT . '/config/config.example.php');
    $tpl = preg_replace("/'secret' => '',/", "'secret' => '" . bin2hex(random_bytes(32)) . "',", $tpl, 1);
    $tpl = preg_replace("/'pass' => '',/", "'pass' => '" . bin2hex(random_bytes(18)) . "',", $tpl, 1);
    file_put_contents($configFile, $tpl);
    echo "Created config/config.php with a random database password.\n";
}

$config = require $configFile;
$db = $config['db'];
$opts = getopt('', ['fresh:']);
$fresh = $opts['fresh'] ?? null;

$root = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']),
    getenv('MYSQL_ROOT_USER') ?: 'root',
    getenv('MYSQL_ROOT_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$databases = $fresh ? [$fresh] : [$db['name']];
foreach ($databases as $name) {
    if (!preg_match('/^paws(_[a-z0-9]+)?$/', $name)) {
        fwrite(STDERR, "Refusing to touch database '$name' (only paws or paws_*).\n");
        exit(1);
    }
}

// The app user may only use the paws databases, and only from this machine.
$user = $db['user'];
$pass = $db['pass'];
foreach (['localhost', '127.0.0.1'] as $host) {
    $root->exec("CREATE USER IF NOT EXISTS " . $root->quote($user) . "@" . $root->quote($host) . " IDENTIFIED BY " . $root->quote($pass));
    $root->exec("ALTER USER " . $root->quote($user) . "@" . $root->quote($host) . " IDENTIFIED BY " . $root->quote($pass));
}

foreach ($databases as $name) {
    $exists = (bool) $root->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $root->quote($name))->fetchColumn();
    if ($exists && $fresh) {
        $root->exec("DROP DATABASE `$name`");
        $exists = false;
    }
    if (!$exists) {
        $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $root->exec("USE `$name`");
        foreach (['schema.sql', 'reference.sql'] as $file) {
            $sql = file_get_contents(ROOT . '/database/' . $file);
            $root->exec($sql);
        }
        echo "Created database $name.\n";
    } else {
        $root->exec("USE `$name`");
        $root->exec(file_get_contents(ROOT . '/database/upgrade.sql'));
        echo "Database $name already exists; its data was kept and database/upgrade.sql was applied.\n";
    }
    if (!$fresh) {
        // The clinic's own details, hours and services. Test databases keep the plain reference data.
        // Safe to run again: nothing the clinic has already changed is overwritten.
        $root->exec(file_get_contents(ROOT . '/database/clinic.sql'));
        echo "Clinic details, hours and services from database/clinic.sql applied where not already set.\n";
    }
    foreach (['localhost', '127.0.0.1'] as $host) {
        $root->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `$name`.* TO " . $root->quote($user) . "@" . $root->quote($host));
    }
}
$root->exec('FLUSH PRIVILEGES');
echo "Done.\n";
