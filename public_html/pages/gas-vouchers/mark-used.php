<?php
/**
 * Mark an approved gas voucher as used after the receipt is returned.
 */

require_once INCLUDES_PATH . '/gas_voucher_used.php';

$voucherId = (int) get('id', 0);
if (!$voucherId) {
    redirectWith('/?page=gas-vouchers', 'danger', 'Invalid voucher.');
}

$viewUrl = '/?page=gas-vouchers&action=view&id=' . $voucherId;
$formUrl = '/?page=gas-vouchers&action=mark-used&id=' . $voucherId;

if (!canMarkGasVoucherUsed()) {
    redirectWith($viewUrl, 'danger', 'Only a Motorpool Head, department Approver, Administrator, or All Father can mark a voucher used.');
}

$voucher = db()->fetch(
    "SELECT gv.*, u.name AS requester_name
     FROM gas_vouchers gv
     JOIN users u ON gv.requested_by_user_id = u.id
     WHERE gv.id = ? AND gv.deleted_at IS NULL",
    [$voucherId]
);
if (!$voucher) {
    redirectWith('/?page=gas-vouchers', 'danger', 'Voucher not found.');
}
if (($voucher->status ?? '') !== 'approved') {
    redirectWith($viewUrl, 'danger', 'Only a fully approved voucher can be marked used.');
}
$editingUsed = gasVoucherIsUsed($voucher);
if ($editingUsed && !canEditUsedGasVoucher()) {
    redirectWith($viewUrl, 'info', 'This voucher is already marked used.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    try {
        gasVoucherEnsureUsedSchema();
    } catch (Throwable $e) {
        error_log('gas voucher used schema: ' . $e->getMessage());
        redirectWith($formUrl, 'danger', 'Could not prepare the used-voucher columns. Ask All Father to run migrations 066–068.');
    }

    $withdrawn = trim((string) post('date_withdrawn', date('Y-m-d')));
    $liters = post('actual_liters', '');
    $receiptNo = gasVoucherSanitizeReceiptNo((string) post('receipt_no', ''));
    [$station, $stationError] = gasVoucherResolveUsedStation($voucher, post('gas_station', ''));
    $today = date('Y-m-d');
    if ($receiptNo === '') {
        redirectWith($formUrl, 'danger', 'Enter the receipt number from the returned receipt.');
    }
    if ($stationError) {
        redirectWith($formUrl, 'danger', $stationError);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $withdrawn) || $withdrawn > $today) {
        redirectWith($formUrl, 'danger', 'Enter a valid date of use that is not in the future.');
    }

    $amount = post('actual_amount', '');
    $literError = gasVoucherValidateActualLiters($voucher, $liters);
    if ($literError) {
        redirectWith($formUrl, 'danger', $literError);
    }
    $amountError = gasVoucherValidateActualAmount($amount);
    if ($amountError) {
        redirectWith($formUrl, 'danger', $amountError);
    }

    $stored = gasVoucherStoreReturnedReceipt(
        $voucherId,
        $_FILES['receipt'] ?? [],
        (string) post('receipt_data', '')
    );
    if ($stored['error']) {
        redirectWith($formUrl, 'danger', $stored['error']);
    }
    if (!$stored['had_file'] && (!$editingUsed || empty($voucher->receipt_path))) {
        redirectWith($formUrl, 'danger', 'Upload a photo or PDF of the returned receipt.');
    }
    $path = $stored['path'] ?: (string) ($voucher->receipt_path ?? '');

    $usedRow = [
        'date_withdrawn' => $withdrawn,
        'actual_liters' => round((float) $liters, 2),
        'actual_amount' => round((float) $amount, 2),
        'receipt_path' => $path,
        'receipt_no' => $receiptNo,
        'gas_station' => $station,
        'updated_at' => date(DATETIME_FORMAT),
    ];
    if (!$editingUsed) {
        $usedRow['utilized_at'] = date(DATETIME_FORMAT);
        $usedRow['utilized_by'] = userId();
    }

    try {
        db()->update('gas_vouchers', $usedRow, 'id = ?', [$voucherId]);
    } catch (Throwable $e) {
        error_log('mark gas voucher used: ' . $e->getMessage());
        redirectWith($formUrl, 'danger', 'Could not save. If this is live, run gas voucher migrations 066–068, then try again.');
    }

    try {
        auditLog($editingUsed ? 'update_used' : 'mark_used', 'gas_voucher', $voucherId, null, [
            'date_withdrawn' => $withdrawn,
            'actual_liters' => (float) $liters,
            'actual_amount' => (float) $amount,
            'receipt_no' => $receiptNo,
            'gas_station' => $station,
            'verified_by' => userId(),
        ]);
    } catch (Throwable $e) {
        error_log('mark used audit: ' . $e->getMessage());
    }

    if (!$editingUsed) {
        $requesterId = (int) ($voucher->requested_by_user_id ?? 0);
        if ($requesterId > 0) {
            try {
                notify(
                    $requesterId,
                    'gas_voucher_used',
                    'Gas Voucher Marked Used',
                    "Gas voucher {$voucher->voucher_no} was marked used after the receipt was returned.",
                    $viewUrl,
                    $voucherId
                );
            } catch (Throwable $e) {
                error_log('mark used notify: ' . $e->getMessage());
            }
        }
    }

    redirectWith(
        $viewUrl,
        'success',
        $editingUsed
            ? 'Used voucher details saved.'
            : 'Voucher marked used. Receipt and actual liters saved.'
    );
}

