<?php
require_once 'helpers.php';

if (!empty($_SESSION['id_number'])) {
    redirect('index.php');
}

$resetLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $idNumber = trim($_POST['id_number'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_MINUTES * 60);
    $recent = (int) db_value("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= ?", 'ss', [$ip, $since]);
    if ($recent >= MAX_LOGIN_ATTEMPTS * 2) {
        flash('danger', 'Too many requests. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.');
        redirect('forgot_password.php');
    }
    db_exec("INSERT INTO login_attempts (ip, id_number, attempted_at) VALUES (?, ?, ?)", 'sss', [$ip, 'reset:' . substr($idNumber, 0, 8), date('Y-m-d H:i:s')]);

    $user = db_one("SELECT id_number, first_name, email FROM users WHERE id_number = ?", 's', [$idNumber]);

    if ($user) {
        $token = bin2hex(random_bytes(32));
        db_exec("UPDATE password_resets SET used = 1 WHERE id_number = ?", 's', [$user['id_number']]);
        db_exec(
            "INSERT INTO password_resets (id_number, token_hash, expires_at) VALUES (?, ?, ?)",
            'sss',
            [$user['id_number'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600)]
        );
        $link = app_base_url() . '/reset_password.php?token=' . $token;

        $emailed = false;
        if (EMAIL_REMINDERS && !empty($user['email'])) {
            $emailed = @mail(
                $user['email'],
                APP_NAME . ' password reset',
                "Hello " . $user['first_name'] . ",\n\nUse this link to choose a new password (valid for 1 hour):\n" . $link .
                "\n\nIf you did not ask for this, ignore this message.",
                'From: ' . MAIL_FROM
            );
        }
        if (!$emailed && SHOW_RESET_LINK_ON_SCREEN && is_local_request()) {
            $resetLink = $link;
        }
        log_activity('password_reset_requested', 'For user ' . $user['id_number']);
    }

    if ($resetLink === '') {
        flash('success', 'If that ID number exists and has an email address on file, a reset link has been sent. '
            . 'If you do not receive one, ask your landlord to reset your password.');
        redirect('login.php');
    }
}

auth_header('Forgot Password');
if ($resetLink !== ''): ?>
    <div class="alert alert-warning">
        <strong>Local development mode:</strong> email is not set up, so here is your reset link (valid 1 hour):
        <div class="mt-2"><a href="<?php echo h($resetLink); ?>"><?php echo h($resetLink); ?></a></div>
    </div>
    <a href="login.php" class="btn btn-outline-secondary w-100">Back to login</a>
<?php else: ?>
    <p class="text-muted">Enter your ID number. If it has an email address on file we will send you a reset link.</p>
    <form method="POST" action="forgot_password.php">
        <?php echo csrf_field(); ?>
        <div class="mb-3">
            <label for="id_number" class="form-label">ID Number</label>
            <input type="text" name="id_number" id="id_number" class="form-control" maxlength="8" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary w-100">Send reset link</button>
        <div class="text-center mt-3"><a href="login.php">Back to login</a></div>
    </form>
<?php endif;
auth_footer();
