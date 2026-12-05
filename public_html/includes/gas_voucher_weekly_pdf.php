<?php
/**
 * Formal DICT weekly gas voucher PDF (letterhead, narrative, charts, annexes).
 */

require_once __DIR__ . '/gas_voucher_weekly.php';
require_once __DIR__ . '/gas_voucher_weekly_pdf_charts.php';
require_once dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php';

function gasVoucherWeeklyPdfLogoFile(string $stem): ?string
{
    $dir = rtrim((string) BASE_PATH, '/') . '/assets/img/';
    $png = $dir . $stem . '.png';
    $jpg = $dir . $stem . '.jpg';
    $canPngAlpha = extension_loaded('gd') || extension_loaded('imagick');
    if ($canPngAlpha && is_file($png)) {
        return $png;
    }
    if (is_file($jpg)) {
        return $jpg;
    }
    return is_file($png) ? $png : null;
}

class LokaWeeklyReportPdf extends TCPDF
{
    public function Header(): void
    {
        $pageW = $this->getPageWidth();
        $dict = gasVoucherWeeklyPdfLogoFile('dict') ?? gasVoucherWeeklyPdfLogoFile('dict_logo');
        $bp = gasVoucherWeeklyPdfLogoFile('bp_logo');
        $logoH = 22;
        if ($dict !== null) {
            $this->Image($dict, 10, 5, 0, $logoH, '', '', '', true, 200);
        }
        if ($bp !== null) {
            $this->Image($bp, $pageW - 38, 4, 0, $logoH + 2, '', '', '', true, 200);
        }
        $inner = $pageW - 80;
        $this->SetXY(40, 6.5);
        $this->SetFont('times', '', 10);
        $this->Cell($inner, 4.5, 'Republic of the Philippines', 0, 2, 'C');
        $this->SetFont('times', 'B', 13);
        $this->Cell($inner, 6, 'Department of Information and Communications Technology', 0, 2, 'C');
        $this->SetFont('times', '', 9);
        $this->Cell($inner, 4.5, 'Regional Office 02, 02 Bagay Road, San Gabriel, Tuguegarao City, Cagayan 3500', 0, 2, 'C');
        $ruleY = 28.8;
        $this->SetDrawColor(0, 51, 141);
        $this->SetLineWidth(0.75);
        $this->Line(8, $ruleY, $pageW - 8, $ruleY);
        $this->SetLineWidth(0.22);
        $this->Line(8, $ruleY + 1.35, $pageW - 8, $ruleY + 1.35);
        $this->SetFillColor(0, 82, 180);
        $this->Rect(0, $ruleY + 3.4, $pageW, 3.6, 'F');
        $this->SetDrawColor(0, 0, 0);
        $this->SetFillColor(255, 255, 255);
        $this->SetLineWidth(0.2);
    }

    public function Footer(): void
    {
        $this->SetY(-12);
        $this->SetFont('helvetica', 'I', 7);
        $this->SetTextColor(80, 80, 80);
        $this->Cell(
            0,
            4,
            'LOKA Fleet Management  |  DICT Regional Office II  |  For official use  |  Page '
                . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(),
            0,
            0,
            'C'
        );
        $this->SetTextColor(0, 0, 0);
    }
}

