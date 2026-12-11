<?php
/**
 * Gas voucher utilization report for a date range (default: Sunday–Saturday week, Asia/Manila).
 * Same payload for the screen, CSV/PDF extract, and scheduled email.
 */

require_once __DIR__ . '/gas_voucher_used.php';

function gasVoucherWeekdayNames(): array
{
    return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
}

function gasVoucherClampWeekday($value): int
{
    if ($value === '' || $value === null) {
        return 6;
    }
    $n = (int) $value;
    return ($n >= 0 && $n <= 6) ? $n : 6;
}

function gasVoucherWeeklySendWeekday(?object $settings = null): int
{
    $settings = $settings ?? (function_exists('db') ? gasVoucherUsedSettings() : (object) []);
    return gasVoucherClampWeekday($settings->send_weekday ?? 6);
}

function gasVoucherClampSendTime($value): string
{
    $value = trim((string) $value);
    if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m)) {
        $hour = (int) $m[1];
        $minute = (int) $m[2];
        if ($hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59) {
            return sprintf('%02d:%02d', $hour, $minute);
        }
    }
    return '08:00';
}

function gasVoucherWeeklySendTime(?object $settings = null): string
{
    $settings = $settings ?? (function_exists('db') ? gasVoucherUsedSettings() : (object) []);
    return gasVoucherClampSendTime($settings->send_time ?? '08:00');
}

function gasVoucherWeeklySendTimeLabel(string $hhmm): string
{
    $t = DateTimeImmutable::createFromFormat('H:i', gasVoucherClampSendTime($hhmm), new DateTimeZone('Asia/Manila'));
    return $t ? $t->format('g:i A') : gasVoucherClampSendTime($hhmm);
}

function gasVoucherWeeklyDueToSend(DateTimeImmutable $now, int $sendDay, string $sendTime): bool
{
    if ((int) $now->format('w') !== gasVoucherClampWeekday($sendDay)) {
        return false;
    }
    $sendTime = gasVoucherClampSendTime($sendTime);
    $due = $now->setTime((int) substr($sendTime, 0, 2), (int) substr($sendTime, 3, 2), 0);
    return $now >= $due;
}

function gasVoucherUtilizationRate(int $approved, int $approvedAndUsed): ?float
{
    if ($approved <= 0) {
        return null;
    }
    return round($approvedAndUsed / $approved * 100, 1);
}

function gasVoucherApprovalRate(int $approved, int $rejected): ?float
{
    $den = $approved + $rejected;
    if ($den <= 0) {
        return null;
    }
    return round($approved / $den * 100, 1);
}

function gasVoucherWeeklyPct(?float $value): string
{
    return $value === null ? '—' : number_format($value, 1) . '%';
}

