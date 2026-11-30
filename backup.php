<?php
require_once __DIR__ . '/includes/functions.php';

require_admin_post('admin.php');
set_time_limit(120);
log_activity('database_backup', 'Downloaded a full database backup');

$pdo = db();
$out = "-- ED Realty Inc. database backup " . date('Y-m-d H:i:s') . "\n"
     . "-- To restore: in phpMyAdmin, select the database, then use Import.\n"
     . "SET NAMES utf8mb4;\n\n";
$tables = ['users', 'house_models', 'house_model_history', 'inquiries', 'inquiries_backup', 'sales', 'sales_backup', 'generated_files', 'activity_logs'];
foreach ($tables as $table) {
    $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    $out .= "DROP TABLE IF EXISTS `$table`;\n$create;\n";
    foreach ($pdo->query("SELECT * FROM `$table`") as $row) {
        $values = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
        $out .= "INSERT INTO `$table` (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', $values) . ");\n";
    }
    $out .= "\n";
}

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="ed_realty_backup_' . date('Ymd_His') . '.sql"');
header('Cache-Control: private, no-store');
echo $out;
