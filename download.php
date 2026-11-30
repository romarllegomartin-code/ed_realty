<?php
require_once __DIR__ . '/includes/functions.php';

require_admin(); // The PDF folder holds private customer data.

$stmt = db()->prepare('SELECT file_name FROM generated_files WHERE id = ?');
$stmt->execute([(int) input($_GET, 'id')]);
$name = $stmt->fetchColumn();
$path = $name ? PDF_DIR . DIRECTORY_SEPARATOR . basename($name) : '';
if (!$name || !is_file($path)) {
    http_response_code(404);
    exit('PDF not found. It may have been moved or deleted from the "inquiries pdf" folder.');
}
log_activity('pdf_opened', basename($name));
header('Content-Type: application/pdf');
$disposition = input($_GET, 'dl') === '1' ? 'attachment' : 'inline';
header('Content-Disposition: ' . $disposition . '; filename="' . basename($name) . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
readfile($path);
