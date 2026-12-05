<?php
/**
 * TCPDF chart primitives for the weekly gas voucher report.
 */

function gasVoucherWeeklyPdfChartFrame(TCPDF $pdf, float $x, float $y, float $w, float $h, string $caption = ''): void
{
    if ($caption === '') {
        return;
    }
    $pdf->SetDrawColor(200, 200, 200);
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Rect($x, $y, $w, $h, 'DF');
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetXY($x + 2, $y + 1);
    $pdf->Cell($w - 4, 5, $caption, 0, 0, 'L');
    $pdf->SetDrawColor(0, 0, 0);
}

function gasVoucherWeeklyPdfTopItems(array $assoc, int $limit = 6): array
{
    $palette = [[0, 51, 141], [13, 110, 253], [25, 135, 84], [253, 126, 20], [111, 66, 193], [220, 53, 69]];
    $items = [];
    $other = 0;
    $i = 0;
    foreach ($assoc as $label => $count) {
        if ($i < $limit) {
            $items[] = [
                'label' => (string) $label,
                'value' => (int) $count,
                'color' => $palette[$i % count($palette)],
            ];
            $i++;
        } else {
            $other += (int) $count;
        }
    }
    if ($other > 0) {
        $items[] = ['label' => 'Others', 'value' => $other, 'color' => [108, 117, 125]];
    }
    return $items;
}

function gasVoucherWeeklyPdfSupportTable(
    TCPDF $pdf,
    float $x,
    float $y,
    float $w,
    array $items,
    string $valueHeader = 'Count',
    bool $showShare = true
): void {
    $total = 0.0;
    foreach ($items as $it) {
        $total += (float) $it['value'];
    }
    $colSwatch = 6;
    $colCount = min(22, $w * 0.18);
    $colPct = $showShare ? min(22, $w * 0.18) : 0;
    $colItem = max(24, $w - $colSwatch - $colCount - $colPct);
    $rowH = 5.4;
    $pdf->SetXY($x, $y);
    $pdf->SetFont('helvetica', 'B', 7);
    $pdf->SetFillColor(0, 51, 141);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell($colSwatch, $rowH, '', 1, 0, 'C', true);
    $pdf->Cell($colItem, $rowH, 'Item', 1, 0, 'L', true);
    $pdf->Cell($colCount, $rowH, $valueHeader, 1, 0, 'R', true);
    if ($showShare) {
        $pdf->Cell($colPct, $rowH, 'Share', 1, 0, 'R', true);
    }
    $pdf->Ln();
    $pdf->SetTextColor(0, 0, 0);
    $fill = false;
    if ($items === []) {
        $pdf->SetX($x);
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->Cell($w, 6, 'No data for this figure.', 1, 1, 'C');
        return;
    }
    foreach ($items as $it) {
        $c = $it['color'] ?? [180, 180, 180];
        $label = (string) $it['label'];
        $pct = $total > 0 ? number_format(((float) $it['value'] / $total) * 100, 1) . '%' : '—';
        $pdf->SetX($x);
        $pdf->SetFillColor((int) $c[0], (int) $c[1], (int) $c[2]);
        $pdf->Cell($colSwatch, $rowH, '', 1, 0, 'C', true);
        $pdf->SetFillColor($fill ? 248 : 255, $fill ? 249 : 255, $fill ? 250 : 255);
        $pdf->SetFont('helvetica', '', 7);
        if ($pdf->GetStringWidth($label) > $colItem - 2) {
            $pdf->SetFont('helvetica', '', 6);
        }
        $pdf->Cell($colItem, $rowH, $label, 1, 0, 'L', true);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->Cell($colCount, $rowH, (string) (int) $it['value'], 1, 0, 'R', true);
        if ($showShare) {
            $pdf->Cell($colPct, $rowH, $pct, 1, 0, 'R', true);
        }
        $pdf->Ln();
        $fill = !$fill;
    }
    if (!$showShare) {
        return;
    }
    $pdf->SetX($x);
    $pdf->SetFont('helvetica', 'B', 7);
    $pdf->SetFillColor(232, 240, 254);
    $pdf->Cell($colSwatch, $rowH, '', 1, 0, 'C', true);
    $pdf->Cell($colItem, $rowH, 'Total', 1, 0, 'L', true);
    $pdf->Cell($colCount, $rowH, (string) (int) $total, 1, 0, 'R', true);
    $pdf->Cell($colPct, $rowH, $total > 0 ? '100%' : '—', 1, 1, 'R', true);
}

