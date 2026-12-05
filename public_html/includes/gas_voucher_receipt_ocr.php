<?php
/**
 * Parse text from a fuel-station receipt (OCR or typed).
 * Keep patterns in sync with assets/js/receipt-ocr.js.
 */

function gasVoucherKnownStationBrands(): array
{
    return [
        'PETROMAR', 'QUEENSFORTH', 'PETRON', 'SHELL', 'CALTEX', 'PHOENIX',
        'SEAOIL', 'UNIOIL', 'PTT', 'JETTI', 'FLYING V', 'REPSOL',
    ];
}

function gasVoucherSanitizeReceiptNo(string $value): string
{
    $value = strtoupper(trim($value));
    $value = preg_replace('/[^A-Z0-9\-\/]/', '', $value) ?? '';
    return substr($value, 0, 80);
}

function gasVoucherParseReceiptText(string $text, array $knownStations = []): array
{
    $lines = preg_split('/\R+/', trim($text)) ?: [];
    $upper = strtoupper(preg_replace('/[ \t]+/', ' ', $text));
    $upper = gasVoucherJoinSpacedDigits($upper);

    return [
        'receipt_no' => gasVoucherParseReceiptNumber($upper),
        'date' => gasVoucherParseReceiptDate($upper),
        'liters' => gasVoucherParseReceiptLiters($upper),
        'amount' => gasVoucherParseReceiptAmount($upper),
        'gas_station' => gasVoucherParseReceiptStation($lines, $upper, $knownStations),
    ];
}

function gasVoucherJoinSpacedDigits(string $upper): string
{
    $out = preg_replace_callback(
        '/(?:(?<=^)|(?<=\s))(?:\d(?:[ \t]+)){3,}\d(?=\s|$)/',
        static function ($m) {
            return preg_replace('/\s+/', '', $m[0]) ?? $m[0];
        },
        $upper
    );
    return $out ?? $upper;
}

function gasVoucherCleanReceiptToken(string $token): ?string
{
    $token = strtoupper(trim($token, " \t.:-#"));
    $token = preg_replace('/\s+/', '', $token) ?? $token;
    if ($token === '' || preg_match('/^\d{1,2}[\/\-]\d{1,2}/', $token)) {
        return null;
    }
    $mapped = strtr($token, [
        'O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1',
        'Z' => '2', 'S' => '5', 'G' => '6', 'B' => '8',
    ]);
    $digits = preg_match_all('/\d/', $mapped);
    if ($digits >= 4 && preg_match('/^[0-9OQIDLZSGB\-\/]+$/', $token)) {
        $token = $mapped;
    }
    $token = preg_replace('/[^A-Z0-9\-\/]/', '', $token) ?? '';
    if (strlen($token) < 4 || strlen($token) > 24 || !preg_match('/\d{4,}/', $token)) {
        return null;
    }
    if (preg_match('/^20\d{6}$/', $token)) {
        return null;
    }
    return $token;
}

function gasVoucherParseReceiptNumber(string $upper): ?string
{
    $label = '/(?:OFFICIAL\s+RECEIPT|\b[O0QD]R\b|\b[S5][I1L]\b|SALES\s+INVOICE|INV(?:OICE)?|RECEIPT|REF(?:ERENCE)?|TRANS(?:ACTION)?)\s*(?:NO\.?|NUMBER|#|:|N0)?\s*([A-Z0-9][A-Z0-9\-\/ ]{3,24})/';
    if (preg_match($label, $upper, $m)) {
        $n = gasVoucherCleanReceiptToken($m[1]);
        if ($n !== null) {
            return $n;
        }
    }
    if (preg_match('/\b(?:NO\.?|#)\s*([A-Z]{0,4}\d{4,12}[A-Z0-9\-]*)\b/', $upper, $m)) {
        $n = gasVoucherCleanReceiptToken($m[1]);
        if ($n !== null) {
            return $n;
        }
    }
    if (preg_match_all('/\b(\d{6,16})\b/', $upper, $m)) {
        foreach ($m[1] as $raw) {
            $n = gasVoucherCleanReceiptToken($raw);
            if ($n !== null) {
                return $n;
            }
        }
    }
    return null;
}

function gasVoucherParseReceiptAmount(string $upper): ?float
{
    $money = '([0-9]{1,3}(?:[,\s][0-9]{3})+(?:[.\s][0-9]{2})?|[0-9]+[.\s][0-9]{2}|[0-9]{3,7})';
    $patterns = [
        '/(?:GRAND\s+TOTAL|AMOUNT\s+DUE|NET\s+AMOUNT|TOTAL\s+AMOUNT|\bTOTAL\b|\bAMOUNT\b|\bAMT\.?|\bPHP\b|\bP\b)[^\d₱]{0,24}' . $money . '/',
        '/(?:PHP|₱)[ \t]*' . $money . '/',
    ];
    foreach ($patterns as $re) {
        if (preg_match($re, $upper, $m)) {
            $n = gasVoucherReceiptMoneyToFloat($m[1]);
            if ($n !== null) {
                return $n;
            }
        }
    }
    return null;
}

