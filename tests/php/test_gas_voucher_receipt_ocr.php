<?php
require_once dirname(__DIR__, 2) . '/public_html/includes/gas_voucher_receipt_ocr.php';

$failed = 0;
function expectOcr($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

$text = "PETROMAR FUEL STATION\nOR NO. 1234567\nDATE: 05 Dec 2026\nVOLUME: 42.50 L\nDIESEL\nTOTAL PHP 2500.00";
$parsed = gasVoucherParseReceiptText($text, ['Petromar Tacloban']);
expectOcr('petromar receipt no', $parsed['receipt_no'], '1234567');
expectOcr('petromar date', $parsed['date'], '2026-12-05');
expectOcr('petromar liters', $parsed['liters'], 42.5);
expectOcr('petromar station brand', $parsed['gas_station'], 'PETROMAR');

$q = "QUEENSFORTH\nSI# AB-00991\n45.00 LITERS\n05/12/2026";
$parsedQ = gasVoucherParseReceiptText($q, ['QUEENSFORTH']);
expectOcr('queensforth receipt no', $parsedQ['receipt_no'], 'AB-00991');
expectOcr('queensforth liters', $parsedQ['liters'], 45.0);
expectOcr('queensforth station known', $parsedQ['gas_station'], 'QUEENSFORTH');
expectOcr('dmy date 05/12/2026', $parsedQ['date'], '2026-12-05');

expectOcr('sanitize receipt no', gasVoucherSanitizeReceiptNo(' or no. ab-12/3 '), 'ORNOAB-12/3');
expectOcr('empty receipt no', gasVoucherSanitizeReceiptNo('***'), '');

$csp = file_get_contents(dirname(__DIR__, 2) . '/public_html/config/security.php');
$mark = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/mark-used.php');
$js = file_get_contents(dirname(__DIR__, 2) . '/public_html/assets/js/receipt-ocr.js');
$fields = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/partials/receipt-used-fields.php');
expectOcr('csp allows tesseract workers', str_contains($csp, 'worker-src') && str_contains($csp, 'wasm-unsafe-eval'), true);
expectOcr('mark-used loads tesseract', str_contains($mark, 'tesseract.js@5.1.1'), true);
expectOcr('form has camera button', str_contains($fields, 'Use camera') && str_contains($fields, 'receipt_no'), true);
expectOcr('js compresses images', str_contains($js, 'compressImage') && str_contains($js, 'getUserMedia'), true);
expectOcr('js fills liters and station', str_contains($js, 'actual_liters') && str_contains($js, 'gas_station'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
