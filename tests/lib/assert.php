<?php
declare(strict_types=1);

class AssertionFailed extends RuntimeException {}

function test(string $name, callable $fn): void
{
    $GLOBALS['__tests'][] = [$name, $fn];
}

function fail(string $message): never
{
    throw new AssertionFailed($message);
}

function assert_eq(mixed $expected, mixed $actual, string $what = 'value'): void
{
    if ($expected != $actual || (is_bool($expected) && $expected !== $actual)) {
        fail("$what: expected " . show($expected) . ', got ' . show($actual));
    }
}

function assert_same(mixed $expected, mixed $actual, string $what = 'value'): void
{
    if ($expected !== $actual) {
        fail("$what: expected " . show($expected) . ', got ' . show($actual));
    }
}

function assert_true(mixed $cond, string $what): void
{
    if ($cond !== true) {
        fail("expected true: $what (got " . show($cond) . ')');
    }
}

function assert_false(mixed $cond, string $what): void
{
    if ($cond !== false) {
        fail("expected false: $what (got " . show($cond) . ')');
    }
}

function assert_contains(string $needle, string $haystack, string $what = 'text'): void
{
    if (!str_contains($haystack, $needle)) {
        fail("$what does not contain " . show($needle) . ' — got: ' . show(mb_substr(strip_tags($haystack), 0, 300)));
    }
}

function assert_not_contains(string $needle, string $haystack, string $what = 'text'): void
{
    if (str_contains($haystack, $needle)) {
        fail("$what should not contain " . show($needle));
    }
}

/** Expect $fn to throw. Optionally check the field that the UserError names. */
function assert_throws(string $class, callable $fn, ?string $field = null, ?string $messagePart = null): Throwable
{
    try {
        $fn();
    } catch (Throwable $t) {
        if (!$t instanceof $class) {
            fail("expected $class, got " . $t::class . ': ' . $t->getMessage());
        }
        if ($field !== null) {
            $fields = $t instanceof UserError ? $t->fieldErrors : [];
            if (!array_key_exists($field, $fields)) {
                fail("expected an error on field '$field'; errors were " . show($fields) . ' message: ' . $t->getMessage());
            }
        }
        if ($messagePart !== null) {
            $all = $t->getMessage() . ' ' . implode(' ', $t instanceof UserError ? $t->fieldErrors : []);
            if (!str_contains($all, $messagePart)) {
                fail("expected message containing " . show($messagePart) . ', got ' . show($all));
            }
        }
        return $t;
    }
    fail("expected $class to be thrown");
}

function show(mixed $v): string
{
    return is_string($v) ? '"' . $v . '"' : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Runs $fn with PHP's error_log pointed at a temporary file; returns what was logged. */
function capture_error_log(callable $fn): string
{
    $file = tempnam(sys_get_temp_dir(), 'paws-log');
    $old = ini_set('error_log', $file);
    try {
        $fn();
    } finally {
        ini_set('error_log', (string) $old);
    }
    $logged = (string) file_get_contents($file);
    @unlink($file);
    return $logged;
}
