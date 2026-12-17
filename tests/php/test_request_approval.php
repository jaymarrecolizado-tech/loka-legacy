<?php
require_once dirname(__DIR__, 2) . '/public_html/includes/request_approval.php';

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

$af = 1;
$mp = 24;
$approver = 115;
$other = 99;

expect(
    'all father backup can approve motorpool when not assigned',
    resolveVehicleRequestApprovalType('pending_motorpool', $approver, $mp, $af, true, true),
    'motorpool'
);
expect(
    'admin backup can approve motorpool',
    resolveVehicleRequestApprovalType('pending_motorpool', $approver, $mp, 50, true, false),
    'motorpool'
);
expect(
    'assigned motorpool head can approve',
    resolveVehicleRequestApprovalType('pending_motorpool', $approver, $mp, $mp, false, true),
    'motorpool'
);
expect(
    'other motorpool head can approve as backup',
    resolveVehicleRequestApprovalType('pending_motorpool', $approver, $mp, 14, false, true),
    'motorpool'
);
expect(
    'requester cannot approve motorpool',
    resolveVehicleRequestApprovalType('pending_motorpool', $approver, $mp, $other, false, false),
    null
);
expect(
    'department approver cannot approve motorpool without backup',
    resolveVehicleRequestApprovalType('pending_motorpool', $approver, $mp, $approver, false, false),
    null
);
expect(
    'all father backup can approve department',
    resolveVehicleRequestApprovalType('pending', $approver, $mp, $af, true, true),
    'department'
);
expect(
    'assigned approver can approve department',
    resolveVehicleRequestApprovalType('pending', $approver, $mp, $approver, false, false),
    'department'
);
expect(
    'motorpool head cannot approve department unless assigned/admin',
    resolveVehicleRequestApprovalType('pending', $approver, $mp, $mp, false, true),
    null
);
expect(
    'approved request has no approval stage',
    resolveVehicleRequestApprovalType('approved', $approver, $mp, $af, true, true),
    null
);
expect(
    'revision uses department for assigned approver',
    resolveVehicleRequestApprovalType('revision', $approver, $mp, $approver, false, false),
    'department'
);
expect(
    'revision uses motorpool for assigned motorpool head',
    resolveVehicleRequestApprovalType('revision', $approver, $mp, $mp, false, true),
    'motorpool'
);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
