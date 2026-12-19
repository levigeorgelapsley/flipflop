<?php
declare(strict_types=1);

/** Errors a user can act on; shown as a message, never as a crash. */
class UserError extends RuntimeException
{
    public function __construct(string $message, public array $fieldErrors = [])
    {
        parent::__construct($message);
    }
}

class HttpError extends RuntimeException {}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    }
    return $base;
}

function url(string $path = '/', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    $query = array_filter($query, fn($v) => $v !== null && $v !== '');
    return $query ? $u . '?' . http_build_query($query) : $u;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/assets/' . $path;
    $v = is_file($file) ? substr((string) filemtime($file), -6) : '0';
    return url('assets/' . $path) . '?v=' . $v;
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path, $query)), true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, mixed $default = ''): mixed
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function query_param(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** Keep the submitted form values so a form can be shown again with errors. */
function old(string $key, mixed $default = ''): mixed
{
    return $GLOBALS['__old'][$key] ?? $default;
}

function render(string $view, array $data = [], string $layout = 'layout'): string
{
    $data['__view'] = $view;
    $content = render_partial($view, $data);
    if ($layout === '') {
        return $content;
    }
    return render_partial($layout, $data + ['content' => $content]);
}

function render_partial(string $view, array $data = []): string
{
    $file = APP_ROOT . '/app/views/' . $view . '.php';
    if (!is_file($file)) {
        throw new RuntimeException("View not found: $view");
    }
    // The template sees only its data: no local variable here can shadow a value such as $view.
    $include = static function () {
        extract(func_get_arg(1));
        include func_get_arg(0);
    };
    ob_start();
    try {
        $include($file, $data);
    } catch (Throwable $t) {
        ob_end_clean();
        throw $t;
    }
    return (string) ob_get_clean();
}

function json_response(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function abort(int $status, string $message = ''): never
{
    throw new HttpError($message, $status);
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

/**
 * The visitor sees only the friendly message; the details go to PHP's error log
 * (XAMPP: C:\xampp\php\logs\php_error_log, or C:\xampp\apache\logs\error.log when that folder is missing)
 * and, with the stack trace, to storage/logs/app.log.
 * Logging must never stop the friendly page from showing, so a failed write is reported, not thrown.
 */
function log_error(Throwable $err): void
{
    $where = ($_SERVER['REQUEST_METHOD'] ?? 'CLI') . ' ' . ($_SERVER['REQUEST_URI'] ?? '');
    error_log(sprintf('Paws: %s: %s in %s:%d (%s)', $err::class, $err->getMessage(), $err->getFile(), $err->getLine(), $where));
    try {
        $line = sprintf("[%s] %s %s: %s in %s:%d\n%s\n", date('c'), $where, $err::class, $err->getMessage(), $err->getFile(), $err->getLine(), $err->getTraceAsString());
        if (@file_put_contents(storage_dir('logs') . '/app.log', $line, FILE_APPEND | LOCK_EX) === false) {
            error_log('Paws: could not write storage/logs/app.log');
        }
    } catch (Throwable $logErr) {
        error_log('Paws: could not write storage/logs/app.log: ' . $logErr->getMessage());
    }
}
