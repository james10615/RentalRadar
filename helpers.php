<?php
require_once __DIR__ . '/config.php';
date_default_timezone_set(APP_TIMEZONE);
$isDebug = defined('APP_DEBUG') && APP_DEBUG === true;
error_reporting(E_ALL);
ini_set('display_errors', $isDebug ? '1' : '0');
ini_set('display_startup_errors', $isDebug ? '1' : '0');
ini_set('log_errors', '1');

$renderServerError = static function (string $logMessage, string $debugDetail = '') use ($isDebug): void {
    error_log($logMessage);

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $isDebug && $debugDetail !== '' ? $debugDetail . PHP_EOL : "Internal server error.\n");
        exit(1);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    $body = $isDebug && $debugDetail !== ''
        ? '<pre style="white-space:pre-wrap;background:#f8f9fa;padding:1rem;border-radius:6px;">'
        . htmlspecialchars($debugDetail, ENT_QUOTES, 'UTF-8') . '</pre>'
        : '<p>Something went wrong on our end. Please try again later.</p>';

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>500 - Server Error</title>'
        . '<style>body{font-family:system-ui,-apple-system,sans-serif;max-width:640px;margin:4rem auto;padding:0 1rem;color:#212529;}'
        . 'h1{font-size:1.5rem;margin-bottom:.5rem;}</style></head>'
        . '<body><h1>500 — Server Error</h1>' . $body . '</body></html>';
    exit(1);
};

set_exception_handler(static function (Throwable $e) use ($renderServerError): void {
    $detail = get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine()
        . "\n" . $e->getTraceAsString();
    $renderServerError('RentalRadar uncaught ' . $detail, $detail);
});

register_shutdown_function(static function () use ($renderServerError): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        $detail = $err['message'] . ' in ' . $err['file'] . ':' . $err['line'];
        $renderServerError('RentalRadar fatal error: ' . $detail, $detail);
    }
});

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https')
        || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
        || (defined('APP_URL') && stripos((string) APP_URL, 'https://') === 0);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();

    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!isset($_SESSION['user_agent'])) {
        $_SESSION['user_agent'] = $ua;
    } elseif (!hash_equals((string) $_SESSION['user_agent'], $ua)) {
        session_unset();
        session_destroy();
        session_start();
        flash('danger', 'Your session expired. Please log in again.');
        redirect('login.php');
    }
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/finance.php';
function h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function clean($value)
{
    if (is_array($value)) {
        return array_map('clean', $value);
    }
    return trim((string) $value);
}

function like_term($value)
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $value) . '%';
}

function validate_input($value, $type)
{
    if ($value === null || $value === '') {
        return false;
    }

    switch ($type) {
        case 'numeric':
            return is_numeric($value);
        case 'email':
            return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
        case 'alpha':
            return preg_match('/^[a-zA-Z\s\-]+$/', $value);
        case 'date':
            return (bool) DateTime::createFromFormat('Y-m-d', $value);
        case 'string':
            return is_string($value) && strlen($value) > 0;
        default:
            return false;
    }
}

function money($n)
{
    return 'Kshs ' . number_format((float) $n, 2);
}

function fmt_date($d)
{
    return ($d && $d !== '0000-00-00') ? date('d M Y', strtotime($d)) : '—';
}

function selected($a, $b)
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function redirect($url)
{
    header('Location: ' . $url);
    exit();
}

function status_badge($status)
{
    $map = [
        'Paid' => 'success',
        'Awaiting Refund' => 'info',
        'Partial' => 'warning',
        'Unpaid' => 'danger',
        'Overpaid' => 'info',
        'Occupied' => 'success',
        'Un-occupied' => 'secondary',
        'Active' => 'success',
        'Ended' => 'secondary',
        'Open' => 'danger',
        'In Progress' => 'warning',
        'Resolved' => 'success',
        'Pending' => 'danger',
        'Never Paid' => 'secondary',
        'Held' => 'primary',
        'Settled' => 'secondary',
        'Overdue' => 'danger',
        'Due today' => 'warning',
        'Due soon' => 'info',
        'Up to date' => 'success',
        'Paid in Advance' => 'success',
        'Acknowledged' => 'success',
        'Declined' => 'danger',
        'Withdrawn' => 'secondary',
        'Sent' => 'success',
        'Failed' => 'danger',
        'Skipped' => 'secondary',
        'High' => 'danger',
        'Medium' => 'warning',
        'Low' => 'secondary',
    ];
    $c = isset($map[$status]) ? $map[$status] : 'secondary';
    return '<span class="badge text-bg-' . $c . '">' . h($status) . '</span>';
}

