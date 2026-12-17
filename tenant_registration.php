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

    if (!preg_match('/^\d{8}$/', $id_num)) {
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
        $temp = random_password();
        db_exec("UPDATE users SET password = ?, must_change_password = 1 WHERE id_number = ?", 'ss', [password_hash($temp, PASSWORD_DEFAULT), $id]);
        db_exec("DELETE FROM login_attempts WHERE id_number = ?", 's', [$id]);
        log_activity('tenant_password_reset', $id . ' ' . $tenant['first_name'] . ' ' . $tenant['surname']);
        flash('warning', 'Temporary password for ' . $tenant['first_name'] . ' ' . $tenant['surname'] . ': ' . $temp, 'general', true);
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
$where = "u.role = 'tenant'";
$params = [];
$types = "";

if ($search !== '') {
    $where .= " AND (u.first_name LIKE ? OR u.surname LIKE ? OR u.id_number LIKE ? OR u.phone_no LIKE ? OR u.email LIKE ?)";
    $term = "%$search%";
    array_push($params, $term, $term, $term, $term, $term);
    $types .= "sssss";
}

$allTenants = db_all(
    "SELECT u.id_number, u.first_name, u.surname, u.lastname, u.phone_no, u.email, u.is_active,
            (SELECT COUNT(*) FROM properties p WHERE p.tenant_id = u.id_number) AS homes,
            (SELECT COUNT(*) FROM leases l WHERE l.tenant_id = u.id_number AND l.status = 'Ended') AS past_lease_count,
            (SELECT MAX(COALESCE(l.move_out_at, l.move_out_date)) FROM leases l WHERE l.tenant_id = u.id_number AND l.status = 'Ended') AS last_moveout
     FROM users u WHERE $where ORDER BY u.registration_date DESC, u.id_number DESC",
    $types,
    $params
);

$tenantsByTab = ['active' => [], 'inactive' => []];
foreach ($allTenants as $row) {
    $tenantsByTab[(int) $row['is_active'] === 0 ? 'inactive' : 'active'][] = $row;
}
$activeCount = count($tenantsByTab['active']);
$inactiveCount = count($tenantsByTab['inactive']);

ob_start(); ?>
<nav class="report-seg-tabs seg-glide-tabs no-print" aria-label="Tenant Views">
    <span class="seg-glide" aria-hidden="true"></span>
    <a href="tenant_registration.php?tab=active" data-tab-target="#activeTenantsPane" data-tab-param="active"
        class="report-seg-btn <?php echo $tab === 'active' ? 'active' : ''; ?>">
        <i class="fas fa-user-check"></i><span>Active</span>
        <span class="maint-seg-count"><?php echo $activeCount; ?></span>
    </a>
    <a href="tenant_registration.php?tab=inactive" data-tab-target="#inactiveTenantsPane" data-tab-param="inactive"
        class="report-seg-btn <?php echo $tab === 'inactive' ? 'active' : ''; ?>">
        <i class="fas fa-user-slash"></i><span>Deactivated</span>
        <?php if ($inactiveCount > 0): ?>
            <span class="maint-seg-count"><?php echo $inactiveCount; ?></span>
        <?php endif; ?>
    </a>
</nav>
<button type="button" class="btn tax-header-control tax-header-btn-primary no-print" data-bs-toggle="modal"
    data-bs-target="#registerTenantModal">
    <i class="fas fa-plus"></i><span>Add New Tenant</span>
</button>
<?php
$headerActions = ob_get_clean();

page_header('Tenant Directory', '', [
    'subtitle' => 'Manage your registered tenants and their account details.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">
    <?php foreach (['active', 'inactive'] as $paneTab):
        $isInactivePane = ($paneTab === 'inactive');
        $idPrefix = $isInactivePane ? 'inactiveTenant' : 'tenant';
        $paneId = $isInactivePane ? 'inactiveTenantsPane' : 'activeTenantsPane';
        $isCurrentPane = ($tab === $paneTab);
        $tenants = $tenantsByTab[$paneTab];

        $totalCount = count($tenants);
        $unassignedCount = 0;
        $assignedCount = 0;
        $noEmailCount = 0;
        $movedOutCount = 0;
        foreach ($tenants as $t) {
            $homes = (int) $t['homes'];
            $pastLeases = (int) ($t['past_lease_count'] ?? 0);
            if ($homes === 0) {
                $unassignedCount++;
            } else {
                $assignedCount++;
            }
            if ($homes === 0 && $pastLeases > 0) {
                $movedOutCount++;
            }
            if (trim((string) $t['email']) === '') {
                $noEmailCount++;
            }
        }
        ?>
        <div id="<?php echo $paneId; ?>" class="<?php echo $isCurrentPane ? '' : 'd-none'; ?>">
            <div class="bento-panel p-0 overflow-hidden">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold">
                            <i
                                class="fas <?php echo $isInactivePane ? 'fa-user-slash' : 'fa-users'; ?> me-2 text-primary"></i>
                            <?php echo $isInactivePane ? 'Deactivated Tenants' : 'Registered Tenants'; ?>
                        </h6>
                        <span class="d-none" id="<?php echo $idPrefix; ?>ResultCount"></span>
                    </div>

                    <?php if (!empty($tenants)): ?>
                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                            <form method="GET" action="tenant_registration.php" id="<?php echo $idPrefix; ?>SearchForm"
                                class="m-0">
                                <input type="hidden" name="tab" value="<?php echo h($paneTab); ?>">
                                <div class="smart-search-group smart-search-compact">
                                    <i class="fas fa-search smart-search-icon"></i>
                                    <input type="text" name="search" id="<?php echo $idPrefix; ?>SearchInput"
                                        class="smart-search-input" placeholder="Search tenants..." autocomplete="off"
                                        value="<?php echo h($search); ?>">
                                    <kbd class="smart-search-kbd" id="<?php echo $idPrefix; ?>SearchKbd"
                                        title="Press / to search">/</kbd>
                                    <button type="button" class="smart-search-clear d-none"
                                        id="<?php echo $idPrefix; ?>SearchClear" title="Clear search" aria-label="Clear search">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </form>

                            <?php if (!$isInactivePane): ?>
                                <div class="filter-chips seg-glide-tabs" id="tenantFilterChips">
                                    <span class="seg-glide" aria-hidden="true"></span>
                                    <button type="button" class="filter-chip active" data-chip="all">
                                        All <span class="filter-chip-count"><?php echo $totalCount; ?></span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="unassigned">
                                        Unassigned <span class="filter-chip-count"><?php echo $unassignedCount; ?></span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="assigned">
                                        Assigned <span class="filter-chip-count"><?php echo $assignedCount; ?></span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="moved-out">
                                        Moved Out <span class="filter-chip-count"><?php echo $movedOutCount; ?></span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="no-email">
                                        Missing Email <span class="filter-chip-count"><?php echo $noEmailCount; ?></span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($tenants)): ?>
                    <div class="active-filter-bar d-none no-print" id="<?php echo $idPrefix; ?>ActiveFilterBar"></div>
                <?php endif; ?>

                <?php if (empty($tenants)): ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:56px;height:56px;">
                            <i class="fas <?php echo $isInactivePane ? 'fa-user-slash' : 'fa-users'; ?> text-primary"></i>
                        </div>
                        <?php if ($search !== ''): ?>
                            <h6 class="fw-bold mb-1">No Matching Tenants</h6>
                            <p class="text-muted small mb-3">No tenants match your current search.</p>
                            <a href="tenant_registration.php?tab=<?php echo h($paneTab); ?>"
                                class="btn btn-sm btn-outline-secondary">Reset
                                Search</a>
                        <?php elseif ($isInactivePane): ?>
                            <h6 class="fw-bold mb-1">No Deactivated Tenants</h6>
                            <p class="text-muted small mb-0">Deactivated tenant accounts will appear here.</p>
                        <?php else: ?>
                            <h6 class="fw-bold mb-1">No Active Tenants</h6>
                            <p class="text-muted small mb-3">Register your first tenant to start assigning units.</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive" id="<?php echo $idPrefix; ?>TableWrap">
                        <table class="table table-hover mb-0" id="<?php echo $idPrefix; ?>Table">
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
                                <?php foreach ($tenants as $t):
                                    $fullName = trim($t['first_name'] . ' ' . $t['surname'] . ' ' . $t['lastname']);
                                    $hasEmail = trim((string) $t['email']) !== '';
                                    $homes = (int) $t['homes'];
                                    $pastLeases = (int) ($t['past_lease_count'] ?? 0);
                                    ?>
                                    <tr class="align-middle tenant-row" data-id="<?php echo h($t['id_number']); ?>"
                                        data-name="<?php echo h($fullName); ?>" data-phone="<?php echo h($t['phone_no']); ?>"
                                        data-email="<?php echo h($t['email'] ?? ''); ?>" data-homes="<?php echo $homes; ?>"
                                        data-no-email="<?php echo $hasEmail ? '0' : '1'; ?>"
                                        data-moved-out="<?php echo ($homes === 0 && $pastLeases > 0) ? '1' : '0'; ?>">
                                        <td class="fw-semibold" data-hl="id">
                                            <?php echo h($t['id_number']); ?>
                                        </td>
                                        <td>
                                            <span data-hl="name"><?php echo h($fullName); ?></span>
                                            <?php if ($pastLeases > 0): ?>
                                                <span class="badge bg-light text-dark border ms-1" style="font-size:0.62rem;"
                                                    data-bs-toggle="tooltip"
                                                    title="<?php echo h($pastLeases . ' previous lease(s)' . (!empty($t['last_moveout']) ? ', last ended ' . date('d M Y', strtotime($t['last_moveout'])) : '')); ?>">
                                                    <i class="fas fa-rotate-left me-1"></i>Returning
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="small"><i class="fas fa-phone me-1 text-muted"></i>
                                                <span data-hl="phone">
                                                    <?php echo h($t['phone_no']); ?>
                                                </span>
                                            </div>
                                            <div class="small text-muted"><i class="fas fa-envelope me-1"></i>
                                                <span data-hl="email"
                                                    data-fallback="No email"><?php echo h($t['email'] ?: 'No email'); ?></span>
                                            </div>
                                        </td>
                                        <td class="text-center"><span class="badge bg-light text-dark border">
                                                <?php echo $homes; ?> Home(s)
                                            </span></td>
                                        <td class="text-end">
                                            <div class="d-flex justify-content-end align-items-center gap-1">
                                                <?php if ($isInactivePane): ?>
                                                    <span data-bs-toggle="tooltip" data-bs-placement="top" title="Activate">
                                                        <button type="button" class="btn-icon btn-icon-success" data-bs-toggle="modal"
                                                            data-bs-target="#activateTenantModal<?php echo h($t['id_number']); ?>"
                                                            aria-label="Activate">
                                                            <i class="fas fa-user-check"></i>
                                                        </button>
                                                    </span>
                                                <?php else: ?>
                                                    <?php if ($homes === 0): ?>
                                                        <a href="rent_out.php?tenant_id=<?php echo urlencode($t['id_number']); ?>"
                                                            class="btn-icon btn-icon-primary" data-bs-toggle="tooltip"
                                                            data-bs-placement="top" title="Rent Unit" aria-label="Rent Unit">
                                                            <i class="fas fa-home"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <span data-bs-toggle="tooltip" data-bs-placement="top"
                                                            title="Already Assigned a Unit">
                                                            <span class="btn-icon disabled" aria-disabled="true"
                                                                aria-label="Already Assigned a Unit">
                                                                <i class="fas fa-home"></i>
                                                            </span>
                                                        </span>
                                                    <?php endif; ?>
                                                    <span data-bs-toggle="tooltip" data-bs-placement="top" title="Edit">
                                                        <button type="button" class="btn-icon btn-icon-warning" data-bs-toggle="modal"
                                                            data-bs-target="#editTenantModal<?php echo h($t['id_number']); ?>"
                                                            aria-label="Edit">
                                                            <i class="fas fa-pen"></i>
                                                        </button>
                                                    </span>
                                                    <span data-bs-toggle="tooltip" data-bs-placement="top" title="Deactivate">
                                                        <button type="button" class="btn-icon btn-icon-danger" data-bs-toggle="modal"
                                                            data-bs-target="#deactivateTenantModal<?php echo h($t['id_number']); ?>"
                                                            aria-label="Deactivate">
                                                            <i class="far fa-trash-alt"></i>
                                                        </button>
                                                    </span>
                                                    <div class="dropdown">
                                                        <button type="button" class="btn-icon" data-bs-toggle="dropdown"
                                                            data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                                                            aria-label="More Actions" title="More Actions">
                                                            <i class="fas fa-ellipsis-vertical"></i>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end tenant-actions-menu">
                                                            <li>
                                                                <a class="dropdown-item"
                                                                    href="reports.php?tab=tenant&tenant_id=<?php echo urlencode($t['id_number']); ?>">
                                                                    <i class="fas fa-clock-rotate-left me-2 text-muted"></i>View History
                                                                </a>
                                                            </li>
                                                            <li>
                                                                <a class="dropdown-item"
                                                                    href="activity_log.php?user_id=<?php echo urlencode($t['id_number']); ?>">
                                                                    <i class="fas fa-clipboard-list me-2 text-muted"></i>Activity Log
                                                                </a>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                        id="<?php echo $idPrefix; ?>LiveEmptyState">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:52px;height:52px;">
                            <i class="fas fa-search text-primary"></i>
                        </div>
                        <h6 class="fw-bold mb-1">No Matching Tenants</h6>
                        <p class="text-muted small mb-3">No tenants match your active search or filter criteria.</p>
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                            id="<?php echo $idPrefix; ?>LiveResetBtn">Clear Filters</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <?php foreach ($allTenants as $t): ?>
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
                            <input type="hidden" name="tab"
                                value="<?php echo (int) $t['is_active'] === 0 ? 'inactive' : 'active'; ?>">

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
                                    <?php if ((int) $t['is_active'] === 1): ?>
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
        <div class="modal fade" id="deactivateTenantModal<?php echo h($t['id_number']); ?>" tabindex="-1"
            aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content moveout-modal">
                    <div class="moveout-modal-hero border-bottom">
                        <div class="moveout-hero-icon tone-danger">
                            <i class="fas fa-user-slash"></i>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="moveout-hero-eyebrow">Tenant Account</div>
                            <h5 class="modal-title fw-bold mb-0">Deactivate Tenant</h5>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body p-4">
                        <div class="moveout-summary-card mb-3">
                            <div class="moveout-summary-grid">
                                <div>
                                    <span class="moveout-meta-label">Tenant</span>
                                    <span class="moveout-meta-val">
                                        <?php echo h(trim($t['first_name'] . ' ' . $t['surname'])); ?>
                                    </span>
                                </div>
                                <div>
                                    <span class="moveout-meta-label">ID Number</span>
                                    <span class="moveout-meta-val">
                                        <?php echo h($t['id_number']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="moveout-info-strip">
                            <i class="fas fa-triangle-exclamation"></i>
                            <span>The tenant will no longer be able to log in. You can reactivate them later from the
                                Deactivated tab.</span>
                        </div>
                    </div>

                    <form action="delete_tenant.php" method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id_number" value="<?php echo h($t['id_number']); ?>">
                        <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-light rounded-pill px-4"
                                data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger rounded-pill px-4 fw-semibold">
                                <i class="fas fa-trash-alt me-2"></i>Confirm Deactivate
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="modal fade" id="activateTenantModal<?php echo h($t['id_number']); ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content moveout-modal">
                    <div class="moveout-modal-hero border-bottom">
                        <div class="moveout-hero-icon tone-success">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="moveout-hero-eyebrow">Tenant Account</div>
                            <h5 class="modal-title fw-bold mb-0">Activate Tenant</h5>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body p-4">
                        <div class="moveout-summary-card mb-3">
                            <div class="moveout-summary-grid">
                                <div>
                                    <span class="moveout-meta-label">Tenant</span>
                                    <span class="moveout-meta-val">
                                        <?php echo h(trim($t['first_name'] . ' ' . $t['surname'])); ?>
                                    </span>
                                </div>
                                <div>
                                    <span class="moveout-meta-label">ID Number</span>
                                    <span class="moveout-meta-val">
                                        <?php echo h($t['id_number']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="moveout-info-strip">
                            <i class="fas fa-circle-info"></i>
                            <span>The tenant will be able to log in again and access their account.</span>
                        </div>
                    </div>

                    <form action="tenant_registration.php" method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id_number" value="<?php echo h($t['id_number']); ?>">
                        <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-light rounded-pill px-4"
                                data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="activate_tenant"
                                class="btn btn-success rounded-pill px-4 fw-semibold">
                                <i class="fas fa-user-check me-2"></i>Confirm Activate
                            </button>
                        </div>
                    </form>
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
$searchJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    if (document.getElementById('tenantTable')) {
        initSmartTable({
            inputId: 'tenantSearchInput',
            clearId: 'tenantSearchClear',
            kbdId: 'tenantSearchKbd',
            activeBarId: 'tenantActiveFilterBar',
            countId: 'tenantResultCount',
            tableWrapId: 'tenantTableWrap',
            emptyStateId: 'tenantLiveEmptyState',
            resetBtnId: 'tenantLiveResetBtn',
            chipsId: 'tenantFilterChips',
            tableId: 'tenantTable',
            itemLabel: 'tenant(s)',
            searchFields: ['id', 'name', 'phone', 'email'],
            placeholders: { all: 'Search name, ID, phone or email...' },
            chipLabels: { unassigned: 'Unassigned', assigned: 'Assigned', 'moved-out': 'Moved Out', 'no-email': 'Missing Email' },
            matchChip: function (row, chip) {
                var homes = parseInt(row.dataset.homes || '0', 10);
                if (chip === 'unassigned') return homes === 0;
                if (chip === 'assigned') return homes > 0;
                if (chip === 'moved-out') return row.dataset.movedOut === '1';
                if (chip === 'no-email') return row.dataset.noEmail === '1';
                return true;
            }
        });
    }
    if (document.getElementById('inactiveTenantTable')) {
        initSmartTable({
            inputId: 'inactiveTenantSearchInput',
            clearId: 'inactiveTenantSearchClear',
            kbdId: 'inactiveTenantSearchKbd',
            activeBarId: 'inactiveTenantActiveFilterBar',
            countId: 'inactiveTenantResultCount',
            tableWrapId: 'inactiveTenantTableWrap',
            emptyStateId: 'inactiveTenantLiveEmptyState',
            resetBtnId: 'inactiveTenantLiveResetBtn',
            tableId: 'inactiveTenantTable',
            itemLabel: 'tenant(s)',
            searchFields: ['id', 'name', 'phone', 'email'],
            placeholders: { all: 'Search name, ID, phone or email...' }
        });
    }
});
JS;
page_footer($searchJs);
?>