$pageTitle = ($editingUsed ? 'Edit used: ' : 'Mark used: ') . $voucher->voucher_no;
require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="max-w-3xl mx-auto">
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-sm-between gap-3 mb-4">
            <div>
                <h1 class="fs-3 fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-check2-circle"></i><?= $editingUsed ? 'Edit used details' : 'Mark as used' ?>
                </h1>
                <div class="small text-muted mt-1">
                    <a href="<?= APP_URL ?>">Dashboard</a>
                    <span class="mx-1">/</span>
                    <a href="<?= APP_URL ?>/?page=gas-vouchers">Gas Vouchers</a>
                    <span class="mx-1">/</span>
                    <a href="<?= APP_URL . e($viewUrl) ?>"><?= e($voucher->voucher_no) ?></a>
                    <span class="mx-1">/</span>
                    <span><?= $editingUsed ? 'Edit used details' : 'Mark as used' ?></span>
                </div>
            </div>
            <a href="<?= APP_URL . e($viewUrl) ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left me-1"></i>Back
            </a>
        </div>

        <div class="card mb-4">
            <div class="card-header bg-white">
                <h2 class="card-title mb-0"><?= e($voucher->voucher_no) ?></h2>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-4">
                        <div class="small text-muted">Driver / bearer</div>
                        <div class="fw-semibold"><?= e($voucher->driver_name) ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="small text-muted">Vehicle</div>
                        <div class="fw-semibold"><?= e($voucher->vehicle_plate) ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="small text-muted">Fuel</div>
                        <div class="fw-semibold"><?= e($voucher->quantity) ?> <?= e($voucher->unit) ?> · <?= e($voucher->fuel_type) ?></div>
                    </div>
                    <div class="col-12">
                        <div class="small text-muted">Purpose</div>
                        <div><?= e($voucher->purpose) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-white">
                <h2 class="card-title mb-0">Returned receipt</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= APP_URL . e($formUrl) ?>" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <?php require PAGES_PATH . '/gas-vouchers/partials/receipt-used-fields.php'; ?>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check2-circle me-1"></i><?= $editingUsed ? 'Save used details' : 'Mark as used' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$pageScripts = gasVoucherReceiptOcrScripts();
require_once INCLUDES_PATH . '/footer.php';
?>
