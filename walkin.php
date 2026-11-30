<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/inquiry.php';

require_admin();

$models = all_models();
$errors = [];
$old = blank_inquiry();
$old['preferred_at'] = date('Y-m-d\TH:i'); // the client is here now; change it if needed

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin_post('walkin.php');
    foreach ($old as $key => $unused) {
        $old[$key] = input($_POST, $key);
    }
    [$errors, $record] = validate_inquiry($old, array_column($models, null, 'id'), true);
    if (!$errors) {
        try {
            [$id, $ticket] = save_inquiry($record);
            flash('success', "Walk-in client saved. Ticket number: $ticket");
            redirect("process.php?id=$id");
        } catch (PDOException $ex) {
            error_log('Walk-in not saved: ' . $ex->getMessage());
            $errors[] = 'The client could not be saved. Please try again.';
        }
    }
}

page_head('Walk-In Client | ' . COMPANY_NAME, 'admin-page');
admin_header();
?>
<main class="work">
    <?php show_flash(take_flash()); ?>
    <ol class="steps"><li class="current">1. Client Details</li><li>2. Payment</li><li>3. Contract</li></ol>
    <section class="panel">
        <h2>Process a Walk-In Client</h2>
        <?php if ($errors): ?><ul class="errors" role="alert"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <?php inquiry_fields($old, $models, date('Y-m-d\T00:00')); ?>
            <button type="submit" class="btn btn-green btn-process wide">PROCESS</button>
        </form>
    </section>
</main>
<?php page_end();
