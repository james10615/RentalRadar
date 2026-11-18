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
    }

    foreach ($old as $k => $_) {
        $old[$k] = clean($_POST[$k] ?? '');
    }
    $pw = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $email = $old['email'] === '' ? null : $old['email'];

    if (strlen($old['id_number']) === 0 || strlen($old['id_number']) > 8) {
        flash('danger', 'ID number is required and can be at most 8 characters.');
    } elseif (!$old['first_name'] || !$old['surname'] || !$old['phone_no']) {
        flash('danger', 'First name, surname and phone number are required.');
    } elseif ($email !== null && !validate_input($email, 'email')) {
        flash('danger', 'Please enter a valid email address.');
    } elseif (($err = password_error($pw)) !== '') {
        flash('danger', $err);
    } elseif ($pw !== $confirm) {
        flash('danger', 'Passwords do not match.');
    } elseif (db_value("SELECT COUNT(*) FROM users WHERE id_number = ? OR (email IS NOT NULL AND email = ?)", 'ss', [$old['id_number'], (string) $email]) > 0) {
        flash('danger', 'That ID number or email is already taken.');
    } else {
        try {
            db_exec("INSERT INTO users (id_number, first_name, surname, lastname, phone_no, email, password, role, registration_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'admin', NOW())",
                'sssssss',
                [$old['id_number'], $old['first_name'], $old['surname'], $old['lastname'], $old['phone_no'], $email, password_hash($pw, PASSWORD_DEFAULT)]
            );
            if ($adminExists) {
                log_activity('admin_created', 'New admin ' . $old['id_number']);
                flash('success', 'Admin registered.');
                redirect('admin_dashboard.php');
            }
            flash('success', 'First admin created. You can log in now.');
            redirect('login.php');
        } catch (mysqli_sql_exception $e) {
            flash_exception($e);
        }
    }
}

$form = function () use ($old, $adminExists) { ?>
    <form method="POST" action="admin_registration.php">
        <?php echo csrf_field(); ?>

        <div class="reg-section-label"><i class="fas fa-id-card"></i> Identity</div>
        <div class="row g-3 mb-2">
            <div class="col-md-6">
                <label for="id_number" class="form-label">ID Number</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-hashtag text-muted"></i></span>
                    <input type="text" name="id_number" class="form-control border-start-0 ps-0" id="id_number"
                        maxlength="8" value="<?php echo h($old['id_number']); ?>" placeholder="e.g. 12345678" required>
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

        <div class="row g-3 mb-2">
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

        <div class="mb-4">
            <label for="email" class="form-label">Email Address</label>
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0"><i class="fas fa-envelope text-muted"></i></span>
                <input type="email" name="email" class="form-control border-start-0 ps-0" id="email"
                    value="<?php echo h($old['email']); ?>" placeholder="Optional">
            </div>
        </div>

        <div class="reg-section-label"><i class="fas fa-shield-alt"></i> Account Security</div>
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label for="password" class="form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-lock text-muted"></i></span>
                    <input type="password" name="password" class="form-control border-start-0 ps-0" id="password"
                        minlength="8" autocomplete="new-password" placeholder="Min. 8 characters" required>
                </div>
            </div>
            <div class="col-md-6">
                <label for="confirm_password" class="form-label">Confirm Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-lock text-muted"></i></span>
                    <input type="password" name="confirm_password" class="form-control border-start-0 ps-0"
                        id="confirm_password" minlength="8" autocomplete="new-password" placeholder="Re-enter password"
                        required>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-bold rounded-3">
            <i class="fas <?php echo $adminExists ? 'fa-user-plus' : 'fa-rocket'; ?> me-2"></i>
            <?php echo $adminExists ? 'Register Admin' : 'Create Admin & Get Started'; ?>
        </button>
    </form>
<?php };

$extraStyle = '<style>
    .reg-section-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        font-weight: 700;
        color: #94a3b8;
        margin: 1.25rem 0 0.75rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .reg-section-label:first-of-type { margin-top: 0; }
    .reg-section-label i { font-size: 0.8rem; color: #0d6efd; }
    .reg-badge {
        width: 56px;
        height: 56px;
        border-radius: 16px;
        background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.4rem;
        margin: 0 auto 1rem;
        box-shadow: 0 8px 16px -4px rgba(13, 110, 253, 0.35);
    }
</style>';

if ($adminExists) {
    page_header('Register New Admin', $extraStyle);
    ?>
    <div class="container-fluid px-0 d-flex justify-content-center">
        <div class="card table-card" style="max-width: 760px; width: 100%;">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="reg-badge"><i class="fas fa-user-shield"></i></div>
                    <h4 class="fw-bold mb-1" style="color:#0f172a;">Register New Admin</h4>
                    <p class="text-muted small mb-0">Add another landlord/manager account with full dashboard access.</p>
                </div>
                <?php $form(); ?>
            </div>
        </div>
    </div>
    <?php
    page_footer();
} else {
    auth_header('Create the First Admin', 760);
    echo $extraStyle;
    ?>
    <div class="text-center mb-4">
        <div class="reg-badge"><i class="fas fa-building-shield"></i></div>
        <p class="text-muted small mb-0">No administrator exists yet. Create the first account to start managing your
            properties.</p>
    </div>
    <?php
    $form();
    auth_footer();
}