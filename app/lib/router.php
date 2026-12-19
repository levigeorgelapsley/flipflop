<?php
declare(strict_types=1);

$GLOBALS['__routes'] = [];

function route(string $method, string $pattern, callable $handler): void
{
    $GLOBALS['__routes'][] = [$method, $pattern, $handler];
}

function dispatch(string $method, string $path): string
{
    $path = '/' . trim($path, '/');
    $allowed = false;
    foreach ($GLOBALS['__routes'] as [$m, $pattern, $handler]) {
        $regex = '#^' . preg_replace(['#\{id\}#', '#\{token\}#'], ['(\d{1,18})', '([A-Za-z0-9_\-\.]{1,400})'], $pattern) . '$#';
        if (!preg_match($regex, $path, $match)) {
            continue;
        }
        if ($m !== $method) {
            $allowed = true;
            continue;
        }
        array_shift($match);
        if ($method === 'POST') {
            csrf_check();
        }
        return (string) $handler(...$match);
    }
    abort($allowed ? 405 : 404, $allowed ? 'That action is not allowed here.' : 'Page not found.');
}

function with_form(callable $onSubmit, callable $showForm): string
{
    if (!is_post()) {
        return $showForm([], []);
    }
    try {
        return (string) $onSubmit();
    } catch (UserError $err) {
        $GLOBALS['__old'] = $_POST;
        http_response_code(422);
        return $showForm($err->fieldErrors, ['message' => $err->getMessage()]);
    }
}
