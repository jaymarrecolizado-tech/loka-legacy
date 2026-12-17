<?php
if (!defined('INCLUDES_PATH')) {
    define('INCLUDES_PATH', dirname(__DIR__, 2) . '/public_html/includes');
}
require_once INCLUDES_PATH . '/eval_report.php';

$failed = 0;
function expect($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

$c = 4.6667;
$m = EVAL_RANK_PRIOR_STRENGTH;
expect('prior m is 5', $m, 5);

$s5 = evalReportRankScore(5, 4.60, $c, $m);
expect('v=5 R=4.60 score 3dp', number_format($s5, 3), '4.633');

$s1 = evalReportRankScore(1, 5.00, $c, $m);
expect('v=1 R=5.00 score 3dp', number_format($s1, 3), '4.722');

expect('no fleet mean uses raw R', evalReportRankScore(3, 4.20, null, $m), 4.20);

$html = evalReportScoreFormulaHtml(['fleet_mean' => $c, 'max_trips' => 10], ['min_eval' => 2]);
expect('formula shows overall average', str_contains($html, 'Overall = (Cleanliness + Behavior + Appearance + Safety) / 4'), true);
expect('formula shows composite', str_contains($html, 'Score = 0.40 x T + 0.30 x P + 0.30 x M'), true);
expect('formula shows passenger P', str_contains($html, 'P = (v / (v + 5)) x R + (5 / (v + 5)) x C'), true);
expect('formula shows current C', str_contains($html, '4.67'), true);
expect('formula mentions renormalize', str_contains($html, 'renormalized'), true);

$text = evalReportScoreFormulaText(['fleet_mean' => $c, 'max_trips' => 10], ['min_eval' => 2]);
expect('report text has title', str_contains($text, 'How Rank Score is calculated'), true);
expect('report text has overall', str_contains($text, 'Overall = (Cleanliness + Behavior + Appearance + Safety) / 4'), true);
expect('report text has score', str_contains($text, 'Score = 0.40 x T + 0.30 x P + 0.30 x M'), true);

$note = evalReportScoreFootnote(['fleet_mean' => $c, 'max_trips' => 10], ['min_eval' => 2]);
expect('csv footnote still has formula', str_contains($note, 'Score = 0.40 x T + 0.30 x P + 0.30 x M'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
