<?php
/**
 * Who may act on a vehicle request at the current workflow stage.
 *
 * Motorpool: assigned motorpool head, any motorpool head, Admin / All Father backup.
 * Department: assigned approver, Admin / All Father backup.
 */

function resolveVehicleRequestApprovalType(
    string $status,
    int $approverId,
    int $motorpoolHeadId,
    int $userId,
    bool $adminBackup,
    bool $motorpoolActor
): ?string {
    if ($status === 'pending_motorpool') {
        if ($motorpoolHeadId === $userId || $motorpoolActor || $adminBackup) {
            return 'motorpool';
        }
        return null;
    }

    if ($status === 'pending') {
        if ($approverId === $userId || $adminBackup) {
            return 'department';
        }
        return null;
    }

    if ($status === 'revision') {
        if ($approverId === $userId || $adminBackup) {
            return 'department';
        }
        if ($motorpoolHeadId === $userId || $motorpoolActor) {
            return 'motorpool';
        }
        return null;
    }

    return null;
}

function vehicleRequestApprovalTypeForCurrentUser(object $request): ?string
{
    return resolveVehicleRequestApprovalType(
        (string) ($request->status ?? ''),
        (int) ($request->approver_id ?? 0),
        (int) ($request->motorpool_head_id ?? 0),
        (int) userId(),
        isAdmin(),
        isMotorpool()
    );
}

function canApproveVehicleRequest(?object $request): bool
{
    return $request !== null && vehicleRequestApprovalTypeForCurrentUser($request) !== null;
}
