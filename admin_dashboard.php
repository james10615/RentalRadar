<?php
require_once __DIR__ . '/helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_maintenance'])) {
    csrf_verify();
    $requestId = (int) ($_POST['request_id'] ?? 0);
    try {
        if ($requestId > 0) {
            db_exec("UPDATE maintenance_requests SET admin_seen = 1 WHERE id = ? AND admin_seen = 0", 'i', [$requestId]);
            log_activity('maintenance_dismissed', "Admin dismissed maintenance alert for request #$requestId");
        }
    } catch (Throwable $e) {
        flash_exception($e);
    }
    redirect('admin_dashboard.php');
}

if (random_int(1, 50) === 1) {
    cleanup_old_notifications();
}

$totalProperties = 0;
$occupiedProperties = 0;
$expectedMonthlyRent = 0.0;
$totalRent = 0.0;
$monthlyRent = 0.0;
$prevMonthlyRent = 0.0;
$totalTaxes = 0.0;
$monthlyTaxes = 0.0;
$prevMonthlyTaxes = 0.0;
$properties = [];
$recentPayments = [];
$monthlySeries = [];
$dashboardErrors = [];
$pendingCount = 0;
$pendingDepositReqCount = 0;
$pendingMoveOutNoticeCount = 0;
$withdrawnNoticeAlertCount = 0;
$pendingRefundsCount = 0;
$openMaintCount = 0;
$unreadMaintCount = 0;

try {
    $alerts = db_one(
        "SELECT
            (SELECT COUNT(*) FROM receipts WHERE received_by IS NULL AND status = 'Pending') AS pending_payments,
            (SELECT COUNT(*) FROM deposit_payment_requests WHERE status = 'Pending') AS pending_deposit_reqs,
            (SELECT COUNT(*) FROM move_out_notices WHERE status = 'Pending') AS pending_move_out,
            (SELECT COUNT(*) FROM move_out_notices WHERE status = 'Withdrawn' AND admin_seen = 0) AS withdrawn_move_out,
            (SELECT COUNT(*) FROM deposits WHERE status = 'Awaiting Refund') AS pending_refunds,
            (SELECT COUNT(*) FROM maintenance_requests WHERE status = 'Open') AS open_maint,
            (SELECT COUNT(*) FROM maintenance_requests WHERE admin_seen = 0 OR EXISTS (
                SELECT 1 FROM maintenance_messages m
                WHERE m.request_id = maintenance_requests.id AND m.sender = 'tenant' AND m.is_read = 0
            )) AS unread_maint"
    );

    if ($alerts !== null) {
        $pendingCount = (int) $alerts['pending_payments'];
        $pendingDepositReqCount = (int) $alerts['pending_deposit_reqs'];
        $pendingMoveOutNoticeCount = (int) $alerts['pending_move_out'];
        $withdrawnNoticeAlertCount = (int) $alerts['withdrawn_move_out'];
        $pendingRefundsCount = (int) $alerts['pending_refunds'];
        $openMaintCount = (int) $alerts['open_maint'];
        $unreadMaintCount = (int) $alerts['unread_maint'];
    }
} catch (Throwable $e) {
    error_log('RentalRadar admin dashboard alerts failed: ' . $e->getMessage());
}

try {
    $counts = db_one(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_occupied = 'occupied' THEN 1 ELSE 0 END) AS occupied
         FROM properties"
    );
    $totalProperties = (int) ($counts['total'] ?? 0);
    $occupiedProperties = (int) ($counts['occupied'] ?? 0);

    $expectedMonthlyRent = (float) (db_value(
        "SELECT COALESCE(SUM(monthly_rent), 0) FROM leases WHERE status = 'Active'"
    ) ?? 0);
} catch (Throwable $e) {
    $dashboardErrors[] = 'Property statistics could not be loaded.';
}

