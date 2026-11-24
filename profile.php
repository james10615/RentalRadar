<?php
require_once 'helpers.php';
require_login();

$me = current_user_id();
$user = db_one("SELECT id_number, first_name, surname, lastname, phone_no, email, role, registration_date FROM users WHERE id_number = ?", 's', [$me]);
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
        } elseif ($emailOrNull !== null && !validate_input($emailOrNull, 'email')) {
            flash('danger', 'Please enter a valid email address.');
        } elseif ($emailOrNull !== null && db_value("SELECT COUNT(*) FROM users WHERE email = ? AND id_number <> ?", 'ss', [$emailOrNull, $me]) > 0) {
            flash('danger', 'That email address is already used by another account.');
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

        if (!password_verify($current, $hash)) {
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

page_header('My Profile');
?>

<div class="container-fluid px-0">
    <?php if (!empty($_SESSION['must_change_password'])): ?>
        <div class="alert alert-warning rounded-4 shadow-sm border-0 p-3 mb-4 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-triangle me-3 fs-4"></i>
            <div>You are using a temporary password. Please update it below to secure your account.</div>
        </div>
    <?php endif; ?>

    <div class="user-banner"
        style="background: #fff; border-radius: 20px; padding: 20px 24px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin-bottom: 2rem; display: flex; align-items: center; gap: 20px;">
        <div class="user-avatar"
            style="width: 60px; height: 60px; background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%); color: white; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; font-weight: 700; box-shadow: 0 8px 12px -3px rgba(13, 110, 253, 0.3);">
            <?php echo strtoupper(substr($user['first_name'], 0, 1)); ?>
        </div>
        <div class="user-info-main">
            <h3 style="margin: 0; font-weight: 700; color: #0f172a; letter-spacing: -0.5px; font-size: 1.25rem;">
                <?php echo h($user['first_name'] . ' ' . $user['surname']); ?>
            </h3>
            <div class="d-flex align-items-center gap-3 mt-1">
                <span class="role-badge"
                    style="font-size: 0.7rem; text-transform: uppercase; font-weight: 600; padding: 2px 8px; border-radius: 6px; background: #f1f5f9; color: #64748b; border: 1px solid #e2e8f0;"><?php echo h(ucfirst($user['role'])); ?></span>
                <span class="text-muted small"><i class="fas fa-calendar-alt me-1"></i> Joined
                    <?php echo fmt_date($user['registration_date']); ?></span>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card profile-card h-100">
                <div class="card-header">
                    <i class="fas fa-user-circle me-2 text-primary"></i> Account Details
                </div>
                <div class="card-body d-flex flex-column h-100">
                    <div class="info-grid"
                        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 24px;">
                        <div class="info-item"
                            style="padding: 12px; background: #f8fafc; border-radius: 12px; border: 1px solid #f1f5f9;">
                            <span class="info-label"
                                style="display: block; font-size: 0.75rem; color: #64748b; text-transform: uppercase; font-weight: 600; margin-bottom: 4px;">Full
                                Name</span>
                            <span class="info-value"
                                style="font-weight: 600; color: #1e293b;"><?php echo h($user['first_name'] . ' ' . $user['surname'] . ' ' . $user['lastname']); ?></span>
                        </div>
                        <div class="info-item"
                            style="padding: 12px; background: #f8fafc; border-radius: 12px; border: 1px solid #f1f5f9;">
                            <span class="info-label"
                                style="display: block; font-size: 0.75rem; color: #64748b; text-transform: uppercase; font-weight: 600; margin-bottom: 4px;">ID
                                Number</span>
                            <span class="info-value"
                                style="font-weight: 600; color: #1e293b;"><?php echo h($user['id_number']); ?></span>
                        </div>
                    </div>

                    <hr class="my-4 opacity-25">

                    <form method="POST" action="profile.php">
                        <?php echo csrf_field(); ?>
                        <div class="row g-3">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="text" class="form-control" name="phone_no"
                                    value="<?php echo h($user['phone_no']); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email Address</label>
                                <input type="email" class="form-control" name="email"
                                    value="<?php echo h($user['email'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="text-end mt-3">
                            <button type="submit" name="update_profile" class="btn btn-primary btn-save">
                                <i class="fas fa-save me-2"></i>Save Changes
                            </button>
                        </div>
                    </form>

                    <?php if ($user['role'] === 'admin'): ?>
                        <hr class="my-4 opacity-25">
                        <div class="d-flex justify-content-between align-items-center mt-auto">
                            <div>
                                <div class="fw-bold">Administrator Accounts</div>
                                <div class="small text-muted">Register another landlord/manager account.</div>
                            </div>
                            <a href="admin_registration.php" class="btn btn-outline-primary rounded-pill px-3">
                                <i class="fas fa-user-shield me-2"></i>Add New Admin
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card profile-card h-100">
                <div class="card-header">
                    <i class="fas fa-shield-alt me-2 text-primary"></i> Security Settings
                </div>
                <div class="card-body d-flex flex-column h-100">
                    <p class="text-muted small mb-4">Update your password regularly to maintain account security.</p>
                    <form method="POST" action="profile.php" class="d-flex flex-column flex-grow-1">
                        <?php echo csrf_field(); ?>
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" class="form-control" name="current_password"
                                autocomplete="current-password" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="new_password" minlength="8"
                                    autocomplete="new-password" required>
                                <span class="input-group-text pass-toggle-btn"
                                    onclick="togglePassword('new_password', this)" style="cursor:pointer">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Confirm New Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="confirm_password" minlength="8"
                                    autocomplete="new-password" required>
                                <span class="input-group-text pass-toggle-btn"
                                    onclick="togglePassword('confirm_password', this)" style="cursor:pointer">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                        </div>
                        <button type="submit" name="change_password"
                            class="btn btn-warning w-100 btn-save fw-bold mt-auto">Update Password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener("DOMContentLoaded", function () {

        const toggleButtons = document.querySelectorAll(".pass-toggle-btn");

        toggleButtons.forEach(function (button) {

            button.addEventListener("click", function () {

                const input = this.parentElement.querySelector("input");
                const icon = this.querySelector("i");

                if (input.type === "password") {
                    input.type = "text";
                    icon.classList.remove("fa-eye");
                    icon.classList.add("fa-eye-slash");
                } else {
                    input.type = "password";
                    icon.classList.remove("fa-eye-slash");
                    icon.classList.add("fa-eye");
                }

            });

        });

    });
</script>
<?php
page_footer();
?>