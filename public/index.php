<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

$secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off');
session_name('paws_' . substr(md5(base_path()), 0, 6));
session_set_cookie_params([
    'lifetime' => 0,
    'path' => (base_path() ?: '') . '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '28800');
session_start();

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = base_path();
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}
if ($path === '/index.php') {
    $path = '/';
}

try {
    $html = dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', rawurldecode($path));
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
} catch (HttpError $err) {
    $status = $err->getCode() ?: 500;
    http_response_code($status);
    $title = str_starts_with($err->getMessage(), 'Your session expired') ? 'Session expired' : error_title($status);
    echo render('errors/error', ['title' => $title, 'status' => $status, 'message' => $err->getMessage()], current_user() ? 'layout' : 'layout_public');
} catch (UserError $err) {
    http_response_code(422);
    echo render('errors/error', ['title' => 'Please check your entry', 'status' => 422, 'message' => $err->getMessage()], current_user() ? 'layout' : 'layout_public');
} catch (Throwable $err) {
    log_error($err);
    http_response_code(500);
    echo render('errors/error', ['title' => 'Something went wrong', 'status' => 500, 'message' => 'The page could not be loaded. Nothing was saved. Try again, and if it keeps happening, tell the administrator.'], 'layout_public');
}

function error_title(int $status): string
{
    return match ($status) {
        403 => 'No access',
        404 => 'Page not found',
        405 => 'Not allowed',
        default => 'Something went wrong',
    };
}
