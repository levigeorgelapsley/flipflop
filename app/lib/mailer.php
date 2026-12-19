<?php
declare(strict_types=1);

// Notification system (Figure 27): every email is queued in email_logs, then sent over SMTP and marked sent or failed.
// SMTP details come only from config/config.php ('mail'). While the host is empty, emails stay queued and
// bin/send-reminders.php (or the Retry button in Settings) sends them once SMTP has been set up.

const EMAIL_TYPES = [
    'verification' => 'Account confirmation',
    'appointment_confirmation' => 'Appointment confirmation',
    'appointment_status' => 'Appointment update',
    'appointment_reminder' => 'Appointment reminder',
    'billing_statement' => 'Billing statement',
    'payment_receipt' => 'Payment receipt',
    'low_stock_alert' => 'Low stock alert',
];

function mail_configured(): bool
{
    return trim((string) (config('mail')['host'] ?? '')) !== '';
}

/**
 * Sample and test accounts use example.* addresses (example.com, example.sample, example.test, ...), which can
 * never receive mail. Sending to one only bounces back into the clinic's own inbox, so the
 * mailer skips them and logs them as skipped. Matched by domain: "myexample.com" is a real domain and is sent.
 */
function is_example_address(string $email): bool
{
    return (bool) preg_match('/@(?:[a-z0-9-]+\.)*example\.[a-z0-9-]+$/i', trim($email));
}

/**
 * Whether example.* addresses are skipped. On everywhere except the automated tests, whose local test mailbox
 * receives them on purpose. Pass a value to change it (tests only); returns the previous value.
 */
function mail_skips_example_addresses(?bool $set = null): bool
{
    static $skip = null;
    $skip ??= !in_array(app_env(), ['test', 'e2e'], true);
    $was = $skip;
    if ($set !== null) {
        $skip = $set;
    }
    return $was;
}

/** One line, no control characters: keeps user text from adding email headers. */
function mail_header_safe(string $s): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s));
}

/** Queue an email and try to send it straight away. Returns the email_logs id. Never throws for send problems. */
function send_email(string $type, ?int $userId, string $to, string $subject, string $message, ?int $referenceId = null): int
{
    if (!isset(EMAIL_TYPES[$type])) {
        throw new InvalidArgumentException("Unknown email type $type");
    }
    $id = insert('email_logs', [
        'user_id' => $userId, 'recipient_email' => mb_substr(mail_header_safe($to), 0, 100), 'email_type' => $type,
        'reference_id' => $referenceId, 'subject' => mb_substr(mail_header_safe($subject), 0, 255), 'message' => $message, 'status' => 'queued',
    ]);
    deliver_email($id);
    return $id;
}

