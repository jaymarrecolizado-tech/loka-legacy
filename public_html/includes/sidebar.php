<!-- Sidebar -->
<nav class="sidebar" id="sidebar">
    <div class="sidebar-content">
        <ul class="nav flex-column">
            <?php
            if (!function_exists('ssoEnabled')) {
                @require_once CONFIG_PATH . '/sso.php';
            }
            if (function_exists('ssoEnabled') && ssoEnabled() && defined('SSO_BASE_URL') && SSO_BASE_URL !== ''):
            ?>
            <li class="nav-item">
                <a class="nav-link" href="<?= e(rtrim(SSO_BASE_URL, '/') . '/') ?>">
                    <i class="bi bi-grid-3x3-gap"></i>
                    <span>All applications</span>
                </a>
            </li>
            <?php endif; ?>
            <!-- Dashboard -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('dashboard') ?>" href="<?= APP_URL ?>/?page=dashboard">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            
            <!-- Requests -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('requests') ?>" href="<?= APP_URL ?>/?page=requests">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Requests</span>
                </a>
            </li>

            <?php if (isDriver()): ?>
            <!-- My Trips (tagged drivers) -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('my-trips') ?>" href="<?= APP_URL ?>/?page=my-trips">
                    <i class="bi bi-truck"></i>
                    <span>My Trips</span>
                </a>
            </li>

            <?php
            // Plan #41 — show Trip Tracking to tagged drivers whenever the
            // experimental flag is ON. The page itself explains "nothing to
            // track" until guard Dispatch opens the window.
            if (function_exists('gpsTrackingEnabled') && gpsTrackingEnabled()): ?>
                <li class="nav-item">
                    <a class="nav-link <?= activeMenu('gps-tracking') ?>" href="<?= APP_URL ?>/?page=gps-tracking">
                        <i class="bi bi-geo-alt-fill"></i>
                        <span>Trip Tracking</span>
                    </a>
                </li>
            <?php endif; ?>
            <?php endif; ?>

            <!-- Completed Trips -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('completed-trips') ?>" href="<?= APP_URL ?>/?page=completed-trips">
                    <i class="bi bi-check-all"></i>
                    <span>Completed Trips</span>
                </a>
            </li>

            <!-- OB Pass Slips (Official Business) -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('ob-requests') ?>" href="<?= APP_URL ?>/?page=ob-requests">
                    <i class="bi bi-file-earmark-ruled"></i>
                    <span>OB Pass Slips</span>
                    <?php if (canAccessGuardDashboard()):
                        $pendingObStamps = badgeCountObGuardStamps(); ?>
                    <?php if ($pendingObStamps > 0): ?>
                    <?= sidebarBadgeHtml($pendingObStamps) ?>
                    <?php endif; ?>
                    <?php endif; ?>
                    <?php $pendingObApprovals = badgeCountObApprovals(); // Plan #37 — supervisor/motorpool approvals ?>
                    <?php if ($pendingObApprovals > 0): ?>
                    <?= sidebarBadgeHtml($pendingObApprovals) ?>
                    <?php endif; ?>
                </a>
            </li>

            <?php if (function_exists('canAccessGasVouchers') && canAccessGasVouchers()): ?>
            <!-- Gas Vouchers -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('gas-vouchers') ?>" href="<?= APP_URL ?>/?page=gas-vouchers">
                    <i class="bi bi-fuel-pump"></i>
                    <span>Gas Vouchers</span>
                    <?php $pendingVouchers = badgeCountPendingGasVouchers(); ?>
                    <?php if ($pendingVouchers > 0): ?>
                    <?= sidebarBadgeHtml($pendingVouchers) ?>
                    <?php endif; ?>
                </a>
            </li>
            <?php endif; ?>

            <!-- Schedule Calendar (All Users) -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('schedule') ?>" href="<?= APP_URL ?>/?page=schedule&action=calendar">
                    <i class="bi bi-calendar3"></i>
                    <span>Availability</span>
                </a>
            </li>
            
            <?php if (canAccessMyTripTickets()): ?>
            <!-- My Trip Tickets (approver+ or tagged driver) -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('my-trip-tickets') ?>" href="<?= APP_URL ?>/?page=my-trip-tickets">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>My Trip Tickets</span>
                    <?php
                    $pendingTicketsCount = db()->fetchColumn(
                        "SELECT COUNT(*) FROM trip_tickets WHERE status = 'submitted' AND deleted_at IS NULL"
                    );
                    if ($pendingTicketsCount > 0):
                    ?>
                    <span class="badge bg-warning ms-auto"><?= $pendingTicketsCount ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (canAccessGuardDashboard()): ?>
            <!-- Guard Dashboard -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('guard') ?>" href="<?= APP_URL ?>/?page=guard">
                    <i class="bi bi-shield-check"></i>
                    <span>Guard Dashboard</span>
                    <?php $pendingGuardOps = badgeCountGuardOps(); ?>
                    <?php if ($pendingGuardOps > 0): ?>
                    <?= sidebarBadgeHtml($pendingGuardOps) ?>
                    <?php endif; ?>
                </a>
            </li>
            <?php endif; ?>

            <?php if (canAccessLiveBoard()): ?>
            <!-- Live Trip Board -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('live-board') ?>" href="<?= APP_URL ?>/?page=live-board">
                    <i class="bi bi-display"></i>
                    <span>Live Trip Board</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (isMotorpool() || isAdmin()): ?>
            <!-- Review Trip Tickets -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('trip-tickets') ?>" href="<?= APP_URL ?>/?page=trip-tickets">
                    <i class="bi bi-clipboard-check"></i>
                    <span>Review Trip Tickets</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (isApprover()): ?>
            <!-- Approvals -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('approvals') ?>" href="<?= APP_URL ?>/?page=approvals">
                    <i class="bi bi-check-circle"></i>
                    <span>Approvals</span>
                    <?php
                    $pendingCount = 0;
                    if (isMotorpool()) {
                        $pendingCount = db()->count('requests', "status = 'pending_motorpool'");
                    } else {
                        $pendingCount = db()->count('requests', "status = 'pending' AND department_id = ?", [currentUser()->department_id]);
                    }
                    if ($pendingCount > 0):
                    ?>
                    <span class="badge bg-warning ms-auto"><?= $pendingCount ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <?php endif; ?>
            
            <li class="nav-header">Fleet Management</li>
            
            <?php if (isApprover()): ?>
            <!-- Vehicles -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('vehicles') ?>" href="<?= APP_URL ?>/?page=vehicles">
                    <i class="bi bi-car-front"></i>
                    <span>Vehicles</span>
                </a>
            </li>
            
            <!-- Drivers -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('drivers') ?>" href="<?= APP_URL ?>/?page=drivers">
                    <i class="bi bi-person-badge"></i>
                    <span>Drivers</span>
                </a>
            </li>

            <?php if (isAdmin() || isMotorpool() || isApprover()): ?>
            <!-- Vehicle Types -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('vehicle_types') ?>" href="<?= APP_URL ?>/?page=vehicle_types">
                    <i class="bi bi-car-front"></i>
                    <span>Vehicle Types</span>
                </a>
            </li>
            <?php endif; ?>

            <!-- Maintenance -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('maintenance') ?>" href="<?= APP_URL ?>/?page=maintenance">
                    <i class="bi bi-wrench"></i>
                    <span>Maintenance</span>
                    <?php
                    $pendingMaintenance = db()->count('maintenance_requests', "status IN (?, ?) AND deleted_at IS NULL", [MAINTENANCE_STATUS_PENDING, MAINTENANCE_STATUS_SCHEDULED]);
                    if ($pendingMaintenance > 0):
                    ?>
                    <span class="badge bg-warning ms-auto"><?= $pendingMaintenance ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <!-- Maintenance Schedule -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('maintenance', 'schedule') ?>" href="<?= APP_URL ?>/?page=maintenance&action=schedule">
                    <i class="bi bi-calendar-check"></i>
                    <span>Schedule</span>
                </a>
            </li>
            <?php
            // Plan #38 — Motorpool/Admin reach Repair History from here (never from
            // the All Father System Control block) and only while the feature is on.
            $repairHistoryOn = false;
            if (!isRealAllFather()) {
                $rhFlag = db()->fetch("SELECT value FROM settings WHERE `key` = 'repair_history_enabled'");
                $repairHistoryOn = ($rhFlag && (string) $rhFlag->value === '1');
            }
            ?>
            <?php if ($repairHistoryOn && (isMotorpool() || isAdmin())): ?>
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('repair-history') ?>" href="<?= APP_URL ?>/?page=repair-history">
                    <i class="bi bi-tools"></i>
                    <span>Repair History</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (function_exists('canManageCareAssignments') && canManageCareAssignments()): ?>
            <!-- Care Assignments -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'maintenance' && in_array(get('action'), ['care-assign', 'care-create', 'care-edit'])) ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=maintenance&action=care-assign">
                    <i class="bi bi-heart-pulse"></i>
                    <span>Care Assignments</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if (canAccessSystemControl()): ?>
            <!-- Odometers -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && get('action') === 'odometer') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=odometer">
                    <i class="bi bi-speedometer"></i>
                    <span>Odometers</span>
                </a>
            </li>
            <?php endif; ?>

            <?php endif; ?>
            
            <?php if (canAccessReports()): ?>
            <li class="nav-header">Reports</li>
            
            <!-- Reports (approver+ or any user tagged as driver) -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('reports') ?>" href="<?= APP_URL ?>/?page=reports">
                    <i class="bi bi-bar-chart"></i>
                    <span>Reports</span>
                </a>
            </li>
            <?php if (canViewDriverRankings()): ?>
            <!-- Driver Rankings (anonymous evaluations, approver+ only) -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page')==='reports' && get('action')==='driver-rankings') ? 'active' : '' ?>" href="<?= APP_URL ?>/?page=reports&action=driver-rankings">
                    <i class="bi bi-trophy"></i>
                    <span>Driver Rankings</span>
                </a>
            </li>
            <?php endif; ?>
            <!-- Driver Trip Extract (assigned trips + scores) -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page')==='reports' && get('action')==='driver-trip-extract') ? 'active' : '' ?>" href="<?= APP_URL ?>/?page=reports&action=driver-trip-extract">
                    <i class="bi bi-table"></i>
                    <span>Driver Trip Extract</span>
                </a>
            </li>
            <!-- Evaluations -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'evaluations' && get('action') !== 'motorpool') ? 'active' : '' ?>" href="<?= APP_URL ?>/?page=evaluations">
                    <i class="bi bi-star-half"></i>
                    <span>Evaluations</span>
                </a>
            </li>
            <?php if (canSubmitMotorpoolDriverEval()): ?>
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'evaluations' && get('action') === 'motorpool') ? 'active' : '' ?>" href="<?= APP_URL ?>/?page=evaluations&action=motorpool">
                    <i class="bi bi-clipboard-star"></i>
                    <span>Rate Drivers</span>
                </a>
            </li>
            <?php endif; ?>
            <?php endif; ?>
            
            <?php if (isMotorpool()): ?>
            <li class="nav-header">Administration</li>
            <?php if (canSubmitMotorpoolDriverEval()): ?>
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'evaluations' && get('action') === 'motorpool') ? 'active' : '' ?>" href="<?= APP_URL ?>/?page=evaluations&action=motorpool">
                    <i class="bi bi-clipboard-star"></i>
                    <span>Rate Drivers</span>
                </a>
            </li>
            <?php endif; ?>
            
            <!-- Users -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('users') ?>" href="<?= APP_URL ?>/?page=users">
                    <i class="bi bi-people"></i>
                    <span>Users</span>
                </a>
            </li>
            
            <!-- Departments -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('departments') ?>" href="<?= APP_URL ?>/?page=departments">
                    <i class="bi bi-building"></i>
                    <span>Departments</span>
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (isAdmin()): ?>
            <!-- Audit Logs -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('audit') ?>" href="<?= APP_URL ?>/?page=audit">
                    <i class="bi bi-journal-text"></i>
                    <span>Audit Logs</span>
                </a>
            </li>

            <!-- Workflow Rollback (admin only, Plan #39: Trips | OB | Gas) -->
            <?php
            $rollbackEligible = (int) db()->fetchColumn(
                "SELECT COUNT(*) FROM requests
                 WHERE deleted_at IS NULL AND status IN ('pending_motorpool','approved','completed','revision','rejected')"
            );
            $rollbackEligible += (int) db()->fetchColumn(
                "SELECT COUNT(*) FROM ob_requests
                 WHERE deleted_at IS NULL
                   AND status IN ('pending_motorpool','approved','departed','coa_received')"
            );
            $rollbackEligible += (int) db()->fetchColumn(
                "SELECT COUNT(*) FROM gas_vouchers
                 WHERE deleted_at IS NULL
                   AND status IN ('pending_review','pending_budget','pending_approval')"
            );
            ?>
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('rollback') ?>" href="<?= APP_URL ?>/?page=rollback">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span>Workflow Rollback</span>
                    <?php if ($rollbackEligible > 0): ?>
                    <span class="badge bg-secondary ms-auto"><?= $rollbackEligible > 99 ? '99+' : $rollbackEligible ?></span>
                    <?php endif; ?>
                </a>
            </li>

            <!-- Settings -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('settings') ?>" href="<?= APP_URL ?>/?page=settings">
                    <i class="bi bi-gear"></i>
                    <span>Settings</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (canAccessSystemControl() || isAdmin()): ?>
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('gas-stations') ?>" href="<?= APP_URL ?>/?page=gas-stations">
                    <i class="bi bi-fuel-pump-fill"></i>
                    <span>Gas Stations</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (canAccessSystemControl()): ?>
            <li class="nav-header">System Control</li>

            <!-- Gas voucher workflow assignees (Plan #31) -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'settings' && get('action') === 'gas-workflow') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=settings&action=gas-workflow">
                    <i class="bi bi-cash-coin"></i>
                    <span>Gas Workflow</span>
                </a>
            </li>

            <!-- Repair History (Plan #38, experimental) -->
            <li class="nav-item">
                <a class="nav-link <?= activeMenu('repair-history') ?>" href="<?= APP_URL ?>/?page=repair-history">
                    <i class="bi bi-tools"></i>
                    <span>Repair History</span>
                </a>
            </li>

            <!-- Lockouts -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && in_array(get('action'), ['rate-limits', 'index'])) ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=rate-limits">
                    <i class="bi bi-unlock"></i>
                    <span>Lockouts</span>
                    <?php $lockouts = badgeCountSecurityLockouts(); ?>
                    <?php if ($lockouts > 0): ?>
                    <?= sidebarBadgeHtml($lockouts, true) ?>
                    <?php endif; ?>
                </a>
            </li>

            <!-- Summary -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && get('action') === 'summary') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=summary">
                    <i class="bi bi-bar-chart-line"></i>
                    <span>Summary</span>
                </a>
            </li>

            <!-- SMS -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && get('action') === 'sms') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=sms">
                    <i class="bi bi-phone"></i>
                    <span>SMS</span>
                </a>
            </li>

            <!-- Telegram (Plan #35) -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && get('action') === 'telegram') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=telegram">
                    <i class="bi bi-telegram"></i>
                    <span>Telegram</span>
                </a>
            </li>

            <!-- GPS Tracking (Plan #41, experimental) -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && get('action') === 'gps-tracking') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=gps-tracking">
                    <i class="bi bi-geo-alt"></i>
                    <span>GPS Tracking</span>
                </a>
            </li>

            <!-- AI Assistant (Plan #40, experimental) -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && get('action') === 'ai-assistant') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=ai-assistant">
                    <i class="bi bi-stars"></i>
                    <span>AI Assistant</span>
                </a>
            </li>

            <!-- Email -->
            <li class="nav-item">
                <a class="nav-link <?= (get('page') === 'security' && get('action') === 'email') ? 'active' : '' ?>"
                   href="<?= APP_URL ?>/?page=security&action=email">
                    <i class="bi bi-envelope"></i>
                    <span>Email</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </div>
</nav>
