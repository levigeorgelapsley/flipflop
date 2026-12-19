<?php
declare(strict_types=1);


if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

$reminders = send_due_reminders();
[$sent, $failed, $waiting] = deliver_pending_emails();
printf("%s  reminders created: %d · emails sent: %d · failed: %d · still waiting: %d%s\n",
    date('Y-m-d H:i'), $reminders, $sent, $failed, $waiting, mail_configured() ? '' : ' (outgoing email is not set up in config/config.php)');