function gasVoucherWeeklyPdfNarrative(array $data): string
{
    $k = $data['kpis'];
    $period = gasVoucherWeeklyRangeLabel($data['start'], $data['end']);
    $scope = !empty($data['is_week'])
        ? 'This is the official Sunday–Saturday weekly utilization report of the Motor Pool (Asia/Manila).'
        : 'This extract covers a selected reporting window in Asia/Manila.';
    $util = gasVoucherWeeklyPct($k->utilization_rate);
    $apr = gasVoucherWeeklyPct($k->approval_rate);
    $avg = $k->avg_liters === null ? 'not applicable (no used vouchers)' : number_format((float) $k->avg_liters, 2) . ' liters per used voucher';
    return $scope
        . ' Covering ' . $period . ', the office processed ' . (int) $k->submitted
        . ' gas voucher request(s). ' . (int) $k->approved . ' were approved and '
        . (int) $k->rejected . ' were disapproved, for an approval rate of ' . $apr
        . ' among decided vouchers.'
        . "\n\n"
        . (int) $k->used . ' voucher(s) were marked used (fuel withdrawn) in this period, totaling '
        . number_format((float) $k->liters, 2) . ' liters and PHP ' . number_format((float) $k->amount, 2)
        . '. Utilization is ' . $util
        . ' of vouchers approved in this same period that have already been used. Average withdrawal was '
        . $avg . '.'
        . "\n\n"
        . 'There are currently ' . (int) $k->unused_backlog
        . ' approved voucher(s) still unused (live backlog, not limited to this period). '
        . 'Station and fund-source charts cover used vouchers only. CSV export remains the complete data extract.';
}