function gasVoucherWeeklyPdfFigureBlock(
    TCPDF $pdf,
    float $x,
    float $y,
    float $w,
    float $h,
    string $caption,
    string $note,
    string $kind,
    array $items
): void {
    $pdf->SetDrawColor(180, 180, 180);
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Rect($x, $y, $w, $h, 'DF');
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetXY($x + 3, $y + 2);
    $pdf->Cell($w - 6, 5, $caption, 0, 1, 'L');
    $pdf->SetFont('helvetica', 'I', 7);
    $pdf->SetTextColor(60, 60, 60);
    $pdf->SetXY($x + 3, $y + 7);
    $pdf->MultiCell($w - 6, 3.3, $note, 0, 'L');
    $pdf->SetTextColor(0, 0, 0);
    $innerY = $y + 15;
    $innerH = $h - 18;
    $tableW = $kind === 'bars' ? min(88, $w * 0.34) : $w * 0.44;
    $chartW = $w - $tableW - 8;
    $tableX = $x + $chartW + 4;
    if ($kind === 'pie') {
        gasVoucherWeeklyPdfDrawPie($pdf, $x + 2, $innerY, $chartW, $innerH, $items, '');
    } elseif ($kind === 'hbars') {
        gasVoucherWeeklyPdfDrawHBars($pdf, $x + 2, $innerY, $chartW, $innerH, $items, '');
    } else {
        gasVoucherWeeklyPdfDrawBars($pdf, $x + 2, $innerY, $chartW, $innerH, $items, '');
    }
    gasVoucherWeeklyPdfSupportTable($pdf, $tableX, $innerY + 2, $tableW, $items, 'Count', $kind !== 'bars');
    $pdf->SetY($y + $h);
}

function gasVoucherWeeklyPdfDrawBars(TCPDF $pdf, float $x, float $y, float $w, float $h, array $items, string $caption = ''): void
{
    gasVoucherWeeklyPdfChartFrame($pdf, $x, $y, $w, $h, $caption);
    $topPad = $caption !== '' ? 10 : 6;
    $plotX = $x + 8;
    $plotY = $y + $topPad;
    $plotW = $w - 14;
    $plotH = $h - $topPad - 10;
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

function gasVoucherWeeklyPdfDrawPie(TCPDF $pdf, float $x, float $y, float $w, float $h, array $slices, string $caption = ''): void
{
    gasVoucherWeeklyPdfChartFrame($pdf, $x, $y, $w, $h, $caption);
    $xc = $x + ($w * 0.50);
    $yc = $y + ($h * 0.55);
    $r = min($w, $h) * 0.32;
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
        return;
    }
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

function gasVoucherWeeklyPdfDrawHBars(TCPDF $pdf, float $x, float $y, float $w, float $h, array $items, string $caption = ''): void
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
    $topPad = $caption !== '' ? 12 : 8;
    $plotX = $x + 8;
    $plotW = $w - 22;
    $rowH = min(7.2, ($h - $topPad - 4) / max(1, count($items)));
    $i = 0;
    foreach ($items as $it) {
        $ry = $y + $topPad + ($i * $rowH);
        $bw = $plotW * ((float) $it['value'] / $max);
        $pdf->SetFillColor((int) $it['color'][0], (int) $it['color'][1], (int) $it['color'][2]);
        $pdf->Rect($plotX, $ry + 1.2, max(1.2, $bw), max(3.2, $rowH - 2.4), 'F');
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetXY($plotX + max(1.2, $bw) + 1.5, $ry);
        $pdf->Cell(12, $rowH, (string) (int) $it['value'], 0, 0, 'L');
        $i++;
    }
}
