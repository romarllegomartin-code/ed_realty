<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/payments.php';

require_admin();

$inquiry = find_inquiry((int) input($_GET, 'id'));
if (!$inquiry) {
    flash('error', 'Inquiry not found.');
    redirect('admin.php?tab=inquiries');
}
$id = (int) $inquiry['id'];
$self = "process.php?id=$id";
$models = all_models();
$modelsById = array_column($models, null, 'id');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin_post($self);
    $action = input($_POST, 'action');

    if ($action === 'void') {
        $sale = active_sale($id);
        $reason = input($_POST, 'void_reason');
        if (!$sale || (int) $sale['id'] !== (int) input($_POST, 'sale_id')) {
            flash('error', 'That payment record is no longer active.');
        } elseif (text_length($reason) < 5 || text_length($reason) > 300) {
            flash('error', 'Please give a reason (5 to 300 characters) to void the record.');
        } else {
            // The record is kept for the audit trail; it is only marked as void.
            db()->beginTransaction();
            db()->prepare("UPDATE sales SET status = 'void', active_inquiry_id = NULL, void_reason = ?, voided_at = ? WHERE id = ?")
                ->execute([$reason, date('Y-m-d H:i:s'), $sale['id']]);
            backup_sale((int) $sale['id'], 'voided');
            log_activity('payment_voided', "{$sale['contract_number']}: $reason");
            db()->commit();
            flash('success', "{$sale['contract_number']} was voided. You can now enter the correct payment.");
        }
        redirect($self);
    }

    if ($action === 'payment') {
        if (active_sale($id)) {
            flash('error', 'This client already has an active payment record.');
            redirect($self);
        }
        [$errors, $payment] = validate_payment($_POST, $modelsById);
        if (!$errors) {
            try {
                $number = save_sale($inquiry, $payment);
                flash('success', "Payment saved. Contract $number is ready to print.");
                redirect($self);
            } catch (PDOException $ex) {
                error_log('Payment not saved: ' . $ex->getMessage());
                $errors[] = 'The payment was not saved. Reload the page and check whether it already exists.';
            }
        }
    }
}

$sale = active_sale($id);
$viewId = (int) input($_GET, 'sale'); // lets the Payments tab open an older, voided record
if ($viewId) {
    $viewed = find_sale($viewId);
    if ($viewed && (int) $viewed['inquiry_id'] === $id) {
        $sale = $viewed;
    }
}
$showPayment = !$sale && (input($_GET, 'step') === 'payment' || $errors);
$step = $sale ? 3 : ($showPayment ? 2 : 1);

// Form values: what was just typed, or sensible starting values.
$defaultModel = isset($modelsById[$inquiry['model_id']]) ? $inquiry['model_id'] : '';
$defaults = [
    'model_id' => $defaultModel, 'contract_price' => $inquiry['model_price'], 'property_location' => '', 'remarks' => '',
    'payment_type' => 'cash', 'cash_amount' => '', 'down_payment' => '', 'eir_annual' => '', 'term_months' => '12',
    'first_due_date' => add_months(date('Y-m-d'), 1),
];
$form = [];
foreach ($defaults as $key => $value) {
    $form[$key] = $_SERVER['REQUEST_METHOD'] === 'POST' ? input($_POST, $key) : (string) $value;
}

page_head('Process Client | ' . COMPANY_NAME, 'admin-page');
admin_header();
?>
<main class="work">
    <?php show_flash(take_flash()); ?>
    <ol class="steps">
        <?php foreach (['Client Details', 'Payment', 'Contract'] as $i => $label): ?>
            <li class="<?= $step === $i + 1 ? 'current' : '' ?>"><?= ($i + 1) . '. ' . $label ?></li>
        <?php endforeach; ?>
    </ol>

    <section class="panel">
        <h2>Client: <?= e($inquiry['full_name']) ?></h2>
        <table class="receipt-table details">
            <tr><th>Ticket Number</th><td><b><?= e($inquiry['ticket_number']) ?></b></td></tr>
            <?php foreach (receipt_rows($inquiry) as $label => $value): ?>
                <tr><th><?= e($label) ?></th><td><?= e($value) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <div class="step-actions">
            <a class="btn btn-light" href="admin.php?tab=inquiries">&larr; Back to Inquiries</a>
            <?php if (!$sale && !$showPayment): ?>
                <a class="btn btn-green btn-lg" href="<?= e($self) ?>&amp;step=payment#payment">PAYMENT</a>
            <?php endif; ?>
        </div>
    </section>

