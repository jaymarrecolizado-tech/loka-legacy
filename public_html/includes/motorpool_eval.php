<?php
/**
 * Motorpool staff evaluation of drivers — same 4 passenger categories
 * (Cleanliness / Behavior / Appearance / Safety), one row per staff member
 * per driver per calendar month. Does not touch driver_evaluations.
 */

function motorpoolEvalCriteria(): array
{
    return [
        'cleanliness' => [
            'label' => 'Cleanliness of the Vehicle',
            'hint' => 'Exterior washed • Interior vacuumed & wiped • Trash-free • Odor & A/C clean • Cargo area neat',
        ],
        'behavior' => [
            'label' => 'Behavior of the Driver',
            'hint' => 'Courteous & respectful • Helpful with luggage/boarding • Clear communication • Patient & calm • Responsive to requests',
        ],
        'appearance' => [
            'label' => 'Appearance & Hygiene',
            'hint' => 'Uniform & ID clean • Grooming neat • Personal hygiene • Professional bearing',
        ],
        'safety' => [
            'label' => 'Road Safety & Driving Skills',
            'hint' => 'Obeys speed/signals • Smooth braking/cornering • Defensive & hazard-aware • Seatbelt briefing • Route & handling',
        ],
    ];
}

function motorpoolEvalTableExists(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    $exists = ((int) db()->fetchColumn(
        "SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = 'motorpool_driver_evaluations'"
    )) > 0;
    return $exists;
}

function requireMotorpoolEvalAccess(): void
{
    requireAuth();
    if (!canSubmitMotorpoolDriverEval()) {
        redirectWith('/?page=evaluations', 'danger', 'Only motorpool staff can submit motorpool driver evaluations.');
    }
}

function motorpoolEvalNormalizePeriod(?string $ym): string
{
    $ym = trim((string) $ym);
    if (preg_match('/^\d{4}-\d{2}$/', $ym) === 1) {
        $ts = strtotime($ym . '-01');
        if ($ts !== false) {
            return date('Y-m', $ts);
        }
    }
    return date('Y-m');
}

/**
 * Active drivers for the monthly form, in Driver Rankings order for that month
 * (ranked first, then unranked, then anyone not yet in the ranking list).
 *
 * @return list<object>
 */
function motorpoolEvalDrivers(?string $periodYm = null): array
{
    $drivers = db()->fetchAll(
        "SELECT d.id, u.name
         FROM drivers d
         JOIN users u ON d.user_id = u.id AND u.deleted_at IS NULL
         WHERE d.deleted_at IS NULL AND u.status = 'active'
         ORDER BY u.name ASC
         LIMIT 500"
    );
    if ($periodYm === null || $drivers === [] || !function_exists('evalReportRankings')) {
        return $drivers;
    }
    $ts = strtotime($periodYm . '-01');
    if ($ts === false) {
        return $drivers;
    }
    $f = [
        'from' => date('Y-m-d', $ts),
        'to' => date('Y-m-t', $ts),
        'from_sql' => date('Y-m-d 00:00:00', $ts),
        'to_sql' => date('Y-m-t 23:59:59', $ts),
        'driver_id' => 0,
        'vehicle_id' => 0,
        'request_id' => 0,
        'min_eval' => 2,
        'self_scoped' => false,
    ];
    try {
        $data = evalReportRankings($f);
        return motorpoolEvalOrderDrivers($drivers, $data['ranked'] ?? [], $data['unranked'] ?? []);
    } catch (Throwable $e) {
        error_log('motorpoolEvalDrivers ranking sort: ' . $e->getMessage());
        return $drivers;
    }
}

/**
 * @param list<object> $drivers objects with id + name
 * @param list<object> $ranked ranking rows with driver_id
 * @param list<object> $unranked ranking rows with driver_id
 * @return list<object>
 */
function motorpoolEvalOrderDrivers(array $drivers, array $ranked, array $unranked): array
{
    $pos = [];
    $rankNo = [];
    $i = 0;
    $n = 1;
    foreach ($ranked as $r) {
        $id = (int) ($r->driver_id ?? 0);
        if ($id <= 0 || isset($pos[$id])) {
            continue;
        }
        $pos[$id] = $i++;
        $rankNo[$id] = $n++;
    }
    foreach ($unranked as $r) {
        $id = (int) ($r->driver_id ?? 0);
        if ($id <= 0 || isset($pos[$id])) {
            continue;
        }
        $pos[$id] = $i++;
    }
    foreach ($drivers as $d) {
        $id = (int) $d->id;
        $d->rank = $rankNo[$id] ?? null;
        if (!isset($pos[$id])) {
            $pos[$id] = $i++;
        }
    }
    usort($drivers, static function (object $a, object $b) use ($pos): int {
        $pa = $pos[(int) $a->id] ?? PHP_INT_MAX;
        $pb = $pos[(int) $b->id] ?? PHP_INT_MAX;
        if ($pa !== $pb) {
            return $pa <=> $pb;
        }
        return strcasecmp((string) $a->name, (string) $b->name);
    });
    return $drivers;
}

