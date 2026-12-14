<?php
/**
 * Composite driver rank score: 40% trips, 30% passenger evals, 30% motorpool.
 * Pure math — no database. Passenger/motorpool components still use Bayesian
 * shrinkage (evalReportRankScore). Missing P or M is omitted and remaining
 * weights are renormalized so live rankings are not zeroed before motorpool
 * has submitted. A trip count of 0 keeps T = 0 (the 40% is earned by trips).
 */

const EVAL_RANK_W_TRIPS = 0.40;
const EVAL_RANK_W_PASSENGER = 0.30;
const EVAL_RANK_W_MOTORPOOL = 0.30;

/**
 * Trip component on the same 1–5 scale as evaluations.
 * Busiest driver in the period scores 5.00; others are proportional.
 */
function evalReportTripScore(int $trips, int $maxTrips): float
{
    if ($trips < 0) {
        $trips = 0;
    }
    if ($maxTrips <= 0) {
        return 0.0;
    }
    return 5.0 * min(1.0, $trips / $maxTrips);
}

/**
 * Weighted final score. Null means "component not available yet" (omit +
 * renormalize). 0.0 is a real score (used for zero trips).
 */
function evalReportCompositeScore(?float $tripScore, ?float $passengerScore, ?float $motorpoolScore): ?float
{
    $parts = [];
    if ($tripScore !== null) {
        $parts[] = [EVAL_RANK_W_TRIPS, $tripScore];
    }
    if ($passengerScore !== null) {
        $parts[] = [EVAL_RANK_W_PASSENGER, $passengerScore];
    }
    if ($motorpoolScore !== null) {
        $parts[] = [EVAL_RANK_W_MOTORPOOL, $motorpoolScore];
    }
    if ($parts === []) {
        return null;
    }
    $weighted = 0.0;
    $weight = 0.0;
    foreach ($parts as [$w, $v]) {
        $weighted += $w * $v;
        $weight += $w;
    }
    return $weight > 0 ? $weighted / $weight : null;
}

/**
 * YYYY-MM months overlapping the ranking From/To filter. Empty = all-time.
 *
 * @return list<string>
 */
function evalReportPeriodMonths(array $f): array
{
    $from = trim((string) ($f['from'] ?? ''));
    $to = trim((string) ($f['to'] ?? ''));
    if ($from === '' && $to === '') {
        return [];
    }
    $start = $from !== '' ? $from : $to;
    $end = $to !== '' ? $to : $from;
    $startTs = strtotime($start);
    $endTs = strtotime($end);
    if ($startTs === false || $endTs === false) {
        return [];
    }
    if ($startTs > $endTs) {
        [$startTs, $endTs] = [$endTs, $startTs];
    }
    $months = [];
    $d = new DateTimeImmutable(date('Y-m-01', $startTs));
    $last = new DateTimeImmutable(date('Y-m-01', $endTs));
    while ($d <= $last) {
        $months[] = $d->format('Y-m');
        $d = $d->modify('+1 month');
    }
    return $months;
}