function gasVoucherWeeklyRenderPdf(array $data, array $range, string $preparedBy): LokaWeeklyReportPdf
{
    $k = $data['kpis'];
    $pdf = new LokaWeeklyReportPdf('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
    $pdf->SetCreator('LOKA Fleet Management');
    $pdf->SetAuthor($preparedBy !== '' ? $preparedBy : 'LOKA');
    $pdf->SetTitle('Weekly Gas Voucher Utilization Report');
    $pdf->setHeaderMargin(3);
    $pdf->setFooterMargin(10);
    $pdf->SetMargins(12, 40, 12);
    $pdf->SetAutoPageBreak(true, 16);
    $pdf->setCellHeightRatio(1.25);
    $pdf->AddPage();

    $pdf->SetFillColor(0, 51, 141);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('helvetica', 'B', 13);
    $pdf->Cell(0, 8, 'WEEKLY GAS VOUCHER UTILIZATION REPORT', 0, 1, 'C', true);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 9);
    $scope = !empty($data['is_week']) ? 'Sunday–Saturday week, Asia/Manila' : 'Custom range, Asia/Manila';
    $when = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('d F Y, g:i A');
    $pdf->Cell(0, 5, gasVoucherWeeklyRangeLabel($data['start'], $data['end']) . '  ·  ' . $scope, 0, 1, 'C');
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->Cell(0, 4, 'Prepared by: ' . $preparedBy . '  ·  Generated ' . $when . ' (Asia/Manila)', 0, 1, 'C');
    $pdf->Ln(2);

    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'I. Purpose', 0, 1);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->MultiCell(
        0,
        4,
        'This report presents gas voucher utilization of DICT Regional Office II for management review by the Motor Pool and Chief Administrative and Finance. Dates follow Asia/Manila.',
        0,
        'L',
        false,
        1
    );
    $pdf->MultiCell(
        0,
        4,
        'Utilization is the share of vouchers approved in this period that have already been marked used. Unused backlog is the live count of all approved vouchers not yet used.',
        0,
        'L',
        false,
        1
    );
    $pdf->Ln(1);
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'II. Summary of findings', 0, 1);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->MultiCell(0, 4, gasVoucherWeeklyPdfNarrative($data), 0, 'L', false, 1);
    $pdf->Ln(2);

    gasVoucherWeeklyPdfKpiStrip($pdf, $k);

    $volumeItems = [
        ['label' => 'Submitted', 'value' => (int) $k->submitted, 'color' => [108, 117, 125]],
        ['label' => 'Approved', 'value' => (int) $k->approved, 'color' => [25, 135, 84]],
        ['label' => 'Disapproved', 'value' => (int) $k->rejected, 'color' => [220, 53, 69]],
        ['label' => 'Used', 'value' => (int) $k->used, 'color' => [13, 110, 253]],
    ];
    $unusedOfPeriod = max(0, (int) $k->approved - (int) $k->approved_and_used);
    $utilItems = [
        ['label' => 'Used', 'value' => (int) $k->approved_and_used, 'color' => [25, 135, 84]],
        ['label' => 'Approved, unused', 'value' => $unusedOfPeriod, 'color' => [255, 193, 7]],
    ];
    $stationItems = gasVoucherWeeklyPdfTopItems($data['by_station']);
    $fundItems = gasVoucherWeeklyPdfTopItems($data['by_fund']);

    $pdf->AddPage();
    $pdf->SetAutoPageBreak(false);
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'III. Charts and supporting data', 0, 1);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->MultiCell(0, 4, 'Each figure is paired with the table of values used to draw it. Composition charts also show each row\'s share of that figure\'s total.', 0, 'L', false, 1);
    $pdf->Ln(1);
    $margins = $pdf->getMargins();
    $full = $pdf->getPageWidth() - $margins['left'] - $margins['right'];
    $left = $pdf->GetX();
    $figH = 68;
    gasVoucherWeeklyPdfFigureBlock(
        $pdf,
        $left,
        $pdf->GetY(),
        $full,
        $figH,
        'Figure 1. Voucher volume (count)',
        'Submitted, approved, disapproved, and used vouchers in this period. Used is counted by date withdrawn and may include vouchers approved in an earlier period.',
        'bars',
        $volumeItems
    );
    gasVoucherWeeklyPdfFigureBlock(
        $pdf,
        $left,
        $pdf->GetY() + 2,
        $full,
        $figH,
        'Figure 2. Utilization of approvals in this period',
        'Of the vouchers approved in this period, how many have already been marked used. Unused here is only this period\'s approvals, not the all-time backlog.',
        'pie',
        $utilItems
    );

    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'III. Charts and supporting data (continued)', 0, 1);
    $pdf->Ln(1);
    gasVoucherWeeklyPdfFigureBlock(
        $pdf,
        $left,
        $pdf->GetY(),
        $full,
        $figH,
        'Figure 3. Used vouchers by gasoline station',
        'Count of used vouchers in this period by station named on the voucher. The table shows the full station name; the chart shows the same rows.',
        'hbars',
        $stationItems
    );
    gasVoucherWeeklyPdfFigureBlock(
        $pdf,
        $left,
        $pdf->GetY() + 2,
        $full,
        $figH,
        'Figure 4. Used vouchers by fund source',
        'Count of used vouchers in this period by fund source. The table lists the same values used to draw the bars.',
        'hbars',
        $fundItems
    );
    $pdf->SetAutoPageBreak(true, 16);

    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'IV. Annexes — voucher listings', 0, 1);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->MultiCell(0, 4, 'The tables below list every voucher in this period. Voucher numbers may be verified in LOKA. Amounts are in Philippine pesos.', 0, 'L', false, 1);
    $pdf->Ln(1);

    $usedRows = [];
    foreach ($data['used'] as $r) {
        $usedRows[] = [
            date('Y-m-d', strtotime((string) $r->date_withdrawn)),
            (string) $r->voucher_no,
            (string) ($r->receipt_no ?: '—'),
            (string) $r->vehicle_plate . ' / ' . (string) $r->driver_name,
            (string) ($r->gas_station ?: '—'),
            number_format((float) $r->actual_liters, 2),
            isset($r->actual_amount) && $r->actual_amount !== null && $r->actual_amount !== ''
                ? number_format((float) $r->actual_amount, 2)
                : '—',
        ];
    }
    gasVoucherWeeklyPdfAnnexTable(
        $pdf,
        'A. Used in this period',
        ['Date used', 'Voucher', 'Receipt', 'Plate / driver', 'Station', 'Liters', 'Amount'],
        [24, 28, 28, 70, 50, 22, 24],
        $usedRows,
        'No used vouchers in this period.'
    );

    $approvedRows = [];
    foreach ($data['approved'] as $r) {
        $approvedRows[] = [
            date('Y-m-d H:i', strtotime((string) $r->approved_at)),
            (string) $r->voucher_no,
            (string) $r->vehicle_plate . ' / ' . (string) $r->driver_name,
            (string) ($r->gas_station ?: '—'),
            !empty($r->utilized_at) ? 'Used' : 'Unused',
        ];
    }
    gasVoucherWeeklyPdfAnnexTable(
        $pdf,
        'B. Approved in this period',
        ['Approved at', 'Voucher', 'Plate / driver', 'Station', 'Use'],
        [40, 32, 90, 70, 24],
        $approvedRows,
        'No vouchers approved in this period.'
    );

    $rejectedRows = [];
    foreach ($data['rejected'] as $r) {
        $rejectedRows[] = [
            date('Y-m-d H:i', strtotime((string) $r->rejected_at)),
            (string) $r->voucher_no,
            (string) $r->vehicle_plate . ' / ' . (string) $r->driver_name,
            (string) ($r->rejected_by_name ?: '—'),
            (string) ($r->rejection_reason ?: '—'),
        ];
    }
    gasVoucherWeeklyPdfAnnexTable(
        $pdf,
        'C. Disapproved in this period',
        ['Disapproved at', 'Voucher', 'Plate / driver', 'By', 'Reason'],
        [40, 32, 70, 40, 74],
        $rejectedRows,
        'No vouchers disapproved in this period.'
    );

    return $pdf;
}

