<?php
/**
 * LOKA - Driver Evaluation Report PDF (anonymous, DICT style)
 *
 * 1. Ranking of every driver with trip counts (may span the first pages).
 * 2. Summary graphs (category averages, scores, trip counts).
 * 3. Anonymous comments for every driver in the selected date range.
 *
 * Confidentiality: passenger identities are never included.
 */

require_once INCLUDES_PATH . '/eval_report.php';
require_once INCLUDES_PATH . '/eval_report_pdf.php';
require_once INCLUDES_PATH . '/eval_report_pdf_charts.php';
requireEvalReportAccess();
require_once BASE_PATH . '/vendor/tecnickcom/tcpdf/tcpdf.php';

// false = do not invent a current-month range. Rankings always passes From/To;
// Evaluations all-time (blank dates) must export all time, not this month.
$f = evalReportParseFilters(false);
$includeRemarks = get('include_remarks') !== '0';
$periodLabel = evalReportPeriodLabel($f);

$kpis = evalReportKpis($f);
$cats = evalReportCategoryAverages($f);
$rankData = evalReportRankings($f); // Min evaluations NOT applied to the PDF listing
$trips = evalTripExtractTrips($f, 5000);
$rows = evalReportPdfAssignRanks(evalReportPdfMergeDriverRows($trips, $rankData));
$remarks = $includeRemarks ? evalReportRemarks($f, 2000, true) : [];

auditLog('data_export', 'driver_evaluations', null, null, [
    'format' => 'pdf',
    'rows' => count($rows),
    'include_remarks' => $includeRemarks,
    'filters' => [
        'from' => $f['from'],
        'to' => $f['to'],
        'driver_id' => $f['driver_id'],
        'vehicle_id' => $f['vehicle_id'],
        'request_id' => $f['request_id'],
    ],
]);

$filename = 'driver-evaluation-report-' . preg_replace('/[^a-zA-Z0-9]+/', '-', strtolower($periodLabel));
$title = 'Driver Evaluation Report';

$pdf = new TCPDF('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
$pdf->SetCreator('LOKA Fleet Management');
$pdf->SetAuthor(currentUser()->name ?? 'LOKA');
$pdf->SetTitle($title);
$pdf->SetHeaderData(
    '',
    0,
    'DICT - Driver Evaluation Report',
    'Period: ' . $periodLabel
        . ' | Generated: ' . date('Y-m-d H:i:s')
);
$pdf->setHeaderFont([PDF_FONT_NAME_MAIN, '', 10]);
$pdf->setFooterFont([PDF_FONT_NAME_DATA, '', 8]);
$pdf->SetMargins(12, 18, 12);
$pdf->SetAutoPageBreak(true, 14);
$pdf->AddPage();

$filterLines = ['Period: ' . $periodLabel];
if ($f['driver_id'] > 0) {
    $filterLines[] = 'Driver ID: ' . $f['driver_id'];
}
if ($f['vehicle_id'] > 0) {
    $filterLines[] = 'Vehicle ID: ' . $f['vehicle_id'];
}
if ($f['request_id'] > 0) {
    $filterLines[] = 'Trip No.: ' . $f['request_id'];
}
reportPdfWriteMeta($pdf, $title, $filterLines, count($rows), 500);

$pdf->SetFont('helvetica', 'I', 8);
$pdf->SetTextColor(120, 60, 0);
$pdf->Cell(0, 4, 'Confidentiality: passenger identities are never included in this report. Comments are shown as "Anonymous passenger".', 0, 1);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(1);

$pdf->SetFont('helvetica', '', 8);
$pdf->MultiCell(0, 5, sprintf(
    'Fleet overall average: %s | Submitted evaluations: %d | Invite response rate: %d%% (of %d invites) | Drivers listed: %d | Ranked (with score): %d',
    $kpis->fleet_avg !== null ? number_format((float) $kpis->fleet_avg, 2) . ' / 5' : 'n/a',
    $kpis->total_submitted,
    $kpis->response_rate,
    $kpis->total_invited,
    count($rows),
    $kpis->drivers_ranked
), 0, 'L', false, 1);
$pdf->Ln(2);

evalReportPdfWriteRankingTable($pdf, $rows);
$pdf->Ln(2);
evalReportWriteScoreFormulaPdf($pdf, $rankData, $f);

$pdf->AddPage();
evalReportPdfWriteSummaryGraphs($pdf, $rows, $cats);

if ($includeRemarks) {
    $pdf->AddPage();
    evalReportPdfWriteComments($pdf, $remarks, $periodLabel);
}

$pdf->Ln(3);
$pdf->SetFont('helvetica', 'I', 7);
$pdf->Cell(
    0,
    4,
    'Drivers listed: ' . count($rows) . ' | Submitted evaluations: ' . $kpis->total_submitted . ' | LOKA Fleet Management',
    0,
    1,
    'C'
);

$pdf->Output($filename . '.pdf', 'D');
exit;
