<?php
/**
 * Weekly used gas voucher report (Sunday–Saturday, Manila).
 */

require_once INCLUDES_PATH . '/gas_voucher_used.php';

if (!canViewGasVoucherUsedReport()) {
    redirectWith('/?page=dashboard', 'danger', 'Access denied.');
}

$pageTitle = 'Used Gas Vouchers';
$weekParam = getSafe('week_end', '', 20);
$bounds = gasVoucherWeekBounds($weekParam !== '' ? $weekParam : null);
$start = $bounds['start'];
$end = $bounds['end'];
$rows = gasVoucherUsedReportRows($start, $end);
$settings = gasVoucherUsedSettings();
$autoOn = (int) ($settings->auto_saturday ?? 1) === 1;
$canToggle = canMarkGasVoucherUsed();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $do = post('do', '');
    if ($do === 'toggle_auto' && $canToggle) {
        $next = post('auto_saturday') === '1' ? 1 : 0;
        db()->query(
            'INSERT INTO gas_voucher_used_settings (id, auto_saturday, updated_by, updated_at)
             VALUES (1, ?, ?, ?)
             ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
               updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [$next, userId(), date(DATETIME_FORMAT)]
        );
        redirectWith(
            '/?page=gas-vouchers&action=used-report&week_end=' . urlencode($end),
            'success',
            $next ? 'Saturday auto-email is on.' : 'Saturday auto-email is off. You can still send the report manually.'
        );
    }
    if ($do === 'send_now') {
        require_once BASE_PATH . '/cron/process_gas_voucher_weekly.php';
        $result = gasVoucherSendWeeklyUsedReport($start, $end, true);
        redirectWith(
            '/?page=gas-vouchers&action=used-report&week_end=' . urlencode($end),
            'success',
            'Queued ' . (int) ($result['queued'] ?? 0) . ' weekly used-voucher email(s).'
        );
    }
}

$prevEnd = (new DateTimeImmutable($end))->modify('-7 days')->format('Y-m-d');
$nextEnd = (new DateTimeImmutable($end))->modify('+7 days')->format('Y-m-d');
$totalLiters = 0.0;
foreach ($rows as $r) {
    $totalLiters += (float) ($r->actual_liters ?? 0);
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="fs-3 fw-bold mb-1">Used gas vouchers</h1>
            <p class="text-muted mb-0">Sunday <?= e(date('M j, Y', strtotime($start))) ?> through Saturday <?= e(date('M j, Y', strtotime($end))) ?> (Asia/Manila)</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="<?= APP_URL ?>/?page=gas-vouchers&action=used-report&week_end=<?= e($prevEnd) ?>">Previous week</a>
            <a class="btn btn-outline-secondary btn-sm" href="<?= APP_URL ?>/?page=gas-vouchers&action=used-report&week_end=<?= e($nextEnd) ?>">Next week</a>
            <a class="btn btn-outline-primary btn-sm" href="<?= APP_URL ?>/?page=gas-vouchers">All vouchers</a>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body d-flex flex-wrap justify-content-between gap-3 align-items-center">
            <div>
                <div class="fw-semibold"><?= count($rows) ?> used voucher(s)</div>
                <div class="small text-muted"><?= e(number_format($totalLiters, 2)) ?> actual liters this week</div>
                <div class="small text-muted">Saturday auto-email is <?= $autoOn ? 'on' : 'off' ?>.</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($canToggle): ?>
                <form method="POST" class="d-inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="do" value="toggle_auto">
                    <input type="hidden" name="auto_saturday" value="<?= $autoOn ? '0' : '1' ?>">
                    <button class="btn btn-outline-secondary btn-sm" type="submit">
                        <?= $autoOn ? 'Turn off Saturday email' : 'Turn on Saturday email' ?>
                    </button>
                </form>
                <?php endif; ?>
                <form method="POST" class="d-inline" onsubmit="return confirm('Queue the weekly used-voucher report email now?')">
                    <?= csrfField() ?>
                    <input type="hidden" name="do" value="send_now">
                    <button class="btn btn-primary btn-sm" type="submit">Send this week now</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Date used</th>
                        <th>Voucher</th>
                        <th>Receipt no.</th>
                        <th>Plate / driver</th>
                        <th>Station</th>
                        <th>Actual liters</th>
                        <th>Amount</th>
                        <th>Verified by</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$rows): ?>
                    <tr><td colspan="9" class="text-muted text-center py-4">No used vouchers in this week.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e(date('M j, Y', strtotime($r->date_withdrawn))) ?></td>
                        <td>
                            <a href="<?= APP_URL ?>/?page=gas-vouchers&action=view&id=<?= (int) $r->id ?>"><?= e($r->voucher_no) ?></a>
                            <div class="small text-muted"><?= e($r->fuel_type) ?></div>
                        </td>
                        <td><?= e($r->receipt_no ?? '—') ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($r->vehicle_plate) ?></div>
                            <div class="small text-muted"><?= e($r->driver_name) ?></div>
                        </td>
                        <td><?= e($r->gas_station ?? '—') ?></td>
                        <td><?= e(number_format((float) $r->actual_liters, 2)) ?> L</td>
                        <td><?= e(isset($r->actual_amount) && $r->actual_amount !== null && $r->actual_amount !== '' ? number_format((float) $r->actual_amount, 2) : '—') ?></td>
                        <td>
                            <div><?= e($r->verified_by_name ?? '—') ?></div>
                            <div class="small text-muted"><?= e($r->verified_by_role ?? '') ?></div>
                            <?php if (!empty($r->utilized_at)): ?>
                            <div class="small text-muted"><?= e(date('M j, Y g:i A', strtotime($r->utilized_at))) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($r->receipt_path)): ?>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= APP_URL ?>/?page=file-view&file=<?= e(urlencode($r->receipt_path)) ?>">Receipt</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
