<?php
require_once 'helpers.php';

if (!empty($_SESSION['id_number'])) {
    redirect(current_role() === 'admin' ? 'admin_dashboard.php' : 'tenant_dashboard.php');
}

if ((int) db_value("SELECT COUNT(*) FROM users WHERE role = 'admin'") === 0) {
    redirect('admin_registration.php');
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';

function too_many_attempts($ip, $idNumber)
{
    $since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_MINUTES * 60);
    $byIp = (int) db_value("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= ?", 'ss', [$ip, $since]);
    $byId = (int) db_value("SELECT COUNT(*) FROM login_attempts WHERE id_number = ? AND attempted_at >= ?", 'ss', [$idNumber, $since]);
    return $byIp >= MAX_LOGIN_ATTEMPTS * 2 || $byId >= MAX_LOGIN_ATTEMPTS;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $idNumber = trim($_POST['id_number'] ?? '');
    $password = $_POST['password'] ?? '';

    db_exec("DELETE FROM login_attempts WHERE attempted_at < ?", 's', [date('Y-m-d H:i:s', time() - 86400)]);

    if (too_many_attempts($ip, $idNumber)) {
        flash('danger', 'Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes.');
        redirect('login.php');
    }

    $user = db_one("SELECT id_number, first_name, surname, password, role, must_change_password, is_active
                    FROM users WHERE id_number = ?", 's', [$idNumber]);

    if ($user && (int) $user['is_active'] === 0) {
        db_exec("INSERT INTO login_attempts (ip, id_number, attempted_at) VALUES (?, ?, ?)", 'sss', [$ip, $idNumber, date('Y-m-d H:i:s')]);
        flash('danger', 'This account has been deactivated. Please contact your landlord if you believe this is an error.');
        redirect('login.php');
    }

    if ($user && password_verify($password, $user['password'])) {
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
        redirect($user['role'] === 'admin' ? 'admin_dashboard.php' : 'tenant_dashboard.php');
    }

    db_exec("INSERT INTO login_attempts (ip, id_number, attempted_at) VALUES (?, ?, ?)", 'sss', [$ip, $idNumber, date('Y-m-d H:i:s')]);
    flash('danger', 'Invalid ID number or password.');
    redirect('login.php');
}

auth_header('Welcome Back');
?>

<form method="POST" action="login.php">
    <?php echo csrf_field(); ?>

    <div class="mb-3">
        <label for="id_number" class="form-label">ID Number</label>
        <input type="text" name="id_number" class="form-control" id="id_number" maxlength="8" autocomplete="username"
            required autofocus placeholder="e.g. 12345678">
    </div>

    <div class="mb-4">
        <label for="password" class="form-label">Password</label>
        <div class="input-group">
            <input type="password" name="password" class="form-control" id="password" autocomplete="current-password"
                required placeholder="••••••••">
            <button class="btn btn-outline-secondary" type="button" id="togglePw" title="Show / hide password">
                <i class="fas fa-eye" id="pwIcon"></i>
            </button>
        </div>
    </div>

    <button type="submit" class="btn btn-primary w-100 mb-3">Sign In</button>

    <div class="text-center">
        <a href="forgot_password.php" class="text-muted small text-decoration-none" style="font-size: 0.85rem;">Forgot
            your password?</a>
    </div>
</form>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const toggleBtn = document.getElementById('togglePw');
        const pwInput = document.getElementById('password');
        const pwIcon = document.getElementById('pwIcon');

        if (toggleBtn && pwInput && pwIcon) {
            toggleBtn.addEventListener('click', function () {
                if (pwInput.type === 'password') {
                    pwInput.type = 'text';
                    pwIcon.classList.remove('fa-eye');
                    pwIcon.classList.add('fa-eye-slash');
                } else {
                    pwInput.type = 'password';
                    pwIcon.classList.remove('fa-eye-slash');
                    pwIcon.classList.add('fa-eye');
                }
            });
        }
    });
</script>

<?php auth_footer(); ?>