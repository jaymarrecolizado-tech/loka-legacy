<?php
/**
 * LOKA - Driver Rankings Report (Anonymous evaluations, GRAB-like)
 *
 * Composite ranking: 40% trips, 30% passenger evals, 30% motorpool evals.
 * Passenger and motorpool components use Bayesian shrinkage. Grouped top-10
 * chart of the three components + final score. Passenger identities never shown.
 */

require_once INCLUDES_PATH . '/eval_report.php';
requireDriverRankingsAccess();

$pageTitle = 'Driver Rankings';
$f = evalReportParseFilters(true); // defaults to current month

$data = evalReportRankings($f);
$evalRows = evalReportDriverEvalRows($f);

// Grouped chart: top 10 ranked drivers, overall + 4 categories
$chartDrivers = array_slice($data['ranked'], 0, 10);

$csvUrl = APP_URL . evalReportQueryString($f, ['action' => 'export-driver-rankings-csv']);

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1"><i class="bi bi-trophy me-2"></i>Driver Rankings</h4>
            <nav aria-label="breadcrumb"><ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/?page=reports">Reports</a></li>
                <li class="breadcrumb-item active">Driver Rankings</li>
            </ol></nav>
            <small class="text-muted"><i class="bi bi-shield-lock me-1"></i>Anonymous passengers. Score = 40% trips + 30% passenger evals + 30% motorpool evals (formula below).</small>
        </div>
        <div class="d-flex gap-3 align-items-center flex-wrap">
            <?= evalReportPdfExportHtml($f) ?>
            <?php if (!empty($data['ranked'])): ?>
                <a href="<?= e($csvUrl) ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV</a>
            <?php endif; ?>
            <?php if (canSubmitMotorpoolDriverEval()): ?>
                <a href="<?= APP_URL ?>/?page=evaluations&action=motorpool" class="btn btn-outline-warning"><i class="bi bi-clipboard-star me-1"></i>Motorpool evaluation</a>
            <?php endif; ?>
            <a href="<?= APP_URL ?>/?page=evaluations" class="btn btn-outline-primary"><i class="bi bi-star me-1"></i>Evaluations</a>
        </div>
    </div>

    <?= evalReportFilterBarHtml(
        $f,
        'reports',
        'driver-rankings',
        true,
        APP_URL . '/?page=reports&action=driver-rankings'
    ) ?>

    <?php if (!empty($chartDrivers)): ?>
    <div class="card mb-4">
        <div class="card-header"><h6 class="mb-0"><i class="bi bi-bar-chart me-2"></i>Top <?= count($chartDrivers) ?> — Score + 40/30/30 components</h6></div>
        <div class="card-body"><canvas id="rankingChart" height="110"></canvas></div>
    </div>
    <?php endif; ?>

    <?= evalReportRankTableHtml($data, $evalRows, $f) ?>

    <div class="d-flex gap-3 flex-wrap mb-4">
        <a href="<?= APP_URL ?>/?page=reports&action=driver-trip-extract&from=<?= e($f['from']) ?>&to=<?= e($f['to']) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-table me-1"></i>Driver Trip Extract
        </a>
    </div>
</div>

<?php if (!empty($chartDrivers)): ?>
<?php
$chartData = array_map(static fn($r): array => [
    'name' => $r->driver_name,
    'rank_score' => $r->rank_score !== null ? round((float) $r->rank_score, 2) : null,
    'trip_score' => $r->trip_score !== null ? round((float) $r->trip_score, 2) : null,
    'passenger_score' => $r->passenger_score !== null ? round((float) $r->passenger_score, 2) : null,
    'motorpool_score' => $r->motorpool_score !== null ? round((float) $r->motorpool_score, 2) : null,
], $chartDrivers);
?>
<script>
document.addEventListener('DOMContentLoaded', function(){
    const rows = <?= json_encode($chartData) ?>;
    const labels = rows.map(r => r.name);
    const ds = (label, key, color) => ({
        label: label,
        data: rows.map(r => r[key]),
        backgroundColor: color,
        borderWidth: 1
    });
    new Chart(document.getElementById('rankingChart'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                ds('Score', 'rank_score', 'rgba(13,110,253,0.90)'),
                ds('Trips 40%', 'trip_score', 'rgba(25,135,84,0.75)'),
                ds('Passenger 30%', 'passenger_score', 'rgba(255,193,7,0.80)'),
                ds('Motorpool 30%', 'motorpool_score', 'rgba(111,66,193,0.75)')
            ]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true, max: 5, ticks: { stepSize: 0.5 } } },
            plugins: { legend: { position: 'top' } }
        }
    });
});
</script>
<?php endif; ?>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
