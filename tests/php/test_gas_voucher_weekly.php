<?php
require_once dirname(__DIR__, 2) . '/public_html/config/constants.php';
require_once dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_weekly.php';

$failed = 0;
function expectWeekly($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

expectWeekly('sunday is 0', gasVoucherWeekdayNames()[0], 'Sunday');
expectWeekly('saturday is 6', gasVoucherWeekdayNames()[6], 'Saturday');
expectWeekly('clamp keeps friday', gasVoucherClampWeekday(5), 5);
expectWeekly('clamp invalid to saturday', gasVoucherClampWeekday(9), 6);
expectWeekly('clamp empty to saturday', gasVoucherClampWeekday(''), 6);
expectWeekly('send weekday default saturday', gasVoucherWeeklySendWeekday((object) []), 6);
expectWeekly('send weekday from settings', gasVoucherWeeklySendWeekday((object) ['send_weekday' => 1]), 1);

expectWeekly('utilization 8 of 10', gasVoucherUtilizationRate(10, 8), 80.0);
expectWeekly('utilization none issued', gasVoucherUtilizationRate(0, 0), null);
expectWeekly('approval 9 of 10', gasVoucherApprovalRate(9, 1), 90.0);
expectWeekly('pct formats', gasVoucherWeeklyPct(80.0), '80.0%');
expectWeekly('pct empty', gasVoucherWeeklyPct(null), '—');

$fake = [
    'start' => '2026-11-29',
    'end' => '2026-12-05',
    'kpis' => (object) [
        'submitted' => 12,
        'approved' => 9,
        'rejected' => 1,
        'approved_and_used' => 8,
        'unused_backlog' => 3,
        'used' => 10,
        'liters' => 255.35,
        'amount' => 17478.0,
        'avg_liters' => 25.54,
        'avg_amount' => 1747.8,
        'utilization_rate' => 88.9,
        'approval_rate' => 90.0,
    ],
    'used' => [],
    'approved' => [],
    'rejected' => [],
    'by_station' => ['Petron' => 6],
    'by_fund' => ['ELGU' => 4],
];
if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}
$html = gasVoucherWeeklyReportHtml($fake, false);
expectWeekly('html has approved heading', str_contains($html, 'Approved this week'), true);
expectWeekly('html has disapproved heading', str_contains($html, 'Disapproved this week'), true);
expectWeekly('html has used heading', str_contains($html, 'Used this week'), true);
expectWeekly('html has utilization', str_contains($html, 'Utilization rate'), true);
expectWeekly('html has approval rate', str_contains($html, 'Approval rate'), true);
expectWeekly('html has station breakdown', str_contains($html, 'Petron'), true);

$page = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/used-report.php');
$index = file_get_contents(dirname(__DIR__, 2) . '/public_html/index.php');
$cron = file_get_contents(dirname(__DIR__, 2) . '/public_html/cron/process_gas_voucher_weekly.php');
$list = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/index.php');

expectWeekly('page exports csv', str_contains($page, 'export-weekly-csv'), true);
expectWeekly('page exports pdf', str_contains($page, 'export-weekly-pdf'), true);
expectWeekly('page saves schedule', str_contains($page, 'save_schedule') && str_contains($page, 'send_weekday'), true);
expectWeekly('index guards deny_sensitive_http', str_contains($index, 'is_file($denySensitiveHttp)'), true);
expectWeekly('index routes csv', str_contains($index, "action === 'export-weekly-csv'"), true);
expectWeekly('index routes pdf', str_contains($index, "action === 'export-weekly-pdf'"), true);
expectWeekly('cron uses preferred weekday', str_contains($cron, 'not_send_day') && str_contains($cron, 'gasVoucherWeeklySendWeekday'), true);
expectWeekly('list links weekly report', str_contains($list, 'Weekly report'), true);
expectWeekly('cron uses shared html', str_contains($cron, 'gasVoucherWeeklyReportHtml'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
