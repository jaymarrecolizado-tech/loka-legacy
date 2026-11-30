<?php
/**
 * File a vehicle request for a colleague in the same department.
 *
 * requests.user_id = actual requester (Person B).
 * requests.created_by_user_id = filer (Person A). NULL or same as user_id = self-filed.
 */

if (defined('REQUEST_ON_BEHALF_LOADED')) {
    return;
}
define('REQUEST_ON_BEHALF_LOADED', 1);

function canFileOnBehalfOf(?int $actorDeptId, int $actorUserId, ?int $targetDeptId, int $targetUserId): bool
{
    if ($actorUserId <= 0 || $targetUserId <= 0) {
        return false;
    }
    if ($actorUserId === $targetUserId) {
        return true;
    }
    $actorDeptId = (int) $actorDeptId;
    $targetDeptId = (int) $targetDeptId;
    if ($actorDeptId <= 0 || $targetDeptId <= 0) {
        return false;
    }
    return $actorDeptId === $targetDeptId;
}

function requestCreatedByUserId(object $request): ?int
{
    if (!isset($request->created_by_user_id) || $request->created_by_user_id === null || $request->created_by_user_id === '') {
        return null;
    }
    $id = (int) $request->created_by_user_id;
    return $id > 0 ? $id : null;
}

function requestIsFiledOnBehalf(object $request): bool
{
    $created = requestCreatedByUserId($request);
    if ($created === null) {
        return false;
    }
    return $created !== (int) ($request->user_id ?? 0);
}

function isRequestRequesterOrFiler(object $request, ?int $userId = null): bool
{
    $uid = $userId;
    if ($uid === null && function_exists('userId')) {
        $uid = (int) userId();
    }
    $uid = (int) $uid;
    if ($uid <= 0) {
        return false;
    }
    if ((int) ($request->user_id ?? 0) === $uid) {
        return true;
    }
    return requestCreatedByUserId($request) === $uid;
}

function requestRequesterIsDriver(object $request): bool
{
    $requesterId = (int) ($request->user_id ?? 0);
    if ($requesterId <= 0) {
        return false;
    }
    if ((int) ($request->requested_driver_user_id ?? 0) === $requesterId) {
        return true;
    }
    if ((int) ($request->assigned_driver_user_id ?? 0) === $requesterId) {
        return true;
    }
    return false;
}

function requestRequesterIsPassenger(object $request): bool
{
    if (!requestIsFiledOnBehalf($request)) {
        return true;
    }
    return !requestRequesterIsDriver($request);
}

function requestPassengerTotal(int $companionCount, bool $requesterIsTaggedDriverOnBehalf): int
{
    $companions = max(0, $companionCount);
    return $companions + ($requesterIsTaggedDriverOnBehalf ? 0 : 1);
}

function requestOwnerOrFilerSql(string $alias = 'r'): string
{
    $alias = preg_replace('/[^a-zA-Z0-9_]/', '', $alias) ?: 'r';
    return "({$alias}.user_id = ? OR {$alias}.created_by_user_id = ?)";
}

/**
 * @param list<mixed> $passengerIds
 * @return list<string>
 */
function filterCompanionPassengerIds(array $passengerIds, int $requesterUserId): array
{
    $out = [];
    foreach ($passengerIds as $p) {
        $p = trim((string) $p);
        if ($p === '') {
            continue;
        }
        if (is_numeric($p) && (int) $p === $requesterUserId) {
            continue;
        }
        $out[] = $p;
    }
    return array_values($out);
}

function driverRecordIdForUser(int $userId): ?int
{
    if ($userId <= 0 || !function_exists('db')) {
        return null;
    }
    $row = db()->fetch(
        'SELECT id FROM drivers WHERE user_id = ? AND deleted_at IS NULL ORDER BY id ASC LIMIT 1',
        [$userId]
    );
    return $row ? (int) $row->id : null;
}
