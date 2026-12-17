<?php
/**
 * LOKA - Helper Functions
 */

require_once __DIR__ . '/table_sort.php';
require_once __DIR__ . '/list_pagination.php';
require_once __DIR__ . '/list_table.php';
require_once __DIR__ . '/view_as.php';
require_once __DIR__ . '/badge_counts.php';
require_once __DIR__ . '/dashboard_stats.php';
require_once __DIR__ . '/availability.php';
require_once __DIR__ . '/image_optimize.php';
require_once __DIR__ . '/vehicle_observations.php';
require_once __DIR__ . '/vehicle_care.php';
require_once __DIR__ . '/report_helpers.php';
require_once __DIR__ . '/gas_voucher_print.php';
require_once __DIR__ . '/request_on_behalf.php';
require_once __DIR__ . '/request_approval.php';
require_once __DIR__ . '/gas_voucher_used.php';

/**
 * Get database instance
 */
function db(): Database
{
    return Database::getInstance();
}

/**
 * Check if currently in a database transaction
 */
function dbInTransaction(): bool
{
    return db()->inTransaction();
}

/**
 * Escape HTML output
 */
function e(?string $string): string
{
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * True when another active user already has this individual (login) email.
 * Official/office email is not checked — units may share one mailbox.
 */
function userIndividualEmailTaken(string $email, ?int $excludeUserId = null): bool
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return false;
    }
    $sql = "SELECT id FROM users WHERE LOWER(TRIM(email)) = ? AND deleted_at IS NULL";
    $params = [$email];
    if ($excludeUserId !== null && $excludeUserId > 0) {
        $sql .= " AND id != ?";
        $params[] = $excludeUserId;
    }
    return db()->fetch($sql, $params) !== null;
}

function normalizeOptionalEmail(string $raw): string
{
    return strtolower(trim($raw));
}

/**
 * Redirect to URL
 */
function redirect(string $url): void
{
    session_write_close();
    header("Location: " . APP_URL . $url);
    exit;
}

/**
 * Set flash message
 */
function setFlashMessage(string $message, string $type = 'info'): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Redirect with message
 */
function redirectWith(string $url, string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    redirect($url);
}

/**
 * Get and clear flash message
 */
function getFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Check if user is logged in
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

/**
 * Get current user ID
 */
function userId(): ?int
{
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user role
 */
function userRole(): ?string
{
    return $_SESSION['user_role'] ?? null;
}

/**
 * Get current user data
 */
function currentUser(): ?object
{
    // First try to get from session
    if (isset($_SESSION['user']) && is_object($_SESSION['user'])) {
        return $_SESSION['user'];
    }
    
    // If not in session but user_id exists, fetch from database
    if (isset($_SESSION['user_id'])) {
        $auth = new Auth();
        $user = $auth->getUser($_SESSION['user_id']);
        if ($user) {
            // Store in session for next time
            $_SESSION['user'] = $user;
            return $user;
        }
    }
    
    return null;
}

/**
 * Check if user has minimum role level
 */
function hasRole(string $minRole): bool
{
    // Effective role so "View as" impersonation narrows (never widens) every
    // capability check app-wide; real identity stays in $_SESSION['user_role'].
    $userLevel = ROLE_LEVELS[effectiveUserRole()] ?? 0;
    $requiredLevel = ROLE_LEVELS[$minRole] ?? 999;
    return $userLevel >= $requiredLevel;
}

/**
 * Check if user is admin (All Father only when not View-as another role)
 */
function isAdmin(): bool
{
    if (isViewingAs()) {
        return effectiveUserRole() === ROLE_ADMIN;
    }
    return userRole() === ROLE_ADMIN || isRealAllFather();
}

/**
 * Check if user is All Father (real account — not cleared by View-as)
 */
function isAllFather(): bool
{
    return isRealAllFather();
}

/**
 * Check if user is motorpool head or higher
 */
function isMotorpool(): bool
{
    return hasRole(ROLE_MOTORPOOL);
}

/**
 * Check if user is guard
 */
function isGuard(): bool
{
    return effectiveUserRole() === ROLE_GUARD;
}

/**
 * Current user's drivers.id, or null if not tagged as a driver
 */
function currentDriverId(): ?int
{
    if (!isLoggedIn()) {
        return null;
    }

    // View-as Driver uses a test driver profile
    if (getViewAsRole() === 'driver') {
        return viewAsTestDriverId();
    }

    static $loaded = false;
    static $driverId = null;

    if (!$loaded) {
        $result = db()->fetch(
            "SELECT id FROM drivers WHERE user_id = ? AND deleted_at IS NULL LIMIT 1",
            [userId()]
        );
        $driverId = ($result !== false && $result !== null) ? (int) $result->id : null;
        $loaded = true;
    }

    return $driverId;
}

/**
 * Check if user is a driver (has a driver record)
 */
function isDriver(): bool
{
    return currentDriverId() !== null;
}

/**
 * Approver+ or any user tagged as a driver may open Reports
 */
function canAccessReports(): bool
{
    return isApprover() || isDriver();
}

/**
 * My Trip Tickets list + vehicle summary generate: approver+ or any tagged driver.
 * Tagged drivers may generate summaries for the selected vehicle's trips, not only their own.
 */
function canAccessMyTripTickets(): bool
{
    return isApprover() || isDriver();
}

/**
 * Driver Rankings are for approver+ only — the people being ranked must not
 * see anonymous peer scores. hasRole() is effective-role-based, so View-as a
 * driver correctly loses access here too.
 *
 * Lives in functions.php (not eval_report.php): sidebar.php and nav_search.php
 * call it on every page.
 */
function canViewDriverRankings(): bool
{
    return isApprover();
}

/**
 * Motorpool Head and above (hasRole motorpool) may submit the monthly
 * staff evaluation that is 30% of driver ranking.
 */
function canSubmitMotorpoolDriverEval(): bool
{
    return isMotorpool();
}

/**
 * Gate for the Driver Rankings screen and its CSV export (fleet-wide rows).
 * The shared evaluations PDF keeps requireEvalReportAccess(): self-scoped
 * drivers legitimately export their own rows through it.
 */
function requireDriverRankingsAccess(): void
{
    requireReportsAccess();
    if (!canViewDriverRankings()) {
        redirectWith('/?page=reports', 'danger', 'Driver Rankings are only visible to approvers and above.');
    }
}

/**
 * Guard, or All Father (not while View-as another role).
 * Do not fold this into isGuard() — that would lock All Father out of admin pages.
 */
function canAccessGuardDashboard(): bool
{
    return isGuard() || (isRealAllFather() && !isViewingAs());
}

/**
 * Require Guard Dashboard access
 */
function requireGuardDashboardAccess(): void
{
    requireAuth();
    if (!canAccessGuardDashboard()) {
        redirectWith('/?page=dashboard', 'danger', 'You do not have permission to access this page.');
    }
}

/**
 * Motorpool Head, Guard, Admin, All Father — Live Trip Board (Plan #17).
 * Approver-only and requester accounts do not get access.
 */
function canAccessLiveBoard(): bool
{
    return isGuard() || isMotorpool() || isAdmin();
}

/**
 * Require Live Trip Board access
 */
function requireLiveBoardAccess(): void
{
    requireAuth();
    if (!canAccessLiveBoard()) {
        redirectWith('/?page=dashboard', 'danger', 'You do not have permission to access this page.');
    }
}

/**
 * Driver-tagged user who is not approver+ (own Driver Report only)
 */
function isSelfScopedDriverReporter(): bool
{
    return isDriver() && !isApprover();
}

/**
 * Whether the current user is the assigned or requested driver on a request/trip
 */
function isAssignedOrRequestedDriver(object $request): bool
{
    $driverId = currentDriverId();
    if ($driverId === null) {
        return false;
    }

    return (int) ($request->driver_id ?? 0) === $driverId
        || (int) ($request->requested_driver_id ?? 0) === $driverId;
}

/**
 * Check if user is approver or higher
 */
function isApprover(): bool
{
    return hasRole(ROLE_APPROVER);
}

/**
 * Plan #30 — system-wide trip visibility: Approver and above (Department
 * Approver, Motorpool Head, Administrator, All Father) may LIST all vehicle
 * trip requests/completed trips from every department. Visibility only —
 * seeing another department's trip grants no edit, cancel, approval, or
 * dispatch rights. View-as follows the effective role so the real All Father
 * account's global list does not leak into Requester/Driver/Guard views.
 */
function canViewAllTripRequests(): bool
{
    if (isViewingAs()) {
        return in_array(getViewAsRole(), [ROLE_APPROVER, ROLE_MOTORPOOL, ROLE_ADMIN], true);
    }
    return hasRole(ROLE_APPROVER);
}

/**
 * Generate CSRF token
 */
function csrfToken(): string
{
    return Security::getInstance()->getCsrfToken();
}

/**
 * CSRF token input field
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

/**
 * Verify CSRF token
 */
function verifyCsrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return Security::getInstance()->verifyCsrfToken($token);
}

