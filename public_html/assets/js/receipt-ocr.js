/**
 * Camera calibration, JPEG compression, and multi-pass OCR for gas receipts.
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
    var calibrateBtn = root.querySelector('[data-receipt-calibrate]');
    var torchBtn = root.querySelector('[data-receipt-torch]');
    var video = root.querySelector('[data-receipt-video]');
    var camWrap = root.querySelector('[data-receipt-camera-wrap]');
    var receiptNo = form.querySelector('input[name="receipt_no"]');
    var dateInput = form.querySelector('input[name="date_withdrawn"]');
    var litersInput = form.querySelector('input[name="actual_liters"]');
    var amountInput = form.querySelector('input[name="actual_amount"]');
    var receiptData = form.querySelector('input[name="receipt_data"]');
    var knownStations = [];
    var stream = null;
    var torchOn = false;
    var ocrBusy = false;
    var pendingBlob = null;
    var sending = false;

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

    function videoTrack() {
        return stream && stream.getVideoTracks ? stream.getVideoTracks()[0] : null;
    }

    function stopCamera() {
        torchOn = false;
        if (stream) {
            stream.getTracks().forEach(function (t) { t.stop(); });
            stream = null;
        }
        if (video) {
            video.srcObject = null;
        }
        [camWrap, captureBtn, closeCamBtn, calibrateBtn, torchBtn].forEach(function (el) {
            if (el) {
                el.classList.add('d-none');
            }
        });
    }

    function assignFile(file) {
        if (!file) {
            return;
        }
        pendingBlob = file;
        var attached = false;
        if (fileInput) {
            try {
                var dt = new DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
                attached = !!(fileInput.files && fileInput.files.length);
            } catch (e) { /* iOS/Safari often blocks this */ }
            fileInput.removeAttribute('required');
        }
        if (!attached && receiptData && file && file.type && file.type.indexOf('image/') === 0) {
            var reader = new FileReader();
            reader.onload = function () {
                receiptData.value = String(reader.result || '');
            };
            reader.readAsDataURL(file);
        } else if (receiptData && attached) {
            receiptData.value = '';
        }
        if (preview && file.type && file.type.indexOf('image/') === 0) {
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
            canvas.toBlob(function (blob) { resolve(blob); }, 'image/jpeg', quality);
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
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        var quality = 0.82;
        var blob = await canvasToBlob(canvas, quality);
        while (blob && blob.size > maxBytes && quality > 0.5) {
            quality -= 0.08;
            blob = await canvasToBlob(canvas, quality);
        }
        return blob ? new File([blob], 'receipt.jpg', { type: 'image/jpeg', lastModified: Date.now() }) : file;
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
        if (parsed.amount && amountInput) {
            amountInput.value = String(parsed.amount);
        }
        // Gasoline station is locked to the voucher. Never fill it from OCR.
    }

    function frameLuma() {
        if (!video || !video.videoWidth) {
            return 128;
        }
        var c = document.createElement('canvas');
        c.width = 64;
        c.height = 64;
        c.getContext('2d').drawImage(video, 0, 0, 64, 64);
        var d = c.getContext('2d').getImageData(0, 0, 64, 64).data;
        var s = 0;
        var n = 0;
        var i;
        for (i = 0; i < d.length; i += 16) {
            s += (d[i] + d[i + 1] + d[i + 2]) / 3;
            n++;
        }
        return n ? s / n : 128;
    }

    async function calibrateCamera() {
        var track = videoTrack();
        if (!track || !track.getCapabilities) {
            setStatus('Camera is on. Fill the box with the whole receipt.');
            return;
        }
        setStatus('Calibrating focus and brightness…');
        var caps = track.getCapabilities();
        var adv = {};
        if (caps.focusMode && caps.focusMode.indexOf('continuous') !== -1) {
            adv.focusMode = 'continuous';
        }
        if (caps.exposureMode && caps.exposureMode.indexOf('continuous') !== -1) {
            adv.exposureMode = 'continuous';
        }
        if (caps.whiteBalanceMode && caps.whiteBalanceMode.indexOf('continuous') !== -1) {
            adv.whiteBalanceMode = 'continuous';
        }
        if (caps.zoom && typeof caps.zoom.max === 'number') {
            adv.zoom = Math.min(caps.zoom.max, Math.max(caps.zoom.min || 1, 1.3));
        }
        try {
            await track.applyConstraints({ advanced: [adv] });
        } catch (e) { /* some phones reject mixed constraints */ }
        if (caps.exposureCompensation) {
            var ev = 0;
            var min = caps.exposureCompensation.min;
            var max = caps.exposureCompensation.max;
            var step = caps.exposureCompensation.step || 0.3;
            var i;
            for (i = 0; i < 3; i++) {
                var luma = frameLuma();
                if (luma < 95) {
                    ev = Math.min(max, ev + step * 2);
                } else if (luma > 185) {
                    ev = Math.max(min, ev - step * 2);
                } else {
                    break;
                }
                try {
                    await track.applyConstraints({ advanced: [{ exposureCompensation: ev }] });
                } catch (e2) {
                    break;
                }
                await new Promise(function (r) { setTimeout(r, 160); });
            }
        }
        if (torchBtn && caps.torch) {
            torchBtn.classList.remove('d-none');
        }
        setStatus('Camera calibrated. Fill the box with the whole receipt, then capture.');
    }

    async function runOcr(file) {
        if (!file || file.type === 'application/pdf') {
            setStatus('PDF saved. Type the receipt number, amount, date, and liters.');
            return;
        }
        if (typeof Tesseract === 'undefined' || !window.LokaReceiptOcr) {
            setStatus('Photo ready. Type the values from the receipt, then mark as used.');
            return;
        }
        if (ocrBusy) {
            return;
        }
        ocrBusy = true;
        var worker;
        try {
            var img = await loadImage(file);
            var passes = LokaReceiptOcr.variantsFromImage(img);
            worker = await Tesseract.createWorker('eng');
            var texts = [];
            var i;
            for (i = 0; i < passes.length; i++) {
                var pass = passes[i];
                setStatus('Reading ' + pass.label + ' (' + (i + 1) + '/' + passes.length + ')…');
                var params = { tessedit_pageseg_mode: pass.psm || '6' };
                if (pass.digits) {
                    params.tessedit_char_whitelist = '0123456789.,-/PHPAMTOTALphpamt ';
                } else {
                    params.tessedit_char_whitelist = '';
                }
                await worker.setParameters(params);
                var result = await worker.recognize(pass.canvas);
                texts.push((result && result.data && result.data.text) || '');
            }
            var parsed = LokaReceiptOcr.mergeParse(texts, knownStations);
            fillFields(parsed);
            var found = ['receipt_no', 'amount', 'date', 'liters'].filter(function (k) { return parsed[k]; });
            if (found.length) {
                setStatus('Check the filled values. Printed and handwritten text were read from the whole receipt.');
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
                setStatus('Photo ready (' + Math.round(file.size / 1024) + ' KB). Reading the receipt…');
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

    async function startCamera() {
        stopCamera();
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1920 },
                    height: { ideal: 1080 }
                },
                audio: false
            });
            video.srcObject = stream;
            await video.play();
            [camWrap, captureBtn, closeCamBtn, calibrateBtn].forEach(function (el) {
                if (el) {
                    el.classList.remove('d-none');
                }
            });
            await calibrateCamera();
        } catch (err) {
            setStatus('Camera is not available. Choose a photo instead.', true);
        }
    }

    if (cameraBtn && video && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
        cameraBtn.addEventListener('click', startCamera);
    } else if (cameraBtn) {
        cameraBtn.addEventListener('click', function () {
            if (fileInput) {
                fileInput.setAttribute('capture', 'environment');
                fileInput.click();
            }
        });
    }
    if (calibrateBtn) {
        calibrateBtn.addEventListener('click', function () {
            calibrateCamera();
        });
    }
    if (torchBtn) {
        torchBtn.addEventListener('click', async function () {
            var track = videoTrack();
            if (!track) {
                return;
            }
            torchOn = !torchOn;
            try {
                await track.applyConstraints({ advanced: [{ torch: torchOn }] });
            } catch (e) {
                torchOn = false;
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
    if (form && form.addEventListener) {
        form.addEventListener('submit', function (e) {
            if (sending) {
                return;
            }
            if (ocrBusy) {
                e.preventDefault();
                setStatus('Still reading the receipt. Wait a second, then mark as used.');
                return;
            }
            var hasFiles = fileInput && fileInput.files && fileInput.files.length;
            if (!hasFiles && pendingBlob && receiptData && !receiptData.value) {
                e.preventDefault();
                setStatus('Attaching the receipt photo…');
                var reader = new FileReader();
                reader.onload = function () {
                    receiptData.value = String(reader.result || '');
                    sending = true;
                    HTMLFormElement.prototype.submit.call(form);
                };
                reader.readAsDataURL(pendingBlob);
            }
        });
    }
    window.addEventListener('pagehide', stopCamera);
})();
