<?php
/**
 * MIGRATION 065: requests.created_by_user_id
 *
 * Person A may file a vehicle request for Person B in the same department.
 * user_id stays the actual requester. created_by_user_id is the filer.
 * NULL (existing rows) means self-filed.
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

echo "=== MIGRATION 065: requests.created_by_user_id ===\n\n";

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=%s', $dbHost, $dbName, $dbCharset),
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $has = $pdo->query("SHOW COLUMNS FROM requests LIKE 'created_by_user_id'")->fetch();
    if (!$has) {
        $pdo->exec(
            "ALTER TABLE requests
             ADD COLUMN created_by_user_id INT UNSIGNED NULL DEFAULT NULL
             COMMENT 'User who filed the form; NULL or same as user_id = self-filed'
             AFTER user_id"
        );
        echo "OK requests.created_by_user_id\n";
    } else {
        echo "OK requests.created_by_user_id already exists\n";
    }

    $idx = $pdo->query("SHOW INDEX FROM requests WHERE Key_name = 'idx_requests_created_by'")->fetch();
    if (!$idx) {
        $pdo->exec('ALTER TABLE requests ADD INDEX idx_requests_created_by (created_by_user_id)');
        echo "OK idx_requests_created_by\n";
    } else {
        echo "OK idx_requests_created_by already exists\n";
    }

    $fk = $pdo->query(
        "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'requests'
         AND CONSTRAINT_NAME = 'fk_requests_created_by'"
    )->fetch();
    if (!$fk) {
        $pdo->exec(
            'ALTER TABLE requests
             ADD CONSTRAINT fk_requests_created_by
             FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL'
        );
        echo "OK fk_requests_created_by\n";
    } else {
        echo "OK fk_requests_created_by already exists\n";
    }

    echo "\nMIGRATION 065 complete.\n";
} catch (PDOException $e) {
    echo 'ERROR: ' . $e->getMessage() . "\n";
    exit(1);
}
