<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';

$type = input($_GET, 'type') === 'receipt' ? 'receipt' : 'report';

if ($type === 'receipt') {
    $id = (int) input($_GET, 'id');
    // A guest may print only the inquiry submitted from their own browser session.
    if (!is_admin() && !in_array($id, $_SESSION['my_inquiries'] ?? [], true)) {
        redirect('index.php');
    }
    $inquiry = find_inquiry($id);
    if (!$inquiry) {
        http_response_code(404);
        exit('Inquiry not found.');
    }
    log_activity('receipt_print_view', 'Ticket ' . $inquiry['ticket_number']);
    $title = 'Inquiry Receipt ' . $inquiry['ticket_number'];
} else {
    require_admin();
    $filters = report_filters($_GET);
    $rows = find_inquiries($filters);
    log_activity('report_print_view', filter_summary($filters) . ' (' . count($rows) . ' records)');
    $title = 'Customer Inquiries Report';
}

page_head($title, 'print-page ' . $type);
if ($type === 'report') {
    echo '<style>@page { size: A4 landscape; }</style>';
}
?>
<div class="print-toolbar no-print">
    <button type="button" class="btn btn-navy" data-print>Print</button>
    <button type="button" class="btn btn-light" data-close-window>Close</button>
</div>
<div class="sheet">
    <div class="sheet-head">
        <img src="assets/images/logo.png" alt="<?= e(COMPANY_NAME) ?>">
        <div>
            <h1><?= $type === 'receipt' ? 'INQUIRY RECEIPT' : 'CUSTOMER INQUIRIES REPORT' ?></h1>
            <p><?= e(COMPANY_PHONE) ?> | <?= e(COMPANY_EMAIL) ?><br>Office: <?= e(COMPANY_LOCATION) ?></p>
        </div>
    </div>
<?php if ($type === 'receipt'): ?>
    <div class="ticket-band">TICKET NUMBER<b><?= e($inquiry['ticket_number']) ?></b></div>
    <table class="receipt-table">
        <?php foreach (receipt_rows($inquiry) as $label => $value): ?>
            <tr><th><?= e($label) ?></th><td><?= e($value) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <p class="disclaimer">This receipt acknowledges your inquiry. It is not an official receipt of payment, a reservation, or a price guarantee.</p>
    <div class="signature">Authorized Representative</div>
<?php else: ?>
    <p><?= e(filter_summary($filters)) ?> | Total records: <?= count($rows) ?></p>
    <table>
        <thead><tr><th>Ticket No.</th><th>Submitted</th><th>Name</th><th>Age</th><th>Complete Address</th><th>Contact No.</th><th>E-mail</th><th>Model House</th><th>Best Time to Reach</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <?php foreach ([$r['ticket_number'], nice_date($r['created_at']), $r['full_name'], $r['age'], $r['address'], $r['contact_number'], $r['email'], $r['model_name'], nice_date($r['preferred_at'])] as $cell): ?>
                    <td><?= e($cell) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="9">No inquiries match the selected filters.</td></tr><?php endif; ?>
        </tbody>
    </table>
<?php endif; ?>
    <p class="generated">Printed from <?= e(COMPANY_NAME) ?> on <?= e(date('M j, Y g:i A')) ?></p>
</div>
<?php page_end();