function maint_threads($ids)
{
    if (!$ids) {
        return [];
    }
    $rows = db_all(
        'SELECT * FROM maintenance_messages WHERE request_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY created_at, id',
        str_repeat('i', count($ids)),
        $ids
    );
    $out = [];
    foreach ($rows as $m) {
        $out[$m['request_id']][] = $m;
    }
    return $out;
}

function maint_thread_html($r, $msgs, $viewer)
{
    $bubble = fn($cls, $text, $time) => '<div class="maint-msg-bubble ' . $cls . '">' . nl2br(h($text))
        . '<span class="maint-msg-time">' . date('d M, H:i', strtotime($time)) . '</span></div>';
    $descNew = $viewer === 'admin' && empty($msgs) && !(int) ($r['admin_seen'] ?? 1);
    $html = '<div class="maint-msg-thread">'
        . $bubble('from-tenant' . ($descNew ? ' unread' : ''), $r['description'], $r['created_at']);
    foreach ($msgs as $m) {
        $new = !$m['is_read'] && $m['sender'] === ($viewer === 'admin' ? 'tenant' : 'admin');
        $html .= $bubble('from-' . $m['sender'] . ($new ? ' unread' : ''), $m['message'], $m['created_at']);
    }
    return $html . '</div>';
}

function maint_has_unread($r, $msgs, $viewer)
{
    $from = $viewer === 'admin' ? 'tenant' : 'admin';
    foreach ($msgs as $m) {
        if (!$m['is_read'] && $m['sender'] === $from) {
            return true;
        }
    }
    return ($r[$viewer . '_seen'] ?? 1) == 0;
}

