<?php
/**
 * LOKA - Create Request Page
 */

$pageTitle = 'New Request';
$errors = [];

// Plan #28: soft-block create when the rider has too many unfinished driver ratings
// (Admin / All Father are never gated — see userExemptFromDriverEvalCreateBlock)
if (function_exists('userMustClearDriverEvaluations') && userMustClearDriverEvaluations()) {
    $pendingCount = pendingDriverEvaluationCount(userId());
    redirectWith(
        '/?page=requests',
        'danger',
        "You have {$pendingCount} unfinished driver evaluation(s). Complete all of them before requesting a new trip. Use Rate now in the banner above."
    );
}

$bookingSettings = getBookingRules();

// Get available vehicles for selection (cached)
$availableVehicles = getAvailableVehicles();

// Get all active employees for passenger selection (cached)
$employees = getEmployees();

$actorDeptId = (int) (currentUser()->department_id ?? 0);
$onBehalfColleagues = [];
if ($actorDeptId > 0) {
    $onBehalfColleagues = db()->fetchAll(
        "SELECT u.id, u.name, u.email, u.department_id, d.name as department_name, drv.id as driver_record_id
         FROM users u
         LEFT JOIN departments d ON u.department_id = d.id
         LEFT JOIN drivers drv ON drv.user_id = u.id AND drv.deleted_at IS NULL
         WHERE u.status = 'active' AND u.deleted_at IS NULL
         AND u.department_id = ? AND u.id != ?
         ORDER BY u.name",
        [$actorDeptId, userId()]
    );
}

// Get department approvers (cached)
$approvers = getApprovers();

// Get all active drivers (cached)
$allDrivers = getActiveDrivers();

// Get motorpool heads (cached)
$motorpoolHeads = getMotorpoolHeads();

// Get user's saved workflows
$savedWorkflows = db()->fetchAll(
    "SELECT sw.*, 
            a.name as approver_name, 
            m.name as motorpool_name
     FROM saved_workflows sw
     JOIN users a ON sw.approver_id = a.id
     JOIN users m ON sw.motorpool_head_id = m.id
     WHERE sw.user_id = ?
     ORDER BY sw.is_default DESC, sw.name ASC",
    [userId()]
);

// Get default workflow
$defaultWorkflow = db()->fetch(
    "SELECT * FROM saved_workflows WHERE user_id = ? AND is_default = 1",
    [userId()]
);

// Handle save workflow action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'save_workflow') {
    requireCsrf();
    
    $workflowName = postSafe('workflow_name', '', 50);
    $approverId = (int) post('approver_id');
    $motorpoolHeadId = (int) post('motorpool_head_id');
    $setDefault = post('set_default') ? 1 : 0;
    
    if (empty($workflowName) || !$approverId || !$motorpoolHeadId) {
        $errors[] = 'Please fill in all workflow fields';
    } else {
        try {
            // If setting as default, clear other defaults
            if ($setDefault) {
                db()->update('saved_workflows', ['is_default' => 0], 'user_id = ?', [userId()]);
            }
            
            // Check if exists
            $existing = db()->fetch(
                "SELECT id FROM saved_workflows WHERE user_id = ? AND name = ?",
                [userId(), $workflowName]
            );
            
            if ($existing) {
                db()->update('saved_workflows', [
                    'approver_id' => $approverId,
                    'motorpool_head_id' => $motorpoolHeadId,
                    'is_default' => $setDefault,
                    'updated_at' => date(DATETIME_FORMAT)
                ], 'id = ?', [$existing->id]);
            } else {
                db()->insert('saved_workflows', [
                    'user_id' => userId(),
                    'name' => $workflowName,
                    'approver_id' => $approverId,
                    'motorpool_head_id' => $motorpoolHeadId,
                    'is_default' => $setDefault,
                    'created_at' => date(DATETIME_FORMAT)
                ]);
            }
            
            redirectWith('/?page=requests&action=create', 'success', 'Workflow saved successfully!');
        } catch (Exception $e) {
            $errors[] = 'Failed to save workflow';
        }
    }
}

