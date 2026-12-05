<?php
/**
 * LOKA - HTTP cron endpoint (no session UI)
 * Usage: /?page=cron&action=email&key=SECRET
 *         /?page=cron&action=sms&key=SECRET
 *         /?page=cron&action=care&key=SECRET
 */

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$action = get('action', 'email');
$key = (string) (get('key', '') ?: ($_SERVER['HTTP_X_CRON_KEY'] ?? ''));
$expected = function_exists('emailCronSecret') ? emailCronSecret() : '';

if ($expected === '' || !hash_equals($expected, $key)) {
    http_response_code(403);
    echo "Forbidden\n";
    exit;
}

$batch = max(1, min(100, (int) get('limit', 40)));

try {
    if ($action === 'sms') {
        if (!class_exists('SmsQueue')) {
            http_response_code(500);
            echo "SmsQueue unavailable\n";
            exit;
        }
        $queue = new SmsQueue();
        if (!function_exists('smsEnabled') || !smsEnabled()) {
            echo date('c') . " SMS disabled\n";
            exit;
        }
        $r = $queue->process($batch);
        echo date('c') . " SMS ok sent={$r['sent']} failed={$r['failed']} skipped={$r['skipped']}\n";
        exit;
    }

    if ($action === 'channels') {
        // Plan #35 — drain Telegram outbound queue
        if (!class_exists('ChannelQueue')) {
            http_response_code(500);
            echo "ChannelQueue unavailable\n";
            exit;
        }
        $queue = new ChannelQueue();
        $overall = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach (LOKA_CHANNELS as $channel) {
            if (!channelEnabled($channel)) {
                echo date('c') . " " . ucfirst($channel) . " disabled\n";
                continue;
            }
            $r = $queue->process($channel, $batch);
            $overall['sent'] += $r['sent'];
            $overall['failed'] += $r['failed'];
            $overall['skipped'] += $r['skipped'];
            echo date('c') . " " . ucfirst($channel) . " ok sent={$r['sent']} failed={$r['failed']} skipped={$r['skipped']}\n";
        }
        echo date('c') . " CHANNELS total sent={$overall['sent']} failed={$overall['failed']} skipped={$overall['skipped']}\n";
        exit;
    }

    if ($action === 'gps') {
        // Plan #41 — purge GPS breadcrumbs past the retention window
        if (!is_file(BASE_PATH . '/cron/process_gps_retention.php')) {
            http_response_code(500);
            echo "process_gps_retention.php unavailable\n";
            exit;
        }
        require_once BASE_PATH . '/cron/process_gps_retention.php';
        if (!function_exists('processGpsRetention')) {
            http_response_code(500);
            echo "processGpsRetention() unavailable\n";
            exit;
        }
        $r = processGpsRetention();
        echo date('c') . " GPS ok purged={$r['purged']}\n";
        exit;
    }

    if ($action === 'maintenance') {
        // Plan #38 — repair ticket reminders (same ladder as care)
        if (!is_file(BASE_PATH . '/cron/process_maintenance_reminders.php')) {
            http_response_code(500);
            echo "process_maintenance_reminders.php unavailable\n";
            exit;
        }
        require_once BASE_PATH . '/cron/process_maintenance_reminders.php';
        if (!function_exists('processMaintenanceReminders')) {
            http_response_code(500);
            echo "processMaintenanceReminders() unavailable\n";
            exit;
        }
        $r = processMaintenanceReminders();
        echo date('c') . " MAINTENANCE ok sent={$r['sent']} skipped={$r['skipped']}\n";
        exit;
    }

    if ($action === 'care') {
        if (!is_file(BASE_PATH . '/cron/process_care_reminders.php')) {
            http_response_code(500);
            echo "process_care_reminders.php unavailable\n";
            exit;
        }
        require_once BASE_PATH . '/cron/process_care_reminders.php';
        if (!function_exists('processCareReminders')) {
            http_response_code(500);
            echo "processCareReminders() unavailable\n";
            exit;
        }
        $r = processCareReminders();
        echo date('c') . " CARE ok sent={$r['sent']} skipped={$r['skipped']}\n";
        exit;
    }

    if ($action === 'gas-weekly') {
        if (!is_file(BASE_PATH . '/cron/process_gas_voucher_weekly.php')) {
            http_response_code(500);
            echo "process_gas_voucher_weekly.php unavailable\n";
            exit;
        }
        require_once BASE_PATH . '/cron/process_gas_voucher_weekly.php';
        if (!function_exists('processGasVoucherWeeklyReport')) {
            http_response_code(500);
            echo "processGasVoucherWeeklyReport() unavailable\n";
            exit;
        }
        $r = processGasVoucherWeeklyReport();
        echo date('c') . " GAS-WEEKLY queued={$r['queued']} skipped={$r['skipped']}\n";
        exit;
    }

    if ($action === 'trips') {
        if (!is_file(BASE_PATH . '/cron/process_trip_confirmations.php')) {
            http_response_code(500);
            echo "process_trip_confirmations.php unavailable\n";
            exit;
        }
        require_once BASE_PATH . '/cron/process_trip_confirmations.php';
        if (!function_exists('processTripJobs')) {
            http_response_code(500);
            echo "processTripJobs() unavailable\n";
            exit;
        }
        $r = processTripJobs();
        echo date('c') . " TRIPS ok sent={$r['sent']} expired={$r['expired']} "
            . "overdue={$r['overdue']} reminders={$r['reminders']}\n";
        exit;
    }

    // default: email
    if (!class_exists('EmailQueue')) {
        http_response_code(500);
        echo "EmailQueue unavailable\n";
        exit;
    }
    $queue = new EmailQueue();
    $r = $queue->process($batch);
    echo date('c') . " EMAIL ok sent={$r['sent']} failed={$r['failed']} skipped={$r['skipped']}\n";
} catch (Throwable $e) {
    http_response_code(500);
    error_log('HTTP cron error: ' . $e->getMessage());
    echo "Error: " . $e->getMessage() . "\n";
}
