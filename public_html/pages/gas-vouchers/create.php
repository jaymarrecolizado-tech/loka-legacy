<?php
/**
 * LOKA - Gas Voucher Create / Edit Page
 */

if (!canAccessGasVouchers()) {
    redirectWith('/?page=dashboard', 'danger', 'You do not have permission to access this page.');
}


$isEdit  = (get('action') === 'edit');
$voucherId = (int) get('id', 0);
$voucher = null;
$isUsedEdit = false;
$errors  = [];
// Plan #34 — step the first validation error belongs to (1 Voucher details,
// 2 Vehicle & driver, 3 Fuel & articles, 4 Fund & purpose). Drives the
// failed-POST scroll/focus jump, mirroring Plan #33.
$firstErrorStep = 0;
$addError = static function (string $msg, int $step) use (&$errors, &$firstErrorStep): void {
    $errors[] = $msg;
    if ($firstErrorStep === 0) {
        $firstErrorStep = $step;
    }
};

// Auto-generate voucher number: YYYY-MM-NNN
function generateVoucherNo(): string {
    $year  = date('Y');
    $month = date('m');
    $prefix = "{$year}-{$month}-";
    $last = db()->fetchColumn(
        "SELECT voucher_no FROM gas_vouchers WHERE voucher_no LIKE ? ORDER BY voucher_no DESC LIMIT 1",
        ["{$prefix}%"]
    );
    if ($last) {
        $parts = explode('-', $last);
        $seq = (int) end($parts) + 1;
    } else {
        $seq = 1;
    }
    return $prefix . str_pad($seq, 3, '0', STR_PAD_LEFT);
}

// Fetch for edit
if ($isEdit) {
    $voucher = db()->fetch("SELECT * FROM gas_vouchers WHERE id = ? AND deleted_at IS NULL", [$voucherId]);
    if (!$voucher) {
        redirectWith('/?page=gas-vouchers', 'danger', 'Voucher not found.');
    }
    // Owner/Admin: draft or revision. Officers: pending_review / pending_budget / pending_approval.
    // Super admin / All Father may still correct a voucher after it is marked used.
    $canEdit = false;
    $isOwner = ((int) $voucher->requested_by_user_id === (int) userId()) || isAdmin();
    if (in_array($voucher->status, ['draft', 'revision'], true) && $isOwner) {
        $canEdit = true;
    } elseif (in_array($voucher->status, ['pending_review', 'pending_approval'], true)) {
        if (isApprover() || isMotorpool() || isAdmin() || isChiefAdminFinance()) $canEdit = true;
    } elseif ($voucher->status === 'pending_budget' && isBudgetOfficer()) {
        $canEdit = true;
    } elseif (gasVoucherIsUsed($voucher) && canEditUsedGasVoucher()) {
        $canEdit = true;
    }

    if (!$canEdit) {
        if ($voucher->status !== 'draft') {
            redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'warning', 'Voucher cannot be edited at this stage.');
        } else {
            redirectWith('/?page=gas-vouchers', 'danger', 'Access denied.');
        }
    }
    $isUsedEdit = gasVoucherIsUsed($voucher);
    $pageTitle = $isUsedEdit ? 'Edit used gas voucher' : 'Edit Gas Voucher';
} else {
    $pageTitle = 'New Gas Voucher';
}

// Build vehicles list for datalist
$vehicles = db()->fetchAll("SELECT plate_number FROM vehicles WHERE deleted_at IS NULL ORDER BY plate_number ASC");

// Build drivers list for datalist
$driversList = db()->fetchAll("SELECT u.name FROM drivers d JOIN users u ON d.user_id = u.id WHERE d.deleted_at IS NULL ORDER BY u.name ASC");

// Fetch Motorpool Heads for signatory selection
$motorpoolHeads = db()->fetchAll(
    "SELECT id, name FROM users WHERE role = ? AND deleted_at IS NULL AND status = 'active' ORDER BY name",
    [ROLE_MOTORPOOL]
);

// Fetch Chief Admin & Finance users for signatory selection
$chiefFinanceUsers = db()->fetchAll(
    "SELECT id, name FROM users WHERE role IN (?, ?) AND deleted_at IS NULL AND status = 'active' ORDER BY name",
    [ROLE_CHIEF_ADMIN_FINANCE, ROLE_OIC_CHIEF_ADMIN_FINANCE]
);

