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
expectOcr('petromar amount', $parsed['amount'], 2500.0);
expectOcr('petromar station brand', $parsed['gas_station'], 'PETROMAR');

$hand = "AMOUNT\n2 5 0 0";
$parsedH = gasVoucherParseReceiptText($hand);
expectOcr('handwritten spaced amount', $parsedH['amount'], 2500.0);

$red = "0R NO. 7788991\nTOTAL 1,250.50";
$parsedR = gasVoucherParseReceiptText($red);
expectOcr('ocr-garbled OR number', $parsedR['receipt_no'], '7788991');
expectOcr('comma amount', $parsedR['amount'], 1250.5);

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
$lib = file_get_contents(dirname(__DIR__, 2) . '/public_html/assets/js/receipt-ocr-lib.js');
$fields = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/gas-vouchers/partials/receipt-used-fields.php');
expectOcr('csp allows tesseract workers', str_contains($csp, 'worker-src') && str_contains($csp, 'wasm-unsafe-eval'), true);
expectOcr('mark-used loads tesseract and lib', str_contains($mark, 'gasVoucherReceiptOcrScripts'), true);
expectOcr('form has camera calibrate amount', str_contains($fields, 'Calibrate') && str_contains($fields, 'actual_amount'), true);
expectOcr('ocr never fills gasoline station', str_contains($js, 'Never fill it from OCR') && !str_contains($js, "stationInput.value = parsed.gas_station"), true);
expectOcr('camera falls back to receipt_data', str_contains($js, 'receipt_data') && str_contains($js, 'readAsDataURL'), true);
expectOcr('form does not assume a yellow amount band', str_contains($fields, 'Yellow band'), false);
expectOcr('js calibrates camera', str_contains($js, 'calibrateCamera') && str_contains($js, 'getUserMedia'), true);
expectOcr('js fills amount', str_contains($js, 'actual_amount'), true);
expectOcr('lib scans print and handwriting anywhere', str_contains($lib, 'handwriting anywhere') && str_contains($lib, 'densestInkBands'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
