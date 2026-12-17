<?php
/**
 * MIGRATION 072: Motorpool staff evaluations of drivers.
 *
 * New table only. Does not alter driver_evaluations or historical passenger
 * ratings. Same 4 categories as passenger evals; one row per staff member
 * per driver per calendar month.
 */

require __DIR__ . '/_load_env.php';
$dbHost = 'localhost';
$dbName = 'old_loka_db';
$dbUser = 'root';
$dbPass = '';
$dbCharset = 'utf8mb4';

if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }
        $name = trim($parts[0]);
        $value = trim($parts[1], " \t\"'");
        if ($name === 'DB_HOST') {
            $dbHost = $value;
        } elseif ($name === 'DB_DATABASE' || $name === 'DB_NAME') {
            $dbName = $value;
        } elseif ($name === 'DB_USERNAME' || $name === 'DB_USER') {
            $dbUser = $value;
        } elseif ($name === 'DB_PASSWORD') {
            $dbPass = $value;
        } elseif ($name === 'DB_CHARSET') {
            $dbCharset = $value;
        }
    }
}

echo "=== MIGRATION 072: motorpool_driver_evaluations ===\n\n";

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=%s', $dbHost, $dbName, $dbCharset),
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS motorpool_driver_evaluations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            driver_id INT UNSIGNED NOT NULL,
            evaluator_user_id INT UNSIGNED NOT NULL,
            period_ym CHAR(7) NOT NULL,
            rating_cleanliness TINYINT UNSIGNED NOT NULL,
            rating_behavior TINYINT UNSIGNED NOT NULL,
            rating_appearance TINYINT UNSIGNED NOT NULL,
            rating_safety TINYINT UNSIGNED NOT NULL,
            overall DECIMAL(3,2) NOT NULL,
            remarks TEXT NULL,
            submitted_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_mp_driver_eval (driver_id, evaluator_user_id, period_ym),
            KEY idx_mp_eval_period (period_ym),
            KEY idx_mp_eval_driver (driver_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "OK motorpool_driver_evaluations\n";
    echo "MIGRATION 072 complete.\n";
} catch (Exception $e) {
    echo 'FAILED: ' . $e->getMessage() . "\n";
    exit(1);
}
