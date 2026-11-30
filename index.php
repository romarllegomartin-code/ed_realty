<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/inquiry.php';

$models = all_models();
$modelsById = array_column($models, null, 'id');
$errors = [];
$old = blank_inquiry();

// ---------- Save a customer inquiry ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input($_POST, 'action') === 'inquire') {
    foreach ($old as $key => $unused) {
        $old[$key] = input($_POST, $key);
    }
    if (!csrf_valid()) {
        $errors[] = 'The form expired. Please press Submit again.';
    }
    if (input($_POST, 'website') !== '') { // hidden spam trap
        $errors[] = 'Your inquiry could not be sent.';
    }
    [$fieldErrors, $record] = validate_inquiry($old, $modelsById);
    $errors = array_merge($errors, $fieldErrors);

    if (!$errors) {
        try {
            [$id, $ticket] = save_inquiry($record);
            $_SESSION['my_inquiries'][] = $id;
            $_SESSION['success'] = ['id' => $id, 'ticket' => $ticket];
            redirect('index.php');
        } catch (PDOException $ex) {
            error_log('Inquiry not saved: ' . $ex->getMessage());
            $errors[] = 'We could not save your inquiry. Please try again.';
        }
    }
}

$success = $_SESSION['success'] ?? null;
unset($_SESSION['success']);
$admin = is_admin();

page_head(COMPANY_NAME . ' | Homes in ' . COMPANY_LOCATION);
date_bar();
?>
<?php if ($admin): ?>
<div class="adminbar">
    <span>Signed in as <b><?= e($_SESSION['user']['username']) ?></b> (Super Admin)</span>
    <span class="adminbar-actions">
        <a class="btn btn-green btn-sm" href="walkin.php">PROCESS Walk-In</a>
        <a class="btn btn-gold btn-sm" href="admin.php?tab=inquiries">Inquiries</a>
        <a class="btn btn-light btn-sm" href="admin.php?tab=activity">Dashboard</a>
        <form method="post" action="admin.php"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="btn btn-gray btn-sm">Log Out</button></form>
    </span>
</div>
<?php endif; ?>

<header class="site-header">
    <a href="index.php" class="brand"><img src="assets/images/logo.png" alt="<?= e(COMPANY_NAME) ?>"></a>
    <nav>
        <a href="#home">Home</a>
        <a href="#models">Model Houses</a>
        <a href="#contact">Contact</a>
        <?php if ($admin): ?><a class="btn btn-green btn-process" href="walkin.php">PROCESS</a><?php endif; ?>
        <?php if (!$admin): ?><button type="button" class="btn btn-green" data-inquire>Inquire</button><?php endif; ?>
    </nav>
</header>
<?php marquee(); ?>

<?php show_flash(take_flash()); ?>

<main>
    <section class="hero" id="home">
        <div class="hero-text">
            <h1>Find the home that fits your family in <em><?= e(COMPANY_LOCATION) ?></em></h1>
            <p>From starter rowhouses to grand family residences. Browse our model houses and tell us the best time to reach you.</p>
            <a class="btn btn-gold" href="#models">View Model Houses</a>
            <?php if (!$admin): ?><button type="button" class="btn btn-green" data-inquire>Inquire Now</button>
            <?php else: ?><a class="btn btn-green" href="walkin.php">PROCESS Walk-In Client</a><?php endif; ?>
        </div>
    </section>

    <section class="models" id="models">
        <h2>Our Model Houses</h2>
        <p class="section-note">Prices and specifications may change. Please inquire for current details.</p>
        <div class="grid">
        <?php foreach ($models as $m): $id = (int) $m['id']; ?>
            <article class="card" id="model-<?= $id ?>">
                <div class="card-photo">
                    <img src="<?= e(photo_url($m['photo'])) ?>" alt="<?= e($m['name']) ?>">
                </div>
                <div class="card-body">
                    <div class="view">
                        <h3><?= e($m['name']) ?></h3>
                        <p class="desc"><?= nl2br(e($m['description'])) ?></p>
                        <p class="price"><?= e(peso($m['price'])) ?></p>
                    </div>
                    <?php if ($admin): ?>
                    <form class="model-form" method="post" action="update_model.php" enctype="multipart/form-data" data-max="<?= MAX_PHOTO_BYTES ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="edit_details" value="0">
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" hidden>
                        <fieldset class="edit-fields" hidden disabled>
                            <label>Model name <input type="text" name="name" maxlength="100" required value="<?= e($m['name']) ?>"></label>
                            <label>Description <textarea name="description" rows="5" maxlength="1000" required><?= e($m['description']) ?></textarea></label>
                            <label>Price (PHP) <input type="number" name="price" min="1" max="999999999" step="0.01" required value="<?= e($m['price']) ?>"></label>
                        </fieldset>
                        <p class="file-note" hidden></p>
                        <div class="card-actions">
                            <button type="button" class="btn btn-navy btn-sm" data-change-photo>Change Photo</button>
                            <button type="button" class="btn btn-gray btn-sm" data-edit>Edit</button>
                            <button type="submit" class="btn btn-green btn-sm" data-save hidden>Save</button>
                            <button type="button" class="btn btn-light btn-sm" data-cancel hidden>Cancel</button>
                        </div>
                    </form>
                    <?php else: ?>
                    <button type="button" class="btn btn-green btn-block" data-inquire="<?= $id ?>">Inquire</button>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
</main>

<footer class="site-footer" id="contact">
    <img src="assets/images/logo.png" alt="<?= e(COMPANY_NAME) ?>">
    <div>
        <h3>Contact Us</h3>
        <p>Phone: <?= e(COMPANY_PHONE) ?><br>Email: <a href="mailto:<?= e(COMPANY_EMAIL) ?>"><?= e(COMPANY_EMAIL) ?></a><br>Office: <?= e(COMPANY_LOCATION) ?></p>
    </div>
    <p class="copyright">&copy; <?= date('Y') ?> <?= e(COMPANY_NAME) ?> All rights reserved.</p>
</footer>

<?php if (!$admin): ?>
<div class="modal<?= $errors ? ' open' : '' ?>" id="inquiryModal">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="inquiryTitle">
        <button type="button" class="modal-close" data-close aria-label="Close">&times;</button>
        <h2 id="inquiryTitle">Inquire About a Home</h2>
        <?php if ($errors): ?>
            <ul class="errors" role="alert"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <form method="post" action="index.php" id="inquiryForm" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="inquire">
            <input type="text" name="website" class="trap" tabindex="-1" autocomplete="off" aria-hidden="true">
            <?php inquiry_fields($old, $models, date('Y-m-d\TH:i')); ?>
            <p class="wide hint">Times are in Philippine time. We use your details only to respond to this inquiry.</p>
            <button type="submit" class="btn btn-green wide">Submit</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="modal open" id="successModal">
    <div class="modal-box success-box" role="dialog" aria-modal="true">
        <button type="button" class="modal-close" data-close aria-label="Close">&times;</button>
        <div class="check">✓</div>
        <h2>Thank you! Your inquiry was submitted.</h2>
        <p>Your ticket number is</p>
        <p class="ticket"><?= e($success['ticket']) ?></p>
        <p>Please keep it for reference.</p>
        <a class="btn btn-navy" target="_blank" rel="noopener" href="print.php?type=receipt&amp;id=<?= (int) $success['id'] ?>">Print My Receipt</a>
        <button type="button" class="btn btn-light" data-close>Close</button>
    </div>
</div>
<?php endif; ?>
<?php page_end();
