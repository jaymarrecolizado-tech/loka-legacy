<?php
/**
 * LOKA - Print Vehicle Summary Trip Ticket
 */
if (!defined('BASE_PATH'))
    exit;
$__verifyUrl = function_exists('tripTicketVerifyUrl') ? tripTicketVerifyUrl($tripTicketNumber ?? '') : '';
$__siteLooksLocal = $__verifyUrl ? (bool) preg_match('#://(localhost|127\.0\.0\.1)([:/]|$)#i', $__verifyUrl) : false;
$__qrHtml = '';
if ($__verifyUrl) {
    require_once BASE_PATH . '/vendor/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
    $__qrBarcode = new TCPDF2DBarcode($__verifyUrl, 'QRCODE,M');
    $__pngRaw = function_exists('imagecreate') ? $__qrBarcode->getBarcodePngData(4, 4, [0,0,0]) : false;
    if (is_string($__pngRaw) && $__pngRaw !== '' && function_exists('imagecreatefromstring')) {
        $__src = @imagecreatefromstring($__pngRaw);
        if ($__src !== false) {
            $__sw = imagesx($__src); $__sh = imagesy($__src);
            $__pad = (int) max(16, round(min($__sw,$__sh)*0.14));
            $__flat = imagecreatetruecolor($__sw, $__sh);
            $__w = imagecolorallocate($__flat,255,255,255); imagefilledrectangle($__flat,0,0,$__sw,$__sh,$__w);
            imagecopy($__flat,$__src,0,0,0,0,$__sw,$__sh); imagedestroy($__src);
            $__dst = imagecreatetruecolor($__sw+($__pad*2), $__sh+($__pad*2));
            $__white = imagecolorallocate($__dst,255,255,255); imagefilledrectangle($__dst,0,0,$__sw+($__pad*2),$__sh+($__pad*2),$__white);
            imagecopy($__dst,$__flat,$__pad,$__pad,0,0,$__sw,$__sh); imagedestroy($__flat);
            ob_start(); imagepng($__dst); $__padded = ob_get_clean(); imagedestroy($__dst);
            $__qrHtml = '<img alt="Verify QR" style="width:84px;height:84px;display:block;" src="data:image/png;base64,' . base64_encode($__padded) . '">';
        }
    }
    if ($__qrHtml === '') {
        $__svg = $__qrBarcode->getBarcodeSVGcode(3,3,'black');
        $__svg = preg_replace('/<\?xml[^>]*\?>\s*/i','',$__svg);
        $__svg = preg_replace('/<!DOCTYPE[^>]*>\s*/i','',$__svg);
        if (preg_match('/<svg[^>]+width="([\d.]+)"[^>]+height="([\d.]+)"/i',$__svg,$m)) {
            $__svg = preg_replace('/<svg([^>]+)>/i','<svg$1 viewBox="0 0 '.$m[1].' '.$m[2].'">',$__svg,1);
        }
        $__qrHtml = '<div style="background:#fff;padding:8px;line-height:0;">' . $__svg . '</div>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vehicle Trip Ticket – DICT Region II</title>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Mono:wght@500&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --ink: #111111;
            --dark: #222222;
            --body: #333333;
            --label: #444444;
            --sub: #666666;
            --border: #bbbbbb;
            --border2: #888888;
            --accent: #003580;
            --stripe: #f4f6f9;
            --white: #ffffff;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: #d8d8d8;
            min-height: 100vh;
            padding: 20px 16px;
            display: flex;
            flex-direction: column;
            align-items: center;
            overflow-x: auto;
        }

        .controls {
            display: flex;
            gap: 10px;
            margin-bottom: 16px;
        }

        .btn {
            font-family: 'DM Sans', sans-serif;
            font-size: 13px;
            font-weight: 600;
            padding: 9px 26px;
            border-radius: 4px;
            cursor: pointer;
            border: 2px solid var(--ink);
            transition: all .15s;
        }

        .btn-print {
            background: var(--ink);
            color: #fff;
        }

        .btn-print:hover {
            background: var(--accent);
            border-color: var(--accent);
        }

        .btn-reset {
            background: #fff;
            color: var(--ink);
        }

        .btn-reset:hover {
            background: #eee;
        }

        /* TICKET — portrait A4 */
        .ticket {
            width: 210mm;
            max-width: 100%;
            background: #fff;
            box-shadow: 0 6px 40px rgba(0, 0, 0, .18);
            border: 1px solid #bbb;
            flex-shrink: 0;
        }

        /* HEADER */
        .hdr {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            padding: 8px 14px 6px;
            border-bottom: 2px solid var(--ink);
            gap: 10px;
        }

        .hdr-left {
            font-size: 7.5px;
            color: var(--body);
            line-height: 1.6;
        }

        .hdr-left strong {
            font-size: 8.5px;
            color: var(--ink);
            font-weight: 700;
            display: block;
        }

        .hdr-center {
            text-align: center;
        }

        .hdr-title {
            font-weight: 700;
            font-size: 17px;
            letter-spacing: .09em;
            color: var(--ink);
            text-transform: uppercase;
            line-height: 1;
        }

        .hdr-bar {
            width: 32px;
            height: 2px;
            background: var(--accent);
            margin: 4px auto 3px;
        }

        .hdr-sub {
            font-size: 7.5px;
            color: var(--sub);
            letter-spacing: .08em;
            text-transform: uppercase;
            font-weight: 500;
        }

        .hdr-right {
            text-align: right;
            font-size: 7.5px;
            color: var(--body);
            line-height: 1.6;
        }

        .hdr-right .lbl {
            font-size: 7px;
            color: var(--sub);
            letter-spacing: .1em;
            text-transform: uppercase;
            font-weight: 600;
            display: block;
        }

        .hdr-right .tno {
            font-family: 'DM Mono', monospace;
            font-size: 11px;
            font-weight: 500;
            color: var(--accent);
            display: block;
            margin-top: 1px;
        }

        .hdr-right .base {
            font-size: 9px;
            font-weight: 600;
            color: var(--ink);
        }

        /* SECTION LABEL */
        .sec {
            font-size: 7.5px;
            font-weight: 700;
            letter-spacing: .14em;
            text-transform: uppercase;
            color: var(--accent);
            padding: 3.5px 10px 3px;
            border-top: 1.5px solid var(--border2);
            border-bottom: 1px solid var(--border);
            background: #f8f9fb;
        }

        .sec em {
            font-weight: 400;
            font-style: italic;
            letter-spacing: 0;
            text-transform: none;
            font-size: 7.5px;
            color: var(--sub);
        }

        /* INFO ROWS */
        .irow {
            display: flex;
            border-bottom: 1px solid var(--border);
        }

        .if {
            flex: 1;
            padding: 4px 9px 5px;
            border-right: 1px solid var(--border);
            min-height: 34px;
        }

        .if:last-child {
            border-right: none;
        }

        .if.f2 {
            flex: 2;
        }

        .if.f3 {
            flex: 3;
        }

        .if.f4 {
            flex: 4;
        }

        .if.f5 {
            flex: 5;
        }

        .if>.lbl {
            display: block;
            font-size: 7px;
            font-weight: 700;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: var(--label);
            margin-bottom: 2px;
        }

        .if input,
        .if textarea,
        .if select {
            -webkit-appearance: none;
            appearance: none;
            width: 100%;
            border: none;
            outline: none;
            font-family: 'DM Sans', sans-serif;
            font-size: 11px;
            font-weight: 700;
            color: var(--ink);
            background: transparent;
            padding: 0;
            line-height: 1.3;
        }

        .if textarea {
            resize: none;
            font-size: 9px;
            font-weight: 400;
        }

        .if input::placeholder,
        .if textarea::placeholder {
            color: #bbb;
            font-weight: 400;
        }

        .date-pair {
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
            gap: 4px;
            margin-top: 2px;
        }

        .date-pair>span {
            font-size: 8px;
            color: var(--sub);
            white-space: nowrap;
            font-weight: 600;
        }

        .date-pair input {
            flex: 1;
            width: 100%;
            font-size: 10px;
            text-align: center;
            padding: 2px 0;
            margin: 0;
            -webkit-appearance: none;
            appearance: none;
        }

        /* TABLES */
        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            font-family: 'DM Sans', sans-serif;
            font-size: 6px;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
            color: var(--dark);
            text-align: center;
            vertical-align: middle;
            padding: 4px 2px;
            border: 1px solid var(--border2);
            border-bottom: 1.5px solid var(--ink);
            background: var(--white);
            white-space: nowrap;
            line-height: 1.2;
        }

        td {
            border: 1px solid var(--border);
            vertical-align: middle;
            padding: 0;
            background: var(--white);
        }

        td input {
            width: 100%;
            height: 100%;
            min-height: 22px;
            border: none;
            outline: none;
            font-family: 'DM Sans', sans-serif;
            font-size: 9px;
            font-weight: 700;
            color: var(--ink);
            background: transparent;
            padding: 2px 4px;
            text-align: center;
        }

        td input::placeholder {
            color: #ccc;
        }

        td input.left {
            text-align: left;
        }

        /* Signature column larger */
        .tbl-trip td:nth-child(9) input {
            min-height: 50px;
        }

        .tbl-trip td.people-span {
            vertical-align: top;
            padding: 2px 3px;
        }

        .tbl-trip td.people-span .person-line + .person-line {
            margin-top: 2px;
        }

        /* Text wrapping for specific columns */
        .tbl-trip col.c-dest,
        .tbl-trip col.c-proj,
        .tbl-trip col.c-user {
            min-width: 120px;
        }

        /* Destination, Purpose, and Driver/Passenger Name columns */
        .tbl-trip textarea.auto-expand {
            white-space: normal !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
            line-height: 1.4;
            width: 100% !important;
            padding: 2px 4px !important;
            text-align: left !important;
            resize: none;
            border: none;
            outline: none;
            font-family: 'DM Sans', sans-serif;
            font-size: 9px !important;
            font-weight: 700;
            color: var(--ink);
            background: transparent;
            box-sizing: border-box;
            display: block;
            /* Plan #29: never paint scrollbar chrome (screen or PDF) */
            overflow: hidden !important;
            scrollbar-width: none;              /* Firefox */
            -ms-overflow-style: none;           /* old Edge/IE */
            }

        .tbl-trip textarea.auto-expand::-webkit-scrollbar {
            width: 0;
            height: 0;
            display: none;                      /* Chromium / Safari */
        }

        .tbl-trip textarea.auto-expand::placeholder {
            color: #ccc;
            font-weight: 400;
        }

        .tbl-trip textarea {
            overflow: hidden;
            resize: none;
            min-height: 22px;
            height: auto;
        }

        @media print {
            .tbl-trip textarea {
                -webkit-appearance: none;
                appearance: none;
                /* Plan #29: hidden beats visible in Chromium PDF — a visible
                   box taller than its content paints scrollbar chrome */
                overflow: hidden !important;
                height: auto !important;      /* size from the rows attribute */
                max-height: none !important;  /* never clip mid-text */
                white-space: pre-wrap !important;
                word-break: break-word !important;
                scrollbar-width: none;
                -ms-overflow-style: none;
                field-sizing: content;        /* progressive: size to content where supported */
            }
            .tbl-trip textarea.auto-expand {
                overflow: hidden !important;
                max-height: none !important;
            }
            .tbl-trip textarea.auto-expand::-webkit-scrollbar {
                width: 0;
                height: 0;
                display: none;
            }
            .tbl-trip td {
                height: auto !important;
                vertical-align: top !important;
            }
        }

        /* Portrait print */
        @media print {
            @page {
                size: A4 portrait;
                margin: 10mm 10mm 20mm 10mm;
                counter-increment: page;

                /* Page numbers in margin (appears on every page) */
                @bottom-right {
                    content: "Page " counter(page);
                    font-size: 7px;
                    color: var(--sub);
                    letter-spacing: 0.07em;
                    text-transform: uppercase;
                    font-weight: 500;
                }
            }

            body {
                background: white;
                padding: 0;
            }

            .controls,
            .verify-bar {
                display: none !important;
            }

            .ticket {
                box-shadow: none;
                border: none;
                width: 100%;
                margin-bottom: 25px;
            }

            /* Allow trip and fuel tables to split across pages; keep rows intact */
            table {
                page-break-inside: auto;
            }

            tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }

            /* Headings stay with next block; content blocks may break */
            .sec {
                page-break-inside: avoid;
                page-break-after: avoid;
            }

            .tbl-wrap {
                page-break-inside: auto;
            }

            .sigs,
            .summary {
                page-break-inside: avoid;
            }

            th,
            td {
                border-color: #000 !important;
            }

            /* Header should repeat on each page */
            thead {
                display: table-header-group;
            }

            /* Footer - keep with signatories, shrink QR on print */
            .ftr {
                position: relative;
                padding: 4px 12px;
                margin: 8px 0 0 0;
                border-top: 2px solid #000;
                background: white;
                page-break-inside: avoid;
                page-break-before: avoid;
            }

            .ftr img {
                width: 38px !important;
                height: 38px !important;
            }

            .ftr div[style*="border:1px solid #bbb"] {
                padding: 2px 4px !important;
            }

            /* Hide the footer page number element - using @page margin instead */
            .page-number {
                display: none !important;
            }

            input,
            textarea,
            select {
                color: #000 !important;
            }

            .sec {
                background: transparent !important;
            }

            /* Portrait-specific adjustments */
            .tbl-trip th,
            .tbl-trip td input,
            .tbl-trip td textarea {
                font-size: 8px !important;
                padding: 2px 4px !important;
            }

            /* Driver name column: keep single line even with (DRIVER) tag */
            .tbl-trip td:nth-child(8) input,
            .tbl-trip td:nth-child(8) textarea {
                font-size: 6.5px !important;
                padding: 1px 2px !important;
            }

            .tbl-trip th {
                padding: 3px 2px !important;
            }

            .tbl-trip td {
                padding: 0 !important;
            }

            /* Empty pad rows: keep the grid, drop placeholder / native date chrome */
            input::placeholder,
            textarea::placeholder {
                color: transparent !important;
                opacity: 0 !important;
            }

            input.print-empty,
            textarea.print-empty {
                visibility: hidden !important;
            }

            input.print-empty[type="date"],
            input.print-empty[type="time"] {
                color: transparent !important;
                -webkit-text-fill-color: transparent !important;
                caret-color: transparent !important;
            }

            input.print-empty[type="date"]::-webkit-datetime-edit,
            input.print-empty[type="date"]::-webkit-datetime-edit-fields-wrapper,
            input.print-empty[type="date"]::-webkit-datetime-edit-text,
            input.print-empty[type="date"]::-webkit-datetime-edit-month-field,
            input.print-empty[type="date"]::-webkit-datetime-edit-day-field,
            input.print-empty[type="date"]::-webkit-datetime-edit-year-field,
            input.print-empty[type="time"]::-webkit-datetime-edit,
            input.print-empty[type="time"]::-webkit-datetime-edit-fields-wrapper,
            input.print-empty[type="time"]::-webkit-datetime-edit-text,
            input.print-empty[type="time"]::-webkit-datetime-edit-hour-field,
            input.print-empty[type="time"]::-webkit-datetime-edit-minute-field,
            input.print-empty[type="time"]::-webkit-datetime-edit-ampm-field {
                color: transparent !important;
                -webkit-text-fill-color: transparent !important;
            }

            input.print-empty[type="date"]::-webkit-calendar-picker-indicator,
            input.print-empty[type="time"]::-webkit-calendar-picker-indicator {
                display: none !important;
                opacity: 0 !important;
            }
        }

        td[rowspan] input {
            height: auto;
            }

        td[rowspan] {
            vertical-align: top;
        }

        .tbl-wrap {
            border: 1.5px solid var(--border2);
        }

        /* trip col widths - portrait */
        .tbl-trip col.c-date { width: 8%; }
        .tbl-trip col.c-time { width: 6%; }
        .tbl-trip col.c-odo { width: 7%; }
        .tbl-trip col.c-dest { width: 21%; }
        .tbl-trip col.c-proj { width: 21%; }
        .tbl-trip col.c-user { width: 16%; }
        .tbl-trip col.c-sig { width: 8%; }

        /* fuel col widths */
        .tbl-fuel col.c-qty {
            width: 8%;
        }

        .tbl-fuel col.c-amt {
            width: 10%;
        }

        .tbl-fuel col.c-dt {
            width: 9%;
        }

        .tbl-fuel col.c-add {
            width: 35%;
        }

        .tbl-fuel col.c-rem {
            width: 38%;
        }

        tfoot td {
            font-size: 8px;
            font-weight: 600;
            color: var(--body);
            padding: 3px 6px;
            background: var(--white);
            border: 1px solid var(--border);
            border-top: 1.5px solid var(--border2);
        }

        tfoot td input {
            font-weight: 700;
            font-size: 11px;
            color: var(--accent);
            cursor: default;
            min-height: 18px;
        }

        tfoot .total-lbl {
            text-align: right;
            padding-right: 8px;
            font-size: 7px;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: var(--sub);
        }

        /* SUMMARY */
        .summary {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            border-top: 1.5px solid var(--border2);
            border-bottom: 1.5px solid var(--border2);
        }

        .sum-c {
            padding: 5px 8px 6px;
            border-right: 1px solid var(--border);
            text-align: center;
        }

        .sum-c:last-child {
            border-right: none;
        }

        .sum-c>.lbl {
            display: block;
            font-size: 7px;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: var(--label);
            margin-bottom: 3px;
            line-height: 1.35;
        }

        .sum-c input {
            width: 100%;
            border: none;
            border-bottom: 1px solid var(--border);
            outline: none;
            font-family: 'DM Mono', monospace;
            font-size: 12px;
            font-weight: 700;
            color: var(--ink);
            text-align: center;
            padding: 1px 0;
            background: transparent;
        }

        .sum-c input::placeholder {
            color: #ccc;
            font-size: 8px;
        }

        /* SIGNATORIES */
        .sigs {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr 1fr;
            border-top: 1.5px solid var(--border2);
        }

        .sig {
            padding: 7px 16px 10px;
            border-right: 1px solid var(--border);
            text-align: center;
        }

        .sig:last-child {
            border-right: none;
        }

        .sig-role {
            font-size: 7px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: var(--label);
            margin-bottom: 16px;
        }

        .sig-line {
            border-top: 1px solid var(--ink);
            margin: 0 10px 4px;
        }

        .sig-name {
            font-size: 9px;
            font-weight: 700;
            color: var(--ink);
            letter-spacing: .02em;
            text-transform: uppercase;
        }

        .sig-title {
            font-size: 7.5px;
            color: var(--sub);
            margin-top: 1px;
            font-weight: 500;
        }

        .sig-input {
            display: block;
            margin: 0 auto 2px;
            width: 72%;
            border: none;
            border-bottom: 1px solid var(--ink);
            outline: none;
            background: transparent;
            font-family: 'DM Sans', sans-serif;
            font-size: 11px;
            font-weight: 700;
            color: var(--ink);
            text-align: center;
            padding: 1px 2px;
            text-transform: uppercase;
        }

        .sig-input::placeholder {
            color: #bbb;
        }

        .sig-select {
            width: 100%;
            border: none;
            background: transparent;
            font-family: 'DM Sans', sans-serif;
            font-size: 9.5px;
            font-weight: 700;
            color: var(--ink);
            text-align: center;
            outline: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
            text-transform: uppercase;
        }

        .is-invalid {
            border-color: #dc3545 !important;
            box-shadow: 0 0 0 2px rgba(220,53,69,.2) !important;
            background: #fff5f5 !important;
        }

        .req-star { color: #dc3545; font-weight: 700; }
        .field-error { color: #dc3545; font-size: 8px; font-weight: 700; margin-top: 2px; text-align: center; }

        /* FOOTER */
        .ftr {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 4px 12px;
            border-top: 2px solid var(--ink);
        }

        .ftr span {
            font-size: 7px;
            color: var(--sub);
            letter-spacing: .07em;
            text-transform: uppercase;
            font-weight: 500;
        }

        .ftr .ftr-tno {
            font-family: 'DM Mono', monospace;
            font-size: 9px;
            color: var(--accent);
            font-weight: 500;
        }

        /* Page numbering - visible on screen for preview */
        .page-number {
            display: inline;
            font-size: 7px;
            color: var(--sub);
            letter-spacing: .07em;
            text-transform: uppercase;
            font-weight: 500;
        }
    </style>
</head>

<body>

    <div class="controls" style="flex-wrap:wrap; justify-content:center; align-items:center;">
        <a href="<?= APP_URL ?>/" class="btn btn-reset" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;"><span>🏠</span> Home</a>
        <a href="<?= APP_URL ?>/?page=my-trip-tickets" class="btn btn-reset" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;">← Back to My Trip Tickets</a>
        <a href="<?= APP_URL ?>/?page=my-trip-tickets&action=generate-summary" class="btn btn-reset" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;">↩ Generate</a>
        <button class="btn btn-print" onclick="if(validateTicket()) { resizeTripTextareas(); markEmptyDateTimesForPrint(); requestAnimationFrame(function () { window.print(); }); }">🖨 Print / Save PDF</button>
        <button class="btn btn-reset" onclick="resetForm()">↺ Clear Form</button>
    </div>
    <?php if ($__verifyUrl): ?>
    <div class="verify-bar" style="text-align:center; font-size:10px; color:#334155; background:#f1f5f9; border:1px solid #cbd5e1; border-radius:6px; padding:8px 10px; margin-bottom:10px; max-width:210mm;">
        <strong>Verify:</strong> <span style="word-break:break-all; font-family:monospace; font-size:9px;"><?= e($__verifyUrl) ?></span>
        <?php if ($__siteLooksLocal): ?><br><span style="color:#92400e; font-size:9px;">Localhost link — set <code>SITE_URL</code> in <code>.env</code> to your LAN IP/domain for phone scanning.</span><?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="ticket">

        <!-- HEADER -->
        <div class="hdr">
            <div class="hdr-left" style="display: flex; align-items: center; gap: 8px; text-align: left;">
                <img src="<?= APP_URL ?>/assets/img/dict_logo.png" style="width: 50px; height: auto; object-fit: contain; mix-blend-mode: multiply;" alt="DICT" onerror="this.style.display='none'">
                <div>
                    <strong>Republic of the Philippines</strong>
                    Department of Information and<br>
                    Communications Technology<br>
                    Regional Office No. II
                </div>
            </div>
            <div class="hdr-center">
                <div class="hdr-title">Vehicle Trip Ticket</div>
                <div class="hdr-bar"></div>
                <div class="hdr-sub">Motorpool Unit &nbsp;·&nbsp; Admin and Finance Division</div>
            </div>
            <div class="hdr-right" style="display: flex; align-items: center; gap: 10px; justify-content: flex-end; text-align: right;">
                <div>
                    <span class="lbl">Trip No.</span>
                    <span class="tno" id="tripnoBadge">
                        <?= e($tripTicketNumber) ?>
                    </span>
                    <span class="lbl" style="margin-top:5px;">Location / Base</span>
                    <!-- Default Base -->
                    <span class="base">Tuguegarao City</span>
                </div>
                <img src="<?= APP_URL ?>/assets/img/bp_logo.png" style="width: 50px; height: auto; object-fit: contain; mix-blend-mode: multiply;" alt="BP" onerror="this.style.display='none'">
            </div>
        </div>

        <!-- VEHICLE INFORMATION -->
        <div class="sec">Vehicle Information</div>
        <div class="irow">
            <div class="if">
                <span class="lbl">Plate Number</span>
                <input type="text" id="plate" value="<?= e($vInfo->plate_number) ?>">
            </div>
            <div class="if f2">
                <span class="lbl">Make / Model</span>
                <input type="text" id="model" value="<?= e($vInfo->make . ' ' . $vInfo->model) ?>">
            </div>
            <div class="if">
                <span class="lbl">Fuel Type</span>
                <input type="text" id="fuel" value="<?= ucfirst(e($vInfo->fuel_type ?? 'Diesel')) ?>">
            </div>
            <div class="if f2">
                <span class="lbl">Location / Base</span>
                <input type="text" id="location" value="Tuguegarao City">
            </div>
        </div>
        <div class="irow">
            <div class="if f2">
                <span class="lbl">Driver Assigned <span style="color:#dc3545;">*</span></span>
                <select id="driver">
                    <option value="">Select Driver...</option>
                    <?php foreach ($drivers as $drv): ?>
                        <option value="<?= e($drv->name) ?>" <?= $drv->name === $generatorName ? 'selected' : '' ?>><?= strtoupper(e($drv->name)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="if f2">
                <span class="lbl">Date of Trip</span>
                <div class="date-pair">
                    <input type="date" id="dateFrom" value="<?= $dateFrom ?>">
                    <span>to</span>
                    <input type="date" id="dateTo" value="<?= $dateTo ?>">
                </div>
            </div>
            <div class="if">
                <span class="lbl">Date Prepared</span>
                <input type="date" id="datePrepared" value="<?= date('Y-m-d') ?>">
            </div>
        </div>



        <!-- TRIP DETAILS -->
        <div class="sec">Trip Details &nbsp;<em>(to be filled-up by driver assigned)</em></div>
        <div class="tbl-wrap">
            <table class="tbl-trip">
                <colgroup>
                    <col class="c-date">
                    <col class="c-time">
                    <col class="c-time">
                    <col class="c-odo">
                    <col class="c-odo">
                    <col class="c-dest">
                    <col class="c-proj">
                     <col class="c-user">
                     <col class="c-sig">
                </colgroup>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Departure<br>Time</th>
                        <th>Arrival<br>Time</th>
                        <th>Odometer<br>Departure</th>
                        <th>Odometer<br>Arrival</th>
                        <th>Destination</th>
                        <th>Purpose</th>
                         <th>Driver/Passenger Name</th>
                         <th>Signature</th>
                    </tr>
                </thead>
                <tbody id="tripBody">
                    <?php
                    $tripRowCount = 0;
                    $detailTrips = $tripRows ?? $trips;
                    $printGroups = function_exists('tripTicketGroupPrintRows')
                        ? tripTicketGroupPrintRows($detailTrips)
                        : array_map(static function ($row) {
                            $people = function_exists('tripTicketPeopleList')
                                ? tripTicketPeopleList($row)
                                : ((!empty($row->all_people) && is_array($row->all_people)) ? $row->all_people : [['name' => '', 'role' => 'Driver']]);
                            return [
                                'merge_people' => false,
                                'days' => [$row],
                                'people' => $people,
                            ];
                        }, $detailTrips);

                    $tripRowClock = static function (object $t): array {
                        $rowDate = $t->day_date ?? (strtotime((string) ($t->start_date ?? '')) ? date('Y-m-d', strtotime($t->start_date)) : '');
                        $depTime = $t->departure_time ?? (isset($t->day_kind) ? '' : date('H:i', strtotime((string) $t->start_date)));
                        $arrTime = $t->arrival_time ?? (isset($t->day_kind) ? '' : date('H:i', strtotime((string) $t->end_date)));
                        return [$rowDate, $depTime, $arrTime];
                    };

                    foreach ($printGroups as $group):
                        $peopleList = $group['people'] ?: [['name' => '', 'role' => 'Driver']];
                        if (!empty($group['merge_people'])):
                            $dayCount = count($group['days']);
                            foreach ($group['days'] as $dayIdx => $t):
                                $tripRowCount++;
                                [$rowDate, $depTime, $arrTime] = $tripRowClock($t);
                    ?>
                        <tr>
                            <td><input type="date" value="<?= e($rowDate) ?>"></td>
                            <td><input type="time" value="<?= e((string) $depTime) ?>"></td>
                            <td><input type="time" value="<?= e((string) $arrTime) ?>"></td>
                            <td><input type="text" placeholder="km" value="<?= e((string) ($t->start_mileage ?? '')) ?>"></td>
                            <td><input type="text" placeholder="km" value="<?= e((string) ($t->end_mileage ?? '')) ?>"></td>
                            <td><textarea class="left auto-expand" placeholder="Destination" rows="<?= tripTicketTextareaRows($t->destination, 22) ?>"><?= e($t->destination) ?></textarea></td>
                            <td><textarea class="left auto-expand" placeholder="Purpose" rows="<?= tripTicketTextareaRows($t->purpose, 22) ?>"><?= e($t->purpose) ?></textarea></td>
                            <?php if ($dayIdx === 0): ?>
                            <td class="people-span" rowspan="<?= $dayCount ?>">
                                <?php foreach ($peopleList as $person): ?>
                                <div class="person-line" style="display:flex; align-items:center; justify-content:flex-start; gap:0; white-space:nowrap; width:100%;">
                                    <textarea class="left auto-expand" placeholder="Name" rows="1" maxlength="500" style="flex:0 1 auto; width:auto; min-width:0; max-width:78%; font-size:6.5px; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; padding:1px 2px; border:none; background:transparent; text-align:left; display:inline-block;"><?= e(mb_convert_case($person['name'], MB_CASE_TITLE, 'UTF-8')) ?></textarea>
                                    <?php if (($person['role'] ?? '') === 'Driver'): ?><span style="font-size:5.5px; font-weight:700; color:#dc3545; letter-spacing:.04em; flex-shrink:0; white-space:nowrap; margin-left:1px;">(DRIVER)</span><?php endif; ?>
                                </div>
                                <input type="hidden" class="person-role" value="<?= e($person['role'] ?? '') ?>">
                                <?php endforeach; ?>
                            </td>
                            <td rowspan="<?= $dayCount ?>"><input type="text"></td>
                            <?php endif; ?>
                        </tr>
                    <?php
                            endforeach;
                            continue;
                        endif;

                        foreach ($group['days'] as $t):
                        $peopleCount = count($peopleList);
                        $tripRowCount += $peopleCount;
                        [$rowDate, $depTime, $arrTime] = $tripRowClock($t);

                        foreach ($peopleList as $personIdx => $person):
                            $isFirstPerson = ($personIdx === 0);
                    ?>
                        <tr>
                            <?php if ($isFirstPerson): ?>
                                <td rowspan="<?= $peopleCount ?>"><input type="date" value="<?= e($rowDate) ?>"></td>
                                <td rowspan="<?= $peopleCount ?>"><input type="time" value="<?= e((string) $depTime) ?>"></td>
                                <td rowspan="<?= $peopleCount ?>"><input type="time" value="<?= e((string) $arrTime) ?>"></td>
                                <td rowspan="<?= $peopleCount ?>"><input type="text" placeholder="km" value="<?= e((string) ($t->start_mileage ?? '')) ?>"></td>
                                <td rowspan="<?= $peopleCount ?>"><input type="text" placeholder="km" value="<?= e((string) ($t->end_mileage ?? '')) ?>"></td>
                                <td rowspan="<?= $peopleCount ?>"><textarea class="left auto-expand" placeholder="Destination" rows="<?= tripTicketTextareaRows($t->destination, 22) ?>"><?= e($t->destination) ?></textarea></td>
                                <td rowspan="<?= $peopleCount ?>"><textarea class="left auto-expand" placeholder="Purpose" rows="<?= tripTicketTextareaRows($t->purpose, 22) ?>"><?= e($t->purpose) ?></textarea></td>
                            <?php endif; ?>
                            <td style="padding:1px 3px;">
                                <div style="display:flex; align-items:center; justify-content:flex-start; gap:0; white-space:nowrap; width:100%;">
                                    <textarea class="left auto-expand" placeholder="Name" rows="1" maxlength="500" style="flex:0 1 auto; width:auto; min-width:0; max-width:78%; font-size:6.5px; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; padding:1px 2px; border:none; background:transparent; text-align:left; display:inline-block;"><?= e(mb_convert_case($person['name'], MB_CASE_TITLE, 'UTF-8')) ?></textarea>
                                    <?php if ($person['role'] === 'Driver'): ?><span style="font-size:5.5px; font-weight:700; color:#dc3545; letter-spacing:.04em; flex-shrink:0; white-space:nowrap; margin-left:1px;">(DRIVER)</span><?php endif; ?>
                                </div>
                                <input type="hidden" class="person-role" value="<?= e($person['role']) ?>">
                            </td>
                             <td><input type="text"></td>
                        </tr>
                    <?php
                        endforeach;
                        endforeach;
                    endforeach;

                    // Pad out remaining rows to ensure a minimum of 8
                    $remaining = 8 - $tripRowCount;
                    for ($j = 0; $j < max(0, $remaining); $j++):
                    ?>
                        <tr class="blank-pad">
                            <td><input type="date"></td>
                            <td><input type="time"></td>
                            <td><input type="time"></td>
                            <td><input type="text" placeholder="km"></td>
                            <td><input type="text" placeholder="km"></td>
                            <td><textarea class="left auto-expand" placeholder="Destination" rows="1" maxlength="500"></textarea></td>
                            <td><textarea class="left auto-expand" placeholder="Purpose" rows="1" maxlength="500"></textarea></td>
                             <td><textarea class="left auto-expand" placeholder="Name (Driver)" rows="1" maxlength="500"></textarea></td>
                            <td><input type="text"></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>

        <!-- FUEL REFILLING DATA -->
        <div class="sec">Fuel Refilling Data &nbsp;<em>(to be filled-up by driver)</em></div>
        <div class="tbl-wrap">
            <table class="tbl-fuel">
                <colgroup>
                    <col class="c-dt">
                    <col class="c-qty">
                    <col class="c-amt">
                    <col class="c-add">
                    <col class="c-rem">
                </colgroup>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Qty.<br>(Liters)</th>
                        <th>Amount<br>(PHP)</th>
                        <th>Additional Items
                            <span style="font-weight:500;text-transform:none;letter-spacing:0;font-size:7px;">(Oil, Oil Filter, Fuel Filter, etc.)</span>
                        </th>
                        <th>Remarks
                            <span style="font-weight:500;text-transform:none;letter-spacing:0;font-size:7px;">(please indicate GAS voucher number)</span>
                        </th>
                    </tr>
                </thead>
                <tbody id="fuelBody">
                    <?php foreach ($fuelEntries as $f): ?>
                        <tr>
                            <td><input type="date" value="<?= $f['date'] ?>"></td>
                            <td><input type="number" step="0.01" value="<?= $f['qty'] ?>" oninput="calcTotals()"></td>
                            <td><input type="number" step="0.01" value="<?= $f['amt'] ?>" oninput="calcTotals()"></td>
                            <td><input class="left" type="text" value="<?= e($f['items']) ?>"></td>
                            <td><input class="left" type="text" value="<?= e($f['remarks']) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php
                    $fuelRem = 4 - count($fuelEntries); // Add 1 additional row
                    for ($j = 0; $j < max(0, $fuelRem); $j++):
                        ?>
                        <tr>
                            <td><input type="date"></td>
                            <td><input type="number" step="0.01" placeholder="0.00" oninput="calcTotals()"></td>
                            <td><input type="number" step="0.01" placeholder="0.00" oninput="calcTotals()"></td>
                            <td><input class="left" type="text" placeholder="e.g. Engine oil, oil filter, fuel filter..."></td>
                            <td><input class="left" type="text" placeholder="GAS Voucher No."></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="total-lbl">Total</td>
                        <td><input type="text" id="fuelQtyTotal" placeholder="—" value="<?= $totalFuel > 0 ? number_format($totalFuel, 2) : '' ?>" readonly></td>
                        <td><input type="text" id="fuelAmtTotal" placeholder="—" value="<?= $totalCost > 0 ? number_format($totalCost, 2) : '' ?>" readonly></td>
                        <td></td>
                        <td style="padding:3px 10px;font-size:8px;color:var(--sub);font-style:italic;">Totals are auto-calculated from Qty and Amount entries above.</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- TRIP SUMMARY -->
        <div class="sec"></div>
        <div class="summary">
            <div class="sum-c">
                <span class="lbl">Balance(L) (Start of Trip)</span>
                <input type="text" id="balStart" placeholder="—">
            </div>
            <div class="sum-c">
                <span class="lbl">Total Fuel Loaded (L)</span>
                <input type="text" id="fuelLoaded" placeholder="—"
                    value="<?= $totalFuel > 0 ? number_format($totalFuel, 2) : '' ?>">
            </div>
            <div class="sum-c">
                <span class="lbl">Total Fuel Consumed (L)</span>
                <input type="text" id="fuelConsumed" placeholder="—"
                    value="">
            </div>
            <div class="sum-c">
                <span class="lbl">Total Distance Travelled (km)</span>
                <input type="text" id="distTotal" placeholder="—"
                    value="<?= $totalDist > 0 ? number_format($totalDist) : '' ?>">
            </div>
            <div class="sum-c">
                <span class="lbl">Balance(L) (End of Trip)</span>
                <input type="text" id="balEnd" placeholder="—">
            </div>
        </div>

        <!-- SIGNATORIES -->
        <div class="sec">Signatories</div>
        <div class="sigs">
            <div class="sig">
                <div class="sig-role">Attested By <span style="color:#dc3545;">*</span></div>
                <div style="height:20px;"></div>
                <div class="sig-line"></div>
                <select class="sig-select" id="sigAttestor">
                    <option value="">Select Attestor...</option>
                    <?php foreach ($guards as $guard): ?>
                        <option value="<?= e($guard->name) ?>"><?= strtoupper(e($guard->name)) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="sig-title">Guard on Duty</div>
            </div>
            <div class="sig">
                <div class="sig-role">Prepared by <span style="color:#dc3545;">*</span></div>
                <div style="height:20px;"></div>
                <div class="sig-line"></div>
                <select class="sig-select" id="sigPrepared">
                    <option value="">Select Driver...</option>
                    <?php foreach ($drivers as $driver): ?>
                        <option value="<?= e($driver->name) ?>" <?= $driver->name === $generatorName ? 'selected' : '' ?>><?= strtoupper(e($driver->name)) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="sig-title">User / Driver Assign</div>
            </div>
            <div class="sig">
                <div class="sig-role">Reviewed by <span style="color:#dc3545;">*</span></div>
                <div style="height:20px;"></div>
                <div class="sig-line"></div>
                <select class="sig-select" id="sigReviewer">
                    <option value="">Select Reviewer...</option>
                    <?php
                    $defaultReviewer = 'ENGR. RONALD S. BARIUAN';
                    $reviewerNames = array_column($reviewers ?? [], 'name');
                    if (!in_array($defaultReviewer, $reviewerNames)) {
                        $reviewerNames[] = $defaultReviewer;
                    }
                    foreach ($reviewerNames as $rname): ?>
                        <option value="<?= e($rname) ?>" <?= $rname === $defaultReviewer ? 'selected' : '' ?>><?= strtoupper(e($rname)) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="sig-title">Motorpool Unit</div>
            </div>
            <div class="sig">
                <div class="sig-role">Approved <span style="color:#dc3545;">*</span></div>
                <div style="height:20px;"></div>
                <div class="sig-line"></div>
                <select class="sig-select" id="sigApprover" onchange="updateApproverTitle()">
                    <option value="">Select Approver...</option>
                    <?php
                    $approverRows = array_values(array_filter($approvers ?? [], function ($arow) {
                        return stripos((string) $arow->name, 'VILLAFUERTE') === false;
                    }));
                    $defaultApprover = '';
                    foreach ($approverRows as $arow) {
                        $n = strtoupper(preg_replace('/\s+/', ' ', trim((string) $arow->name)));
                        if (strpos($n, 'JEMAR') !== false && strpos($n, 'DEL ROSARIO') !== false) {
                            $defaultApprover = $arow->name;
                            break;
                        }
                    }
                    if ($defaultApprover === '' && $approverRows) {
                        $defaultApprover = $approverRows[0]->name;
                    }
                    foreach ($approverRows as $arow): ?>
                        <option value="<?= e($arow->name) ?>" data-role="<?= e($arow->role) ?>" <?= strcasecmp($arow->name, $defaultApprover) === 0 ? 'selected' : '' ?>><?= strtoupper(e($arow->name)) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="sig-title" id="sigApproverTitle">Admin and Finance Division</div>
            </div>
        </div>

        <!-- FOOTER WITH QR -->
        <div class="ftr" id="mainFooter" style="display:flex; justify-content:space-between; align-items:flex-end; gap:10px;">
            <div>
                <div>Department of Information and Communications Technology — Region II</div>
                <div class="ftr-tno" id="footerTno" style="font-family:'DM Mono',monospace; color:#003580;">Trip No: <?= e($tripTicketNumber) ?></div>
                <div class="page-number" id="pageNumberDisplay" style="font-size:7px; color:#666;">Page 1</div>
            </div>
            <?php if ($__qrHtml): ?>
            <div style="text-align:center; background:#fff; border:1px solid #bbb; padding:4px 6px;">
                <?= $__qrHtml ?>
                <div style="font-size:6px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#111; margin-top:3px;">Scan to Verify</div>
                <div style="font-size:5.5px; color:#555; font-family:'DM Mono',monospace;"><?= e($tripTicketNumber) ?></div>
            </div>
            <?php endif; ?>
        </div>

    </div><!-- /ticket -->

    <script>
        function calcTotals() {
            let qty = 0, amt = 0;
            document.querySelectorAll('#fuelBody tr').forEach(r => {
                qty += parseFloat(r.cells[1].querySelector('input').value) || 0; // cells[1] is qty column
                amt += parseFloat(r.cells[2].querySelector('input').value) || 0; // cells[2] is amt column
            });
            document.getElementById('fuelQtyTotal').value = qty > 0 ? qty.toFixed(2) : '';
            document.getElementById('fuelAmtTotal').value = amt > 0 ? amt.toFixed(2) : '';
            document.getElementById('fuelLoaded').value = qty > 0 ? qty.toFixed(2) : '';
            document.getElementById('fuelConsumed').value = qty > 0 ? qty.toFixed(2) : '';
            document.getElementById('distTotal').value = '<?= $totalDist > 0 ? number_format($totalDist) : '' ?>'; // Keep as is for now
        }

        function syncTripNo(v) {
            const val = v || 'e2014;';
            document.getElementById('tripnoBadge').textContent = val;
            document.getElementById('footerTno').textContent = 'Trip No: ' + val;
        }

        function updateApproverTitle() {
            const sel = document.getElementById('sigApprover');
            const titleEl = document.getElementById('sigApproverTitle');
            if (!sel || !titleEl) return;
            const opt = sel.options[sel.selectedIndex];
            const role = opt ? (opt.dataset.role || '') : '';
            titleEl.textContent = (role === 'chief_admin_finance') ? 'Admin and Finance Division' : 'OIC, Admin and Finance Division';
        }
        window.addEventListener('load', updateApproverTitle);

        function validateTicket(){
            const required = [
                document.getElementById('driver'),
                document.getElementById('sigAttestor'),
                document.getElementById('sigPrepared'),
                document.getElementById('sigReviewer'),
                document.getElementById('sigApprover')
            ].filter(Boolean);
            let firstInvalid=null, count=0;
            // clear prior
            required.forEach(el=>{el.classList.remove('is-invalid'); el.style.borderColor=''; const err=el.parentElement.querySelector('.field-error'); if(err) err.remove();});
            required.forEach(el=>{
                if(!el.value){
                    count++;
                    el.classList.add('is-invalid');
                    el.style.borderColor='#dc3545';
                    const msg=document.createElement('div');
                    msg.className='field-error';
                    msg.textContent='* Required';
                    el.parentElement.appendChild(msg);
                    if(!firstInvalid) firstInvalid=el;
                }
            });
            if(count>0){
                alert('Please complete all required fields marked with * before printing.\nMissing: '+count+' field(s).\n• Driver Assigned\n• Attested By (Guard)\n• Prepared By (Driver)\n• Reviewed By (Motorpool)\n• Approved (Admin & Finance)');
                if(firstInvalid){firstInvalid.scrollIntoView({behavior:'smooth',block:'center'}); firstInvalid.focus();}
                return false;
            }
            return true;
        }

        function resetForm() {
            if (!confirm('Clear all entered data?')) return;
            const keep = ['plate', 'model', 'fuel', 'location', 'tripno', 'dateFrom', 'dateTo', 'datePrepared'];
            document.querySelectorAll('input, textarea').forEach(el => {
                if (!keep.includes(el.id)) el.value = '';
            });
            document.querySelectorAll('.is-invalid').forEach(el=>{el.classList.remove('is-invalid'); el.style.borderColor='';});
            document.querySelectorAll('.field-error').forEach(el=>el.remove());
            calcTotals();
        }

        // Page numbering for printing
                function autoResizeTextarea(el) {
            el.style.height = 'auto';
            el.style.height = el.scrollHeight + 'px';
        }

        function resizeTripTextareas() {
            document.querySelectorAll('textarea.auto-expand').forEach(el => autoResizeTextarea(el));
        }
        window.addEventListener('DOMContentLoaded', resizeTripTextareas); // Plan #29: run before first paint of tall text
        window.addEventListener('load', function() {
            resizeTripTextareas();
            document.querySelectorAll('textarea.auto-expand').forEach(el => {
                el.addEventListener('input', function() {
                    autoResizeTextarea(this);
                });
            });
            calcTotals();
        });
        window.addEventListener('beforeprint', resizeTripTextareas);

        function markEmptyDateTimesForPrint() {
            document.querySelectorAll('input, textarea').forEach(function (el) {
                if (el.type === 'hidden' || el.type === 'checkbox' || el.type === 'radio') return;
                if (!el.value) {
                    el.classList.add('print-empty');
                    if (el.placeholder) {
                        el.dataset.printPh = el.placeholder;
                        el.placeholder = '';
                    }
                } else {
                    el.classList.remove('print-empty');
                }
            });
        }
        window.addEventListener('beforeprint', markEmptyDateTimesForPrint);
        window.addEventListener('afterprint', function () {
            document.querySelectorAll('.print-empty').forEach(function (el) {
                el.classList.remove('print-empty');
                if (el.dataset.printPh !== undefined) {
                    el.placeholder = el.dataset.printPh;
                    delete el.dataset.printPh;
                }
            });
        });

        // Handle page numbering with CSS counter (most reliable method)
        window.addEventListener('beforeprint', function() {
            // CSS @bottom-right will handle page numbering automatically
            // The .page-number span in footer is hidden during print
        });

        window.addEventListener('load', function(){
            document.querySelectorAll('#driver, .sig-select').forEach(el=>{
                el.addEventListener('change', function(){
                    this.classList.remove('is-invalid');
                    this.style.borderColor='';
                    const err=this.parentElement.querySelector('.field-error');
                    if(err) err.remove();
                });
            });
        });
    </script>
</body>

</html>




