<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';

const MAX_FAILED_LOGINS = 5;
$loginError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input($_POST, 'action');
    if (!csrf_valid()) {
        flash('error', 'The form expired. Please try again.');
        redirect('admin.php');
    }
    if ($action === 'logout') {
        if (is_admin()) {
            log_activity('logout', 'Super Admin signed out');
        }
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('admin.php');
    }
    if ($action === 'login') {
        $username = substr(input($_POST, 'username'), 0, 60);
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

        $stmt = db()->prepare("SELECT COUNT(*) FROM activity_logs WHERE action = 'login_failed' AND ip_address = ? AND created_at > ?");
        $stmt->execute([client_ip(), date('Y-m-d H:i:s', time() - 900)]);

        if ((int) $stmt->fetchColumn() >= MAX_FAILED_LOGINS) {
            $loginError = 'Too many failed attempts. Please wait 15 minutes and try again.';
        } else {
            $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user'] = ['username' => $user['username'], 'role' => $user['role']];
                $_SESSION['last_seen'] = time();
                db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $user['id']]);
                log_activity('login', 'Super Admin signed in');
                redirect('admin.php');
            }
            log_activity('login_failed', 'Failed sign-in attempt', $username ?: '(blank)');
            $loginError = 'Incorrect username or password.';
        }
    }
}

// ---------- Sign-in screen (this page is not linked from the guest website) ----------
if (!is_admin()) {
    page_head('Admin Sign In | ' . COMPANY_NAME, 'login-page');
    date_bar();
    ?>
    <header class="site-header login-header"><a href="index.php" class="brand"><img src="assets/images/logo.png" alt="<?= e(COMPANY_NAME) ?>"></a></header>
    <?php marquee(); ?>
    <main class="login-wrap">
        <form method="post" class="login-card">
            <h1>Super Admin Sign In</h1>
            <?php show_flash(take_flash()); ?>
            <?php if ($loginError): ?><div class="flash flash-error" role="alert"><?= e($loginError) ?></div><?php endif; ?>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label>Username <input type="text" name="username" required autocomplete="username" autofocus></label>
            <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
            <button type="submit" class="btn btn-navy btn-block">Sign In</button>
            <a href="index.php">&larr; Back to website</a>
        </form>
    </main>
    <?php
    page_end();
    exit;
}

// ---------- Dashboard ----------
$tabs = ['inquiries' => 'Inquiries', 'payments' => 'Payments', 'activity' => 'Activity Log', 'files' => 'Saved PDFs', 'history' => 'Model History'];
$tab = input($_GET, 'tab');
if (!isset($tabs[$tab])) {
    $tab = 'inquiries';
}
$count = fn(string $table) => (int) db()->query("SELECT COUNT(*) FROM $table")->fetchColumn();
$stmt = db()->prepare('SELECT COUNT(*) FROM inquiries WHERE created_at >= ?');
$stmt->execute([date('Y-m-d 00:00:00')]);
$today = (int) $stmt->fetchColumn();

page_head('Dashboard | ' . COMPANY_NAME, 'admin-page');
admin_header();
?>
<main class="dashboard">
    <?php show_flash(take_flash()); ?>
    <div class="stats">
        <div><b><?= $count('inquiries') ?></b>Total inquiries</div>
        <div><b><?= $today ?></b>Inquiries today</div>
        <div><b><?= $count('house_models') ?></b>Model houses</div>
        <div><b><?= $count('generated_files') ?></b>Saved PDFs</div>
    </div>
    <div class="tabs">
        <?php foreach ($tabs as $key => $label): ?>
            <a class="btn <?= $tab === $key ? 'btn-navy' : 'btn-light' ?>" href="admin.php?tab=<?= $key ?>"><?= $label ?></a>
        <?php endforeach; ?>
        <a class="btn btn-gold" href="index.php#models">Manage Model Houses</a>
        <form method="post" action="backup.php"><?= csrf_field() ?><button class="btn btn-green">Download Database Backup</button></form>
    </div>

