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

    return [
        'receipt_no' => gasVoucherParseReceiptNumber($upper),
        'date' => gasVoucherParseReceiptDate($upper),
        'liters' => gasVoucherParseReceiptLiters($upper),
        'gas_station' => gasVoucherParseReceiptStation($lines, $upper, $knownStations),
    ];
}

function gasVoucherParseReceiptNumber(string $upper): ?string
{
    $patterns = [
        '/(?:OFFICIAL\s+RECEIPT|OR|S\.?I\.?|SALES\s+INVOICE|INV(?:OICE)?|RECEIPT|REF(?:ERENCE)?|TRANS(?:ACTION)?)\s*(?:NO\.?|NUMBER|#|:)?\s*([A-Z0-9][A-Z0-9\-\/]{2,24})/',
        '/\b(?:NO\.?|#)\s*([A-Z]{0,4}\d{4,12}[A-Z0-9\-]*)\b/',
    ];
    foreach ($patterns as $re) {
        if (preg_match($re, $upper, $m)) {
            $n = trim($m[1], ' .:-');
            if ($n !== '' && !preg_match('/^\d{1,2}[\/\-]\d{1,2}/', $n)) {
                return $n;
            }
        }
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
        if (preg_match('/\d{2,}|\bOR\b|\bTOTAL\b|\bPHP\b|₱|LITER/i', $line)) {
            continue;
        }
        if (preg_match('/[A-Za-z]{4,}/', $line)) {
            return $line;
        }
    }
    return null;
}