function db_run($sql, $types = '', $params = [])
{
    global $conn;
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

function db_all($sql, $types = '', $params = [])
{
    $stmt = db_run($sql, $types, $params);
    $res = $stmt->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function db_one($sql, $types = '', $params = [])
{
    $rows = db_all($sql, $types, $params);
    return $rows ? $rows[0] : null;
}

function db_value($sql, $types = '', $params = [])
{
    $row = db_one($sql, $types, $params);
    if (!$row) {
        return null;
    }
    $vals = array_values($row);
    return $vals[0];
}

function db_exec($sql, $types = '', $params = [])
{
    $stmt = db_run($sql, $types, $params);
    $n = $stmt->affected_rows;
    $stmt->close();
    return $n;
}

function db_insert($sql, $types = '', $params = [])
{
    $stmt = db_run($sql, $types, $params);
    $id = $stmt->insert_id;
    $stmt->close();
    return $id;
}

function db_transaction($fn)
{
    global $conn;
    $conn->begin_transaction();
    try {
        $result = call_user_func($fn);
        $conn->commit();
        return $result;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function flash_exception($e, $prefix = '')
{
    if ($e instanceof UserError) {
        flash('danger', $prefix . $e->getMessage());
    } else {
        error_log('RentalRadar error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        flash('danger', $prefix . 'Something went wrong. Details written to error log.');
    }
}

function flash($type, $msg, $target = 'general', $sticky = false, $rawHtml = false)
{
    if ($target === 'general') {
        $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg, 'sticky' => $sticky, 'raw' => (bool) $rawHtml];
    } else {
        $_SESSION['modal_flash'][$target][] = ['type' => $type, 'msg' => $msg, 'raw' => (bool) $rawHtml];
        $_SESSION['reopen_modal'] = $target;
    }
}

function flash_reopen($type, $msg, $modalId)
{
    flash($type, $msg);
    $_SESSION['reopen_modal'] = $modalId;
}

function render_flash()
{
    if (empty($_SESSION['flash'])) {
        return;
    }

    $icons = [
        'success' => 'fa-circle-check',
        'danger' => 'fa-circle-exclamation',
        'warning' => 'fa-triangle-exclamation',
        'info' => 'fa-circle-info',
    ];

    echo '<div class="toast-container position-fixed top-0 end-0 p-3">';
    foreach ($_SESSION['flash'] as $f) {
        $type = isset($icons[$f['type']]) ? $f['type'] : 'info';
        $sticky = !empty($f['sticky']);
        $delay = $type === 'danger' ? 7000 : 4000;
        $close = $type === 'warning' ? '' : ' btn-close-white';

        echo '<div class="toast align-items-center text-bg-' . $type . ' border-0" role="alert" aria-live="assertive" aria-atomic="true"'
            . ' data-bs-delay="' . $delay . '"' . ($sticky ? ' data-bs-autohide="false"' : '') . '>'
            . '<div class="d-flex">'
            . '<div class="toast-body"><i class="fas ' . $icons[$type] . ' me-2"></i>' . (!empty($f['raw']) ? $f['msg'] : h($f['msg'])) . '</div>'
            . '<button type="button" class="btn-close' . $close . ' me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>'
            . '</div></div>';
    }
    echo '</div>';
    unset($_SESSION['flash']);
}

function toast_init_js()
{
    return "document.querySelectorAll('.toast').forEach(function (el) { bootstrap.Toast.getOrCreateInstance(el).show(); });"
        . "var hideAllTooltips = function () {"
        . "  document.querySelectorAll('[data-bs-toggle=\"tooltip\"]').forEach(function (el) {"
        . "    var t = bootstrap.Tooltip.getInstance(el); if (t) t.hide();"
        . "  });"
        . "};"
        . "document.querySelectorAll('[data-bs-toggle=\"tooltip\"]').forEach(function (el) {"
        . "  var t = bootstrap.Tooltip.getOrCreateInstance(el, { trigger: 'hover' });"
        . "  el.addEventListener('click', function () {"
        . "    t.hide();"
        . "    if (document.activeElement) document.activeElement.blur();"
        . "  });"
        . "});"
        . "document.addEventListener('show.bs.modal', hideAllTooltips);"
        . "document.addEventListener('hidden.bs.modal', function () {"
        . "  if (document.activeElement) document.activeElement.blur();"
        . "  hideAllTooltips();"
        . "});";
}

function render_modal_flash($target)
{
    if (empty($_SESSION['modal_flash'][$target])) {
        return '';
    }

    $html = '';
    foreach ($_SESSION['modal_flash'][$target] as $f) {
        $html .= '<div class="alert alert-' . h($f['type']) . ' alert-dismissible fade show rounded-3 mb-3" role="alert">'
            . h($f['msg'])
            . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }

    unset($_SESSION['modal_flash'][$target]);
    return $html;
}

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function csrf_verify()
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $t = $_POST['csrf_token'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        die('Security check failed: Form expired or invalid.');
    }
}

function current_user_id()
{
    return isset($_SESSION['id_number']) ? $_SESSION['id_number'] : null;
}

function current_role()
{
    return isset($_SESSION['role']) ? $_SESSION['role'] : null;
}

function home_page($role = null)
{
    $role = $role ?? current_role();
    return $role === 'admin' ? 'admin_dashboard.php' : 'tenant_dashboard.php';
}

function get_nav_badges($role = null, $userId = null)
{
    $role = $role ?? current_role();
    $userId = $userId ?? current_user_id();

    if ($role === 'admin') {
        try {
            $counts = db_one(
                "SELECT
                    (SELECT COUNT(*) FROM maintenance_requests WHERE status = 'Open') AS maintenance,
                    (SELECT COUNT(*) FROM receipts WHERE received_by IS NULL AND status = 'Pending') AS payments,
                    (SELECT COUNT(*) FROM deposits WHERE status = 'Awaiting Refund') AS deposits,
                    (SELECT COUNT(*) FROM deposit_payment_requests WHERE status = 'Pending') AS deposit_requests,
                    (SELECT COUNT(*) FROM move_out_notices WHERE status = 'Pending' OR admin_seen = 0) AS move_out_notices"
            );

            return array_filter([
                'maintenance.php' => (int) ($counts['maintenance'] ?? 0),
                'payments.php' => (int) ($counts['payments'] ?? 0),
                'deposits.php' => (int) ($counts['deposits'] ?? 0) + (int) ($counts['deposit_requests'] ?? 0),
                'move_out.php' => (int) ($counts['move_out_notices'] ?? 0),
            ], fn($c) => $c > 0);
        } catch (Throwable $e) {
            error_log('RentalRadar navbar badges failed: ' . $e->getMessage());
            return [];
        }
    }

    if ($role === 'tenant' && $userId) {
        $badges = [];
        try {
            $unreadMaint = (int) db_value(
                "SELECT COUNT(*) FROM maintenance_requests WHERE tenant_id = ? AND tenant_seen = 0",
                's',
                [$userId]
            );
            if ($unreadMaint > 0) {
                $badges['tenant_maintenance.php'] = $unreadMaint;
            }

            $unreadDeposit = (int) db_value(
                "SELECT COUNT(*) FROM tenant_notifications
                 WHERE tenant_id = ? AND is_read = 0
                 AND type IN ('deposit_payment_approved', 'deposit_payment_declined',
                              'deposit_pending', 'deposit_refunded',
                              'move_out_notice_acknowledged', 'move_out_notice_declined')",
                's',
                [$userId]
            );
            if ($unreadDeposit > 0) {
                $badges['tenant_deposit.php'] = $unreadDeposit;
            }
            $unreadPayments = (int) db_value(
                "SELECT COUNT(*) FROM tenant_notifications
                 WHERE tenant_id = ? AND is_read = 0
                 AND type IN ('payment_approved', 'payment_declined')",
                's',
                [$userId]
            );
            if ($unreadPayments > 0) {
                $badges['tenant_payments.php'] = $unreadPayments;
            }
        } catch (Throwable $e) {
            error_log('RentalRadar tenant navbar badges failed: ' . $e->getMessage());
        }
        return $badges;
    }

    return [];
}

function require_valid_role()
{
    if (!in_array(current_role(), ['admin', 'tenant'], true)) {
        $_SESSION = [];
        session_destroy();
        session_start();

        flash('danger', 'Your session is invalid. Please sign in again.');
        redirect('login.php');
    }
}

function require_login()
{
    if (empty($_SESSION['id_number'])) {
        redirect('login.php');
    }

    require_valid_role();

    if (isset($_SESSION['last_active']) && time() - $_SESSION['last_active'] > SESSION_IDLE_MINUTES * 60) {
        session_unset();
        session_destroy();
        session_start();
        flash('warning', 'You were logged out after a period of inactivity.');
        redirect('login.php');
    }
    $_SESSION['last_active'] = time();

    $page = basename($_SERVER['PHP_SELF']);
    if (!empty($_SESSION['must_change_password']) && $page !== 'profile.php' && $page !== 'logout.php') {
        flash('warning', 'Please choose a new password before continuing.');
        redirect('profile.php');
    }
}

function require_admin()
{
    require_login();
    if (current_role() !== 'admin') {
        redirect(home_page('tenant'));
    }
}

function require_tenant()
{
    require_login();
    if (current_role() !== 'tenant') {
        redirect(home_page('admin'));
    }
}

function cleanup_login_attempts()
{
    try {
        $lastRun = db_value("SELECT setting_value FROM app_settings WHERE setting_key = 'login_attempts_cleanup_last_run'");
        if ($lastRun !== null && strtotime($lastRun) > strtotime('-1 day')) {
            return;
        }
        db_exec(
            "DELETE FROM login_attempts WHERE attempted_at < ?",
            's',
            [date('Y-m-d H:i:s', time() - 86400)]
        );
        $now = date('Y-m-d H:i:s');
        db_exec(
            "INSERT INTO app_settings (setting_key, setting_value) VALUES ('login_attempts_cleanup_last_run', ?)
             ON DUPLICATE KEY UPDATE setting_value = ?",
            'ss',
            [$now, $now]
        );
    } catch (Throwable $e) {
        error_log('RentalRadar cleanup_login_attempts failed: ' . $e->getMessage());
    }
}

function too_many_attempts($ip, $idNumber)
{
    cleanup_login_attempts();
    $since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_MINUTES * 60);
    $byIp = (int) db_value("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= ?", 'ss', [$ip, $since]);
    $byId = (int) db_value("SELECT COUNT(*) FROM login_attempts WHERE id_number = ? AND attempted_at >= ?", 'ss', [$idNumber, $since]);
    return $byIp >= MAX_LOGIN_ATTEMPTS * 2 || $byId >= MAX_LOGIN_ATTEMPTS;
}

function is_local_request()
{
    if (!defined('APP_DEBUG') || APP_DEBUG !== true) {
        return false;
    }
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_CF_CONNECTING_IP', 'HTTP_CLIENT_IP'] as $h) {
        if (!empty($_SERVER[$h])) {
            return false;
        }
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return $ip === '127.0.0.1' || $ip === '::1';
}

function app_base_url()
{
    if (APP_URL !== '') {
        return rtrim(APP_URL, '/');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir;
}

function password_error($pw)
{
    if (strlen($pw) < 8) {
        return 'Password must be at least 8 characters.';
    }
    return '';
}

function random_password($len = 10)
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

function log_activity($action, $details = '')
{
    global $conn;
    try {
        $uid = current_user_id();
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action, details, ip) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('ssss', $uid, $action, $details, $ip);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('RentalRadar activity log failed: ' . $e->getMessage());
    }
}

function notify_tenant($tenantId, $type, $message, $link = null)
{
    try {
        db_insert(
            "INSERT INTO tenant_notifications (tenant_id, type, message, link) VALUES (?, ?, ?, ?)",
            'ssss',
            [$tenantId, $type, $message, $link]
        );
    } catch (Throwable $e) {
        error_log('RentalRadar notify_tenant failed: ' . $e->getMessage());
    }
}

function cleanup_old_notifications()
{
    try {
        $lastRun = db_value("SELECT setting_value FROM app_settings WHERE setting_key = 'notif_cleanup_last_run'");

        if ($lastRun !== null && (strtotime($lastRun) > strtotime('-1 day'))) {
            return;
        }

        db_exec(
            "DELETE FROM tenant_notifications WHERE is_read = 1 AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"
        );
        cleanup_login_attempts();

        db_exec(
            "INSERT INTO app_settings (setting_key, setting_value) VALUES ('notif_cleanup_last_run', ?)
             ON DUPLICATE KEY UPDATE setting_value = ?",
            'ss',
            [date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]
        );
    } catch (Throwable $e) {
        error_log('RentalRadar cleanup_old_notifications failed: ' . $e->getMessage());
    }
}

function paginate($total, $perPage = PER_PAGE)
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = isset($_GET['page']) ? max(1, min($pages, (int) $_GET['page'])) : 1;
    return ['page' => $page, 'pages' => $pages, 'per' => $perPage, 'offset' => ($page - 1) * $perPage, 'total' => (int) $total];
}

function pagination_html($pg)
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $link = function ($n, $label, $active = false, $disabled = false) {
        $q = $_GET;
        $q['page'] = $n;
        $cls = 'page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '');
        return '<li class="' . $cls . '"><a class="page-link" href="?' . h(http_build_query($q)) . '">' . $label . '</a></li>';
    };
    $html = '<nav aria-label="Pages"><ul class="pagination pagination-sm flex-wrap">';
    $html .= $link($pg['page'] - 1, '&laquo;', false, $pg['page'] <= 1);
    $start = max(1, $pg['page'] - 3);
    $end = min($pg['pages'], $pg['page'] + 3);
    for ($i = $start; $i <= $end; $i++) {
        $html .= $link($i, (string) $i, $i === $pg['page']);
    }
    $html .= $link($pg['page'] + 1, '&raquo;', false, $pg['page'] >= $pg['pages']);
    $html .= '</ul></nav><div class="small text-muted mb-3">' . $pg['total'] . ' record(s)</div>';
    return $html;
}

