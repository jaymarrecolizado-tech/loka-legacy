<?php
/**
 * Driver evaluation PDF sections: all-driver ranking with trip counts,
 * TCPDF summary graphs, and date-range comments.
 *
 * Data helpers here are TCPDF-free so unit tests can load this file alone.
 */

/**
 * Seed a ranking row, copying category averages from a ranking object when
 * the driver has submitted evaluations.
 */
function evalReportPdfDriverSeed(int $driverId, string $name, ?object $ranked): object
{
    return (object) [
        'driver_id' => $driverId,
        'driver_name' => $name !== '' ? $name : ('Driver #' . $driverId),
        'trip_count' => 0,
        'eval_count' => $ranked !== null ? (int) $ranked->eval_count : 0,
        'mp_eval_count' => $ranked !== null ? (int) ($ranked->mp_eval_count ?? 0) : 0,
        'rank_score' => $ranked !== null ? $ranked->rank_score : null,
        'trip_score' => $ranked !== null ? ($ranked->trip_score ?? null) : null,
        'passenger_score' => $ranked !== null ? ($ranked->passenger_score ?? null) : null,
        'motorpool_score' => $ranked !== null ? ($ranked->motorpool_score ?? null) : null,
        'avg_overall' => $ranked !== null ? $ranked->avg_overall : null,
        'avg_cleanliness' => $ranked !== null ? $ranked->avg_cleanliness : null,
        'avg_behavior' => $ranked !== null ? $ranked->avg_behavior : null,
        'avg_appearance' => $ranked !== null ? $ranked->avg_appearance : null,
        'avg_safety' => $ranked !== null ? $ranked->avg_safety : null,
        'rank' => null,
    ];
}

/**
 * Scored drivers first (score desc, then evals, then trips). Unrated after
 * (trip count desc, then name).
 *
 * @param list<object> $rows
 * @return list<object>
 */
function evalReportSortPdfDrivers(array $rows): array
{
    usort($rows, static function (object $a, object $b): int {
        $aScored = $a->rank_score !== null;
        $bScored = $b->rank_score !== null;
        if ($aScored !== $bScored) {
            return $aScored ? -1 : 1;
        }
        if ($aScored) {
            return [$b->rank_score, $b->eval_count, $b->trip_count]
                <=> [$a->rank_score, $a->eval_count, $a->trip_count];
        }
        $tc = ((int) $b->trip_count) <=> ((int) $a->trip_count);
        return $tc !== 0 ? $tc : strcasecmp((string) $a->driver_name, (string) $b->driver_name);
    });
    return $rows;
}

/**
 * Every driver with assigned trips and/or submitted evaluations. Unrated
 * drivers keep trip_count and a null rank_score.
 *
 * @param list<object> $trips
 * @param array{ranked?:list<object>,unranked?:list<object>} $rankings
 * @return list<object>
 */
function evalReportPdfMergeDriverRows(array $trips, array $rankings): array
{
    $byId = [];
    foreach (array_merge($rankings['ranked'] ?? [], $rankings['unranked'] ?? []) as $r) {
        $byId[(int) $r->driver_id] = $r;
    }

    $rows = [];
    foreach ($trips as $t) {
        $did = (int) ($t->driver_id ?? 0);
        if ($did <= 0) {
            continue;
        }
        if (!isset($rows[$did])) {
            $rows[$did] = evalReportPdfDriverSeed(
                $did,
                (string) ($t->driver_name ?? ''),
                $byId[$did] ?? null
            );
        }
        $rows[$did]->trip_count++;
    }
    foreach ($byId as $did => $r) {
        if (!isset($rows[$did])) {
            $rows[$did] = evalReportPdfDriverSeed(
                (int) $did,
                (string) ($r->driver_name ?? ''),
                $r
            );
        }
    }

    return evalReportSortPdfDrivers(array_values($rows));
}

/**
 * Sequential ranks for scored drivers. Unrated stay null (rendered as —).
 *
 * @param list<object> $rows
 * @return list<object>
 */
function evalReportPdfAssignRanks(array $rows): array
{
    $rank = 0;
    foreach ($rows as $row) {
        if ($row->rank_score !== null) {
            $rank++;
            $row->rank = $rank;
        } else {
            $row->rank = null;
        }
    }
    return $rows;
}

/**
 * @param list<object> $rows
 * @return list<array{label:string,value:float,note:string}>
 */
function evalReportPdfScoreChartItems(array $rows): array
{
    $items = [];
    foreach ($rows as $r) {
        if ($r->rank_score === null) {
            continue;
        }
        $items[] = [
            'label' => (string) $r->driver_name,
            'value' => (float) $r->rank_score,
            'note' => number_format((float) $r->rank_score, 2),
        ];
    }
    return $items;
}

/**
 * @param list<object> $rows
 * @return list<array{label:string,value:float,note:string}>
 */
function evalReportPdfTripChartItems(array $rows): array
{
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'label' => (string) $r->driver_name,
            'value' => (float) $r->trip_count,
            'note' => (string) (int) $r->trip_count,
        ];
    }
    return $items;
}

/**
 * @return list<array{label:string,value:?float}>
 */
