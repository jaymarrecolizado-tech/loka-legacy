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
    'is_week' => true,
];
if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}
$html = gasVoucherWeeklyReportHtml($fake, false);
expectWeekly('html has approved heading', str_contains($html, 'Approved in this period'), true);
expectWeekly('html has disapproved heading', str_contains($html, 'Disapproved in this period'), true);
expectWeekly('html has used heading', str_contains($html, 'Used in this period'), true);
expectWeekly('html has utilization', str_contains($html, 'Utilization rate'), true);
expectWeekly('html has approval rate', str_contains($html, 'Approval rate'), true);
expectWeekly('html has station breakdown', str_contains($html, 'Petron'), true);
expectWeekly('html names sunday-saturday week', str_contains($html, 'Sunday–Saturday week'), true);

$tz = new DateTimeZone('Asia/Manila');
$today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
$thisWeek = gasVoucherWeekBounds($today);
$lastWeek = gasVoucherWeekBounds((new DateTimeImmutable($today, $tz))->modify('-7 days')->format('Y-m-d'));

$resolvedWeek = gasVoucherWeeklyResolveRange(null, null, 'this_week', null);
expectWeekly('this week start', $resolvedWeek['start'], $thisWeek['start']);
expectWeekly('this week end', $resolvedWeek['end'], $thisWeek['end']);
expectWeekly('this week is week', $resolvedWeek['is_week'], true);

$resolvedLast = gasVoucherWeeklyResolveRange(null, null, 'last_week', null);
expectWeekly('last week start', $resolvedLast['start'], $lastWeek['start']);
expectWeekly('last week end', $resolvedLast['end'], $lastWeek['end']);

$mtd = gasVoucherWeeklyResolveRange(null, null, 'mtd', null);
expectWeekly('mtd start', $mtd['start'], (new DateTimeImmutable($today, $tz))->format('Y-m-01'));
expectWeekly('mtd end', $mtd['end'], $today);

$custom = gasVoucherWeeklyResolveRange('2026-11-01', '2026-11-15', 'custom', null);
expectWeekly('custom start', $custom['start'], '2026-11-01');
expectWeekly('custom end', $custom['end'], '2026-11-15');
expectWeekly('custom is not week', $custom['is_week'], false);

$swapped = gasVoucherWeeklyResolveRange('2026-11-15', '2026-11-01', 'custom', null);
expectWeekly('swapped start', $swapped['start'], '2026-11-01');
expectWeekly('swapped end', $swapped['end'], '2026-11-15');

$fromWeekEnd = gasVoucherWeeklyResolveRange(null, null, '', '2026-12-05');
$weekOfDec5 = gasVoucherWeekBounds('2026-12-05');
expectWeekly('week_end start', $fromWeekEnd['start'], $weekOfDec5['start']);
expectWeekly('week_end end', $fromWeekEnd['end'], $weekOfDec5['end']);
expectWeekly('week_end is week', $fromWeekEnd['is_week'], true);

$capped = gasVoucherWeeklyResolveRange('2026-11-01', '2099-01-01', 'custom', null);
expectWeekly('future custom end capped to today', $capped['end'], $today);

expectWeekly('ymd valid', gasVoucherYmd('2026-12-05'), '2026-12-05');
expectWeekly('ymd invalid', gasVoucherYmd('2026-13-40'), null);
expectWeekly('short same month', gasVoucherWeeklyShortRange('2026-12-01', '2026-12-05'), 'Dec 1–5');
expectWeekly('short cross month', gasVoucherWeeklyShortRange('2026-11-29', '2026-12-05'), 'Nov 29 – Dec 5');
expectWeekly('tab default used', gasVoucherWeeklyTab('nope'), 'used');
expectWeekly('tab approved', gasVoucherWeeklyTab('approved'), 'approved');
expectWeekly('full week nov 29', gasVoucherWeeklyIsFullWeek('2026-11-29', '2026-12-05'), true);
expectWeekly('not full week mtd', gasVoucherWeeklyIsFullWeek('2026-12-01', '2026-12-05'), false);

$qs = gasVoucherWeeklyQuery(['start' => '2026-11-29', 'end' => '2026-12-05', 'preset' => 'custom']);
expectWeekly('query has start_date', str_contains($qs, 'start_date=2026-11-29'), true);
expectWeekly('query has end_date', str_contains($qs, 'end_date=2026-12-05'), true);

$page = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/used-report.php');
$tablePartial = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/partials/used-report-table.php');
$index = file_get_contents(dirname(__DIR__, 2) . '/public_html/index.php');
$cron = file_get_contents(dirname(__DIR__, 2) . '/public_html/cron/process_gas_voucher_weekly.php');
$list = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/index.php');
$csv = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/export-weekly-csv.php');
$pdf = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/export-weekly-pdf.php');

expectWeekly('page exports csv', str_contains($page, 'export-weekly-csv'), true);
expectWeekly('page exports pdf', str_contains($page, 'export-weekly-pdf'), true);
expectWeekly('page has start date filter', str_contains($page, 'name="start_date"'), true);
expectWeekly('page has end date filter', str_contains($page, 'name="end_date"'), true);
expectWeekly('page has period presets', str_contains($page, 'last30') && str_contains($page, 'this_week'), true);
expectWeekly('page paginates list', str_contains($page, 'listPaginationFooter'), true);
expectWeekly('page has tab nav', str_contains($page, 'nav-tabs') && str_contains($page, 'voucher-rows'), true);
expectWeekly('table links voucher view', str_contains($tablePartial, 'action=view'), true);
expectWeekly('page saves schedule', str_contains($page, 'save_schedule') && str_contains($page, 'send_weekday'), true);
expectWeekly('index guards deny_sensitive_http', str_contains($index, 'is_file($denySensitiveHttp)'), true);
expectWeekly('index routes csv', str_contains($index, "action === 'export-weekly-csv'"), true);
expectWeekly('index routes pdf', str_contains($index, "action === 'export-weekly-pdf'"), true);
expectWeekly('csv uses range resolver', str_contains($csv, 'gasVoucherWeeklyResolveRange'), true);
expectWeekly('pdf uses range resolver', str_contains($pdf, 'gasVoucherWeeklyResolveRange'), true);
expectWeekly('cron uses preferred weekday', str_contains($cron, 'not_send_day') && str_contains($cron, 'gasVoucherWeeklySendWeekday'), true);
expectWeekly('list links weekly report', str_contains($list, 'Weekly report'), true);
expectWeekly('cron uses shared html', str_contains($cron, 'gasVoucherWeeklyReportHtml'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