function page_header($title, $extraHead = '', $opts = [])
{
    $page = basename($_SERVER['PHP_SELF'] ?? '');
    $metaMap = [
        'admin_dashboard.php' => ['fa-home', 'Overview', 'primary', 'Portfolio snapshot, approvals, and revenue trends'],
        'tenant_registration.php' => ['fa-users', 'People', 'primary', 'Register and manage tenant accounts'],
        'edit_tenant.php' => ['fa-user-edit', 'People', 'primary', 'Update tenant profile and contact details'],
        'properties.php' => ['fa-list-ul', 'Properties', 'primary', 'Manage units, rent rates, and occupancy'],
        'edit_property.php' => ['fa-pen-to-square', 'Properties', 'primary', 'Edit unit details and pricing'],
        'leases.php' => ['fa-file-contract', 'Properties', 'primary', 'Active and historical lease agreements'],
        'rent_out.php' => ['fa-key', 'Properties', 'primary', 'Assign a tenant and initialize a new lease'],
        'move_out.php' => ['fa-door-open', 'Properties', 'warning', 'Process move-out notices and unit handovers'],
        'payments.php' => ['fa-credit-card', 'Money', 'success', 'Verify, approve, and track rent payments'],
        'arrears.php' => ['fa-exclamation-circle', 'Money', 'danger', 'Outstanding balances and overdue accounts'],
        'deposits.php' => ['fa-vault', 'Money', 'primary', 'Security deposits, requests, and refunds'],
        'expenses.php' => ['fa-receipt', 'Money', 'warning', 'Track property and operational expenses'],
        'taxes.php' => ['fa-calculator', 'Money', 'warning', 'Taxable rent summaries and collections'],
        'reports.php' => ['fa-chart-pie', 'Money', 'success', 'Financial performance and exportable reports'],
        'receipt.php' => ['fa-file-invoice', 'Money', 'success', 'Payment receipt details'],
        'maintenance.php' => ['fa-tools', 'Operations', 'warning', 'Track and resolve tenant repair requests'],
        'reminders.php' => ['fa-bell', 'Operations', 'primary', 'Automated and manual rent reminders'],
        'activity_log.php' => ['fa-history', 'Operations', 'slate', 'Audit trail of system and user actions'],
        'security_log.php' => ['fa-user-shield', 'Operations', 'danger', 'Login attempts and account security events'],
        'profile.php' => ['fa-user-cog', 'Account', 'slate', 'Manage your profile and password'],
        'tenant_dashboard.php' => ['fa-home', 'My Home', 'primary', 'Manage your rent, receipts, and home requests'],
        'tenant_payments.php' => ['fa-wallet', 'My Home', 'success', 'Payment history and downloadable receipts'],
        'tenant_maintenance.php' => ['fa-tools', 'My Home', 'warning', 'Submit and track repair requests'],
        'tenant_deposit.php' => ['fa-vault', 'My Home', 'primary', 'Security deposit status and requests'],
    ];
    [$defIcon, $defSection, $defTone, $defSub] = $metaMap[$page] ?? ['fa-layer-group', 'RentalRadar', 'primary', ''];

    $headerIcon = $opts['icon'] ?? $defIcon;
    $section = $opts['section'] ?? $defSection;
    $tone = $opts['tone'] ?? $defTone;
    $sub = $opts['subtitle'] ?? $defSub;
    $actions = $opts['actions'] ?? '';

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . h($title !== '' ? $title : 'Dashboard') . ' - ' . h(APP_NAME) . '</title>'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '<link rel="stylesheet" href="assets/css/style.css">'
        . '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">'
        . $extraHead
        . '</head><body>';
    include __DIR__ . '/nav_bar.php';
    echo '<div class="main-content">';
    if ($title !== '') {
        echo '<header class="sticky-page-header">'
            . '<div class="page-header-title-group">'
            . '<span class="page-header-icon tone-' . h($tone) . '"><i class="fas ' . h($headerIcon) . '"></i></span>'
            . '<div>'
            . '<div class="page-header-eyebrow">' . h($section) . '</div>'
            . '<h4 class="page-header-title">' . h($title) . '</h4>'
            . ($sub !== '' ? '<p class="page-header-sub">' . h($sub) . '</p>' : '')
            . '</div>'
            . '</div>'
            . '<div class="page-header-actions">'
            . ($actions !== '' ? $actions : '<span class="page-header-date"><i class="far fa-calendar me-1"></i>' . date('D, d M Y') . '</span>')
            . '</div>'
            . '</header>';
    }
    render_flash();
}