<?php if ($tab === 'inquiries'):
    $filters = report_filters($_GET);
    $rows = find_inquiries($filters);
    if (isset($_GET['generate'])) {
        log_activity('report_generated', filter_summary($filters) . ' (' . count($rows) . ' records)');
    }
    // Clients that already have an active payment record: inquiry ID => contract number
    $processed = db()->query("SELECT inquiry_id, contract_number FROM sales WHERE status = 'active'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $query = http_build_query(['type' => 'report'] + $filters);
    ?>
    <section class="panel">
        <h2>Customer Inquiries</h2>
        <form method="get" class="filters">
            <input type="hidden" name="tab" value="inquiries">
            <label>From <input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
            <label>To <input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
            <label>Model House
                <select name="model">
                    <option value="0">All models</option>
                    <?php foreach (all_models() as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= (int) $filters['model'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Search <input type="search" name="q" placeholder="Ticket, name, email..." value="<?= e($filters['q']) ?>"></label>
            <button class="btn btn-navy" name="generate" value="1">Generate</button>
            <a class="btn btn-light" href="admin.php?tab=inquiries">Reset</a>
        </form>
        <div class="report-actions">
            <span><b><?= count($rows) ?></b> record(s): <?= e(filter_summary($filters)) ?></span>
            <a class="btn btn-gold btn-sm" target="_blank" rel="noopener" href="print.php?<?= e($query) ?>">Print Report</a>
            <form method="post" action="save_pdf.php">
                <?= csrf_field() ?>
                <input type="hidden" name="type" value="report">
                <?php foreach ($filters as $key => $value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
                <button class="btn btn-green btn-sm">Save Report as PDF</button>
            </form>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Ticket No.</th><th>Submitted</th><th>Name</th><th>Age</th><th>Complete Address</th><th>Contact No.</th><th>E-mail</th><th>Model House</th><th>Best Time to Reach</th><th>Process</th><th>Receipt</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><b><?= e($r['ticket_number']) ?></b><?php if ($r['source'] === 'walk-in'): ?><br><span class="badge badge-gold">Walk-In</span><?php endif; ?></td>
                        <td><?= e(nice_date($r['created_at'])) ?></td>
                        <td><?= e($r['full_name']) ?></td>
                        <td><?= (int) $r['age'] ?></td>
                        <td><?= e($r['address']) ?></td>
                        <td><?= e($r['contact_number']) ?></td>
                        <td><?= e($r['email']) ?></td>
                        <td><?= e($r['model_name']) ?><br><small><?= e(peso($r['model_price'])) ?></small></td>
                        <td><?= e(nice_date($r['preferred_at'])) ?></td>
                        <td>
                        <?php if (isset($processed[$r['id']])): ?>
                            <a class="btn btn-navy btn-sm" href="process.php?id=<?= (int) $r['id'] ?>">View / Contract</a>
                            <br><span class="badge badge-green"><?= e($processed[$r['id']]) ?></span>
                        <?php else: ?>
                            <a class="btn btn-green btn-sm btn-process" href="process.php?id=<?= (int) $r['id'] ?>">PROCESS</a>
                        <?php endif; ?>
                        </td>
                        <td class="row-actions">
                            <a class="btn btn-gold btn-sm" target="_blank" rel="noopener" href="print.php?type=receipt&amp;id=<?= (int) $r['id'] ?>">Print</a>
                            <form method="post" action="save_pdf.php">
                                <?= csrf_field() ?><input type="hidden" name="type" value="receipt"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <?php foreach ($filters as $key => $value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
                                <button class="btn btn-green btn-sm">Save PDF</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="11" class="empty">No inquiries found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php else:
    // Read-only record tables: [columns => headings, query]
    $views = [
        'activity' => [['created_at' => 'Date and Time', 'username' => 'User', 'role' => 'Role', 'action' => 'Action', 'details' => 'Details', 'ip_address' => 'IP Address'],
                       'SELECT * FROM activity_logs ORDER BY id DESC LIMIT 300'],
        'payments' => [['created_at' => 'Date Processed', 'contract_number' => 'Contract No.', 'ticket_number' => 'Ticket No.', 'buyer_name' => 'Client', 'model_name' => 'Model House', 'contract_price' => 'Contract Price', 'payment_type' => 'Payment Type', 'cash_amount' => 'Cash', 'down_payment' => 'Down Payment', 'monthly_amortization' => 'Monthly', 'eir_annual' => 'EIR % p.a.', 'term_months' => 'Months', 'status' => 'Status', 'void_reason' => 'Void Reason'],
                       'SELECT * FROM sales ORDER BY id DESC LIMIT 300'],
        'files'    => [['created_at' => 'Date and Time', 'file_type' => 'Type', 'file_name' => 'File Name', 'details' => 'Details', 'created_by' => 'Saved By'],
                       'SELECT * FROM generated_files ORDER BY id DESC LIMIT 300'],
        'history'  => [['created_at' => 'Date and Time', 'model_id' => 'Model #', 'version_label' => 'Version', 'name' => 'Name', 'description' => 'Description', 'price' => 'Price', 'photo' => 'Photo File', 'changed_by' => 'Changed By'],
                       'SELECT * FROM house_model_history ORDER BY id DESC LIMIT 300'],
    ];
    [$headings, $sql] = $views[$tab];
    $rows = db()->query($sql)->fetchAll();
    ?>
    <section class="panel">
        <h2><?= $tabs[$tab] ?></h2>
        <p class="section-note">Showing the latest 300 records. The database keeps all of them.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><?php foreach ($headings as $heading): ?><th><?= e($heading) ?></th><?php endforeach; ?><?php if (in_array($tab, ['files', 'payments'], true)): ?><th>Open</th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <?php foreach ($headings as $key => $unused): ?><td><?= e($r[$key]) ?></td><?php endforeach; ?>
                        <?php if ($tab === 'files'): ?><td><a class="btn btn-navy btn-sm" target="_blank" rel="noopener" href="download.php?id=<?= (int) $r['id'] ?>">Open</a></td><?php endif; ?>
                        <?php if ($tab === 'payments'): ?><td><a class="btn btn-navy btn-sm" href="process.php?id=<?= (int) $r['inquiry_id'] ?>&amp;sale=<?= (int) $r['id'] ?>">View</a></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="15" class="empty">No records yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
</main>
<?php page_end();
