<?php
require_once 'helpers.php';

if (!empty($_SESSION['id_number'])) {
    redirect(home_page());
}

if ((int) db_value("SELECT COUNT(*) FROM users WHERE role = 'admin'") === 0) {
    redirect('admin_registration.php');
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $idNumber = trim($_POST['id_number'] ?? '');
    $password = $_POST['password'] ?? '';

    db_exec("DELETE FROM login_attempts WHERE attempted_at < ?", 's', [date('Y-m-d H:i:s', time() - 86400)]);

    if (too_many_attempts($ip, $idNumber)) {
        flash('danger', 'Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes.');
        redirect('login.php');
    }

    $user = db_one(
        "SELECT id_number, first_name, surname, password, role, must_change_password, is_active
         FROM users WHERE id_number = ?",
        's',
        [$idNumber]
    );

    if ($user && password_verify($password, $user['password'])) {
        if ((int) $user['is_active'] === 0) {
            db_exec("INSERT INTO login_attempts (ip, id_number, attempted_at) VALUES (?, ?, ?)", 'sss', [$ip, $idNumber, date('Y-m-d H:i:s')]);
            flash('danger', 'This account has been deactivated. Please contact your landlord if you believe this is an error.');
            redirect('login.php');
        }

        db_exec("DELETE FROM login_attempts WHERE id_number = ?", 's', [$idNumber]);
        session_regenerate_id(true);
        $_SESSION['id_number'] = $user['id_number'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['name'] = trim($user['first_name'] . ' ' . $user['surname']);
        $_SESSION['last_active'] = time();
        $_SESSION['must_change_password'] = (int) $user['must_change_password'] === 1;

        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            db_exec("UPDATE users SET password = ? WHERE id_number = ?", 'ss', [password_hash($password, PASSWORD_DEFAULT), $idNumber]);
        }
        log_activity('login', 'Signed in');
        redirect(home_page($user['role']));
    }

    db_exec("INSERT INTO login_attempts (ip, id_number, attempted_at) VALUES (?, ?, ?)", 'sss', [$ip, $idNumber, date('Y-m-d H:i:s')]);
    flash('danger', 'Invalid ID number or password.');
    redirect('login.php');
}

auth_header('Sign in to your account', 430, true, 'fa-building');
?>

<div class="text-center mb-4">
    <span class="auth-portal-pill">
        <i class="fas fa-shield-halved me-1"></i> Admin &amp; Tenant Portal
    </span>
</div>

<form method="POST" action="login.php" id="loginForm">
    <?php echo csrf_field(); ?>

    <div class="mb-3">
        <label for="id_number" class="form-label small fw-semibold text-muted text-uppercase">ID Number</label>
        <div class="auth-input-wrap">
            <span class="auth-input-icon"><i class="fas fa-id-card"></i></span>
            <input type="text" name="id_number" class="form-control" id="id_number" maxlength="8"
                autocomplete="username" required autofocus placeholder="e.g. 12345678">
        </div>
    </div>

    <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <label for="password" class="form-label small fw-semibold text-muted text-uppercase mb-0">Password</label>
            <a href="forgot_password.php" class="small fw-semibold text-decoration-none">Forgot password?</a>
        </div>
        <div class="input-group auth-input-wrap">
            <span class="auth-input-icon"><i class="fas fa-lock"></i></span>
            <input type="password" name="password" class="form-control" id="password" autocomplete="current-password"
                required placeholder="••••••••">
            <button class="btn btn-outline-secondary pass-toggle-btn" type="button" title="Show / hide password"
                aria-label="Show or hide password">
                <i class="fas fa-eye"></i>
            </button>
        </div>
    </div>

    <button type="submit" class="btn btn-primary w-100 mb-3" id="loginSubmitBtn">
        <span>Sign In</span>
        <i class="fas fa-arrow-right ms-2"></i>
    </button>

    <div class="text-center text-muted small pt-2 border-top">
        <i class="fas fa-lock me-1 opacity-75"></i> Protected session access
    </div>
</form>

<?php
$extraJs = <<<'JS'
<script>
document.getElementById('loginForm').addEventListener('submit', function () {
    var btn = document.getElementById('loginSubmitBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Signing in...';
    }
});
</script>
JS;
auth_footer($extraJs);
?>