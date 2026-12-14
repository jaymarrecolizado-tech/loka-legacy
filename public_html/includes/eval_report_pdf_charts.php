<?php
/**
 * TCPDF bar charts for the driver evaluation summary page.
 */

/**
 * Horizontal bars that paginate. Each item: label, value, note.
 *
 * @param list<array{label:string,value:float,note?:string}> $items
 * @param array{0:int,1:int,2:int} $color
 */
function evalReportPdfWriteHBars(
    object $pdf,
    string $title,
    array $items,
    float $maxValue,
    array $color
): void {
    evalReportPdfEnsureSpace($pdf, 18);
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, $title, 0, 1);
    if ($items === []) {
        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->Cell(0, 5, 'No data for this period.', 0, 1);
        $pdf->Ln(2);
        return;
    }

    $maxValue = max($maxValue, 0.01);
    $left = $pdf->GetX();
    $usable = $pdf->getPageWidth() - $pdf->getMargins()['left'] - $pdf->getMargins()['right'];
    $labelW = 58;
    $noteW = 16;
    $barW = max(40, $usable - $labelW - $noteW - 4);
    $rowH = 6.2;

    foreach ($items as $it) {
        evalReportPdfEnsureSpace($pdf, $rowH + 1);
        $y = $pdf->GetY();
        $label = (string) $it['label'];
        if (function_exists('mb_substr') && mb_strlen($label) > 32) {
            $label = mb_substr($label, 0, 31) . '…';
        } elseif (strlen($label) > 32) {
            $label = substr($label, 0, 31) . '...';
        }
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($left, $y);
        $pdf->Cell($labelW, $rowH, $label, 0, 0, 'R');

        $value = max(0.0, (float) $it['value']);
        $filled = $barW * min(1.0, $value / $maxValue);
        $barX = $left + $labelW + 2;
        $pdf->SetFillColor(233, 236, 239);
        $pdf->Rect($barX, $y + 1.2, $barW, $rowH - 2.4, 'F');
        $pdf->SetFillColor($color[0], $color[1], $color[2]);
        if ($filled > 0.4) {
            $pdf->Rect($barX, $y + 1.2, $filled, $rowH - 2.4, 'F');
        }
        $pdf->SetXY($barX + $barW + 1, $y);
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Cell($noteW, $rowH, (string) ($it['note'] ?? $value), 0, 1, 'L');
    }
    $pdf->Ln(3);
}

/**
 * Four fleet category averages as vertical bars (scale 0–5).
 *
 * @param list<array{label:string,value:?float}> $items
 */
function evalReportPdfWriteCategoryBars(object $pdf, array $items): void
{
    evalReportPdfEnsureSpace($pdf, 62);
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'Fleet category averages (1-5)', 0, 1);

    $left = $pdf->GetX();
    $top = $pdf->GetY();
    $usable = $pdf->getPageWidth() - $pdf->getMargins()['left'] - $pdf->getMargins()['right'];
    $plotH = 42;
    $axisY = $top + $plotH;
    $n = max(1, count($items));
    $slot = $usable / $n;
    $barW = min(28, $slot * 0.38);
    $palette = [
        [13, 110, 253],
        [25, 135, 84],
        [253, 126, 20],
        [111, 66, 193],
    ];

    $pdf->SetDrawColor(180, 180, 180);
    $pdf->Line($left, $axisY, $left + $usable, $axisY);
    foreach ([1, 2, 3, 4, 5] as $tick) {
        $ty = $axisY - ($plotH * ($tick / 5));
        $pdf->SetDrawColor(230, 230, 230);
        $pdf->Line($left, $ty, $left + $usable, $ty);
        $pdf->SetFont('helvetica', '', 6);
        $pdf->SetXY($left - 8, $ty - 2);
        $pdf->Cell(8, 4, (string) $tick, 0, 0, 'R');
    }

    foreach ($items as $i => $it) {
        $avg = $it['value'];
        $bx = $left + $i * $slot + ($slot - $barW) / 2;
        if ($avg === null) {
            $pdf->SetFont('helvetica', 'I', 7);
            $pdf->SetXY($bx - 4, $axisY - 12);
            $pdf->Cell($barW + 8, 5, 'n/a', 0, 0, 'C');
        } else {
            $val = max(0.0, min(5.0, (float) $avg));
            $bh = $plotH * ($val / 5);
            $c = $palette[$i % count($palette)];
            $pdf->SetFillColor($c[0], $c[1], $c[2]);
            $pdf->Rect($bx, $axisY - $bh, $barW, max(0.8, $bh), 'F');
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetXY($bx - 4, $axisY - $bh - 5);
            $pdf->Cell($barW + 8, 4, number_format($val, 2), 0, 0, 'C');
        }
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetXY($bx - 10, $axisY + 1);
        $pdf->Cell($barW + 20, 5, (string) $it['label'], 0, 0, 'C');
    }
    $pdf->SetY($axisY + 10);
    $pdf->Ln(2);
}

/**
 * @param list<object> $rows
 */
function evalReportPdfWriteSummaryGraphs(object $pdf, array $rows, object $cats): void
{
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(0, 7, 'Summary Graphs', 0, 1);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->Cell(0, 4, 'Fleet category averages, then rank scores and trip counts for every driver in this period.', 0, 1);
    $pdf->Ln(2);

    evalReportPdfWriteCategoryBars($pdf, evalReportPdfCategoryChartItems($cats));
    evalReportPdfWriteHBars(
        $pdf,
        'Rank score by driver (scored drivers)',
        evalReportPdfScoreChartItems($rows),
        5.0,
        [13, 110, 253]
    );
    $tripItems = evalReportPdfTripChartItems($rows);
    $tripMax = 1.0;
    foreach ($tripItems as $it) {
        $tripMax = max($tripMax, (float) $it['value']);
    }
    evalReportPdfWriteHBars(
        $pdf,
        'Number of trips by driver (all drivers)',
        $tripItems,
        $tripMax,
        [25, 135, 84]
    );
}