function evalReportPdfCategoryChartItems(object $cats): array
{
    return [
        ['label' => 'Cleanliness', 'value' => $cats->avg_cleanliness ?? null],
        ['label' => 'Behavior', 'value' => $cats->avg_behavior ?? null],
        ['label' => 'Appearance', 'value' => $cats->avg_appearance ?? null],
        ['label' => 'Safety', 'value' => $cats->avg_safety ?? null],
    ];
}

function evalReportPdfEnsureSpace(object $pdf, float $neededMm): void
{
    if ($pdf->GetY() + $neededMm > $pdf->getPageHeight() - 16) {
        $pdf->AddPage();
    }
}

/**
 * @param list<object> $rows
 */
function evalReportPdfWriteRankingTable(object $pdf, array $rows): void
{
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->Cell(0, 6, 'Driver Ranking (all drivers)', 0, 1);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->MultiCell(
        0,
        4,
        'Every driver with assigned trips or evaluations in this period. '
        . 'Score = 40% trips + 30% passenger evals + 30% motorpool evals. Missing passenger or motorpool ratings are omitted and remaining weights renormalized.',
        0,
        'L',
        false,
        1
    );
    $pdf->Ln(1);

    if ($rows === []) {
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->Cell(0, 6, 'No drivers with trips or evaluations in this period.', 0, 1);
        return;
    }

    $columns = ['Rank', 'Driver', 'Trips', 'P evals', 'Trip 40%', 'Pass 30%', 'MP 30%', 'Score'];
    $colWidths = [16, 70, 20, 22, 28, 28, 28, 24];

    $writeHeader = static function () use ($pdf, $columns, $colWidths): void {
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetFillColor(13, 110, 253);
        $pdf->SetTextColor(255, 255, 255);
        foreach ($columns as $i => $col) {
            $pdf->Cell($colWidths[$i], 6, $col, 1, 0, 'C', true);
        }
        $pdf->Ln();
        $pdf->SetTextColor(0, 0, 0);
    };

    $writeHeader();
    foreach ($rows as $row) {
        if ($pdf->GetY() + 8 > $pdf->getPageHeight() - 16) {
            $pdf->AddPage();
            $writeHeader();
        }
        $rank = $row->rank;
        $top3 = $rank !== null && $rank <= 3;
        if ($top3) {
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetFillColor(255, 243, 205);
        } else {
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetFillColor(248, 248, 248);
        }
        $fmt = static function (?float $v): string {
            return $v !== null ? number_format($v, 2) : '—';
        };
        $cells = [
            $rank !== null ? (string) $rank : '—',
            (string) $row->driver_name,
            (string) (int) $row->trip_count,
            (string) (int) $row->eval_count,
            $fmt(isset($row->trip_score) && $row->trip_score !== null ? (float) $row->trip_score : null),
            $fmt(isset($row->passenger_score) && $row->passenger_score !== null ? (float) $row->passenger_score : null),
            $fmt(isset($row->motorpool_score) && $row->motorpool_score !== null ? (float) $row->motorpool_score : null),
            $fmt($row->rank_score !== null ? (float) $row->rank_score : null),
        ];
        foreach ($cells as $i => $val) {
            $pdf->Cell($colWidths[$i], 6, $val, 1, 0, $i === 1 ? 'L' : 'C', true);
        }
        $pdf->Ln();
    }
}

/**
 * @param list<object> $remarks
 */
function evalReportPdfWriteComments(object $pdf, array $remarks, string $periodLabel): void
{
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(0, 7, 'Anonymous Passenger Comments', 0, 1);
    $pdf->SetFont('helvetica', 'I', 8);
    $pdf->MultiCell(
        0,
        4,
        'All comments in the selected date range (' . $periodLabel . '). '
        . 'Passengers are identified only as "Anonymous passenger". Grouped by driver.',
        0,
        'L',
        false,
        1
    );
    $pdf->Ln(2);

    if ($remarks === []) {
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->Cell(0, 6, 'No comments in this period.', 0, 1);
        return;
    }

    $currentDriver = null;
    foreach ($remarks as $r) {
        evalReportPdfEnsureSpace($pdf, 22);
        if ($currentDriver !== $r->driver_name) {
            $currentDriver = $r->driver_name;
            $pdf->Ln(1);
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetFillColor(233, 236, 239);
            $pdf->Cell(0, 6, '  ' . $r->driver_name, 1, 1, 'L', true);
        }

        $pdf->SetFont('helvetica', '', 8);
        $pdf->MultiCell(0, 4.5, sprintf(
            'Trip #%d - %s | %s | Overall: %s / 5',
            (int) $r->request_id,
            function_exists('formatDestinationChain')
                ? formatDestinationChain($r->destination)
                : (string) $r->destination,
            date('M j, Y', strtotime((string) $r->start_datetime)),
            $r->overall !== null ? number_format((float) $r->overall, 2) : 'n/a'
        ), 0, 'L', false, 1);

        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->MultiCell(0, 4.5, '"' . $r->remarks . '"', 0, 'L', false, 1);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetTextColor(108, 117, 125);
        $pdf->Cell(0, 4, '- Anonymous passenger', 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(1.5);
    }
}