// Handle delete workflow action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'delete_workflow') {
    requireCsrf();
    $workflowId = (int) post('workflow_id');
    db()->delete('saved_workflows', 'id = ? AND user_id = ?', [$workflowId, userId()]);
    redirectWith('/?page=requests&action=create', 'success', 'Workflow deleted.');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') !== 'save_workflow' && post('action') !== 'delete_workflow') {
    requireCsrf();
    
    // Idempotency token: one submission per form render
    $idempotencyKey = trim(post('submission_token') ?: '');
    if ($idempotencyKey !== '') {
        $existing = db()->fetch(
            "SELECT id FROM requests WHERE idempotency_key = ?",
            [$idempotencyKey]
        );
        if ($existing) {
            redirectWith(
                '/?page=requests&action=view&id=' . $existing->id,
                'warning',
                'This request was already submitted. Showing the original instead of creating a duplicate.'
            );
            exit;
        }
    }
    
    // Get form data
    $startDatetime = postSafe('start_datetime', '', 20);
    $endDatetime = postSafe('end_datetime', '', 20);
    $purpose = postSafe('purpose', '', 500);
    $destinationRaw = $_POST['destinations'] ?? [];
    $passengerIds = $_POST['passengers'] ?? [];
    
    // Process destinations - filter empty values and combine
    $destinations = array_filter(array_map('trim', $destinationRaw), function($d) {
        return !empty($d);
    });
    $destination = implode(' -> ', $destinations);
    
    // Count passengers properly - filter out empty values
    $passengerIds = array_filter($passengerIds, function($p) {
        return !empty(trim($p));
    });

    $actor = currentUser();
    $onBehalfOf = postInt('on_behalf_of') ?: (int) $actor->id;
    $requesterUser = $actor;
    if ($onBehalfOf !== (int) $actor->id) {
        $found = db()->fetch(
            "SELECT id, name, email, department_id FROM users
             WHERE id = ? AND deleted_at IS NULL AND status = 'active'",
            [$onBehalfOf]
        );
        if (!$found) {
            $errors[] = 'The selected requester was not found or is inactive.';
        } elseif (!canFileOnBehalfOf(
            isset($actor->department_id) ? (int) $actor->department_id : null,
            (int) $actor->id,
            isset($found->department_id) ? (int) $found->department_id : null,
            (int) $found->id
        )) {
            $errors[] = 'You can only file a request for a colleague in your department.';
        } else {
            $requesterUser = $found;
        }
    }
    $requesterUserId = (int) $requesterUser->id;
    $requesterDeptId = (int) ($requesterUser->department_id ?? 0) ?: (int) ($actor->department_id ?? 0);
    $passengerIds = filterCompanionPassengerIds(array_values($passengerIds), $requesterUserId);
    $onBehalf = $requesterUserId !== (int) $actor->id;
    $requesterDriverId = $onBehalf ? driverRecordIdForUser($requesterUserId) : null;
    $lockRequesterAsDriver = $onBehalf && $requesterDriverId !== null;

    $vehicleId = postInt('vehicle_id') ?: null;
    $notes = postSafe('notes', '', 1000);
    $approverId = postInt('approver_id');
    $motorpoolHeadId = postInt('motorpool_head_id');
    $requestedDriverId = postInt('requested_driver_id') ?: null;
    if ($lockRequesterAsDriver) {
        $requestedDriverId = $requesterDriverId;
    }
    $passengerCount = requestPassengerTotal(count($passengerIds), $lockRequesterAsDriver);
    
    // Booking rules already loaded above (shared helper)
    $maxAdvanceDays = $bookingSettings['max_advance_booking_days'];
    $minAdvanceHours = $bookingSettings['min_advance_booking_hours'];
    $maxTripHours = $bookingSettings['max_trip_duration_hours'];
    
    // Validation
    $manilaTz = new DateTimeZone('Asia/Manila');
    
    if (empty($startDatetime)) {
        $errors[] = 'Start date/time is required';
    }
    if (empty($endDatetime)) {
        $errors[] = 'End date/time is required';
    }
    if ($startDatetime && $endDatetime) {
        $startDt = new DateTime($startDatetime, $manilaTz);
        $endDt = new DateTime($endDatetime, $manilaTz);
        if ($endDt <= $startDt) {
            $errors[] = 'End date/time must be after start date/time';
        } else {
            // Booking rules validation (shared helper)
            $errors = array_merge($errors, validateBookingRules($startDt, $endDt));
        }
    }
    if (empty($purpose)) {
        $errors[] = 'Purpose is required';
    } elseif (mb_strlen($purpose) > 200) {
        $errors[] = 'Purpose must be 200 characters or fewer (currently ' . mb_strlen($purpose) . '). Please shorten it.';
    }
    if (empty($destinations)) {
        $errors[] = 'At least one destination is required';
    } else {
        foreach ($destinations as $d) {
            if (mb_strlen($d) > 100) {
                $errors[] = 'Each destination must be 100 characters or fewer (found: "' . mb_strimwidth($d,0,40,'...') . '" = ' . mb_strlen($d) . ').';
                break;
            }
        }
    }
    if (!$vehicleId) {
        $errors[] = 'Please select a vehicle';
    }
    if (!$approverId) {
        $errors[] = 'Please select a department approver';
    }
    if (!$motorpoolHeadId) {
        $errors[] = 'Please select a motorpool head';
    }
    
    // Validate passenger capacity against vehicle (if vehicle selected)
    if ($vehicleId) {
        $vehicle = db()->fetch(
            "SELECT v.*, vt.passenger_capacity 
             FROM vehicles v 
             JOIN vehicle_types vt ON v.vehicle_type_id = vt.id 
             WHERE v.id = ? AND v.deleted_at IS NULL",
            [$vehicleId]
        );
        
        if ($vehicle && $vehicle->passenger_capacity > 0 && $passengerCount > $vehicle->passenger_capacity) {
            $who = $onBehalf ? 'the requester' : 'yourself';
            $errors[] = "This vehicle can only accommodate {$vehicle->passenger_capacity} passengers, but you have {$passengerCount} passengers (including {$who}). Please select a larger vehicle or reduce passengers.";
        }
    }
    
    // Attached OB Pass Slip (Plan #22) — must be the requester's approved slip on the trip date
    $obRequestId = postInt('ob_request_id') ?: null;
    if ($obRequestId) {
        $obError = obValidateBind($obRequestId, $requesterUserId, $startDatetime);
        if ($obError !== null) {
            $errors[] = $obError;
        }
    }

    // Travel document rule (toggled by admin / all_father): an approved OB
    // Pass Slip OR a Travel Order file satisfies it — one is enough, never both.
    if ($obRequestId && !empty($_FILES['travel_order_file']['name'])) {
        $errors[] = 'Attach either an approved OB Pass Slip or a Travel Order file — not both.';
    } elseif (requireTravelOrderUpload() && empty($_FILES['travel_order_file']['name']) && !$obRequestId) {
        $errors[] = 'A Travel Order upload is required for this request (or attach your approved OB Pass Slip).';
    }

    // Heuristic duplicate backstop: identical request from this user in the last 10 minutes
    if (empty($errors)) {
        $dupe = db()->fetch(
            "SELECT id FROM requests
             WHERE user_id = ? AND destination = ? AND purpose = ? AND start_datetime = ?
             AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
             AND deleted_at IS NULL
             LIMIT 1",
            [$requesterUserId, $destination, $purpose, $startDatetime]
        );
        if ($dupe) {
            redirectWith(
                '/?page=requests&action=view&id=' . $dupe->id,
                'warning',
                'An identical request was submitted a few moments ago. Showing the original instead of creating a duplicate.'
            );
            exit;
        }
    }

    // Create request if no errors
    if (empty($errors)) {
        try {
            db()->beginTransaction();
            
            // Insert request with selected approvers
            $insertData = [
                'user_id' => $requesterUserId,
                'created_by_user_id' => (int) $actor->id,
                'department_id' => $requesterDeptId,
                'approver_id' => $approverId,
                'motorpool_head_id' => $motorpoolHeadId,
                'requested_driver_id' => $requestedDriverId,
                'vehicle_id' => $vehicleId,
                'start_datetime' => $startDatetime,
                'end_datetime' => $endDatetime,
                'purpose' => $purpose,
                'destination' => $destination,
                'passenger_count' => $passengerCount,
                'notes' => $notes,
                'status' => STATUS_PENDING,
                'ob_request_id' => $obRequestId,
                'idempotency_key' => $idempotencyKey ?: null,
                'created_at' => date(DATETIME_FORMAT),
                'updated_at' => date(DATETIME_FORMAT)
            ];
            
            try {
                $requestId = db()->insert('requests', $insertData);
            } catch (PDOException $e) {
                // Unique index violation = concurrent duplicate submission
                if ($e->getCode() === '23000' && $idempotencyKey !== '') {
                    $existing = db()->fetch(
                        "SELECT id FROM requests WHERE idempotency_key = ?",
                        [$idempotencyKey]
                    );
                    db()->rollback();
                    redirectWith(
                        '/?page=requests&action=view&id=' . ($existing->id ?? 0),
                        'warning',
                        'This request was already submitted. Showing the original instead of creating a duplicate.'
                    );
                    exit;
                }
                throw $e;
            }
            
            // Travel Order / OB Slip upload (inside transaction — failure rolls back the request)
            $travelOrderUpload = null;
            if (!empty($_FILES['travel_order_file']['name'])) {
                $travelOrderUpload = handleTravelOrderFileUpload($requestId);
                if ($travelOrderUpload['error']) {
                    // User selected a file — never silently ignore a failed upload.
                    throw new Exception($travelOrderUpload['error']);
                }
            }
            if ($travelOrderUpload && $travelOrderUpload['path']) {
                $travelOrderData = [
                    'travel_order_file' => $travelOrderUpload['path'],
                    'travel_order_original_name' => $travelOrderUpload['original_name'],
                    'travel_order_uploaded_at' => date(DATETIME_FORMAT)
                ];
                db()->update('requests', $travelOrderData, 'id = ?', [$requestId]);
                auditLog('travel_order_uploaded', 'request', $requestId,null, [
                    'file' => $travelOrderUpload['path'],
                    'original_name' => $travelOrderUpload['original_name']
                ]);
            }

            // Insert passengers
            foreach ($passengerIds as $p) {
                if (is_numeric($p)) {
                    // System user
                    db()->insert('request_passengers', [
                        'request_id' => $requestId,
                        'user_id' => (int)$p,
                        'created_at' => date(DATETIME_FORMAT)
                    ]);
                } else {
                    // Guest name
                    db()->insert('request_passengers', [
                        'request_id' => $requestId,
                        'guest_name' => trim($p),
                        'created_at' => date(DATETIME_FORMAT)
                    ]);
                }
            }
            
            db()->update('requests', [
                'passenger_count' => countRequestPassengers($requestId)
            ], 'id = ?', [$requestId]);
            
            // Create approval workflow record
            db()->insert('approval_workflow', [
                'request_id' => $requestId,
                'department_id' => $requesterDeptId,
                'step' => 'department',
                'status' => 'pending',
                'created_at' => date(DATETIME_FORMAT),
                'updated_at' => date(DATETIME_FORMAT)
            ]);
            
            // =====================================================
            // DEFER NOTIFICATIONS UNTIL AFTER COMMIT
            // This prevents orphaned emails if transaction fails
            // =====================================================
            
            $deferredNotifications = [];
            
            // Queue filer confirmation
            $deferredNotifications[] = [
                'user_id' => (int) $actor->id,
                'type' => 'request_confirmation',
                'title' => 'Request Submitted Successfully',
                'message' => ($onBehalf
                    ? 'You submitted a vehicle request for ' . $requesterUser->name . ' to '
                    : 'Your vehicle request to ')
                    . $destination . ' on ' . date('M j, Y g:i A', strtotime($startDatetime))
                    . ' has been submitted and is awaiting approval.',
                'link' => '/?page=requests&action=view&id=' . $requestId
            ];

            if ($onBehalf) {
                $deferredNotifications[] = [
                    'user_id' => $requesterUserId,
                    'type' => 'request_filed_on_behalf',
                    'title' => 'A vehicle request was filed in your name',
                    'message' => $actor->name . ' submitted a vehicle request for you to ' . $destination
                        . ' on ' . date('M j, Y g:i A', strtotime($startDatetime))
                        . '. It is awaiting approval.',
                    'link' => '/?page=requests&action=view&id=' . $requestId
                ];
            }
            
            // Queue approver notification
            $deferredNotifications[] = [
                'user_id' => $approverId,
                'type' => 'request_submitted',
                'title' => 'New Request Awaiting Your Approval',
                'message' => currentUser()->name . ' submitted a vehicle request'
                    . ($onBehalf ? ' for ' . $requesterUser->name : '')
                    . ' for ' . $destination . ' on ' . date('M j, Y', strtotime($startDatetime)) . '. You have been selected as the approver.',
                'link' => '/?page=approvals&action=view&id=' . $requestId
            ];

            // Queue motorpool head notification (informational only - no approval needed yet)
            $deferredNotifications[] = [
                'user_id' => $motorpoolHeadId,
                'type' => 'request_submitted_motorpool',
                'title' => 'New Vehicle Request Submitted',
                'message' => currentUser()->name . ' submitted a vehicle request for ' . $destination . ' on ' . date('M j, Y', strtotime($startDatetime)) . '. This request is now pending department approval.',
                'link' => '/?page=approvals&action=view&id=' . $requestId
            ];

            // Audit log
            auditLog('request_created', 'request', $requestId, null, [
                'purpose' => $purpose,
                'destination' => $destination,
                'start_datetime' => $startDatetime,
                'end_datetime' => $endDatetime,
                'passenger_count' => $passengerCount,
                'approver_id' => $approverId,
                'motorpool_head_id' => $motorpoolHeadId,
                'requested_driver_id' => $requestedDriverId,
                'user_id' => $requesterUserId,
                'created_by_user_id' => (int) $actor->id,
                'on_behalf' => $onBehalf
            ]);
            
            db()->commit();

            if ($obRequestId) {
                obCopyTripTimesFromRequest((int) $obRequestId, (int) $requestId, userId());
            }
            
            // =====================================================
            // SEND NOTIFICATIONS AFTER SUCCESSFUL COMMIT
            // =====================================================
            
            // Send deferred notifications
            foreach ($deferredNotifications as $notif) {
                notify($notif['user_id'], $notif['type'], $notif['title'], $notif['message'], $notif['link']);
            }
            
            // Notify passengers using batch function
            notifyPassengersBatch(
                $requestId,
                'added_to_request',
                'Added to Vehicle Request',
                currentUser()->name . ' has added you as a passenger for a trip to ' . $destination . ' on ' . date('M j, Y', strtotime($startDatetime)) . '. The request is now awaiting approval.',
                '/?page=requests&action=view&id=' . $requestId
            );
            
            // Notify requested driver (if specified). Skip when that driver
            // is the on-behalf requester — they already got the filer notice.
            if ($requestedDriverId && !($lockRequesterAsDriver && (int) $requestedDriverId === (int) $requesterDriverId)) {
                notifyDriver(
                    $requestedDriverId,
                    'driver_requested',
                    'You Have Been Requested as Driver',
                    currentUser()->name . ' has requested you as the driver for a trip to ' . $destination . ' on ' . date('M j, Y g:i A', strtotime($startDatetime)) . '. The request is pending approval and you will be notified once approved.',
                    '/?page=requests&action=view&id=' . $requestId
                );
            }
            
            redirectWith('/?page=requests', 'success', 'Request submitted successfully! Awaiting approval.');
            
        } catch (Exception $e) {
            db()->rollback();
            error_log("Request creation error: " . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
            
            // Show detailed error in development
            $uploadErr = function_exists('travelOrderUploadUserError') ? travelOrderUploadUserError($e) : '';
            if ($uploadErr !== '') {
                $errors[] = $uploadErr;
            } elseif (APP_ENV === 'development') {
                $errors[] = 'Error: ' . $e->getMessage();
            } else {
                $errors[] = 'Failed to submit request. Please try again.';
            }
        }
    }
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container-fluid py-4">
    <!-- Page Header -->
    <div class="mb-4">
        <h4 class="mb-1">New Vehicle Request</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= APP_URL ?>/?page=requests">Requests</a></li>
                <li class="breadcrumb-item active">New Request</li>
            </ol>
        </nav>
    </div>
    
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-file-earmark-plus me-2"></i>Request Details</h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>
                    
                    <form method="POST" class="needs-validation" novalidate id="requestForm" enctype="multipart/form-data">
                        <?= csrfField() ?>
                        <!-- Idempotency token: one submission per form render -->
                        <input type="hidden" name="submission_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                        <!-- Hidden input to store selected passengers for form submission -->
                        <input type="hidden" name="passengers_json" id="passengers_json" value="">
                        
                        <div class="row g-3">
                            <?php if (!empty($onBehalfColleagues)): ?>
                            <div class="col-12">
                                <label for="on_behalf_of" class="form-label">Requesting for <span class="text-danger">*</span></label>
                                <select class="form-select" id="on_behalf_of" name="on_behalf_of">
                                    <option value="<?= (int) userId() ?>"
                                            data-name="<?= e(currentUser()->name) ?>"
                                            data-email="<?= e(currentUser()->email) ?>"
                                            data-is-driver="0"
                                            <?= (int) post('on_behalf_of', userId()) === (int) userId() ? 'selected' : '' ?>>
                                        Myself (<?= e(currentUser()->name) ?>)
                                    </option>
                                    <?php foreach ($onBehalfColleagues as $colleague): ?>
                                    <?php $colleague = (object) $colleague; ?>
                                    <option value="<?= (int) $colleague->id ?>"
                                            data-name="<?= e($colleague->name) ?>"
                                            data-email="<?= e($colleague->email) ?>"
                                            data-is-driver="<?= !empty($colleague->driver_record_id) ? '1' : '0' ?>"
                                            data-driver-id="<?= (int) ($colleague->driver_record_id ?? 0) ?>"
                                            <?= (int) post('on_behalf_of') === (int) $colleague->id ? 'selected' : '' ?>>
                                        <?= e($colleague->name) ?><?= !empty($colleague->driver_record_id) ? ' (Driver)' : '' ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Same department only. The selected person is the actual requester. If they are a fleet driver they are requested as the driver, not passenger #1.</small>
                            </div>
                            <?php else: ?>
                            <input type="hidden" name="on_behalf_of" id="on_behalf_of" value="<?= (int) userId() ?>"
                                   data-name="<?= e(currentUser()->name) ?>" data-email="<?= e(currentUser()->email) ?>" data-is-driver="0">
                            <?php endif; ?>
                            <!-- Date/Time -->
                            <div class="col-md-6">
                                <label for="start_datetime" class="form-label">Start Date/Time <span class="text-danger">*</span></label>
                                <input type="text" class="form-control datetimepicker" id="start_datetime" 
                                       name="start_datetime" value="<?= e(post('start_datetime', '')) ?>" required>
                                <small class="text-muted">You can book a start date up to <?= (int) ($bookingSettings['max_advance_booking_days'] ?? 30) ?> days from today.</small>
                                <div class="invalid-feedback">Please select start date/time</div>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="end_datetime" class="form-label">End Date/Time <span class="text-danger">*</span></label>
                                <input type="text" class="form-control datetimepicker" id="end_datetime" 
                                       name="end_datetime" value="<?= e(post('end_datetime', '')) ?>" required>
                                <small class="text-muted">Return cannot be more than <?= (int) ($bookingSettings['max_trip_duration_hours'] ?? 72) ?> hours after departure.</small>
                                <div class="invalid-feedback">Please select end date/time</div>
                            </div>
                            
                            <!-- Purpose -->
                            <div class="col-12">
                                <label for="purpose" class="form-label">Purpose <span class="text-danger">*</span> <small class="text-muted fw-normal">(max 200)</small></label>
                                <textarea class="form-control" id="purpose" name="purpose" rows="3" maxlength="200"
                                          placeholder="Describe the purpose of this trip (max 200 characters)..." required><?= e(post('purpose', '')) ?></textarea>
                                <div class="d-flex justify-content-between">
                                    <div class="invalid-feedback">Please enter the purpose</div>
                                    <small class="text-muted ms-auto"><span id="purposeCount">0</span>/200</small>
                                </div>
                            </div>
                            
                            <!-- Destinations (Multiple) -->
                             <div class="col-12">
                                 <label class="form-label">Destinations <span class="text-danger">*</span></label>
                                 <div class="alert alert-info py-2 mb-2">
                                     <i class="bi bi-info-circle me-1"></i>
                                     <strong>Note:</strong> Add locations in sequential order (first stop to last stop).
                                 </div>
                                 <div id="destinationsContainer">
                                     <?php 
                                     $destinations = post('destinations', []);
                                     if (empty($destinations)) {
                                         $destinations = [''];
                                     }
                                     foreach ($destinations as $index => $dest): 
                                     ?>
                                     <div class="destination-row mb-2">
                                         <div class="input-group">
                                             <span class="input-group-text bg-primary text-white min-w-45">
                                                 <i class="bi bi-geo-alt"></i> <?= $index + 1 ?>
                                             </span>
                                             <input type="text" class="form-control destination-input" 
                                                    name="destinations[]" 
                                                    value="<?= e($dest) ?>" 
                                                    placeholder="Enter location address..."
                                                    <?= $index === 0 ? 'required' : '' ?>>
                                             <?php if ($index > 0): ?>
                                             <button type="button" class="btn btn-outline-danger remove-destination" title="Remove location">
                                                 <i class="bi bi-trash"></i>
                                             </button>
                                             <?php endif; ?>
                                         </div>
                                     </div>
                                     <?php endforeach; ?>
                                 </div>
                                 <button type="button" class="btn btn-outline-primary btn-sm mt-1" id="addDestinationBtn">
                                     <i class="bi bi-plus-circle me-1"></i>Add Another Location
                                 </button>
                                 <input type="hidden" name="destination" id="destinationCombined">
                                 <div class="invalid-feedback" id="destinationError">Please enter at least one destination</div>
                             </div>
                            
                            <!-- Passengers Summary & Modal Trigger -->
                            <div class="col-12 mt-4">
                                <div class="card border-primary border-opacity-25 bg-primary bg-opacity-10">
                                    <div class="card-body d-flex justify-content-between align-items-center py-2">
                                        <div>
                                            <h6 class="mb-0"><i class="bi bi-people-fill me-2"></i>Passengers</h6>
                                            <div id="passengerCountText" class="mt-1">
                                                <span class="badge bg-primary rounded-pill">1</span>
                                                <span class="small text-muted ms-1">Passenger (Requester Included)</span>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#passengerModal">
                                            <i class="bi bi-person-plus me-1"></i>Add / Manage
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Vehicle Selection -->
                            <div class="col-md-6">
                                <label for="vehicle_id" class="form-label">Select Vehicle <span class="text-danger">*</span></label>
                                <select class="form-select" id="vehicle_id" name="vehicle_id" required>
                                    <option value="">Choose a vehicle...</option>
                                    <?php foreach ($availableVehicles as $vehicle): 
                                        $vehicle = (object) $vehicle;
                                    ?>
                                    <option value="<?= $vehicle->id ?>" 
                                            data-capacity="<?= $vehicle->passenger_capacity ?>"
                                            data-type="<?= e($vehicle->type_name ?? '') ?>"
                                            <?= post('vehicle_id') == $vehicle->id ? 'selected' : '' ?>>
                                        <?= e($vehicle->plate_number) ?> - <?= e($vehicle->make . ' ' . $vehicle->model) ?>
                                        (<?= e($vehicle->type_name ?? '') ?>, <?= $vehicle->passenger_capacity ?> seats)
                                        <?= $vehicle->status === 'in_use' ? ' [Currently in use]' : '' ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Select the vehicle you need for this trip</small>
                                <div id="vehicleCapacityAlert" class="alert alert-warning mt-2 small py-2 d-none">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    <span class="message"></span>
                                </div>
                            </div>
                            
                            <!-- Notes -->
                            <div class="col-md-6">
                                <label for="notes" class="form-label">Additional Notes</label>
                                <textarea class="form-control" id="notes" name="notes" rows="2" 
                                          placeholder="Any special requirements or notes..."><?= e(post('notes', '')) ?></textarea>
                            </div>

                            <!-- Requested Driver -->
                            <div class="col-md-6 mt-3">
                                <label for="requested_driver_id" class="form-label">Requested Driver (Optional)</label>
                                <select class="form-select" id="requested_driver_id" name="requested_driver_id">
                                    <option value="">No preference</option>
                                    <?php foreach ($allDrivers as $driver): 
                                        $driver = (object) $driver;
                                    ?>
                                    <option value="<?= $driver->id ?>" <?= post('requested_driver_id') == $driver->id ? 'selected' : '' ?>>
                                        <?= e($driver->driver_name) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <div id="driverConflictAlert" class="alert alert-warning mt-2 small py-2 d-none">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    <span class="message"></span>
                                </div>
                                <small class="text-muted" id="requestedDriverHint">You can request a specific driver. Motorpool will confirm availability.</small>
                            </div>
                        </div>
                        
                        <!-- Approval Workflow Section -->
                        <div class="card bg-light mt-4">
                            <div class="card-header bg-primary bg-opacity-10 d-flex justify-content-between align-items-center">
                                <h6 class="mb-0"><i class="bi bi-diagram-3 me-2"></i>Approval Workflow</h6>
                                <?php if (!empty($savedWorkflows)): ?>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="bi bi-bookmark me-1"></i>Load Saved
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <?php foreach ($savedWorkflows as $wf): 
                                            $wf = (object) $wf;
                                        ?>
                                        <li>
                                            <a class="dropdown-item d-flex justify-content-between align-items-center workflow-load" 
                                               href="#" 
                                               data-approver="<?= $wf->approver_id ?>" 
                                               data-motorpool="<?= $wf->motorpool_head_id ?>">
                                                <span>
                                                    <?= e($wf->name) ?>
                                                    <?php if ($wf->is_default): ?>
                                                    <span class="badge bg-success ms-1">Default</span>
                                                    <?php endif; ?>
                                                </span>
                                            </a>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <!-- Department Approver -->
                                    <div class="col-md-6">
                                        <label for="approver_id" class="form-label">
                                            Department Approver <span class="text-danger">*</span>
                                        </label>
                                        <select class="form-select" id="approver_id" name="approver_id" required>
                                            <option value="">Select approver...</option>
                                            <?php foreach ($approvers as $app): 
                                                $app = (object) $app;
                                            ?>
                                            <option value="<?= $app->id ?>" 
                                                    <?= (post('approver_id') == $app->id || ($defaultWorkflow && $defaultWorkflow->approver_id == $app->id && !post('approver_id'))) ? 'selected' : '' ?>>
                                                <?= e($app->name) ?> (<?= e($app->department_name ?? 'Admin') ?>)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">First level approval</small>
                                    </div>
                                    
                                    <!-- Motorpool Head -->
                                    <div class="col-md-6">
                                        <label for="motorpool_head_id" class="form-label">
                                            Motorpool Head <span class="text-danger">*</span>
                                        </label>
                                        <select class="form-select" id="motorpool_head_id" name="motorpool_head_id" required>
                                            <option value="">Select motorpool head...</option>
                                            <?php foreach ($motorpoolHeads as $mp): 
                                                $mp = (object) $mp;
                                            ?>
                                            <option value="<?= $mp->id ?>" 
                                                    <?= (post('motorpool_head_id') == $mp->id || ($defaultWorkflow && $defaultWorkflow->motorpool_head_id == $mp->id && !post('motorpool_head_id'))) ? 'selected' : '' ?>>
                                                <?= e($mp->name) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">Final approval & vehicle assignment</small>
                                    </div>
                                </div>
                                
                                <!-- Save Workflow Option -->
                                <div class="mt-3 pt-3 border-top">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="saveWorkflowCheck">
                                        <label class="form-check-label" for="saveWorkflowCheck">
                                            Save this workflow for future use
                                        </label>
                                    </div>
                                    <div id="saveWorkflowFields" class="mt-2" style="display:none;">
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <input type="text" class="form-control form-control-sm" 
                                                       id="workflow_name_input" placeholder="Workflow name (e.g., Default, Project X)">
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-check mt-2">
                                                    <input class="form-check-input" type="checkbox" id="set_default_input">
                                                    <label class="form-check-label small" for="set_default_input">Set as default</label>
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <button type="button" class="btn btn-sm btn-outline-success w-100" id="saveWorkflowBtn">
                                                    <i class="bi bi-save"></i> Save
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Travel Order / Official Business Slip Upload + OB attach (Plan #22) -->
                        <div class="card border mb-4">
                            <div class="card-header bg-light py-2">
                                <h6 class="mb-0"><i class="bi bi-file-earmark-text me-2"></i>Travel Order / Official Business Slip</h6>
                            </div>
                            <div class="card-body">
                                <?php
                                $obBindable = obBindableForRequest((int) userId());
                                // Plan #44 phase 3 — prefill data per OB (purpose/date/participants)
                                $obPrefill = [];
                                if (!empty($obBindable)) {
                                    $obIds = array_map(fn($o) => (int) $o->id, $obBindable);
                                    $ph = implode(',', array_fill(0, count($obIds), '?'));
                                    $pRows = db()->fetchAll(
                                        "SELECT op.ob_request_id, u.name, u.email
                                         FROM ob_request_participants op
                                         JOIN users u ON u.id = op.user_id
                                         WHERE op.ob_request_id IN ($ph)
                                         ORDER BY op.ob_request_id, op.sort_order",
                                        $obIds
                                    );
                                    foreach ($pRows as $pr) {
                                        $obPrefill[(int) $pr->ob_request_id][] = ['name' => $pr->name, 'email' => $pr->email];
                                    }
                                }
                                ?>
                                <?php if (!empty($obBindable)): ?>
                                <div class="mb-3">
                                    <label class="form-label">Attach an approved OB Pass Slip <span class="text-muted">(instead of a TO file)</span></label>
                                    <select class="form-select" name="ob_request_id" id="ob_request_id">
                                        <option value="">— None —</option>
                                        <?php foreach ($obBindable as $obOpt): ?>
                                        <?php
                                        $obPre = [
                                            'purpose' => $obOpt->purpose,
                                            'ob_date' => $obOpt->ob_date,
                                            'participants' => $obPrefill[(int) $obOpt->id] ?? [],
                                        ];
                                        ?>
                                        <option value="<?= (int) $obOpt->id ?>" <?= postInt('ob_request_id') === (int) $obOpt->id ? 'selected' : '' ?> data-prefill='<?= e(json_encode($obPre, JSON_UNESCAPED_UNICODE)) ?>'>
                                            <?= e($obOpt->pass_slip_no) ?> — <?= e(date('M j, Y', strtotime($obOpt->ob_date))) ?> (must match trip date)
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="obPrefillNote" class="small text-muted mt-1 d-none"></div>
                                    <small class="text-muted">1 OB = 1 vehicle request. If attached, no TO file is needed (and both together are not allowed).</small>
                                </div>
                                <?php else: ?>
                                <div class="mb-3 small text-muted">
                                    <i class="bi bi-info-circle me-1"></i>No approved OB Pass Slip available to attach.
                                    <a href="<?= APP_URL ?>/?page=ob-requests&action=create">Apply for OB</a> first if this trip is official business.
                                </div>
                                <?php endif; ?>
                                <div class="mb-2">
                                    <input type="file" class="form-control" id="travel_order_file" name="travel_order_file"
                                           accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                                    <small class="text-muted">
                                        <?php if (requireTravelOrderUpload()): ?>
                                            <span class="text-danger fw-semibold">Required — unless you attach an approved OB Pass Slip above.</span> 
                                        <?php else: ?>
                                            Optional. 
                                        <?php endif; ?>
                                        Upload your Travel Order or Official Business Slip (PDF, JPG, PNG — max 12 MB). Phone photos are compressed automatically.
                                    </small>
                                </div>
                            </div>
                        </div>
                        
                        <hr class="my-4">
                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-send me-1"></i>Submit Request
                            </button>
                            <a href="<?= APP_URL ?>/?page=requests" class="btn btn-outline-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Sidebar Info -->
        <div class="col-lg-4">
            <div class="card bg-light border-0">
                <div class="card-body">
                    <h6><i class="bi bi-info-circle me-2"></i>Approval Process</h6>
                    <ol class="small text-muted ps-3 mb-0">
                        <li class="mb-2">Submit your request with trip details</li>
                        <li class="mb-2"><strong>Your selected approver</strong> reviews and approves</li>
                        <li class="mb-2"><strong>Your selected motorpool head</strong> assigns vehicle and driver</li>
                        <li>You receive notification when approved</li>
                    </ol>
                </div>
            </div>
            
            <!-- Saved Workflows Management -->
            <?php if (!empty($savedWorkflows)): ?>
            <div class="card mt-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="bi bi-bookmark me-2"></i>Saved Workflows</h6>
                </div>
                <div class="list-group list-group-flush">
                    <?php foreach ($savedWorkflows as $wf): 
                        $wf = (object) $wf;
                    ?>
                    <div class="list-group-item d-flex justify-content-between align-items-start">
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center">
                                <strong><?= e($wf->name) ?></strong>
                                <?php if ($wf->is_default): ?>
                                <span class="badge bg-success ms-2">Default</span>
                                <?php endif; ?>
                            </div>
                            <small class="text-muted d-block">
                                <i class="bi bi-person-check me-1"></i><?= e($wf->approver_name) ?>
                            </small>
                            <small class="text-muted d-block">
                                <i class="bi bi-car-front me-1"></i><?= e($wf->motorpool_name) ?>
                            </small>
                        </div>
                        <form method="post" class="ms-2" onsubmit="return confirm('Delete this workflow?');">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delete_workflow">
                            <input type="hidden" name="workflow_id" value="<?= $wf->id ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="card mt-3">
                <div class="card-body">
                    <h6><i class="bi bi-person me-2"></i>Requester Info</h6>
                    <p class="mb-1"><strong id="requesterInfoName"><?= e(currentUser()->name) ?></strong></p>
                    <p class="mb-1 text-muted small" id="requesterInfoEmail"><?= e(currentUser()->email) ?></p>
                    <p class="mb-0" id="requesterInfoDept">
                        <?php 
                        $dept = db()->fetch("SELECT name FROM departments WHERE id = ?", [currentUser()->department_id]);
                        echo e($dept->name ?? 'No Department');
                        ?>
                    </p>
                    <p class="mb-0 mt-2 small text-muted d-none" id="requesterInfoFiledBy">Filed by <?= e(currentUser()->name) ?></p>
                </div>
            </div>
            
            <!-- Selected Passengers Preview -->
            <div class="card mt-3" id="passengerPreview">
                <div class="card-header bg-white">
                    <h6 class="mb-0 small fw-bold text-uppercase"><i class="bi bi-people me-2 text-primary"></i>Passenger List</h6>
                </div>
                <div class="card-body py-2">
                    <ul class="list-unstyled mb-0" id="passengerList">
                        <li class="mb-2 d-flex align-items-center">
                            <div class="bg-primary bg-opacity-10 p-2 rounded-circle me-3">
                                <i class="bi bi-person-fill text-primary"></i>
                            </div>
                            <div>
                                <div class="fw-bold small"><?= e(currentUser()->name) ?></div>
                                <div class="x-small text-primary fw-medium">Requester</div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Passenger Management Modal -->
    <div class="modal fade" id="passengerModal" tabindex="-1" aria-labelledby="passengerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white border-0">
                    <h5 class="modal-title" id="passengerModalLabel"><i class="bi bi-people me-2"></i>Manage Passengers</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <!-- Search Box -->
                    <div class="mb-3">
                        <label for="passengerSearch" class="form-label fw-bold">
                            <i class="bi bi-search me-1"></i>Search Employees
                        </label>
                        <input type="text" class="form-control" id="passengerSearch" 
                               placeholder="Search by name, email, or department...">
                    </div>
                    
                    <!-- Employee List with Checkboxes -->
                    <div class="mb-4">
                        <div class="border rounded p-2 max-h-300">
                            <div id="employeeList">
                                <?php 
                                $selectedPassengers = post('passengers', []);
                                foreach ($employees as $emp): 
                                    $emp = (object) $emp;
                                    $isSelected = in_array($emp->id, $selectedPassengers);
                                ?>
                                <div class="form-check py-2 border-bottom employee-item" 
                                     data-name="<?= strtolower(e($emp->name)) ?>"
                                     data-department="<?= strtolower(e($emp->department_name ?? '')) ?>"
                                     data-email="<?= strtolower(e($emp->email ?? '')) ?>"
                                     data-search-text="<?= strtolower(e($emp->name . ' ' . ($emp->department_name ?? '') . ' ' . ($emp->email ?? ''))) ?>">
                                    <input class="form-check-input passenger-checkbox" 
                                           type="checkbox" 
                                           value="<?= $emp->id ?>" 
                                           id="emp_<?= $emp->id ?>"
                                           data-type="employee"
                                           data-department="<?= e($emp->department_name ?? 'No Dept') ?>"
                                           <?= $isSelected ? 'checked' : '' ?>>
                                    <label class="form-check-label w-100" for="emp_<?= $emp->id ?>">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <div class="fw-medium"><?= e($emp->name) ?></div>
                                                <small class="text-muted"><?= e($emp->department_name ?? 'No Department') ?></small>
                                            </div>
                                            <i class="bi bi-person-fill text-secondary"></i>
                                        </div>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div id="noEmployeesFound" class="text-center text-muted py-4 d-none">
                                <i class="bi bi-search display-6 d-block mb-2"></i>
                                <p class="mb-0">No employees found matching your search</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Add Guest Name -->
                    <div class="mb-4">
                        <label for="guestName" class="form-label fw-bold">
                            <i class="bi bi-person-plus me-1"></i>Add Guest Name
                        </label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="guestName" 
                                   placeholder="Enter guest name...">
                            <button type="button" class="btn btn-outline-primary" id="addGuestBtn">
                                <i class="bi bi-plus-lg me-1"></i>Add Guest
                            </button>
                        </div>
                        <small class="text-muted">Add external guests who are not employees</small>
                    </div>
                    
                    <!-- Selected Passengers List -->
                    <div>
                        <h6 class="small fw-bold text-uppercase text-muted border-bottom pb-2 mb-3">
                            <i class="bi bi-list-check me-1"></i>Selected Passengers (<span id="selectedCount">0</span>)
                        </h6>
                        <div class="border rounded p-2 max-h-250">
                            <ul class="list-unstyled mb-0" id="selectedPassengerList">
                                <!-- Populated by JS -->
                            </ul>
                            <div id="noSelectedPassengers" class="text-center text-muted py-3">
                                <i class="bi bi-info-circle me-1"></i>No passengers selected yet
                            </div>
                        </div>
                    </div>
                    
                    <!-- Hidden inputs for form submission -->
                    <div id="passengerInputs" class="d-none">
                        <!-- Will be populated by JS before form submission -->
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-primary w-100 py-2 rounded-3" data-bs-dismiss="modal">
                        Confirm Selection
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
ob_start(); 
?>
<script>
(function() {
    'use strict';

    const selfUserId = <?= (int) userId() ?>;
    const selfUserName = <?= json_encode(currentUser()->name, JSON_UNESCAPED_UNICODE) ?>;
    const selfUserEmail = <?= json_encode(currentUser()->email, JSON_UNESCAPED_UNICODE) ?>;

    function lokaRequesterState() {
        const sel = document.getElementById('on_behalf_of');
        if (!sel) {
            return { id: selfUserId, name: selfUserName, email: selfUserEmail, isDriver: false, onBehalf: false, driverId: 0 };
        }
        const opt = sel.options ? sel.options[sel.selectedIndex] : null;
        const id = parseInt(sel.value, 10) || selfUserId;
        const onBehalf = id !== selfUserId;
        const isDriver = !!(opt && opt.dataset && opt.dataset.isDriver === '1' && onBehalf);
        return {
            id: id,
            name: (opt && opt.dataset && opt.dataset.name) ? opt.dataset.name : selfUserName,
            email: (opt && opt.dataset && opt.dataset.email) ? opt.dataset.email : selfUserEmail,
            isDriver: isDriver,
            onBehalf: onBehalf,
            driverId: (opt && opt.dataset) ? parseInt(opt.dataset.driverId || '0', 10) : 0
        };
    }

    function syncOnBehalfUi() {
        const state = lokaRequesterState();
        const nameEl = document.getElementById('requesterInfoName');
        const emailEl = document.getElementById('requesterInfoEmail');
        const filedEl = document.getElementById('requesterInfoFiledBy');
        if (nameEl) nameEl.textContent = state.name;
        if (emailEl) emailEl.textContent = state.email;
        if (filedEl) {
            filedEl.classList.toggle('d-none', !state.onBehalf);
        }

        document.querySelectorAll('.employee-item').forEach(function (item) {
            const box = item.querySelector('.passenger-checkbox');
            if (!box) return;
            const isRequester = String(box.value) === String(state.id);
            item.classList.toggle('d-none', isRequester);
            if (isRequester && box.checked) {
                box.checked = false;
                if (window.passengerManager) {
                    window.passengerManager.removePassenger(box.value);
                }
            }
        });

        const driverSelect = document.getElementById('requested_driver_id');
        const hint = document.getElementById('requestedDriverHint');
        if (driverSelect) {
            if (state.isDriver && state.driverId) {
                driverSelect.value = String(state.driverId);
                driverSelect.disabled = true;
                if (hint) hint.textContent = state.name + ' is a fleet driver, so they are requested as the driver (not passenger #1).';
            } else {
                driverSelect.disabled = false;
                if (hint) hint.textContent = 'You can request a specific driver. Motorpool will confirm availability.';
            }
        }

        const obWrap = document.getElementById('ob_request_id');
        if (obWrap) {
            const group = obWrap.closest('.mb-3');
            if (group) group.classList.toggle('d-none', state.onBehalf);
            if (state.onBehalf) obWrap.value = '';
        }

        if (window.passengerManager) {
            window.passengerManager.updateDisplay();
        }
    }
    
    /**
     * Passenger Selection Manager
     * Handles search, selection, and guest addition in the passenger modal
     */
    class PassengerManager {
        constructor() {
            this.selectedPassengers = new Map();
            this.searchTimeout = null;
            this.modalInitialized = false;
            
            this.init();
        }
        
        init() {
            // Use event delegation for elements that might not exist yet
            this.setupEventDelegation();
            
            // Initialize when modal opens
            this.setupModalHandlers();
            
            // Initialize selected passengers from page load (if any checkboxes are checked)
            this.loadInitialSelections();
        }
        
        setupEventDelegation() {
            // Use event delegation for checkboxes (works even if elements are added dynamically)
            document.addEventListener('change', (e) => {
                if (e.target.classList.contains('passenger-checkbox')) {
                    this.handleCheckboxChange(e.target);
                }
            });
            
            // Use event delegation for search input
            document.addEventListener('input', (e) => {
                if (e.target.id === 'passengerSearch') {
                    this.handleSearch(e.target.value);
                }
            });
            
            // Use event delegation for guest name input
            document.addEventListener('keypress', (e) => {
                if (e.target.id === 'guestName' && e.key === 'Enter') {
                    e.preventDefault();
                    this.addGuest();
                }
            });
            
            // Use event delegation for add guest button
            document.addEventListener('click', (e) => {
                if (e.target.id === 'addGuestBtn' || e.target.closest('#addGuestBtn')) {
                    e.preventDefault();
                    this.addGuest();
                }
                
                // Handle remove passenger buttons
                if (e.target.classList.contains('remove-passenger') || e.target.closest('.remove-passenger')) {
                    const btn = e.target.closest('.remove-passenger') || e.target;
                    const key = btn.dataset.passengerKey;
                    if (key) {
                        this.removePassenger(key);
                    }
                }
            });
        }
        
        setupModalHandlers() {
            const modal = document.getElementById('passengerModal');
            if (!modal) {
                console.warn('Passenger modal not found');
                return;
            }
            
            // When modal is shown
            modal.addEventListener('shown.bs.modal', () => {
                this.initializeModal();
            });
            
            // When modal is hidden, preserve state but reset UI
            modal.addEventListener('hidden.bs.modal', () => {
                this.modalInitialized = false;
            });
        }
        
        initializeModal() {
            if (this.modalInitialized) return;
            
            const searchInput = document.getElementById('passengerSearch');
            const employeeList = document.getElementById('employeeList');
            const guestInput = document.getElementById('guestName');
            
            if (!searchInput || !employeeList) {
                console.error('Required modal elements not found');
                return;
            }
            
            // Clear and reset search
            searchInput.value = '';
            this.resetEmployeeList();
            
            // Focus search input
            setTimeout(() => {
                searchInput.focus();
            }, 100);
            
            // Initialize guest input
            if (guestInput) {
                guestInput.value = '';
            }
            
            this.modalInitialized = true;
            this.updateDisplay();
        }
        
        resetEmployeeList() {
            const employeeList = document.getElementById('employeeList');
            const noEmployeesFound = document.getElementById('noEmployeesFound');
            
            if (employeeList) {
                employeeList.querySelectorAll('.employee-item').forEach(item => {
                    item.style.display = '';
                });
                employeeList.style.display = 'block';
            }
            
            if (noEmployeesFound) {
                noEmployeesFound.classList.add('d-none');
            }
        }
        
        handleSearch(searchTerm) {
            // Debounce search
            clearTimeout(this.searchTimeout);
            this.searchTimeout = setTimeout(() => {
                this.performSearch(searchTerm);
            }, 150);
        }
        
        performSearch(searchTerm) {
            const employeeList = document.getElementById('employeeList');
            const noEmployeesFound = document.getElementById('noEmployeesFound');
            
            if (!employeeList) return;
            
            const items = employeeList.querySelectorAll('.employee-item');
            if (items.length === 0) return;
            
            const searchTerms = searchTerm.toLowerCase().trim().split(/\s+/).filter(t => t.length > 0);
            let visibleCount = 0;
            
            items.forEach(item => {
                if (searchTerms.length === 0) {
                    item.style.display = '';
                    visibleCount++;
                    return;
                }
                
                const searchText = item.dataset.searchText || '';
                const name = item.dataset.name || '';
                const email = item.dataset.email || '';
                const department = item.dataset.department || '';
                
                // All search terms must match somewhere
                let matches = true;
                for (const term of searchTerms) {
                    if (!name.includes(term) && !email.includes(term) && !department.includes(term) && !searchText.includes(term)) {
                        matches = false;
                        break;
                    }
                }
                
                if (matches) {
                    item.style.display = '';
                    visibleCount++;
                } else {
                    item.style.display = 'none';
                }
            });
            
            // Show/hide no results message
            if (visibleCount === 0 && searchTerm.trim()) {
                if (noEmployeesFound) {
                    noEmployeesFound.classList.remove('d-none');
                }
                employeeList.style.display = 'none';
            } else {
                if (noEmployeesFound) {
                    noEmployeesFound.classList.add('d-none');
                }
                employeeList.style.display = 'block';
            }
        }
        
        handleCheckboxChange(checkbox) {
            if (!checkbox.dataset.type || checkbox.dataset.type !== 'employee') return;
            
            const item = checkbox.closest('.employee-item');
            if (!item) return;
            
            const nameEl = item.querySelector('label .fw-medium');
            if (!nameEl) return;
            
            if (checkbox.checked) {
                this.selectedPassengers.set(checkbox.value, {
                    type: 'employee',
                    name: nameEl.textContent.trim(),
                    department: checkbox.dataset.department || 'No Dept'
                });
            } else {
                this.selectedPassengers.delete(checkbox.value);
            }
            
            this.updateDisplay();
        }
        
        addGuest() {
            const guestInput = document.getElementById('guestName');
            if (!guestInput) return;
            
            const guestName = guestInput.value.trim();
            if (!guestName) {
                this.showMessage('Please enter a guest name', 'warning');
                guestInput.focus();
                return;
            }
            
            // Validate guest name (alphanumeric, spaces, hyphens, dots)
            if (!/^[a-zA-Z0-9\s\-\.]+$/.test(guestName)) {
                this.showMessage('Guest name can only contain letters, numbers, spaces, hyphens, and dots', 'warning');
                guestInput.focus();
                return;
            }
            
            // Check if guest already exists
            for (const [key, passenger] of this.selectedPassengers.entries()) {
                if (passenger.type === 'guest' && passenger.name.toLowerCase() === guestName.toLowerCase()) {
                    this.showMessage('This guest is already added', 'warning');
                    guestInput.focus();
                    guestInput.select();
                    return;
                }
            }
            
            // Add guest with unique key
            const guestKey = 'guest_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            this.selectedPassengers.set(guestKey, {
                type: 'guest',
                name: guestName,
                department: 'External Guest'
            });
            
            // Clear input
            guestInput.value = '';
            guestInput.focus();
            
            // Update display
            this.updateDisplay();
            
            // Visual feedback
            this.showMessage('Guest added successfully', 'success');
        }
        
        removePassenger(key) {
            this.selectedPassengers.delete(key);
            
            // If it's an employee, uncheck the checkbox
            if (!key.startsWith('guest_')) {
                const checkbox = document.getElementById('emp_' + key);
                if (checkbox) {
                    checkbox.checked = false;
                }
            }
            
            this.updateDisplay();
        }
        
        loadInitialSelections() {
            document.querySelectorAll('.passenger-checkbox:checked').forEach(checkbox => {
                if (checkbox.dataset.type === 'employee') {
                    const item = checkbox.closest('.employee-item');
                    if (item) {
                        const nameEl = item.querySelector('label .fw-medium');
                        if (nameEl) {
                            this.selectedPassengers.set(checkbox.value, {
                                type: 'employee',
                                name: nameEl.textContent.trim(),
                                department: checkbox.dataset.department || 'No Dept'
                            });
                        }
                    }
                }
            });
            this.updateDisplay();
        }
        
        updateDisplay() {
            const state = lokaRequesterState();
            const count = this.selectedPassengers.size + (state.isDriver ? 0 : 1);
            
            // Update count badge
            const passengerCountText = document.getElementById('passengerCountText');
            if (passengerCountText) {
                let label;
                if (state.isDriver) {
                    label = count === 0 ? 'Driver is the requester (not a passenger)' : 'Passengers (requester is the driver)';
                } else if (state.onBehalf) {
                    label = count === 1 ? 'Passenger (Requester included)' : 'Passengers (Requester included)';
                } else {
                    label = count === 1 ? 'Passenger (You)' : 'Passengers (Including You)';
                }
                passengerCountText.innerHTML = '<span class="badge bg-primary rounded-pill">' + count + '</span>' +
                                             '<span class="small text-muted ms-1">' + label + '</span>';
            }
            
            // Update selected count in modal
            const selectedCount = document.getElementById('selectedCount');
            if (selectedCount) {
                selectedCount.textContent = this.selectedPassengers.size;
            }
            
            // Update sidebar preview
            this.updateSidebarPreview();
            
            // Update modal selected list
            this.updateModalSelectedList();
            
            // Trigger capacity check
            setTimeout(() => {
                if (typeof checkVehicleCapacity === 'function') {
                    checkVehicleCapacity();
                }
            }, 100);
        }
        
        updateSidebarPreview() {
            const passengerList = document.getElementById('passengerList');
            if (!passengerList) return;
            
            const state = lokaRequesterState();
            const roleLabel = state.isDriver ? 'Requester / Driver' : 'Requester';
            let html = '<li class="mb-2 d-flex align-items-center">' +
                '<div class="bg-primary bg-opacity-10 p-2 rounded-circle me-3">' +
                    '<i class="bi bi-person-fill text-primary"></i>' +
                '</div>' +
                '<div>' +
                    '<div class="fw-bold small">' + this.escapeHtml(state.name) + '</div>' +
                    '<div class="x-small text-primary fw-medium">' + roleLabel + '</div>' +
                '</div>' +
            '</li>';
            
            this.selectedPassengers.forEach((passenger, key) => {
                const isGuest = passenger.type === 'guest';
                const icon = isGuest ? 'bi-person-plus' : 'bi-person';
                const iconColor = isGuest ? 'text-success' : 'text-secondary';
                const iconBg = isGuest ? 'bg-success' : 'bg-secondary';
                
                html += '<li class="mb-2 d-flex align-items-center">' +
                    '<div class="' + iconBg + ' bg-opacity-10 p-2 rounded-circle me-3">' +
                        '<i class="bi ' + icon + ' ' + iconColor + '"></i>' +
                    '</div>' +
                    '<div>' +
                        '<div class="fw-bold small">' + this.escapeHtml(passenger.name) + '</div>' +
                        '<div class="x-small text-muted">' + this.escapeHtml(passenger.department) + '</div>' +
                    '</div>' +
                '</li>';
            });
            
            passengerList.innerHTML = html;
        }
        
        updateModalSelectedList() {
            const selectedList = document.getElementById('selectedPassengerList');
            const noSelected = document.getElementById('noSelectedPassengers');
            
            if (!selectedList) return;
            
            if (this.selectedPassengers.size === 0) {
                selectedList.innerHTML = '';
                if (noSelected) {
                    noSelected.style.display = 'block';
                }
                return;
            }
            
            if (noSelected) {
                noSelected.style.display = 'none';
            }
            
            let html = '';
            this.selectedPassengers.forEach((passenger, key) => {
                const isGuest = passenger.type === 'guest';
                const icon = isGuest ? 'bi-person-plus' : 'bi-person';
                const iconColor = isGuest ? 'text-success' : 'text-secondary';
                const iconBg = isGuest ? 'bg-success' : 'bg-secondary';
                
                html += '<li class="mb-2 py-2 px-3 bg-white border border-light rounded d-flex justify-content-between align-items-center shadow-sm">' +
                    '<div class="d-flex align-items-center">' +
                        '<div class="' + iconBg + ' bg-opacity-10 p-1 rounded-circle me-2" style="width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;">' +
                            '<i class="bi ' + icon + ' ' + iconColor + '" style="font-size: 0.8rem;"></i>' +
                        '</div>' +
                        '<div>' +
                            '<div class="small fw-bold">' + this.escapeHtml(passenger.name) + '</div>' +
                            '<div class="x-small text-muted">' + this.escapeHtml(passenger.department) + '</div>' +
                        '</div>' +
                    '</div>' +
                    '<button type="button" class="btn btn-sm btn-link text-danger p-0 remove-passenger" data-passenger-key="' + this.escapeHtml(key) + '">' +
                        '<i class="bi bi-x-circle-fill"></i>' +
                    '</button>' +
                '</li>';
            });
            
            selectedList.innerHTML = html;
        }
        
        escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        showMessage(message, type) {
            // Use existing toast system if available, otherwise create simple alert
            if (typeof showToast === 'function') {
                showToast(message, type);
            } else {
                // Fallback: simple alert
                const toast = document.createElement('div');
                toast.className = `alert alert-${type} alert-dismissible fade show position-fixed top-0 end-0 m-3`;
                toast.style.zIndex = '9999';
                toast.innerHTML = `
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;
                document.body.appendChild(toast);
                
                setTimeout(() => {
                    toast.remove();
                }, 3000);
            }
        }
        
        getSelectedPassengers() {
            return this.selectedPassengers;
        }
    }
    
    // Initialize passenger manager immediately
    const passengerManager = new PassengerManager();
    
    // Make it globally accessible
    window.passengerManager = passengerManager;

    const onBehalfSelect = document.getElementById('on_behalf_of');
    if (onBehalfSelect && onBehalfSelect.tagName === 'SELECT') {
        onBehalfSelect.addEventListener('change', syncOnBehalfUi);
    }
    const requestForm = document.getElementById('requestForm');
    if (requestForm) {
        requestForm.addEventListener('submit', function () {
            const driverSelect = document.getElementById('requested_driver_id');
            if (driverSelect && driverSelect.disabled) {
                driverSelect.disabled = false;
            }
        });
    }
    syncOnBehalfUi();
    
    // Destination Manager - Handle multiple sequential destinations
    class DestinationManager {
        constructor() {
            this.container = document.getElementById('destinationsContainer');
            this.addBtn = document.getElementById('addDestinationBtn');
            this.maxDestinations = 10;
            
            this.init();
        }
        
        init() {
            if (this.addBtn) {
                this.addBtn.addEventListener('click', () => this.addDestination());
            }
            
            // Event delegation for remove buttons
            document.addEventListener('click', (e) => {
                if (e.target.classList.contains('remove-destination') || e.target.closest('.remove-destination')) {
                    const row = e.target.closest('.destination-row');
                    if (row) {
                        this.removeDestination(row);
                    }
                }
            });
        }
        
        addDestination() {
            const rows = this.container.querySelectorAll('.destination-row');
            if (rows.length >= this.maxDestinations) {
                alert('Maximum of ' + this.maxDestinations + ' destinations allowed');
                return;
            }
            
            const index = rows.length;
            const row = document.createElement('div');
            row.className = 'destination-row mb-2';
            row.innerHTML = `
                <div class="input-group">
                    <span class="input-group-text bg-primary text-white min-w-45">
                        <i class="bi bi-geo-alt"></i> ${index + 1}
                    </span>
                    <input type="text" class="form-control destination-input" 
                           name="destinations[]" 
                           placeholder="Enter location address...">
                    <button type="button" class="btn btn-outline-danger remove-destination" title="Remove location">
                        <i class="bi bi-trash"></i>
                    </button>
                </div>
            `;
            
            this.container.appendChild(row);
            row.querySelector('input').focus();
            this.updateNumbers();
        }
        
        removeDestination(row) {
            const rows = this.container.querySelectorAll('.destination-row');
            if (rows.length <= 1) {
                alert('At least one destination is required');
                return;
            }
            
            row.remove();
            this.updateNumbers();
        }
        
        updateNumbers() {
            const rows = this.container.querySelectorAll('.destination-row');
            rows.forEach((row, index) => {
                const badge = row.querySelector('.input-group-text');
                if (badge) {
                    badge.innerHTML = '<i class="bi bi-geo-alt"></i> ' + (index + 1);
                }
                
                const input = row.querySelector('.destination-input');
                if (input) {
                    input.required = (index === 0);
                }
                
                // Show/hide remove button based on index
                const removeBtn = row.querySelector('.remove-destination');
                if (removeBtn) {
                    removeBtn.style.display = (index === 0 && rows.length === 1) ? 'none' : '';
                }
            });
        }
        
        getCombinedDestination() {
            const inputs = this.container.querySelectorAll('.destination-input');
            const destinations = [];
            inputs.forEach(input => {
                const val = input.value.trim();
                if (val) {
                    destinations.push(val);
                }
            });
            return destinations.join(' -> ');
        }
    }
    
    const destinationManager = new DestinationManager();
    window.destinationManager = destinationManager;
    
    // Form submission handler - prepare passenger data
    const requestForm = document.getElementById('requestForm');
    if (requestForm) {
        requestForm.addEventListener('submit', function(e) {
            // Wait for passengerManager to be initialized
            const manager = window.passengerManager;
            if (!manager) {
                console.error('PassengerManager not initialized');
                return;
            }
            
            const selectedPassengers = manager.getSelectedPassengers();
            
            // Remove any existing passenger inputs from form
            const existingInputs = requestForm.querySelectorAll('input[name="passengers[]"]');
            existingInputs.forEach(input => input.remove());
            
            // Create hidden inputs and append directly to form
            selectedPassengers.forEach(function(passenger, key) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'passengers[]';
                // For guests, use the name; for employees, use the ID
                input.value = key.startsWith('guest_') ? passenger.name : key;
                requestForm.appendChild(input);
            });
            
            // Store as JSON backup
            const passengersArray = [];
            selectedPassengers.forEach(function(passenger, key) {
                passengersArray.push(key.startsWith('guest_') ? passenger.name : key);
            });
            
            const passengersJson = document.getElementById('passengers_json');
            if (passengersJson) {
                passengersJson.value = JSON.stringify(passengersArray);
            }
            
            // Combine destinations into hidden field
            const destManager = window.destinationManager;
            if (destManager) {
                const combinedDest = document.getElementById('destinationCombined');
                if (combinedDest) {
                    combinedDest.value = destManager.getCombinedDestination();
                }
            }
            
            // Debug: Log passenger count
            console.log('Submitting form with', selectedPassengers.size, 'passengers');
        });
    }
    
    // Load saved workflow
    document.querySelectorAll('.workflow-load').forEach(function(el) {
        el.addEventListener('click', function(e) {
            e.preventDefault();
            document.getElementById('approver_id').value = this.dataset.approver;
            document.getElementById('motorpool_head_id').value = this.dataset.motorpool;
        });
    });
    
    // Toggle save workflow fields
    const saveWorkflowCheck = document.getElementById('saveWorkflowCheck');
    const saveWorkflowFields = document.getElementById('saveWorkflowFields');
    
    if (saveWorkflowCheck && saveWorkflowFields) {
        saveWorkflowCheck.addEventListener('change', function() {
            saveWorkflowFields.style.display = this.checked ? 'block' : 'none';
        });
    }
    
    // Save workflow button
    const saveWorkflowBtn = document.getElementById('saveWorkflowBtn');
    if (saveWorkflowBtn) {
        saveWorkflowBtn.addEventListener('click', function() {
            const name = document.getElementById('workflow_name_input').value.trim();
            const approverId = document.getElementById('approver_id').value;
            const motorpoolId = document.getElementById('motorpool_head_id').value;
            const setDefault = document.getElementById('set_default_input').checked;
            
            if (!name) {
                alert('Please enter a workflow name');
                return;
            }
            if (!approverId || !motorpoolId) {
                alert('Please select both an approver and motorpool head');
                return;
            }
            
            // Create and submit a form
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                <input type="hidden" name="action" value="save_workflow">
                <input type="hidden" name="workflow_name" value="${name}">
                <input type="hidden" name="approver_id" value="${approverId}">
                <input type="hidden" name="motorpool_head_id" value="${motorpoolId}">
                <input type="hidden" name="set_default" value="${setDefault ? '1' : '0'}">
            `;
            document.body.appendChild(form);
            form.submit();
        });
    }

    // Vehicle Capacity and Conflict Check Logic
    const vehicleSelect = document.getElementById('vehicle_id');
    const driverSelect = document.getElementById('requested_driver_id');
    const startInput = document.getElementById('start_datetime');
    const endInput = document.getElementById('end_datetime');
    const conflictAlert = document.getElementById('driverConflictAlert');
    const vehicleCapacityAlert = document.getElementById('vehicleCapacityAlert');
    const passengerCountText = document.getElementById('passengerCountText');

    function checkVehicleCapacity() {
        if (!vehicleSelect || !vehicleSelect.value) {
            vehicleCapacityAlert.classList.add('d-none');
            return;
        }

        const selectedOption = vehicleSelect.options[vehicleSelect.selectedIndex];
        const capacity = parseInt(selectedOption.dataset.capacity) || 0;
        
        // Get passenger count from the badge
        const passengerCountMatch = passengerCountText ? passengerCountText.textContent.match(/\d+/) : null;
        const passengerCount = passengerCountMatch ? parseInt(passengerCountMatch[0]) : 1;

        if (capacity > 0 && passengerCount > capacity) {
            vehicleCapacityAlert.querySelector('.message').textContent = 
                `Warning: This vehicle can only accommodate ${capacity} passengers, but you have ${passengerCount} passengers selected.`;
            vehicleCapacityAlert.classList.remove('d-none');
        } else {
            vehicleCapacityAlert.classList.add('d-none');
        }
    }

    function checkVehicleAvailability() {
        if (!vehicleSelect || !vehicleSelect.value || !startInput.value || !endInput.value) {
            return;
        }

        const vehicleId = vehicleSelect.value;
        const start = startInput.value;
        const end = endInput.value;

        fetch(`<?= APP_URL ?>/?page=api&action=check_conflict&type=vehicle&id=${vehicleId}&start=${start}&end=${end}`)
            .then(res => res.json())
            .then(data => {
                if (data.conflict) {
                    vehicleCapacityAlert.querySelector('.message').textContent = 
                        `[!]  ${data.message} - This vehicle may not be available for the selected dates.`;
                    vehicleCapacityAlert.classList.remove('d-none');
                    vehicleCapacityAlert.classList.remove('alert-warning');
                    vehicleCapacityAlert.classList.add('alert-danger');
                } else {
                    // Only hide if it's not a capacity warning
                    if (!vehicleCapacityAlert.querySelector('.message').textContent.includes('accommodate')) {
                        vehicleCapacityAlert.classList.add('d-none');
                    }
                    vehicleCapacityAlert.classList.remove('alert-danger');
                    vehicleCapacityAlert.classList.add('alert-warning');
                }
            })
            .catch(err => {
                console.error('Error checking vehicle availability:', err);
            });
    }

    function checkDriverConflicts() {
        const driverId = driverSelect.value;
        const start = startInput.value;
        const end = endInput.value;

        if (!driverId || !start || !end) {
            conflictAlert.classList.add('d-none');
            return;
        }

        fetch(`<?= APP_URL ?>/?page=api&action=check_conflict&type=driver&id=${driverId}&start=${start}&end=${end}`)
            .then(res => res.json())
            .then(data => {
                if (data.conflict) {
                    conflictAlert.querySelector('.message').textContent = data.message;
                    conflictAlert.classList.remove('d-none');
                } else {
                    conflictAlert.classList.add('d-none');
                }
            });
    }

    // Event listeners
    if (vehicleSelect) {
        vehicleSelect.addEventListener('change', function() {
            checkVehicleCapacity();
            checkVehicleAvailability();
        });
    }
    
    if (driverSelect) {
        driverSelect.addEventListener('change', checkDriverConflicts);
    }
    
    if (startInput) {
        startInput.addEventListener('change', function() {
            checkVehicleAvailability();
            checkDriverConflicts();
        });
    }
    
    if (endInput) {
        endInput.addEventListener('change', function() {
            checkVehicleAvailability();
            checkDriverConflicts();
        });
    }

    // Initial capacity check on page load
    setTimeout(function() {
        checkVehicleCapacity();
    }, 500);
    
// Initialize date pickers immediately (Flatpickr should be loaded by now)
    if (typeof flatpickr !== 'undefined') {
        // Get booking rules from PHP settings
        const bookingMaxAdvanceDays = <?= (int) ($bookingSettings['max_advance_booking_days'] ?? 30) ?>;
        const bookingMinAdvanceHours = <?= (int) ($bookingSettings['min_advance_booking_hours'] ?? 0) ?>;
        const bookingMaxTripHours = <?= (int) ($bookingSettings['max_trip_duration_hours'] ?? 72) ?>;
        
        // Calculate min and max dates
        const today = new Date();
        // Enforce minimum advance booking on the picker, not just server-side
        const minDate = new Date(today.getTime() + bookingMinAdvanceHours * 3600 * 1000);
        const maxDate = new Date(today);
        maxDate.setDate(maxDate.getDate() + bookingMaxAdvanceDays);
        
        // Initialize datetime pickers
        const startPicker = flatpickr('#start_datetime', {
            enableTime: true,
            dateFormat: "Y-m-d H:i",
            time_24hr: true,
            allowInput: true,
            minDate: minDate,
            maxDate: maxDate,
            minuteIncrement: 15
        });
        
        const endPicker = flatpickr('#end_datetime', {
            enableTime: true,
            dateFormat: "Y-m-d H:i",
            time_24hr: true,
            allowInput: true,
            minDate: minDate,
            maxDate: maxDate,
            minuteIncrement: 15
        });
        
        // Set minimum end date based on start date
        if (startPicker && endPicker) {
            startPicker.config.onChange.push(function(selectedDates) {
                if (selectedDates.length > 0) {
                    endPicker.set('minDate', selectedDates[0]);
                    // Set max date for end time to enforce max trip duration
                    const maxEndDate = new Date(selectedDates[0]);
                    maxEndDate.setHours(maxEndDate.getHours() + bookingMaxTripHours);
                    endPicker.set('maxDate', maxEndDate);
                }
            });
        }
    } else {
        // Retry if Flatpickr not loaded yet
        setTimeout(function() {
            if (typeof flatpickr !== 'undefined') {
                const bookingMaxAdvanceDays = <?= (int) ($bookingSettings['max_advance_booking_days'] ?? 30) ?>;
                const bookingMinAdvanceHours = <?= (int) ($bookingSettings['min_advance_booking_hours'] ?? 0) ?>;
                const bookingMaxTripHours = <?= (int) ($bookingSettings['max_trip_duration_hours'] ?? 72) ?>;

                const today = new Date();
                const minDate = new Date(today.getTime() + bookingMinAdvanceHours * 3600 * 1000);
                const maxDate = new Date(today);
                maxDate.setDate(maxDate.getDate() + bookingMaxAdvanceDays);

                // Purpose + destination character counters (200/100) – mirrors validation
        const purposeEl = document.getElementById('purpose');
        const purposeCount = document.getElementById('purposeCount');
        if (purposeEl && purposeCount) {
            const updPurpose = () => { purposeCount.textContent = purposeEl.value.length; purposeCount.classList.toggle('text-danger', purposeEl.value.length > 200); };
            purposeEl.addEventListener('input', updPurpose); updPurpose();
        }
        document.addEventListener('input', e => {
            if (e.target.classList.contains('destination-input')) {
                const len = e.target.value.length;
                e.target.classList.toggle('is-invalid', len > 100);
                let hint = e.target.parentElement.querySelector('.dest-hint');
                if (!hint) { hint = document.createElement('small'); hint.className = 'dest-hint text-muted ms-2'; e.target.parentElement.appendChild(hint); }
                hint.textContent = len + '/100';
                hint.classList.toggle('text-danger', len > 100);
            }
        });

        flatpickr('#start_datetime', {
                    enableTime: true,
                    dateFormat: "Y-m-d H:i",
                    time_24hr: true,
                    allowInput: true,
                    minDate: minDate,
                    maxDate: maxDate,
                    minuteIncrement: 15
                });
                flatpickr('#end_datetime', {
                    enableTime: true,
                    dateFormat: "Y-m-d H:i",
                    time_24hr: true,
                    allowInput: true,
                    minDate: minDate,
                    maxDate: maxDate,
                    minuteIncrement: 15
                });
            }
        }, 500);
    }
})();