/**
 * Require CSRF validation
 */
function requireCsrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrf()) {
        $security = Security::getInstance();
        $security->logSecurityEvent('csrf_validation_failed', 'Request rejected due to invalid CSRF token', userId());
        http_response_code(403);
        die('Invalid or expired security token. Please refresh the page and try again.');
    }
}

/**
 * Format date for display
 */
function formatDate(?string $date): string
{
    if (!$date)
        return '-';
    // Ensure timezone is set to Manila (should be set in index.php, but ensure here too)
    $timezone = date_default_timezone_get();
    if ($timezone !== 'Asia/Manila') {
        date_default_timezone_set('Asia/Manila');
    }
    return date(DISPLAY_DATE, strtotime($date));
}

/**
 * Format datetime for display (Manila timezone)
 */
function formatDateTime(?string $datetime): string
{
    if (!$datetime)
        return '-';
    // Ensure timezone is set to Manila (should be set in index.php, but ensure here too)
    $timezone = date_default_timezone_get();
    if ($timezone !== 'Asia/Manila') {
        date_default_timezone_set('Asia/Manila');
    }
    return date(DISPLAY_DATETIME, strtotime($datetime));
}

/**
 * Get status badge HTML
 */
function statusBadge(string $status, array $labels): string
{
    $info = $labels[$status] ?? ['label' => ucfirst($status), 'color' => 'secondary'];
    return sprintf(
        '<span class="badge bg-%s">%s</span>',
        e($info['color']),
        e($info['label'])
    );
}

/**
 * Get request status badge
 */
function requestStatusBadge(string $status): string
{
    return statusBadge($status, STATUS_LABELS);
}

/**
 * Get vehicle status badge
 */
function vehicleStatusBadge(string $status): string
{
    return statusBadge($status, VEHICLE_STATUS_LABELS);
}

/**
 * Get driver status badge
 */
function driverStatusBadge(string $status): string
{
    return statusBadge($status, DRIVER_STATUS_LABELS);
}

/**
 * Get role badge
 */
function roleBadge(string $role): string
{
    return statusBadge($role, ROLE_LABELS);
}

/**
 * Truncate text
 */
function truncate(string $text, int $length = 50): string
{
    if (strlen($text) <= $length)
        return e($text);
    return e(substr($text, 0, $length)) . '...';
}

/**
 * Destination hops as ASCII " -> " so Helvetica PDFs do not print "?" for Unicode arrows.
 */
function formatDestinationChain(?string $destination): string
{
    $destination = trim((string) $destination);
    if ($destination === '') {
        return '-';
    }
    $destination = preg_replace('/\s*(?:\x{2192}|\x{21D2}|\x{2794}|\x{279C}|\x{00BB}|>>)\s*/u', ' -> ', $destination) ?? $destination;
    $destination = preg_replace('/\s+\?\s+/', ' -> ', $destination) ?? $destination;
    $destination = preg_replace('/(?:\s*->\s*)+/', ' -> ', $destination) ?? $destination;
    return trim($destination);
}

/**
 * Rows so generated trip-ticket destination/purpose cells wrap instead of clipping.
 */
function tripTicketTextareaRows(?string $text, int $charsPerLine = 28, int $min = 2, int $max = 40): int
{
    $text = trim((string) $text);
    if ($text === '' || $text === '-') {
        return $min;
    }
    $hardLines = substr_count($text, "\n") + 1;
    $wrapLines = (int) ceil(mb_strlen($text) / max(8, $charsPerLine));
    return min($max, max($min, $hardLines, $wrapLines));
}

/**
 * Get pagination HTML
 */
function pagination(int $total, int $current, int $perPage, string $baseUrl): string
{
    $totalPages = ceil($total / $perPage);
    if ($totalPages <= 1)
        return '';

    $html = '<nav><ul class="pagination pagination-sm justify-content-center">';

    // Previous
    $prevDisabled = $current <= 1 ? 'disabled' : '';
    $html .= sprintf(
        '<li class="page-item %s"><a class="page-link" href="%s&p=%d">&laquo;</a></li>',
        $prevDisabled,
        $baseUrl,
        $current - 1
    );

    // Page numbers
    $start = max(1, $current - 2);
    $end = min($totalPages, $current + 2);

    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $current ? 'active' : '';
        $html .= sprintf(
            '<li class="page-item %s"><a class="page-link" href="%s&p=%d">%d</a></li>',
            $active,
            $baseUrl,
            $i,
            $i
        );
    }

    // Next
    $nextDisabled = $current >= $totalPages ? 'disabled' : '';
    $html .= sprintf(
        '<li class="page-item %s"><a class="page-link" href="%s&p=%d">&raquo;</a></li>',
        $nextDisabled,
        $baseUrl,
        $current + 1
    );

    $html .= '</ul></nav>';
    return $html;
}

/**
 * Check if current request is POST
 */
