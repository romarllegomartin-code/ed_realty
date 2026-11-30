<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/contract.php';

require_admin_post('admin.php?tab=payments');

$sale = find_sale((int) input($_POST, 'sale_id'));
if (!$sale || $sale['status'] !== 'active') {
    flash('error', 'An active payment record is needed to generate a contract.');
    redirect('admin.php?tab=payments');
}
$mode = input($_POST, 'mode') === 'save' ? 'save' : 'print';
$content = build_contract_pdf($sale);
$fileName = 'Contract_' . $sale['contract_number'] . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(2)) . '.pdf';
if (!is_dir(PDF_DIR)) {
    @mkdir(PDF_DIR, 0755, true);
}
if (@file_put_contents(PDF_DIR . DIRECTORY_SEPARATOR . $fileName, $content) === false) {
    flash('error', 'Could not save the contract. Check that the "inquiries pdf" folder is writable.');
    redirect('process.php?id=' . (int) $sale['inquiry_id']);
}
db()->prepare('INSERT INTO generated_files (file_type, file_name, inquiry_id, details, file_size, created_by) VALUES (?,?,?,?,?,?)')
    ->execute(['contract', $fileName, $sale['inquiry_id'], 'Contract ' . $sale['contract_number'], strlen($content), $_SESSION['user']['username']]);
$fileId = (int) db()->lastInsertId();
log_activity($mode === 'save' ? 'contract_saved' : 'contract_print_view', $fileName);

// "print" opens the PDF in the browser; "save" downloads it.
redirect("download.php?id=$fileId" . ($mode === 'save' ? '&dl=1' : ''));
