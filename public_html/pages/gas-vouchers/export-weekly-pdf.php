<?php
/**
 * Formal weekly gas voucher PDF: DICT letterhead, narrative, charts, annexes.
 */

require_once INCLUDES_PATH . '/gas_voucher_weekly.php';
require_once INCLUDES_PATH . '/gas_voucher_weekly_pdf.php';

if (!canViewGasVoucherUsedReport()) {
    redirectWith('/?page=dashboard', 'danger', 'Access denied.');
}

$range = gasVoucherWeeklyResolveRange(
    getSafe('start_date', '', 20),
    getSafe('end_date', '', 20),
    getSafe('preset', '', 20),
    getSafe('week_end', '', 20)
);
$data = gasVoucherWeeklyReportData($range['start'], $range['end']);

auditLog('data_export', 'gas_voucher_weekly', null, null, [
    'format' => 'pdf',
    'week_start' => $range['start'],
    'week_end' => $range['end'],
    'preset' => $range['preset'],
]);

$preparedBy = (string) (currentUser()->name ?? 'LOKA Fleet');
$pdf = gasVoucherWeeklyRenderPdf($data, $range, $preparedBy);
$pdf->Output('gas-voucher-weekly-' . $range['start'] . '_to_' . $range['end'] . '.pdf', 'D');
exit;