// Plan #44 phase 3 — prefill purpose/dates from an attached OB Pass Slip.
// Destination stays manual (OB has none); participants are surfaced as a
// reminder so the officer adds them as passengers.
(function () {
    var sel = document.getElementById('ob_request_id');
    if (!sel) return;
    var note = document.getElementById('obPrefillNote');
    sel.addEventListener('change', function () {
        var opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value || !opt.dataset.prefill) {
            if (note) note.classList.add('d-none');
            return;
        }
        var d;
        try { d = JSON.parse(opt.dataset.prefill); } catch (e) { return; }
        if (d.purpose) {
            var purpose = document.getElementById('purpose');
            if (purpose && !purpose.value.trim()) purpose.value = d.purpose;
        }
        if (d.ob_date) {
            var s = document.getElementById('start_datetime');
            var e = document.getElementById('end_datetime');
            if (s && !s.value) s.value = d.ob_date + ' 08:00';
            if (e && !e.value) e.value = d.ob_date + ' 17:00';
        }
        if (note) {
            var names = (d.participants || []).map(function (p) { return p.name; });
            note.innerHTML = names.length
                ? '<i class="bi bi-people me-1"></i>Prefilled from the OB. Participants to add as passengers: <strong>' +
                  names.join(', ') + '</strong>'
                : '<i class="bi bi-info-circle me-1"></i>Prefilled purpose and dates from the OB.';
            note.classList.remove('d-none');
        }
    });
})();
</script>
<?php 
$pageScripts = ob_get_clean(); 
require_once INCLUDES_PATH . '/footer.php'; 
?>
