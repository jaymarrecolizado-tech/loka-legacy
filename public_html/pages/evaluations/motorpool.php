<?php
/**
 * Monthly motorpool staff evaluation of drivers.
 * Same 4 categories as passenger evaluations. Does not write passenger rows.
 */

require_once INCLUDES_PATH . '/eval_report.php';
requireMotorpoolEvalAccess();

$pageTitle = 'Motorpool Driver Evaluation';
$periodYm = motorpoolEvalNormalizePeriod((string) (isset($_POST['period_ym']) ? post('period_ym', '') : get('period_ym', date('Y-m'))));
$drivers = motorpoolEvalDrivers();
$evaluatorId = (int) (currentUser()->id ?? 0);
$saved = motorpoolEvalMineForPeriod($evaluatorId, $periodYm);
$criteria = motorpoolEvalCriteria();
$tableReady = motorpoolEvalTableExists();

$savedCount = 0;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please try again.';
    } elseif (!$tableReady) {
        $error = 'Motorpool evaluations are not installed yet. Contact the administrator.';
    } else {
        $posted = $_POST['rating'] ?? [];
        if (!is_array($posted)) {
            $posted = [];
        }
        foreach ($drivers as $d) {
            $did = (int) $d->id;
            $row = $posted[$did] ?? [];
            if (!is_array($row)) {
                continue;
            }
            $ratings = [
                'cleanliness' => (int) ($row['cleanliness'] ?? 0),
                'behavior' => (int) ($row['behavior'] ?? 0),
                'appearance' => (int) ($row['appearance'] ?? 0),
                'safety' => (int) ($row['safety'] ?? 0),
            ];
            $filled = 0;
            foreach ($ratings as $v) {
                if ($v >= 1 && $v <= 5) {
                    $filled++;
                }
            }
            if ($filled === 0) {
                continue;
            }
            if ($filled < 4) {
                $error = 'Rate all 4 categories for each driver you submit (or leave the row blank).';
                break;
            }
            $remarks = trim((string) ($row['remarks'] ?? ''));
            if (motorpoolEvalUpsert($did, $evaluatorId, $periodYm, $ratings, $remarks)) {
                $savedCount++;
            }
        }
        if ($error === '' && $savedCount > 0) {
            auditLog('motorpool_eval_saved', 'motorpool_driver_evaluations', null, null, [
                'period_ym' => $periodYm,
                'saved' => $savedCount,
            ]);
            redirectWith(
                '/?page=evaluations&action=motorpool&period_ym=' . rawurlencode($periodYm),
                'success',
                $savedCount . ' motorpool evaluation' . ($savedCount === 1 ? '' : 's') . ' saved for ' . date('F Y', strtotime($periodYm . '-01')) . '.'
            );
        } elseif ($error === '') {
            $error = 'Fill all 4 stars for at least one driver, then save.';
        }
        $saved = motorpoolEvalMineForPeriod($evaluatorId, $periodYm);
    }
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1"><i class="bi bi-clipboard-star me-2"></i>Motorpool Driver Evaluation</h4>
            <nav aria-label="breadcrumb"><ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/?page=evaluations">Evaluations</a></li>
                <li class="breadcrumb-item active">Motorpool</li>
            </ol></nav>
            <small class="text-muted">Same 4 categories as passenger evaluations. This is 30% of Driver Rankings. One rating per driver per month (you can update it).</small>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if (canViewDriverRankings()): ?>
                <a href="<?= APP_URL ?>/?page=reports&action=driver-rankings" class="btn btn-outline-primary"><i class="bi bi-trophy me-1"></i>Driver Rankings</a>
            <?php endif; ?>
            <a href="<?= APP_URL ?>/?page=evaluations" class="btn btn-outline-secondary">Passenger evaluations</a>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if (!$tableReady): ?>
        <div class="alert alert-warning">The motorpool evaluation table is not on this database yet. Rankings will ignore this 30% until it is installed.</div>
    <?php endif; ?>

    <form method="get" class="card mb-3">
        <div class="card-body d-flex flex-wrap gap-3 align-items-end">
            <input type="hidden" name="page" value="evaluations">
            <input type="hidden" name="action" value="motorpool">
            <div>
                <label class="form-label mb-1" for="period_ym">Month</label>
                <input class="form-control" type="month" id="period_ym" name="period_ym" value="<?= e($periodYm) ?>">
            </div>
            <button type="submit" class="btn btn-outline-secondary">Load month</button>
        </div>
    </form>

    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="period_ym" value="<?= e($periodYm) ?>">
        <div class="card">
            <div class="card-header d-flex justify-content-between flex-wrap gap-2">
                <strong><?= e(date('F Y', strtotime($periodYm . '-01'))) ?></strong>
                <small class="text-muted">Leave a row blank to skip that driver. Saving overwrites your previous rating for this month only.</small>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th>Driver</th>
                            <?php foreach ($criteria as $info): ?>
                                <th style="min-width:140px;"><?= e($info['label']) ?></th>
                            <?php endforeach; ?>
                            <th>Remarks</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($drivers as $d):
                            $did = (int) $d->id;
                            $mine = $saved[$did] ?? null;
                            ?>
                            <tr>
                                <td>
                                    <strong><?= e($d->name) ?></strong>
                                    <?php if ($mine): ?>
                                        <div><small class="text-success">Saved <?= e(date('M j', strtotime((string) $mine->updated_at))) ?></small></div>
                                    <?php endif; ?>
                                </td>
                                <?php foreach (array_keys($criteria) as $key):
                                    $col = 'rating_' . $key;
                                    $cur = $mine ? (int) $mine->$col : 0;
                                    ?>
                                    <td>
                                        <select class="form-select form-select-sm" name="rating[<?= $did ?>][<?= e($key) ?>]">
                                            <option value="">—</option>
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <option value="<?= $i ?>" <?= $cur === $i ? 'selected' : '' ?>><?= $i ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </td>
                                <?php endforeach; ?>
                                <td><input class="form-control form-control-sm" name="rating[<?= $did ?>][remarks]" maxlength="2000" value="<?= e($mine->remarks ?? '') ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between flex-wrap gap-2">
                <small class="text-muted">Passenger identities are never stored here. This is a staff rating of the driver.</small>
                <button type="submit" class="btn btn-primary" <?= $tableReady ? '' : 'disabled' ?>><i class="bi bi-save me-1"></i>Save evaluations</button>
            </div>
        </div>
    </form>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
