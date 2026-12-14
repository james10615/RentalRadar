<?php
require_once 'helpers.php';

$adminExists = (int) db_value("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0;
if ($adminExists) {
    require_admin();
}

$old = ['id_number' => '', 'first_name' => '', 'surname' => '', 'lastname' => '', 'phone_no' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (!$adminExists) {
        $configuredToken = defined('ADMIN_SETUP_TOKEN') ? (string) ADMIN_SETUP_TOKEN : '';
        if ($configuredToken === '' || $configuredToken === 'replace-with-a-long-random-secret-token') {
            flash('danger', 'Admin bootstrap is disabled. Set a unique random ADMIN_SETUP_TOKEN in config.php to create the first admin.');
            redirect('admin_registration.php');
        }

        cleanup_login_attempts();
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_MINUTES * 60);
        $recentReg = (int) db_value(
            "SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND id_number = 'register:first_admin' AND attempted_at >= ?",
            'ss',
            [$ip, $since]
        );
        if ($recentReg >= MAX_LOGIN_ATTEMPTS * 2) {
            flash('danger', 'Too many attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.');
            redirect('admin_registration.php');
        }
        db_exec(
            "INSERT INTO login_attempts (ip, id_number, attempted_at) VALUES (?, 'register:first_admin', ?)",
            'ss',
            [$ip, date('Y-m-d H:i:s')]
        );

        $submittedToken = (string) ($_POST['setup_token'] ?? '');
        if (!hash_equals($configuredToken, $submittedToken)) {
            flash('danger', 'Invalid setup token.');
            redirect('admin_registration.php');
        }
    }

    foreach ($old as $k => $_) {
        $old[$k] = clean($_POST[$k] ?? '');
    }
    $pw = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $email = $old['email'] === '' ? null : $old['email'];

    if (!preg_match('/^\d{8}$/', $old['id_number'])) {
        flash('danger', 'ID number must be exactly 8 digits.');
    } elseif (!$old['first_name'] || !$old['surname'] || !$old['phone_no']) {
        flash('danger', 'First name, surname and phone number are required.');
    } elseif ($email !== null && !validate_input($email, 'email')) {
        flash('danger', 'Please enter a valid email address.');
    } elseif (($err = password_error($pw)) !== '') {
        flash('danger', $err);
    } elseif ($pw !== $confirm) {
        flash('danger', 'Passwords do not match.');
    } else {
        try {
            db_transaction(function () use ($old, $email, $pw, $adminExists) {
                $locked = (int) db_value("SELECT GET_LOCK('first_admin_bootstrap', 5)");
                if ($locked !== 1) {
                    throw new UserError('Could not acquire registration lock. Please try again.');
                }

                try {
                    if (!$adminExists && (int) db_value("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0) {
                        throw new UserError('An administrator account already exists.');
                    }

                    if (db_value("SELECT COUNT(*) FROM users WHERE id_number = ? OR (email IS NOT NULL AND email = ?)", 'ss', [$old['id_number'], (string) $email]) > 0) {
                        throw new UserError('That ID number or email is already taken.');
                    }

                    db_exec(
                        "INSERT INTO users (id_number, first_name, surname, lastname, phone_no, email, password, role, registration_date)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 'admin', NOW())",
                        'sssssss',
                        [$old['id_number'], $old['first_name'], $old['surname'], $old['lastname'], $old['phone_no'], $email, password_hash($pw, PASSWORD_DEFAULT)]
                    );
                } finally {
                    db_value("SELECT RELEASE_LOCK('first_admin_bootstrap')");
                }
            });

            if ($adminExists) {
                log_activity('admin_created', 'New admin ' . $old['id_number']);
                flash('success', 'Admin registered.');
                redirect('admin_dashboard.php');
            }
            flash('success', 'First admin created. You can log in now.');
            redirect('login.php');
        } catch (UserError $e) {
            flash('danger', $e->getMessage());
        } catch (mysqli_sql_exception $e) {
            flash_exception($e);
        }
    }
}

$form = function () use ($old, $adminExists) { ?>
    <form method="POST" action="admin_registration.php">
        <?php echo csrf_field(); ?>
        <div class="reg-section-label"><i class="fas fa-id-card"></i> Identity</div>
        <div class="row g-2 mb-1">
            <div class="col-md-6">
                <label for="id_number" class="form-label">ID Number</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-hashtag text-muted"></i></span>
                    <input type="text" name="id_number" class="form-control border-start-0 ps-0" id="id_number"
                        maxlength="8" minlength="8" pattern="\d{8}" value="<?php echo h($old['id_number']); ?>"
                        placeholder="e.g. 12345678" required>
                </div>
            </div>
            <div class="col-md-6">
                <label for="phone_no" class="form-label">Phone Number</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-phone text-muted"></i></span>
                    <input type="text" name="phone_no" class="form-control border-start-0 ps-0" id="phone_no"
                        value="<?php echo h($old['phone_no']); ?>" placeholder="+254712345678" required>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-1">
            <div class="col-md-4">
                <label for="first_name" class="form-label">First Name</label>
                <input type="text" name="first_name" class="form-control" id="first_name"
                    value="<?php echo h($old['first_name']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="surname" class="form-label">Surname</label>
                <input type="text" name="surname" class="form-control" id="surname"
                    value="<?php echo h($old['surname']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="lastname" class="form-label">Last Name</label>
                <input type="text" name="lastname" class="form-control" id="lastname"
                    value="<?php echo h($old['lastname']); ?>" placeholder="Optional">
            </div>
        </div>

        <div class="mb-2">
            <label for="email" class="form-label">Email Address</label>
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0"><i class="fas fa-envelope text-muted"></i></span>
                <input type="email" name="email" class="form-control border-start-0 ps-0" id="email"
                    value="<?php echo h($old['email']); ?>" placeholder="Optional">
            </div>
        </div>

        <div class="reg-section-label"><i class="fas fa-shield-alt"></i> Account Security</div>
        <?php if (!$adminExists): ?>
            <div class="mb-2">
                <label for="setup_token" class="form-label">Setup Token</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-key text-muted"></i></span>
                    <input type="password" name="setup_token" class="form-control border-start-0 ps-0" id="setup_token"
                        autocomplete="off" placeholder="Enter ADMIN_SETUP_TOKEN from config.php" required>
                </div>
            </div>
        <?php endif; ?>
        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label for="password" class="form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-lock text-muted"></i></span>
                    <input type="password" name="password" class="form-control border-start-0 ps-0" id="password"
                        minlength="8" autocomplete="new-password" placeholder="Min. 8 characters" required>
                    <button class="btn btn-outline-secondary pass-toggle-btn" type="button" title="Show / hide password"
                        aria-label="Show or hide password">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>
            <div class="col-md-6">
                <label for="confirm_password" class="form-label">Confirm Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-lock text-muted"></i></span>
                    <input type="password" name="confirm_password" class="form-control border-start-0 ps-0"
                        id="confirm_password" minlength="8" autocomplete="new-password" placeholder="Re-enter password"
                        required>
                    <button class="btn btn-outline-secondary pass-toggle-btn" type="button" title="Show / hide password"
                        aria-label="Show or hide password">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-bold rounded-3">
            <i class="fas <?php echo $adminExists ? 'fa-user-plus' : 'fa-rocket'; ?> me-2"></i>
            <?php echo $adminExists ? 'Register Admin' : 'Create Admin & Get Started'; ?>
        </button>
    </form>
<?php };

if ($adminExists) {
    page_header('Register New Admin');
    ?>
    <div class="container-fluid px-0 d-flex justify-content-center">
        <div class="card table-card" style="max-width: 760px; width: 100%;">
            <div class="card-body p-3 p-md-4">
                <div class="text-center mb-2">
                    <div class="reg-badge"><i class="fas fa-user-shield"></i></div>
                    <h4 class="fw-bold mb-1" style="color:#0f172a; font-size:1.25rem;">Register New Admin</h4>
                    <p class="text-muted small mb-0">Add another landlord/manager account with full dashboard access.</p>
                </div>
                <?php $form(); ?>
            </div>
        </div>
    </div>

    <?php
    page_footer();
} else {
    auth_header('Create the First Admin', 760, true, 'fa-building-shield');
    ?>
    <p class="text-muted small text-center mb-3">No administrator exists yet. Create the first account to start managing
        your
        properties.</p>
    <?php
    $form();
    auth_footer();
}