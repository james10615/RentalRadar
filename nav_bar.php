<?php
$navRole = current_role();
$navPage = basename($_SERVER['PHP_SELF']);
$navHome = home_page($navRole);

$icons = [
    'Tenants' => 'fa-users',
    'All Properties' => 'fa-list-ul',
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

$groupIcons = [
    'Properties' => 'fa-building',
    'Money' => 'fa-coins',
    'Operations' => 'fa-sliders-h',
    'My Home' => 'fa-home',
];

$adminMenu = [
    'Overview' => ['admin_dashboard.php' => 'Dashboard'],
    'People' => ['tenant_registration.php' => 'Tenants'],
    'Properties' => [
        'properties.php' => 'All Properties',
        'leases.php' => 'Leases',
        'rent_out.php' => 'Rent Out',
        'move_out.php' => 'Move Out',
    ],
    'Money' => [
        'payments.php' => 'Payments',
        'arrears.php' => 'Arrears',
        'deposits.php' => 'Deposits',
        'expenses.php' => 'Expenses',
        'taxes.php' => 'Taxes',
        'reports.php' => 'Reports',
    ],
    'Operations' => [
        'maintenance.php' => 'Maintenance',
        'reminders.php' => 'Reminders',
        'activity_log.php' => 'Activity Log',
        'security_log.php' => 'Login Security',
    ],
    'Account' => ['profile.php' => 'Profile'],
];

$tenantMenu = [
    'My Home' => [
        'tenant_dashboard.php' => 'Dashboard',
        'tenant_payments.php' => 'My Payments',
        'tenant_maintenance.php' => 'Maintenance',
        'tenant_deposit.php' => 'My Deposit',
    ],
    'Account' => ['profile.php' => 'Profile'],
];

$menu = ($navRole === 'admin') ? $adminMenu : $tenantMenu;

$navParent = [
    'edit_property.php' => 'properties.php',
    'edit_tenant.php' => 'tenant_registration.php',
    'receipt.php' => ($navRole === 'admin') ? 'payments.php' : 'tenant_payments.php',
];
$navActive = $navParent[$navPage] ?? $navPage;
$navBadges = get_nav_badges($navRole, current_user_id());
?>
<script>if (window.innerWidth > 992 && localStorage.getItem('sidebarCollapsed') === '1') { document.body.classList.add('sidebar-collapsed'); }</script>

<div class="mobile-topbar">
    <a href="<?php echo h($navHome); ?>" class="brand-logo text-decoration-none">
        <span class="brand-badge"><i class="fas fa-building"></i></span>
        <span><?php echo h(APP_NAME); ?></span>
    </a>
    <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Open menu" aria-controls="sidebarNav"
        aria-expanded="false">
        <i class="fas fa-bars"></i>
    </button>
</div>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<aside class="sidebar" id="sidebarNav" aria-label="Primary Navigation">
    <div class="sidebar-header">
        <a href="<?php echo h($navHome); ?>" class="brand-logo">
            <span class="brand-badge"><i class="fas fa-building"></i></span>
            <span class="brand-title-wrap">
                <span class="brand-name"><?php echo h(APP_NAME); ?></span>
                <span class="brand-role-pill"><?php echo h(ucfirst($navRole ?? 'User')); ?></span>
            </span>
        </a>
        <button type="button" class="sidebar-collapse" id="sidebarCollapse" aria-label="Collapse sidebar"
            aria-expanded="true" data-label="Collapse">
            <i class="fas fa-chevron-left"></i>
        </button>
        <button type="button" class="sidebar-close d-lg-none" id="sidebarClose" aria-label="Close menu">
            <i class="fas fa-times"></i>
        </button>
    </div>

    <div class="nav-container">
        <?php foreach ($menu as $group => $items):
            $isSingle = count($items) === 1 || $navRole === 'tenant';
            $hasActive = array_key_exists($navActive, $items);
            $groupBadge = 0;
            foreach ($items as $file => $label) {
                $groupBadge += (int) ($navBadges[$file] ?? 0);
            }
            $groupSlug = preg_replace('/[^a-z0-9]+/', '-', strtolower($group));
            ?>
            <?php if ($isSingle): ?>
                <div class="menu-group"><?php echo h($group); ?></div>
                <ul class="nav-list">
                    <?php foreach ($items as $file => $label):
                        $icon = $icons[$label] ?? 'fa-circle';
                        $badgeCount = (int) ($navBadges[$file] ?? 0);
                        ?>
                        <li class="nav-item">
                            <a class="nav-link<?php echo $navActive === $file ? ' active' : ''; ?>" href="<?php echo h($file); ?>"
                                <?php echo $navActive === $file ? 'aria-current="page"' : ''; ?>>
                                <i class="fas <?php echo h($icon); ?>"></i>
                                <span><?php echo h($label); ?></span>
                                <?php if ($badgeCount > 0): ?>
                                    <span class="badge bg-danger ms-auto rounded-pill" style="font-size: 0.65rem;"
                                        aria-label="<?php echo h($badgeCount . ' notifications for ' . $label); ?>">
                                        <?php echo $badgeCount > 99 ? '99+' : $badgeCount; ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="nav-dropdown<?php echo $hasActive ? ' is-open' : ''; ?>" data-group="<?php echo h($groupSlug); ?>">
                    <button type="button" class="nav-dropdown-toggle<?php echo $hasActive ? ' has-active' : ''; ?>"
                        aria-expanded="<?php echo $hasActive ? 'true' : 'false'; ?>"
                        aria-controls="nav-panel-<?php echo h($groupSlug); ?>">
                        <?php $groupIcon = $groupIcons[$group] ?? 'fa-folder'; ?>
                        <i class="fas <?php echo h($groupIcon); ?> nav-group-icon"></i>
                        <span class="nav-dropdown-label"><?php echo h($group); ?></span>
                        <?php if ($groupBadge > 0): ?>
                            <span class="badge bg-danger rounded-pill nav-group-badge"
                                aria-label="<?php echo h($groupBadge . ' notifications in ' . $group); ?>">
                                <?php echo $groupBadge > 99 ? '99+' : $groupBadge; ?>
                            </span>
                        <?php endif; ?>
                        <i class="fas fa-chevron-down nav-caret"></i>
                    </button>
                    <div class="nav-collapse" id="nav-panel-<?php echo h($groupSlug); ?>" role="region"
                        aria-label="<?php echo h($group); ?>"
                        aria-hidden="<?php echo $hasActive ? 'false' : 'true'; ?>">
                        <div class="nav-flyout-header">
                            <?php echo h($group); ?>
                            <?php if ($groupBadge > 0): ?>
                                <span class="badge bg-danger rounded-pill"><?php echo $groupBadge > 99 ? '99+' : $groupBadge; ?></span>
                            <?php endif; ?>
                        </div>
                        <ul class="nav-list nav-sublist">
                            <?php foreach ($items as $file => $label):
                                $subIcon = $icons[$label] ?? 'fa-circle';
                                $badgeCount = (int) ($navBadges[$file] ?? 0);
                                ?>
                                <li class="nav-item">
                                    <a class="nav-link<?php echo $navActive === $file ? ' active' : ''; ?>"
                                        href="<?php echo h($file); ?>" <?php echo $navActive === $file ? 'aria-current="page"' : ''; ?>>
                                        <i class="fas <?php echo h($subIcon); ?>"></i>
                                        <span><?php echo h($label); ?></span>
                                        <?php if ($badgeCount > 0): ?>
                                            <span class="badge bg-danger ms-auto rounded-pill" style="font-size: 0.65rem;"
                                                aria-label="<?php echo h($badgeCount . ' notifications for ' . $label); ?>">
                                                <?php echo $badgeCount > 99 ? '99+' : $badgeCount; ?>
                                            </span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <div class="sidebar-footer">
        <div class="user-profile-card">
            <div class="user-avatar-sm position-relative">
                <?php echo strtoupper(substr($_SESSION['name'] ?? 'U', 0, 1)); ?>
                <span class="online-dot" aria-label="Online" title="Online"></span>
            </div>
            <div class="user-details">
                <span class="user-name"><?php echo h($_SESSION['name'] ?? 'User'); ?></span>
                <span class="user-role"><?php echo h(ucfirst($navRole ?? 'User')); ?> Account</span>
            </div>

            <form id="logoutForm" action="logout.php" method="post" class="m-0">
                <?php echo csrf_field(); ?>
                <button type="button" id="logoutTrigger" class="logout-icon border-0"
                    data-nav-tooltip="Log Out" aria-label="Log Out">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </form>
        </div>
    </div>
</aside>

<div class="logout-modal-overlay" id="logoutModalOverlay" aria-hidden="true">
    <div class="logout-modal-card" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
        <button type="button" class="logout-modal-close" id="logoutModalClose" aria-label="Close">
            <i class="fas fa-times"></i>
        </button>
        <div class="logout-modal-icon">
            <i class="fas fa-right-from-bracket"></i>
        </div>
        <div class="logout-modal-title" id="logoutModalTitle">Log out</div>
        <div class="logout-modal-subtitle">Are you sure you want to log out?</div>
        <div class="logout-modal-actions">
            <button type="button" class="btn logout-modal-cancel" id="logoutModalCancel">Cancel</button>
            <button type="button" class="btn btn-danger" id="logoutModalConfirm">Log out</button>
        </div>
    </div>
</div>

<script src="assets/js/navbar.js" defer></script>