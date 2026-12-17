<?php
/**
 * Mark-as-used helpers for gas vouchers (receipt return + optional OCR).
 */

require_once __DIR__ . '/gas_voucher_receipt_ocr.php';

function gasVoucherIsUsed(object $voucher): bool
{
    return !empty($voucher->utilized_at);
}

function canMarkGasVoucherUsed(?string $role = null): bool
{
    if ($role === null) {
        if (function_exists('isAdmin') && isAdmin()) {
            return true;
        }
        if (function_exists('isAllFather') && isAllFather()) {
            return true;
        }
        $role = function_exists('effectiveUserRole') ? effectiveUserRole() : '';
    }
    return in_array($role, [ROLE_MOTORPOOL, ROLE_APPROVER, ROLE_ADMIN, ROLE_ALL_FATHER], true);
}

function gasVoucherCanShowMarkUsedAction(object $voucher, ?string $role = null): bool
{
    return canMarkGasVoucherUsed($role)
        && (($voucher->status ?? '') === 'approved')
        && !gasVoucherIsUsed($voucher);
}

function canEditUsedGasVoucher(?string $role = null): bool
{
    if ($role === null) {
        if (function_exists('isAdmin') && isAdmin()) {
            return true;
        }
        if (function_exists('isAllFather') && isAllFather()) {
            return true;
        }
        $role = function_exists('effectiveUserRole') ? effectiveUserRole() : '';
    }
    return in_array($role, [ROLE_ADMIN, ROLE_ALL_FATHER], true);
}

function gasVoucherCanShowEditAction(object $voucher, ?string $role = null, $actorId = null): bool
{
    if (gasVoucherIsUsed($voucher) && canEditUsedGasVoucher($role)) {
        return true;
    }
    $status = (string) ($voucher->status ?? '');
    if (!in_array($status, ['draft', 'revision'], true)) {
        return false;
    }
    if ($role === null && function_exists('isAdmin') && isAdmin()) {
        return true;
    }
    $actorId = $actorId ?? (function_exists('userId') ? userId() : 0);
    return (int) ($voucher->requested_by_user_id ?? 0) === (int) $actorId;
}

function canViewGasVoucherUsedReport(?string $role = null): bool
{
    $role = $role ?? (function_exists('effectiveUserRole') ? effectiveUserRole() : '');
    return in_array($role, [
        ROLE_MOTORPOOL,
        ROLE_APPROVER,
        ROLE_ADMIN,
        ROLE_ALL_FATHER,
        ROLE_CHIEF_ADMIN_FINANCE,
        ROLE_OIC_CHIEF_ADMIN_FINANCE,
    ], true);
}

function gasVoucherUsedVerifierRoles(): array
{
    return [ROLE_MOTORPOOL, ROLE_APPROVER, ROLE_ADMIN, ROLE_ALL_FATHER];
}

function gasVoucherWeeklyEmailRoles(): array
{
    return [
        ROLE_MOTORPOOL,
        ROLE_APPROVER,
        ROLE_CHIEF_ADMIN_FINANCE,
        ROLE_OIC_CHIEF_ADMIN_FINANCE,
    ];
}

/**
 * Week is Sunday through Saturday in Asia/Manila.
 *
 * @return array{start:string,end:string}
 */
function gasVoucherWeekBounds(?string $forDate = null): array
{
    $tz = new DateTimeZone('Asia/Manila');
    $d = new DateTimeImmutable($forDate ?: 'now', $tz);
    $dow = (int) $d->format('w');
    $start = $d->modify('-' . $dow . ' days')->setTime(0, 0, 0);
    $end = $start->modify('+6 days')->setTime(23, 59, 59);
    return [
        'start' => $start->format('Y-m-d'),
        'end' => $end->format('Y-m-d'),
    ];
}

function gasVoucherRequiresActualLiters(object $voucher): bool
{
    $unit = strtoupper(trim((string) ($voucher->unit ?? '')));
    return $unit === 'FULL TANK' || (float) ($voucher->quantity ?? 0) <= 0;
}