function isPost(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/**
 * Get and sanitize POST value
 */
function post(string $key, $default = null): mixed
{
    if (!isset($_POST[$key]))
        return $default;
    $value = $_POST[$key];

    // Don't sanitize arrays, return as-is for further processing
    if (is_array($value))
        return $value;

    return trim($value);
}

/**
 * Get sanitized POST string (with HTML stripping)
 */
function postSafe(string $key, $default = null, int $maxLength = 0): string
{
    $value = post($key, $default);
    if ($value === null)
        return '';
    return Security::getInstance()->sanitizeString($value, $maxLength ?: MAX_INPUT_LENGTH);
}

/**
 * Get and sanitize GET value
 */
function get(string $key, $default = null): mixed
{
    if (!isset($_GET[$key]))
        return $default;
    $value = $_GET[$key];

    // Don't sanitize arrays
    if (is_array($value))
        return $value;

    return trim($value);
}

/**
 * Get sanitized GET string (with HTML stripping)
 */
function getSafe(string $key, $default = null, int $maxLength = 0): string
{
    $value = get($key, $default);
    if ($value === null)
        return '';
    return Security::getInstance()->sanitizeString($value, $maxLength ?: MAX_INPUT_LENGTH);
}

/**
 * Get sanitized integer from POST
 */
function postInt(string $key, int $default = 0): int
{
    return Security::getInstance()->sanitizeInt(post($key, $default));
}

/**
 * Get sanitized integer from GET
 */
function getInt(string $key, int $default = 0): int
{
    return Security::getInstance()->sanitizeInt(get($key, $default));
}

/**
 * Create audit log entry
 */
function auditLog(string $action, string $entityType, ?int $entityId = null, ?array $oldData = null, ?array $newData = null): void
{
    db()->insert('audit_logs', [
        'user_id' => userId(),
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'old_data' => $oldData ? json_encode($oldData) : null,
        'new_data' => $newData ? json_encode($newData) : null,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'created_at' => date(DATETIME_FORMAT)
    ]);
}

/**
 * Notification family for a notify()/template type: vehicle | gas | ob | system.
 * Drives the email subject wording and theme color (Plan #32). `gas_voucher_*`
 * → gas, `ob_*` and `guard_ob_*` → ob, known one-off/system types → system;
 * every other type is vehicle-flow (the historical blue Control No. family).
 */
function notificationFamily(string $type): string
{
    if (str_starts_with($type, 'gas_voucher_')) {
        return 'gas';
    }
    if (str_starts_with($type, 'ob_') || str_starts_with($type, 'guard_ob_')) {
        return 'ob';
    }
    if (in_array($type, ['default', 'password_reset', 'system_notification', 'test'], true)) {
        return 'system';
    }
    return 'vehicle';
}

/**
 * Family theme: header/CTA color, hover shade, SMS tag, email subject pattern.
 * Branding (white wordmark + gray footer) stays fixed across families.
 *
 * @return array{color:string,colorDark:string,smsTag:string,subjectPattern:string}
 */
function notificationTheme(string $family): array
{
    return match ($family) {
        'gas' => [
            'color'          => '#c2410c',
            'colorDark'      => '#9a3412',
            'smsTag'         => '[Gas Voucher]',
            'subjectPattern' => 'Gas Voucher #{id}: Gas Voucher',
        ],
        'ob' => [
            'color'          => '#0f766e',
            'colorDark'      => '#115e59',
            'smsTag'         => '[OB]',
            'subjectPattern' => 'OB Pass Slip #{id}: Official Business',
        ],
        'system' => [
            'color'          => '#0d6efd',
            'colorDark'      => '#0b5ed7',
            'smsTag'         => '',
            'subjectPattern' => 'LOKA Fleet Notification #{id}',
        ],
        default => [ // vehicle
            'color'          => '#0d6efd',
            'colorDark'      => '#0b5ed7',
            'smsTag'         => '[Vehicle]',
            'subjectPattern' => 'Control No. {id}: Vehicle Request',
        ],
    };
}

/**
 * Stable per-ID email subject within a family (keeps Gmail/Outlook threading;
 * event titles stay in the body).
 */
function notificationThreadSubject(string $family, int $id): string
{
    return str_replace('{id}', (string) $id, notificationTheme($family)['subjectPattern']);
}

/**
 * Soft-fail side-channel fan-out for one user: SMS + messenger channels
 * (Telegram etc.). Shared by notify() and notifyPassengersBatch() so every
 * participant gets the same delivery regardless of role: a channel message
 * goes out only when that user has a linked binding (chat id) and the event
 * is allowed on that channel; unlinked users are silently skipped.
 */
function notifyChannelsForUser(int $userId, string $type, string $title, string $message, ?string $link = null, ?int $requestId = null): void
{
    // Soft-fail SMS enqueue (does not affect in-app/email)
    try {
        if (function_exists('smsNotifyUser')) {
            smsNotifyUser($userId, $type, $title, $message, $link, $requestId);
        }
    } catch (Throwable $e) {
        error_log("NOTIFY ERROR: SMS queue failed for user #{$userId}: " . $e->getMessage());
    }

    // Soft-fail messenger channels (Plan #35): Telegram extra beside SMS.
    // Skips silently when the channel is disabled or the user has
    // no binding — never blast unlinked users.
    if (function_exists('channelNotifyUser') && defined('LOKA_CHANNELS')) {
        foreach (LOKA_CHANNELS as $__channel) {
            try {
                channelNotifyUser($userId, $__channel, $type, $title, $message, $link, $requestId);
            } catch (Throwable $e) {
                error_log("NOTIFY ERROR: " . ucfirst($__channel) . " queue failed for user #{$userId}: " . $e->getMessage());
            }
        }
    }
}

/**
 * Create notification and send email
 *
 * @param int $userId User ID to notify
 * @param string $type Notification type
 * @param string $title Notification title
 * @param string $message Notification message
 * @param string|null $link Optional link
 * @param int|null $requestId Optional request ID for Control No. in email subject
 */
function notify(int $userId, string $type, string $title, string $message, ?string $link = null, ?int $requestId = null): void
{
    // Plan #32: capture family from the caller's type BEFORE any template rewrite
    // so unknown types still get the right subject/theme when rendered via 'default'.
    $family = notificationFamily($type);

    // FIX: Validate notification type against known templates
    $validTypes = array_keys(MAIL_TEMPLATES);
    if (!in_array($type, $validTypes)) {
        error_log("NOTIFY WARN: Unknown notification type '{$type}' for user #{$userId} - using 'default' template");
        $type = 'default';
    }
    
    // FIX: Rate limit - max 20 notifications of same type per user per hour
    $rateLimitCheck = db()->fetchColumn(
        "SELECT COUNT(*) FROM notifications 
         WHERE user_id = ? AND type = ? 
         AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
         AND deleted_at IS NULL",
        [$userId, $type]
    );
    
    if ($rateLimitCheck >= 20) {
        error_log("NOTIFY RATE LIMIT: User #{$userId} exceeded 20 notifications/hour for type '{$type}' - skipping");
        return;
    }
    
    // FIX: Check for duplicate notification in last 5 minutes
    $duplicate = db()->fetch(
        "SELECT id FROM notifications 
         WHERE user_id = ? AND type = ? AND title = ? AND message = ?
         AND created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) 
         AND deleted_at IS NULL 
         LIMIT 1",
        [$userId, $type, $title, $message]
    );
    
    if ($duplicate) {
        error_log("NOTIFY SKIP: Duplicate notification for user #{$userId} (type: {$type}) - skipping");
        return;
    }
    
    // Save to database (in-app notification)
    $notifId = db()->insert('notifications', [
        'user_id' => $userId,
        'type' => $type,
        'title' => $title,
        'message' => $message,
        'link' => $link,
        'is_read' => 0,
        'created_at' => date(DATETIME_FORMAT)
    ]);

    // FIX: Extract request ID from link if not provided
    // Link format typically: /?page=requests&action=view&id=123
    if ($requestId === null && $link) {
        parse_str(parse_url($link, PHP_URL_QUERY), $query);
        $requestId = isset($query['id']) ? (int) $query['id'] : null;
    }

    // Family already computed above from the original caller type (Plan #32).

    // Queue email notification ONLY - never process during request to prevent lag
    try {
        $user = db()->fetch("SELECT email, name FROM users WHERE id = ? AND deleted_at IS NULL", [$userId]);
        if ($user && $user->email) {
            // Check if template exists, if not use a default one
            $templateKey = isset(MAIL_TEMPLATES[$type]) ? $type : 'default';

            $queue = new EmailQueue();
            $emailId = $queue->queueTemplate($user->email, $templateKey, [
                'message' => $message,
                'link' => $link,
                'link_text' => 'View Details'
            ], $user->name, 5, $requestId, $family);
            
            error_log("NOTIFY: User #{$userId} ({$user->email}) - Notification #{$notifId} created, Email #{$emailId} queued (type: {$type}" . ($requestId ? ", Control No.: {$requestId}" : "") . ")");
        } else {
            error_log("NOTIFY WARN: User #{$userId} has no email - Notification #{$notifId} created but email NOT queued");
        }
    } catch (Exception $e) {
        error_log("NOTIFY ERROR: Email queue failed for user #{$userId}: " . $e->getMessage());
    }

    notifyChannelsForUser($userId, $type, $title, $message, $link, $requestId);
}

