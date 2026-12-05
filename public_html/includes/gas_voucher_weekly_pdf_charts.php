<?php
/**
 * TCPDF chart primitives for the weekly gas voucher report.
 */

function gasVoucherWeeklyPdfChartFrame(TCPDF $pdf, float $x, float $y, float $w, float $h, string $caption): void
{
    $pdf->SetDrawColor(200, 200, 200);
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Rect($x, $y, $w, $h, 'DF');
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetXY($x + 2, $y + 1);
    $pdf->Cell($w - 4, 5, $caption, 0, 0, 'L');
    $pdf->SetDrawColor(0, 0, 0);
}

function gasVoucherWeeklyPdfDrawBars(TCPDF $pdf, float $x, float $y, float $w, float $h, array $items, string $caption): void
{
    gasVoucherWeeklyPdfChartFrame($pdf, $x, $y, $w, $h, $caption);
    $plotX = $x + 8;
    $plotY = $y + 10;
    $plotW = $w - 14;
    $plotH = $h - 22;
    $max = 1;
    foreach ($items as $it) {
        $max = max($max, (float) $it['value']);
    }
    $n = max(1, count($items));
    $slot = $plotW / $n;
    $barW = $slot * 0.5;
    $pdf->SetDrawColor(180, 180, 180);
    $pdf->Line($plotX, $plotY + $plotH, $plotX + $plotW, $plotY + $plotH);
    foreach ($items as $i => $it) {
        $bh = $plotH * ((float) $it['value'] / $max);
        $bx = $plotX + $i * $slot + ($slot - $barW) / 2;
        $by = $plotY + $plotH - $bh;
        $pdf->SetFillColor((int) $it['color'][0], (int) $it['color'][1], (int) $it['color'][2]);
        $pdf->Rect($bx, $by, $barW, max(0.6, $bh), 'F');
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetXY($plotX + $i * $slot, $plotY + $plotH - $bh - 4);
        $pdf->Cell($slot, 4, (string) (int) $it['value'], 0, 0, 'C');
        $pdf->SetFont('helvetica', '', 6.5);
        $pdf->SetXY($plotX + $i * $slot, $plotY + $plotH + 0.5);
        $pdf->Cell($slot, 4, (string) $it['label'], 0, 0, 'C');
    }
}

function gasVoucherWeeklyPdfDrawPie(TCPDF $pdf, float $x, float $y, float $w, float $h, array $slices, string $caption): void
{
    gasVoucherWeeklyPdfChartFrame($pdf, $x, $y, $w, $h, $caption);
    $xc = $x + ($w * 0.32);
    $yc = $y + ($h * 0.58);
    $r = min($w, $h) * 0.28;
    $total = 0;
    foreach ($slices as $s) {
        $total += (float) $s['value'];
    }
    if ($total <= 0) {
        $pdf->SetDrawColor(180, 180, 180);
        $pdf->Circle($xc, $yc, $r);
        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->SetXY($xc - 18, $yc - 3);
        $pdf->Cell(36, 6, 'No approvals', 0, 0, 'C');
    } else {
        $start = 0.0;
        foreach ($slices as $s) {
            $span = ((float) $s['value'] / $total) * 360.0;
            if ($span <= 0) {
                continue;
            }
            $pdf->SetFillColor((int) $s['color'][0], (int) $s['color'][1], (int) $s['color'][2]);
            $pdf->SetDrawColor(255, 255, 255);
            $end = $start + $span;
            $pdf->PieSector($xc, $yc, $r, $start, $end, 'FD', false, 90);
            $start = $end;
        }
    }
    $lx = $x + ($w * 0.58);
    $ly = $y + 16;
    $pdf->SetFont('helvetica', '', 7);
    foreach ($slices as $s) {
        $pdf->SetFillColor((int) $s['color'][0], (int) $s['color'][1], (int) $s['color'][2]);
        $pdf->Rect($lx, $ly + 1, 4, 4, 'F');
        $pct = $total > 0 ? number_format(((float) $s['value'] / $total) * 100, 1) . '%' : '—';
        $pdf->SetXY($lx + 6, $ly);
        $pdf->Cell($w * 0.38, 6, $s['label'] . '  ' . (int) $s['value'] . '  (' . $pct . ')', 0, 0, 'L');
        $ly += 7;
    }
}

function gasVoucherWeeklyPdfDrawHBars(TCPDF $pdf, float $x, float $y, float $w, float $h, array $items, string $caption): void
{
    gasVoucherWeeklyPdfChartFrame($pdf, $x, $y, $w, $h, $caption);
    if ($items === []) {
        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->SetXY($x + 4, $y + $h / 2);
        $pdf->Cell($w - 8, 6, 'No used vouchers to group.', 0, 0, 'C');
        return;
    }
    $max = 1;
    foreach ($items as $it) {
        $max = max($max, (float) $it['value']);
    }
    $plotX = $x + 42;
    $plotW = $w - 58;
    $rowH = min(6.2, ($h - 14) / max(1, count($items)));
    $i = 0;
    foreach ($items as $it) {
        $ry = $y + 10 + ($i * $rowH);
        $label = (string) $it['label'];
        if (strlen($label) > 18) {
            $label = substr($label, 0, 17) . '…';
        }
        $pdf->SetFont('helvetica', '', 6.5);
        $pdf->SetXY($x + 2, $ry);
        $pdf->Cell(38, $rowH, $label, 0, 0, 'R');
        $bw = $plotW * ((float) $it['value'] / $max);
        $pdf->SetFillColor((int) $it['color'][0], (int) $it['color'][1], (int) $it['color'][2]);
        $pdf->Rect($plotX, $ry + 1.2, max(1.2, $bw), max(2.5, $rowH - 2.4), 'F');
        $pdf->SetXY($plotX + max(1.2, $bw) + 1, $ry);
        $pdf->Cell(12, $rowH, (string) (int) $it['value'], 0, 0, 'L');
        $i++;
    }
}