function gasVoucherWeeklyPdfKpiStrip(TCPDF $pdf, object $k): void
{
    $cells = [
        ['Submitted', (string) (int) $k->submitted],
        ['Approved', (string) (int) $k->approved],
        ['Disapproved', (string) (int) $k->rejected],
        ['Used', (string) (int) $k->used],
        ['Utilization', gasVoucherWeeklyPct($k->utilization_rate)],
        ['Approval rate', gasVoucherWeeklyPct($k->approval_rate)],
        ['Liters', number_format((float) $k->liters, 2)],
        ['Backlog', (string) (int) $k->unused_backlog],
    ];
    $margins = $pdf->getMargins();
    $w = ($pdf->getPageWidth() - $margins['left'] - $margins['right']) / count($cells);
    $pdf->SetFont('helvetica', '', 6.5);
    $pdf->SetFillColor(232, 240, 254);
    foreach ($cells as $c) {
        $pdf->Cell($w, 5, $c[0], 1, 0, 'C', true);
    }
    $pdf->Ln();
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetFillColor(255, 255, 255);
    foreach ($cells as $c) {
        $pdf->Cell($w, 7, $c[1], 1, 0, 'C', true);
    }
    $pdf->Ln();
}

function gasVoucherWeeklyPdfAnnexTable(
    TCPDF $pdf,
    string $title,
    array $headers,
    array $widths,
    array $rows,
    string $empty
): void {
    if ($pdf->GetY() > 170) {
        $pdf->AddPage();
    }
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->Cell(0, 6, $title, 0, 1);
    $pdf->SetFont('helvetica', 'B', 7);
    $pdf->SetFillColor(0, 51, 141);
    $pdf->SetTextColor(255, 255, 255);
    foreach ($headers as $i => $h) {
        $pdf->Cell($widths[$i], 6, $h, 1, 0, 'C', true);
    }
    $pdf->Ln();
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 7);
    if ($rows === []) {
        $pdf->Cell(array_sum($widths), 6, $empty, 1, 1, 'C');
        $pdf->Ln(2);
        return;
    }
    $fill = false;
    foreach ($rows as $row) {
        if ($pdf->GetY() > 185) {
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->SetFillColor(0, 51, 141);
            $pdf->SetTextColor(255, 255, 255);
            foreach ($headers as $i => $h) {
                $pdf->Cell($widths[$i], 6, $h, 1, 0, 'C', true);
            }
            $pdf->Ln();
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('helvetica', '', 7);
        }
        $pdf->SetFillColor(248, 249, 250);
        foreach ($row as $i => $val) {
            $text = (string) $val;
            if (strlen($text) > 42) {
                $text = substr($text, 0, 41) . '…';
            }
            $pdf->Cell($widths[$i], 5, $text, 1, 0, 'L', $fill);
        }
        $pdf->Ln();
        $fill = !$fill;
    }
    $pdf->Ln(2);
}
