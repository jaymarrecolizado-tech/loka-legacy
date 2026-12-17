<?php
/**
 * Guards must keep seeing trips after arrival marks them completed.
 */
$root = dirname(__DIR__, 2);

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

$guardIndex = file_get_contents($root . '/public_html/pages/guard/index.php');
$guardCompleted = file_get_contents($root . '/public_html/pages/guard/completed.php');
$completedTrips = file_get_contents($root . '/public_html/pages/completed-trips/index.php');
$functions = file_get_contents($root . '/public_html/includes/functions.php');

expect('helper lists completed', str_contains($functions, 'STATUS_COMPLETED'), true);
expect('helper function exists', str_contains($functions, 'function guardVisibleRequestStatuses'), true);

expect('dashboard lists approved and completed', str_contains($guardIndex, 'WHERE r.status IN (?, ?)'), true);
expect('completed tab includes completed status', str_contains($guardIndex, 'AND (r.status = ? OR r.actual_arrival_datetime IS NOT NULL)'), true);
expect('dashboard stats include completed status', str_contains($guardIndex, 'WHERE status IN (?, ?)'), true);

expect('guard history includes both statuses', str_contains($guardCompleted, 'WHERE r.status IN (?, ?)'), true);
expect('guard history no longer approved-only', str_contains($guardCompleted, "WHERE r.status = 'approved'") === false, true);

expect('completed-trips does not stamp-filter guards', str_contains($completedTrips, 'r.dispatch_guard_id = ? OR r.arrival_guard_id = ?') === false, true);
expect('completed-trips treats guards as all-trips', str_contains($completedTrips, 'isGuard() || $role === ROLE_GUARD'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
