<?php
/**
 * Gas voucher utilization report for a chosen date range (default: this Sunday–Saturday week).
 * Screen uses paginated tables; CSV/PDF/email still export the full period.
 */

require_once INCLUDES_PATH . '/gas_voucher_weekly.php';

if (!canViewGasVoucherUsedReport()) {
    redirectWith('/?page=dashboard', 'danger', 'Access denied.');
}

$pageTitle = 'Weekly gas voucher report';
$range = gasVoucherWeeklyResolveRange(
    getSafe('start_date', '', 20),
    getSafe('end_date', '', 20),
    getSafe('preset', '', 20),
    getSafe('week_end', '', 20)
);
$start = $range['start'];
$end = $range['end'];
$preset = $range['preset'];
$tab = gasVoucherWeeklyTab(getSafe('tab', 'used', 20));
$data = gasVoucherWeeklyReportData($start, $end);
$kpis = $data['kpis'];
$settings = gasVoucherUsedSettings();
$autoOn = (int) ($settings->auto_saturday ?? 1) === 1;
$sendDay = gasVoucherWeeklySendWeekday($settings);
$sendTime = gasVoucherWeeklySendTime($settings);
$canToggle = canMarkGasVoucherUsed();
$rangeQs = gasVoucherWeeklyQuery($range);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $do = post('do', '');
    if ($do === 'save_schedule' && $canToggle) {
        $nextAuto = post('auto_weekly') === '1' ? 1 : 0;
        $weekday = gasVoucherClampWeekday(post('send_weekday', '6'));
        $clock = gasVoucherClampSendTime(post('send_time', '08:00'));
        try {
            db()->query(
                'INSERT INTO gas_voucher_used_settings (id, auto_saturday, send_weekday, send_time, updated_by, updated_at)
                 VALUES (1, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                   send_weekday = VALUES(send_weekday),
                   send_time = VALUES(send_time),
                   updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$nextAuto, $weekday, $clock . ':00', userId(), date(DATETIME_FORMAT)]
            );
        } catch (Throwable $e) {
            try {
                db()->query(
                    'INSERT INTO gas_voucher_used_settings (id, auto_saturday, send_weekday, updated_by, updated_at)
                     VALUES (1, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                       send_weekday = VALUES(send_weekday),
                       updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                    [$nextAuto, $weekday, userId(), date(DATETIME_FORMAT)]
                );
            } catch (Throwable $e2) {
                db()->query(
                    'INSERT INTO gas_voucher_used_settings (id, auto_saturday, updated_by, updated_at)
                     VALUES (1, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE auto_saturday = VALUES(auto_saturday),
                       updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                    [$nextAuto, userId(), date(DATETIME_FORMAT)]
                );
            }
        }
        redirectWith(
            '/?page=gas-vouchers&action=used-report&' . $rangeQs . '&tab=' . urlencode($tab),
            'success',
            $nextAuto
                ? 'Auto-email is on for every ' . gasVoucherWeekdayNames()[$weekday]
                    . ' at ' . gasVoucherWeeklySendTimeLabel($clock) . ' (Asia/Manila).'
                : 'Auto-email is off. You can still extract or send this period manually.'
        );
    }
    if ($do === 'send_now') {
        require_once BASE_PATH . '/cron/process_gas_voucher_weekly.php';
        $result = gasVoucherSendWeeklyUsedReport($start, $end, true);
        redirectWith(
            '/?page=gas-vouchers&action=used-report&' . $rangeQs . '&tab=' . urlencode($tab),
            'success',
            'Queued ' . (int) ($result['queued'] ?? 0) . ' gas voucher report email(s).'
        );
    }
}

$tabRows = match ($tab) {
    'approved' => $data['approved'],
    'rejected' => $data['rejected'],
    default => $data['used'],
};
$pag = listPaginationState(count($tabRows));
$pageRows = array_slice(array_values($tabRows), $pag['offset'], $pag['perPage']);
$baseParams = [
    'page' => 'gas-vouchers',
    'action' => 'used-report',
    'start_date' => $start,
    'end_date' => $end,
    'preset' => $preset,
    'tab' => $tab,
    'per_page' => $pag['perPage'],
];
$spanDays = (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days + 1;
$prevStart = (new DateTimeImmutable($start))->modify('-' . $spanDays . ' days')->format('Y-m-d');
$prevEnd = (new DateTimeImmutable($end))->modify('-' . $spanDays . ' days')->format('Y-m-d');
$nextStart = (new DateTimeImmutable($start))->modify('+' . $spanDays . ' days')->format('Y-m-d');
$nextEnd = (new DateTimeImmutable($end))->modify('+' . $spanDays . ' days')->format('Y-m-d');
$todayManila = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$maxDate = max($end, $todayManila);
$canGoNext = $nextStart <= $todayManila;
$csvUrl = APP_URL . '/?page=gas-vouchers&action=export-weekly-csv&' . $rangeQs;
$pdfUrl = APP_URL . '/?page=gas-vouchers&action=export-weekly-pdf&' . $rangeQs;
$presets = [
    'this_week' => 'This week',
    'last_week' => 'Last week',
    'mtd' => 'This month',
    'last30' => 'Last 30 days',
    'qtd' => 'This quarter',
    'custom' => 'Custom',
];
$navQs = static function (array $extra) use ($pag, $tab, $start, $end, $preset): string {
    $params = array_merge([
        'page' => 'gas-vouchers',
        'action' => 'used-report',
        'start_date' => $start,
        'end_date' => $end,
        'preset' => $preset,
        'tab' => $tab,
        'per_page' => $pag['perPage'],
    ], $extra);
    return http_build_query(array_filter($params, static function ($value) {
        return $value !== null && $value !== '';
    }));
};
$tabs = [
    'used' => ['Used', (int) $kpis->used],
    'approved' => ['Approved', (int) $kpis->approved],
    'rejected' => ['Disapproved', (int) $kpis->rejected],
];

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h1 class="fs-3 fw-bold mb-1">Weekly gas voucher report</h1>
            <div class="small text-muted">
                <a href="<?= APP_URL ?>">Dashboard</a>
                <span class="mx-1">/</span>
                <a href="<?= APP_URL ?>/?page=gas-vouchers">Gas vouchers</a>
                <span class="mx-1">/</span>
                <span>Weekly report</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-primary btn-sm" href="<?= e($csvUrl) ?>"><i class="bi bi-file-earmark-csv me-1"></i>Export CSV</a>
            <a class="btn btn-outline-danger btn-sm" href="<?= e($pdfUrl) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</a>
            <form method="POST" class="d-inline" onsubmit="return confirm('Queue this period report email now?')">
                <?= csrfField() ?>
                <input type="hidden" name="do" value="send_now">
                <button class="btn btn-primary btn-sm" type="submit">Send this period</button>
            </form>
            <a class="btn btn-outline-secondary btn-sm" href="<?= APP_URL ?>/?page=gas-vouchers">All vouchers</a>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <a class="btn btn-outline-secondary btn-sm" href="<?= APP_URL ?>/?<?= e($navQs(['preset' => 'custom', 'start_date' => $prevStart, 'end_date' => $prevEnd])) ?>">
                    <i class="bi bi-chevron-left"></i> <?= e(gasVoucherWeeklyShortRange($prevStart, $prevEnd)) ?>
                </a>
                <div class="text-center">
                    <div class="fw-semibold"><?= e(gasVoucherWeeklyRangeLabel($start, $end)) ?></div>
                    <div class="small text-muted"><?= $range['is_week'] ? 'Sunday–Saturday week · ' : '' ?>Asia/Manila</div>
                </div>
                <?php if ($canGoNext): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= APP_URL ?>/?<?= e($navQs(['preset' => 'custom', 'start_date' => $nextStart, 'end_date' => $nextEnd])) ?>">
                    <?= e(gasVoucherWeeklyShortRange($nextStart, $nextEnd)) ?> <i class="bi bi-chevron-right"></i>
                </a>
                <?php else: ?>
                <span class="btn btn-outline-secondary btn-sm disabled">Next period</span>
                <?php endif; ?>
            </div>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach ($presets as $key => $label): ?>
                <a class="btn btn-sm <?= $preset === $key ? 'btn-primary' : 'btn-outline-secondary' ?>"
                   href="<?= APP_URL ?>/?<?= e($navQs([
                       'preset' => $key,
                       'start_date' => $key === 'custom' ? $start : null,
                       'end_date' => $key === 'custom' ? $end : null,
                   ])) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="page" value="gas-vouchers">
                <input type="hidden" name="action" value="used-report">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input type="hidden" name="per_page" value="<?= (int) $pag['perPage'] ?>">
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small mb-1">Start date</label>
                    <input type="date" name="start_date" class="form-control" value="<?= e($start) ?>" max="<?= e($maxDate) ?>">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small mb-1">End date</label>
                    <input type="date" name="end_date" class="form-control" value="<?= e($end) ?>" max="<?= e($maxDate) ?>">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <button class="btn btn-primary" type="submit" name="preset" value="custom">Apply dates</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <?php
        $kpiCards = [
            ['Approved', (int) $kpis->approved, 'text-success', 'approved'],
            ['Disapproved', (int) $kpis->rejected, 'text-danger', 'rejected'],
            ['Used', (int) $kpis->used, '', 'used'],
            ['Utilization', gasVoucherWeeklyPct($kpis->utilization_rate), '', null],
            ['Approval rate', gasVoucherWeeklyPct($kpis->approval_rate), '', null],
            ['Actual liters', number_format((float) $kpis->liters, 2), '', null],
        ];
        foreach ($kpiCards as [$label, $value, $tone, $linkTab]):
            $active = $linkTab !== null && $tab === $linkTab;
        ?>
        <div class="col-6 col-md-4 col-xl">
            <?php if ($linkTab !== null): ?>
            <a class="card h-100 text-decoration-none text-body<?= $active ? ' border border-2 border-primary' : '' ?>"
               href="<?= APP_URL ?>/?<?= e($navQs(['tab' => $linkTab])) ?>#voucher-rows">
            <?php else: ?>
            <div class="card h-100">
            <?php endif; ?>
                <div class="card-body py-3">
                    <div class="small text-muted"><?= e($label) ?></div>
                    <div class="fs-4 fw-bold <?= e($tone) ?>"><?= is_int($value) ? (int) $value : e((string) $value) ?></div>
                    <?php if ($label === 'Utilization'): ?>
                    <div class="small text-muted">of approvals in this period</div>
                    <?php elseif ($linkTab !== null): ?>
                    <div class="small text-muted"><?= $active ? 'Showing below' : 'View list' ?></div>
                    <?php endif; ?>
                </div>
            <?= $linkTab !== null ? '</a>' : '</div>' ?>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card mb-4">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap justify-content-between gap-3 align-items-end">
                <div>
                    <div class="fw-semibold">Email schedule</div>
                    <div class="small text-muted">Auto-email is <?= $autoOn ? 'on' : 'off' ?> every <?= e(gasVoucherWeekdayNames()[$sendDay]) ?> at <?= e(gasVoucherWeeklySendTimeLabel($sendTime)) ?> (Asia/Manila) for the current week. Unused backlog: <?= (int) $kpis->unused_backlog ?>.</div>
                    <div class="small text-muted">The existing LOKA cron queues it on the next run at or after this time. It is not sent twice for the same week.</div>
                </div>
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
                    <div>
                        <label class="form-label small mb-1">Send time</label>
                        <input type="time" name="send_time" class="form-control form-control-sm" value="<?= e($sendTime) ?>" required>
                    </div>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="auto_weekly" value="1" id="autoWeekly" <?= $autoOn ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="autoWeekly">Auto-email</label>
                    </div>
                    <button class="btn btn-outline-secondary btn-sm" type="submit">Save</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card mb-4" id="voucher-rows">
        <div class="card-header bg-white">
            <ul class="nav nav-tabs card-header-tabs">
                <?php foreach ($tabs as $key => [$label, $count]): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === $key ? 'active' : '' ?>"
                       href="<?= APP_URL ?>/?<?= e($navQs(['tab' => $key])) ?>#voucher-rows"><?= e($label) ?> (<?= (int) $count ?>)</a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="card-body p-0">
            <?php require PAGES_PATH . '/gas-vouchers/partials/used-report-table.php'; ?>
        </div>
        <?php $pager = listPaginationFooter($pag, $baseParams); ?>
        <?php if ($pager !== ''): ?>
        <div class="card-body pt-0">
            <?= $pager ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="fw-semibold mb-2">Used by station</div>
                    <?php if ($data['by_station'] === []): ?>
                    <p class="small text-muted mb-0">No used vouchers in this period.</p>
                    <?php else: ?>
                    <ul class="list-unstyled mb-0 small">
                        <?php foreach ($data['by_station'] as $label => $count): ?>
                        <li class="d-flex justify-content-between border-bottom py-1"><span><?= e((string) $label) ?></span><span><?= (int) $count ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="fw-semibold mb-2">Used by fund source</div>
                    <?php if ($data['by_fund'] === []): ?>
                    <p class="small text-muted mb-0">No used vouchers in this period.</p>
                    <?php else: ?>
                    <ul class="list-unstyled mb-0 small">
                        <?php foreach ($data['by_fund'] as $label => $count): ?>
                        <li class="d-flex justify-content-between border-bottom py-1"><span><?= e((string) $label) ?></span><span><?= (int) $count ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