/**
 * Current rater's saved rows for a month, keyed by driver_id.
 *
 * @return array<int,object>
 */
function motorpoolEvalMineForPeriod(int $evaluatorUserId, string $periodYm): array
{
    if (!motorpoolEvalTableExists() || $evaluatorUserId <= 0) {
        return [];
    }
    $rows = db()->fetchAll(
        "SELECT * FROM motorpool_driver_evaluations
         WHERE evaluator_user_id = ? AND period_ym = ?",
        [$evaluatorUserId, $periodYm]
    );
    $byId = [];
    foreach ($rows as $r) {
        $byId[(int) $r->driver_id] = $r;
    }
    return $byId;
}

/**
 * Per-driver averages in the ranking filters + fleet mean. Empty rows if
 * the table is not installed yet (live-safe).
 *
 * @return array{rows:list<object>,fleet_mean:?float}
 */
function motorpoolEvalAverages(array $f): array
{
    if (!motorpoolEvalTableExists()) {
        return ['rows' => [], 'fleet_mean' => null];
    }
    $sql = '1=1';
    $params = [];
    $months = evalReportPeriodMonths($f);
    if ($months !== []) {
        $in = implode(',', array_fill(0, count($months), '?'));
        $sql .= " AND me.period_ym IN ({$in})";
        $params = array_merge($params, $months);
    }
    if (!empty($f['driver_id']) && (int) $f['driver_id'] > 0) {
        $sql .= ' AND me.driver_id = ?';
        $params[] = (int) $f['driver_id'];
    } elseif (!empty($f['self_scoped'])) {
        $sql .= ' AND 1=0';
    }

    $rows = db()->fetchAll(
        "SELECT me.driver_id, u.name AS driver_name,
                COUNT(*) AS mp_eval_count,
                AVG(me.overall) AS avg_overall,
                AVG(me.rating_cleanliness) AS avg_cleanliness,
                AVG(me.rating_behavior) AS avg_behavior,
                AVG(me.rating_appearance) AS avg_appearance,
                AVG(me.rating_safety) AS avg_safety
         FROM motorpool_driver_evaluations me
         JOIN drivers d ON me.driver_id = d.id AND d.deleted_at IS NULL
         JOIN users u ON d.user_id = u.id
         WHERE {$sql}
         GROUP BY me.driver_id",
        $params
    );
    $fleetMean = db()->fetchColumn(
        "SELECT AVG(me.overall) FROM motorpool_driver_evaluations me WHERE {$sql}",
        $params
    );
    $fleetMean = $fleetMean !== null ? (float) $fleetMean : null;

    $m = EVAL_RANK_PRIOR_STRENGTH;
    foreach ($rows as $r) {
        $r->motorpool_score = evalReportRankScore((int) $r->mp_eval_count, (float) $r->avg_overall, $fleetMean, $m);
    }
    return ['rows' => $rows, 'fleet_mean' => $fleetMean];
}

/**
 * Insert or update one monthly rating for the signed-in motorpool staff.
 *
 * @param array{cleanliness:int,behavior:int,appearance:int,safety:int} $ratings
 */
function motorpoolEvalUpsert(int $driverId, int $evaluatorUserId, string $periodYm, array $ratings, string $remarks): bool
{
    if (!motorpoolEvalTableExists() || $driverId <= 0 || $evaluatorUserId <= 0) {
        return false;
    }
    foreach (['cleanliness', 'behavior', 'appearance', 'safety'] as $k) {
        $v = (int) ($ratings[$k] ?? 0);
        if ($v < 1 || $v > 5) {
            return false;
        }
        $ratings[$k] = $v;
    }
    $overall = round(array_sum($ratings) / 4, 2);
    $remarks = trim($remarks);
    $now = date(DATETIME_FORMAT);
    $existing = db()->fetch(
        "SELECT id FROM motorpool_driver_evaluations
         WHERE driver_id = ? AND evaluator_user_id = ? AND period_ym = ?",
        [$driverId, $evaluatorUserId, $periodYm]
    );
    $payload = [
        'rating_cleanliness' => $ratings['cleanliness'],
        'rating_behavior' => $ratings['behavior'],
        'rating_appearance' => $ratings['appearance'],
        'rating_safety' => $ratings['safety'],
        'overall' => $overall,
        'remarks' => $remarks !== '' ? $remarks : null,
        'updated_at' => $now,
    ];
    if ($existing) {
        db()->update('motorpool_driver_evaluations', $payload, 'id = ?', [(int) $existing->id]);
        return true;
    }
    db()->insert('motorpool_driver_evaluations', array_merge($payload, [
        'driver_id' => $driverId,
        'evaluator_user_id' => $evaluatorUserId,
        'period_ym' => $periodYm,
        'submitted_at' => $now,
    ]));
    return true;
}
