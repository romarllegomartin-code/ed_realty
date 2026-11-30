<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/documents.php';

require_admin_post('admin.php?tab=inquiries');

$type = input($_POST, 'type');
$filters = report_filters($_POST);
$back = 'admin.php?' . http_build_query(['tab' => 'inquiries'] + $filters);
$inquiryId = null;

if ($type === 'receipt') {
    $inquiry = find_inquiry((int) input($_POST, 'id'));
    if (!$inquiry) {
        flash('error', 'Inquiry not found.');
        redirect($back);
    }
    $inquiryId = (int) $inquiry['id'];
    $content = build_receipt_pdf($inquiry);
    $base = 'Receipt_' . $inquiry['ticket_number'];
    $details = 'Receipt for ticket ' . $inquiry['ticket_number'];
} else {
    $type = 'report';
    $rows = find_inquiries($filters);
    $content = build_report_pdf($rows, filter_summary($filters));
    $base = 'Inquiries_Report';
    $details = substr(filter_summary($filters) . ' (' . count($rows) . ' records)', 0, 490);
}

$fileName = $base . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(2)) . '.pdf';
if (!is_dir(PDF_DIR)) {
    @mkdir(PDF_DIR, 0755, true);
}
$path = PDF_DIR . DIRECTORY_SEPARATOR . $fileName;
if (@file_put_contents($path, $content) === false) {
    flash('error', 'Could not save the PDF. Check that the "inquiries pdf" folder is writable.');
    redirect($back);
}

db()->prepare('INSERT INTO generated_files (file_type, file_name, inquiry_id, details, file_size, created_by) VALUES (?,?,?,?,?,?)')
    ->execute([$type, $fileName, $inquiryId, $details, strlen($content), $_SESSION['user']['username']]);
$fileId = (int) db()->lastInsertId();
log_activity('pdf_saved', $fileName);

flash('success', "PDF saved in the \"inquiries pdf\" folder: $fileName", ['link' => "download.php?id=$fileId", 'link_text' => 'Open PDF']);
redirect($back);
