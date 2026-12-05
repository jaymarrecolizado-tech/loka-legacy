<?php
/**
 * LOKA - Gas Voucher View Page
 */

require_once INCLUDES_PATH . '/gas_voucher_used.php';

$voucherId = (int) get('id', 0);
if (!$voucherId) {
    redirectWith('/?page=gas-vouchers', 'danger', 'Invalid voucher ID.');
}

$voucher = db()->fetch(
    "SELECT gv.*,
            u.name AS requester_name, u.email AS requester_email,
            reviewer.name AS reviewer_name,
            approver.name AS approver_name_full,
            rejector.name AS rejector_name,
            req_reviewer.name AS requested_reviewer_name,
            req_approver.name AS requested_approver_name,
            budget_officer.name AS budget_officer_name,
            req_budget.name AS requested_budget_officer_name,
            used_by.name AS utilized_by_name,
            used_by.role AS utilized_by_role
     FROM gas_vouchers gv
     JOIN users u ON gv.requested_by_user_id = u.id
     LEFT JOIN users reviewer ON gv.reviewed_by = reviewer.id
     LEFT JOIN users approver ON gv.approved_by = approver.id
     LEFT JOIN users rejector ON gv.rejected_by = rejector.id
     LEFT JOIN users req_reviewer ON gv.requested_reviewer_id = req_reviewer.id
     LEFT JOIN users req_approver ON gv.requested_approver_id = req_approver.id
     LEFT JOIN users budget_officer ON gv.budget_reviewed_by = budget_officer.id
     LEFT JOIN users req_budget ON gv.requested_budget_officer_id = req_budget.id
     LEFT JOIN users used_by ON gv.utilized_by = used_by.id
     WHERE gv.id = ? AND gv.deleted_at IS NULL",
    [$voucherId]
);

if (!$voucher) {
    redirectWith('/?page=gas-vouchers', 'danger', 'Gas voucher not found.');
}

if (is_file(INCLUDES_PATH . '/gas_voucher_print.php')) {
    require_once INCLUDES_PATH . '/gas_voucher_print.php';
}
if (function_exists('gasVoucherNormalizeUnit')) {
    $voucher->unit = gasVoucherNormalizeUnit($voucher->unit ?? '');
    $voucher->other_unit = gasVoucherNormalizeUnit($voucher->other_unit ?? '');
}

// Access control: only owner, admin, approvers, Chief Admin/Finance, or Budget Officers can view
if ($voucher->requested_by_user_id != userId() && !isAdmin() && !isApprover() && !isMotorpool() && !isChiefAdminFinance() && !isBudgetOfficer()) {
    redirectWith('/?page=gas-vouchers', 'danger', 'Access denied.');
}