function gasVoucherReceiptMoneyToFloat(string $raw): ?float
{
    $raw = trim(str_replace(' ', '', $raw));
    $raw = str_replace(',', '', $raw);
    if (!is_numeric($raw)) {
        return null;
    }
    $n = (float) $raw;
    if ($n >= 1 && $n < 10000000) {
        return round($n, 2);
    }
    return null;
}

function gasVoucherValidateActualAmount($amount): ?string
{
    if ($amount === '' || $amount === null) {
        return 'Enter the actual amount from the receipt.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        return 'Enter an amount greater than zero, as shown on the receipt.';
    }
    if ((float) $amount > 9999999) {
        return 'The amount looks too high. Check the receipt.';
    }
    return null;
}

function gasVoucherParseReceiptDate(string $upper): ?string
{
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
    $candidates = [];

    if (preg_match_all('/\b(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})\b/', $upper, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $candidates[] = gasVoucherReceiptDateFromParts((int) $hit[1], (int) $hit[2], (int) $hit[3]);
        }
    }
    if (preg_match_all('/\b(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})\b/', $upper, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $year = (int) $hit[3];
            if ($year < 100) {
                $year += $year >= 70 ? 1900 : 2000;
            }
            $a = (int) $hit[1];
            $b = (int) $hit[2];
            if ($a > 12 && $b <= 12) {
                $candidates[] = gasVoucherReceiptDateFromParts($year, $b, $a);
            } elseif ($b > 12 && $a <= 12) {
                $candidates[] = gasVoucherReceiptDateFromParts($year, $a, $b);
            } else {
                $candidates[] = gasVoucherReceiptDateFromParts($year, $b, $a); // PH: day/month
                $candidates[] = gasVoucherReceiptDateFromParts($year, $a, $b); // US: month/day
            }
        }
    }
    $months = 'JANUARY|FEBRUARY|MARCH|APRIL|MAY|JUNE|JULY|AUGUST|SEPTEMBER|OCTOBER|NOVEMBER|DECEMBER|JAN|FEB|MAR|APR|JUN|JUL|AUG|SEP|SEPT|OCT|NOV|DEC';
    $monthNum = [
        'JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6,
        'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12,
    ];
    if (preg_match_all('/\b(\d{1,2})\s+(' . $months . ')\s+(\d{4})\b/', $upper, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) {
            $key = substr($hit[2], 0, 3);
            if (isset($monthNum[$key])) {
                $candidates[] = gasVoucherReceiptDateFromParts((int) $hit[3], $monthNum[$key], (int) $hit[1]);
            }
        }
    }

    $best = null;
    $bestDiff = null;
    foreach ($candidates as $iso) {
        if ($iso === null) {
            continue;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $iso, new DateTimeZone('Asia/Manila'));
        if (!$d || $d->format('Y-m-d') > $today->format('Y-m-d')) {
            continue;
        }
        $diff = (int) $today->diff($d)->format('%a');
        if ($bestDiff === null || $diff < $bestDiff) {
            $best = $iso;
            $bestDiff = $diff;
        }
    }
    return $best;
}

function gasVoucherReceiptDateFromParts(int $year, int $month, int $day): ?string
{
    if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12 || $day < 1 || $day > 31) {
        return null;
    }
    if (!checkdate($month, $day, $year)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

function gasVoucherParseReceiptLiters(string $upper): ?float
{
    $patterns = [
        '/(\d{1,3}(?:[.,]\d{1,3})?)[ \t]*(?:L(?:ITERS?|ITRES?)?)\b/',
        '/(?:VOL(?:UME)?|QTY|QUANTITY|LITERS?|LITRES?)[ \t]*[:#]?[ \t]*(\d{1,3}(?:[.,]\d{1,3})?)/',
    ];
    foreach ($patterns as $re) {
        if (preg_match($re, $upper, $m)) {
            $n = (float) str_replace(',', '.', $m[1]);
            if ($n > 0 && $n <= 9999) {
                return round($n, 2);
            }
        }
    }
    return null;
}

function gasVoucherParseReceiptStation(array $lines, string $upper, array $knownStations): ?string
{
    foreach ($knownStations as $name) {
        $name = trim((string) $name);
        if ($name !== '' && stripos($upper, strtoupper($name)) !== false) {
            return $name;
        }
    }
    foreach (gasVoucherKnownStationBrands() as $brand) {
        if (strpos($upper, $brand) !== false) {
            return $brand;
        }
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if (strlen($line) < 4 || strlen($line) > 80) {
            continue;
        }
        if (preg_match('/\d{2,}|\bOR\b|\bTOTAL\b|\bAMOUNT\b|\bAMT\b|\bPHP\b|₱|LITER|DATE|VOLUME|RECEIPT/i', $line)) {
            continue;
        }
        if (preg_match('/[A-Za-z]{4,}/', $line)) {
            return $line;
        }
    }
    return null;
}
