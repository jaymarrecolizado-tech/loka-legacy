<?php
/**
 * Queue the Sunday–Saturday gas voucher utilization report.
 * HTTP: /?page=cron&action=gas-weekly&key=SECRET
 * Sends on the preferred weekday and clock time (Asia/Manila) when auto-email is on.
 */

if (php_sapi_name() === 'cli') {
    require_once __DIR__ . '/../includes/harden_logs.php';
    require_once __DIR__ . '/../config/bootstrap.php';
}

require_once __DIR__ . '/../includes/gas_voucher_weekly.php';

/**
 * @return array{queued:int,skipped:string}
 */
function gasVoucherSendWeeklyUsedReport(string $start, string $end, bool $force = false): array
{
    if (!$force) {
        $settings = gasVoucherUsedSettings();
        if ((int) ($settings->auto_saturday ?? 1) !== 1) {
            return ['queued' => 0, 'skipped' => 'auto_off'];
        }
        $already = db()->fetch('SELECT week_end FROM gas_voucher_weekly_sends WHERE week_end = ?', [$end]);
        if ($already) {
            return ['queued' => 0, 'skipped' => 'already_sent'];
        }
    }

    $data = gasVoucherWeeklyReportData($start, $end);
    $body = gasVoucherWeeklyReportHtml($data, true);
    $subject = 'LOKA weekly gas voucher report ' . date('M j', strtotime($start)) . '–' . date('M j, Y', strtotime($end));
    $recipients = gasVoucherWeeklyRecipientUsers();
    $queue = new EmailQueue();
    $queued = 0;
    foreach ($recipients as $user) {
        $queue->queue(
            (string) $user->email,
            $subject,
            $body,
            (string) $user->name,
            'gas_voucher_weekly_used',
            6
        );
        $queued++;
    }

    db()->query(
        'INSERT INTO gas_voucher_weekly_sends (week_end, sent_at, queued) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE sent_at = VALUES(sent_at), queued = VALUES(queued)',
        [$end, date(DATETIME_FORMAT), $queued]
    );

    return ['queued' => $queued, 'skipped' => ''];
}

/**
 * @return array{queued:int,skipped:string}
 */
function processGasVoucherWeeklyReport(): array
{
    $tz = new DateTimeZone('Asia/Manila');
    $now = new DateTimeImmutable('now', $tz);
    $settings = gasVoucherUsedSettings();
    $sendDay = gasVoucherWeeklySendWeekday($settings);
    $sendTime = gasVoucherWeeklySendTime($settings);
    if ((int) $now->format('w') !== $sendDay) {
        return ['queued' => 0, 'skipped' => 'not_send_day'];
    }
    if (!gasVoucherWeeklyDueToSend($now, $sendDay, $sendTime)) {
        return ['queued' => 0, 'skipped' => 'not_send_time'];
    }
    $bounds = gasVoucherWeekBounds($now->format('Y-m-d'));
    return gasVoucherSendWeeklyUsedReport($bounds['start'], $bounds['end'], false);
}
