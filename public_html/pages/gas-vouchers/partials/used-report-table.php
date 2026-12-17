<?php
/** @var string $tab */
/** @var array $pageRows */
$viewBase = APP_URL . '/?page=gas-vouchers&action=view&id=';
$empty = [
    'used' => 'No used vouchers in this period.',
    'approved' => 'No vouchers approved in this period.',
    'rejected' => 'No vouchers disapproved in this period.',
][$tab] ?? 'No vouchers in this period.';
$cols = $tab === 'used' ? 8 : 5;
?>
<div class="table-responsive">
    <table class="table table-striped table-hover align-middle mb-0">
        <thead>
            <tr>
                <?php if ($tab === 'used'): ?>
                <th>Date used</th>
                <th>Voucher</th>
                <th>Receipt</th>
                <th>Plate / driver</th>
                <th>Station</th>
                <th class="text-end">Liters</th>
                <th class="text-end">Amount</th>
                <th>Verified by</th>
                <?php elseif ($tab === 'approved'): ?>
                <th>Approved</th>
                <th>Voucher</th>
                <th>Plate / driver</th>
                <th>Station</th>
                <th>Use</th>
                <?php else: ?>
                <th>Disapproved</th>
                <th>Voucher</th>
                <th>Plate / driver</th>
                <th>By</th>
                <th>Reason</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if ($pageRows === []): ?>
            <tr>
                <td colspan="<?= (int) $cols ?>" class="text-center text-muted py-5"><?= e($empty) ?></td>
            </tr>
            <?php else: ?>
            <?php foreach ($pageRows as $r): ?>
            <tr>
                <?php if ($tab === 'used'): ?>
                <td><?= e(date('M j, Y', strtotime((string) $r->date_withdrawn))) ?></td>
                <td>
                    <a href="<?= e($viewBase . (int) $r->id) ?>"><?= e((string) $r->voucher_no) ?></a>
                </td>
                <td><?= e((string) ($r->receipt_no ?: '—')) ?></td>
                <td>
                    <div class="fw-semibold"><?= e((string) $r->driver_name) ?></div>
                    <div class="small text-muted"><?= e((string) $r->vehicle_plate) ?></div>
                </td>
                <td><?= e((string) ($r->gas_station ?: '—')) ?></td>
                <td class="text-end"><?= e(number_format((float) $r->actual_liters, 2)) ?></td>
                <td class="text-end"><?= isset($r->actual_amount) && $r->actual_amount !== null && $r->actual_amount !== ''
                    ? '₱' . e(number_format((float) $r->actual_amount, 2))
                    : '—' ?></td>
                <td><?= e((string) ($r->verified_by_name ?: '—')) ?></td>
                <?php elseif ($tab === 'approved'): ?>
                <td><?= e(date('M j, Y g:i A', strtotime((string) $r->approved_at))) ?></td>
                <td>
                    <a href="<?= e($viewBase . (int) $r->id) ?>"><?= e((string) $r->voucher_no) ?></a>
                </td>
                <td>
                    <div class="fw-semibold"><?= e((string) $r->driver_name) ?></div>
                    <div class="small text-muted"><?= e((string) $r->vehicle_plate) ?></div>
                </td>
                <td><?= e((string) ($r->gas_station ?: '—')) ?></td>
                <td><?= !empty($r->utilized_at)
                    ? '<span class="badge bg-success">Used</span>'
                    : '<span class="badge bg-warning text-dark">Unused</span>' ?></td>
                <?php else: ?>
                <td><?= e(date('M j, Y g:i A', strtotime((string) $r->rejected_at))) ?></td>
                <td>
                    <a href="<?= e($viewBase . (int) $r->id) ?>"><?= e((string) $r->voucher_no) ?></a>
                </td>
                <td>
                    <div class="fw-semibold"><?= e((string) $r->driver_name) ?></div>
                    <div class="small text-muted"><?= e((string) $r->vehicle_plate) ?></div>
                </td>
                <td><?= e((string) ($r->rejected_by_name ?: '—')) ?></td>
                <td><?= e((string) ($r->rejection_reason ?: '—')) ?></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
