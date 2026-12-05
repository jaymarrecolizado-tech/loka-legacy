<?php
/**
 * Weekly gas voucher utilization report (Sunday–Saturday, Manila).
 * Manual extract uses the same content as the scheduled email.
 */

require_once INCLUDES_PATH . '/gas_voucher_weekly.php';

if (!canViewGasVoucherUsedReport()) {
    redirectWith('/?page=dashboard', 'danger', 'Access denied.');
}

$pageTitle = 'Weekly gas voucher report';
$weekParam = getSafe('week_end', '', 20);
$bounds = gasVoucherWeekBounds($weekParam !== '' ? $weekParam : null);
$start = $bounds['start'];
$end = $bounds['end'];
$data = gasVoucherWeeklyReportData($start, $end);
$kpis = $data['kpis'];
$settings = gasVoucherUsedSettings();
$autoOn = (int) ($settings->auto_saturday ?? 1) === 1;
$sendDay = gasVoucherWeeklySendWeekday($settings);
$canToggle = canMarkGasVoucherUsed();
$weekQs = 'week_end=' . urlencode($end);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $do = post('do', '');
    if ($do === 'save_schedule' && $canToggle) {
        $nextAuto = post('auto_weekly') === '1' ? 1 : 0;
        $weekday = gasVoucherClampWeekday(post('send_weekday', '6'));
        try {
            db()->query(
                'INSERT INTO gas_voucher_used_settings (id, auto_saturday, send_weekday, updated_by, updated_at)
                 VALUES (1, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                   send_weekday = VALUES(send_weekday),
                   updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$nextAuto, $weekday, userId(), date(DATETIME_FORMAT)]
            );
        } catch (Throwable $e) {
            db()->query(
                'INSERT INTO gas_voucher_used_settings (id, auto_saturday, updated_by, updated_at)
                 VALUES (1, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                   updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$nextAuto, userId(), date(DATETIME_FORMAT)]
            );
        }
        redirectWith(
            '/?page=gas-vouchers&action=used-report&' . $weekQs,
            'success',
            $nextAuto
                ? 'Auto-email is on for every ' . gasVoucherWeekdayNames()[$weekday] . '.'
                : 'Auto-email is off. You can still extract or send this week manually.'
        );
    }
    if ($do === 'send_now') {
        require_once BASE_PATH . '/cron/process_gas_voucher_weekly.php';
        $result = gasVoucherSendWeeklyUsedReport($start, $end, true);
        redirectWith(
            '/?page=gas-vouchers&action=used-report&' . $weekQs,
            'success',
            'Queued ' . (int) ($result['queued'] ?? 0) . ' weekly gas voucher report email(s).'
        );
    }
}

$prevEnd = (new DateTimeImmutable($end))->modify('-7 days')->format('Y-m-d');
$nextEnd = (new DateTimeImmutable($end))->modify('+7 days')->format('Y-m-d');
$csvUrl = APP_URL . '/?page=gas-vouchers&action=export-weekly-csv&' . $weekQs;
$pdfUrl = APP_URL . '/?page=gas-vouchers&action=export-weekly-pdf&' . $weekQs;

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="fs-3 fw-bold mb-1">Weekly gas voucher report</h1>
            <p class="text-muted mb-0">Sunday <?= e(date('M j, Y', strtotime($start))) ?> through Saturday <?= e(date('M j, Y', strtotime($end))) ?> (Asia/Manila)</p>
            <p class="small text-muted mb-0">Extract CSV or PDF, or email the same report the scheduler sends.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="<?= APP_URL ?>/?page=gas-vouchers&action=used-report&week_end=<?= e($prevEnd) ?>">Previous week</a>
            <a class="btn btn-outline-secondary btn-sm" href="<?= APP_URL ?>/?page=gas-vouchers&action=used-report&week_end=<?= e($nextEnd) ?>">Next week</a>
            <a class="btn btn-outline-primary btn-sm" href="<?= e($csvUrl) ?>"><i class="bi bi-file-earmark-csv me-1"></i>Export CSV</a>
            <a class="btn btn-outline-danger btn-sm" href="<?= e($pdfUrl) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</a>
            <a class="btn btn-outline-primary btn-sm" href="<?= APP_URL ?>/?page=gas-vouchers">All vouchers</a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100"><div class="card-body py-3">
                <div class="small text-muted">Approved</div>
                <div class="fs-4 fw-bold text-success"><?= (int) $kpis->approved ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100"><div class="card-body py-3">
                <div class="small text-muted">Disapproved</div>
                <div class="fs-4 fw-bold text-danger"><?= (int) $kpis->rejected ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100"><div class="card-body py-3">
                <div class="small text-muted">Used</div>
                <div class="fs-4 fw-bold"><?= (int) $kpis->used ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100"><div class="card-body py-3">
                <div class="small text-muted">Utilization</div>
                <div class="fs-4 fw-bold"><?= e(gasVoucherWeeklyPct($kpis->utilization_rate)) ?></div>
                <div class="small text-muted">of this week's approvals</div>
            </div></div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100"><div class="card-body py-3">
                <div class="small text-muted">Approval rate</div>
                <div class="fs-4 fw-bold"><?= e(gasVoucherWeeklyPct($kpis->approval_rate)) ?></div>
            </div></div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="card h-100"><div class="card-body py-3">
                <div class="small text-muted">Actual liters</div>
                <div class="fs-4 fw-bold"><?= e(number_format((float) $kpis->liters, 2)) ?></div>
            </div></div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-3 align-items-end">
                <div>
                    <div class="fw-semibold">Schedule and send</div>
                    <div class="small text-muted">Auto-email is <?= $autoOn ? 'on' : 'off' ?> every <?= e(gasVoucherWeekdayNames()[$sendDay]) ?> (Asia/Manila).</div>
                    <div class="small text-muted">Unused backlog: <?= (int) $kpis->unused_backlog ?> approved voucher(s) still not marked used.</div>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-end">
                    <?php if ($canToggle): ?>
                    <form method="POST" class="d-flex flex-wrap gap-2 align-items-end">
                        <?= csrfField() ?>
                        <input type="hidden" name="do" value="save_schedule">
                        <div>
                            <label class="form-label small mb-1">Send day</label>
                            <select name="send_weekday" class="form-select form-select-sm">
                                <?php foreach (gasVoucherWeekdayNames() as $i => $name): ?>
                                <option value="<?= (int) $i ?>" <?= $sendDay === (int) $i ? 'selected' : '' ?>><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" name="auto_weekly" value="1" id="autoWeekly" <?= $autoOn ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="autoWeekly">Auto-email</label>
                        </div>
                        <button class="btn btn-outline-secondary btn-sm" type="submit">Save schedule</button>
                    </form>
                    <?php endif; ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Queue this week\'s report email now?')">
                        <?= csrfField() ?>
                        <input type="hidden" name="do" value="send_now">
                        <button class="btn btn-primary btn-sm" type="submit">Send this week now</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body weekly-gv-report">
            <?= gasVoucherWeeklyReportHtml($data, false) ?>
        </div>
    </div>
</div>
<style>
.weekly-gv-report table { width: 100%; margin-bottom: 1.25rem; border-collapse: collapse; }
.weekly-gv-report th, .weekly-gv-report td { border: 1px solid #dee2e6; padding: .5rem .6rem; font-size: .9rem; }
.weekly-gv-report h3 { font-size: 1.05rem; margin: 1.25rem 0 .5rem; }
</style>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
