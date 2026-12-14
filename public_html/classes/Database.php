<?php
/**
 * LOKA - Database Class
 * 
 * PDO Singleton wrapper for database operations
 */

class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;

    private const ALLOWED_TABLES = [
        'users',
        'requests',
        'vehicles',
        'drivers',
        'vehicle_types',
        'departments',
        'notifications',
        'approval_workflow',
        'approvals',
        'saved_workflows',
        'request_passengers',
        'email_queue',
        'rate_limits',
        'security_logs',
        'settings',
        'trip_tickets',
        'remember_tokens',
        'audit_logs',
        'schema_migrations',
        'password_reset_tokens',
        'maintenance_requests',
        'assignment_history',
        'vehicle_care_assignments',
        'vehicle_care_schedules',
        'gas_vouchers',
        'gas_stations',
        'gas_voucher_signatories',
        'gas_voucher_reports',
        'sms_logs',
        'user_badge_acks',
        'vehicle_observations',
        'vehicle_observation_photos',
        'trip_confirmations',
        'driver_evaluations',
        'motorpool_driver_evaluations',
        'ob_requests',
        'ob_approvals',
        'ob_request_participants',
        'user_channel_bindings',
        'channel_link_tokens',
        'channel_logs',
        'vehicle_repair_entries',
        'vehicle_repair_items',
        'trip_gps_points'
    ];

    private function __construct()
    {
        $dsn = sprintf(
            "mysql:host=%s;dbname=%s;charset=%s",
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        try {
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, DB_OPTIONS);
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            die("Database connection failed. Please check configuration.");
        }
    }

    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    /**
     * Execute a query and return statement
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Fetch single row
     */
    public function fetch(string $sql, array $params = []): ?object
    {
        $stmt = $this->query($sql, $params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Fetch all rows as objects
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Fetch all rows as arrays
     */
    public function fetchAllArray(string $sql, array $params = []): array
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch single column value
     */
    public function fetchColumn(string $sql, array $params = []): mixed
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchColumn();
    }

    /**
     * Insert and return last insert ID
     */
    public function insert(string $table, array $data): int
    {
        $this->validateTableName($table);
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        
        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
        $this->query($sql, array_values($data));
        
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Update records
     */
    public function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $this->validateTableName($table);
        $set = implode(' = ?, ', array_keys($data)) . ' = ?';
        $sql = "UPDATE {$table} SET {$set} WHERE {$where}";
        
        $params = array_merge(array_values($data), $whereParams);
        $stmt = $this->query($sql, $params);
        
        return $stmt->rowCount();
    }

    /**
     * Delete records
     */
    public function delete(string $table, string $where, array $params = []): int
    {
        $this->validateTableName($table);
        $sql = "DELETE FROM {$table} WHERE {$where}";
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * Soft delete (set deleted_at)
     */
    public function softDelete(string $table, string $where, array $params = []): int
    {
        $this->validateTableName($table);
        return $this->update($table, ['deleted_at' => date(DATETIME_FORMAT)], $where, $params);
    }

    /**
     * Begin transaction
     */
    public function beginTransaction(): bool
    {
        return $this->pdo->beginTransaction();
    }

    /**
     * Commit transaction
     */
    public function commit(): bool
    {
        return $this->pdo->commit();
    }

    /**
     * Rollback transaction
     */
    public function rollback(): bool
    {
        return $this->pdo->rollBack();
    }

    /**
     * Check if currently in a transaction
     */
    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * Get row count
     */
    public function count(string $table, string $where = '1=1', array $params = []): int
    {
        $this->validateTableName($table);
        $sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        return (int) $this->fetchColumn($sql, $params);
    }

    // Prevent cloning
    private function __clone() {}

    // Prevent unserialization
    public function __wakeup()
    {
        throw new Exception("Cannot unserialize singleton");
    }

    /**
     * Validate table name against whitelist
     */
    private function validateTableName(string $table): void
    {
        if (!in_array($table, self::ALLOWED_TABLES, true)) {
            throw new InvalidArgumentException("Invalid table name: {$table}");
        }
    }
}
