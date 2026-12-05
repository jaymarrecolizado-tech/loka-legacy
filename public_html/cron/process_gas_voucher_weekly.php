<?php
/**
 * Queue the Sunday–Saturday used gas voucher report.
 * HTTP: /?page=cron&action=gas-weekly&key=SECRET  (skips unless Saturday when auto is on)
 */

if (php_sapi_name() === 'cli') {
    require_once __DIR__ . '/../includes/harden_logs.php';
    require_once __DIR__ . '/../config/bootstrap.php';
}

require_once __DIR__ . '/../includes/gas_voucher_used.php';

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

    $rows = gasVoucherUsedReportRows($start, $end);
    $recipients = gasVoucherWeeklyRecipientUsers();
    $count = count($rows);
    $liters = 0.0;
    foreach ($rows as $r) {
        $liters += (float) ($r->actual_liters ?? 0);
    }

    $lines = '';
    foreach ($rows as $r) {
        $lines .= '<tr>'
            . '<td>' . e(date('M j, Y', strtotime((string) $r->date_withdrawn))) . '</td>'
            . '<td>' . e((string) $r->voucher_no) . '</td>'
            . '<td>' . e((string) $r->vehicle_plate) . ' / ' . e((string) $r->driver_name) . '</td>'
            . '<td>' . e(number_format((float) $r->actual_liters, 2)) . ' L</td>'
            . '<td>' . e((string) ($r->verified_by_name ?? '—')) . '</td>'
            . '</tr>';
    }
    if ($lines === '') {
        $lines = '<tr><td colspan="5">No used vouchers this week.</td></tr>';
    }

    $link = rtrim((string) APP_URL, '/') . '/?page=gas-vouchers&action=used-report&week_end=' . urlencode($end);
    $body = '<p>Used gas vouchers for <strong>' . e(date('M j, Y', strtotime($start)))
        . '</strong> through <strong>' . e(date('M j, Y', strtotime($end)))
        . '</strong> (Sunday–Saturday, Asia/Manila).</p>'
        . '<p>' . (int) $count . ' voucher(s), ' . e(number_format($liters, 2)) . ' actual liters.</p>'
        . '<table border="1" cellpadding="6" cellspacing="0" width="100%">'
        . '<tr><th>Date used</th><th>Voucher</th><th>Plate / driver</th><th>Liters</th><th>Verified by</th></tr>'
        . $lines . '</table>'
        . '<p><a href="' . e($link) . '">Open the used-voucher report</a></p>';

    $subject = 'LOKA used gas vouchers ' . date('M j', strtotime($start)) . '–' . date('M j, Y', strtotime($end));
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
    if ((int) $now->format('w') !== 6) {
        return ['queued' => 0, 'skipped' => 'not_saturday'];
    }
    $bounds = gasVoucherWeekBounds($now->format('Y-m-d'));
    return gasVoucherSendWeeklyUsedReport($bounds['start'], $bounds['end'], false);
}
