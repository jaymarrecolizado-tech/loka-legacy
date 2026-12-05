<?php
/**
 * CSV extract of the weekly gas voucher utilization report.
 */

require_once INCLUDES_PATH . '/gas_voucher_weekly.php';
require_once INCLUDES_PATH . '/report_helpers.php';

if (!canViewGasVoucherUsedReport()) {
    redirectWith('/?page=dashboard', 'danger', 'Access denied.');
}

$weekParam = getSafe('week_end', '', 20);
$bounds = gasVoucherWeekBounds($weekParam !== '' ? $weekParam : null);
$data = gasVoucherWeeklyReportData($bounds['start'], $bounds['end']);
$k = $data['kpis'];

auditLog('data_export', 'gas_voucher_weekly', null, null, [
    'format' => 'csv',
    'week_start' => $bounds['start'],
    'week_end' => $bounds['end'],
]);

$filename = 'gas-voucher-weekly-' . $bounds['start'] . '_to_' . $bounds['end'] . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
reportCsvWriteMeta(
    $out,
    'Weekly gas voucher utilization report',
    [
        'Period: ' . gasVoucherWeeklyRangeLabel($bounds['start'], $bounds['end']),
        'Week: Sunday–Saturday, Asia/Manila',
    ],
    count($data['used']) + count($data['approved']) + count($data['rejected']),
    10000
);

fputcsv($out, ['KPI', 'Value']);
fputcsv($out, ['Submitted', (int) $k->submitted]);
fputcsv($out, ['Approved', (int) $k->approved]);
fputcsv($out, ['Disapproved', (int) $k->rejected]);
fputcsv($out, ['Used', (int) $k->used]);
fputcsv($out, ['Unused backlog', (int) $k->unused_backlog]);
fputcsv($out, ['Utilization rate (used of this week approvals)', gasVoucherWeeklyPct($k->utilization_rate)]);
fputcsv($out, ['Approval rate', gasVoucherWeeklyPct($k->approval_rate)]);
fputcsv($out, ['Actual liters', number_format((float) $k->liters, 2, '.', '')]);
fputcsv($out, ['Actual amount', number_format((float) $k->amount, 2, '.', '')]);
fputcsv($out, ['Average liters', $k->avg_liters === null ? '' : number_format((float) $k->avg_liters, 2, '.', '')]);
fputcsv($out, ['Average amount', $k->avg_amount === null ? '' : number_format((float) $k->avg_amount, 2, '.', '')]);
fputcsv($out, []);

fputcsv($out, ['USED THIS WEEK']);
fputcsv($out, ['Date used', 'Voucher', 'Receipt no.', 'Plate', 'Driver', 'Station', 'Liters', 'Amount', 'Verified by']);
foreach ($data['used'] as $r) {
    fputcsv($out, [
        $r->date_withdrawn,
        $r->voucher_no,
        $r->receipt_no ?? '',
        $r->vehicle_plate,
        $r->driver_name,
        $r->gas_station ?? '',
        $r->actual_liters,
        $r->actual_amount,
        $r->verified_by_name ?? '',
    ]);
}
fputcsv($out, []);

fputcsv($out, ['APPROVED THIS WEEK']);
fputcsv($out, ['Approved at', 'Voucher', 'Plate', 'Driver', 'Station', 'Use']);
foreach ($data['approved'] as $r) {
    fputcsv($out, [
        $r->approved_at,
        $r->voucher_no,
        $r->vehicle_plate,
        $r->driver_name,
        $r->gas_station ?? '',
        !empty($r->utilized_at) ? 'Used' : 'Unused',
    ]);
}
fputcsv($out, []);

fputcsv($out, ['DISAPPROVED THIS WEEK']);
fputcsv($out, ['Disapproved at', 'Voucher', 'Plate', 'Driver', 'By', 'Reason']);
foreach ($data['rejected'] as $r) {
    fputcsv($out, [
        $r->rejected_at,
        $r->voucher_no,
        $r->vehicle_plate,
        $r->driver_name,
        $r->rejected_by_name ?? '',
        $r->rejection_reason ?? '',
    ]);
}

fclose($out);
exit;
