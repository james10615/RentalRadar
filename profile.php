<?php
require_once 'helpers.php';
require_login();

$me = current_user_id();
$user = db_one(
    "SELECT id_number, first_name, surname, lastname, phone_no, email, role, registration_date
     FROM users
     WHERE id_number = ?",
    's',
    [$me]
);
if (!$user) {
    redirect('logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (isset($_POST['update_profile'])) {
        $phone = clean($_POST['phone_no'] ?? '');
        $email = clean($_POST['email'] ?? '');
        $emailOrNull = $email === '' ? null : $email;

        if (!validate_input($phone, 'string')) {
            flash('danger', 'Phone number is required.');
        } elseif (!preg_match('/^\+254\d{9}$/', $phone)) {
            flash('danger', 'Phone number must be in +254XXXXXXXXX format (e.g. +254712345678).');
        } elseif ($emailOrNull !== null && !validate_input($emailOrNull, 'email')) {
            flash('danger', 'Please enter a valid email address.');
        } elseif ($emailOrNull !== null && db_value("SELECT COUNT(*) FROM users WHERE email = ? AND id_number <> ?", 'ss', [$emailOrNull, $me]) > 0) {
            flash('danger', 'That email address is already used by another account.');
        } elseif ((int) db_value("SELECT COUNT(*) FROM users WHERE phone_no = ? AND id_number <> ?", 'ss', [$phone, $me]) > 0) {
            flash('danger', 'That phone number is already used by another account.');
        } else {
            db_exec("UPDATE users SET phone_no = ?, email = ? WHERE id_number = ?", 'sss', [$phone, $emailOrNull, $me]);
            log_activity('profile_updated', 'Contact details changed');
            flash('success', 'Profile updated.');
        }
    } elseif (isset($_POST['change_password'])) {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $hash = db_value("SELECT password FROM users WHERE id_number = ?", 's', [$me]);

        if (!is_string($hash) || $hash === '' || !password_verify($current, $hash)) {
            flash('danger', 'Your current password is incorrect.');
        } elseif (($err = password_error($new)) !== '') {
            flash('danger', $err);
        } elseif ($new !== $confirm) {
            flash('danger', 'New passwords do not match.');
        } elseif ($new === $current) {
            flash('danger', 'Choose a password different from the current one.');
        } else {
            db_exec("UPDATE users SET password = ?, must_change_password = 0 WHERE id_number = ?", 'ss', [password_hash($new, PASSWORD_DEFAULT), $me]);
            session_regenerate_id(true);
            $_SESSION['must_change_password'] = false;
            log_activity('password_changed', 'Own password changed');
            flash('success', 'Password changed.');
        }
    }
    redirect('profile.php');
}

$isAdmin = ($user['role'] === 'admin');
$fullName = trim($user['first_name'] . ' ' . $user['surname'] . ' ' . ($user['lastname'] ?? ''));
$initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['surname'], 0, 1));

$recentActivity = [];
try {
    $recentActivity = db_all(
        "SELECT action, details, created_at
         FROM activity_log
         WHERE user_id = ?
         ORDER BY id DESC
         LIMIT 4",
        's',
        [$me]
    );
} catch (Throwable $e) {
    $recentActivity = [];
}

page_header('My Profile', '', [
    'subtitle' => $isAdmin
        ? 'Manage your administrator account, contact details, and security.'
        : 'Manage your personal contact information and account security.',
]);
?>