try {
    $properties = db_all(
        "SELECT p.id, p.property_name, p.unit_name, p.is_occupied,
                CONCAT(u.first_name, ' ', u.surname) AS tenant_name
         FROM properties p
         LEFT JOIN users u ON p.tenant_id = u.id_number
         ORDER BY (p.is_occupied = 'occupied') DESC, p.id"
    );
} catch (Throwable $e) {
    $dashboardErrors[] = 'Property list could not be loaded.';
}

try {
    $totals = db_one(
        "SELECT
            COALESCE(SUM(p.amount_paid), 0) AS total_rent,
            COALESCE(SUM(p.tax_amount), 0) AS total_taxes,
            COALESCE(SUM(CASE WHEN YEAR(p.payment_date) = YEAR(CURRENT_DATE()) AND MONTH(p.payment_date) = MONTH(CURRENT_DATE()) THEN p.amount_paid ELSE 0 END), 0) AS monthly_rent,
            COALESCE(SUM(CASE WHEN YEAR(p.payment_date) = YEAR(CURRENT_DATE()) AND MONTH(p.payment_date) = MONTH(CURRENT_DATE()) THEN p.tax_amount ELSE 0 END), 0) AS monthly_taxes,
            COALESCE(SUM(CASE WHEN DATE_FORMAT(p.payment_date, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURRENT_DATE(), INTERVAL 1 MONTH), '%Y-%m') THEN p.amount_paid ELSE 0 END), 0) AS prev_monthly_rent,
            COALESCE(SUM(CASE WHEN DATE_FORMAT(p.payment_date, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURRENT_DATE(), INTERVAL 1 MONTH), '%Y-%m') THEN p.tax_amount ELSE 0 END), 0) AS prev_monthly_taxes
         FROM payments p
         JOIN receipts r ON p.receipt_id = r.id
         WHERE r.received_by IS NOT NULL"
    );

    if ($totals !== null) {
        $totalRent = (float) $totals['total_rent'];
        $totalTaxes = (float) $totals['total_taxes'];
        $monthlyRent = (float) $totals['monthly_rent'];
        $monthlyTaxes = (float) $totals['monthly_taxes'];
        $prevMonthlyRent = (float) $totals['prev_monthly_rent'];
        $prevMonthlyTaxes = (float) $totals['prev_monthly_taxes'];
    }
} catch (Throwable $e) {
    $dashboardErrors[] = 'Financial totals could not be loaded.';
}

try {
    $rawSeries = db_all(
        "SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS ym,
                COALESCE(SUM(p.amount_paid), 0) AS rent,
                COALESCE(SUM(p.tax_amount), 0) AS tax
         FROM payments p
         JOIN receipts r ON p.receipt_id = r.id
         WHERE r.received_by IS NOT NULL
           AND p.payment_date >= DATE_FORMAT(DATE_SUB(CURRENT_DATE(), INTERVAL 5 MONTH), '%Y-%m-01')
         GROUP BY ym
         ORDER BY ym ASC"
    );
    $seriesMap = [];
    foreach ($rawSeries as $row) {
        $seriesMap[$row['ym']] = $row;
    }
    for ($i = 5; $i >= 0; $i--) {
        $ts = strtotime(date('Y-m-01') . " -{$i} months");
        $ym = date('Y-m', $ts);
        $monthlySeries[] = [
            'label' => date('M Y', $ts),
            'rent' => (float) ($seriesMap[$ym]['rent'] ?? 0),
            'tax' => (float) ($seriesMap[$ym]['tax'] ?? 0),
        ];
    }
} catch (Throwable $e) {
    $dashboardErrors[] = 'Revenue trend could not be loaded.';
}

try {
    $recentPayments = db_all(
        "SELECT p.id, p.amount_paid, r.created_at, p.payment_status,
                CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
                pr.property_name, pr.unit_name
         FROM payments p
         JOIN receipts r ON p.receipt_id = r.id
         LEFT JOIN users u ON p.tenant_id = u.id_number
         LEFT JOIN properties pr ON p.property_id = pr.id
         WHERE r.received_by IS NOT NULL
         ORDER BY r.created_at DESC, p.id DESC
         LIMIT 6"
    );
} catch (Throwable $e) {
    $dashboardErrors[] = 'Recent payments could not be loaded.';
}