function gasVoucherValidateActualLiters(object $voucher, $liters): ?string
{
    if ($liters === '' || $liters === null) {
        return gasVoucherRequiresActualLiters($voucher)
            ? 'Actual liters from the receipt are required for a full tank.'
            : 'Actual liters from the receipt are required.';
    }
    if (!is_numeric($liters) || (float) $liters <= 0) {
        return 'Enter actual liters greater than zero, as shown on the receipt.';
    }
    if ((float) $liters > 9999) {
        return 'Actual liters look too high. Check the receipt.';
    }
    return null;
}

/** Live deploys sometimes got the mark-used PHP without migrations 066–068. */
function gasVoucherEnsureUsedSchema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pdo = db()->getConnection();
    $cols = [
        'actual_liters' => 'DECIMAL(10,2) NULL DEFAULT NULL',
        'actual_amount' => 'DECIMAL(12,2) NULL DEFAULT NULL',
        'receipt_path' => 'VARCHAR(255) NULL DEFAULT NULL',
        'receipt_no' => 'VARCHAR(80) NULL DEFAULT NULL',
        'utilized_at' => 'DATETIME NULL DEFAULT NULL',
        'utilized_by' => 'INT UNSIGNED NULL DEFAULT NULL',
    ];
    foreach ($cols as $name => $def) {
        $st = $pdo->query('SHOW COLUMNS FROM gas_vouchers LIKE ' . $pdo->quote($name));
        if ($st && !$st->fetch()) {
            $pdo->exec('ALTER TABLE gas_vouchers ADD COLUMN `' . $name . '` ' . $def);
        }
    }
}

/**
 * Keep the voucher station when it is already set. If live vouchers were
 * approved before a station was required, take the posted station instead.
 */
function gasVoucherResolveUsedStation(object $voucher, $posted, ?array $allowed = null): array
{
    $station = trim((string) ($voucher->gas_station ?? ''));
    if ($station !== '') {
        return [$station, null];
    }
    $posted = trim((string) $posted);
    if ($allowed === null) {
        $allowed = function_exists('getActiveGasStations') ? getActiveGasStations() : [];
    }
    if ($posted === '' || ($allowed !== [] && !in_array($posted, $allowed, true))) {
        return ['', 'Select the gasoline station. This voucher did not have one saved.'];
    }
    return [$posted, null];
}

function gasVoucherDecodeReceiptData(string $dataUrl): ?array
{
    if (!preg_match('#^data:(image/jpeg|image/png|image/webp|application/pdf);base64,([A-Za-z0-9+/=\s]+)$#', $dataUrl, $m)) {
        return null;
    }
    $raw = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
    if ($raw === false || $raw === '') {
        return null;
    }
    $ext = match ($m[1]) {
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        default => 'jpg',
    };
    return ['bytes' => $raw, 'ext' => $ext];
}

