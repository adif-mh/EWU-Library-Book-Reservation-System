<?php
declare(strict_types=1);

function db(): mysqli
{
    static $conn = null;
    if ($conn === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = new mysqli('127.0.0.1', 'root', '', '', 3306);
        $conn->query(
            'CREATE DATABASE IF NOT EXISTS library_db
             CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
        $conn->select_db('library_db');
        $conn->set_charset('utf8mb4');
        ensure_schema($conn);
    }
    return $conn;
}

function ensure_schema(mysqli $conn): void
{
    $booksMissing = $conn->query("SHOW TABLES LIKE 'Books'")->num_rows === 0;
    $usersEmpty = !$booksMissing
        && (int) $conn->query('SELECT COUNT(*) FROM Users')->fetch_row()[0] === 0;
    if ($booksMissing || $usersEmpty) {
        run_sql_file($conn, dirname(__DIR__) . '/sql/schema.sql', 'sql/schema.sql');
        run_sql_file($conn, dirname(__DIR__) . '/sql/seed.sql', 'sql/seed.sql');
    }
}

function database_is_empty(): bool
{
    $conn = @new mysqli('127.0.0.1', 'root', '', '', 3306);
    if ($conn->connect_errno) {
        return false;
    }
    $exists = $conn->query("SHOW DATABASES LIKE 'library_db'")->num_rows > 0;
    $empty = true;
    if ($exists) {
        $conn->select_db('library_db');
        $empty = $conn->query("SHOW TABLES LIKE 'Users'")->num_rows === 0
            || (int) $conn->query('SELECT COUNT(*) FROM Users')->fetch_row()[0] === 0;
    }
    $conn->close();
    return !$exists || $empty;
}

function run_sql_file(mysqli $conn, string $path, string $label): void
{
    $sql = file_get_contents($path);
    $sql = (string) preg_replace('/^DELIMITER.*$/m', '', $sql);
    $sql = str_replace('$$', ';', $sql);

    if (!$conn->multi_query($sql)) {
        throw new RuntimeException("Failed to apply $label: " . $conn->error);
    }
    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->more_results() && $conn->next_result());
}

function db_bind(mysqli_stmt $stmt, array $params): void
{
    if ($params === []) {
        return;
    }
    $types = '';
    foreach ($params as $param) {
        $types .= is_int($param) ? 'i' : (is_float($param) ? 'd' : 's');
    }
    $stmt->bind_param($types, ...$params);
}

function db_all(string $sql, array $params = []): array
{
    $stmt = db()->prepare($sql);
    db_bind($stmt, $params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function db_one(string $sql, array $params = []): ?array
{
    $rows = db_all($sql, $params);
    return $rows[0] ?? null;
}

// affected rows; insert_id is valid right after inserts
function db_exec(string $sql, array $params = []): int
{
    $stmt = db()->prepare($sql);
    db_bind($stmt, $params);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

// run $work in a transaction, roll back on any exception
function db_transaction(callable $work): mixed
{
    $conn = db();
    $conn->begin_transaction();
    try {
        $result = $work();
        $conn->commit();
        return $result;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

// error text safe to show the user
function db_error_message(mysqli_sql_exception $e): string
{
    return $e->getCode() === 1644
        ? $e->getMessage()
        : 'Database error: ' . $e->getMessage();
}

// stored procs return values via OUT params / user vars, so drain result sets
function db_call(string $sql, array $params = []): void
{
    $stmt = db()->prepare($sql);
    db_bind($stmt, $params);
    $stmt->execute();
    $stmt->close();
    while (db()->more_results() && db()->next_result()) {
        // drain remaining result sets
    }
}
