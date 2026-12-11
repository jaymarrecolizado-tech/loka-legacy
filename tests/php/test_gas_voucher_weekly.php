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
expectWeekly('time pads hour', gasVoucherClampSendTime('9:05'), '09:05');
expectWeekly('time from mysql', gasVoucherClampSendTime('08:00:00'), '08:00');
expectWeekly('time invalid', gasVoucherClampSendTime('25:99'), '08:00');
expectWeekly('time empty default', gasVoucherClampSendTime(''), '08:00');
expectWeekly('time label 8am', gasVoucherWeeklySendTimeLabel('08:00'), '8:00 AM');
expectWeekly('send time from settings', gasVoucherWeeklySendTime((object) ['send_time' => '17:30:00']), '17:30');

$manila = new DateTimeZone('Asia/Manila');
$satBefore = new DateTimeImmutable('2026-12-05 07:59:00', $manila);
$satAt = new DateTimeImmutable('2026-12-05 08:00:00', $manila);
$satAfter = new DateTimeImmutable('2026-12-05 17:05:00', $manila);
$friday = new DateTimeImmutable('2026-12-04 18:00:00', $manila);
expectWeekly('before clock not due', gasVoucherWeeklyDueToSend($satBefore, 6, '08:00'), false);
expectWeekly('at clock is due', gasVoucherWeeklyDueToSend($satAt, 6, '08:00'), true);
expectWeekly('after clock is due', gasVoucherWeeklyDueToSend($satAfter, 6, '08:00'), true);
expectWeekly('wrong day not due', gasVoucherWeeklyDueToSend($friday, 6, '08:00'), false);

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
    'by_station' => [
        'Petromar Trade and Development Corporation' => 6,
        'Sidhazel Gasoline Station' => 4,
    ],
    'by_fund' => ['IIDB' => 3, 'Free WIFI' => 2, 'GASS' => 2, 'ELGU' => 2, 'eGOV' => 1],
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
expectWeekly('html has station breakdown', str_contains($html, 'Petromar'), true);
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

