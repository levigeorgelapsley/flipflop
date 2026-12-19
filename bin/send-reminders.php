<?php
declare(strict_types=1);

/**
 * Sends appointment reminders that are due and retries emails still waiting in the email log.
 * Run it every 15 minutes, for example with Windows Task Scheduler:
 *   C:\xampp\php\php.exe C:\path\to\paws-beaks-hooves-vet-clinic\bin\send-reminders.php
 * It prints what it did and never prints email addresses or message text.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

$reminders = send_due_reminders();
[$sent, $failed, $waiting] = deliver_pending_emails();
printf("%s  reminders created: %d · emails sent: %d · failed: %d · still waiting: %d%s\n",
    date('Y-m-d H:i'), $reminders, $sent, $failed, $waiting, mail_configured() ? '' : ' (outgoing email is not set up in config/config.php)');