/**
 * Notify all passengers of a request about status changes
 * Only notifies users (not guests) since guests don't have email addresses
 * 
 * ATOMIC OPERATION: Wrapped in transaction to ensure all notifications succeed or none
 */
function notifyPassengers(int $requestId, string $type, string $title, string $message, ?string $link = null): void
{
    $alreadyInTransaction = dbInTransaction();
    
    if (!$alreadyInTransaction) {
        db()->beginTransaction();
    }
    
    try {
        $passengers = db()->fetchAll(
            "SELECT rp.user_id, u.name, u.email 
             FROM request_passengers rp
             LEFT JOIN users u ON rp.user_id = u.id
             WHERE rp.request_id = ? 
             AND rp.user_id IS NOT NULL 
             AND u.status = 'active' 
             AND u.deleted_at IS NULL",
            [$requestId]
        );

        if (empty($passengers)) {
            error_log("NOTIFY PASSENGERS: Request #{$requestId} - No passenger users to notify");
            if (!$alreadyInTransaction) {
                db()->commit();
            }
            return;
        }

        $notified = 0;
        $errors = [];
        
        foreach ($passengers as $passenger) {
            if ($passenger->user_id && $passenger->email) {
                try {
                    notify($passenger->user_id, $type, $title, $message, $link);
                    $notified++;
                } catch (Exception $e) {
                    $errors[] = "Passenger {$passenger->user_id}: " . $e->getMessage();
                }
            }
        }
        
        error_log("NOTIFY PASSENGERS: Request #{$requestId} - Notified {$notified} passengers (type: {$type})" . ($errors ? " - Errors: " . implode("; ", $errors) : ""));
        
        if (!$alreadyInTransaction) {
            db()->commit();
        }
    } catch (Exception $e) {
        if (!$alreadyInTransaction) {
            db()->rollback();
        }
        error_log("NOTIFY PASSENGERS ERROR: Request #{$requestId} - Transaction failed: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Batch notify all passengers - More efficient for large groups
 * Creates notifications and queues emails in optimized batches
 * 
 * @param int $requestId The request ID
 * @param string $type Notification type key
 * @param string $title Notification title
 * @param string $message Notification message
 * @param string|null $link Optional link
 * @return int Number of passengers notified
 */
function notifyPassengersBatch(int $requestId, string $type, string $title, string $message, ?string $link = null): int
{
    // Single query to get all passengers
    $passengers = db()->fetchAll(
        "SELECT rp.user_id, u.email, u.name 
         FROM request_passengers rp
         LEFT JOIN users u ON rp.user_id = u.id
         WHERE rp.request_id = ? AND rp.user_id IS NOT NULL 
         AND u.status = 'active' AND u.deleted_at IS NULL",
        [$requestId]
    );
    
    if (empty($passengers)) {
        error_log("NOTIFY PASSENGERS BATCH: Request #{$requestId} - No passengers to notify");
        return 0;
    }
    
    // Batch insert notifications in a transaction
    db()->beginTransaction();
    $notified = 0;
    $now = date(DATETIME_FORMAT);
    
    foreach ($passengers as $passenger) {
        try {
            db()->insert('notifications', [
                'user_id' => $passenger->user_id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => $link,
                'is_read' => 0,
                'created_at' => $now
            ]);
            $notified++;
        } catch (Exception $e) {
            error_log("NOTIFY PASSENGERS BATCH ERROR: Failed to create notification for user {$passenger->user_id}: " . $e->getMessage());
        }
    }
    
    db()->commit();
    
    // Queue emails in batch AFTER transaction commits
    $queue = new EmailQueue();
    $emailsQueued = 0;
    
    foreach ($passengers as $passenger) {
        if ($passenger->email) {
            try {
                $templateKey = isset(MAIL_TEMPLATES[$type]) ? $type : 'default';
                // Plan #32: pass family from the caller's type (not the template key)
                // so unknown types rewritten to 'default' keep their own theme.
                $family = notificationFamily($type);

                $queue->queueTemplate($passenger->email, $templateKey, [
                    'message' => $message,
                    'link' => $link,
                    'link_text' => 'View Details'
                ], $passenger->name, 5, $requestId, $family);

                $emailsQueued++;
            } catch (Exception $e) {
                error_log("NOTIFY PASSENGERS BATCH ERROR: Failed to queue email for {$passenger->email}: " . $e->getMessage());
            }
        }

        // Channel parity (Telegram/SMS): passengers ride the same fan-out as
        // notify() recipients — delivered only when this passenger has a
        // linked binding (chat id), silently skipped otherwise.
        notifyChannelsForUser((int) $passenger->user_id, $type, $title, $message, $link, $requestId);
    }
    
    error_log("NOTIFY PASSENGERS BATCH: Request #{$requestId} - Notified {$notified} passengers, queued {$emailsQueued} emails (type: {$type})");
    return $notified;
}

/**
 * Notify driver about request status changes
 * Notifies both requested driver (if specified) and assigned driver (if assigned)
 */
function notifyDriver(?int $driverId, string $type, string $title, string $message, ?string $link = null): void
{
    if (!$driverId) {
        error_log("NOTIFY DRIVER: No driver ID provided");
        return;
    }
    
    $driver = db()->fetch(
        "SELECT d.user_id, d.status as driver_status, d.deleted_at as driver_deleted,
                u.name, u.email, u.status as user_status, u.deleted_at as user_deleted
         FROM drivers d
         LEFT JOIN users u ON d.user_id = u.id
         WHERE d.id = ?",
        [$driverId]
    );
    
    if (!$driver) {
        error_log("NOTIFY DRIVER: Driver #{$driverId} not found");
        return;
    }
    
    if (!$driver->user_id || !$driver->email || $driver->user_status !== 'active' || $driver->user_deleted || $driver->driver_deleted) {
        error_log("NOTIFY DRIVER: Driver #{$driverId} is inactive or deleted - skipping notification");
        return;
    }
    
    try {
        notify($driver->user_id, $type, $title, $message, $link);
        error_log("NOTIFY DRIVER: Driver #{$driverId} ({$driver->email}) notified (type: {$type})");
    } catch (Exception $e) {
        error_log("NOTIFY DRIVER ERROR: Failed to notify driver #{$driverId}: " . $e->getMessage());
    }
}

/**
 * Notify all parties (requester, passengers, driver) about request status changes
 */
function notifyAllParties(int $requestId, string $type, string $title, string $message, ?string $link = null): void
{
    $request = db()->fetch(
        "SELECT user_id, requested_driver_id, driver_id 
         FROM requests 
         WHERE id = ? AND deleted_at IS NULL",
        [$requestId]
    );
    
    if (!$request) {
        return;
    }
    
    notify($request->user_id, $type, $title, $message, $link);
    notifyPassengers($requestId, $type, $title, $message, $link);
    
    $driverId = $request->driver_id ?: $request->requested_driver_id;
    if ($driverId) {
        notifyDriver($driverId, $type, $title, $message, $link);
    }
}

/**
 * Get unread notification count
 */
function unreadNotificationCount(): int
{
    if (!isLoggedIn())
        return 0;
    return db()->fetchColumn("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND is_archived = 0 AND deleted_at IS NULL", [userId()]);
}

/**
 * JSON response
 *
 * @param bool $success Whether the operation was successful
 * @param array $data Data to return (optional)
 * @param string $message Message to return (optional)
 * @param int $httpCode HTTP status code (optional, default 200)
 * @return void
 */
function jsonResponse(bool $success, array $data = [], string $message = '', int $httpCode = 200): void
{
    // Set HTTP response code
    http_response_code($httpCode);
    
    // Set Content-Type header if not already sent
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    
    // Build response array
    $response = [
        'success' => $success
    ];
    
    // Add data if provided
    if (!empty($data)) {
        $response = array_merge($response, $data);
    }
    
    // Add message if provided
    if (!empty($message)) {
        $response['message'] = $message;
    }
    
    // Output JSON and exit
    echo json_encode($response);
    exit;
}

/**
 * Require authentication
 */
function requireAuth(): void
{
    if (!isLoggedIn()) {
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
            jsonResponse(false, ['error' => 'Unauthorized'], 'Unauthorized', 401);
        }
        redirectWith('/?page=login', 'warning', 'Please log in to continue.');
    }
}

/**
 * Require minimum role
 */
function requireRole(string $role): void
{
    requireAuth();
    if (!hasRole($role)) {
        redirectWith('/?page=dashboard', 'danger', 'You do not have permission to access this page.');
    }
}

/**
 * Require Reports access (approver+ or tagged driver)
 */
function requireReportsAccess(): void
{
    requireAuth();
    if (!canAccessReports()) {
        redirectWith('/?page=dashboard', 'danger', 'You do not have permission to access this page.');
    }
}

/**
 * Check for driver schedule conflicts
 * 
 * @return array|null Conflict details if found, null otherwise
 */
function checkDriverConflict(int $driverId, string $start, string $end, ?int $excludeRequestId = null): ?array
{
    $sql = "SELECT r.*, u.name as requester_name 
            FROM requests r
            JOIN users u ON r.user_id = u.id
            WHERE r.driver_id = ? 
            AND r.status IN ('approved', 'pending_motorpool')
            AND r.start_datetime < ? 
            AND r.end_datetime > ?
            AND r.deleted_at IS NULL";

    $params = [$driverId, $end, $start];

    if ($excludeRequestId) {
        $sql .= " AND r.id != ?";
        $params[] = $excludeRequestId;
    }

    $conflict = db()->fetch($sql, $params);
    return $conflict ? (array) $conflict : null;
}

/**
 * Check for vehicle schedule conflicts
 * 
 * @return array|null Conflict details if found, null otherwise
 */
function checkVehicleConflict(int $vehicleId, string $start, string $end, ?int $excludeRequestId = null): ?array
{
    $sql = "SELECT r.*, u.name as requester_name 
            FROM requests r
            JOIN users u ON r.user_id = u.id
            WHERE r.vehicle_id = ? 
            AND r.status IN ('approved', 'pending_motorpool')
            AND r.start_datetime < ? 
            AND r.end_datetime > ?
            AND r.deleted_at IS NULL";

    $params = [$vehicleId, $end, $start];

    if ($excludeRequestId) {
        $sql .= " AND r.id != ?";
        $params[] = $excludeRequestId;
    }

    $conflict = db()->fetch($sql, $params);
    return $conflict ? (array) $conflict : null;
}

/**
 * Calculate overlap duration in minutes between conflict and request
 * 
 * @param array $conflict Conflict details from checkDriverConflict/checkVehicleConflict
 * @param string $requestStart Request start datetime
 * @param string $requestEnd Request end datetime
 * @return int Overlap in minutes
 */
function calculateOverlapMinutes(array $conflict, string $requestStart, string $requestEnd): int
{
    $conflictStart = strtotime($conflict['start_datetime']);
    $conflictEnd = strtotime($conflict['end_datetime']);
    $reqStart = strtotime($requestStart);
    $reqEnd = strtotime($requestEnd);
    
    // Calculate overlap
    $overlapStart = max($conflictStart, $reqStart);
    $overlapEnd = min($conflictEnd, $reqEnd);
    $overlap = $overlapEnd - $overlapStart;
    
    return $overlap > 0 ? round($overlap / 60) : 0;
}

/**
 * Get vehicle name from ID
 * 
 * @param int $vehicleId Vehicle ID
 * @return string Vehicle plate - make model
 */
function getVehicleName(int $vehicleId): string
{
    $vehicle = db()->fetch(
        "SELECT plate_number, make, model 
         FROM vehicles WHERE id = ? AND deleted_at IS NULL",
        [$vehicleId]
    );
    return $vehicle ? "{$vehicle->plate_number} - {$vehicle->make} {$vehicle->model}" : 'Unknown Vehicle';
}

/**
 * Get driver name from ID
 * 
 * @param int $driverId Driver ID
 * @return string Driver name
 */
function getDriverName(int $driverId): string
{
    $driver = db()->fetch(
        "SELECT u.name FROM drivers d JOIN users u ON d.user_id = u.id 
         WHERE d.id = ? AND d.deleted_at IS NULL",
        [$driverId]
    );
    return $driver ? $driver->name : 'Unknown Driver';
}

/**
 * Active menu class
 */
function activeMenu(string $page): string
{
    return (get('page', 'dashboard') === $page) ? 'active' : '';
}

// =============================================================================
// CACHE HELPER FUNCTIONS
// =============================================================================

/**
 * Get cache instance
 */
function cache(): Cache
{
    return Cache::getInstance();
}

/**
 * Get all active departments (cached)
 *
 * @param bool $refresh Force refresh from database
 * @return array Array of department objects
 */
function getDepartments(bool $refresh = false): array
{
    $cache = cache();
    $key = Cache::KEY_DEPARTMENTS . 'all';

    if ($refresh) {
        $cache->delete($key);
    }

    return $cache->remember($key, function() {
        return db()->fetchAll(
            "SELECT * FROM departments WHERE deleted_at IS NULL ORDER BY name"
        );
    }, 3600); // Cache for 1 hour
}

/**
 * Get all available vehicles with types (cached)
 *
 * @param bool $refresh Force refresh from database
 * @return array Array of vehicle objects with type_name
 */
function getAvailableVehicles(bool $refresh = false): array
{
    $cache = cache();
    $key = Cache::KEY_VEHICLES . 'available';

    if ($refresh) {
        $cache->delete($key);
    }

    return $cache->remember($key, function() {
        return db()->fetchAll(
            "SELECT v.*, vt.name as type_name, vt.passenger_capacity
             FROM vehicles v
             JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
             WHERE v.deleted_at IS NULL
             AND v.status IN ('available', 'in_use')
             ORDER BY vt.name, v.plate_number"
        );
    }, 300); // Cache for 5 minutes (vehicles change more often)
}

/**
 * Get all active drivers (cached)
 *
 * @param bool $refresh Force refresh from database
 * @return array Array of driver objects with user info
 */
function getActiveDrivers(bool $refresh = false): array
{
    $cache = cache();
    $key = Cache::KEY_DRIVERS . 'active';

    if ($refresh) {
        $cache->delete($key);
    }

    return $cache->remember($key, function() {
        return db()->fetchAll(
            "SELECT d.*, u.name as driver_name, u.phone as driver_phone, u.email as driver_email
             FROM drivers d
             JOIN users u ON d.user_id = u.id
             WHERE d.deleted_at IS NULL AND u.status = 'active' AND u.deleted_at IS NULL
             ORDER BY u.name"
        );
    }, 600); // Cache for 10 minutes
}

/**
 * Get employees (active users, excluding current) (cached)
 *
 * @param int|null $excludeUserId User ID to exclude (default: current user)
 * @param bool $refresh Force refresh from database
 * @return array Array of user objects with department
 */
function getEmployees(?int $excludeUserId = null, bool $refresh = false): array
{
    $excludeUserId = $excludeUserId ?? userId();
    $cache = cache();
    $key = Cache::KEY_USERS . "employees:{$excludeUserId}";

    if ($refresh) {
        $cache->delete($key);
    }

    return $cache->remember($key, function() use ($excludeUserId) {
        return db()->fetchAll(
            "SELECT u.id, u.name, u.email, d.name as department_name
             FROM users u
             LEFT JOIN departments d ON u.department_id = d.id
             WHERE u.status = 'active' AND u.deleted_at IS NULL AND u.id != ?
             ORDER BY u.name",
            [$excludeUserId]
        );
    }, 600); // Cache for 10 minutes
}

/**
 * Get approvers (users with approver/admin role) (cached)
 *
 * @param bool $refresh Force refresh from database
 * @return array Array of user objects with department
 */
function getApprovers(bool $refresh = false): array
{
    $cache = cache();
    $key = Cache::KEY_USERS . 'approvers';

    if ($refresh) {
        $cache->delete($key);
    }

    return $cache->remember($key, function() {
        return db()->fetchAll(
            "SELECT u.id, u.name, u.email, d.name as department_name
             FROM users u
             LEFT JOIN departments d ON u.department_id = d.id
             WHERE u.role IN ('approver', 'admin') AND u.status = 'active' AND u.deleted_at IS NULL
             ORDER BY u.name"
        );
    }, 600); // Cache for 10 minutes
}

/**
 * Get motorpool heads (cached)
 *
 * @param bool $refresh Force refresh from database
 * @return array Array of user objects
 */
function getMotorpoolHeads(bool $refresh = false): array
{
    $cache = cache();
    $key = Cache::KEY_USERS . 'motorpool_heads';

    if ($refresh) {
        $cache->delete($key);
    }

    return $cache->remember($key, function() {
        return db()->fetchAll(
            "SELECT u.id, u.name, u.email
             FROM users u
             WHERE u.role IN (?, ?) AND u.status = 'active' AND u.deleted_at IS NULL
             ORDER BY u.name",
            [ROLE_MOTORPOOL, ROLE_ADMIN]
        );
    }, 600); // Cache for 10 minutes
}

/**
 * Get vehicle types (cached)
 *
 * @param bool $refresh Force refresh from database
 * @return array Array of vehicle type objects
 */
function getVehicleTypes(bool $refresh = false): array
{
    $cache = cache();
    $key = Cache::KEY_VEHICLE_TYPES . 'all';

    if ($refresh) {
        $cache->delete($key);
    }

    return $cache->remember($key, function() {
        return db()->fetchAll(
            "SELECT * FROM vehicle_types WHERE deleted_at IS NULL ORDER BY name"
        );
    }, 3600); // Cache for 1 hour
}

/**
 * Clear user-related cache
 * Call this when user data changes
 */
function clearUserCache(): void
{
    $cache = cache();
    $cache->deletePattern(Cache::KEY_USERS);
    $cache->deletePattern(Cache::KEY_DRIVERS);
}

/**
 * Clear vehicle-related cache
 * Call this when vehicle data changes
 */
function clearVehicleCache(): void
{
    $cache = cache();
    $cache->deletePattern(Cache::KEY_VEHICLES);
}

/**
 * Clear department cache
 * Call this when department data changes
 */
function clearDepartmentCache(): void
{
    $cache = cache();
    $cache->deletePattern(Cache::KEY_DEPARTMENTS);
}

/**
 * Clear all application cache
 * Use this for major changes
 */
function clearAppCache(): void
{
    cache()->clear();
}

/**
 * Generate URL to view an uploaded file
 *
 * @param string $filePath Relative file path from uploads directory
 * @param string|null $label Optional label to use as link text
 * @param string|null $class CSS class for the link
 * @return string HTML anchor tag or plain URL if label is null
 */
function fileUrl(string $filePath, ?string $label = null, ?string $class = null): string
{
    if (empty($filePath)) {
        return $label ? '<span class="text-muted">N/A</span>' : '';
    }

    $url = '?page=file-view&file=' . urlencode($filePath);

    if ($label === null) {
        return $url;
    }

    $classAttr = $class ? ' class="' . e($class) . '"' : '';
    return '<a href="' . e($url) . '" target="_blank"' . $classAttr . '>' . e($label) . '</a>';
}

/**
 * Generate download link for an uploaded file
 *
 * @param string $filePath Relative file path from uploads directory
 * @param string|null $fileName Optional filename to display
 * @return string HTML anchor tag with download icon
 */
function fileDownloadLink(string $filePath, ?string $fileName = null): string
{
    if (empty($filePath)) {
        return '<span class="text-muted">No file</span>';
    }

    $displayFileName = $fileName ?? basename($filePath);
    $url = '?page=file-view&file=' . urlencode($filePath);

    return '<a href="' . e($url) . '" target="_blank" class="btn btn-sm btn-outline-primary me-1">
        <i class="bi bi-download me-1"></i>' . e($displayFileName) . '
    </a>';
}

/**
 * Display file icon based on extension
 *
 * @param string $filePath File path or extension
 * @return string HTML with Bootstrap icon
 */
function fileIcon(string $filePath): string
{
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

    $icons = [
        'pdf' => 'bi-file-earmark-pdf text-danger',
        'jpg' => 'bi-file-earmark-image text-primary',
        'jpeg' => 'bi-file-earmark-image text-primary',
        'png' => 'bi-file-earmark-image text-primary',
        'gif' => 'bi-file-earmark-image text-primary',
        'doc' => 'bi-file-earmark-word text-primary',
        'docx' => 'bi-file-earmark-word text-primary',
        'xls' => 'bi-file-earmark-excel text-success',
        'xlsx' => 'bi-file-earmark-excel text-success',
        'csv' => 'bi-file-earmark-spreadsheet text-success',
        'zip' => 'bi-file-earmark-zip text-warning',
        'txt' => 'bi-file-earmark-text text-secondary',
    ];

    $iconClass = $icons[$extension] ?? 'bi-file-earmark text-secondary';

    return '<i class="bi ' . $iconClass . '"></i>';
}

// =============================================================================
// PORTED FROM PROD-LOKA (Plan #4 Phase 0): roles / access layer / gas vouchers
// =============================================================================

/**
 * Only All Father may clear rate limits / unlock accounts in-app.
 */
function canClearRateLimits(): bool
{
    return isRealAllFather();
}

/**
 * Roles assignable in user create/edit. All Father is hidden unless actor is All Father.
 *
 * @return array<string, array{label: string, color: string}>
 */
function assignableRoles(): array
{
    $roles = ROLE_LABELS;
    if (!isRealAllFather()) {
        unset($roles[ROLE_ALL_FATHER]);
    }
    return $roles;
}

/**
 * Require All Father role or redirect (real role, not View-as).
 */
function requireAllFather(): void
{
    if (!isRealAllFather() || isViewingAs()) {
        redirectWith('/?page=dashboard', 'danger', 'All Father access required.');
    }
}

/**
 * System Control: All Father only (unavailable while View-as is active).
 */
function canAccessSystemControl(): bool
{
    return isRealAllFather() && !isViewingAs();
}

/**
 * Require System Control access (All Father only).
 */
function requireSystemControl(): void
{
    requireAuth();
    if (!canAccessSystemControl()) {
        redirectWith('/?page=dashboard', 'danger', 'All Father access required.');
    }
}

/**
 * Check if user is Chief Admin & Finance (or OIC — same powers)
 */
function isChiefAdminFinance(): bool
{
    return userRole() === ROLE_CHIEF_ADMIN_FINANCE
        || userRole() === ROLE_OIC_CHIEF_ADMIN_FINANCE;
}

/**
 * Drivers may use gas vouchers (own) and my trips.
 */
function canAccessGasVouchers(): bool
{
    if (isGuard() && !isDriver()) {
        return false;
    }
    return isDriver()
        || hasRole(ROLE_REQUESTER)
        || isApprover()
        || isMotorpool()
        || isAdmin()
        || isChiefAdminFinance()
        || isBudgetOfficer();
}

/**
 * Full ops reports — Administrator or All Father only.
 */
function canAccessOpsReports(): bool
{
    if (isGuard()) {
        return false;
    }
    return isAdmin();
}

/**
 * Reports menu/pages — Administrator or All Father only.
 */
function canAccessDriverReports(): bool
{
    return canAccessOpsReports();
}

/**
 * Notify active users holding any of the given roles (in-app + email via notify()).
 *
 * @param array<string> $roles
 */
function notifyRoleUsers(
    array $roles,
    string $type,
    string $title,
    string $message,
    ?string $link = null,
    ?int $excludeUserId = null,
    ?int $requestId = null
): void {
    $roles = array_values(array_unique(array_filter($roles)));
    if ($roles === []) {
        return;
    }

    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $params = $roles;
    $sql = "SELECT id FROM users
            WHERE role IN ({$placeholders})
              AND status = 'active'
              AND deleted_at IS NULL";
    if ($excludeUserId !== null && $excludeUserId > 0) {
        $sql .= ' AND id != ?';
        $params[] = $excludeUserId;
    }

    $users = db()->fetchAll($sql, $params);
    foreach ($users as $user) {
        notify((int) $user->id, $type, $title, $message, $link, $requestId);
    }
}

/**
 * Require the user to have at least ONE of the given roles.
 * Accepts either a single role string or an array of role strings.
 *
 * @param string|array $roles
 */
function requireAnyRole($roles): void
{
    requireAuth();
    $roles = (array) $roles;
    foreach ($roles as $role) {
        if (hasRole($role)) {
            return; // Passes — at least one role matches
        }
    }
    redirectWith('/?page=dashboard', 'danger', 'You do not have permission to access this page.');
}

/**
 * Block guard accounts from non-ops modules (requests, vouchers, tickets, etc.).
 */
function denyGuardAccess(): void
{
    if (isGuard()) {
        redirectWith('/?page=guard', 'danger', 'You do not have permission to access this page.');
    }
}

/**
 * Guards may view trip details for approved/completed fleet trips
 * (pending dispatch, on trip, or already arrived).
 */
function canGuardViewActiveTrip(object $request): bool
{
    if (!isGuard()) {
        return false;
    }

    return in_array($request->status, guardVisibleRequestStatuses(), true);
}

/**
 * Gate lists: approved trips still in motion, plus completed trips
 * after the guard records arrival (status becomes completed).
 *
 * @return list<string>
 */
function guardVisibleRequestStatuses(): array
{
    return [STATUS_APPROVED, STATUS_COMPLETED];
}

/**
 * Total passengers for a request = companions in request_passengers
 * plus the requester, unless this was filed on behalf of a tagged driver
 * (that person is the requested/assigned driver, not passenger #1).
 */
function countRequestPassengers(int $requestId): int
{
    $companions = (int) db()->fetchColumn(
        "SELECT COUNT(*) FROM request_passengers WHERE request_id = ?",
        [$requestId]
    );
    $row = db()->fetch(
        "SELECT r.user_id, r.created_by_user_id, r.requested_driver_id, r.driver_id,
                d1.user_id AS requested_driver_user_id, d2.user_id AS assigned_driver_user_id
         FROM requests r
         LEFT JOIN drivers d1 ON d1.id = r.requested_driver_id AND d1.deleted_at IS NULL
         LEFT JOIN drivers d2 ON d2.id = r.driver_id AND d2.deleted_at IS NULL
         WHERE r.id = ?",
        [$requestId]
    );
    if (!$row) {
        return $companions + 1;
    }
    $skipRequester = requestIsFiledOnBehalf($row) && requestRequesterIsDriver($row);
    return requestPassengerTotal($companions, $skipRequester);
}

/**
 * Normalize passenger POST payload (passengers[] and/or passengers_json backup).
 *
 * @return list<string>
 */
function normalizeRequestPassengerIdsFromPost(): array
{
    $passengerIds = $_POST['passengers'] ?? [];
    if (!is_array($passengerIds)) {
        $passengerIds = [];
    }

    if ($passengerIds === [] && !empty($_POST['passengers_json'])) {
        $decoded = json_decode((string) $_POST['passengers_json'], true);
        if (is_array($decoded)) {
            $passengerIds = $decoded;
        }
    }

    $passengerIds = array_values(array_filter($passengerIds, static function ($p) {
        return trim((string) $p) !== '';
    }));

    return array_map(static fn($p) => trim((string) $p), $passengerIds);
}

/**
 * Prefix passenger-facing copy so recipients know they are on the trip.
 */
function passengerInvolvementMessage(int $requestId, string $detail): string
{
    $detail = trim($detail);
    return "You are listed as a passenger on this trip (Request #{$requestId})."
        . ($detail !== '' ? "\n\n" . $detail : '');
}

// =============================================================================
// GAS VOUCHER HELPERS
// =============================================================================

/**
 * Plan #31 — Budget Officer flag (gas voucher pending_budget step).
 * Flags define who may act: Budget Officer or OIC Budget Officer only.
 * Roles alone (Admin / Motorpool / CAF) do NOT grant the step, and the real
 * All Father account only assigns budget officers — it never approves the
 * budget step, even if flagged.
 */
function isBudgetOfficer(): bool
{
    if (!isLoggedIn() || isRealAllFather()) {
        return false;
    }

    static $loaded = false;
    static $flagged = false;

    if (!$loaded) {
        $row = db()->fetch(
            "SELECT is_budget_officer, is_oic_budget_officer
             FROM users
             WHERE id = ? AND status = 'active' AND deleted_at IS NULL
             LIMIT 1",
            [userId()]
        );
        $flagged = $row !== null && $row !== false
            && ((int) $row->is_budget_officer === 1 || (int) $row->is_oic_budget_officer === 1);
        $loaded = true;
    }

    return $flagged;
}

/**
 * Active Budget Officer pool (either flag) for dropdowns and notifications.
 *
 * @return list<object>{id:int,name:string,is_budget_officer:int,is_oic_budget_officer:int}
 */
function budgetOfficerPool(): array
{
    return db()->fetchAll(
        "SELECT id, name, is_budget_officer, is_oic_budget_officer
         FROM users
         WHERE (is_budget_officer = 1 OR is_oic_budget_officer = 1)
           AND status = 'active' AND deleted_at IS NULL
         ORDER BY name ASC"
    );
}

define('GAS_VOUCHER_STATUSES', [
    'draft'            => ['label' => 'Draft',              'color' => 'secondary'],
    'pending_review'   => ['label' => 'Pending Review',     'color' => 'warning'],
    'pending_budget'   => ['label' => 'Pending Budget',     'color' => 'primary'],
    'pending_approval' => ['label' => 'Pending Approval',   'color' => 'info'],
    'approved'         => ['label' => 'Approved',           'color' => 'success'],
    'rejected'         => ['label' => 'Rejected',           'color' => 'danger'],
    'cancelled'        => ['label' => 'Cancelled',          'color' => 'dark'],
    'revision'         => ['label' => 'For Revision',       'color' => 'warning'],
]);

/**
 * Return a badge for a gas voucher status.
 */
function gasVoucherStatusBadge(string $status): string
{
    return statusBadge($status, GAS_VOUCHER_STATUSES);
}

/**
 * Return the color key for a gas voucher status (used for alert classes).
 */
function gasVoucherStatusColor(string $status): string
{
    return GAS_VOUCHER_STATUSES[$status]['color'] ?? 'secondary';
}

/**
 * Return the human-readable label for a gas voucher status.
 */
function gasVoucherStatusLabel(string $status): string
{
    return GAS_VOUCHER_STATUSES[$status]['label'] ?? ucfirst($status);
}

/**
 * HMAC secret used to sign gas voucher verification links.
 */
function gasVoucherVerifySecret(): string
{
    $key = getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? '');
    $key = is_string($key) ? trim($key) : '';
    return $key !== '' ? $key : 'LOKA_SECRET';
}

/**
 * Truncated HMAC for voucher QR links (keeps QR modules sparse enough to scan).
 */
function gasVoucherVerifyHash(object $voucher): string
{
    return substr(hash_hmac(
        'sha256',
        $voucher->id . '-' . $voucher->voucher_no,
        gasVoucherVerifySecret()
    ), 0, 16);
}

/**
 * Build a signed public verification URL for a gas voucher (encoded in QR).
 */
function gasVoucherVerifyUrl(object $voucher): string
{
    $hash = gasVoucherVerifyHash($voucher);

    $base = rtrim((string) SITE_URL, '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = $scheme . '://' . $host . rtrim((string) APP_URL, '/');
    }

    return $base . '/?page=verify-voucher&id=' . (int) $voucher->id . '&hash=' . urlencode($hash);
}

/**
 * Validate a gas voucher verification hash from a scanned QR link.
 * Accepts the current 16-char token or a legacy full SHA-256 hex digest.
 */
function gasVoucherVerifyHashValid(object $voucher, string $hash): bool
{
    if ($hash === '') {
        return false;
    }

    $full = hash_hmac(
        'sha256',
        $voucher->id . '-' . $voucher->voucher_no,
        gasVoucherVerifySecret()
    );
    $short = substr($full, 0, 16);

    if (hash_equals($short, $hash)) {
        return true;
    }

    return hash_equals($full, $hash);
}

// ---- Trip Ticket verification (vehicle summary) ----
function tripTicketVerifySecret(): string
{
    return gasVoucherVerifySecret();
}

function tripTicketVerifyHash(string $ticketNo): string
{
    return substr(hash_hmac('sha256', 'trip-ticket:' . $ticketNo, tripTicketVerifySecret()), 0, 16);
}

function tripTicketVerifyUrl(string $ticketNo): string
{
    $hash = tripTicketVerifyHash($ticketNo);
    $base = rtrim((string) SITE_URL, '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = $scheme . '://' . $host . rtrim((string) APP_URL, '/');
    }
    return $base . '/?page=verify-ticket&no=' . urlencode($ticketNo) . '&hash=' . urlencode($hash);
}

function tripTicketVerifyHashValid(string $ticketNo, string $hash): bool
{
    if ($hash === '' || $ticketNo === '') return false;
    $full = hash_hmac('sha256', 'trip-ticket:' . $ticketNo, tripTicketVerifySecret());
    $short = substr($full, 0, 16);
    return hash_equals($short, $hash) || hash_equals($full, $hash);
}

// ---- Gas Stations master ----
function getActiveGasStations(): array
{
    try {
        return array_column(db()->fetchAll("SELECT name FROM gas_stations WHERE status='active' AND deleted_at IS NULL ORDER BY name"), 'name');
    } catch (Throwable $e) { return ['Petromar Trade and Service Center','Queensforth Corporation']; }
}

function getAllGasStations(bool $includeInactive = true): array
{
    try {
        $sql = $includeInactive ? "SELECT * FROM gas_stations WHERE deleted_at IS NULL ORDER BY status='active' DESC, name" : "SELECT * FROM gas_stations WHERE status='active' AND deleted_at IS NULL ORDER BY name";
        return db()->fetchAll($sql);
    } catch (Throwable $e) { return []; }
}

function gasStationExists(string $name): bool
{
    $name = trim($name);
    if ($name === '') return false;
    $active = getActiveGasStations();
    return in_array($name, $active, true);
}