function page_footer($extraJs = '')
{
    $reopen = '';
    if (!empty($_SESSION['reopen_modal'])) {
        $modalId = $_SESSION['reopen_modal'];
        $reopen = "var myModal = new bootstrap.Modal(document.getElementById('$modalId')); myModal.show();";
        unset($_SESSION['reopen_modal']);
    }

    echo '</div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>';
    echo '<script src="assets/js/app.js" defer></script>';
    echo '<script>';
    echo toast_init_js();
    echo $reopen;
    echo $extraJs;
    echo '</script></body></html>';
}

function render_flash_inline()
{
    if (empty($_SESSION['flash'])) {
        return;
    }

    $textColors = [
        'success' => 'text-success',
        'danger' => 'text-danger',
        'warning' => 'text-warning',
        'info' => 'text-info',
    ];
    foreach ($_SESSION['flash'] as $f) {
        $class = $textColors[$f['type']] ?? 'text-info';
        echo '<div class="' . $class . ' fw-semibold small mb-3 text-center inline-flash-fade">' . (!empty($f['raw']) ? $f['msg'] : h($f['msg'])) . '</div>';
    }
    unset($_SESSION['flash']);
}

function auth_header($title, $width = 420, $inlineFlash = false, $icon = null)
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . h($title) . ' - ' . h(APP_NAME) . '</title>'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '<link rel="stylesheet" href="assets/css/style.css">'
        . '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">'
        . '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">'
        . '</head><body>';

    echo '<div class="auth-card" style="max-width:' . (int) $width . 'px;">';
    echo '<div class="text-center mb-2">';
    if ($icon) {
        echo '<div class="reg-badge"><i class="fas ' . h($icon) . '"></i></div>';
    }
    echo '<div class="auth-brand">' . h(APP_NAME) . '</div>';
    echo '<div class="auth-subtitle">' . h($title) . '</div>';
    echo '</div>';
    if ($inlineFlash) {
        render_flash_inline();
    } else {
        render_flash();
    }
}

function auth_footer($extraJs = '')
{
    echo '</div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>'
        . '<script src="assets/js/app.js" defer></script>'
        . '<script>' . toast_init_js() . '</script>'
        . $extraJs . '</body></html>';
}

function payment_years()
{
    $rows = db_all("SELECT DISTINCT YEAR(payment_date) AS y FROM payments ORDER BY y DESC");
    $years = [];
    foreach ($rows as $r) {
        $years[] = (int) $r['y'];
    }
    return $years;
}

function csv_safe_cell($value)
{
    if ($value === null || is_int($value) || is_float($value)) {
        return $value;
    }
    $str = (string) $value;
    if ($str !== '' && !preg_match('/^-\d+(?:\.\d+)?$/', $str) && preg_match('/^([\t\r]| *[=+\-@])/', $str)) {
        return "'" . $str;
    }
    return $str;
}

function export_csv($filename, $headers, $rows)
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_map('csv_safe_cell', $headers));
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_safe_cell', $row));
    }
    fclose($out);
    exit();
}