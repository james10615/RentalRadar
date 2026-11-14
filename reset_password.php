<?php
require_once 'helpers.php';

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$token = is_string($token) ? $token : '';
$row = null;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $row = db_one("SELECT id, id_number FROM password_resets
                   WHERE token_hash = ? AND used = 0 AND expires_at > ?", 'ss', [hash('sha256', $token), date('Y-m-d H:i:s')]);
}

if (!$row) {
    flash('danger', 'This reset link is invalid or has expired. Please request a new one.');
    redirect('forgot_password.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $pw = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (($err = password_error($pw)) !== '') {
        flash('danger', $err);
    } elseif ($pw !== $confirm) {
        flash('danger', 'Passwords do not match.');
    } else {
        db_transaction(function () use ($row, $pw) {
            db_exec(
                "UPDATE users SET password = ?, must_change_password = 0 WHERE id_number = ?",
                'ss',
                [password_hash($pw, PASSWORD_DEFAULT), $row['id_number']]
            );
            db_exec("UPDATE password_resets SET used = 1 WHERE id_number = ?", 's', [$row['id_number']]);
            db_exec("DELETE FROM login_attempts WHERE id_number = ?", 's', [$row['id_number']]);
        });
        log_activity('password_reset_completed', 'For user ' . $row['id_number']);
        flash('success', 'Password changed. You can log in now.');
        redirect('login.php');
    }
    redirect('reset_password.php?token=' . urlencode($token));
}

auth_header('Choose a New Password');
?>
<form method="POST" action="reset_password.php">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="token" value="<?php echo h($token); ?>">
    <div class="mb-3">
        <label for="password" class="form-label">New password (min 8 characters)</label>
        <input type="password" name="password" id="password" class="form-control" minlength="8"
            autocomplete="new-password" required autofocus>
    </div>
    <div class="mb-3">
        <label for="confirm_password" class="form-label">Confirm new password</label>
        <input type="password" name="confirm_password" id="confirm_password" class="form-control" minlength="8"
            autocomplete="new-password" required>
    </div>
    <button type="submit" class="btn btn-primary w-100">Change password</button>
</form>
<?php auth_footer(); ?>