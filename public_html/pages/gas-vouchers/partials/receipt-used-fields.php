<?php
/** @var object $voucher */
$stations = function_exists('getActiveGasStations') ? getActiveGasStations() : [];
$currentStation = (string) ($voucher->gas_station ?? '');
if ($currentStation !== '' && !in_array($currentStation, $stations, true)) {
    $stations[] = $currentStation;
}
$sm = !empty($compact) ? ' form-control-sm' : '';
$labelClass = !empty($compact) ? 'form-label small' : 'form-label';
$btnSm = !empty($compact) ? ' btn-sm' : '';
$editingUsed = !empty($editingUsed);
$hideStation = !empty($hideStation);
$hasReceipt = !empty($voucher->receipt_path);
$receiptRequired = !$editingUsed || !$hasReceipt;
?>
<div class="js-receipt-ocr" data-max-bytes="1500000" data-stations="<?= e(json_encode(array_values($stations))) ?>">
<p class="small text-muted">Open the camera and wait for calibration, then fill the frame with the whole receipt. The app scans printed and handwritten text wherever it appears (station layouts differ). Check every filled value before saving.</p>
<div class="mb-3">
    <label class="<?= e($labelClass) ?>">Receipt photo<?= $receiptRequired ? ' <span class="text-danger">*</span>' : '' ?></label>
    <?php if ($hasReceipt): ?>
    <div class="small mb-2">
        <a target="_blank" href="<?= APP_URL ?>/?page=file-view&file=<?= e(urlencode((string) $voucher->receipt_path)) ?>">Current receipt</a>
        <?= $editingUsed ? ' — leave empty to keep it, or capture a new photo to replace it.' : '' ?>
    </div>
    <?php endif; ?>
    <div class="d-flex flex-wrap gap-2 mb-2">
        <button type="button" class="btn btn-outline-primary<?= e($btnSm) ?>" data-receipt-camera>
            <i class="bi bi-camera me-1"></i>Use camera
        </button>
        <button type="button" class="btn btn-outline-secondary d-none<?= e($btnSm) ?>" data-receipt-calibrate>
            <i class="bi bi-sliders me-1"></i>Calibrate
        </button>
        <button type="button" class="btn btn-outline-warning d-none<?= e($btnSm) ?>" data-receipt-torch>
            <i class="bi bi-lightbulb me-1"></i>Light
        </button>
        <button type="button" class="btn btn-success d-none<?= e($btnSm) ?>" data-receipt-capture>
            <i class="bi bi-record-circle me-1"></i>Capture
        </button>
        <button type="button" class="btn btn-outline-secondary d-none<?= e($btnSm) ?>" data-receipt-camera-close>Close camera</button>
    </div>
    <div class="d-none mb-2 bg-dark rounded overflow-hidden position-relative" data-receipt-camera-wrap>
        <video data-receipt-video class="w-100" playsinline autoplay muted style="max-height: 20rem; object-fit: cover;"></video>
        <div style="position:absolute;inset:6%;border:2px dashed rgba(255,255,255,.9);border-radius:8px;pointer-events:none;"></div>
        <div class="position-absolute bottom-0 start-0 end-0 text-center text-white small pb-1" style="text-shadow:0 1px 2px #000;pointer-events:none;">Fill the box with the whole receipt. Printed and handwritten details are read from anywhere on it.</div>
    </div>
    <img data-receipt-preview alt="Receipt preview" class="img-fluid rounded border mb-2 d-none" style="max-height: 12rem;">
    <input type="file" name="receipt" class="form-control<?= e($sm) ?>"<?= $receiptRequired ? ' required' : '' ?>
           accept="image/jpeg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf">
    <div class="small text-muted mt-1" data-receipt-status></div>
</div>
<label class="<?= e($labelClass) ?>">Receipt number <span class="text-danger">*</span></label>
<input type="text" name="receipt_no" class="form-control<?= e($sm) ?> mb-3" required maxlength="80"
       placeholder="Official receipt / invoice number" autocomplete="off"
       value="<?= e((string) ($voucher->receipt_no ?? '')) ?>">
<label class="<?= e($labelClass) ?>">Date used <span class="text-danger">*</span></label>
<input type="date" name="date_withdrawn" class="form-control<?= e($sm) ?> mb-3" required
       max="<?= e(date('Y-m-d')) ?>"
       value="<?= e((string) ($voucher->date_withdrawn ?: date('Y-m-d'))) ?>">
<label class="<?= e($labelClass) ?>">Actual liters <span class="text-danger">*</span></label>
<input type="number" name="actual_liters" class="form-control<?= e($sm) ?> mb-3" required
       step="0.01" min="0.01" max="9999" placeholder="From the receipt"
       value="<?= e($voucher->actual_liters !== null && $voucher->actual_liters !== '' ? (string) $voucher->actual_liters : '') ?>">
<label class="<?= e($labelClass) ?>">Actual amount (PHP) <span class="text-danger">*</span></label>
<input type="number" name="actual_amount" class="form-control<?= e($sm) ?> mb-3" required
       step="0.01" min="0.01" max="9999999" placeholder="Handwritten or printed total"
       value="<?= e($voucher->actual_amount !== null && $voucher->actual_amount !== '' ? (string) $voucher->actual_amount : '') ?>">
<?php if (!$hideStation): ?>
<label class="<?= e($labelClass) ?>">Gasoline station<?= $currentStation === '' ? ' <span class="text-danger">*</span>' : '' ?></label>
<?php if ($currentStation !== ''): ?>
<input type="text" class="form-control<?= e($sm) ?> mb-3" value="<?= e($currentStation) ?>"
       disabled readonly tabindex="-1" aria-disabled="true">
<input type="hidden" name="gas_station" value="<?= e($currentStation) ?>">
<?php else: ?>
<select name="gas_station" class="form-select<?= e($sm) ?> mb-3" required>
    <option value="">Select station</option>
    <?php foreach ($stations as $st): ?>
    <option value="<?= e($st) ?>"><?= e($st) ?></option>
    <?php endforeach; ?>
</select>
<?php endif; ?>
<?php endif; ?>
<input type="hidden" name="receipt_data" value="">
</div>
