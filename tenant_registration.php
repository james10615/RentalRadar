<?php
require_once 'helpers.php';
require_admin();

$old = ['id_number' => '', 'first_name' => '', 'surname' => '', 'lastname' => '', 'phone_no' => '', 'email' => ''];
$showModal = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_tenant'])) {
    csrf_verify();

    $id_num = clean($_POST['id_number'] ?? '');
    $f_name = clean($_POST['first_name'] ?? '');
    $s_name = clean($_POST['surname'] ?? '');
    $l_name = clean($_POST['lastname'] ?? '');
    $phone = clean($_POST['phone_no'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $f_name = ucwords(strtolower($f_name));
    $s_name = ucwords(strtolower($s_name));
    $l_name = ucwords(strtolower($l_name));
    $emailOrNull = $email === '' ? null : $email;

    if (!validate_input($id_num, 'string') || strlen($id_num) !== 8) {
        flash_reopen('danger', 'ID number must be exactly 8 digits.', 'registerTenantModal');
    } elseif (!$f_name || !$s_name || !$phone) {
        flash_reopen('danger', 'First name, surname and phone number are required.', 'registerTenantModal');
    } elseif (!preg_match('/^\+254[0-9]{9}$/', $phone)) {
        flash_reopen('danger', 'Phone number must start with +254 followed by 9 digits.', 'registerTenantModal');
    } elseif ($emailOrNull !== null && !validate_input($emailOrNull, 'email')) {
        flash_reopen('danger', 'Please enter a valid email address.', 'registerTenantModal');
    } elseif (($err = password_error($password)) !== '') {
        flash_reopen('danger', $err, 'registerTenantModal');
    } elseif ((int) db_value("SELECT COUNT(*) FROM users WHERE id_number = ?", 's', [$id_num]) > 0) {
        flash_reopen('danger', 'A user with that ID number already exists.', 'registerTenantModal');
    } elseif ((int) db_value("SELECT COUNT(*) FROM users WHERE phone_no = ?", 's', [$phone]) > 0) {
        flash_reopen('danger', 'A user with that phone number already exists.', 'registerTenantModal');
    } else {
        try {
            db_exec(
                "INSERT INTO users (id_number, first_name, surname, lastname, phone_no, email, password, role, registration_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'tenant', NOW())",
                'sssssss',
                [$id_num, $f_name, $s_name, $l_name, $phone, $emailOrNull, password_hash($password, PASSWORD_DEFAULT)]
            );
            log_activity('tenant_registered', $id_num . ' ' . $f_name . ' ' . $s_name);
            flash('success', 'Tenant registered successfully.');
            redirect('tenant_registration.php');
        } catch (Throwable $e) {
            // Logs the real error and shows one toast; keep the modal open so nothing typed is lost.
            flash_exception($e, 'Could not register tenant: ');
            $_SESSION['reopen_modal'] = 'registerTenantModal';
        }
    }

    $old = ['id_number' => $id_num, 'first_name' => $f_name, 'surname' => $s_name, 'lastname' => $l_name, 'phone_no' => $phone, 'email' => $email];
    $showModal = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_tenant_password'])) {
    csrf_verify();
    $id = clean($_POST['id_number'] ?? '');
    $tenant = db_one("SELECT first_name, surname FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$id]);
    if ($tenant) {
        $surname = strtolower(trim($tenant['surname']));
        $year = date('Y');
        $temp = $surname . $year;
        while (strlen($temp) < 8) {
            $temp .= random_int(0, 9);
        }
        db_exec("UPDATE users SET password = ?, must_change_password = 1 WHERE id_number = ?", 'ss', [password_hash($temp, PASSWORD_DEFAULT), $id]);
        db_exec("DELETE FROM login_attempts WHERE id_number = ?", 's', [$id]);
        // Sticky toast: stays until the admin closes it, so the temporary password can be copied.
        flash('warning', 'Temporary password for ' . h($tenant['first_name'] . ' ' . $tenant['surname']) . ': ' . h($temp), 'general', true);
    } else {
        flash('warning', 'Tenant not found.');
    }
    redirect('tenant_registration.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate_tenant'])) {
    csrf_verify();
    $id = clean($_POST['id_number'] ?? '');
    $tenant = db_one("SELECT first_name, surname FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$id]);
    if (!$tenant) {
        flash('warning', 'Tenant not found.');
    } else {
        try {
            db_exec("UPDATE users SET is_active = 1 WHERE id_number = ? AND role = 'tenant'", 's', [$id]);
            db_exec("DELETE FROM login_attempts WHERE id_number = ?", 's', [$id]);
            log_activity('tenant_activated', $id . ' ' . $tenant['first_name'] . ' ' . $tenant['surname']);
            flash('success', 'Tenant account reactivated. They can log in again.');
        } catch (Throwable $e) {
            flash_exception($e);
        }
    }
    redirect('tenant_registration.php?tab=inactive');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_tenant'])) {
    csrf_verify();

    $id_num = clean($_POST['id_number'] ?? '');
    $f_name = ucwords(strtolower(clean($_POST['first_name'] ?? '')));
    $s_name = ucwords(strtolower(clean($_POST['surname'] ?? '')));
    $l_name = ucwords(strtolower(clean($_POST['lastname'] ?? '')));
    $phone = clean($_POST['phone_no'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $emailOrNull = $email === '' ? null : $email;
    $modalId = 'editTenantModal' . $id_num;
    $redirectTab = ($_POST['tab'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if ($id_num === '' || (int) db_value("SELECT COUNT(*) FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$id_num]) === 0) {
        flash('warning', 'Tenant not found.');
    } elseif (!$f_name || !$s_name || !$phone) {
        flash_reopen('danger', 'First name, surname and phone number are required.', $modalId);
    } elseif (!preg_match('/^\+254[0-9]{9}$/', $phone)) {
        flash_reopen('danger', 'Phone number must start with +254 followed by 9 digits.', $modalId);
    } elseif ($emailOrNull !== null && !validate_input($emailOrNull, 'email')) {
        flash_reopen('danger', 'Please enter a valid email address.', $modalId);
    } elseif ((int) db_value("SELECT COUNT(*) FROM users WHERE phone_no = ? AND id_number <> ?", 'ss', [$phone, $id_num]) > 0) {
        flash_reopen('danger', 'Another user already has that phone number.', $modalId);
    } else {
        try {
            db_exec(
                "UPDATE users SET first_name = ?, surname = ?, lastname = ?, phone_no = ?, email = ?
                 WHERE id_number = ? AND role = 'tenant'",
                'ssssss',
                [$f_name, $s_name, $l_name, $phone, $emailOrNull, $id_num]
            );
            log_activity('tenant_updated', $id_num . ' ' . $f_name . ' ' . $s_name);
            flash('success', 'Tenant updated successfully.');
        } catch (Throwable $e) {
            flash_exception($e, 'Could not update tenant: ');
            $_SESSION['reopen_modal'] = $modalId;
        }
    }

    redirect('tenant_registration.php?tab=' . $redirectTab);
}

$tab = ($_GET['tab'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
$search = trim((string) ($_GET['search'] ?? ''));
$where = "u.role = 'tenant' AND u.is_active = " . ($tab === 'inactive' ? '0' : '1');
$params = [];
$types = "";

if ($search !== '') {
    $where .= " AND (u.first_name LIKE ? OR u.surname LIKE ? OR u.id_number LIKE ? OR u.phone_no LIKE ? OR u.email LIKE ?)";
    $term = "%$search%";
    array_push($params, $term, $term, $term, $term, $term);
    $types .= "sssss";
}

$tenants = db_all(
    "SELECT u.id_number, u.first_name, u.surname, u.lastname, u.phone_no, u.email,
            (SELECT COUNT(*) FROM properties p WHERE p.tenant_id = u.id_number) AS homes
     FROM users u WHERE $where ORDER BY u.registration_date DESC, u.id_number DESC",
    $types,
    $params
);

$inactiveCount = (int) db_value("SELECT COUNT(*) FROM users WHERE role = 'tenant' AND is_active = 0");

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
</style>';

page_header('', $extraStyle);
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Tenant Directory</h4>
            <p class="text-muted small mb-0">Manage your registered tenants and their account details.</p>
        </div>
        <button type="button" class="btn btn-primary btn-add" data-bs-toggle="modal"
            data-bs-target="#registerTenantModal">
            <i class="fas fa-plus me-2"></i>Add New Tenant
        </button>
    </div>

    <ul class="nav nav-tabs mb-4" id="tenantTabs">
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'active' ? 'active' : ''; ?>"
                href="tenant_registration.php?tab=active">Active Tenants</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'inactive' ? 'active' : ''; ?>"
                href="tenant_registration.php?tab=inactive">
                Deactivated<?php echo $inactiveCount > 0 ? ' (' . $inactiveCount . ')' : ''; ?>
            </a>
        </li>
    </ul>

    <div class="filter-card mb-4">
        <form method="GET" action="tenant_registration.php" class="row g-3 align-items-end">
            <input type="hidden" name="tab" value="<?php echo h($tab); ?>">
            <div class="col-md-9">
                <label class="form-label small fw-bold">Search Name, ID, Phone or Email</label>
                <input type="text" name="search" class="form-control" placeholder="Search..." style="padding: 7px 12px;"
                    value="<?php echo h($search); ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Search</button>
                <a href="tenant_registration.php?tab=<?php echo h($tab); ?>"
                    class="btn btn-outline-secondary w-100">Reset</a>
            </div>
        </form>
    </div>

    <div class="card table-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-users me-2 text-primary"></i>Registered Tenants</h5>
            <span class="text-muted small"><?php echo count($tenants); ?> result(s)</span>
        </div>
        <?php if (empty($tenants)): ?>
            <div class="card-body d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas <?php echo $tab === 'inactive' ? 'fa-user-slash' : 'fa-users'; ?> text-primary fa-lg"></i>
                </div>
                <?php if ($search !== ''): ?>
                    <h6 class="fw-bold mb-1">No Matching Tenants</h6>
                    <p class="text-muted small mb-3">No tenants match your current search.</p>
                    <a href="tenant_registration.php?tab=<?php echo h($tab); ?>" class="btn btn-sm btn-outline-secondary">Reset
                        Search</a>
                <?php elseif ($tab === 'inactive'): ?>
                    <h6 class="fw-bold mb-1">No Deactivated Tenants</h6>
                    <p class="text-muted small mb-0">Deactivated tenant accounts will appear here.</p>
                <?php else: ?>
                    <h6 class="fw-bold mb-1">No Active Tenants</h6>
                    <p class="text-muted small mb-3">Register your first tenant to start assigning units.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>ID Number</th>
                            <th>Tenant Name</th>
                            <th>Contact Info</th>
                            <th class="text-center">Properties</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tenants as $t): ?>
                            <tr class="align-middle">
                                <td class="fw-semibold"><?php echo h($t['id_number']); ?></td>
                                <td><?php echo h(trim($t['first_name'] . ' ' . $t['surname'] . ' ' . $t['lastname'])); ?></td>
                                <td>
                                    <div class="small"><i class="fas fa-phone me-1 text-muted"></i>
                                        <?php echo h($t['phone_no']); ?></div>
                                    <div class="small text-muted"><i class="fas fa-envelope me-1"></i>
                                        <?php echo h($t['email'] ?: 'No email'); ?></div>
                                </td>
                                <td class="text-center"><span
                                        class="badge bg-light text-dark border"><?php echo (int) $t['homes']; ?> Home(s)</span>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <?php if ($tab === 'inactive'): ?>
                                            <form action="tenant_registration.php" method="POST" class="d-inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="id_number" value="<?php echo h($t['id_number']); ?>">
                                                <button type="submit" name="activate_tenant"
                                                    class="btn btn-outline-success btn-action"
                                                    onclick="return confirm('Reactivate this tenant? They will be able to log in again.');">
                                                    <i class="fas fa-user-check me-1"></i> Activate
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <?php if ((int) $t['homes'] === 0): ?>
                                                <a href="rent_out.php?tenant_id=<?php echo urlencode($t['id_number']); ?>"
                                                    class="btn btn-outline-primary btn-action">
                                                    <i class="fas fa-home me-1"></i> Rent
                                                </a>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-outline-secondary btn-action"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editTenantModal<?php echo h($t['id_number']); ?>">
                                                <i class="fas fa-edit me-1"></i> Edit
                                            </button>
                                            <form action="delete_tenant.php" method="POST" class="d-inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="id_number" value="<?php echo h($t['id_number']); ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-action"
                                                    onclick="return confirm('Deactivate this tenant?');">
                                                    <i class="fas fa-trash-alt me-1"></i> Delete
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php foreach ($tenants as $t): ?>
        <div class="modal fade" id="editTenantModal<?php echo h($t['id_number']); ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">
                            <i class="fas fa-user-edit me-2 text-primary"></i>Edit Tenant (
                            <?php echo h($t['id_number']); ?>)
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <?php echo render_modal_flash('editTenantModal' . $t['id_number']); ?>
                        <form method="POST" action="tenant_registration.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="id_number" value="<?php echo h($t['id_number']); ?>">
                            <input type="hidden" name="tab" value="<?php echo h($tab); ?>">

                            <div class="reg-section-label"><i class="fas fa-id-card"></i> Identity</div>
                            <div class="row g-3 mb-2">
                                <div class="col-md-6">
                                    <label class="form-label">ID Number</label>
                                    <input type="text" class="form-control" value="<?php echo h($t['id_number']); ?>"
                                        readonly disabled>
                                </div>
                                <div class="col-md-6">
                                    <label for="e_phone_<?php echo h($t['id_number']); ?>" class="form-label">Phone
                                        Number</label>
                                    <input type="tel" id="e_phone_<?php echo h($t['id_number']); ?>" class="form-control"
                                        name="phone_no" maxlength="13" pattern="\+254[0-9]{9}"
                                        value="<?php echo h($t['phone_no']); ?>" required>
                                </div>
                            </div>

                            <div class="reg-section-label"><i class="fas fa-user"></i> Personal Details</div>
                            <div class="row g-3 mb-2">
                                <div class="col-md-4">
                                    <label for="e_fn_<?php echo h($t['id_number']); ?>" class="form-label">First
                                        Name</label>
                                    <input type="text" id="e_fn_<?php echo h($t['id_number']); ?>" class="form-control"
                                        name="first_name" value="<?php echo h($t['first_name']); ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="e_sn_<?php echo h($t['id_number']); ?>" class="form-label">Surname</label>
                                    <input type="text" id="e_sn_<?php echo h($t['id_number']); ?>" class="form-control"
                                        name="surname" value="<?php echo h($t['surname']); ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="e_ln_<?php echo h($t['id_number']); ?>" class="form-label">Last Name</label>
                                    <input type="text" id="e_ln_<?php echo h($t['id_number']); ?>" class="form-control"
                                        name="lastname" value="<?php echo h($t['lastname']); ?>" placeholder="Optional">
                                </div>
                            </div>

                            <div class="mb-2">
                                <label for="e_email_<?php echo h($t['id_number']); ?>" class="form-label">Email
                                    Address</label>
                                <input type="email" id="e_email_<?php echo h($t['id_number']); ?>" class="form-control"
                                    name="email" value="<?php echo h($t['email']); ?>" placeholder="Optional">
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-4">
                                <div>
                                    <?php if ($tab !== 'inactive'): ?>
                                        <button type="submit" name="reset_tenant_password" formnovalidate
                                            class="btn btn-outline-warning"
                                            onclick="return confirm('Reset password for this tenant?');">
                                            <i class="fas fa-key me-1"></i> Reset Password
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" name="update_tenant" class="btn btn-primary px-4 fw-bold">
                                        Update Tenant
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="modal fade" id="registerTenantModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fas fa-user-plus me-2 text-primary"></i>Register New
                        Tenant</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php echo render_modal_flash('registerTenantModal'); ?>
                    <form method="POST" action="tenant_registration.php">
                        <?php echo csrf_field(); ?>

                        <div class="reg-section-label"><i class="fas fa-id-card"></i> Identity</div>
                        <div class="row g-3 mb-2">
                            <div class="col-md-6">
                                <label for="t_id_number" class="form-label">ID Number</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i
                                            class="fas fa-hashtag text-muted"></i></span>
                                    <input type="text" id="t_id_number" class="form-control border-start-0 ps-0"
                                        name="id_number" maxlength="8" minlength="8" pattern="\d{8}"
                                        placeholder="12345678" value="<?php echo h($old['id_number']); ?>" required>
                                </div>
                                <div class="form-text">Exactly 8 digits.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="t_phone_no" class="form-label">Phone Number</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i
                                            class="fas fa-phone text-muted"></i></span>
                                    <input type="tel" id="t_phone_no" class="form-control border-start-0 ps-0"
                                        name="phone_no" maxlength="13" pattern="\+254[0-9]{9}"
                                        placeholder="+254712345678"
                                        value="<?php echo ($old['phone_no'] !== '') ? h($old['phone_no']) : '+254'; ?>"
                                        required>
                                </div>
                                <div class="form-text">Format: +254 followed by 9 digits.</div>
                            </div>
                        </div>

                        <div class="reg-section-label"><i class="fas fa-user"></i> Personal Details</div>
                        <div class="row g-3 mb-2">
                            <div class="col-md-4">
                                <label for="t_first_name" class="form-label">First Name</label>
                                <input type="text" id="t_first_name" class="form-control" name="first_name"
                                    value="<?php echo h($old['first_name']); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label for="t_surname" class="form-label">Surname</label>
                                <input type="text" id="t_surname" class="form-control" name="surname"
                                    value="<?php echo h($old['surname']); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label for="t_lastname" class="form-label">Last Name</label>
                                <input type="text" id="t_lastname" class="form-control" name="lastname"
                                    value="<?php echo h($old['lastname']); ?>" placeholder="Optional">
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="t_email" class="form-label">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0"><i
                                        class="fas fa-envelope text-muted"></i></span>
                                <input type="email" id="t_email" class="form-control border-start-0 ps-0" name="email"
                                    value="<?php echo h($old['email']); ?>" placeholder="Optional">
                            </div>
                        </div>

                        <div class="reg-section-label"><i class="fas fa-shield-alt"></i> Account Security</div>
                        <div class="mb-2">
                            <label for="t_password" class="form-label">Create Password</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0"><i
                                        class="fas fa-lock text-muted"></i></span>
                                <input type="password" id="t_password" class="form-control border-start-0 ps-0"
                                    name="password" minlength="8" autocomplete="new-password"
                                    placeholder="Min. 8 characters" required>
                                <button class="btn btn-outline-secondary pass-toggle-btn" type="button"
                                    title="Show / hide password" aria-label="Show or hide password">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="form-text">The tenant can change this later from their own profile.</div>
                        </div>

                        <div class="text-end mt-4">
                            <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="register_tenant" class="btn btn-primary px-4 fw-bold">
                                <i class="fas fa-rocket me-2"></i>Complete Registration
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>


</div>

<?php
page_footer();
?>