<div class="container-fluid px-0">
    <?php if (!empty($_SESSION['must_change_password'])): ?>
        <div class="alert alert-warning rounded-4 shadow-sm border-0 p-3 mb-4 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-triangle me-3 fs-4"></i>
            <div>You are using a temporary password. Please update it below to secure your account.</div>
        </div>
    <?php endif; ?>

    <div class="bento-panel mb-4 p-4">
        <div class="d-flex align-items-center gap-3">
            <div class="d-flex align-items-center justify-content-center text-white fw-bold flex-shrink-0"
                style="width: 64px; height: 64px; border-radius: 18px; font-size: 1.4rem; background: linear-gradient(135deg, <?php echo $isAdmin ? '#1d4ed8, #0f172a' : '#0d6efd, #0284c7'; ?>); box-shadow: 0 10px 20px -8px rgba(37, 99, 235, 0.45);">
                <?php echo h($initials); ?>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h4 class="fw-bold mb-0 text-dark"><?php echo h($user['first_name'] . ' ' . $user['surname']); ?>
                    </h4>
                    <span
                        class="badge rounded-pill <?php echo $isAdmin ? 'bg-primary bg-opacity-10 text-primary' : 'bg-success bg-opacity-10 text-success'; ?> px-3 py-1">
                        <i class="fas <?php echo $isAdmin ? 'fa-user-shield' : 'fa-house-user'; ?> me-1"></i>
                        <?php echo $isAdmin ? 'Administrator' : 'Tenant'; ?>
                    </span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3 text-muted small mt-1">
                    <span><i class="fas fa-id-card me-1"></i>ID: <strong
                            class="text-dark"><?php echo h($user['id_number']); ?></strong></span>
                    <span><i class="fas fa-calendar-alt me-1"></i>Member since
                        <?php echo fmt_date($user['registration_date']); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="bento-panel p-4 h-100 d-flex flex-column">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="moveout-card-icon tone-primary"><i class="fas fa-address-card"></i></span>
                    <div>
                        <h6 class="fw-bold mb-0">Account &amp; Contact Details</h6>
                        <div class="small text-muted">Keep your phone and email up to date for alerts and receipts.
                        </div>
                    </div>
                </div>

                <div class="moveout-summary-card mb-4">
                    <div class="moveout-summary-grid">
                        <div>
                            <span class="moveout-meta-label">Full Name</span>
                            <span class="moveout-meta-val"><?php echo h($fullName); ?></span>
                        </div>
                        <div>
                            <span class="moveout-meta-label">ID / Passport Number</span>
                            <span class="moveout-meta-val tabular-nums"><?php echo h($user['id_number']); ?></span>
                        </div>
                    </div>
                </div>

                <form method="POST" action="profile.php">
                    <?php echo csrf_field(); ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="profile_phone" class="form-label small fw-bold">Phone Number</label>
                            <input type="text" id="profile_phone" class="form-control tabular-nums" name="phone_no"
                                value="<?php echo h($user['phone_no']); ?>" pattern="\+254[0-9]{9}"
                                placeholder="+254712345678" title="Use +254XXXXXXXXX format" required>
                        </div>
                        <div class="col-md-6">
                            <label for="profile_email" class="form-label small fw-bold">
                                Email Address <span class="text-muted fw-normal">(optional)</span>
                            </label>
                            <input type="email" id="profile_email" class="form-control" name="email"
                                value="<?php echo h($user['email'] ?? ''); ?>" placeholder="name@example.com">
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-3">
                        <button type="submit" name="update_profile" class="btn btn-primary rounded-pill px-4 fw-bold">
                            <i class="fas fa-save me-1"></i> Save Changes
                        </button>
                    </div>
                </form>

                <div class="mt-auto pt-4 border-top">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="moveout-impact-title mb-0"><i class="fas fa-history me-1 text-primary"></i> Recent
                            Account Activity</span>
                        <?php if ($isAdmin): ?>
                            <a href="activity_log.php" class="small text-decoration-none fw-semibold">View all</a>
                        <?php endif; ?>
                    </div>
                    <?php if (empty($recentActivity)): ?>
                        <div class="moveout-summary-card small text-muted text-center py-3">
                            No recent activity recorded yet.
                        </div>
                    <?php else: ?>
                        <div class="moveout-summary-card py-2 px-3">
                            <?php foreach ($recentActivity as $idx => $act): ?>
                                <div
                                    class="d-flex align-items-center justify-content-between gap-2 py-2 <?php echo $idx > 0 ? 'border-top' : ''; ?>">
                                    <div class="min-w-0">
                                        <div class="small fw-semibold text-dark text-truncate">
                                            <?php echo h(ucwords(str_replace('_', ' ', (string) $act['action']))); ?>
                                        </div>
                                        <?php if (!empty($act['details'])): ?>
                                            <div class="text-muted text-truncate" style="font-size: 0.75rem;">
                                                <?php echo h($act['details']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="text-muted text-nowrap tabular-nums" style="font-size: 0.75rem;">
                                        <?php echo !empty($act['created_at']) ? h(date('d M, H:i', strtotime($act['created_at']))) : '—'; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="bento-panel p-4 h-100 d-flex flex-column">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="moveout-card-icon tone-warning"><i class="fas fa-shield-alt"></i></span>
                    <div>
                        <h6 class="fw-bold mb-0">Security &amp; Password</h6>
                        <div class="small text-muted">Use a strong password of at least 8 characters.</div>
                    </div>
                </div>

                <form method="POST" action="profile.php" class="d-flex flex-column flex-grow-1">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="current_password" class="form-label small fw-bold">Current Password</label>
                        <div class="input-group">
                            <input type="password" id="current_password" class="form-control" name="current_password"
                                autocomplete="current-password" required>
                            <button type="button" class="btn btn-outline-secondary pass-toggle-btn"
                                title="Show / hide password" aria-label="Show or hide current password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="new_password" class="form-label small fw-bold">New Password</label>
                        <div class="input-group">
                            <input type="password" id="new_password" class="form-control" name="new_password"
                                minlength="8" autocomplete="new-password" required>
                            <button type="button" class="btn btn-outline-secondary pass-toggle-btn"
                                title="Show / hide password" aria-label="Show or hide new password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label small fw-bold">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" id="confirm_password" class="form-control" name="confirm_password"
                                minlength="8" autocomplete="new-password" required>
                            <button type="button" class="btn btn-outline-secondary pass-toggle-btn"
                                title="Show / hide password" aria-label="Show or hide confirm password">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="moveout-impact-strip mb-4">
                        <div class="moveout-impact-title">Password tips</div>
                        <div class="small text-muted">
                            Combine uppercase, lowercase, numbers, and symbols. Avoid reusing your ID number or phone
                            number.
                        </div>
                    </div>

                    <button type="submit" name="change_password"
                        class="btn btn-warning w-100 rounded-pill fw-bold mt-auto">
                        <i class="fas fa-key me-1"></i> Update Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>