/** Try to send one queued (or failed) email. Returns its new status. */
function deliver_email(int $id): string
{
    $log = q_row('SELECT * FROM email_logs WHERE email_log_id = ?', [$id]);
    if (!$log || $log['status'] === 'sent' || $log['status'] === 'skipped') {
        return $log['status'] ?? 'missing';
    }
    if (mail_skips_example_addresses() && is_example_address($log['recipient_email'])) {
        update('email_logs', ['status' => 'skipped', 'error_message' => 'Not sent: example.* addresses belong to sample accounts and cannot receive email.'], 'email_log_id = ?', [$id]);
        return 'skipped';
    }
    if (!mail_configured()) {
        update('email_logs', ['status' => 'queued', 'error_message' => 'Waiting: outgoing email (SMTP) is not set up yet.'], 'email_log_id = ?', [$id]);
        return 'queued';
    }
    if (!filter_var($log['recipient_email'], FILTER_VALIDATE_EMAIL)) {
        update('email_logs', ['status' => 'failed', 'error_message' => 'The email address is not valid.'], 'email_log_id = ?', [$id]);
        return 'failed';
    }
    try {
        smtp_send($log['recipient_email'], $log['subject'], $log['message']);
        update('email_logs', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'), 'error_message' => null], 'email_log_id = ?', [$id]);
        return 'sent';
    } catch (Throwable $e) {
        // The email log shows "failed" with the reason; PHP's error log keeps it too, for whoever debugs SMTP.
        error_log(sprintf('Paws: email %d to %s failed: %s', $id, $log['recipient_email'], $e->getMessage()));
        update('email_logs', ['status' => 'failed', 'error_message' => mb_substr($e->getMessage(), 0, 1000)], 'email_log_id = ?', [$id]);
        return 'failed';
    }
}

/** Send every email still waiting (queued, or failed within the last day). Returns [sent, failed, waiting]. */
function deliver_pending_emails(int $limit = 50): array
{
    $counts = ['sent' => 0, 'failed' => 0, 'queued' => 0];
    $ids = q_all("SELECT email_log_id FROM email_logs WHERE status = 'queued' OR (status = 'failed' AND created_at >= NOW() - INTERVAL 1 DAY) ORDER BY email_log_id LIMIT " . (int) $limit);
    foreach ($ids as $r) {
        $s = deliver_email((int) $r['email_log_id']);
        $counts[$s] = ($counts[$s] ?? 0) + 1;
    }
    return [$counts['sent'], $counts['failed'], $counts['queued']];
}

/** Minimal SMTP client: STARTTLS / SSL / none, AUTH LOGIN, one recipient, UTF-8 plain text. */
function smtp_send(string $to, string $subject, string $body): void
{
    $c = config('mail');
    $host = (string) $c['host'];
    $port = (int) ($c['port'] ?? 587);
    $enc = strtolower((string) ($c['encryption'] ?? 'tls'));
    $timeout = (int) ($c['timeout'] ?? 15);
    $from = setting('mail_from_email') ?: (string) ($c['from_email'] ?: $c['username']);   // Settings › Notifications, else config
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The sender address is not set or not valid. Set it in Settings › Notifications or as mail.from_email in config/config.php.');
    }
    $fromName = setting('mail_from_name', (string) ($c['from_name'] ?? ''));

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        throw new RuntimeException("Could not connect to the mail server $host:$port ($errstr).");
    }
    stream_set_timeout($fp, $timeout);
    try {
        $read = function (int ...$ok) use ($fp): string {
            $all = '';
            while (($line = fgets($fp, 1024)) !== false) {
                $all .= $line;
                if (strlen($line) < 4 || $line[3] === ' ') {
                    break;
                }
            }
            if ($all === '') {
                throw new RuntimeException('The mail server did not answer in time.');
            }
            if (!in_array((int) substr($all, 0, 3), $ok, true)) {
                throw new RuntimeException('Mail server said: ' . trim($all));
            }
            return $all;
        };
        $cmd = function (string $line, int ...$ok) use ($fp, $read): string {
            fwrite($fp, $line . "\r\n");
            return $read(...$ok);
        };
        $helo = preg_replace('/[^A-Za-z0-9.-]/', '', parse_url((string) config('app')['base_url'], PHP_URL_HOST) ?: 'localhost');

        $read(220);
        $ehlo = $cmd("EHLO $helo", 250);
        if ($enc === 'tls') {
            if (stripos($ehlo, 'STARTTLS') === false) {
                throw new RuntimeException('The mail server does not offer STARTTLS. Check mail.encryption in config/config.php.');
            }
            $cmd('STARTTLS', 220);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('Could not start an encrypted connection with the mail server.');
            }
            $cmd("EHLO $helo", 250);
        }
        if ((string) ($c['username'] ?? '') !== '') {
            $cmd('AUTH LOGIN', 334);
            $cmd(base64_encode((string) $c['username']), 334);
            $cmd(base64_encode((string) $c['password']), 235);
        }
        $cmd("MAIL FROM:<$from>", 250);
        $cmd('RCPT TO:<' . mail_header_safe($to) . '>', 250, 251);
        $cmd('DATA', 354);

        $enc8 = fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $headers = [
            'Date: ' . date('r'),
            'From: ' . ($fromName !== '' ? $enc8(mail_header_safe($fromName)) . ' ' : '') . "<$from>",
            'To: <' . mail_header_safe($to) . '>',
            'Subject: ' . $enc8(mail_header_safe($subject)),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . ($helo ?: 'localhost') . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $data = implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $body))), 76, "\r\n")) . "\r\n.";
        $cmd($data, 250);
        try {
            $cmd('QUIT', 221);
        } catch (Throwable) {
            // The message is already accepted; a rude goodbye does not matter.
        }
    } finally {
        fclose($fp);
    }
}

/** Plain-text email body with the clinic's sign-off. */
function email_body(string $greetingName, array $paragraphs): string
{
    $clinic = setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic');
    $contact = array_filter([setting('clinic_address'), setting('clinic_contact_number'), setting('clinic_email')]);
    return "Hello $greetingName,\n\n" . implode("\n\n", $paragraphs) . "\n\nThank you,\n$clinic" . ($contact ? "\n" . implode(' · ', $contact) : '') . "\n";
}

/** Absolute link for emails. */
function absolute_url(string $path = ''): string
{
    return rtrim((string) config('app')['base_url'], '/') . '/' . ltrim($path, '/');
}

function last_email_id(): int
{
    return (int) q_value('SELECT COALESCE(MAX(email_log_id), 0) FROM email_logs');
}

/** What happened to the email(s) created after $beforeId, as a sentence for a flash message. */
function email_note(int $beforeId, string $who = 'the owner'): string
{
    $statuses = array_column(q_all('SELECT status FROM email_logs WHERE email_log_id > ?', [$beforeId]), 'status');
    if (!$statuses) {
        return '';
    }
    if (in_array('failed', $statuses, true)) {
        return " The email to $who could not be sent. See Settings › Email log.";
    }
    if (in_array('queued', $statuses, true)) {
        return " The email to $who will be sent once outgoing email is set up.";
    }
    if (!in_array('sent', $statuses, true)) {   // only skipped ones
        return " No email was sent: $who has a sample (example.*) address.";
    }
    return " An email was sent to $who.";
}
