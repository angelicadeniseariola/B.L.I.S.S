<?php
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

if (is_file(__DIR__ . '/db.local.php')) require __DIR__ . '/db.local.php';
defined('DB_HOST') || define('DB_HOST', 'localhost');   
defined('DB_PORT') || define('DB_PORT', '5432');
defined('DB_NAME') || define('DB_NAME', 'bliss');
defined('DB_PASSWORDS') || define('DB_PASSWORDS', []);
defined('STAFF_CODE') || define('STAFF_CODE', '');   

$dbRole = 'bliss_guest';
if (!empty($_SESSION['u']))     $dbRole = $_SESSION['u']['role'] === 'admin' ? 'bliss_admin' : 'bliss_staff';
elseif (!empty($_SESSION['c'])) $dbRole = 'bliss_customer';

$dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME;
if (strpos(DB_HOST, ',') !== false) $dsn .= ';target_session_attrs=read-write';   

try {
    $pdo = new PDO($dsn, $dbRole, DB_PASSWORDS[$dbRole] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 3,
    ]);
} catch (PDOException $x) {
    http_response_code(500);
    error_log('BLISS DB connect failed: ' . $x->getMessage());
    $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    exit('Cannot connect to the database. Check config/db.local.php.' . ($local ? '<br><small>' . htmlspecialchars($x->getMessage()) . '</small>' : ''));
}

const STATUS = ['Received', 'Washing', 'Drying', 'Folding/Pressing', 'Ready for Pickup', 'Claimed'];
const SCOLOR = ['#6c8ba3', '#1b6ca8', '#e0771f', '#8e6fd1', '#1fa89b', '#3a9d5d'];

function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES);
}
function q($sql, $p = [])
{
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s;
}
function money($n)
{
    return '₱' . number_format((float)$n, 2);
}
function status_label($s, $ful = 'pickup')
{
    if ($ful === 'delivery') {
        if ($s === 'Ready for Pickup') return 'Out for Delivery';
        if ($s === 'Claimed') return 'Delivered';
    }
    return $s;
}
function badge($s, $ful = 'pickup')
{
    $i = array_search($s, STATUS);
    return '<span class="sbadge" style="background:' . SCOLOR[$i === false ? 0 : $i] . '">' . e(status_label($s, $ful)) . '</span>';
}
function stars($n)   
{
    $n = max(0, min(5, (int)round((float)$n)));
    $h = '';
    for ($i = 1; $i <= 5; $i++) $h .= '<i class="bi bi-star' . ($i <= $n ? '-fill' : '') . ' text-warning"></i>';
    return '<span role="img" aria-label="' . $n . ' out of 5 stars">' . $h . '</span>';
}
function need($role = null)
{
        if (empty($_SESSION['u'])) {
        header('Location: ' . (!empty($_SESSION['c']) ? 'account.php' : 'auth.php'));
        exit;
    }
    if ($role && $_SESSION['u']['role'] !== $role) {
        http_response_code(403);
        exit('Admins only.');
    }
}
function mask_name($name)
{
    $p = preg_split('/\s+/', trim((string)$name));
    if (count($p) < 2) return $p[0] ?? '';
    return $p[0] . ' ' . mb_substr(end($p), 0, 1) . '.';
}
function flash($key, $msg)
{
    $_SESSION['flash'][$key] = $msg;
}
function pg_msg(PDOException $x, $default = 'Something went wrong.')
{
    return preg_match('/ERROR:\s+(.+?)(?:\R|$)/', $x->getMessage(), $m) ? $m[1] : $default;
}

if ($dbRole !== 'bliss_guest') {
    $who = !empty($_SESSION['u']) ? ['staff', $_SESSION['u']['id'], $_SESSION['u']['name']]
                                  : ['customer', $_SESSION['c']['customer_id'], $_SESSION['c']['name']];
    if (!q('SELECT fn_session_ok(?, ?::int, ?)', $who)->fetchColumn()) {
        $_SESSION = [];
        header('Location: auth.php');
        exit;
    }
}

// CSRF
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Session expired or invalid form. Go back, refresh the page, and try again.');
    }
}