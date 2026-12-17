<?php
/**
 * Motorpool head rates each driver (same 4 passenger categories).
 * One rating per driver per month; saving overwrites this month only.
 */

require_once INCLUDES_PATH . '/eval_report.php';
requireMotorpoolEvalAccess();

$pageTitle = 'Rate Drivers';
$periodYm = motorpoolEvalNormalizePeriod((string) (isset($_POST['period_ym']) ? post('period_ym', '') : get('period_ym', date('Y-m'))));
$drivers = motorpoolEvalDrivers($periodYm);
$evaluatorId = (int) (currentUser()->id ?? 0);
$saved = motorpoolEvalMineForPeriod($evaluatorId, $periodYm);
$criteria = motorpoolEvalCriteria();
$tableReady = motorpoolEvalTableExists();
$periodLabel = date('F Y', strtotime($periodYm . '-01'));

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
                $error = 'Rate all 4 categories for each driver you submit (or leave the card blank).';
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
                $savedCount . ' driver' . ($savedCount === 1 ? '' : 's') . ' rated for ' . $periodLabel . '.'
            );
        } elseif ($error === '') {
            $error = 'Tap stars on at least one driver (all 4 categories), then save.';
        }
        $saved = motorpoolEvalMineForPeriod($evaluatorId, $periodYm);
    }
}

$ratedN = count($saved);
$driverN = count($drivers);

require_once INCLUDES_PATH . '/header.php';
?>

<style>
.mp-star { display:flex; gap:4px; font-size:1.55rem; cursor:pointer; line-height:1; }
.mp-star i { transition: transform .1s; }
.mp-star i:hover { transform: scale(1.15); }
.mp-savebar { position: sticky; bottom: 0; z-index: 4; }
</style>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-1"><i class="bi bi-clipboard-star me-2"></i>Rate Drivers</h4>
            <nav aria-label="breadcrumb"><ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Dashboard</a></li>
                <li class="breadcrumb-item active">Motorpool evaluation</li>
            </ol></nav>
            <p class="text-muted mb-0 mt-2">Same 4 categories as passenger evaluations. This is <strong>30% of Driver Rankings</strong>. Drivers are listed in <strong>ranking order for <?= e($periodLabel) ?></strong>. You can come back and change a score this month.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if (canViewDriverRankings()): ?>
                <a href="<?= APP_URL ?>/?page=reports&action=driver-rankings" class="btn btn-outline-primary"><i class="bi bi-trophy me-1"></i>Rankings</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if (!$tableReady): ?>
        <div class="alert alert-warning">The rating table is not installed on this database yet.</div>
    <?php endif; ?>

    <form method="get" class="card mb-3">
        <div class="card-body d-flex flex-wrap gap-3 align-items-end">
            <input type="hidden" name="page" value="evaluations">
            <input type="hidden" name="action" value="motorpool">
            <div>
                <label class="form-label mb-1" for="period_ym">Month</label>
                <input class="form-control" type="month" id="period_ym" name="period_ym" value="<?= e($periodYm) ?>">
            </div>
            <button type="submit" class="btn btn-outline-secondary">Show month</button>
            <div class="ms-md-auto text-muted small"><?= (int) $ratedN ?> of <?= (int) $driverN ?> drivers rated</div>
        </div>
    </form>

    <form method="post" id="mpEvalForm">
        <?= csrfField() ?>
        <input type="hidden" name="period_ym" value="<?= e($periodYm) ?>">

        <?php if ($drivers === []): ?>
            <div class="alert alert-info mb-0">No active drivers to rate.</div>
        <?php endif; ?>

        <?php foreach ($drivers as $d):
            $did = (int) $d->id;
            $mine = $saved[$did] ?? null;
            ?>
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="d-flex align-items-center gap-2 flex-wrap">
                        <?php
                        $rank = isset($d->rank) ? (int) $d->rank : 0;
                        if ($rank === 1): ?>
                            <span class="badge bg-warning text-dark"><i class="bi bi-trophy-fill me-1"></i>1</span>
                        <?php elseif ($rank === 2): ?>
                            <span class="badge bg-secondary">2</span>
                        <?php elseif ($rank === 3): ?>
                            <span class="badge text-white" style="background:#cd7f32;">3</span>
                        <?php elseif ($rank > 0): ?>
                            <span class="badge bg-light text-dark">#<?= $rank ?></span>
                        <?php else: ?>
                            <span class="badge bg-light text-muted">Unranked</span>
                        <?php endif; ?>
                        <strong><?= e($d->name) ?></strong>
                    </span>
                    <?php if ($mine): ?>
                        <span class="badge bg-success">Saved <?= e(date('M j, Y g:i A', strtotime((string) $mine->updated_at))) ?> · <?= e(number_format((float) $mine->overall, 2)) ?> / 5</span>
                    <?php else: ?>
                        <span class="badge bg-light text-dark">Not rated yet</span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php foreach ($criteria as $key => $info):
                        $col = 'rating_' . $key;
                        $cur = $mine ? (int) $mine->$col : 0;
                        ?>
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                            <div style="min-width:220px;flex:1;">
                                <div class="fw-semibold"><?= e($info['label']) ?></div>
                                <small class="text-muted"><?= e($info['hint']) ?></small>
                            </div>
                            <div class="mp-star" data-driver="<?= $did ?>" data-criterion="<?= e($key) ?>" data-value="<?= $cur ?>">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="bi <?= $i <= $cur ? 'bi-star-fill text-warning' : 'bi-star' ?>" data-value="<?= $i ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <input type="hidden" name="rating[<?= $did ?>][<?= e($key) ?>]" id="r-<?= $did ?>-<?= e($key) ?>" value="<?= $cur > 0 ? $cur : '' ?>">
                        </div>
                    <?php endforeach; ?>
                    <label class="form-label small fw-semibold mb-1">Remarks <span class="text-muted">(optional)</span></label>
                    <textarea class="form-control" name="rating[<?= $did ?>][remarks]" rows="2" maxlength="2000"><?= e($mine->remarks ?? '') ?></textarea>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="mp-savebar bg-white border-top py-3 mt-2">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <small class="text-muted">Leave a driver untouched to skip them. Saving overwrites only your <?= e($periodLabel) ?> ratings.</small>
                <button type="submit" class="btn btn-primary btn-lg" <?= $tableReady && $drivers !== [] ? '' : 'disabled' ?>>
                    <i class="bi bi-save me-1"></i>Save ratings
                </button>
            </div>
        </div>
    </form>
</div>

<script>
document.querySelectorAll('.mp-star').forEach(function(group){
    const hid = document.getElementById('r-' + group.dataset.driver + '-' + group.dataset.criterion);
    const stars = group.querySelectorAll('i');
    let current = parseInt(group.dataset.value || '0', 10) || 0;
    function paint(val){
        stars.forEach(function(s, i){
            if (i < val) { s.className = 'bi bi-star-fill text-warning'; }
            else { s.className = 'bi bi-star'; }
        });
    }
    stars.forEach(function(s){
        s.addEventListener('click', function(){
            current = parseInt(s.dataset.value, 10);
            hid.value = current;
            paint(current);
        });
        s.addEventListener('mouseenter', function(){ paint(parseInt(s.dataset.value, 10)); });
    });
    group.addEventListener('mouseleave', function(){ paint(current); });
});
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
