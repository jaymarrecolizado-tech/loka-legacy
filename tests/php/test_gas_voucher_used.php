<?php
require_once dirname(__DIR__, 2) . '/public_html/config/constants.php';
require_once dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_used.php';

$failed = 0;
function expect($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

expect('motorpool can mark used', canMarkGasVoucherUsed(ROLE_MOTORPOOL), true);
expect('approver can mark used', canMarkGasVoucherUsed(ROLE_APPROVER), true);
expect('admin can mark used', canMarkGasVoucherUsed(ROLE_ADMIN), true);
expect('all father / super admin can mark used', canMarkGasVoucherUsed(ROLE_ALL_FATHER), true);
expect('requester cannot mark used', canMarkGasVoucherUsed(ROLE_REQUESTER), false);
expect('caf cannot mark used', canMarkGasVoucherUsed(ROLE_CHIEF_ADMIN_FINANCE), false);
expect('guard cannot mark used', canMarkGasVoucherUsed(ROLE_GUARD), false);

expect('caf can view used report', canViewGasVoucherUsedReport(ROLE_CHIEF_ADMIN_FINANCE), true);
expect('approver can view used report', canViewGasVoucherUsedReport(ROLE_APPROVER), true);
expect('requester cannot view used report', canViewGasVoucherUsedReport(ROLE_REQUESTER), false);

$unused = (object) ['utilized_at' => null];
$used = (object) ['utilized_at' => '2026-12-07 10:00:00'];
expect('null utilized is not used', gasVoucherIsUsed($unused), false);
expect('timestamp utilized is used', gasVoucherIsUsed($used), true);

$approved = (object) ['status' => 'approved', 'utilized_at' => null];
$pending = (object) ['status' => 'pending_review', 'utilized_at' => null];
$already = (object) ['status' => 'approved', 'utilized_at' => '2026-12-05 09:00:00'];
expect('list shows mark used for approved unused', gasVoucherCanShowMarkUsedAction($approved, ROLE_ADMIN), true);
expect('all father list action', gasVoucherCanShowMarkUsedAction($approved, ROLE_ALL_FATHER), true);
expect('motorpool list action', gasVoucherCanShowMarkUsedAction($approved, ROLE_MOTORPOOL), true);
expect('approver list action', gasVoucherCanShowMarkUsedAction($approved, ROLE_APPROVER), true);
expect('no list action until approved', gasVoucherCanShowMarkUsedAction($pending, ROLE_ADMIN), false);
expect('no list action after used', gasVoucherCanShowMarkUsedAction($already, ROLE_ADMIN), false);
expect('requester has no list action', gasVoucherCanShowMarkUsedAction($approved, ROLE_REQUESTER), false);

expect('admin can edit used voucher', canEditUsedGasVoucher(ROLE_ADMIN), true);
expect('all father can edit used voucher', canEditUsedGasVoucher(ROLE_ALL_FATHER), true);
expect('motorpool cannot edit used voucher', canEditUsedGasVoucher(ROLE_MOTORPOOL), false);
expect('approver cannot edit used voucher', canEditUsedGasVoucher(ROLE_APPROVER), false);
expect('requester cannot edit used voucher', canEditUsedGasVoucher(ROLE_REQUESTER), false);

$usedVoucher = (object) ['status' => 'approved', 'utilized_at' => '2026-12-05 09:00:00', 'requested_by_user_id' => 9];
$draftOwn = (object) ['status' => 'draft', 'utilized_at' => null, 'requested_by_user_id' => 5];
expect('admin sees edit on used', gasVoucherCanShowEditAction($usedVoucher, ROLE_ADMIN, 1), true);
expect('all father sees edit on used', gasVoucherCanShowEditAction($usedVoucher, ROLE_ALL_FATHER, 1), true);
expect('motorpool no edit on used', gasVoucherCanShowEditAction($usedVoucher, ROLE_MOTORPOOL, 1), false);
expect('owner sees edit on own draft', gasVoucherCanShowEditAction($draftOwn, ROLE_REQUESTER, 5), true);
expect('other user no edit on draft', gasVoucherCanShowEditAction($draftOwn, ROLE_REQUESTER, 8), false);

$full = (object) ['unit' => 'FULL TANK', 'quantity' => 0];
$liters = (object) ['unit' => 'L', 'quantity' => 40];
expect('full tank requires liters', gasVoucherRequiresActualLiters($full), true);
expect('zero qty requires liters', gasVoucherRequiresActualLiters((object) ['unit' => 'L', 'quantity' => 0]), true);
expect('full tank missing liters errors', gasVoucherValidateActualLiters($full, '') !== null, true);
expect('full tank zero liters errors', gasVoucherValidateActualLiters($full, '0') !== null, true);
expect('full tank positive liters ok', gasVoucherValidateActualLiters($full, '42.5'), null);

$week = gasVoucherWeekBounds('2026-12-09'); // Wednesday
expect('week start is Sunday', $week['start'], '2026-12-06');
expect('week end is Saturday', $week['end'], '2026-12-12');
$sat = gasVoucherWeekBounds('2026-12-05');
expect('saturday week start', $sat['start'], '2026-11-29');
expect('saturday week end', $sat['end'], '2026-12-05');

expect(
    'weekly email includes motorpool approver caf',
    gasVoucherWeeklyEmailRoles(),
    [ROLE_MOTORPOOL, ROLE_APPROVER, ROLE_CHIEF_ADMIN_FINANCE, ROLE_OIC_CHIEF_ADMIN_FINANCE]
);
$usedSrc = file_get_contents(dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_used.php');
expect('custom weekly recipients override roles', str_contains($usedSrc, 'gasVoucherWeeklyParseRecipientIds') && str_contains($usedSrc, 'gasVoucherWeeklyUsersByIds'), true);
expect('all father can manage weekly recipients', str_contains($usedSrc, 'function canManageGasVoucherWeeklyRecipients'), true);

$create = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/view.php');
$list = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/index.php');
$mark = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/mark-used.php');
$verify = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/public/verify-voucher.php');
$index = file_get_contents(dirname(__DIR__, 2) . '/public_html/index.php');
$pay = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/update-payment.php');

expect('view has mark as used', str_contains($create, 'Mark as used'), true);
expect('view header links to mark-used', str_contains($create, 'action=mark-used&id='), true);
expect('list has mark as used next to print', str_contains($list, 'gasVoucherCanShowMarkUsedAction') && str_contains($list, 'Mark as used'), true);
expect('list shows edit for used vouchers', str_contains($list, 'gasVoucherCanShowEditAction'), true);
expect('view lets admin edit used', str_contains($create, 'canEditUsedGasVoucher'), true);
expect('edit form keeps used status', str_contains(file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/create.php'), 'Keep approved / used'), true);
expect('mark-used can correct used details', str_contains($mark, 'canEditUsedGasVoucher') && str_contains($mark, 'Save used details'), true);
expect('list has to-mark-used card', str_contains($list, 'To mark used') && str_contains($list, 'to_mark_used'), true);
expect('list cards link into the table', str_contains($list, 'stat-card-link') && str_contains($list, '#gas-voucher-list'), true);
expect('list filters approved unused', str_contains($list, "gv.status = 'approved' AND gv.utilized_at IS NULL"), true);
expect('mark-used shows a form on GET', str_contains($mark, 'Returned receipt') && !str_contains($mark, 'Nothing was changed.'), true);
expect('mark-used uses receipt capture partial', str_contains($mark, 'receipt-used-fields.php'), true);
$fields = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/partials/receipt-used-fields.php');
expect('gasoline station field is disabled on mark-used', str_contains($fields, 'disabled readonly') && str_contains($fields, 'name="gas_station"'), true);
expect('empty station can be selected on mark-used', str_contains($fields, 'Select station') && str_contains($mark, 'gasVoucherResolveUsedStation'), true);
expect('mark-used keeps voucher station not posted station', str_contains($mark, 'gasVoucherResolveUsedStation'), true);
expect('mark-used accepts camera fallback', str_contains($mark, 'gasVoucherStoreReturnedReceipt') && str_contains($fields, 'receipt_data'), true);
expect('mark-used heals missing used columns', str_contains($mark, 'gasVoucherEnsureUsedSchema'), true);

[$kept, $keepErr] = gasVoucherResolveUsedStation((object) ['gas_station' => 'PETROMAR'], 'SHELL', ['SHELL', 'PETROMAR']);
expect('locked station wins', $kept, 'PETROMAR');
expect('locked station has no error', $keepErr, null);
[$picked, $pickErr] = gasVoucherResolveUsedStation((object) ['gas_station' => ''], 'SHELL', ['SHELL', 'PETROMAR']);
expect('empty voucher takes posted station', $picked, 'SHELL');
expect('posted station ok', $pickErr, null);
[$blank, $blankErr] = gasVoucherResolveUsedStation((object) ['gas_station' => ''], '', ['SHELL']);
expect('empty posted station rejected', $blank, '');
expect('empty posted station errors', $blankErr !== null, true);

$jpeg = 'data:image/jpeg;base64,' . base64_encode('not-a-real-jpeg-but-decodes');
$decoded = gasVoucherDecodeReceiptData($jpeg);
expect('receipt data decodes jpeg', is_array($decoded) && $decoded['ext'] === 'jpg', true);
expect('bad receipt data rejected', gasVoucherDecodeReceiptData('http://evil.example/x'), null);

require_once dirname(__DIR__, 2) . '/public_html/classes/FileUpload.php';
$uploadTmp = sys_get_temp_dir() . '/loka-receipt-mime-' . getmypid();
@mkdir($uploadTmp, 0700, true);
$handler = new FileUpload($uploadTmp);
expect('jpg alias is jpeg', $handler->normalizeUploadMime('image/jpg', 'jpg'), 'image/jpeg');
expect('octet-stream jpg is jpeg', $handler->normalizeUploadMime('application/octet-stream', 'jpg'), 'image/jpeg');
@array_map('unlink', glob($uploadTmp . '/.*') ?: []);
@array_map('unlink', glob($uploadTmp . '/*') ?: []);
@rmdir($uploadTmp);
expect('view does not fatal without print helper', str_contains($create, "is_file(INCLUDES_PATH . '/gas_voucher_print.php')"), true);
expect('view hides payment update form', str_contains($create, 'action=update-payment'), false);
expect('verify uses already used', str_contains($verify, 'Already used'), true);
expect('index routes mark-used', str_contains($index, "action === 'mark-used'"), true);
expect('index routes used-report', str_contains($index, "action === 'used-report'"), true);
expect('update-payment file still exists for old data', str_contains($pay, 'payment_status'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
