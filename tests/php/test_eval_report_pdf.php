<?php
if (!defined('INCLUDES_PATH')) {
    define('INCLUDES_PATH', dirname(__DIR__, 2) . '/public_html/includes');
}
require_once INCLUDES_PATH . '/eval_report_pdf.php';

$failed = 0;
function expectPdf($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

$rankedHigh = (object) [
    'driver_id' => 1,
    'driver_name' => 'Ana',
    'eval_count' => 8,
    'rank_score' => 4.70,
    'avg_overall' => 4.80,
    'avg_cleanliness' => 4.9,
    'avg_behavior' => 4.7,
    'avg_appearance' => 4.6,
    'avg_safety' => 4.8,
];
$rankedLow = (object) [
    'driver_id' => 2,
    'driver_name' => 'Ben',
    'eval_count' => 2,
    'rank_score' => 4.20,
    'avg_overall' => 4.10,
    'avg_cleanliness' => 4.0,
    'avg_behavior' => 4.2,
    'avg_appearance' => 4.1,
    'avg_safety' => 4.3,
];
$rankings = ['ranked' => [$rankedHigh, $rankedLow], 'unranked' => []];

$trips = [
    (object) ['driver_id' => 3, 'driver_name' => 'Cara'],
    (object) ['driver_id' => 3, 'driver_name' => 'Cara'],
    (object) ['driver_id' => 3, 'driver_name' => 'Cara'],
    (object) ['driver_id' => 1, 'driver_name' => 'Ana'],
    (object) ['driver_id' => 1, 'driver_name' => 'Ana'],
    (object) ['driver_id' => 4, 'driver_name' => 'Drew'],
    (object) ['driver_id' => 2, 'driver_name' => 'Ben'],
];

$rows = evalReportPdfAssignRanks(evalReportPdfMergeDriverRows($trips, $rankings));
$names = array_map(static fn($r) => $r->driver_name, $rows);
expectPdf('order scored then trips', $names, ['Ana', 'Ben', 'Cara', 'Drew']);
expectPdf('ana rank 1', $rows[0]->rank, 1);
expectPdf('ana trips 2', $rows[0]->trip_count, 2);
expectPdf('ana evals 8', $rows[0]->eval_count, 8);
expectPdf('ben rank 2', $rows[1]->rank, 2);
expectPdf('cara unrated rank', $rows[2]->rank, null);
expectPdf('cara trips 3', $rows[2]->trip_count, 3);
expectPdf('drew trips 1', $rows[3]->trip_count, 1);
expectPdf('drew no evals', $rows[3]->eval_count, 0);
expectPdf('drew no score', $rows[3]->rank_score, null);

$evalOnly = evalReportPdfMergeDriverRows([], [
    'ranked' => [],
    'unranked' => [$rankedLow],
]);
expectPdf('eval-only driver included', $evalOnly[0]->driver_name, 'Ben');
expectPdf('eval-only trips 0', $evalOnly[0]->trip_count, 0);

$scoreItems = evalReportPdfScoreChartItems($rows);
expectPdf('score chart skips unrated', count($scoreItems), 2);
expectPdf('score chart first ana', $scoreItems[0]['label'], 'Ana');

$tripItems = evalReportPdfTripChartItems($rows);
expectPdf('trip chart all drivers', count($tripItems), 4);
expectPdf('trip chart cara 3', $tripItems[2]['note'], '3');

$cats = evalReportPdfCategoryChartItems((object) [
    'avg_cleanliness' => 4.5,
    'avg_behavior' => null,
    'avg_appearance' => 4.1,
    'avg_safety' => 4.8,
]);
expectPdf('four category bars', count($cats), 4);
expectPdf('behavior n/a stays null', $cats[1]['value'], null);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
