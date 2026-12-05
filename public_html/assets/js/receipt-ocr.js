/**
 * Camera, JPEG compression, and Tesseract OCR for gas-voucher receipts.
 * Field parsing stays in sync with includes/gas_voucher_receipt_ocr.php.
 */
(function () {
    'use strict';

    var MAX_EDGE = 1600;
    var MAX_BYTES = 1500000;
    var root = document.querySelector('.js-receipt-ocr');
    if (!root) {
        return;
    }
    var form = root.closest('form') || root;

    var fileInput = form.querySelector('input[name="receipt"]');
    var preview = root.querySelector('[data-receipt-preview]');
    var statusEl = root.querySelector('[data-receipt-status]');
    var cameraBtn = root.querySelector('[data-receipt-camera]');
    var captureBtn = root.querySelector('[data-receipt-capture]');
    var closeCamBtn = root.querySelector('[data-receipt-camera-close]');
    var video = root.querySelector('[data-receipt-video]');
    var camWrap = root.querySelector('[data-receipt-camera-wrap]');
    var receiptNo = form.querySelector('input[name="receipt_no"]');
    var dateInput = form.querySelector('input[name="date_withdrawn"]');
    var litersInput = form.querySelector('input[name="actual_liters"]');
    var stationInput = form.querySelector('input[name="gas_station"]');
    var knownStations = [];
    var stream = null;
    var ocrBusy = false;

    try {
        knownStations = JSON.parse(root.getAttribute('data-stations') || '[]');
    } catch (e) {
        knownStations = [];
    }
    var maxBytes = parseInt(root.getAttribute('data-max-bytes') || String(MAX_BYTES), 10) || MAX_BYTES;

    function setStatus(msg, isError) {
        if (!statusEl) {
            return;
        }
        statusEl.textContent = msg || '';
        statusEl.classList.toggle('text-danger', !!isError);
        statusEl.classList.toggle('text-muted', !isError);
    }

    function stopCamera() {
        if (stream) {
            stream.getTracks().forEach(function (t) { t.stop(); });
            stream = null;
        }
        if (video) {
            video.srcObject = null;
        }
        if (camWrap) {
            camWrap.classList.add('d-none');
        }
        if (captureBtn) {
            captureBtn.classList.add('d-none');
        }
        if (closeCamBtn) {
            closeCamBtn.classList.add('d-none');
        }
    }

    function assignFile(file) {
        if (!fileInput || !file) {
            return;
        }
        try {
            var dt = new DataTransfer();
            dt.items.add(file);
            fileInput.files = dt.files;
        } catch (e) {
            // File input stays as the user-picked file.
        }
        fileInput.removeAttribute('required');
        if (preview) {
            preview.src = URL.createObjectURL(file);
            preview.classList.remove('d-none');
        }
    }

    function loadImage(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () {
                URL.revokeObjectURL(url);
                resolve(img);
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('Could not read the image.'));
            };
            img.src = url;
        });
    }

    function canvasToBlob(canvas, quality) {
        return new Promise(function (resolve) {
            canvas.toBlob(function (blob) {
                resolve(blob);
            }, 'image/jpeg', quality);
        });
    }

    async function compressImage(file) {
        if (!file || !file.type || file.type === 'application/pdf') {
            return file;
        }
        var img = await loadImage(file);
        var w = img.naturalWidth || img.width;
        var h = img.naturalHeight || img.height;
        var scale = Math.min(1, MAX_EDGE / Math.max(w, h));
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(w * scale));
        canvas.height = Math.max(1, Math.round(h * scale));
        var ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        var quality = 0.82;
        var blob = await canvasToBlob(canvas, quality);
        while (blob && blob.size > maxBytes && quality > 0.5) {
            quality -= 0.08;
            blob = await canvasToBlob(canvas, quality);
        }
        if (!blob) {
            return file;
        }
        return new File([blob], 'receipt.jpg', { type: 'image/jpeg', lastModified: Date.now() });
    }

    function parseReceipt(text) {
        var upper = String(text || '').toUpperCase().replace(/[ \t]+/g, ' ');
        var out = { receipt_no: null, date: null, liters: null, gas_station: null };
        var no = upper.match(/(?:OFFICIAL\s+RECEIPT|OR|S\.?I\.?|SALES\s+INVOICE|INV(?:OICE)?|RECEIPT|REF(?:ERENCE)?|TRANS(?:ACTION)?)\s*(?:NO\.?|NUMBER|#|:)?\s*([A-Z0-9][A-Z0-9\-\/]{2,24})/);
        if (no) {
            out.receipt_no = no[1].replace(/[ .:-]+$/, '');
        }
        var lit = upper.match(/(\d{1,3}(?:[.,]\d{1,3})?)[ \t]*(?:L(?:ITERS?|ITRES?)?)\b/)
            || upper.match(/(?:VOL(?:UME)?|QTY|QUANTITY|LITERS?|LITRES?)[ \t]*[:#]?[ \t]*(\d{1,3}(?:[.,]\d{1,3})?)/);
        if (lit) {
            var n = parseFloat(String(lit[1]).replace(',', '.'));
            if (n > 0 && n <= 9999) {
                out.liters = Math.round(n * 100) / 100;
            }
        }
        var today = new Date();
        today.setHours(0, 0, 0, 0);
        var dates = [];
        function pushDate(y, m, d) {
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
            pushDate(+y, +m, +d);
            return _;
        });
        upper.replace(/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})\b/g, function (_, a, b, y) {
            var year = +y;
            if (year < 100) {
                year += year >= 70 ? 1900 : 2000;
            }
            a = +a;
            b = +b;
            if (a > 12 && b <= 12) {
                pushDate(year, b, a);
            } else if (b > 12 && a <= 12) {
                pushDate(year, a, b);
            } else {
                pushDate(year, b, a);
                pushDate(year, a, b);
            }
            return _;
        });
        dates.sort(function (x, y) { return Math.abs(today - x) - Math.abs(today - y); });
        if (dates[0]) {
            var mm = String(dates[0].getMonth() + 1).padStart(2, '0');
            var dd = String(dates[0].getDate()).padStart(2, '0');
            out.date = dates[0].getFullYear() + '-' + mm + '-' + dd;
        }
        var i;
        for (i = 0; i < knownStations.length; i++) {
            if (knownStations[i] && upper.indexOf(String(knownStations[i]).toUpperCase()) !== -1) {
                out.gas_station = knownStations[i];
                break;
            }
        }
        if (!out.gas_station) {
            var brands = ['PETROMAR', 'QUEENSFORTH', 'PETRON', 'SHELL', 'CALTEX', 'PHOENIX', 'SEAOIL', 'UNIOIL', 'PTT', 'JETTI', 'FLYING V', 'REPSOL'];
            for (i = 0; i < brands.length; i++) {
                if (upper.indexOf(brands[i]) !== -1) {
                    out.gas_station = brands[i];
                    break;
                }
            }
        }
        return out;
    }

    function fillFields(parsed) {
        if (parsed.receipt_no && receiptNo) {
            receiptNo.value = parsed.receipt_no;
        }
        if (parsed.date && dateInput) {
            dateInput.value = parsed.date;
        }
        if (parsed.liters && litersInput) {
            litersInput.value = String(parsed.liters);
        }
        if (parsed.gas_station && stationInput) {
            stationInput.value = parsed.gas_station;
        }
    }

    async function runOcr(file) {
        if (!file || file.type === 'application/pdf') {
            setStatus('PDF saved. Type the receipt number, date, liters, and station.');
            return;
        }
        if (typeof Tesseract === 'undefined' || typeof Tesseract.createWorker !== 'function') {
            setStatus('Photo ready. Type the values from the receipt, then mark as used.');
            return;
        }
        if (ocrBusy) {
            return;
        }
        ocrBusy = true;
        setStatus('Reading the receipt…');
        var worker;
        try {
            worker = await Tesseract.createWorker('eng');
            var result = await worker.recognize(file);
            var parsed = parseReceipt((result && result.data && result.data.text) || '');
            fillFields(parsed);
            var found = ['receipt_no', 'date', 'liters', 'gas_station'].filter(function (k) { return parsed[k]; });
            if (found.length) {
                setStatus('Check the filled values against the receipt, then mark as used.');
            } else {
                setStatus('Could not read the numbers. Type them from the receipt.');
            }
        } catch (err) {
            setStatus('Could not read the receipt. Type the values, then mark as used.');
        } finally {
            ocrBusy = false;
            if (worker) {
                try { await worker.terminate(); } catch (e) { /* ignore */ }
            }
        }
    }

    async function handleFile(file) {
        if (!file) {
            return;
        }
        try {
            if (file.type && file.type.indexOf('image/') === 0) {
                setStatus('Compressing photo…');
                file = await compressImage(file);
                var kb = Math.round(file.size / 1024);
                setStatus('Photo ready (' + kb + ' KB). Reading the receipt…');
            }
            assignFile(file);
            await runOcr(file);
        } catch (err) {
            assignFile(file);
            setStatus('Photo attached. Type the values from the receipt.');
        }
    }

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            handleFile(fileInput.files && fileInput.files[0]);
        });
    }

    if (cameraBtn && video && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
        cameraBtn.addEventListener('click', async function () {
            stopCamera();
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                    audio: false
                });
                video.srcObject = stream;
                await video.play();
                if (camWrap) {
                    camWrap.classList.remove('d-none');
                }
                if (captureBtn) {
                    captureBtn.classList.remove('d-none');
                }
                if (closeCamBtn) {
                    closeCamBtn.classList.remove('d-none');
                }
                setStatus('Point the camera at the receipt, then capture.');
            } catch (err) {
                setStatus('Camera is not available. Choose a photo instead.', true);
            }
        });
    } else if (cameraBtn) {
        cameraBtn.addEventListener('click', function () {
            if (fileInput) {
                fileInput.setAttribute('capture', 'environment');
                fileInput.click();
            }
        });
    }

    if (captureBtn && video) {
        captureBtn.addEventListener('click', async function () {
            var canvas = document.createElement('canvas');
            canvas.width = video.videoWidth || 1280;
            canvas.height = video.videoHeight || 720;
            canvas.getContext('2d').drawImage(video, 0, 0);
            stopCamera();
            var blob = await canvasToBlob(canvas, 0.85);
            if (!blob) {
                setStatus('Could not capture. Choose a photo instead.', true);
                return;
            }
            handleFile(new File([blob], 'receipt.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
        });
    }
    if (closeCamBtn) {
        closeCamBtn.addEventListener('click', function () {
            stopCamera();
            setStatus('');
        });
    }
    window.addEventListener('pagehide', stopCamera);
})();
