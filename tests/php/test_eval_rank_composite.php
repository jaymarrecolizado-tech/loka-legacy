<?php
if (!defined('INCLUDES_PATH')) {
    define('INCLUDES_PATH', dirname(__DIR__, 2) . '/public_html/includes');
}
require_once INCLUDES_PATH . '/eval_rank_composite.php';
require_once INCLUDES_PATH . '/eval_report.php';

$failed = 0;
function expectC($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

expectC('weights 40/30/30', EVAL_RANK_W_TRIPS + EVAL_RANK_W_PASSENGER + EVAL_RANK_W_MOTORPOOL, 1.0);
expectC('busiest trips is 5', evalReportTripScore(10, 10), 5.0);
expectC('half trips is 2.5', evalReportTripScore(5, 10), 2.5);
expectC('zero trips is 0', evalReportTripScore(0, 10), 0.0);
expectC('no max is 0', evalReportTripScore(3, 0), 0.0);

$all = evalReportCompositeScore(5.0, 4.0, 3.0);
expectC('all three 40/30/30', number_format((float) $all, 2), '4.10');

$noM = evalReportCompositeScore(4.0, 4.63, null);
expectC('missing M renormalizes', number_format((float) $noM, 3), '4.270');

$noP = evalReportCompositeScore(5.0, null, 4.0);
expectC('missing P renormalizes', number_format((float) $noP, 3), '4.571');

$zeroT = evalReportCompositeScore(0.0, 5.0, 5.0);
expectC('zero trips keeps 40% as 0', number_format((float) $zeroT, 2), '3.00');

expectC('nothing to score', evalReportCompositeScore(null, null, null), null);

$months = evalReportPeriodMonths(['from' => '2026-11-15', 'to' => '2026-12-10']);
expectC('overlapping months', $months, ['2026-11', '2026-12']);
expectC('all-time months empty', evalReportPeriodMonths(['from' => '', 'to' => '']), []);

$html = evalReportScoreFormulaHtml(['fleet_mean' => 4.6667, 'max_trips' => 10], ['min_eval' => 2]);
expectC('formula shows 40/30/30', str_contains($html, 'Score = 0.40 x T + 0.30 x P + 0.30 x M'), true);
expectC('formula shows trip scale', str_contains($html, 'T = 5 x (this driver trips / most trips in this period)'), true);
expectC('formula still has passenger shrink', str_contains($html, 'P = (v / (v + 5)) x R + (5 / (v + 5)) x C'), true);
expectC('formula mentions motorpool', str_contains($html, 'motorpool staff ratings'), true);

$text = evalReportScoreFormulaText(['fleet_mean' => 4.6667, 'max_trips' => 10], ['min_eval' => 2]);
expectC('text has 40/30/30 title', str_contains($text, '40% trips / 30% passenger evals / 30% motorpool evals'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
