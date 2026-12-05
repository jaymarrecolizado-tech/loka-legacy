<?php
/** @var object $voucher */
$stations = function_exists('getActiveGasStations') ? getActiveGasStations() : [];
$currentStation = (string) ($voucher->gas_station ?? '');
if ($currentStation !== '' && !in_array($currentStation, $stations, true)) {
    $stations[] = $currentStation;
}
$sm = !empty($compact) ? ' form-control-sm' : '';
$labelClass = !empty($compact) ? 'form-label small' : 'form-label';
?>
<div class="js-receipt-ocr" data-max-bytes="1500000" data-stations="<?= e(json_encode(array_values($stations))) ?>">
<p class="small text-muted">Take or upload the returned receipt. The app compresses the photo and reads the receipt number, date, liters, and station. Check the values before saving.</p>
<div class="mb-3">
    <label class="<?= e($labelClass) ?>">Receipt photo <span class="text-danger">*</span></label>
    <div class="d-flex flex-wrap gap-2 mb-2">
        <button type="button" class="btn btn-outline-primary<?= !empty($compact) ? ' btn-sm' : '' ?>" data-receipt-camera>
            <i class="bi bi-camera me-1"></i>Use camera
        </button>
        <button type="button" class="btn btn-success d-none<?= !empty($compact) ? ' btn-sm' : '' ?>" data-receipt-capture>
            <i class="bi bi-record-circle me-1"></i>Capture
        </button>
        <button type="button" class="btn btn-outline-secondary d-none<?= !empty($compact) ? ' btn-sm' : '' ?>" data-receipt-camera-close>Close camera</button>
    </div>
    <div class="d-none mb-2 bg-dark rounded overflow-hidden" data-receipt-camera-wrap>
        <video data-receipt-video class="w-100" playsinline autoplay muted style="max-height: 16rem; object-fit: cover;"></video>
    </div>
    <img data-receipt-preview alt="Receipt preview" class="img-fluid rounded border mb-2 d-none" style="max-height: 12rem;">
    <input type="file" name="receipt" class="form-control<?= e($sm) ?>" required
           accept="image/jpeg,image/png,image/webp,application/pdf,.jpg,.jpeg,.png,.webp,.pdf">
    <div class="small text-muted mt-1" data-receipt-status></div>
</div>
<label class="<?= e($labelClass) ?>">Receipt number <span class="text-danger">*</span></label>
<input type="text" name="receipt_no" class="form-control<?= e($sm) ?> mb-3" required maxlength="80"
       placeholder="Official receipt / invoice number" autocomplete="off">
<label class="<?= e($labelClass) ?>">Date used <span class="text-danger">*</span></label>
<input type="date" name="date_withdrawn" class="form-control<?= e($sm) ?> mb-3" required
       max="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d')) ?>">
<label class="<?= e($labelClass) ?>">Actual liters <span class="text-danger">*</span></label>
<input type="number" name="actual_liters" class="form-control<?= e($sm) ?> mb-3" required
       step="0.01" min="0.01" max="9999" placeholder="From the receipt">
<label class="<?= e($labelClass) ?>">Gasoline station <span class="text-danger">*</span></label>
<input type="text" name="gas_station" class="form-control<?= e($sm) ?> mb-3" required maxlength="150"
       list="receipt-station-list" value="<?= e($currentStation) ?>" placeholder="Station on the receipt">
<datalist id="receipt-station-list">
    <?php foreach ($stations as $st): ?>
    <option value="<?= e($st) ?>"></option>
    <?php endforeach; ?>
</datalist>
</div>
