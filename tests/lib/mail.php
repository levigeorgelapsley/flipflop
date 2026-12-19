<?php
declare(strict_types=1);

// Read what the test SMTP sink (tests/tools/smtp_sink.php) received.

function sink_dir(): string
{
    return dirname(__DIR__) . '/e2e/out/mail';
}

function clear_sink(): void
{
    foreach (glob(sink_dir() . '/*.eml') ?: [] as $f) {
        unlink($f);
    }
}

/** Messages received, oldest first: [['to' => ..., 'subject' => ..., 'body' => ...], ...] */
function sink_messages(): array
{
    $out = [];
    $files = glob(sink_dir() . '/*.eml') ?: [];
    sort($files);
    foreach ($files as $f) {
        [$head, $body] = array_pad(explode("\r\n\r\n", (string) file_get_contents($f), 2), 2, '');
        preg_match('/^X-Sink-Rcpt: <?([^>\r\n]*)>?/m', $head, $to);
        preg_match('/^Subject: (.*)$/m', $head, $sub);
        $out[] = ['to' => $to[1] ?? '', 'subject' => iconv_mime_decode(trim($sub[1] ?? ''), 0, 'UTF-8'), 'body' => (string) base64_decode(preg_replace('/\s+/', '', $body)), 'raw' => $head];
    }
    return $out;
}

/**
 * Start the SMTP sink for this test run (stopped by the caller with proc_terminate).
 * If something already listens on the port, assume it is a sink left by another run and use it.
 */
function start_sink(int $port = 2525)
{
    $probe = @stream_socket_client("tcp://127.0.0.1:$port", $e, $s, 0.5);
    if ($probe) {
        fclose($probe);
        return null;
    }
    $proc = proc_open([PHP_BINARY, dirname(__DIR__) . '/tools/smtp_sink.php', (string) $port], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc) || trim((string) fgets($pipes[1])) !== 'ready') {
        throw new RuntimeException('Could not start the test SMTP sink on port ' . $port);
    }
    return $proc;
}