/** @return array{path:?string,error:?string,had_file:bool} */
function gasVoucherStoreReturnedReceipt(int $voucherId, array $file, string $dataUrl = ''): array
{
    $hasUpload = !empty($file['tmp_name'])
        && (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    $decoded = $dataUrl !== '' ? gasVoucherDecodeReceiptData($dataUrl) : null;
    if (!$hasUpload && $decoded === null) {
        return ['path' => null, 'error' => null, 'had_file' => false];
    }
    if (!class_exists('FileUpload', false)) {
        require_once dirname(__DIR__) . '/classes/FileUpload.php';
    }
    try {
        $handler = FileUpload::createGasVoucherReceiptHandler($voucherId);
    } catch (Throwable $e) {
        error_log('gas voucher receipt dir: ' . $e->getMessage());
        return ['path' => null, 'error' => 'Could not create the receipt folder. Check uploads permissions.', 'had_file' => true];
    }
    if ($hasUpload) {
        $uploaded = $handler->upload($file, 'receipt');
        if ($uploaded === false || $uploaded === '') {
            $msg = implode(' ', $handler->getErrors()) ?: 'Could not save the receipt. Try a smaller JPG, PNG, or PDF.';
            return ['path' => null, 'error' => $msg, 'had_file' => true];
        }
        return ['path' => $uploaded, 'error' => null, 'had_file' => true];
    }
    $saved = $handler->saveBytes($decoded['bytes'], $decoded['ext'], 'receipt');
    if ($saved === false || $saved === '') {
        $msg = implode(' ', $handler->getErrors()) ?: 'Could not save the receipt photo.';
        return ['path' => null, 'error' => $msg, 'had_file' => true];
    }
    return ['path' => $saved, 'error' => null, 'had_file' => true];
}

function gasVoucherUsedSettings(): object
{
    $row = db()->fetch('SELECT * FROM gas_voucher_used_settings WHERE id = 1');
    if ($row) {
        return $row;
    }
    return (object) [
        'id' => 1,
        'auto_saturday' => 1,
        'send_weekday' => 6,
        'send_time' => '08:00',
        'recipient_user_ids' => null,
    ];
}

function canManageGasVoucherWeeklyRecipients(): bool
{
    return (function_exists('isAdmin') && isAdmin())
        || (function_exists('isAllFather') && isAllFather());
}

/**
 * @return list<int>|null null = use default roles
 */
function gasVoucherWeeklyParseRecipientIds($raw): ?array
{
    if ($raw === null) {
        return null;
    }
    if (is_array($raw)) {
        $decoded = $raw;
    } else {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
    }
    $ids = [];
    foreach ($decoded as $id) {
        $n = (int) $id;
        if ($n > 0) {
            $ids[$n] = $n;
        }
    }
    return array_values($ids);
}

function gasVoucherWeeklyEncodeRecipientIds(array $ids): string
{
    return json_encode(gasVoucherWeeklyParseRecipientIds($ids) ?? [], JSON_THROW_ON_ERROR);
}

function gasVoucherWeeklyCandidateUsers(): array
{
    return db()->fetchAll(
        "SELECT id, name, email, role FROM users
         WHERE status = 'active' AND deleted_at IS NULL
           AND email IS NOT NULL AND TRIM(email) <> ''
         ORDER BY name ASC"
    );
}

function gasVoucherWeeklyUsersByIds(array $ids): array
{
    $ids = gasVoucherWeeklyParseRecipientIds($ids) ?? [];
    if ($ids === []) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    return db()->fetchAll(
        "SELECT id, name, email, role FROM users
         WHERE id IN ({$ph}) AND status = 'active' AND deleted_at IS NULL
           AND email IS NOT NULL AND TRIM(email) <> ''
         ORDER BY name ASC",
        $ids
    );
}

function gasVoucherUsedReportRows(string $start, string $end): array
{
    return db()->fetchAll(
        "SELECT gv.id, gv.voucher_no, gv.vehicle_plate, gv.driver_name, gv.gas_station,
                gv.fuel_type, gv.unit, gv.quantity, gv.actual_liters, gv.actual_amount, gv.date_withdrawn,
                gv.receipt_no,
                gv.utilized_at, gv.receipt_path, gv.fund_source, gv.purpose,
                verifier.name AS verified_by_name, verifier.role AS verified_by_role
         FROM gas_vouchers gv
         LEFT JOIN users verifier ON gv.utilized_by = verifier.id
         WHERE gv.deleted_at IS NULL
           AND gv.utilized_at IS NOT NULL
           AND gv.date_withdrawn BETWEEN ? AND ?
         ORDER BY gv.date_withdrawn ASC, gv.voucher_no ASC",
        [$start, $end]
    );
}

function gasVoucherReceiptOcrScripts(): string
{
    return '<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js"></script>'
        . '<script src="' . ASSETS_PATH . '/js/receipt-ocr-lib.js?v=' . e(APP_VERSION) . '"></script>'
        . '<script src="' . ASSETS_PATH . '/js/receipt-ocr.js?v=' . e(APP_VERSION) . '-livefix"></script>';
}

function gasVoucherWeeklyRecipientUsers(): array
{
    $settings = gasVoucherUsedSettings();
    $custom = gasVoucherWeeklyParseRecipientIds($settings->recipient_user_ids ?? null);
    if ($custom !== null) {
        return gasVoucherWeeklyUsersByIds($custom);
    }
    $roles = gasVoucherWeeklyEmailRoles();
    $ph = implode(',', array_fill(0, count($roles), '?'));
    return db()->fetchAll(
        "SELECT id, name, email, role FROM users
         WHERE role IN ({$ph}) AND status = 'active' AND deleted_at IS NULL
           AND email IS NOT NULL AND email <> ''",
        $roles
    );
}
