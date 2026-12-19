<?php
declare(strict_types=1);

/**
 * Unit and integration tests. No external test framework.
 *   C:\xampp\php\php.exe tests/run.php                 all tests
 *   C:\xampp\php\php.exe tests/run.php billing         only files whose name contains "billing"
 *
 * Unit tests:        tests/unit/*.php         (logic only)
 * Integration tests: tests/integration/*.php  (logic against a fresh paws_test database,
 *                                              and HTTP requests through Apache to /paws-e2e)
 * Each file registers tests with test('description', fn() => ...).
 */

putenv('PAWS_ENV=test');
$root = dirname(__DIR__);
$php = PHP_BINARY;

// Fresh test databases for every run.
foreach (['paws_test', 'paws_e2e'] as $dbName) {
    exec(escapeshellarg($php) . ' ' . escapeshellarg("$root/bin/install.php") . ' --fresh=' . $dbName . ' 2>&1', $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, "Could not rebuild $dbName:\n" . implode("\n", $out) . "\n");
        exit(1);
    }
}

require $root . '/app/bootstrap.php';
foreach (glob(__DIR__ . '/lib/*.php') as $lib) {
    require_once $lib;
}

$sink = start_sink();
register_shutdown_function(function () use ($sink) { if ($sink) { proc_terminate($sink); } });

$filter = $argv[1] ?? '';
$files = array_merge(glob(__DIR__ . '/unit/*.php'), glob(__DIR__ . '/integration/*.php'));
$totals = ['pass' => 0, 'fail' => 0];
$failures = [];

foreach ($files as $file) {
    if ($filter !== '' && !str_contains(basename($file), $filter)) {
        continue;
    }
    $GLOBALS['__tests'] = [];
    require $file;
    $suite = basename(dirname($file)) . '/' . basename($file, '.php');
    echo "\n$suite\n";
    foreach ($GLOBALS['__tests'] as [$name, $fn]) {
        reset_test_db();
        $_SESSION = [];
        $GLOBALS['__old'] = [];
        $GLOBALS['__config_override'] = [];
        try {
            $fn();
            $totals['pass']++;
            echo "  PASS  $name\n";
        } catch (Throwable $t) {
            $totals['fail']++;
            $where = $t instanceof AssertionFailed ? '' : ' (' . $t::class . ' at ' . basename($t->getFile()) . ':' . $t->getLine() . ')';
            $failures[] = "$suite: $name\n        " . $t->getMessage() . $where;
            echo "  FAIL  $name\n        " . $t->getMessage() . $where . "\n";
        } finally {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
        }
    }
}

echo "\n" . str_repeat('-', 60) . "\n";
echo "Passed: {$totals['pass']}   Failed: {$totals['fail']}\n";
foreach ($failures as $f) {
    echo "  FAILED $f\n";
}
exit($totals['fail'] > 0 ? 1 : 0);
