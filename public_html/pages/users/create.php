<?php
/**
 * LOKA - Create User Page
 */

requireRole(ROLE_ADMIN);

$pageTitle = 'Add User';
$errors = [];
$security = Security::getInstance();

$departments = db()->fetchAll("SELECT * FROM departments WHERE deleted_at IS NULL AND status = 'active' ORDER BY name");

// Valid roles whitelist
$validRoles = array_keys(ROLE_LABELS);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $name = postSafe('name', '', 100);
    $email = $security->sanitizeEmail(post('email'));
    $officialRaw = (string) $security->sanitizeEmail(post('official_email'));
    $officialEmail = function_exists('normalizeOptionalEmail')
        ? normalizeOptionalEmail($officialRaw)
        : strtolower(trim($officialRaw));
    $password = post('password'); // Don't sanitize password
    $phone = postSafe('phone', '', 20);
    $role = post('role');
    $departmentId = postInt('department_id') ?: null;

    // Validation
    if (empty($name))
        $errors[] = 'Name is required';
    if (empty($email))
        $errors[] = 'Individual email is required';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
        $errors[] = 'Invalid individual email format';
    if ($officialEmail !== '' && !filter_var($officialEmail, FILTER_VALIDATE_EMAIL))
        $errors[] = 'Invalid official email format';

    if (empty($password)) {
        $errors[] = 'Password is required';
    } else {
        // Validate password against policy
        $passwordErrors = $security->validatePassword($password);
        $errors = array_merge($errors, $passwordErrors);
    }

    if (empty($role)) {
        $errors[] = 'Role is required';
    } elseif (!in_array($role, $validRoles)) {
        $errors[] = 'Invalid role selected';
    }

    $emailTaken = function_exists('userIndividualEmailTaken')
        ? userIndividualEmailTaken($email)
        : (bool) db()->fetch("SELECT id FROM users WHERE email = ? AND deleted_at IS NULL", [$email]);
    if ($email && $emailTaken)
        $errors[] = 'This individual email is already registered';

    if (empty($errors)) {
        db()->beginTransaction();

        try {
            $auth = new Auth();
            $insertData = [
                'name' => $name,
                'email' => $email,
                'password' => $auth->hashPassword($password),
                'phone' => $phone,
                'role' => $role,
                'department_id' => $departmentId,
                'is_ob_approver' => post('is_ob_approver') === '1' ? 1 : 0,
                'is_budget_officer' => post('is_budget_officer') === '1' ? 1 : 0,
                'is_oic_budget_officer' => post('is_oic_budget_officer') === '1' ? 1 : 0,
                'status' => USER_ACTIVE,
                'failed_login_attempts' => 0,
                'created_at' => date(DATETIME_FORMAT),
                'updated_at' => date(DATETIME_FORMAT)
            ];
            if (db()->fetch("SHOW COLUMNS FROM users LIKE 'official_email'")) {
                $insertData['official_email'] = $officialEmail !== '' ? $officialEmail : null;
            }
            $userId = db()->insert('users', $insertData);

            if (defined('LOKA_CHANNELS') && function_exists('channelSetAdminBinding')) {
                try {
                    foreach (LOKA_CHANNELS as $plChannel) {
                        $plChatId = trim(postSafe($plChannel . '_chat_id', '', 100));
                        if ($plChatId !== '') {
                            channelSetAdminBinding((int) $userId, $plChannel, $plChatId);
                        }
                    }
                } catch (Throwable $e) {
                    error_log('user channel bindings create: ' . $e->getMessage());
                }
            }

            auditLog('user_created', 'user', $userId);
            $security->logSecurityEvent('user_created', "New user: $email ($role)", userId());

            db()->commit();
            clearUserCache(); // Clear user cache after creating user

            // Specimen e-sign upload (Plan #23) — after commit; file writes cannot roll back
            $esignError = null;
            $res = obSaveUserEsignUpload($userId, $_FILES['signature_file'] ?? []);
            if ($res['error'] !== null) {
                $esignError = $res['error'];
            }

            redirectWith('/?page=users', 'success', 'User created successfully.'
                . ($esignError !== null ? ' (Specimen e-sign failed: ' . $esignError . ')' : ''));
        } catch (Exception $e) {
            db()->rollback();
            $dup = $e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062;
            $errors[] = $dup ? 'This individual email is already registered' : 'Failed to create user.';
        }
    }
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <div class="mb-4">
        <h4 class="mb-1">Add User</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/?page=users">Users</a></li>
                <li class="breadcrumb-item active">Add</li>
            </ol>
        </nav>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-person-plus me-2"></i>User Details</h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0"><?php foreach ($errors as $e): ?>
                                    <li><?= e($e) ?></li><?php endforeach; ?>
                            </ul>
                        </div><?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">
                        <?= csrfField() ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="name" value="<?= e(post('name', '')) ?>"
                                    required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Individual Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" name="email" id="individualEmail"
                                    value="<?= e(post('email', '')) ?>" required autocomplete="off">
                                <small class="text-muted">Login and notifications. Must be unique.</small>
                                <div id="individualEmailHint" class="form-text"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Official / Office Email</label>
                                <input type="email" class="form-control" name="official_email"
                                    value="<?= e(post('official_email', '')) ?>">
                                <small class="text-muted">Shared unit mailbox is allowed (not unique).</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Password <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" name="password" required
                                    minlength="<?= PASSWORD_MIN_LENGTH ?>">
                                <small class="text-muted"><?= e($security->getPasswordRequirements()) ?></small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" class="form-control" name="phone"
                                    value="<?= e(post('phone', '')) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Role <span class="text-danger">*</span></label>
                                <select class="form-select" name="role" required>
                                    <option value="">Select role...</option>
                                    <?php foreach (ROLE_LABELS as $key => $info): ?>
                                        <option value="<?= $key ?>" <?= post('role') === $key ? 'selected' : '' ?>>
                                            <?= e($info['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Department</label>
                                <select class="form-select" name="department_id">
                                    <option value="">No department</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?= $dept->id ?>" <?= post('department_id') == $dept->id ? 'selected' : '' ?>><?= e($dept->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Specimen E-sign <span class="text-muted">(optional, PNG/JPG ≤ 3 MB)</span></label>
                                <input type="file" class="form-control" name="signature_file" accept=".png,.jpg,.jpeg,image/png,image/jpeg">
                                <small class="text-muted">Saved on this user. You can replace it later from Edit User. Stamped on OB Pass Slips and approved gas vouchers.</small>
                            </div>
                            <div class="col-12">
                                <label class="form-label d-block">OB Approver</label>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_ob_approver" value="1"
                                        role="switch" id="obApproverChk" <?= post('is_ob_approver') === '1' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="obApproverChk">
                                        Can act as <strong>Immediate Supervisor</strong> for OB Pass Slips
                                    </label>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label d-block">Budget Officer</label>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_budget_officer" value="1"
                                        role="switch" id="budgetOfficerChk" <?= post('is_budget_officer') === '1' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="budgetOfficerChk">
                                        Can act as <strong>Budget Officer</strong> on gas vouchers (pending budget step)
                                    </label>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_oic_budget_officer" value="1"
                                        role="switch" id="oicBudgetOfficerChk" <?= post('is_oic_budget_officer') === '1' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="oicBudgetOfficerChk">
                                        Can act as <strong>OIC Budget Officer</strong> on gas vouchers
                                    </label>
                                </div>
                            </div>
                        </div>
                        <hr class="my-4">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Create
                            User</button>
                        <a href="<?= APP_URL ?>/?page=users" class="btn btn-outline-secondary">Cancel</a>
                        <div class="mt-4">
                            <label class="form-label d-block">Messenger chat IDs <span class="text-muted fw-normal">(optional)</span></label>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small mb-1">Telegram chat ID</label>
                                    <input type="text" class="form-control form-control-sm" name="telegram_chat_id"
                                           value="<?= e(postSafe('telegram_chat_id', '', 100)) ?>" placeholder="e.g. 123456789">
                                </div>
                            </div>
                            <small class="text-muted">Set to deliver LOKA alerts over that messenger. Users can also self-link from their Profile.</small>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$emailCheckExcludeId = 0;
$emailCheckPartial = __DIR__ . '/partials/email_unique_check.php';
if (is_file($emailCheckPartial)) {
    require $emailCheckPartial;
}
require_once INCLUDES_PATH . '/footer.php';
?>