function gasVoucherYmd(?string $value): ?string
{
    $value = trim((string) $value);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila'));
    if (!$d || $d->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
}

/**
 * @return array{start:string,end:string,preset:string,is_week:bool}
 */
function gasVoucherWeeklyResolveRange(
    ?string $start = null,
    ?string $end = null,
    ?string $preset = null,
    ?string $weekEnd = null
): array {
    $tz = new DateTimeZone('Asia/Manila');
    $today = (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0);
    $preset = (string) ($preset ?? '');
    $start = gasVoucherYmd($start);
    $end = gasVoucherYmd($end);
    $weekEnd = gasVoucherYmd($weekEnd);

    if ($preset === 'this_week' || ($preset === '' && $start === null && $end === null && $weekEnd === null)) {
        $bounds = gasVoucherWeekBounds($today->format('Y-m-d'));
        return gasVoucherWeeklyClampRange($bounds['start'], $bounds['end'], 'this_week');
    }
    if ($preset === 'last_week') {
        $bounds = gasVoucherWeekBounds($today->modify('-7 days')->format('Y-m-d'));
        return gasVoucherWeeklyClampRange($bounds['start'], $bounds['end'], 'last_week');
    }
    if ($preset === 'mtd') {
        return gasVoucherWeeklyClampRange($today->format('Y-m-01'), $today->format('Y-m-d'), 'mtd');
    }
    if ($preset === 'last30') {
        return gasVoucherWeeklyClampRange($today->modify('-29 days')->format('Y-m-d'), $today->format('Y-m-d'), 'last30');
    }
    if ($preset === 'qtd') {
        $qStartMonth = (int) (floor(((int) $today->format('n') - 1) / 3) * 3) + 1;
        $qStart = $today->setDate((int) $today->format('Y'), $qStartMonth, 1)->format('Y-m-d');
        return gasVoucherWeeklyClampRange($qStart, $today->format('Y-m-d'), 'qtd');
    }
    if ($weekEnd !== null && $start === null) {
        $bounds = gasVoucherWeekBounds($weekEnd);
        return gasVoucherWeeklyClampRange($bounds['start'], $bounds['end'], 'custom');
    }
    if ($start === null) {
        $bounds = gasVoucherWeekBounds($today->format('Y-m-d'));
        $start = $bounds['start'];
    }
    if ($end === null) {
        $end = $today->format('Y-m-d');
    }
    return gasVoucherWeeklyClampRange($start, $end, $preset === '' ? 'custom' : $preset);
}

/**
 * @return array{start:string,end:string,preset:string,is_week:bool}
 */
function gasVoucherWeeklyClampRange(string $start, string $end, string $preset): array
{
    $tz = new DateTimeZone('Asia/Manila');
    $startDt = new DateTimeImmutable($start, $tz);
    $endDt = new DateTimeImmutable($end, $tz);
    if ($endDt < $startDt) {
        [$startDt, $endDt] = [$endDt, $startDt];
    }
    $today = (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0);
    $keepWeekEnd = in_array($preset, ['this_week', 'last_week'], true);
    if (!$keepWeekEnd) {
        if ($endDt > $today) {
            $endDt = $today;
        }
        if ($startDt > $today) {
            $startDt = $today;
        }
    }
    $maxEnd = $startDt->modify('+366 days');
    if ($endDt > $maxEnd) {
        $endDt = $maxEnd > $today ? $today : $maxEnd;
    }
    $start = $startDt->format('Y-m-d');
    $end = $endDt->format('Y-m-d');
    return [
        'start' => $start,
        'end' => $end,
        'preset' => $preset,
        'is_week' => gasVoucherWeeklyIsFullWeek($start, $end),
    ];
}

function gasVoucherWeeklyIsFullWeek(string $start, string $end): bool
{
    $bounds = gasVoucherWeekBounds($start);
    return $bounds['start'] === $start && $bounds['end'] === $end;
}

function gasVoucherWeeklyQuery(array $range): string
{
    return http_build_query([
        'start_date' => $range['start'],
        'end_date' => $range['end'],
        'preset' => $range['preset'],
    ]);
}

function gasVoucherWeeklyApprovedRows(string $start, string $end): array
{
    return db()->fetchAll(
        "SELECT gv.id, gv.voucher_no, gv.vehicle_plate, gv.driver_name, gv.gas_station,
                gv.fuel_type, gv.quantity, gv.unit, gv.fund_source, gv.approved_at, gv.utilized_at,
                u.name AS requester_name
         FROM gas_vouchers gv
         JOIN users u ON gv.requested_by_user_id = u.id
         WHERE gv.deleted_at IS NULL
           AND gv.status = 'approved'
           AND gv.approved_at IS NOT NULL
           AND DATE(gv.approved_at) BETWEEN ? AND ?
         ORDER BY gv.approved_at ASC, gv.voucher_no ASC",
        [$start, $end]
    );
}

function gasVoucherWeeklyRejectedRows(string $start, string $end): array
{
    return db()->fetchAll(
        "SELECT gv.id, gv.voucher_no, gv.vehicle_plate, gv.driver_name, gv.gas_station,
                gv.fuel_type, gv.fund_source, gv.rejected_at, gv.rejection_reason,
                u.name AS requester_name, rejector.name AS rejected_by_name
         FROM gas_vouchers gv
         JOIN users u ON gv.requested_by_user_id = u.id
         LEFT JOIN users rejector ON gv.rejected_by = rejector.id
         WHERE gv.deleted_at IS NULL
           AND gv.status = 'rejected'
           AND gv.rejected_at IS NOT NULL
           AND DATE(gv.rejected_at) BETWEEN ? AND ?
         ORDER BY gv.rejected_at ASC, gv.voucher_no ASC",
        [$start, $end]
    );
}

function gasVoucherWeeklyKpis(string $start, string $end): object
{
    $row = db()->fetch(
        "SELECT
            SUM(CASE WHEN DATE(gv.created_at) BETWEEN ? AND ? THEN 1 ELSE 0 END) AS submitted,
            SUM(CASE WHEN gv.approved_at IS NOT NULL AND DATE(gv.approved_at) BETWEEN ? AND ? THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN gv.status = 'rejected' AND gv.rejected_at IS NOT NULL AND DATE(gv.rejected_at) BETWEEN ? AND ? THEN 1 ELSE 0 END) AS rejected,
            SUM(CASE WHEN gv.status = 'approved' AND gv.approved_at IS NOT NULL AND DATE(gv.approved_at) BETWEEN ? AND ? AND gv.utilized_at IS NOT NULL THEN 1 ELSE 0 END) AS approved_and_used,
            SUM(CASE WHEN gv.status = 'approved' AND gv.utilized_at IS NULL THEN 1 ELSE 0 END) AS unused_backlog
         FROM gas_vouchers gv
         WHERE gv.deleted_at IS NULL",
        [$start, $end, $start, $end, $start, $end, $start, $end]
    );
    $k = $row ?: (object) [];
    $approved = (int) ($k->approved ?? 0);
    $rejected = (int) ($k->rejected ?? 0);
    $approvedUsed = (int) ($k->approved_and_used ?? 0);
    return (object) [
        'submitted' => (int) ($k->submitted ?? 0),
        'approved' => $approved,
        'rejected' => $rejected,
        'approved_and_used' => $approvedUsed,
        'unused_backlog' => (int) ($k->unused_backlog ?? 0),
        'utilization_rate' => gasVoucherUtilizationRate($approved, $approvedUsed),
        'approval_rate' => gasVoucherApprovalRate($approved, $rejected),
    ];
}

function gasVoucherWeeklyGroupCounts(array $rows, string $field): array
{
    $out = [];
    foreach ($rows as $row) {
        $label = trim((string) ($row->{$field} ?? ''));
        $label = $label !== '' ? $label : 'Unspecified';
        $out[$label] = ($out[$label] ?? 0) + 1;
    }
    arsort($out);
    return $out;
}

/**
 * @return array{start:string,end:string,kpis:object,used:array,approved:array,rejected:array,liters:float,amount:float,by_station:array,by_fund:array}
 */
function gasVoucherWeeklyReportData(string $start, string $end): array
{
    $used = gasVoucherUsedReportRows($start, $end);
    $liters = 0.0;
    $amount = 0.0;
    foreach ($used as $r) {
        $liters += (float) ($r->actual_liters ?? 0);
        $amount += (float) ($r->actual_amount ?? 0);
    }
    $kpis = gasVoucherWeeklyKpis($start, $end);
    $kpis->used = count($used);
    $kpis->liters = $liters;
    $kpis->amount = $amount;
    $kpis->avg_liters = $kpis->used > 0 ? round($liters / $kpis->used, 2) : null;
    $kpis->avg_amount = $kpis->used > 0 ? round($amount / $kpis->used, 2) : null;
    return [
        'start' => $start,
        'end' => $end,
        'kpis' => $kpis,
        'used' => $used,
        'approved' => gasVoucherWeeklyApprovedRows($start, $end),
        'rejected' => gasVoucherWeeklyRejectedRows($start, $end),
        'liters' => $liters,
        'amount' => $amount,
        'by_station' => gasVoucherWeeklyGroupCounts($used, 'gas_station'),
        'by_fund' => gasVoucherWeeklyGroupCounts($used, 'fund_source'),
        'is_week' => gasVoucherWeeklyIsFullWeek($start, $end),
    ];
}

function gasVoucherWeeklyRangeLabel(string $start, string $end): string
{
    return date('M j, Y', strtotime($start)) . ' through ' . date('M j, Y', strtotime($end));
}

function gasVoucherWeeklyShortRange(string $start, string $end): string
{
    $s = strtotime($start);
    $e = strtotime($end);
    if (date('Y-m', $s) === date('Y-m', $e)) {
        return date('M j', $s) . '–' . date('j', $e);
    }
    if (date('Y', $s) === date('Y', $e)) {
        return date('M j', $s) . ' – ' . date('M j', $e);
    }
    return date('M j, Y', $s) . ' – ' . date('M j, Y', $e);
}

function gasVoucherWeeklyTab(?string $tab): string
{
    $tab = (string) $tab;
    return in_array($tab, ['used', 'approved', 'rejected'], true) ? $tab : 'used';
}

function gasVoucherWeeklyHtmlTable(array $headers, array $bodyRows, string $empty, int $cols): string
{
    $head = '<tr>';
    foreach ($headers as $h) {
        $head .= '<th>' . e($h) . '</th>';
    }
    $head .= '</tr>';
    $body = '';
    foreach ($bodyRows as $cells) {
        $body .= '<tr>';
        foreach ($cells as $c) {
            $body .= '<td>' . $c . '</td>';
        }
        $body .= '</tr>';
    }
    if ($body === '') {
        $body = '<tr><td colspan="' . $cols . '">' . e($empty) . '</td></tr>';
    }
    return '<table border="1" cellpadding="6" cellspacing="0" width="100%">' . $head . $body . '</table>';
}

function gasVoucherWeeklyReportHtml(array $data, bool $withLink = true): string
{
    $start = $data['start'];
    $end = $data['end'];
    $k = $data['kpis'];
    $usedRows = [];
    foreach ($data['used'] as $r) {
        $usedRows[] = [
            e(date('M j, Y', strtotime((string) $r->date_withdrawn))),
            e((string) $r->voucher_no),
            e((string) ($r->receipt_no ?? '—')),
            e((string) $r->vehicle_plate) . ' / ' . e((string) $r->driver_name),
            e((string) ($r->gas_station ?? '—')),
            e(number_format((float) $r->actual_liters, 2)) . ' L',
            e(isset($r->actual_amount) && $r->actual_amount !== null && $r->actual_amount !== '' ? number_format((float) $r->actual_amount, 2) : '—'),
            e((string) ($r->verified_by_name ?? '—')),
        ];
    }
    $approvedRows = [];
    foreach ($data['approved'] as $r) {
        $approvedRows[] = [
            e(date('M j, Y g:i A', strtotime((string) $r->approved_at))),
            e((string) $r->voucher_no),
            e((string) $r->vehicle_plate) . ' / ' . e((string) $r->driver_name),
            e((string) ($r->gas_station ?? '—')),
            !empty($r->utilized_at) ? 'Used' : 'Unused',
        ];
    }
    $rejectedRows = [];
    foreach ($data['rejected'] as $r) {
        $rejectedRows[] = [
            e(date('M j, Y g:i A', strtotime((string) $r->rejected_at))),
            e((string) $r->voucher_no),
            e((string) $r->vehicle_plate) . ' / ' . e((string) $r->driver_name),
            e((string) ($r->rejected_by_name ?? '—')),
            e((string) ($r->rejection_reason ?: '—')),
        ];
    }
    $breakRows = [];
    foreach ($data['by_station'] as $label => $count) {
        $breakRows[] = [e((string) $label), (string) (int) $count];
    }
    $fundRows = [];
    foreach ($data['by_fund'] as $label => $count) {
        $fundRows[] = [e((string) $label), (string) (int) $count];
    }

    $scope = !empty($data['is_week']) ? 'Sunday–Saturday week, Asia/Manila' : 'Asia/Manila';
    $html = '<p>Gas voucher utilization for <strong>' . e(gasVoucherWeeklyRangeLabel($start, $end))
        . '</strong> (' . e($scope) . ').</p>'
        . '<table border="1" cellpadding="6" cellspacing="0" width="100%">'
        . '<tr><th>Submitted</th><th>Approved</th><th>Disapproved</th><th>Used</th><th>Unused backlog</th></tr>'
        . '<tr><td>' . (int) $k->submitted . '</td><td>' . (int) $k->approved . '</td><td>' . (int) $k->rejected
        . '</td><td>' . (int) $k->used . '</td><td>' . (int) $k->unused_backlog . '</td></tr></table>'
        . '<p><strong>Utilization rate:</strong> ' . e(gasVoucherWeeklyPct($k->utilization_rate))
        . ' of approvals in this period already used. '
        . '<strong>Approval rate:</strong> ' . e(gasVoucherWeeklyPct($k->approval_rate))
        . ' of decided vouchers in this period. '
        . '<strong>Actual liters:</strong> ' . e(number_format((float) $k->liters, 2))
        . ' · <strong>Actual amount:</strong> ₱' . e(number_format((float) $k->amount, 2))
        . ' · <strong>Avg liters:</strong> ' . ($k->avg_liters === null ? '—' : e(number_format((float) $k->avg_liters, 2)))
        . ' · <strong>Avg amount:</strong> ' . ($k->avg_amount === null ? '—' : '₱' . e(number_format((float) $k->avg_amount, 2)))
        . '</p>'
        . '<h3>Used in this period</h3>'
        . gasVoucherWeeklyHtmlTable(
            ['Date used', 'Voucher', 'Receipt no.', 'Plate / driver', 'Station', 'Liters', 'Amount', 'Verified by'],
            $usedRows,
            'No used vouchers in this period.',
            8
        )
        . '<h3>Approved in this period</h3>'
        . gasVoucherWeeklyHtmlTable(
            ['Approved', 'Voucher', 'Plate / driver', 'Station', 'Use'],
            $approvedRows,
            'No vouchers approved in this period.',
            5
        )
        . '<h3>Disapproved in this period</h3>'
        . gasVoucherWeeklyHtmlTable(
            ['Disapproved', 'Voucher', 'Plate / driver', 'By', 'Reason'],
            $rejectedRows,
            'No vouchers disapproved in this period.',
            5
        )
        . '<h3>Used vouchers by station</h3>'
        . gasVoucherWeeklyHtmlTable(['Station', 'Count'], $breakRows, 'No used vouchers in this period.', 2)
        . '<h3>Used vouchers by fund source</h3>'
        . gasVoucherWeeklyHtmlTable(['Fund source', 'Count'], $fundRows, 'No used vouchers in this period.', 2);

    if ($withLink) {
        $link = rtrim((string) APP_URL, '/') . '/?page=gas-vouchers&action=used-report&'
            . gasVoucherWeeklyQuery([
                'start' => $start,
                'end' => $end,
                'preset' => 'custom',
            ]);
        $html .= '<p><a href="' . e($link) . '">Open this report</a></p>';
    }
    return $html;
}

function gasVoucherWeeklySaveSettings(
    int $autoOn,
    int $weekday,
    string $clock,
    ?string $recipientJson,
    int $userId
): void {
    $now = date(DATETIME_FORMAT);
    $time = gasVoucherClampSendTime($clock) . ':00';
    if ($recipientJson !== null) {
        try {
            db()->query(
                'INSERT INTO gas_voucher_used_settings
                    (id, auto_saturday, send_weekday, send_time, recipient_user_ids, updated_by, updated_at)
                 VALUES (1, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                   send_weekday = VALUES(send_weekday),
                   send_time = VALUES(send_time),
                   recipient_user_ids = VALUES(recipient_user_ids),
                   updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$autoOn, $weekday, $time, $recipientJson, $userId, $now]
            );
            return;
        } catch (Throwable $e) {
            // Column missing until migration 071 runs.
        }
    }
    try {
        db()->query(
            'INSERT INTO gas_voucher_used_settings (id, auto_saturday, send_weekday, send_time, updated_by, updated_at)
             VALUES (1, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
               send_weekday = VALUES(send_weekday),
               send_time = VALUES(send_time),
               updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [$autoOn, $weekday, $time, $userId, $now]
        );
        return;
    } catch (Throwable $e) {
        try {
            db()->query(
                'INSERT INTO gas_voucher_used_settings (id, auto_saturday, send_weekday, updated_by, updated_at)
                 VALUES (1, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                   send_weekday = VALUES(send_weekday),
                   updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$autoOn, $weekday, $userId, $now]
            );
        } catch (Throwable $e2) {
            db()->query(
                'INSERT INTO gas_voucher_used_settings (id, auto_saturday, updated_by, updated_at)
                 VALUES (1, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                   updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$autoOn, $userId, $now]
            );
        }
    }
}
