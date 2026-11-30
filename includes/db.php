<?php
/** Returns a shared PDO connection. Creates the database and tables on first run. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $server = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';

    try {
        try {
            $conn = new PDO($server . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            if ((int) $e->getCode() !== 1049) { // 1049 = unknown database
                throw $e;
            }
            $conn = new PDO($server, DB_USER, DB_PASS, $options);
            $conn->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $conn->exec('USE `' . DB_NAME . '`');
        }
        $conn->exec("SET time_zone = '" . DB_TIMEZONE . "'");

        // First run, or a database made by an earlier version: create what is missing.
        // Existing records are never deleted or overwritten.
        if (!schema_ready($conn)) {
            install_schema($conn);
            if (!query_works($conn, 'SELECT source FROM inquiries LIMIT 1')) {
                $conn->exec("ALTER TABLE inquiries ADD COLUMN source VARCHAR(10) NOT NULL DEFAULT 'online'");
            }
        }
    } catch (PDOException $e) {
        error_log('ED Realty database error: ' . $e->getMessage());
        http_response_code(500);
        exit('<!doctype html><meta charset="utf-8"><title>Database not connected</title>'
            . '<div style="font-family:Arial;max-width:560px;margin:60px auto;line-height:1.6">'
            . '<h2 style="color:#0b2559">Database not connected</h2>'
            . '<p>Open the <b>XAMPP Control Panel</b>, start <b>Apache</b> and <b>MySQL</b>, then refresh this page.</p>'
            . '<p>If MySQL is already running, check the settings in <code>includes/config.php</code>. '
            . 'Technical details are in the Apache error log.</p></div>');
    }

    return $pdo = $conn;
}

function query_works(PDO $conn, string $sql): bool
{
    try {
        $conn->query($sql)->closeCursor();
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

function schema_ready(PDO $conn): bool
{
    // The users table is seeded last, so a missing admin means setup is incomplete.
    return query_works($conn, 'SELECT source FROM inquiries LIMIT 1')
        && query_works($conn, 'SELECT id FROM sales LIMIT 1')
        && query_works($conn, 'SELECT id FROM sales_backup LIMIT 1')
        && query_works($conn, 'SELECT id FROM users LIMIT 1')
        && (int) $conn->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
}

function install_schema(PDO $conn): void
{
    $sql = file_get_contents(APP_ROOT . '/database/ed_realty.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*(\r\n|\n|$)/', $sql) as $statement) {
        $statement = trim($statement);
        // The database is already selected using DB_NAME from config.php.
        if ($statement === '' || preg_match('/^(CREATE DATABASE|USE)\b/i', $statement)) {
            continue;
        }
        $conn->exec($statement);
    }
}
