<?php
$navRole = current_role();
$navPage = basename($_SERVER['PHP_SELF']);
$navHome = $navRole === 'admin'
    ? 'admin_dashboard.php'
    : 'tenant_dashboard.php';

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
    'My Deposit' => 'fa-vault',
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
        'tenant_maintenance.php' => 'Maintenance',
        'tenant_deposit.php' => 'My Deposit'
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
        $counts = db_one(
            "SELECT
                (SELECT COUNT(*) FROM maintenance_requests WHERE status = 'Open') AS maintenance,
                (SELECT COUNT(*) FROM receipts WHERE received_by IS NULL AND status = 'Pending') AS payments,
                (SELECT COUNT(*) FROM deposits WHERE status = 'Awaiting Refund') AS deposits,
                (SELECT COUNT(*) FROM deposit_payment_requests WHERE status = 'Pending') AS deposit_requests,
                (SELECT COUNT(*) FROM move_out_notices WHERE status = 'Pending' OR admin_seen = 0) AS move_out_notices"
        );

        $navBadges = array_filter([
            'maintenance.php' => (int) ($counts['maintenance'] ?? 0),
            'payments.php' => (int) ($counts['payments'] ?? 0),
            'deposits.php' => (int) ($counts['deposits'] ?? 0) + (int) ($counts['deposit_requests'] ?? 0),
            'move_out.php' => (int) ($counts['move_out_notices'] ?? 0),
        ], fn($c) => $c > 0);

    } catch (Throwable $e) {
        error_log('RentalRadar navbar badges failed: ' . $e->getMessage());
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

        $unreadDeposit = (int) db_value(
            "SELECT COUNT(*) FROM tenant_notifications
             WHERE tenant_id = ? AND is_read = 0
             AND type IN ('deposit_payment_approved', 'deposit_payment_declined',
                          'deposit_pending', 'deposit_refunded',
                          'move_out_notice_acknowledged', 'move_out_notice_declined')",
            's',
            [current_user_id()]
        );
        if ($unreadDeposit > 0) {
            $navBadges['tenant_deposit.php'] = $unreadDeposit;
        }
    } catch (Throwable $e) {
        // Silent fail
    }
}

?>


<div class="mobile-topbar">
    <a href="<?php echo h($navHome); ?>" class="brand-logo text-decoration-none">
        <?php echo h(APP_NAME); ?>
    </a>
    <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Open menu" aria-controls="sidebarNav"
        aria-expanded="false">
        <i class="fas fa-bars"></i>
    </button>
</div>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="sidebar" id="sidebarNav">
    <div class="sidebar-header">
        <a href="<?php echo h($navHome); ?>" class="brand-logo">
            <i class="fas fa-building text-primary me-2"></i>
            <span class="brand-name"><?php echo h(APP_NAME); ?></span>
        </a>
        <button type="button" class="sidebar-collapse" id="sidebarCollapse" aria-label="Collapse sidebar"
            aria-expanded="true">
            <i class="fas fa-chevron-left"></i>
        </button>
    </div>

    <div class="nav-container">
        <?php foreach ($menu as $group => $items): ?>
            <div class="menu-group"><?php echo h($group); ?></div>
            <ul class="nav-list">
                <?php foreach ($items as $file => $label):
                    $icon = $icons[$label] ?? 'fa-circle';
                    ?>
                    <li class="nav-item">
                        <a class="nav-link<?php echo $navActive === $file ? ' active' : ''; ?>" href="<?php echo h($file); ?>"
                            <?php echo $navActive === $file ? 'aria-current="page"' : ''; ?>>
                            <i class="fas <?php echo $icon; ?>"></i>
                            <span><?php echo h($label); ?></span>
                            <?php if (isset($navBadges[$file])): ?>
                                <?php
                                $badgeCount = (int) $navBadges[$file];
                                $badgeDisplay = $badgeCount > 99 ? '99+' : (string) $badgeCount;
                                ?>
                                <span class="badge bg-danger ms-auto rounded-pill" style="font-size: 0.65rem;"
                                    aria-label="<?php echo h($badgeCount . ' notifications for ' . $label); ?>">
                                    <?php echo $badgeDisplay; ?>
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

            <form action="logout.php" method="post" class="m-0">
                <?php echo csrf_field(); ?>
                <button type="submit" class="logout-icon border-0 bg-transparent" data-bs-toggle="tooltip"
                    data-bs-placement="top" title="Log Out" aria-label="Log Out">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.bootstrap && bootstrap.Tooltip) {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (element) {
                new bootstrap.Tooltip(element);
            });
        }

        var activeLink = document.querySelector('.sidebar .nav-link.active');
        if (activeLink) {
            activeLink.scrollIntoView({ block: 'center' });
        }

        var navTooltip = document.createElement('div');
        navTooltip.className = 'nav-hover-tooltip';
        document.body.appendChild(navTooltip);

        document.querySelectorAll('.sidebar .nav-link').forEach(function (link) {
            var label = link.querySelector('span:not(.badge)');
            if (!label) return;

            link.addEventListener('mouseenter', function () {
                if (!document.body.classList.contains('sidebar-collapsed')) return;

                var rect = link.getBoundingClientRect();
                navTooltip.textContent = label.textContent;
                navTooltip.style.top = (rect.top + rect.height / 2) + 'px';
                navTooltip.style.left = (rect.right + 10) + 'px';
                navTooltip.style.transform = 'translateY(-50%)';
                navTooltip.classList.add('show');
            });

            link.addEventListener('mouseleave', function () {
                navTooltip.classList.remove('show');
            });
        });

        var sidebar = document.getElementById('sidebarNav');
        var toggle = document.getElementById('sidebarToggle');
        var backdrop = document.getElementById('sidebarBackdrop');
        var collapseButton = document.getElementById('sidebarCollapse');

        function setCollapsed(collapsed) {
            document.body.classList.toggle('sidebar-collapsed', collapsed);
            collapseButton.setAttribute('aria-expanded', String(!collapsed));
            collapseButton.setAttribute(
                'aria-label',
                collapsed ? 'Expand sidebar' : 'Collapse sidebar'
            );
            collapseButton.querySelector('i').className =
                collapsed ? 'fas fa-chevron-right' : 'fas fa-chevron-left';
            localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0');
        }

        if (collapseButton) {
            setCollapsed(localStorage.getItem('sidebarCollapsed') === '1');

            collapseButton.addEventListener('click', function () {
                setCollapsed(!document.body.classList.contains('sidebar-collapsed'));
            });
        }

        function setSidebar(open) {
            sidebar.classList.toggle('sidebar-open', open);
            backdrop.classList.toggle('show', open);
            document.body.classList.toggle('sidebar-is-open', open);
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');

            if (open) {
                var firstLink = sidebar.querySelector('a, button');
                if (firstLink) firstLink.focus();
            }
        }

        function closeSidebar() {
            setSidebar(false);
            toggle.focus();
        }

        toggle.addEventListener('click', function () {
            setSidebar(!sidebar.classList.contains('sidebar-open'));
        });

        backdrop.addEventListener('click', closeSidebar);

        document.addEventListener('keydown', function (event) {
            if (!sidebar.classList.contains('sidebar-open')) return;

            if (event.key === 'Escape') {
                closeSidebar();
                return;
            }

            if (event.key === 'Tab') {
                var focusable = sidebar.querySelectorAll(
                    'a[href], button:not([disabled]), input:not([disabled])'
                );

                if (!focusable.length) return;

                var first = focusable[0];
                var last = focusable[focusable.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });
    });
</script>