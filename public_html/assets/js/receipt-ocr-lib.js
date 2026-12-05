/**
 * Receipt image variants (red/black bold ink) and field parsing.
 * Keep parse rules in sync with includes/gas_voucher_receipt_ocr.php.
 */
window.LokaReceiptOcr = (function () {
    'use strict';

    function joinSpacedDigits(upper) {
        return String(upper).replace(/(?:^|\s)(?:\d(?:[ \t]+)){3,}\d(?=\s|$)/g, function (m) {
            return m.replace(/\s+/g, '');
        });
    }

    function cleanReceiptToken(token) {
        token = String(token || '').toUpperCase().replace(/^[\s.:\-#]+|[\s.:\-#]+$/g, '').replace(/\s+/g, '');
        if (!token || /^\d{1,2}[\/\-]\d{1,2}/.test(token)) {
            return null;
        }
        var mapped = token.replace(/[OQD]/g, '0').replace(/[IL]/g, '1').replace(/Z/g, '2').replace(/S/g, '5').replace(/G/g, '6').replace(/B/g, '8');
        var digits = (mapped.match(/\d/g) || []).length;
        if (digits >= 4 && /^[0-9OQIDLZSGB\-\/]+$/.test(token)) {
            token = mapped;
        }
        token = token.replace(/[^A-Z0-9\-\/]/g, '');
        if (token.length < 4 || token.length > 24 || !/\d{4,}/.test(token) || /^20\d{6}$/.test(token)) {
            return null;
        }
        return token;
    }

    function parseReceiptNo(upper) {
        var label = upper.match(/(?:OFFICIAL\s+RECEIPT|\b[O0QD]R\b|\b[S5][I1L]\b|SALES\s+INVOICE|INV(?:OICE)?|RECEIPT|REF(?:ERENCE)?|TRANS(?:ACTION)?)\s*(?:NO\.?|NUMBER|#|:|N0)?\s*([A-Z0-9][A-Z0-9\-\/ ]{3,24})/);
        var n = label ? cleanReceiptToken(label[1]) : null;
        if (n) {
            return n;
        }
        var hash = upper.match(/\b(?:NO\.?|#)\s*([A-Z]{0,4}\d{4,12}[A-Z0-9\-]*)\b/);
        n = hash ? cleanReceiptToken(hash[1]) : null;
        if (n) {
            return n;
        }
        var blocks = upper.match(/\b(\d{6,16})\b/g) || [];
        var i;
        for (i = 0; i < blocks.length; i++) {
            n = cleanReceiptToken(blocks[i]);
            if (n) {
                return n;
            }
        }
        return null;
    }

    function moneyToFloat(raw) {
        var n = parseFloat(String(raw || '').replace(/[,\s]/g, ''));
        return (n >= 1 && n < 10000000) ? Math.round(n * 100) / 100 : null;
    }

    function parseAmount(upper) {
        var money = '([0-9]{1,3}(?:[,\\s][0-9]{3})+(?:[.\\s][0-9]{2})?|[0-9]+[.\\s][0-9]{2}|[0-9]{3,7})';
        var re1 = new RegExp('(?:GRAND\\s+TOTAL|AMOUNT\\s+DUE|NET\\s+AMOUNT|TOTAL\\s+AMOUNT|\\bTOTAL\\b|\\bAMOUNT\\b|\\bAMT\\.?|\\bPHP\\b|\\bP\\b)[^\\d]{0,24}' + money);
        var re2 = new RegExp('(?:PHP)[ \\t]*' + money);
        var m = upper.match(re1) || upper.match(re2);
        return m ? moneyToFloat(m[1]) : null;
    }

    function parseLiters(upper) {
        var lit = upper.match(/(\d{1,3}(?:[.,]\d{1,3})?)[ \t]*(?:L(?:ITERS?|ITRES?)?)\b/)
            || upper.match(/(?:VOL(?:UME)?|QTY|QUANTITY|LITERS?|LITRES?)[ \t]*[:#]?[ \t]*(\d{1,3}(?:[.,]\d{1,3})?)/);
        if (!lit) {
            return null;
        }
        var n = parseFloat(String(lit[1]).replace(',', '.'));
        return (n > 0 && n <= 9999) ? Math.round(n * 100) / 100 : null;
    }

    function parseDate(upper) {
        var today = new Date();
        today.setHours(0, 0, 0, 0);
        var dates = [];
        function push(y, m, d) {
            if (y < 2000 || y > 2100 || m < 1 || m > 12 || d < 1 || d > 31) {
                return;
            }
            var dt = new Date(y, m - 1, d);
            if (dt.getFullYear() !== y || dt.getMonth() !== m - 1 || dt.getDate() !== d || dt > today) {
                return;
            }
            dates.push(dt);
        }
        upper.replace(/\b(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})\b/g, function (_, y, m, d) {
            push(+y, +m, +d);
            return _;
        });
        upper.replace(/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})\b/g, function (_, a, b, y) {
            var year = +y < 100 ? +y + (+y >= 70 ? 1900 : 2000) : +y;
            a = +a;
            b = +b;
            if (a > 12 && b <= 12) {
                push(year, b, a);
            } else if (b > 12 && a <= 12) {
                push(year, a, b);
            } else {
                push(year, b, a);
                push(year, a, b);
            }
            return _;
        });
        dates.sort(function (x, y) { return Math.abs(today - x) - Math.abs(today - y); });
        if (!dates[0]) {
            return null;
        }
        var mm = String(dates[0].getMonth() + 1).padStart(2, '0');
        var dd = String(dates[0].getDate()).padStart(2, '0');
        return dates[0].getFullYear() + '-' + mm + '-' + dd;
    }

    function parseStation(upper, known) {
        var i;
        for (i = 0; i < (known || []).length; i++) {
            if (known[i] && upper.indexOf(String(known[i]).toUpperCase()) !== -1) {
                return known[i];
            }
        }
        var brands = ['PETROMAR', 'QUEENSFORTH', 'PETRON', 'SHELL', 'CALTEX', 'PHOENIX', 'SEAOIL', 'UNIOIL', 'PTT', 'JETTI', 'FLYING V', 'REPSOL'];
        for (i = 0; i < brands.length; i++) {
            if (upper.indexOf(brands[i]) !== -1) {
                return brands[i];
            }
        }
        return null;
    }

    function parse(text, knownStations) {
        var upper = joinSpacedDigits(String(text || '').toUpperCase().replace(/[ \t]+/g, ' '));
        return {
            receipt_no: parseReceiptNo(upper),
            date: parseDate(upper),
            liters: parseLiters(upper),
            amount: parseAmount(upper),
            gas_station: parseStation(upper, knownStations || [])
        };
    }

    function inkCanvas(src, mode) {
        var c = document.createElement('canvas');
        c.width = src.width;
        c.height = src.height;
        var ctx = c.getContext('2d');
        ctx.drawImage(src, 0, 0);
        var img = ctx.getImageData(0, 0, c.width, c.height);
        var d = img.data;
        var i, r, g, b, isRed, isDark, v;
        for (i = 0; i < d.length; i += 4) {
            r = d[i];
            g = d[i + 1];
            b = d[i + 2];
            isRed = r > 70 && r - Math.max(g, b) > 18;
            var isBlue = b > 70 && b - Math.max(r, g) > 18;
            isDark = (r + g + b) / 3 < 145;
            if (mode === 'red') {
                v = (isRed || (r + g + b) / 3 < 85) ? 0 : 255;
            } else {
                v = (isRed || isBlue || isDark) ? 0 : 255;
            }
            d[i] = d[i + 1] = d[i + 2] = v;
            d[i + 3] = 255;
        }
        ctx.putImageData(img, 0, 0);
        return c;
    }

    function crop(src, y0, y1) {
        var c = document.createElement('canvas');
        var top = Math.floor(src.height * y0);
        var h = Math.max(1, Math.floor(src.height * (y1 - y0)));
        c.width = src.width;
        c.height = h;
        c.getContext('2d').drawImage(src, 0, top, src.width, h, 0, 0, src.width, h);
        return c;
    }

    function thicken(src) {
        var inked = inkCanvas(src, 'all');
        var c = document.createElement('canvas');
        c.width = inked.width;
        c.height = inked.height;
        var ctx = c.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, c.width, c.height);
        ctx.globalCompositeOperation = 'multiply';
        var dx, dy;
        for (dx = -1; dx <= 1; dx++) {
            for (dy = -1; dy <= 1; dy++) {
                ctx.drawImage(inked, dx, dy);
            }
        }
        return c;
    }

    function variantsFromImage(img) {
        var w = img.naturalWidth || img.width;
        var h = img.naturalHeight || img.height;
        var scale = Math.min(2, 2000 / Math.max(w, h, 1));
        var base = document.createElement('canvas');
        base.width = Math.max(1, Math.round(w * scale));
        base.height = Math.max(1, Math.round(h * scale));
        var ctx = base.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.drawImage(img, 0, 0, base.width, base.height);
        var ink = inkCanvas(base, 'all');
        var red = inkCanvas(base, 'red');
        return [
            { canvas: ink, label: 'print' },
            { canvas: red, label: 'red numbers', digits: true, psm: '11' },
            { canvas: thicken(crop(base, 0, 0.38)), label: 'top numbers', digits: true, psm: '6' },
            { canvas: thicken(crop(base, 0.55, 1)), label: 'handwritten amount', digits: true, psm: '7' }
        ];
    }

    function mergeParse(texts, knownStations) {
        var combined = (texts || []).join('\n');
        var out = parse(combined, knownStations);
        (texts || []).forEach(function (t) {
            var p = parse(t, knownStations);
            ['receipt_no', 'date', 'liters', 'amount', 'gas_station'].forEach(function (k) {
                if (!out[k] && p[k]) {
                    out[k] = p[k];
                }
            });
        });
        return out;
    }

    return { parse: parse, variantsFromImage: variantsFromImage, mergeParse: mergeParse };
})();