expectWeekly('null recipients means default roles', gasVoucherWeeklyParseRecipientIds(null), null);
expectWeekly('blank recipients means default roles', gasVoucherWeeklyParseRecipientIds(''), null);
expectWeekly('empty json is custom nobody', gasVoucherWeeklyParseRecipientIds('[]'), []);
expectWeekly('parses unique positive ids', gasVoucherWeeklyParseRecipientIds('[1,2,2,"x",0,-3]'), [1, 2]);
expectWeekly('parses posted array', gasVoucherWeeklyParseRecipientIds(['4', 4, '9']), [4, 9]);
expectWeekly('encodes ids as json', gasVoucherWeeklyEncodeRecipientIds([3, 1, 1]), '[3,1]');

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
$emailPartial = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/partials/weekly-email-settings.php');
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
expectWeekly('page saves schedule', str_contains($page, 'save_schedule') && str_contains($page, 'gasVoucherWeeklySaveSettings'), true);
expectWeekly('page has send time', str_contains($emailPartial, 'name="send_time"'), true);
expectWeekly('page includes email settings partial', str_contains($page, 'weekly-email-settings.php'), true);
expectWeekly('admin can pick recipients', str_contains($emailPartial, 'recipient_ids[]') && str_contains($emailPartial, 'recipients_posted'), true);
expectWeekly('picker is all father only', str_contains($emailPartial, 'canManageRecipients') && str_contains($page, 'canManageGasVoucherWeeklyRecipients'), true);
expectWeekly('cron uses recipient helper', str_contains($cron, 'gasVoucherWeeklyRecipientUsers'), true);
expectWeekly('save helper writes recipient ids', str_contains(file_get_contents(dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_weekly.php'), 'recipient_user_ids'), true);
expectWeekly('index guards deny_sensitive_http', str_contains($index, 'is_file($denySensitiveHttp)'), true);
expectWeekly('index routes csv', str_contains($index, "action === 'export-weekly-csv'"), true);
expectWeekly('index routes pdf', str_contains($index, "action === 'export-weekly-pdf'"), true);
expectWeekly('csv uses range resolver', str_contains($csv, 'gasVoucherWeeklyResolveRange'), true);
expectWeekly('pdf uses range resolver', str_contains($pdf, 'gasVoucherWeeklyResolveRange'), true);
expectWeekly('pdf renders formal report', str_contains($pdf, 'gasVoucherWeeklyRenderPdf'), true);

if (!defined('CURLOPT_CONNECTTIMEOUT')) {
    define('CURLOPT_CONNECTTIMEOUT', 78);
    define('CURLOPT_MAXREDIRS', 68);
    define('CURLOPT_PROTOCOLS', 181);
    define('CURLPROTO_HTTPS', 2);
    define('CURLPROTO_HTTP', 1);
    define('CURLPROTO_FTP', 4);
    define('CURLPROTO_FTPS', 8);
    define('CURLOPT_SSL_VERIFYHOST', 81);
    define('CURLOPT_SSL_VERIFYPEER', 64);
    define('CURLOPT_TIMEOUT', 13);
    define('CURLOPT_USERAGENT', 10018);
    define('CURLOPT_FAILONERROR', 45);
    define('CURLOPT_RETURNTRANSFER', 19913);
}
require_once dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_weekly_pdf.php';
$srcPdf = file_get_contents(dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_weekly_pdf.php');
expectWeekly('pdf letterhead uses official dict seal', str_contains($srcPdf, "LogoFile('dict')"), true);
expectWeekly('pdf letterhead uses bagong pilipinas logo', str_contains($srcPdf, 'bp_logo'), true);
expectWeekly('pdf letterhead uses times agency text', str_contains($srcPdf, "SetFont('times', 'B', 13)"), true);
expectWeekly('pdf letterhead has official double hairline', str_contains($srcPdf, 'SetLineWidth(0.55)') && str_contains($srcPdf, 'SetLineWidth(0.18)'), true);
expectWeekly('pdf letterhead has no extra bar', !str_contains($srcPdf, 'Rect(0,'), true);
expectWeekly('pdf purpose is left aligned', str_contains($srcPdf, "'L'") && !str_contains($srcPdf, "'J'"), true);
$srcCharts = file_get_contents(dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_weekly_pdf_charts.php');
expectWeekly('pdf figure has support table', str_contains($srcCharts, 'function gasVoucherWeeklyPdfSupportTable'), true);
expectWeekly('pdf figure block pairs chart and table', str_contains($srcCharts, 'function gasVoucherWeeklyPdfFigureBlock'), true);
$topItems = gasVoucherWeeklyPdfTopItems([
    'A' => 10, 'B' => 9, 'C' => 8, 'D' => 7, 'E' => 6, 'F' => 5, 'G' => 4, 'H' => 3,
]);
expectWeekly('top items keeps six plus others', count($topItems), 7);
expectWeekly('others sums remainder', $topItems[6]['label'] === 'Others' && $topItems[6]['value'] === 7, true);
$imgDir = dirname(__DIR__, 2) . '/public_html/assets/img/';
expectWeekly('official seal files exist', is_file($imgDir . 'dict.png') || is_file($imgDir . 'dict.jpg'), true);
expectWeekly('logo files exist', (is_file($imgDir . 'dict_logo.png') || is_file($imgDir . 'dict_logo.jpg')) && (is_file($imgDir . 'bp_logo.png') || is_file($imgDir . 'bp_logo.jpg')), true);

$narrative = gasVoucherWeeklyPdfNarrative($fake);
expectWeekly('narrative names motor pool', str_contains($narrative, 'Motor Pool'), true);
expectWeekly('narrative has utilization', str_contains($narrative, '88.9%'), true);

$built = gasVoucherWeeklyRenderPdf($fake, ['start' => '2026-11-29', 'end' => '2026-12-05', 'preset' => 'this_week'], 'Test Officer');
$pageCount = $built->getNumPages();
$bin = $built->Output('weekly-test.pdf', 'S');
expectWeekly('pdf binary starts with %PDF', str_starts_with($bin, '%PDF'), true);
expectWeekly('pdf is not empty', strlen($bin) > 2000, true);
expectWeekly('pdf has cover, two chart, and annex pages', $pageCount, 4);
expectWeekly('cron uses preferred weekday', str_contains($cron, 'not_send_day') && str_contains($cron, 'gasVoucherWeeklySendWeekday'), true);
expectWeekly('cron waits for send time', str_contains($cron, 'not_send_time') && str_contains($cron, 'gasVoucherWeeklySendTime'), true);
expectWeekly('list links weekly report', str_contains($list, 'Weekly report'), true);
expectWeekly('cron uses shared html', str_contains($cron, 'gasVoucherWeeklyReportHtml'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