$pageTitle = 'Gas Voucher: ' . $voucher->voucher_no;

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="max-w-5xl mx-auto">

        <!-- Page Header -->
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-sm-between gap-4 mb-4">
            <div>
                <h1 class="fs-3 fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-fuel-pump"></i>Gas Voucher
                </h1>
                <div class="small text-muted mt-1">
                    <a href="<?= APP_URL ?>" class="">Dashboard</a>
                    <span class="mx-1">/</span>
                    <a href="<?= APP_URL ?>/?page=gas-vouchers" class="">Gas Vouchers</a>
                    <span class="mx-1">/</span>
                    <span><?= e($voucher->voucher_no) ?></span>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($voucher->status === 'approved'): ?>
                <a href="<?= APP_URL ?>/?page=gas-vouchers&action=print&id=<?= $voucher->id ?>"
                   class="btn btn-success" target="_blank">
                    <i class="bi bi-printer me-1"></i>Print Voucher
                </a>
                <?php endif; ?>
                <?php if (gasVoucherCanShowMarkUsedAction($voucher)): ?>
                <a href="<?= APP_URL ?>/?page=gas-vouchers&action=mark-used&id=<?= (int) $voucher->id ?>"
                   class="btn btn-success">
                    <i class="bi bi-check2-circle me-1"></i>Mark as used
                </a>
                <?php endif; ?>
                <?php
                // Plan #39 — admin workflow rollback, only when an earlier stage exists.
                if (isAdmin()) {
                    require_once INCLUDES_PATH . '/rollback.php';
                    $gasTargets = rollbackGasTargets($voucher);
                    if ($gasTargets !== []): ?>
                        <a href="<?= APP_URL ?>/?page=gas-vouchers&action=rollback&id=<?= $voucher->id ?>"
                           class="btn btn-outline-warning" title="Roll this voucher back to an earlier workflow stage">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>Rollback (<?= count($gasTargets) ?> stage<?= count($gasTargets) > 1 ? 's' : '' ?>)
                        </a>
                    <?php endif;
                }
                ?>
                <?php
                $canEditView = false;
                if (in_array($voucher->status, ['draft', 'revision'], true) && ($voucher->requested_by_user_id == userId() || isAdmin())) {
                    $canEditView = true;
                } elseif (in_array($voucher->status, ['pending_review', 'pending_approval']) && (isApprover() || isMotorpool() || isAdmin() || isChiefAdminFinance())) {
                    $canEditView = true;
                } elseif ($voucher->status === 'pending_budget' && isBudgetOfficer()) {
                    $canEditView = true;
                } elseif (gasVoucherIsUsed($voucher) && canEditUsedGasVoucher()) {
                    $canEditView = true;
                }
                if ($canEditView):
                ?>
                <a href="<?= APP_URL ?>/?page=gas-vouchers&action=edit&id=<?= $voucher->id ?>"
                   class="btn btn-secondary">
                    <i class="bi bi-pencil me-1"></i>Edit
                </a>
                <?php endif; ?>
                <a href="<?= APP_URL ?>/?page=gas-vouchers" class="btn btn-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Back
                </a>
            </div>
        </div>

        <!-- Status Banner -->
        <div class="alert alert-<?= gasVoucherStatusColor($voucher->status) ?> mb-4">
            <i class="bi bi-info-circle-fill fs-5"></i>
            <div>
                <strong>Status: <?= gasVoucherStatusLabel($voucher->status) ?></strong>
                <?php if ($voucher->status === 'pending_review'): ?>
                — Awaiting review by OIC, Motor Pool Unit.
                <?php elseif ($voucher->status === 'pending_budget'): ?>
                — Awaiting certification by the Budget Officer.
                <?php elseif ($voucher->status === 'pending_approval'): ?>
                — Awaiting final approval by Chief, Admin. and Finance Division.
                <?php elseif ($voucher->status === 'revision'): ?>
                — Returned for revision. <?= $voucher->revision_reason ? 'Reason: ' . e($voucher->revision_reason) : 'Please correct and resubmit.' ?>
                <?php elseif ($voucher->status === 'approved' && gasVoucherIsUsed($voucher)): ?>
                — Marked used. Fuel already withdrawn. Verified by <?= e($voucher->utilized_by_name ?? 'staff') ?>.
                <?php elseif ($voucher->status === 'approved'): ?>
                — This voucher is authorized. Bearer may secure the fuel/items.
                <?php elseif ($voucher->status === 'rejected'): ?>
                — This voucher has been rejected. <?= $voucher->rejection_reason ? 'Reason: ' . e($voucher->rejection_reason) : '' ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-4">

            <!-- Left Column: Main Details -->
            <div class="col-lg-8">

                <!-- Voucher Details -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h3 class="card-title mb-0"><i class="bi bi-file-earmark-text me-2"></i>Voucher Details</h3>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="small text-muted mb-1">Voucher No.</div>
                                <div class="fs-4 fw-bold text-primary"><?= e($voucher->voucher_no) ?></div>
                            </div>
                            <div class="col-md-4">
                                <div class="small text-muted mb-1">Request Date</div>
                                <div class="fw-semibold"><?= e(date('M d, Y', strtotime($voucher->request_date))) ?></div>
                            </div>
                            <div class="col-md-4">
                                <div class="small text-muted mb-1">Requested By</div>
                                <div class="fw-semibold"><?= e($voucher->requester_name) ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Vehicle & Driver -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h3 class="card-title mb-0"><i class="bi bi-car-front me-2"></i>Vehicle & Driver</h3>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="small text-muted mb-1">Driver (Bearer)</div>
                                <div class="fw-semibold"><?= e($voucher->driver_name) ?></div>
                            </div>
                            <div class="col-md-6">
                                <div class="small text-muted mb-1">Vehicle Plate No.</div>
                                <div class="fw-semibold"><span class="badge bg-secondary fs-6"><?= e($voucher->vehicle_plate) ?></span></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Articles / Fuel -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h3 class="card-title mb-0"><i class="bi bi-fuel-pump me-2"></i>Articles Requested</h3>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Qty</th>
                                        <th>Unit</th>
                                        <th>Article</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><?= e($voucher->quantity) ?></td>
                                        <td><?= e($voucher->unit) ?></td>
                                        <td><?= e($voucher->fuel_type) ?></td>
                                    </tr>
                                    <?php if (function_exists('gasVoucherExtraArticles')): ?>
                                    <?php foreach (gasVoucherExtraArticles($voucher) as $extra): ?>
                                    <tr>
                                        <td><?= e($extra['qty']) ?></td>
                                        <td><?= e($extra['unit']) ?></td>
                                        <td><?= e($extra['item']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Purpose & Fund -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h3 class="card-title mb-0"><i class="bi bi-clipboard-data me-2"></i>Fund & Purpose</h3>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="small text-muted mb-1">Fund Source</div>
                                <span class="badge bg-secondary fs-6"><?= e($voucher->fund_source) ?></span>
                                <div class="small text-muted mt-1">Project/program the fuel is derived from</div>
                            </div>
                            <?php if ($voucher->chargeable_against): ?>
                            <div class="col-md-6">
                                <div class="small text-muted mb-1">Chargeable Against</div>
                                <span class="badge bg-secondary fs-6"><?= e($voucher->chargeable_against) ?></span>
                                <div class="small text-muted mt-1">Specific project/budget the fuel is charged to</div>
                            </div>
                            <?php endif; ?>
                            <?php if ($voucher->saro_no): ?>
                            <div class="col-md-6">
                                <div class="small text-muted mb-1">SARO No.</div>
                                <div class="fw-semibold"><?= e($voucher->saro_no) ?></div>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <div class="small text-muted mb-1">Purpose</div>
                                <p class="mb-0"><?= e($voucher->purpose) ?></p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Right Column: Workflow -->
            <div class="col-lg-4">

                <!-- Approval Workflow -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <h3 class="card-title mb-0"><i class="bi bi-diagram-3 me-2"></i>Approval Workflow</h3>
                    </div>
                    <div class="card-body p-0">
                        <ul class="list-unstyled mb-0">

                            <!-- Step 1: Submitted -->
                            <li class="d-flex align-items-start gap-3 p-4 border-bottom">
                                <div class="text-success mt-1"><i class="bi bi-check-circle-fill fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold">Submitted</div>
                                    <div class="small text-muted">by <?= e($voucher->requester_name) ?></div>
                                    <div class="small text-muted"><?= e(date('M d, Y h:i A', strtotime($voucher->created_at))) ?></div>
                                </div>
                            </li>

                            <!-- Step 2: Reviewed by OIC Motorpool -->
                            <li class="d-flex align-items-start gap-3 p-4 border-bottom">
                                <?php if (in_array($voucher->status, ['pending_budget', 'pending_approval', 'approved', 'rejected']) && $voucher->reviewed_by): ?>
                                <div class="text-success mt-1"><i class="bi bi-check-circle-fill fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold">Reviewed</div>
                                    <div class="small text-muted">by <?= e($voucher->reviewer_name) ?> (OIC, Motor Pool)</div>
                                    <div class="small text-muted"><?= e(date('M d, Y h:i A', strtotime($voucher->reviewed_at))) ?></div>
                                    <?php if ($voucher->reviewer_notes): ?>
                                    <div class="mt-1 small text-muted italic">"<?= e($voucher->reviewer_notes) ?>"</div>
                                    <?php endif; ?>
                                    <?php if ($voucher->requested_reviewer_name && $voucher->requested_reviewer_name !== $voucher->reviewer_name): ?>
                                    <div class="mt-1 small text-muted">Motorpool Head: <?= e($voucher->requested_reviewer_name) ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php elseif ($voucher->status === 'pending_review'): ?>
                                <div class="text-warning mt-1"><i class="bi bi-hourglass-split fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold">Pending Review</div>
                                    <?php if ($voucher->requested_reviewer_name): ?>
                                    <div class="small">to <?= e($voucher->requested_reviewer_name) ?></div>
                                    <?php endif; ?>
                                    <div class="small text-muted">OIC, Motor Pool Unit</div>
                                </div>
                                <?php else: ?>
                                <div class="text-muted mt-1"><i class="bi bi-circle fs-5"></i></div>
                                <div class="text-muted">
                                    <div class="fw-semibold">Review</div>
                                    <?php if ($voucher->requested_reviewer_name): ?>
                                    <div class="small">to <?= e($voucher->requested_reviewer_name) ?></div>
                                    <?php endif; ?>
                                    <div class="small">OIC, Motor Pool Unit</div>
                                </div>
                                <?php endif; ?>
                            </li>

                            <!-- Step 3: Budget Officer certification -->
                            <li class="d-flex align-items-start gap-3 p-4 border-bottom">
                                <?php if (in_array($voucher->status, ['pending_approval', 'approved', 'rejected']) && $voucher->budget_reviewed_by): ?>
                                <div class="text-success mt-1"><i class="bi bi-check-circle-fill fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold">Budget Certified</div>
                                    <div class="small text-muted">by <?= e($voucher->budget_officer_name) ?> (Budget Officer)</div>
                                    <div class="small text-muted"><?= e(date('M d, Y h:i A', strtotime($voucher->budget_reviewed_at))) ?></div>
                                    <?php if ($voucher->budget_officer_notes): ?>
                                    <div class="mt-1 small text-muted italic">"<?= e($voucher->budget_officer_notes) ?>"</div>
                                    <?php endif; ?>
                                    <?php if ($voucher->requested_budget_officer_name && $voucher->requested_budget_officer_name !== $voucher->budget_officer_name): ?>
                                    <div class="mt-1 small text-muted">Budget Officer: <?= e($voucher->requested_budget_officer_name) ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php elseif ($voucher->status === 'pending_budget'): ?>
                                <div class="text-warning mt-1"><i class="bi bi-hourglass-split fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold">Pending Budget Review</div>
                                    <?php if ($voucher->requested_budget_officer_name): ?>
                                    <div class="small">to <?= e($voucher->requested_budget_officer_name) ?></div>
                                    <?php endif; ?>
                                    <div class="small text-muted">Budget Officer</div>
                                </div>
                                <?php else: ?>
                                <div class="text-muted mt-1"><i class="bi bi-circle fs-5"></i></div>
                                <div class="text-muted">
                                    <div class="fw-semibold">Budget Review</div>
                                    <?php if ($voucher->requested_budget_officer_name): ?>
                                    <div class="small">to <?= e($voucher->requested_budget_officer_name) ?></div>
                                    <?php endif; ?>
                                    <div class="small">Budget Officer</div>
                                </div>
                                <?php endif; ?>
                            </li>

                            <!-- Step 4: Approved by Chief Admin & Finance -->
                            <li class="d-flex align-items-start gap-3 p-4">
                                <?php if ($voucher->status === 'approved'): ?>
                                <div class="text-success mt-1"><i class="bi bi-check-circle-fill fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold">Approved</div>
                                    <div class="small text-muted">by <?= e($voucher->approver_name_full) ?> (Chief, Admin & Finance)</div>
                                    <div class="small text-muted"><?= e(date('M d, Y h:i A', strtotime($voucher->approved_at))) ?></div>
                                    <?php if ($voucher->approver_notes): ?>
                                    <div class="mt-1 small text-muted italic">"<?= e($voucher->approver_notes) ?>"</div>
                                    <?php endif; ?>
                                    <?php if ($voucher->requested_approver_name && $voucher->requested_approver_name !== $voucher->approver_name_full): ?>
                                    <div class="mt-1 small text-muted">Chief Admin & Finance: <?= e($voucher->requested_approver_name) ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php elseif ($voucher->status === 'rejected'): ?>
                                <div class="text-danger mt-1"><i class="bi bi-x-circle-fill fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold text-danger">Rejected</div>
                                    <div class="small text-muted">by <?= e($voucher->rejector_name ?? 'N/A') ?></div>
                                    <?php if ($voucher->rejection_reason): ?>
                                    <div class="mt-1 small text-danger"><?= e($voucher->rejection_reason) ?></div>
                                    <?php endif; ?>
                                </div>
                                <?php elseif ($voucher->status === 'pending_approval'): ?>
                                <div class="text-warning mt-1"><i class="bi bi-hourglass-split fs-5"></i></div>
                                <div>
                                    <div class="fw-semibold">Pending Approval</div>
                                    <?php if ($voucher->requested_approver_name): ?>
                                    <div class="small">to <?= e($voucher->requested_approver_name) ?></div>
                                    <?php endif; ?>
                                    <div class="small text-muted">Chief, Admin. and Finance Division</div>
                                </div>
                                <?php else: ?>
                                <div class="text-muted mt-1"><i class="bi bi-circle fs-5"></i></div>
                                <div class="text-muted">
                                    <div class="fw-semibold">Final Approval</div>
                                    <?php if ($voucher->requested_approver_name): ?>
                                    <div class="small">to <?= e($voucher->requested_approver_name) ?></div>
                                    <?php endif; ?>
                                    <div class="small">Chief, Admin. and Finance Division</div>
                                </div>
                                <?php endif; ?>
                            </li>

                        </ul>
                    </div>
                </div>

                <!-- Used / receipt return -->
                <div class="card mb-4" id="mark-used">
                    <div class="card-header bg-white">
                        <h3 class="card-title mb-0"><i class="bi bi-fuel-pump me-2"></i>Used status</h3>
                    </div>
                    <div class="card-body">
                        <?php if (gasVoucherIsUsed($voucher)): ?>
                        <div class="text-center mb-3">
                            <span class="badge bg-success fs-5 px-3 py-1">Used</span>
                        </div>
                        <div class="small text-muted mb-1">Receipt number</div>
                        <div class="fw-semibold mb-2"><?= e($voucher->receipt_no ?? '—') ?></div>
                        <div class="small text-muted mb-1">Date used</div>
                        <div class="fw-semibold mb-2"><?= e($voucher->date_withdrawn ? date('M d, Y', strtotime($voucher->date_withdrawn)) : '—') ?></div>
                        <div class="small text-muted mb-1">Actual liters</div>
                        <div class="fw-semibold mb-2"><?= e($voucher->actual_liters !== null && $voucher->actual_liters !== '' ? number_format((float) $voucher->actual_liters, 2) . ' L' : '—') ?></div>
                        <div class="small text-muted mb-1">Actual amount</div>
                        <div class="fw-semibold mb-2"><?= e($voucher->actual_amount !== null && $voucher->actual_amount !== '' ? '₱' . number_format((float) $voucher->actual_amount, 2) : '—') ?></div>
                        <div class="small text-muted mb-1">Gasoline station</div>
                        <div class="fw-semibold mb-2"><?= e($voucher->gas_station ?? '—') ?></div>
                        <div class="small text-muted mb-1">Verified by</div>
                        <div class="fw-semibold"><?= e($voucher->utilized_by_name ?? '—') ?></div>
                        <div class="small text-muted"><?= e($voucher->utilized_by_role ?? '') ?>
                            <?php if (!empty($voucher->utilized_at)): ?>
                            · <?= e(date('M d, Y g:i A', strtotime($voucher->utilized_at))) ?>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($voucher->receipt_path)): ?>
                        <a class="btn btn-outline-secondary btn-sm mt-3 w-100" target="_blank"
                           href="<?= APP_URL ?>/?page=file-view&file=<?= e(urlencode($voucher->receipt_path)) ?>">
                            <i class="bi bi-receipt me-1"></i>View receipt
                        </a>
                        <?php endif; ?>
                        <?php if (canEditUsedGasVoucher()): ?>
                        <a class="btn btn-outline-primary btn-sm mt-2 w-100"
                           href="<?= APP_URL ?>/?page=gas-vouchers&action=edit&id=<?= (int) $voucher->id ?>">
                            <i class="bi bi-pencil me-1"></i>Edit used voucher
                        </a>
                        <a class="btn btn-outline-secondary btn-sm mt-2 w-100"
                           href="<?= APP_URL ?>/?page=gas-vouchers&action=mark-used&id=<?= (int) $voucher->id ?>">
                            <i class="bi bi-receipt me-1"></i>Correct receipt details
                        </a>
                        <?php endif; ?>
                        <?php else: ?>
                        <div class="text-center">
                            <span class="badge bg-secondary fs-5 px-3 py-1">Not yet used</span>
                            <p class="small text-muted mt-2 mb-0">After the station fills fuel, return one printed copy and the receipt. Motorpool Head, department Approver, Administrator, or All Father can mark it used.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!gasVoucherIsUsed($voucher) && canMarkGasVoucherUsed() && $voucher->status !== 'approved'): ?>
                    <div class="card-footer">
                        <p class="small text-muted mb-0">This voucher must be fully approved before Administrator, All Father, Motorpool, or an Approver can mark it used.</p>
                    </div>
                    <?php endif; ?>
                    <?php if ($voucher->status === 'approved' && !gasVoucherIsUsed($voucher) && canMarkGasVoucherUsed()): ?>
                    <div class="card-footer">
                        <form method="POST" action="<?= APP_URL ?>/?page=gas-vouchers&action=mark-used&id=<?= (int) $voucher->id ?>" enctype="multipart/form-data">
                            <?= csrfField() ?>
                            <?php $compact = true; require PAGES_PATH . '/gas-vouchers/partials/receipt-used-fields.php'; ?>
                            <button type="submit" class="btn btn-success w-100">
                                <i class="bi bi-check2-circle me-1"></i>Mark as used
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Process Actions -->
                <?php if (($voucher->status === 'pending_review' && (isMotorpool() || isApprover() || isAdmin() || isChiefAdminFinance())) ||
                          ($voucher->status === 'pending_budget' && isBudgetOfficer()) ||
                          ($voucher->status === 'pending_approval' && (isAdmin() || isMotorpool() || isChiefAdminFinance()))): ?>
                <div class="card border-warning mb-4">
                    <div class="card-header bg-warning text-dark">
                        <h3 class="card-title mb-0"><i class="bi bi-check-circle me-2"></i>Process This Voucher</h3>
                    </div>
                    <div class="card-body">
                        <a href="<?= APP_URL ?>/?page=gas-vouchers&action=approve&id=<?= $voucher->id ?>"
                           class="btn btn-warning w-100">
                            <i class="bi bi-pencil-square me-1"></i><?= $voucher->status === 'pending_budget' ? 'Certify Budget' : 'Review / Approve' ?>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Cancel button for owner -->
                <?php if (in_array($voucher->status, ['draft', 'pending_review', 'revision'], true) && $voucher->requested_by_user_id == userId()): ?>
                <div class="card border-danger mb-4">
                    <div class="card-body">
                        <form method="POST" action="<?= APP_URL ?>/?page=gas-vouchers&action=cancel&id=<?= $voucher->id ?>"
                              onsubmit="return confirm('Cancel this gas voucher request?')">
                            <?= csrfField() ?>
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="bi bi-x-circle me-1"></i>Cancel Voucher
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>

    </div>
</div>

<?php
if ($voucher->status === 'approved' && !gasVoucherIsUsed($voucher) && canMarkGasVoucherUsed()) {
    $pageScripts = gasVoucherReceiptOcrScripts();
}
require_once INCLUDES_PATH . '/footer.php';
?>