$vacantProperties = max(0, $totalProperties - $occupiedProperties);
$occupancyRate = $totalProperties > 0 ? round(($occupiedProperties / $totalProperties) * 100, 1) : 0.0;
$collectionRate = $expectedMonthlyRent > 0 ? min(100, round(($monthlyRent / $expectedMonthlyRent) * 100, 1)) : 0.0;
$effectiveTaxRate = $totalRent > 0 ? round(($totalTaxes / $totalRent) * 100, 1) : 0.0;

$calcDelta = static function (float $curr, float $prev): ?float {
    if ($prev <= 0) {
        return $curr > 0 ? 100.0 : null;
    }
    return round((($curr - $prev) / $prev) * 100, 1);
};

$rentDelta = $calcDelta($monthlyRent, $prevMonthlyRent);
$taxDelta = $calcDelta($monthlyTaxes, $prevMonthlyTaxes);
$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $first = strtoupper(substr($parts[0] ?? 'U', 0, 1));
    $second = isset($parts[1]) ? strtoupper(substr($parts[1], 0, 1)) : '';
    return $first . $second;
};

$actionItems = [];
if ($openMaintCount > 0 || $unreadMaintCount > 0) {
    $actionItems[] = [
        'tone' => 'danger',
        'icon' => 'fa-tools',
        'count' => $openMaintCount,
        'label' => 'Open Maintenance',
        'href' => 'maintenance.php',
    ];
}
if ($pendingCount > 0) {
    $actionItems[] = [
        'tone' => 'warning',
        'icon' => 'fa-clock',
        'count' => $pendingCount,
        'label' => 'Pending Payments',
        'href' => 'payments.php?highlight=pending-payments',
    ];
}
if ($pendingDepositReqCount > 0) {
    $actionItems[] = [
        'tone' => 'info',
        'icon' => 'fa-vault',
        'count' => $pendingDepositReqCount,
        'label' => 'Deposit Requests',
        'href' => 'deposits.php?highlight=pending-requests',
    ];
}
if ($pendingMoveOutNoticeCount > 0) {
    $actionItems[] = [
        'tone' => 'warning',
        'icon' => 'fa-door-open',
        'count' => $pendingMoveOutNoticeCount,
        'label' => 'Move-Out Notices',
        'href' => 'move_out.php?highlight=pending-notices',
    ];
}
if ($pendingRefundsCount > 0) {
    $actionItems[] = [
        'tone' => 'info',
        'icon' => 'fa-hand-holding-usd',
        'count' => $pendingRefundsCount,
        'label' => 'Deposit Refunds',
        'href' => 'deposits.php?highlight=refund-reminder',
    ];
}
if ($withdrawnNoticeAlertCount > 0) {
    $actionItems[] = [
        'tone' => 'secondary',
        'icon' => 'fa-undo',
        'count' => $withdrawnNoticeAlertCount,
        'label' => 'Withdrawn Notices',
        'href' => 'move_out.php?tab=notices&highlight=withdrawn',
    ];
}
$totalActionCount = array_sum(array_column($actionItems, 'count'));

$extraHead = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>';
page_header('Admin Dashboard', $extraHead);
?>

