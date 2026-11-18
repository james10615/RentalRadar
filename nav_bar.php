<?php
$navRole = current_role();
$navPage = basename($_SERVER['PHP_SELF']);

$icons = [
    'Dashboard' => 'fa-th-large',
    'Tenants' => 'fa-users',
    'Properties' => 'fa-building',
    'Leases' => 'fa-file-contract',
    'Rent Out' => 'fa-key',
    'Move Out' => 'fa-door-open',
    'Payments' => 'fa-credit-card',
    'Arrears' => 'fa-exclamation-circle',
    'Deposits' => 'fa-vault',
    'Expenses' => 'fa-receipt',
    'Taxes' => 'fa-calculator',
    'Reports' => 'fa-chart-pie',
    'Maintenance' => 'fa-tools',
    'Reminders' => 'fa-bell',
    'Activity Log' => 'fa-history',
    'Login Security' => 'fa-user-shield',
    'Profile' => 'fa-user-cog',
    'Logout' => 'fa-sign-out-alt',
    'Dashboard' => 'fa-home',
    'My Payments' => 'fa-wallet',
];

$adminMenu = [
    'Overview' => ['admin_dashboard.php' => 'Dashboard'],
    'People' => ['tenant_registration.php' => 'Tenants'],
    'Properties' => ['properties.php' => 'Properties', 'leases.php' => 'Leases', 'rent_out.php' => 'Rent Out', 'move_out.php' => 'Move Out'],
    'Money' => [
        'payments.php' => 'Payments',
        'arrears.php' => 'Arrears',
        'deposits.php' => 'Deposits',
        'expenses.php' => 'Expenses',
        'taxes.php' => 'Taxes',
        'reports.php' => 'Reports'
    ],
    'Operations' => ['maintenance.php' => 'Maintenance', 'reminders.php' => 'Reminders', 'activity_log.php' => 'Activity Log', 'security_log.php' => 'Login Security'],
    'Account' => ['profile.php' => 'Profile'],
];

$tenantMenu = [
    'My Home' => [
        'tenant_dashboard.php' => 'Dashboard',
        'tenant_payments.php' => 'My Payments',
        'tenant_maintenance.php' => 'Maintenance'
    ],
    'Account' => ['profile.php' => 'Profile'],
];

$menu = ($navRole === 'admin') ? $adminMenu : $tenantMenu;

$navParent = [
    'edit_property.php' => 'properties.php',
    'edit_tenant.php' => 'tenant_registration.php',
    'receipt.php' => ($navRole === 'admin') ? 'payments.php' : 'tenant_payments.php',
];
$navActive = isset($navParent[$navPage]) ? $navParent[$navPage] : $navPage;

$navBadges = [];
if ($navRole === 'admin') {
    try {
        $openMaint = (int) db_value("SELECT COUNT(*) FROM maintenance_requests WHERE status = 'Open'");
        if ($openMaint > 0) {
            $navBadges['maintenance.php'] = $openMaint;
        }

        $pendingPayments = (int) db_value(
            "SELECT COUNT(*) FROM receipts WHERE received_by IS NULL AND status = 'Pending'",
            ''
        );
        if ($pendingPayments > 0) {
            $navBadges['payments.php'] = $pendingPayments;
        }

        $pendingRefunds = (int) db_value(
            "SELECT COUNT(*) FROM deposits WHERE status = 'Awaiting Refund'",
            ''
        );
        if ($pendingRefunds > 0) {
            $navBadges['deposits.php'] = $pendingRefunds;
        }

    } catch (Throwable $e) {
        // Silent fail
    }
}

if ($navRole === 'tenant') {
    try {
        $unreadMaint = (int) db_value(
            "SELECT COUNT(*) FROM maintenance_requests WHERE tenant_id = ? AND tenant_seen = 0",
            's',
            [current_user_id()]
        );
        if ($unreadMaint > 0) {
            $navBadges['tenant_maintenance.php'] = $unreadMaint;
        }
    } catch (Throwable $e) {
        // Silent fail
    }
}

?>


<div class="mobile-topbar">
    <a href="admin_dashboard.php" class="brand-logo text-decoration-none">
        <?php echo h(APP_NAME); ?>
    </a>
    <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Open menu">
        <i class="fas fa-bars"></i>
    </button>
</div>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="sidebar" id="sidebarNav">
    <div class="sidebar-header">
        <a href="admin_dashboard.php" class="brand-logo">
            <i class="fas fa-building text-primary me-2"></i><?php echo h(APP_NAME); ?>
        </a>
    </div>

    <div class="nav-container">
        <?php foreach ($menu as $group => $items): ?>
            <div class="menu-group"><?php echo h($group); ?></div>
            <ul class="nav-list">
                <?php foreach ($items as $file => $label):
                    $icon = $icons[$label] ?? 'fa-circle';
                    ?>
                    <li class="nav-item">
                        <a class="nav-link<?php echo $navActive === $file ? ' active' : ''; ?>" href="<?php echo h($file); ?>">
                            <i class="fas <?php echo $icon; ?>"></i>
                            <span><?php echo h($label); ?></span>
                            <?php if (isset($navBadges[$file])): ?>
                                <span class="badge bg-danger ms-auto rounded-pill" style="font-size: 0.65rem;">
                                    <?php echo (int) $navBadges[$file]; ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    </div>

    <div class="sidebar-footer">
        <div class="user-profile-card">
            <div class="user-avatar-sm">
                <?php echo strtoupper(substr($_SESSION['name'] ?? 'U', 0, 1)); ?>
            </div>
            <div class="user-details">
                <span class="user-name"><?php echo h($_SESSION['name'] ?? 'User'); ?></span>
                <span class="user-role"><?php echo h(ucfirst($navRole)); ?> Account</span>
            </div>
            <a href="logout.php" class="logout-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Log Out">
                <i class="fas fa-sign-out-alt"></i>
            </a>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });

        var activeLink = document.querySelector('.sidebar .nav-link.active');
        if (activeLink) {
            activeLink.scrollIntoView({ block: 'center' });
        }

        var sidebar = document.getElementById('sidebarNav');
        var toggle = document.getElementById('sidebarToggle');
        var backdrop = document.getElementById('sidebarBackdrop');

        function closeSidebar() {
            sidebar.classList.remove('sidebar-open');
            backdrop.classList.remove('show');
        }
        if (toggle) {
            toggle.addEventListener('click', function () {
                sidebar.classList.add('sidebar-open');
                backdrop.classList.add('show');
            });
        }
        if (backdrop) {
            backdrop.addEventListener('click', closeSidebar);
        }
    });
</script>