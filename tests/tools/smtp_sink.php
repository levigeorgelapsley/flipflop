<?php
declare(strict_types=1);

/**
 * A tiny SMTP server for the automated tests only. It accepts every message on 127.0.0.1:2525
 * and writes it to tests/e2e/out/mail/<time>-<n>.eml. It never relays anything anywhere.
 *   php tests/tools/smtp_sink.php [port]
 * Send "REJECT" as the recipient's local part (reject@...) to get a 550 error, for failure tests.
 */

$port = (int) ($argv[1] ?? 2525);
$dir = dirname(__DIR__) . '/e2e/out/mail';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
$server = @stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "smtp_sink: cannot listen on $port: $errstr\n");
    exit(1);
}
fwrite(STDOUT, "ready\n");
$n = 0;
while (true) {
    $c = @stream_socket_accept($server, -1);
    if (!$c) {
        continue;
    }
    stream_set_timeout($c, 10);
    $say = fn(string $s) => fwrite($c, $s . "\r\n");
    $say('220 sink.test ESMTP test sink');
    $rcpt = [];
    while (($line = fgets($c, 4096)) !== false) {
        $cmd = strtoupper(substr(trim($line), 0, 4));
        if ($cmd === 'EHLO' || $cmd === 'HELO') {
            fwrite($c, "250-sink.test\r\n250 8BITMIME\r\n");
        } elseif ($cmd === 'MAIL') {
            $rcpt = [];
            $say('250 OK');
        } elseif ($cmd === 'RCPT') {
            if (stripos($line, '<reject@') !== false) {
                $say('550 No such user here');
            } else {
                $rcpt[] = trim(substr(trim($line), 8));
                $say('250 OK');
            }
        } elseif ($cmd === 'DATA') {
            $say('354 End data with <CR><LF>.<CR><LF>');
            $data = '';
            while (($l = fgets($c, 8192)) !== false && rtrim($l, "\r\n") !== '.') {
                $data .= $l;
            }
            $n++;
            file_put_contents(sprintf('%s/%s-%04d.eml', $dir, date('YmdHis'), $n), 'X-Sink-Rcpt: ' . implode(',', $rcpt) . "\r\n" . $data);
            $say('250 OK queued');
        } elseif ($cmd === 'QUIT') {
            $say('221 Bye');
            break;
        } elseif ($cmd === 'RSET' || $cmd === 'NOOP') {
            $say('250 OK');
        } else {
            $say('502 Not implemented');
        }
    }
    fclose($c);
}
