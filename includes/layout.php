<?php
function asset(string $path): string
{
    return $path . '?v=' . (filemtime(APP_ROOT . '/' . $path) ?: 1);
}

function page_head(string $title, string $bodyClass = ''): void
{ ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="icon" href="assets/images/logo.png">
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<?php }

function marquee(): void
{ ?>
    <div class="marquee" role="region" aria-label="<?= e(MARQUEE_TEXT) ?>">
        <div class="marquee-track" aria-hidden="true">
            <?php for ($i = 0; $i < 2; $i++): ?>
                <div class="marquee-group"><span><?= e(MARQUEE_TEXT) ?></span><b>◆</b><span><?= e(MARQUEE_TEXT) ?></span><b>◆</b></div>
            <?php endfor; ?>
        </div>
    </div>
<?php }

function date_bar(): void
{ ?>
    <div class="datebar">
        <span id="liveDate" data-now="<?= time() * 1000 ?>" data-zone="<?= e(APP_TIMEZONE) ?>"><?= e(date('l, F j, Y - g:i:s A')) ?></span>
    </div>
<?php }

function show_flash(?array $flash): void
{
    if (!$flash) {
        return;
    } ?>
    <div class="flash flash-<?= e($flash['type']) ?>" role="status">
        <span><?= e($flash['message']) ?></span>
        <?php if (!empty($flash['link'])): ?>
            <a href="<?= e($flash['link']) ?>" target="_blank" rel="noopener"><?= e($flash['link_text']) ?></a>
        <?php endif; ?>
    </div>
<?php }

/** Header for signed-in admin pages: logo, then the marquee directly under it. */
function admin_header(): void
{
    date_bar(); ?>
    <header class="site-header">
        <a href="admin.php" class="brand"><img src="assets/images/logo.png" alt="<?= e(COMPANY_NAME) ?>"></a>
        <nav>
            <a href="index.php">Home Page</a>
            <a href="admin.php?tab=inquiries">Inquiries</a>
            <a class="btn btn-green btn-process" href="walkin.php">PROCESS Walk-In</a>
            <span class="who">Super Admin: <b><?= e($_SESSION['user']['username']) ?></b></span>
            <form method="post" action="admin.php"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="btn btn-gray">Log Out</button></form>
        </nav>
    </header>
    <?php marquee();
}

function page_end(): void
{ ?>
    <script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
<?php }
