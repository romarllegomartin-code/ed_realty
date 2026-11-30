<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

date_default_timezone_set(APP_TIMEZONE);

const SESSION_IDLE_SECONDS = 1800;

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('EDREALTYSESS');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
if (isset($_SESSION['user'])) {
    if (time() - ($_SESSION['last_seen'] ?? 0) > SESSION_IDLE_SECONDS) {
        unset($_SESSION['user']);
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Your session expired. Please sign in again.'];
    } else {
        $_SESSION['last_seen'] = time();
    }
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Reads a text value from a request array, ignoring arrays and extra spaces. */
function input(array $source, string $key): string
{
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : '';
}

function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function peso($amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function nice_date(string $value): string
{
    return date('M j, Y g:i A', strtotime($value));
}

function photo_url(string $file): string
{
    return 'model%20houses/' . rawurlencode($file);
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message, array $extra = []): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message] + $extra;
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    return hash_equals(csrf_token(), input($_POST, 'csrf'));
}

function is_admin(): bool
{
    return ($_SESSION['user']['role'] ?? '') === 'super_admin';
}

function require_admin(): void
{
    if (!is_admin()) {
        redirect('admin.php');
    }
}

/** Allows only a valid, signed-in Super Admin form submission. */
function require_admin_post(string $back): void
{
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
        flash('error', 'The form expired. Please try again.');
        redirect($back);
    }
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? 'unknown', 0, 45);
}

function log_activity(string $action, string $details = '', ?string $username = null): void
{
    $stmt = db()->prepare('INSERT INTO activity_logs (username, role, action, details, ip_address, created_at) VALUES (?,?,?,?,?,?)');
    $stmt->execute([
        substr($username ?? ($_SESSION['user']['username'] ?? 'guest'), 0, 60),
        $_SESSION['user']['role'] ?? 'guest',
        $action,
        $details,
        client_ip(),
        date('Y-m-d H:i:s'),
    ]);
}

function all_models(): array
{
    return db()->query('SELECT * FROM house_models ORDER BY id')->fetchAll();
}

function find_inquiry(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM inquiries WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

/** Cleans the inquiry table filters coming from the URL or a form. */
function report_filters(array $source): array
{
    $from = input($source, 'from');
    $to = input($source, 'to');
    return [
        'from'  => valid_date($from) ? $from : '',
        'to'    => valid_date($to) ? $to : '',
        'model' => (string) max(0, (int) input($source, 'model')),
        'q'     => substr(input($source, 'q'), 0, 100),
    ];
}

function find_inquiries(array $f): array
{
    $where = [];
    $params = [];
    if ($f['from'] !== '') {
        $where[] = 'created_at >= ?';
        $params[] = $f['from'] . ' 00:00:00';
    }
    if ($f['to'] !== '') {
        $where[] = 'created_at <= ?';
        $params[] = $f['to'] . ' 23:59:59';
    }
    if ((int) $f['model'] > 0) {
        $where[] = 'model_id = ?';
        $params[] = (int) $f['model'];
    }
    if ($f['q'] !== '') {
        $columns = ['ticket_number', 'full_name', 'email', 'contact_number', 'address'];
        $where[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $columns)) . ')';
        foreach ($columns as $unused) {
            $params[] = '%' . $f['q'] . '%';
        }
    }
    $sql = 'SELECT * FROM inquiries' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function filter_summary(array $f): string
{
    $parts = [];
    if ($f['from'] !== '') {
        $parts[] = 'From ' . $f['from'];
    }
    if ($f['to'] !== '') {
        $parts[] = 'To ' . $f['to'];
    }
    if ((int) $f['model'] > 0) {
        $stmt = db()->prepare('SELECT name FROM house_models WHERE id = ?');
        $stmt->execute([(int) $f['model']]);
        $parts[] = 'Model: ' . ($stmt->fetchColumn() ?: '#' . $f['model']);
    }
    if ($f['q'] !== '') {
        $parts[] = 'Search: ' . $f['q'];
    }
    return $parts ? implode(' | ', $parts) : 'All inquiries';
}

function receipt_rows(array $r): array
{
    return [
        'Name' => $r['full_name'],
        'Age' => (string) $r['age'],
        'Complete Address' => $r['address'],
        'Contact Number' => $r['contact_number'],
        'E-mail Address' => $r['email'],
        'Model House' => $r['model_name'],
        'Listed Price at Inquiry' => 'PHP ' . number_format((float) $r['model_price'], 2),
        'Best Time and Date to Reach' => nice_date($r['preferred_at']),
        'Date Submitted' => nice_date($r['created_at']),
        'Inquiry Type' => $r['source'] === 'walk-in' ? 'Walk-In' : 'Online',
    ];
}
