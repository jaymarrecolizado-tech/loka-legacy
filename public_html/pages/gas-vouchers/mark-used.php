<?php
/**
 * Mark an approved gas voucher as used after the receipt is returned.
 */

require_once INCLUDES_PATH . '/gas_voucher_used.php';

$voucherId = (int) get('id', 0);
if (!$voucherId) {
    redirectWith('/?page=gas-vouchers', 'danger', 'Invalid voucher.');
}

if (!canMarkGasVoucherUsed()) {
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'danger', 'Only a Motorpool Head, department Approver, Administrator, or All Father can mark a voucher used.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'info', 'Nothing was changed.');
}

requireCsrf();

$voucher = db()->fetch(
    "SELECT * FROM gas_vouchers WHERE id = ? AND deleted_at IS NULL",
    [$voucherId]
);
if (!$voucher) {
    redirectWith('/?page=gas-vouchers', 'danger', 'Voucher not found.');
}
if (($voucher->status ?? '') !== 'approved') {
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'danger', 'Only a fully approved voucher can be marked used.');
}
if (gasVoucherIsUsed($voucher)) {
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'info', 'This voucher is already marked used.');
}

$withdrawn = trim((string) post('date_withdrawn', date('Y-m-d')));
$liters = post('actual_liters', '');
$today = date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $withdrawn) || $withdrawn > $today) {
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'danger', 'Enter a valid date of use that is not in the future.');
}

$literError = gasVoucherValidateActualLiters($voucher, $liters);
if ($literError) {
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'danger', $literError);
}

if (empty($_FILES['receipt']['tmp_name']) || ($_FILES['receipt']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'danger', 'Upload a photo or PDF of the returned receipt.');
}

$handler = FileUpload::createGasVoucherReceiptHandler($voucherId);
$path = $handler->upload($_FILES['receipt'], 'receipt');
if ($path === false || $path === '') {
    $msg = implode(' ', $handler->getErrors()) ?: 'Could not save the receipt. Try a smaller JPG, PNG, or PDF.';
    redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'danger', $msg);
}

db()->update('gas_vouchers', [
    'date_withdrawn' => $withdrawn,
    'actual_liters' => round((float) $liters, 2),
    'receipt_path' => $path,
    'utilized_at' => date(DATETIME_FORMAT),
    'utilized_by' => userId(),
    'updated_at' => date(DATETIME_FORMAT),
], 'id = ?', [$voucherId]);

auditLog('mark_used', 'gas_voucher', $voucherId, null, [
    'date_withdrawn' => $withdrawn,
    'actual_liters' => (float) $liters,
    'verified_by' => userId(),
]);

$requesterId = (int) ($voucher->requested_by_user_id ?? 0);
if ($requesterId > 0) {
    notify(
        $requesterId,
        'gas_voucher_used',
        'Gas Voucher Marked Used',
        "Gas voucher {$voucher->voucher_no} was marked used after the receipt was returned.",
        '/?page=gas-vouchers&action=view&id=' . $voucherId,
        $voucherId
    );
}

redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'success', 'Voucher marked used. Receipt and actual liters saved.');