<?php if ($showPayment): ?>
    <section class="panel" id="payment">
        <h2>Payment</h2>
        <?php if ($errors): ?><ul class="errors" role="alert"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <form method="post" action="<?= e($self) ?>#payment" id="paymentForm" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="payment">
            <label>MODEL HOUSE
                <select name="model_id" required>
                    <option value="">-- Select a model --</option>
                    <?php foreach ($models as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" data-price="<?= e($m['price']) ?>" <?= (int) $form['model_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>TOTAL CONTRACT PRICE (PHP) <input type="number" name="contract_price" required min="1000" max="999999999" step="0.01" value="<?= e($form['contract_price']) ?>"></label>
            <label class="wide">PROJECT / BLOCK / LOT (optional) <input type="text" name="property_location" maxlength="200" value="<?= e($form['property_location']) ?>"></label>

            <fieldset class="wide pay-options">
                <legend>PAYMENT OPTION</legend>
                <label><input type="radio" name="payment_type" value="cash" <?= $form['payment_type'] !== 'installment' ? 'checked' : '' ?>> Cash</label>
                <label><input type="radio" name="payment_type" value="installment" <?= $form['payment_type'] === 'installment' ? 'checked' : '' ?>> Down Payment + Monthly Mortgage</label>
            </fieldset>

            <fieldset class="wide pay-group form-grid" data-group="cash">
                <label>CASH AMOUNT (PHP) <input type="number" name="cash_amount" required min="1000" max="999999999" step="0.01" value="<?= e($form['cash_amount']) ?>"></label>
                <div class="result"><span>Change</span><b id="changeOut">-</b></div>
            </fieldset>

            <fieldset class="wide pay-group form-grid" data-group="installment">
                <label>DOWN PAYMENT (PHP) <input type="number" name="down_payment" required min="1" max="999999999" step="0.01" value="<?= e($form['down_payment']) ?>"></label>
                <label>INTEREST RATE - EIR (% per year) <input type="number" name="eir_annual" required min="0" max="36" step="0.001" value="<?= e($form['eir_annual']) ?>"></label>
                <label>MONTHS TERM
                    <select name="term_months" required>
                        <?php for ($n = 3; $n <= 300; $n++): ?>
                            <option value="<?= $n ?>" <?= (int) $form['term_months'] === $n ? 'selected' : '' ?>><?= $n ?> months<?= $n % 12 === 0 ? ' (' . ($n / 12) . ($n === 12 ? ' year)' : ' years)') : '' ?></option>
                        <?php endfor; ?>
                    </select>
                </label>
                <label>FIRST MONTHLY DUE DATE <input type="date" name="first_due_date" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" value="<?= e($form['first_due_date']) ?>"></label>
                <div class="wide summary" aria-live="polite">
                    <div class="result"><span>Amount Financed</span><b id="loanOut">-</b></div>
                    <div class="result main"><span>Monthly Amortization</span><b id="monthlyOut">-</b></div>
                    <div class="result"><span>Total Interest (estimate)</span><b id="interestOut">-</b></div>
                </div>
            </fieldset>

            <label class="wide">SPECIAL CONDITIONS FOR THE CONTRACT (optional) <textarea name="remarks" rows="3" maxlength="600"><?= e($form['remarks']) ?></textarea></label>
            <p class="wide hint">Check all amounts before saving. A saved record cannot be edited; it can be voided and entered again.</p>
            <button type="submit" class="btn btn-green btn-lg wide">Save Payment</button>
        </form>
    </section>
<?php endif; ?>

<?php if ($sale): $void = $sale['status'] === 'void'; ?>
    <section class="panel" id="contract">
        <h2>Payment Record <?= e($sale['contract_number']) ?>
            <span class="badge <?= $void ? 'badge-red' : 'badge-green' ?>"><?= $void ? 'VOID' : 'ACTIVE' ?></span></h2>
        <table class="receipt-table details">
            <tr><th>Model House</th><td><?= e($sale['model_name']) ?></td></tr>
            <?php if ($sale['property_location'] !== ''): ?><tr><th>Project / Block / Lot</th><td><?= e($sale['property_location']) ?></td></tr><?php endif; ?>
            <?php foreach (payment_rows($sale) as $label => $value): ?>
                <tr><th><?= e($label) ?></th><td><?= e($value) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($void): ?><tr><th>Void Reason</th><td><?= e($sale['void_reason']) ?></td></tr><?php endif; ?>
        </table>

        <?php if (!$void): ?>
        <div class="step-actions">
            <form method="post" action="contract.php" target="_blank">
                <?= csrf_field() ?><input type="hidden" name="sale_id" value="<?= (int) $sale['id'] ?>"><input type="hidden" name="mode" value="print">
                <button class="btn btn-gold btn-lg">PRINT CONTRACT</button>
            </form>
            <form method="post" action="contract.php">
                <?= csrf_field() ?><input type="hidden" name="sale_id" value="<?= (int) $sale['id'] ?>"><input type="hidden" name="mode" value="save">
                <button class="btn btn-green btn-lg">Save Contract as PDF</button>
            </form>
        </div>
        <p class="hint">Paper: <b>8.5 x 13 inches, portrait</b>. In the print window choose that paper size (often called Folio or Long) and print at 100% / Actual size. A copy of each generated contract is kept in the "inquiries pdf" folder.</p>
        <details class="void-box">
            <summary>Made a mistake? Void this payment record</summary>
            <form method="post" action="<?= e($self) ?>" data-confirm="Void this payment record? It will stay in the history, marked as VOID.">
                <?= csrf_field() ?><input type="hidden" name="action" value="void"><input type="hidden" name="sale_id" value="<?= (int) $sale['id'] ?>">
                <label>Reason <input type="text" name="void_reason" required minlength="5" maxlength="300"></label>
                <button class="btn btn-gray btn-sm">Void Record</button>
            </form>
        </details>
        <?php endif; ?>
    </section>
<?php endif; ?>
</main>
<?php page_end();
