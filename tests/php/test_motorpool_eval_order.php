<?php
if (!defined('INCLUDES_PATH')) {
    define('INCLUDES_PATH', dirname(__DIR__, 2) . '/public_html/includes');
}
require_once INCLUDES_PATH . '/motorpool_eval.php';

$failed = 0;
function expectO(string $label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

$drivers = [
    (object) ['id' => 10, 'name' => 'Carlo'],
    (object) ['id' => 11, 'name' => 'Ana'],
    (object) ['id' => 12, 'name' => 'Ben'],
    (object) ['id' => 13, 'name' => 'Dina'],
];
$ranked = [
    (object) ['driver_id' => 12],
    (object) ['driver_id' => 10],
];
$unranked = [
    (object) ['driver_id' => 13],
];

$ordered = motorpoolEvalOrderDrivers($drivers, $ranked, $unranked);
$ids = array_map(static fn($d) => (int) $d->id, $ordered);
expectO('ranked then unranked then rest', $ids, [12, 10, 13, 11]);
expectO('first is rank 1', $ordered[0]->rank, 1);
expectO('second is rank 2', $ordered[1]->rank, 2);
expectO('unranked has null rank', $ordered[2]->rank, null);
expectO('not in ranking has null rank', $ordered[3]->rank, null);

$dup = motorpoolEvalOrderDrivers(
    [(object) ['id' => 1, 'name' => 'A'], (object) ['id' => 2, 'name' => 'B']],
    [(object) ['driver_id' => 2], (object) ['driver_id' => 2]],
    []
);
expectO('duplicate ranked id ignored', array_map(static fn($d) => (int) $d->id, $dup), [2, 1]);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
