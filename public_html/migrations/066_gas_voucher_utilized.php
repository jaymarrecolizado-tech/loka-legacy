<?php
/**
 * MIGRATION 066: gas voucher mark-as-used (receipt + actual liters).
 */

require __DIR__ . '/_load_env.php';
$dbHost = 'localhost';
$dbName = 'old_loka_db';
$dbUser = 'root';
$dbPass = '';
$dbCharset = 'utf8mb4';

if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) continue;
        $name = trim($parts[0]);
        $value = trim($parts[1], " \t\"'");
        if ($name === 'DB_HOST') $dbHost = $value;
        elseif ($name === 'DB_DATABASE' || $name === 'DB_NAME') $dbName = $value;
        elseif ($name === 'DB_USERNAME' || $name === 'DB_USER') $dbUser = $value;
        elseif ($name === 'DB_PASSWORD') $dbPass = $value;
        elseif ($name === 'DB_CHARSET') $dbCharset = $value;
    }
}

echo "=== MIGRATION 066: gas voucher utilized ===\n\n";

try {
    $pdo = new PDO(
        sprintf("mysql:host=%s;dbname=%s;charset=%s", $dbHost, $dbName, $dbCharset),
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $cols = [
        'actual_liters' => "DECIMAL(10,2) NULL DEFAULT NULL COMMENT 'Liters from returned receipt' AFTER quantity",
        'receipt_path' => "VARCHAR(255) NULL DEFAULT NULL COMMENT 'Returned receipt photo/PDF' AFTER actual_liters",
        'utilized_at' => "DATETIME NULL DEFAULT NULL COMMENT 'When Motorpool/Approver marked used' AFTER date_withdrawn",
        'utilized_by' => "INT UNSIGNED NULL DEFAULT NULL COMMENT 'User who verified the returned receipt' AFTER utilized_at",
    ];
    foreach ($cols as $name => $def) {
        $has = $pdo->query("SHOW COLUMNS FROM gas_vouchers LIKE " . $pdo->quote($name))->fetch();
        if (!$has) {
            $pdo->exec("ALTER TABLE gas_vouchers ADD COLUMN {$name} {$def}");
            echo "OK {$name}\n";
        } else {
            echo "OK {$name} already exists\n";
        }
    }

    $idx = $pdo->query("SHOW INDEX FROM gas_vouchers WHERE Key_name = 'idx_gv_utilized_at'")->fetch();
    if (!$idx) {
        $pdo->exec("ALTER TABLE gas_vouchers ADD INDEX idx_gv_utilized_at (utilized_at)");
        echo "OK idx_gv_utilized_at\n";
    } else {
        echo "OK idx_gv_utilized_at already exists\n";
    }

    $fk = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_vouchers'
        AND CONSTRAINT_NAME = 'fk_gv_utilized_by'")->fetch();
    if (!$fk) {
        $pdo->exec(
            "ALTER TABLE gas_vouchers
             ADD CONSTRAINT fk_gv_utilized_by FOREIGN KEY (utilized_by) REFERENCES users(id) ON DELETE SET NULL"
        );
        echo "OK fk_gv_utilized_by\n";
    } else {
        echo "OK fk_gv_utilized_by already exists\n";
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS gas_voucher_used_settings (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            auto_saturday TINYINT(1) NOT NULL DEFAULT 1,
            updated_by INT UNSIGNED NULL DEFAULT NULL,
            updated_at DATETIME NULL DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    echo "OK gas_voucher_used_settings\n";
    $pdo->exec("INSERT IGNORE INTO gas_voucher_used_settings (id, auto_saturday) VALUES (1, 1)");

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS gas_voucher_weekly_sends (
            week_end DATE NOT NULL PRIMARY KEY,
            sent_at DATETIME NOT NULL,
            queued INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    echo "OK gas_voucher_weekly_sends\n";

    echo "\nMIGRATION 066 complete.\n";
} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
