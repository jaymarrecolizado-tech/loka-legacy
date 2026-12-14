<?php
/**
 * LOKA - Export Driver Rankings CSV (anonymous aggregates only)
 * Same ranked set + same filter set as the on-screen ranking, including the
 * composite rank score (40% trips / 30% passenger / 30% motorpool).
 */

require_once INCLUDES_PATH . '/eval_report.php';
requireDriverRankingsAccess();

$f = evalReportParseFilters(true);
$data = evalReportRankings($f);
$rows = $data['ranked'];

auditLog('data_export', 'driver_evaluations', null, null, [
    'format' => 'csv',
    'rows' => count($rows),
    'filters' => [
        'from' => $f['from'],
        'to' => $f['to'],
        'driver_id' => $f['driver_id'],
        'vehicle_id' => $f['vehicle_id'],
        'request_id' => $f['request_id'],
        'min_eval' => $f['min_eval'],
    ],
]);

$filename = 'driver-rankings_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
// BOM for Excel
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
foreach (explode("\n", evalReportScoreFormulaText($data, $f)) as $line) {
    fputcsv($out, ['# ' . $line]);
}
fputcsv($out, ['# Period', $f['from'] . ' to ' . $f['to']]);
fputcsv($out, []);
fputcsv($out, ['Rank','Driver','Trips','Passenger evals','Motorpool evals','Trip 40%','Passenger 30%','Motorpool 30%','Rank Score','Avg Overall (Raw)','Period From','Period To']);
$rank = 1;
foreach ($rows as $r) {
    fputcsv($out, [
        $rank++,
        $r->driver_name,
        (int) ($r->trip_count ?? 0),
        (int) $r->eval_count,
        (int) ($r->mp_eval_count ?? 0),
        $r->trip_score !== null ? number_format((float) $r->trip_score, 2) : '',
        $r->passenger_score !== null ? number_format((float) $r->passenger_score, 2) : '',
        $r->motorpool_score !== null ? number_format((float) $r->motorpool_score, 2) : '',
        $r->rank_score !== null ? number_format((float) $r->rank_score, 2) : '',
        $r->avg_overall !== null ? number_format((float)$r->avg_overall, 2) : '',
        $f['from'],
        $f['to']
    ]);
}
fclose($out);
exit;