// Fetch Budget Officer pool for the preferred-officer selection (Plan #31)
$budgetOfficers = budgetOfficerPool();

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $action       = post('form_action', 'save_draft');
    $driverName   = postSafe('driver_name', '', 100);
    $vehiclePlate = postSafe('vehicle_plate', '', 30);
    $gasStation   = postSafe('gas_station', '', 150);
    $fuelType     = post('fuel_type', 'Diesel');
    $quantityMode = post('quantity_mode', 'liters'); // 'full' or 'liters'
    if ($quantityMode === 'full') {
        $quantity = 0;          // sentinel for FULL TANK
        $unit     = 'FULL TANK';
    } else {
        $rawQty   = post('quantity', '20');
        $quantity = (float) $rawQty;
        $unit     = postSafe('unit', 'Liters', 20);
    }
    $otherItems   = postSafe('other_items', '', 500);
    $otherQty     = post('other_qty', '');
    require_once INCLUDES_PATH . '/gas_voucher_print.php';
    $otherUnit    = gasVoucherNormalizeUnit(postSafe('other_unit', '', 20));
    $otherItems2  = postSafe('other_items_2', '', 500);
    $otherQty2    = post('other_qty_2', '');
    $otherUnit2   = gasVoucherNormalizeUnit(postSafe('other_unit_2', '', 20));
    if ($quantityMode !== 'full') {
        $unit = gasVoucherNormalizeUnit($unit) ?: 'Liters';
    }
    $fundSource   = postSafe('fund_source', '', 100);
    $purpose      = postSafe('purpose', '', 1000);
    $chargeableAgainst = postSafe('chargeable_against', '', 100);
    $requestDate  = post('request_date', date('Y-m-d'));
    $saro         = postSafe('saro_no', '', 50);
    $dateWithdrawn = post('date_withdrawn', '');
    $usedReceiptNo = $isUsedEdit ? gasVoucherSanitizeReceiptNo((string) post('receipt_no', '')) : '';
    $usedLiters = $isUsedEdit ? post('actual_liters', '') : '';
    $usedAmount = $isUsedEdit ? post('actual_amount', '') : '';
    $requestedReviewerId = (int) post('requested_reviewer_id', 0) ?: null;
    $requestedApproverId = (int) post('requested_approver_id', 0) ?: null;
    $requestedBudgetOfficerId = (int) post('requested_budget_officer_id', 0) ?: null;

    $allowedStations = getActiveGasStations();
    // Allow editing a voucher that already has an inactive station
    if ($isEdit && $voucher && $voucher->gas_station && !in_array($voucher->gas_station, $allowedStations, true)) {
        $allowedStations[] = $voucher->gas_station;
    }

    // Validation
    if (empty($driverName))   $addError('Driver name is required.', 2);
    if (empty($vehiclePlate)) $addError('Vehicle plate number is required.', 2);
    if (empty($gasStation) || !in_array($gasStation, $allowedStations, true)) $addError('Please select a valid gas station.', 1);
    if (empty($fuelType) || !in_array($fuelType, ['Gasoline', 'Diesel'])) $addError('Invalid fuel type.', 3);
    if ($quantityMode !== 'full' && $quantity <= 0) $addError('Quantity must be greater than 0.', 3);
    if (empty($unit))         $addError('Unit is required.', 3);
    if (empty($fundSource))   $addError('Fund source is required.', 4);
    if (empty($purpose))      $addError('Purpose is required.', 4);
    if (empty($requestDate))  $addError('Request date is required.', 1);
    if ($isUsedEdit) {
        $today = date('Y-m-d');
        if ($usedReceiptNo === '') {
            $addError('Enter the receipt number from the returned receipt.', 5);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $dateWithdrawn) || $dateWithdrawn > $today) {
            $addError('Enter a valid date of use that is not in the future.', 5);
        }
        $literError = gasVoucherValidateActualLiters($voucher, $usedLiters);
        if ($literError) {
            $addError($literError, 5);
        }
        $amountError = gasVoucherValidateActualAmount($usedAmount);
        if ($amountError) {
            $addError($amountError, 5);
        }
    }

    // Lookup vehicle_id if plate matches
    $vehicleRow = db()->fetch("SELECT id FROM vehicles WHERE plate_number = ? AND deleted_at IS NULL", [$vehiclePlate]);
    $vehicleId  = $vehicleRow ? $vehicleRow->id : null;

    if (empty($errors)) {
        $officerStatuses = ['pending_review', 'pending_budget', 'pending_approval'];
        if ($isEdit && in_array($voucher->status, $officerStatuses, true)) {
            $newStatus = $voucher->status; // Preserve status for officers making corrections
        } elseif ($isEdit && gasVoucherIsUsed($voucher)) {
            $newStatus = $voucher->status; // Keep approved / used
        } elseif ($isEdit && $voucher->status === 'revision') {
            $newStatus = ($action === 'submit') ? 'pending_review' : 'revision';
        } else {
            $newStatus = ($action === 'submit') ? 'pending_review' : 'draft';
        }

        $data = [
            'driver_name'        => $driverName,
            'vehicle_plate'      => strtoupper($vehiclePlate),
            'vehicle_id'         => $vehicleId,
            'gas_station'        => $gasStation,
            'fuel_type'          => $fuelType,
            'quantity'           => $quantity,
            'unit'               => $unit,
            'other_items'        => $otherItems ?: null,
            'other_qty'          => ($otherQty !== '' && $otherQty !== null) ? (float) $otherQty : null,
            'other_unit'         => $otherUnit ?: null,
            'fund_source'        => $fundSource,
            'purpose'            => $purpose,
            'chargeable_against' => $chargeableAgainst ?: null,
            'request_date'       => $requestDate,
            'saro_no'            => $saro ?: null,
            'date_withdrawn'     => $dateWithdrawn ?: null,
            'status'             => $newStatus,
            'requested_reviewer_id' => $requestedReviewerId,
            'requested_approver_id' => $requestedApproverId,
            'requested_budget_officer_id' => $requestedBudgetOfficerId,
            'updated_at'         => date(DATETIME_FORMAT),
        ];
        if (db()->fetch("SHOW COLUMNS FROM gas_vouchers LIKE 'other_items_2'")) {
            $data['other_items_2'] = $otherItems2 ?: null;
            $data['other_qty_2'] = ($otherQty2 !== '' && $otherQty2 !== null) ? (float) $otherQty2 : null;
            $data['other_unit_2'] = $otherUnit2 ?: null;
        }
        if ($isUsedEdit) {
            $data['receipt_no'] = $usedReceiptNo;
            $data['actual_liters'] = round((float) $usedLiters, 2);
            $data['actual_amount'] = round((float) $usedAmount, 2);
            $newFile = !empty($_FILES['receipt']['tmp_name'])
                && (($_FILES['receipt']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
            if ($newFile) {
                $handler = FileUpload::createGasVoucherReceiptHandler($voucherId);
                $path = $handler->upload($_FILES['receipt'], 'receipt');
                if ($path === false || $path === '') {
                    $addError(implode(' ', $handler->getErrors()) ?: 'Could not save the receipt. Try a smaller JPG, PNG, or PDF.', 5);
                } else {
                    $data['receipt_path'] = $path;
                }
            }
        }

        if (empty($errors)) {
        db()->beginTransaction();
        try {
            if ($isEdit) {
                db()->update('gas_vouchers', $data, 'id = ?', [$voucherId]);
                $message = ($newStatus === 'pending_review' && $voucher->status !== 'pending_review')
                    ? 'Gas voucher submitted for review.'
                    : 'Gas voucher updated.';
                auditLog('update', 'gas_voucher', $voucherId);
                db()->commit();

                if ($newStatus === 'pending_review' && $voucher->status !== 'pending_review') {
                    // Notify only the selected reviewer, or all approvers if none selected
                    $requester = currentUser();
                    $resubmit = $voucher->status === 'revision';
                    $nTitle = $resubmit ? 'Gas Voucher Resubmitted' : 'New Gas Voucher Request';
                    $nMsg = $resubmit
                        ? "Gas voucher {$voucher->voucher_no} was revised and resubmitted for review by {$requester->name}."
                        : "A new gas voucher has been submitted for review by {$requester->name}.";
                    if ($requestedReviewerId) {
                        notify($requestedReviewerId, 'gas_voucher_submitted', $nTitle, $nMsg, '/?page=gas-vouchers&action=view&id=' . $voucherId, $voucherId);
                    } else {
                        $approvers = db()->fetchAll(
                            "SELECT id FROM users WHERE role IN (?, ?, ?) AND deleted_at IS NULL",
                            [ROLE_APPROVER, ROLE_MOTORPOOL, ROLE_ADMIN]
                        );
                        foreach ($approvers as $approver) {
                            notify($approver->id, 'gas_voucher_submitted', $nTitle, $nMsg, '/?page=gas-vouchers&action=view&id=' . $voucherId, $voucherId);
                        }
                    }
                }

                redirectWith('/?page=gas-vouchers&action=view&id=' . $voucherId, 'success', $message);
            } else {
                $data['voucher_no']          = generateVoucherNo();
                $data['requested_by_user_id'] = userId();
                $data['payment_status']       = 'unpaid';
                $data['created_at']           = date(DATETIME_FORMAT);
                $id = db()->insert('gas_vouchers', $data);
                auditLog('create', 'gas_voucher', $id);
                db()->commit();
                $message = $newStatus === 'pending_review'
                    ? 'Gas voucher submitted for review.'
                    : 'Gas voucher saved as draft.';

                if ($newStatus === 'pending_review') {
                    // Notify only selected reviewers/approvers
                    $notifiedIds = [];
                    $requester = currentUser();
                    $url = '/?page=gas-vouchers&action=view&id=' . $id;

                    if ($requestedReviewerId) {
                        notify($requestedReviewerId, 'gas_voucher_submitted', 'New Gas Voucher Request', "A new gas voucher has been submitted for review by {$requester->name}.", $url, $id);
                        $notifiedIds[] = $requestedReviewerId;
                    }
                    if ($requestedApproverId) {
                        notify($requestedApproverId, 'gas_voucher_submitted', 'New Gas Voucher Request', "A new gas voucher has been submitted for your final approval by {$requester->name}.", $url, $id);
                        $notifiedIds[] = $requestedApproverId;
                    }
                    if (empty($notifiedIds)) {
                        $approvers = db()->fetchAll(
                            "SELECT id FROM users WHERE role IN (?, ?, ?, ?, ?) AND deleted_at IS NULL",
                            [ROLE_APPROVER, ROLE_MOTORPOOL, ROLE_ADMIN, ROLE_CHIEF_ADMIN_FINANCE, ROLE_OIC_CHIEF_ADMIN_FINANCE]
                        );
                        foreach ($approvers as $approver) {
                            notify($approver->id, 'gas_voucher_submitted', 'New Gas Voucher Request', "A new gas voucher has been submitted for review by {$requester->name}.", $url, $id);
                        }
                    }
                }

                redirectWith('/?page=gas-vouchers&action=view&id=' . $id, 'success', $message);
            }
        } catch (Exception $e) {
            db()->rollback();
            $errors[] = 'Database error: ' . $e->getMessage();
        }
        }
    }
}

// Pre-fill defaults
$d = $voucher ?? null;
$defaultDate = date('Y-m-d');
$showSignatoryPicks = !$isEdit || in_array((string) ($voucher->status ?? ''), ['draft', 'revision'], true);

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="max-w-3xl mx-auto">

        <!-- Page Header -->
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-sm-between gap-4 mb-2">
            <div>
                <h1 class="fs-3 fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-fuel-pump"></i><?= $pageTitle ?>
                </h1>
                <div class="small text-muted mt-1">
                    <a href="<?= APP_URL ?>" class="">Dashboard</a>
                    <span class="mx-1">/</span>
                    <a href="<?= APP_URL ?>/?page=gas-vouchers" class="">Gas Vouchers</a>
                    <span class="mx-1">/</span>
                    <span><?= $pageTitle ?></span>
                </div>
                <div class="small text-muted">
                    <?php if (!empty($isUsedEdit)): ?>
                    This voucher is already marked used. Saving keeps it used and updates the details.
                    <?php else: ?>
                    After submit: Motorpool review &rarr; Budget Officer &rarr; Chief Admin &amp; Finance &rarr; Print.
                    <?php endif; ?>
                </div>
            </div>
            <a href="<?= APP_URL ?>/?page=gas-vouchers" class="btn btn-secondary">
                <i class="bi bi-arrow-left me-1"></i>Back
            </a>
        </div>

        <?php if ($isEdit && ($voucher->status ?? '') === 'revision' && !empty($voucher->revision_reason)): ?>
        <div class="alert alert-warning mb-4">
            <strong>Returned for revision.</strong> <?= e($voucher->revision_reason) ?>
        </div>
        <?php endif; ?>
        <?php if (!empty($isUsedEdit)): ?>
        <div class="alert alert-info mb-4">
            <strong>Used voucher.</strong> Only an Administrator or All Father can edit it. Status stays approved and used.
        </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <ul class="mb-0 list-disc list-inside">
                <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <style>
            .gv-step-badge {
                display: inline-flex; align-items: center; justify-content: center;
                width: 1.6rem; height: 1.6rem; border-radius: 50%;
                background: #0d6efd; color: #fff; font-size: .8rem; font-weight: 600; flex: 0 0 auto;
            }
            .gv-stepper { row-gap: .4rem; }
            .gv-stepper .gv-step-pill {
                display: inline-flex; align-items: center; gap: .45rem;
                padding: .25rem .8rem .25rem .3rem;
                border: 1px solid #dee2e6; border-radius: 50rem;
                background: #fff; color: #212529; text-decoration: none; font-size: .82rem; line-height: 1.2;
            }
            .gv-stepper .gv-step-pill .gv-step-badge { width: 1.4rem; height: 1.4rem; font-size: .72rem; background: #e9ecef; color: #495057; }
            .gv-stepper .gv-step-pill.active { border-color: #0d6efd; }
            .gv-stepper .gv-step-pill.active .gv-step-badge { background: #0d6efd; color: #fff; }
            .gv-step { scroll-margin-top: 82px; }
            .gv-step.has-error { border-color: #dc3545; }
        </style>

        <div class="gv-stepper d-flex flex-wrap align-items-center gap-2 mb-3" aria-label="Form sections">
            <a class="gv-step-pill active" href="#gvStep1"><span class="gv-step-badge">1</span>Voucher details</a>
            <a class="gv-step-pill" href="#gvStep2"><span class="gv-step-badge">2</span>Vehicle &amp; driver</a>
            <a class="gv-step-pill" href="#gvStep3"><span class="gv-step-badge">3</span>Fuel &amp; articles</a>
            <a class="gv-step-pill" href="#gvStep4"><span class="gv-step-badge">4</span>Fund &amp; purpose</a>
            <?php if (!empty($isUsedEdit)): ?>
            <a class="gv-step-pill" href="#gvStep5"><span class="gv-step-badge">5</span>Used receipt</a>
            <?php endif; ?>
        </div>

        <form method="POST" id="voucherForm" enctype="multipart/form-data">
            <?= csrfField() ?>

            <!-- Step 1 · Voucher details -->
            <div class="card shadow-sm gv-step mb-4" id="gvStep1" tabindex="-1">
                <div class="card-header bg-white d-flex align-items-center gap-2">
                    <span class="gv-step-badge">1</span><strong>Voucher details</strong>
                </div>
                <div class="card-body">
                    <div class="row g-4">
                        <?php if ($isEdit): ?>
                        <div class="col-md-6">
                            <label class="form-label small">Voucher No.</label>
                            <input type="text" class="form-control w-100" value="<?= e($voucher->voucher_no) ?>" disabled>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-<?= $isEdit ? '6' : '4' ?>">
                            <label class="form-label small">Request Date <span class="text-danger">*</span></label>
                            <input type="date" name="request_date" class="form-control w-100"
                                   value="<?= e($d ? $d->request_date : $defaultDate) ?>" required>
                        </div>
                        <div class="col-md-<?= $isEdit ? '12' : '8' ?>">
                            <label class="form-label small">Gas Station <span class="text-danger">*</span></label>
                            <select name="gas_station" class="form-select w-100" required>
                                <option value="">-- Select Gas Station --</option>
                                <?php
                                $stations = getActiveGasStations();
                                $currentStation = $d?->gas_station ?? '';
                                if ($currentStation !== '' && !in_array($currentStation, $stations, true)) {
                                    // keep inactive value visible when editing
                                    $stations[] = $currentStation;
                                }
                                foreach ($stations as $st):
                                ?>
                                <option value="<?= e($st) ?>" <?= $currentStation === $st ? 'selected' : '' ?>><?= e($st) ?><?php if (!getActiveGasStations() || !in_array($st, getActiveGasStations(), true)) echo ' (inactive)'; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label class="form-label">
                                <span class="form-text text-muted d-block small text-muted">Select the gas station where the voucher will be used.</span>
                            </label>
                        </div>
                        <?php if (!$showSignatoryPicks): ?>
                        <input type="hidden" name="requested_reviewer_id" value="<?= (int) ($voucher->requested_reviewer_id ?? 0) ?>">
                        <input type="hidden" name="requested_budget_officer_id" value="<?= (int) ($voucher->requested_budget_officer_id ?? 0) ?>">
                        <input type="hidden" name="requested_approver_id" value="<?= (int) ($voucher->requested_approver_id ?? 0) ?>">
                        <?php endif; ?>
                        <?php if ($showSignatoryPicks): ?>
                        <div class="col-md-4">
                            <label class="form-label small">Motorpool Head</label>
                            <select name="requested_reviewer_id" class="form-select w-100">
                                <option value="">-- Auto-assign --</option>
                                <?php foreach ($motorpoolHeads as $mp): ?>
                                <option value="<?= $mp->id ?>" <?= (int) ($d?->requested_reviewer_id ?? 0) === (int) $mp->id ? 'selected' : '' ?>><?= e($mp->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label class="form-label">
                                <span class="form-text text-muted d-block small text-muted">Preferred reviewer (optional)</span>
                            </label>
                        </div>
                        <?php if (!empty($budgetOfficers)): ?>
                        <div class="col-md-4">
                            <label class="form-label small">Budget Officer</label>
                            <select name="requested_budget_officer_id" class="form-select w-100">
                                <option value="">-- Auto-assign --</option>
                                <?php foreach ($budgetOfficers as $bo): ?>
                                <option value="<?= $bo->id ?>" <?= (int) ($d?->requested_budget_officer_id ?? 0) === (int) $bo->id ? 'selected' : '' ?>>
                                    <?= e($bo->name) ?><?= ((int) $bo->is_oic_budget_officer === 1 && (int) $bo->is_budget_officer !== 1) ? ' (OIC)' : '' ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <label class="form-label">
                                <span class="form-text text-muted d-block small text-muted">Preferred Budget Officer (optional)</span>
                            </label>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-4">
                            <label class="form-label small">Chief Admin & Finance</label>
                            <select name="requested_approver_id" class="form-select w-100">
                                <option value="">-- Auto-assign --</option>
                                <?php foreach ($chiefFinanceUsers as $cf): ?>
                                <option value="<?= $cf->id ?>" <?= (int) ($d?->requested_approver_id ?? 0) === (int) $cf->id ? 'selected' : '' ?>><?= e($cf->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label class="form-label">
                                <span class="form-text text-muted d-block small text-muted">Preferred approver (optional)</span>
                            </label>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Step 2 · Vehicle & driver -->
            <div class="card shadow-sm gv-step mb-4" id="gvStep2" tabindex="-1">
                <div class="card-header bg-white d-flex align-items-center gap-2">
                    <span class="gv-step-badge">2</span><strong>Vehicle &amp; driver</strong>
                </div>
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label small">Driver / Bearer <span class="text-danger">*</span></label>
                            <input type="text" name="driver_name" class="form-control w-100"
                                   list="driverList"
                                   placeholder="Select or type full name"
                                   value="<?= e($d?->driver_name ?? '') ?>" required>
                            <datalist id="driverList">
                                <?php foreach ($driversList as $drv): ?>
                                <option value="<?= e($drv->name) ?>">
                                <?php endforeach; ?>
                            </datalist>
                            <label class="form-label">
                                <span class="form-text text-muted d-block small text-muted">Select an existing driver or type a name manually if they're not listed.</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Vehicle Plate Number <span class="text-danger">*</span></label>
                            <input type="text" name="vehicle_plate" class="form-control w-100"
                                   list="plateList"
                                   placeholder="e.g., SJN 940"
                                   value="<?= e($d?->vehicle_plate ?? '') ?>" required>
                            <datalist id="plateList">
                                <?php foreach ($vehicles as $veh): ?>
                                <option value="<?= e($veh->plate_number) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 3 · Fuel & articles -->
            <div class="card shadow-sm gv-step mb-4" id="gvStep3" tabindex="-1">
                <div class="card-header bg-white d-flex align-items-center gap-2">
                    <span class="gv-step-badge">3</span><strong>Fuel &amp; articles</strong>
                </div>
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-md-4">
                            <label class="form-label small">Fuel Type <span class="text-danger">*</span></label>
                            <select name="fuel_type" class="form-select w-100" required>
                                <option value="Gasoline" <?= ($d?->fuel_type ?? 'Diesel') === 'Gasoline' ? 'selected' : '' ?>>Gasoline</option>
                                <option value="Diesel" <?= ($d?->fuel_type ?? 'Diesel') === 'Diesel' ? 'selected' : '' ?>>Diesel</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small">Quantity <span class="text-danger">*</span></label>
                            <?php
                                // Determine initial mode from existing data
                                $initMode = 'liters';
                                $initQty  = 20;
                                if ($d) {
                                    if ($d->unit === 'FULL TANK' || $d->quantity == 0) {
                                        $initMode = 'full';
                                    } else {
                                        $initQty = $d->quantity ? (float)$d->quantity : 20;
                                    }
                                }
                            ?>
                            <!-- Hidden mode field -->
                            <input type="hidden" name="quantity_mode" id="quantityMode" value="<?= $initMode ?>">
                            <input type="hidden" name="unit" id="unitHidden" value="<?= $initMode === 'full' ? 'FULL TANK' : 'Liters' ?>">

                            <!-- Toggle buttons -->
                            <div class="btn-group w-100 mb-2" role="group" id="qtyToggleGroup">
                                <button type="button" id="btnFullTank"
                                        class="btn <?= $initMode === 'full' ? 'btn-warning' : 'btn-outline-warning' ?> fw-semibold flex-grow-1"
                                        onclick="setQtyMode('full')">
                                    <i class="bi bi-fuel-pump-fill me-1"></i>Full Tank
                                </button>
                                <button type="button" id="btnLiters"
                                        class="btn <?= $initMode === 'liters' ? 'btn-primary' : 'btn-outline-primary' ?> fw-semibold flex-grow-1"
                                        onclick="setQtyMode('liters')">
                                    <i class="bi bi-123 me-1"></i>Specify Liters
                                </button>
                            </div>

                            <!-- Numeric input (shown only in 'liters' mode) -->
                            <div id="litersInputWrap" style="<?= $initMode === 'full' ? 'display:none;' : '' ?>">
                                <div class="input-group w-100">
                                    <input type="number" name="quantity" id="quantityInput"
                                           class="form-control"
                                           step="0.01" min="0.01"
                                           placeholder="20"
                                           value="<?= e($initMode === 'liters' ? $initQty : 20) ?>">
                                    <span class="input-group-text">liters</span>
                                </div>
                                <label class="form-label">
                                    <span class="form-text text-muted d-block small text-muted">Default: 20 liters. Enter the exact amount needed.</span>
                                </label>
                            </div>

                            <!-- Full Tank indicator (shown only in 'full' mode) -->
                            <div id="fullTankIndicator" style="<?= $initMode === 'full' ? '' : 'display:none;' ?>">
                                <div class="alert alert-warning small d-flex align-items-center gap-2">
                                    <i class="bi bi-fuel-pump-fill fs-5"></i>
                                    <span><strong>Full Tank</strong> — Fill the vehicle to full capacity.</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-12 mt-2">
                            <hr class="border-base-300">
                            <label class="form-label small">Other Articles / Particulars (Optional)</label>
                            <datalist id="otherUnitOptions">
                                <option value="liters"></option>
                                <option value="ML"></option>
                                <option value="pcs"></option>
                                <option value="bottles"></option>
                                <option value="cans"></option>
                                <option value="quarts"></option>
                            </datalist>
                            <div class="row g-2">
                                <div class="col-md-3">
                                    <input type="number" name="other_qty" class="form-control form-control-sm w-100" step="0.01" min="0.01" placeholder="Qty" value="<?= e($d?->other_qty ?? '') ?>">
                                </div>
                                <div class="col-md-3">
                                    <input type="text" name="other_unit" class="form-control form-control-sm w-100" list="otherUnitOptions" placeholder="liters" value="<?= e($d?->other_unit ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <input type="text" name="other_items" class="form-control form-control-sm w-100" placeholder="e.g., Engine oil" value="<?= e($d?->other_items ?? '') ?>">
                                </div>
                            </div>
                            <div class="row g-2 mt-1">
                                <div class="col-md-3">
                                    <input type="number" name="other_qty_2" class="form-control form-control-sm w-100" step="0.01" min="0.01" placeholder="Qty" value="<?= e($d?->other_qty_2 ?? '') ?>">
                                </div>
                                <div class="col-md-3">
                                    <input type="text" name="other_unit_2" class="form-control form-control-sm w-100" list="otherUnitOptions" placeholder="ML" value="<?= e($d?->other_unit_2 ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <input type="text" name="other_items_2" class="form-control form-control-sm w-100" placeholder="e.g., Brake fluid" value="<?= e($d?->other_items_2 ?? '') ?>">
                                </div>
                            </div>
                            <label class="form-label">
                                <span class="form-text text-muted d-block small text-muted">Use a separate line for each extra item (qty, unit, article). Example: Engine oil in liters, Brake fluid in ML.</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 4 · Fund & purpose -->
            <div class="card shadow-sm gv-step mb-4" id="gvStep4" tabindex="-1">
                <div class="card-header bg-white d-flex align-items-center gap-2">
                    <span class="gv-step-badge">4</span><strong>Fund &amp; purpose</strong>
                </div>
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label small">Fund Source <span class="text-danger">*</span></label>
                            <input type="text" name="fund_source" class="form-control w-100"
                                   list="fundList"
                                   placeholder="e.g., Free WiFi, GASS, ELGU"
                                   value="<?= e($d?->fund_source ?? '') ?>" required>
                            <datalist id="fundList">
                                <option value="GASS">
                                <option value="Free WiFi">
                                <option value="ELGU">
                                <option value="ILCDB">
                                <option value="DRRM/GECS">
                                <option value="DTC/Tech4ED">
                                <option value="PNPKI">
                                <option value="IIDB">
                                <option value="NBP/GovNet">
                                <option value="GENERAL FUNDS">
                                <option value="Cybersecurity">
                                <option value="eGOV">
                                <option value="GOVNET">
                            </datalist>
                            <label class="form-label">
                                <span class="form-text text-muted d-block small text-muted">The project/program the fuel is derived from.</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Purpose <span class="text-danger">*</span></label>
                            <textarea name="purpose" class="form-control w-100" rows="3"
                                      placeholder="Describe the purpose of this fuel request..."
                                      required maxlength="1000"><?= e($d?->purpose ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($isUsedEdit)): ?>
            <div class="card shadow-sm gv-step mb-4" id="gvStep5" tabindex="-1">
                <div class="card-header bg-white d-flex align-items-center gap-2">
                    <span class="gv-step-badge">5</span><strong>Used receipt</strong>
                </div>
                <div class="card-body">
                    <?php
                    $editingUsed = true;
                    $hideStation = true;
                    require PAGES_PATH . '/gas-vouchers/partials/receipt-used-fields.php';
                    ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Action Buttons -->
            <div class="d-flex flex-wrap gap-2 justify-content-end mb-4">
                <a href="<?= APP_URL ?>/?page=gas-vouchers<?= $isEdit ? '&action=view&id=' . $voucherId : '' ?>" class="btn btn-secondary">
                    <i class="bi bi-x-lg me-1"></i>Cancel
                </a>
                <?php if ($isEdit && in_array($voucher->status, ['pending_review', 'pending_budget', 'pending_approval'], true)): ?>
                    <button type="submit" name="form_action" value="save" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i>Save Corrections
                    </button>
                <?php elseif ($isEdit && !empty($isUsedEdit)): ?>
                    <button type="submit" name="form_action" value="save" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i>Save Corrections
                    </button>
                <?php elseif ($isEdit && ($voucher->status ?? '') === 'revision'): ?>
                    <button type="submit" name="form_action" value="save_draft" class="btn btn-outline-primary">
                        <i class="bi bi-floppy me-1"></i>Save Revision
                    </button>
                    <button type="submit" name="form_action" value="submit" class="btn btn-success">
                        <i class="bi bi-send me-1"></i>Resubmit for Review
                    </button>
                <?php else: ?>
                    <button type="submit" name="form_action" value="save_draft" class="btn btn-outline-primary">
                        <i class="bi bi-floppy me-1"></i>Save as Draft
                    </button>
                    <button type="submit" name="form_action" value="submit" class="btn btn-success">
                        <i class="bi bi-send me-1"></i>Submit for Review
                    </button>
                <?php endif; ?>
            </div>
        </form>

    </div>
</div>

<script>
function setQtyMode(mode) {
    var modeInput     = document.getElementById('quantityMode');
    var unitInput     = document.getElementById('unitHidden');
    var wrap          = document.getElementById('litersInputWrap');
    var fullIndicator = document.getElementById('fullTankIndicator');
    var qtyInput      = document.getElementById('quantityInput');
    var btnFull       = document.getElementById('btnFullTank');
    var btnLiters     = document.getElementById('btnLiters');

    if (mode === 'full') {
        modeInput.value = 'full';
        unitInput.value = 'FULL TANK';
        wrap.style.display          = 'none';
        fullIndicator.style.display = '';
        qtyInput.removeAttribute('required');
        // Toggle button styles
        btnFull.classList.remove('btn-outline-warning');
        btnFull.classList.add('btn-warning');
        btnLiters.classList.remove('btn-primary');
        btnLiters.classList.add('btn-outline-primary');
    } else {
        modeInput.value = 'liters';
        unitInput.value = 'Liters';
        wrap.style.display          = '';
        fullIndicator.style.display = 'none';
        if (!qtyInput.value || parseFloat(qtyInput.value) <= 0) {
            qtyInput.value = '20';
        }
        qtyInput.setAttribute('required', 'required');
        // Toggle button styles
        btnFull.classList.remove('btn-warning');
        btnFull.classList.add('btn-outline-warning');
        btnLiters.classList.remove('btn-outline-primary');
        btnLiters.classList.add('btn-primary');
    }
}

// Plan #34 — stepper: highlight the section in view
document.addEventListener('DOMContentLoaded', function () {
    var stepPills = document.querySelectorAll('.gv-stepper .gv-step-pill');
    var stepSections = document.querySelectorAll('.gv-step');
    function gvActivatePill(hash) {
        stepPills.forEach(function (p) {
            p.classList.toggle('active', p.getAttribute('href') === hash);
        });
    }
    if ('IntersectionObserver' in window && stepSections.length) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) {
                    gvActivatePill('#' + en.target.id);
                }
            });
        }, { rootMargin: '-15% 0px -60% 0px', threshold: 0 });
        stepSections.forEach(function (s) { io.observe(s); });
    }
    stepPills.forEach(function (p) {
        p.addEventListener('click', function () { gvActivatePill(p.getAttribute('href')); });
    });

    // Plan #34 — failed POST: jump to + highlight the first invalid section
    var firstErrorStep = <?= json_encode((int) $firstErrorStep) ?>;
    if (firstErrorStep > 0) {
        var sec = document.getElementById('gvStep' + firstErrorStep);
        if (sec) {
            sec.classList.add('has-error');
            // Instant jump (respecting scroll-margin-top): this page's global
            // CSS smooth scrolling gets aborted by the post-reload settle.
            var margin = parseFloat(getComputedStyle(sec).scrollMarginTop) || 0;
            var top = sec.getBoundingClientRect().top + window.pageYOffset - margin;
            window.scrollTo({ top: top, behavior: 'instant' });
            var firstField = sec.querySelector('textarea:not([disabled]), select:not([disabled]), input:not([type=hidden]):not([disabled])');
            if (firstField) {
                firstField.focus({ preventScroll: true });
            }
        }
    }
});
</script>

<?php
if (!empty($isUsedEdit)) {
    $pageScripts = gasVoucherReceiptOcrScripts();
}
require_once INCLUDES_PATH . '/footer.php';
?>

