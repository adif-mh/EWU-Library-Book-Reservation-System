<?php
declare(strict_types=1);

/**
 * Rebuild library_db from sql/schema.sql + sql/seed.sql.
 *
 * Usage: php tools\migrate.php  (XAMPP: C:\xampp\php\php.exe tools\migrate.php)
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// schema.sql drops and recreates every table itself; dropping the whole
// database fails when orphan files are left in the datadir
$conn = new mysqli('127.0.0.1', 'root', '', '', 3306);
$conn->query('CREATE DATABASE IF NOT EXISTS library_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$conn->select_db('library_db');
$conn->set_charset('utf8mb4');

require __DIR__ . '/../app/database.php';
run_sql_file($conn, dirname(__DIR__) . '/sql/schema.sql', 'sql/schema.sql');
run_sql_file($conn, dirname(__DIR__) . '/sql/seed.sql', 'sql/seed.sql');

echo "library_db rebuilt from schema.sql and seed.sql\n";
