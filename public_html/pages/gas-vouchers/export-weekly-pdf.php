<?php
/**
 * PDF extract of the weekly gas voucher utilization report (same HTML as the email).
 */

require_once INCLUDES_PATH . '/gas_voucher_weekly.php';
require_once BASE_PATH . '/vendor/tecnickcom/tcpdf/tcpdf.php';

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

$title = 'Weekly gas voucher report';
$pdf = new TCPDF('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
$pdf->SetCreator('LOKA Fleet Management');
$pdf->SetAuthor(currentUser()->name ?? 'LOKA');
$pdf->SetTitle($title);
$pdf->SetHeaderData(
    '',
    0,
    'DICT - Weekly Gas Voucher Report',
    gasVoucherWeeklyRangeLabel($range['start'], $range['end'])
        . ' | ' . ($range['is_week'] ? 'Sunday–Saturday week, ' : '')
        . 'Asia/Manila | Generated: ' . date('Y-m-d H:i')
);
$pdf->setHeaderFont([PDF_FONT_NAME_MAIN, '', 10]);
$pdf->setFooterFont([PDF_FONT_NAME_DATA, '', 8]);
$pdf->SetMargins(12, 18, 12);
$pdf->SetAutoPageBreak(true, 14);
$pdf->AddPage();
$pdf->SetFont('helvetica', '', 9);
$pdf->writeHTML(gasVoucherWeeklyReportHtml($data, false), true, false, true, false, '');
$pdf->Output('gas-voucher-weekly-' . $range['start'] . '_to_' . $range['end'] . '.pdf', 'D');
exit;