<div class="container-fluid px-0 dash-modern">

    <?php foreach (array_unique($dashboardErrors) as $message): ?>
        <div class="alert alert-warning alert-dismissible fade show rounded-4 border-0 shadow-sm mb-3" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i> <?php echo h($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endforeach; ?>

    <div class="action-center-bar mb-4 <?php echo $totalActionCount > 0 ? 'has-items' : 'is-clear'; ?>">
        <div class="action-center-head">
            <span class="action-center-dot"></span>
            <span class="fw-semibold">
                <?php echo $totalActionCount > 0
                    ? $totalActionCount . ' item(s) need your attention'
                    : 'All caught up — no pending approvals or alerts'; ?>
            </span>
        </div>
        <?php if (!empty($actionItems)): ?>
            <div class="action-pills-scroller">
                <button type="button" class="action-scroll-btn is-left is-hidden" aria-label="Scroll notifications left">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <div class="action-center-pills">
                    <?php foreach ($actionItems as $item): ?>
                        <div class="action-pill-wrap">
                            <a href="<?php echo h($item['href']); ?>" class="action-pill tone-<?php echo h($item['tone']); ?>">
                                <i class="fas <?php echo h($item['icon']); ?>"></i>
                                <span class="action-pill-count"><?php echo (int) $item['count']; ?></span>
                                <span><?php echo h($item['label']); ?></span>
                                <i class="fas fa-arrow-right action-pill-arrow"></i>
                            </a>
                            <?php if (!empty($item['dismiss_maint'])): ?>
                                <form method="POST" action="admin_dashboard.php" class="m-0 d-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="request_id" value="<?php echo (int) $item['maint_id']; ?>">
                                    <button type="submit" name="dismiss_maintenance" class="action-dismiss-btn"
                                        data-bs-toggle="tooltip" title="Dismiss maintenance alert"
                                        aria-label="Dismiss maintenance alert">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="action-scroll-btn is-right is-hidden" aria-label="Scroll notifications right">
                    <i class="fas fa-chevron-right"></i>
                </button>
            </div>
        <?php endif; ?>
    </div>

    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Portfolio Occupancy</span>
                    <span class="bento-kpi-icon tone-primary"><i class="fas fa-building"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo number_format($occupiedProperties); ?><span
                            class="bento-kpi-denom">/<?php echo number_format($totalProperties); ?></span></span>
                    <span class="trend-pill tone-primary"><?php echo $occupancyRate; ?>%</span>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-primary" style="width: <?php echo $occupancyRate; ?>%;">
                    </div>
                </div>
                <div class="bento-kpi-foot">
                    <span><strong><?php echo number_format($occupiedProperties); ?></strong> Occupied</span>
                    <span><strong><?php echo number_format($vacantProperties); ?></strong> Vacant</span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Rent This Month</span>
                    <span class="bento-kpi-icon tone-success"><i class="fas fa-money-bill-wave"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo money($monthlyRent); ?></span>
                    <?php if ($rentDelta !== null): ?>
                        <span class="trend-pill <?php echo $rentDelta >= 0 ? 'tone-success' : 'tone-danger'; ?>">
                            <i class="fas <?php echo $rentDelta >= 0 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                            <?php echo abs($rentDelta); ?>%
                        </span>
                    <?php endif; ?>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-success" style="width: <?php echo $collectionRate; ?>%;">
                    </div>
                </div>
                <div class="bento-kpi-foot">
                    <span>Expected: <strong><?php echo money($expectedMonthlyRent); ?></strong></span>
                    <span>All-time: <strong><?php echo money($totalRent); ?></strong></span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Taxes This Month</span>
                    <span class="bento-kpi-icon tone-warning"><i class="fas fa-calculator"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo money($monthlyTaxes); ?></span>
                    <?php if ($taxDelta !== null): ?>
                        <span class="trend-pill <?php echo $taxDelta >= 0 ? 'tone-success' : 'tone-danger'; ?>">
                            <i class="fas <?php echo $taxDelta >= 0 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                            <?php echo abs($taxDelta); ?>%
                        </span>
                    <?php endif; ?>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-warning"
                        style="width: <?php echo min(100, $effectiveTaxRate * 4); ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>Eff. Rate: <strong><?php echo $effectiveTaxRate; ?>%</strong></span>
                    <span>All-time: <strong><?php echo money($totalTaxes); ?></strong></span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi bento-actions-card h-100">
                <div class="bento-kpi-top mb-2">
                    <span class="bento-kpi-title">Quick Actions</span>
                    <span class="bento-kpi-icon tone-slate"><i class="fas fa-bolt"></i></span>
                </div>
                <div class="quick-action-grid">
                    <a href="payments.php" class="quick-action-tile">
                        <i class="fas fa-credit-card text-success"></i>
                        <span>Payments</span>
                    </a>
                    <a href="properties.php" class="quick-action-tile">
                        <i class="fas fa-plus-circle text-primary"></i>
                        <span>Properties</span>
                    </a>
                    <a href="arrears.php" class="quick-action-tile">
                        <i class="fas fa-exclamation-circle text-danger"></i>
                        <span>Arrears</span>
                    </a>
                    <a href="maintenance.php?open=oldest_unseen" class="quick-action-tile">
                        <i class="fas fa-tools text-warning"></i>
                        <span>Repairs</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-12 col-xl-8">
            <div class="bento-panel h-100">
                <div class="bento-panel-head">
                    <div>
                        <h6 class="mb-0 fw-bold">Revenue &amp; Tax Trend</h6>
                        <small class="text-muted">Approved collections over the last 6 months</small>
                    </div>
                    <a href="reports.php" class="btn btn-sm btn-light rounded-pill px-3">Full Report</a>
                </div>
                <div class="bento-chart-wrap">
                    <canvas id="revenueTrendChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="bento-panel h-100 d-flex flex-column">
                <div class="bento-panel-head">
                    <div>
                        <h6 class="mb-0 fw-bold">Unit Breakdown</h6>
                        <small class="text-muted"><?php echo number_format($totalProperties); ?> total units</small>
                    </div>
                    <a href="rent_out.php" class="btn btn-sm btn-light rounded-pill px-3">Rent Out</a>
                </div>
                <div class="bento-donut-wrap flex-grow-1">
                    <canvas id="occupancyDonutChart"></canvas>
                    <div class="donut-center">
                        <div class="donut-pct tabular-nums"><?php echo $occupancyRate; ?>%</div>
                        <div class="donut-sub">Occupied</div>
                    </div>
                </div>
                <div class="bento-kpi-foot pt-2 border-top mt-2">
                    <span><i class="fas fa-circle text-primary me-1" style="font-size:.55rem;"></i> Occupied:
                        <strong><?php echo number_format($occupiedProperties); ?></strong></span>
                    <span><i class="fas fa-circle text-secondary me-1 opacity-50" style="font-size:.55rem;"></i>
                        Vacant:
                        <strong><?php echo number_format($vacantProperties); ?></strong></span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 g-xl-4">
        <div class="col-12 col-xl-7">
            <div class="bento-panel p-0 overflow-hidden h-100">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold"><i class="fas fa-list-ul me-2 text-primary"></i>Property Status
                        </h6>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="filter-chips seg-glide-tabs" id="dashPropFilter">
                            <span class="seg-glide" aria-hidden="true"></span>
                            <button type="button" class="filter-chip active" data-filter="all">
                                All <span
                                    class="filter-chip-count tabular-nums"><?php echo number_format($totalProperties); ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-filter="occupied">
                                Occupied <span
                                    class="filter-chip-count tabular-nums"><?php echo number_format($occupiedProperties); ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-filter="vacant">
                                Vacant <span
                                    class="filter-chip-count tabular-nums"><?php echo number_format($vacantProperties); ?></span>
                            </button>
                        </div>
                        <a href="properties.php" class="btn btn-sm btn-link text-decoration-none p-0 ms-1">View
                            All</a>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($properties)): ?>
                        <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                style="width:56px;height:56px;">
                                <i class="fas fa-building text-primary"></i>
                            </div>
                            <h6 class="fw-bold mb-1">No Properties Found</h6>
                            <p class="text-muted small mb-3">Properties and unit occupancy statuses will appear here.
                            </p>
                            <a href="properties.php" class="btn btn-sm btn-primary">Add Property</a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0" id="dashPropTable">
                                <thead>
                                    <tr>
                                        <th>Unit</th>
                                        <th>Tenant</th>
                                        <th class="text-end">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($properties as $property):
                                        $val = strtolower(trim((string) ($property['is_occupied'] ?? '')));
                                        $isOccupied = in_array($val, ['occupied', '1', 'yes', 'true'], true);
                                        $name = trim((string) ($property['tenant_name'] ?? ''));
                                        ?>
                                        <tr data-status="<?php echo $isOccupied ? 'occupied' : 'vacant'; ?>">
                                            <td>
                                                <div class="fw-semibold text-dark">
                                                    <?php echo h($property['property_name']); ?>
                                                </div>
                                                <div class="small text-muted"><?php echo h($property['unit_name']); ?></div>
                                            </td>
                                            <td>
                                                <?php if ($name !== ''): ?>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <span class="mini-avatar"><?php echo h($initialsOf($name)); ?></span>
                                                        <span class="fw-medium"><?php echo h($name); ?></span>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted fst-italic">Vacant</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <?php if ($isOccupied): ?>
                                                    <span class="badge badge-occupied">Occupied</span>
                                                <?php else: ?>
                                                    <span class="badge badge-unoccupied">Unoccupied</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                            id="dashPropEmpty">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                style="width:52px;height:52px;">
                                <i class="fas fa-building text-primary"></i>
                            </div>
                            <h6 class="fw-bold mb-1" id="dashPropEmptyTitle">No Properties Found</h6>
                            <p class="text-muted small mb-0" id="dashPropEmptySub">No properties match this filter.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="bento-panel p-0 overflow-hidden h-100">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-history me-2 text-primary"></i>Recent Approved
                        Payments
                    </h6>
                    <a href="payments.php?tab=history#approvedHistoryCard"
                        class="btn btn-sm btn-link text-decoration-none p-0">View All</a>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($recentPayments)): ?>
                        <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                style="width:56px;height:56px;">
                                <i class="fas fa-receipt text-primary"></i>
                            </div>
                            <h6 class="fw-bold mb-1">No Approved Payments</h6>
                            <p class="text-muted small mb-0">Approved rent payments will appear here.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Tenant</th>
                                        <th>Amount</th>
                                        <th class="text-end">Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentPayments as $payment):
                                        $tName = trim((string) ($payment['tenant_name'] ?: 'Unknown'));
                                        ?>
                                        <tr class="align-middle">
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span
                                                        class="mini-avatar tone-success"><?php echo h($initialsOf($tName)); ?></span>
                                                    <div class="min-w-0">
                                                        <div class="fw-semibold text-truncate" style="max-width: 140px;">
                                                            <?php echo h($tName); ?>
                                                        </div>
                                                        <div class="small text-muted text-truncate" style="max-width: 140px;">
                                                            <?php echo h($payment['property_name'] . ' - ' . $payment['unit_name']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-success tabular-nums">
                                                    <?php echo money($payment['amount_paid']); ?>
                                                </div>
                                                <?php echo status_badge($payment['payment_status']); ?>
                                            </td>
                                            <td class="small text-muted text-nowrap text-end tabular-nums">
                                                <?php echo date('d M, H:i', strtotime($payment['created_at'])); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$chartLabelsJson = json_encode(array_column($monthlySeries, 'label'));
$chartRentJson = json_encode(array_column($monthlySeries, 'rent'));
$chartTaxJson = json_encode(array_column($monthlySeries, 'tax'));
$occCount = (int) $occupiedProperties;
$vacCount = (int) $vacantProperties;

$extraJs = <<<JS
document.addEventListener('DOMContentLoaded', function () {
    var chipWrap = document.getElementById('dashPropFilter');
    if (chipWrap) {
        var rows = document.querySelectorAll('#dashPropTable tbody tr');
        var tableWrap = document.getElementById('dashPropTable')
            ? document.getElementById('dashPropTable').closest('.table-responsive')
            : null;
        var emptyEl = document.getElementById('dashPropEmpty');
        var emptyTitle = document.getElementById('dashPropEmptyTitle');
        var emptySub = document.getElementById('dashPropEmptySub');

        function applyPropFilter(btn) {
            var f = btn.dataset.filter;
            var shown = 0;
            rows.forEach(function (r) {
                var matches = (f === 'all' || r.dataset.status === f);
                if (matches && shown < 6) {
                    r.style.display = '';
                    shown++;
                } else {
                    r.style.display = 'none';
                }
            });

            if (tableWrap) tableWrap.classList.toggle('d-none', shown === 0);
            if (emptyEl) {
                emptyEl.classList.toggle('d-none', shown > 0);
                emptyEl.classList.toggle('d-flex', shown === 0);
            }
            if (shown === 0 && emptyTitle && emptySub) {
                if (f === 'vacant') {
                    emptyTitle.textContent = 'No Vacant Properties';
                    emptySub.textContent = 'All units are currently occupied.';
                } else if (f === 'occupied') {
                    emptyTitle.textContent = 'No Occupied Properties';
                    emptySub.textContent = 'No units are currently occupied.';
                } else {
                    emptyTitle.textContent = 'No Properties Found';
                    emptySub.textContent = 'Add a property to get started.';
                }
            }
        }

        chipWrap.querySelectorAll('.filter-chip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                chipWrap.querySelectorAll('.filter-chip').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                applyPropFilter(btn);
            });
        });

        var initialBtn = chipWrap.querySelector('.filter-chip.active');
        if (initialBtn) applyPropFilter(initialBtn);
    }

    if (typeof Chart === 'undefined') return;
    var trendEl = document.getElementById('revenueTrendChart');
    if (trendEl) {
        new Chart(trendEl, {
            type: 'bar',
            data: {
                labels: {$chartLabelsJson},
                datasets: [
                    {
                        label: 'Rent (Kshs)',
                        data: {$chartRentJson},
                        backgroundColor: '#2563eb',
                        borderRadius: 6,
                        barPercentage: 0.65
                    },
                    {
                        label: 'Taxes (Kshs)',
                        data: {$chartTaxJson},
                        backgroundColor: '#f59e0b',
                        borderRadius: 6,
                        barPercentage: 0.65
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top', align: 'end', labels: { boxWidth: 10, usePointStyle: true, font: { family: 'Inter', size: 12 } } }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 11 }, color: '#64748b' } },
                    y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { family: 'Inter', size: 11 }, color: '#64748b' } }
                }
            }
        });
    }

    var donutEl = document.getElementById('occupancyDonutChart');
    if (donutEl) {
        new Chart(donutEl, {
            type: 'doughnut',
            data: {
                labels: ['Occupied', 'Vacant'],
                datasets: [{
                    data: [{$occCount}, {$vacCount}],
                    backgroundColor: ['#2563eb', '#e2e8f0'],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '74%',
                plugins: { legend: { display: false } }
            }
        });
    }
    var clearBar = document.querySelector('.action-center-bar.is-clear');
    if (clearBar) {
        setTimeout(function () {
            clearBar.classList.add('is-dismissed');
            setTimeout(function () {
                clearBar.remove();
            }, 450);
        }, 3500);
    }


    document.querySelectorAll(".action-pills-scroller").forEach(function (wrap) {
    var list = wrap.querySelector(".action-center-pills");
    var leftBtn = wrap.querySelector(".action-scroll-btn.is-left");
    var rightBtn = wrap.querySelector(".action-scroll-btn.is-right");
    if (!list || !leftBtn || !rightBtn) return;

    function updateArrows() {
      var hasOverflow = list.scrollWidth > list.clientWidth + 1;
      leftBtn.classList.toggle("is-hidden", !hasOverflow || list.scrollLeft <= 1);
      rightBtn.classList.toggle(
        "is-hidden",
        !hasOverflow || list.scrollLeft + list.clientWidth >= list.scrollWidth - 1
      );
    }

    leftBtn.addEventListener("click", function () {
      list.scrollBy({ left: -180, behavior: "smooth" });
    });
    rightBtn.addEventListener("click", function () {
      list.scrollBy({ left: 180, behavior: "smooth" });
    });

    list.addEventListener("scroll", updateArrows, { passive: true });
    window.addEventListener("resize", updateArrows);
    updateArrows();
  });


});
JS;
page_footer($extraJs);
?>