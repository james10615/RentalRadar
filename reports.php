<?php
require_once 'helpers.php';
require_admin();

$all_properties = db_all("SELECT id, property_name, unit_name, rent, is_occupied FROM properties ORDER BY property_name, unit_name");
$all_tenants = db_all("SELECT id_number, first_name, surname, phone_no FROM users WHERE role = 'tenant' ORDER BY first_name, surname");

$selected_prop = (int) ($_GET['prop_id'] ?? 0);
$selected_tenant = clean($_GET['tenant_id'] ?? '');
$tab = $_GET['tab'] ?? 'portfolio';
if (!in_array($tab, ['portfolio', 'property', 'tenant'], true)) {
    $tab = 'portfolio';
}

$portfolioTotals = db_one(
    "SELECT COALESCE(SUM(p.amount_paid), 0) AS total_revenue,
            COALESCE(SUM(p.tax_amount), 0) AS total_tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     WHERE r.received_by IS NOT NULL"
);
$totalExpenses = (float) (db_value("SELECT COALESCE(SUM(amount), 0) FROM expenses") ?? 0);
$totalRevenue = (float) ($portfolioTotals['total_revenue'] ?? 0);
$totalTax = (float) ($portfolioTotals['total_tax'] ?? 0);
$netIncome = $totalRevenue - $totalExpenses;
$netMargin = $totalRevenue > 0 ? round(($netIncome / $totalRevenue) * 100, 1) : 0.0;

$prop_count = count($all_properties);
$occ_count = 0;
foreach ($all_properties as $ap) {
    if (($ap['is_occupied'] ?? '') === 'occupied') {
        $occ_count++;
    }
}
$vac_count = max(0, $prop_count - $occ_count);
$occupancy_rate = $prop_count > 0 ? round(($occ_count / $prop_count) * 100, 1) : 0.0;

$unitDirectory = db_all(
    "SELECT p.id, p.property_name, p.unit_name, p.rent, p.is_occupied,
            p.tenant_id,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            COALESCE(rev.paid_sum, 0) AS lifetime_paid
     FROM properties p
     LEFT JOIN users u ON p.tenant_id = u.id_number
     LEFT JOIN (
         SELECT pay.property_id, SUM(pay.amount_paid) AS paid_sum
         FROM payments pay
         JOIN receipts rc ON pay.receipt_id = rc.id
         WHERE rc.received_by IS NOT NULL
         GROUP BY pay.property_id
     ) rev ON rev.property_id = p.id
     ORDER BY (p.is_occupied = 'occupied') DESC, p.property_name, p.unit_name"
);

if (($_GET['export'] ?? '') === 'portfolio_units') {
    $rows = [];
    foreach ($unitDirectory as $u) {
        $isOcc = ($u['is_occupied'] ?? '') === 'occupied';
        $rows[] = [
            $u['property_name'],
            $u['unit_name'],
            $isOcc ? 'Occupied' : 'Vacant',
            $isOcc ? ($u['tenant_name'] ?: '—') : '—',
            $u['rent'],
            $u['lifetime_paid'],
        ];
    }
    export_csv('portfolio_units_report.csv', ['Property', 'Unit', 'Status', 'Tenant', 'Monthly Rent', 'Lifetime Paid'], $rows);
}

$prop_report = null;
$prev_prop_id = 0;
$next_prop_id = 0;
if ($selected_prop > 0) {
    foreach ($all_properties as $idx => $ap) {
        if ((int) $ap['id'] === $selected_prop) {
            if ($idx > 0)
                $prev_prop_id = (int) $all_properties[$idx - 1]['id'];
            if ($idx < count($all_properties) - 1)
                $next_prop_id = (int) $all_properties[$idx + 1]['id'];
            break;
        }
    }

    $prop_info = db_one("SELECT * FROM properties WHERE id = ?", 'i', [$selected_prop]);
    if ($prop_info) {
        $current_tenant = null;
        if ($prop_info['is_occupied'] === 'occupied' && !empty($prop_info['tenant_id'])) {
            $current_tenant = db_one("SELECT first_name, surname, phone_no FROM users WHERE id_number = ?", 's', [$prop_info['tenant_id']]);
        }

        $total_revenue = (float) db_value(
            "SELECT COALESCE(SUM(p.amount_paid), 0) FROM payments p
             JOIN receipts r ON p.receipt_id = r.id
             WHERE p.property_id = ? AND r.received_by IS NOT NULL",
            'i',
            [$selected_prop]
        );

        $prop_expenses = (float) db_value(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE property_id = ?",
            'i',
            [$selected_prop]
        );

        $history = db_all(
            "SELECT l.start_date, l.end_date, l.move_out_date, l.status AS lease_status, l.monthly_rent,
                    CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
                    (SELECT COALESCE(SUM(p2.amount_paid), 0)
                     FROM payments p2
                     JOIN receipts r2 ON p2.receipt_id = r2.id
                     WHERE p2.property_id = l.property_id AND p2.lease_id = l.id AND r2.received_by IS NOT NULL) AS total_paid
             FROM leases l
             JOIN users u ON l.tenant_id = u.id_number
             WHERE l.property_id = ?
             ORDER BY l.start_date DESC, l.id DESC",
            'i',
            [$selected_prop]
        );

        if (($_GET['export'] ?? '') === 'property_leases') {
            $rows = [];
            foreach ($history as $hRow) {
                $rows[] = [
                    $hRow['tenant_name'],
                    $hRow['start_date'],
                    $hRow['move_out_date'] ?: ($hRow['end_date'] ?: 'Active'),
                    $hRow['monthly_rent'],
                    $hRow['total_paid'],
                ];
            }
            export_csv("property_{$selected_prop}_leases.csv", ['Tenant', 'Start Date', 'End / Move-Out', 'Monthly Rent', 'Total Paid'], $rows);
        }

        $prop_report = [
            'info' => $prop_info,
            'current_tenant' => $current_tenant,
            'revenue' => $total_revenue,
            'expenses' => $prop_expenses,
            'net' => $total_revenue - $prop_expenses,
            'history' => $history,
        ];
    }
}

$tenant_report = null;
if ($selected_tenant !== '') {
    $t_info = db_one("SELECT * FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$selected_tenant]);
    if ($t_info) {
        $current_tenancy = db_one(
            "SELECT COALESCE(p.property_name, 'Deleted Property') AS property_name,
                    COALESCE(p.unit_name, '—') AS unit_name,
                    l.monthly_rent, l.start_date
             FROM leases l
             LEFT JOIN properties p ON l.property_id = p.id
             WHERE l.tenant_id = ? AND l.status = 'Active'
             LIMIT 1",
            's',
            [$selected_tenant]
        );

        $leaseHistory = db_all(
            "SELECT l.id AS lease_id, l.start_date, l.end_date, l.move_out_date, l.move_out_at,
                    l.monthly_rent, l.status, l.notes,
                    COALESCE(p.property_name, 'Deleted Property') AS property_name,
                    COALESCE(p.unit_name, '—') AS unit_name,
                    d.status AS deposit_status, d.amount_paid AS deposit_paid,
                    d.deductions AS deposit_deductions, d.refund_amount AS deposit_refund_amount,
                    (SELECT COALESCE(SUM(p2.amount_paid), 0)
                     FROM payments p2 JOIN receipts r2 ON p2.receipt_id = r2.id
                     WHERE p2.lease_id = l.id AND r2.received_by IS NOT NULL) AS total_paid
             FROM leases l
             LEFT JOIN properties p ON p.id = l.property_id
             LEFT JOIN deposits d ON d.lease_id = l.id
             WHERE l.tenant_id = ?
             ORDER BY l.start_date DESC, l.id DESC",
            's',
            [$selected_tenant]
        );

        $payments = db_all(
            "SELECT r.id AS receipt_id, r.payment_date, r.payment_method, r.reference_code,
                    p.amount_paid, p.tax_amount, p.payment_due_date,
                    COALESCE(pr.property_name, 'Deleted Property') AS property_name,
                    COALESCE(pr.unit_name, '—') AS unit_name
             FROM payments p
             JOIN receipts r ON p.receipt_id = r.id
             LEFT JOIN properties pr ON p.property_id = pr.id
             WHERE p.tenant_id = ? AND r.received_by IS NOT NULL
             ORDER BY r.payment_date DESC, p.id DESC",
            's',
            [$selected_tenant]
        );

        $deposit = db_one(
            "SELECT d.amount_due, d.amount_paid, d.status, d.deductions, d.refund_amount,
                    l.status AS lease_status
             FROM deposits d
             LEFT JOIN leases l ON l.id = d.lease_id
             WHERE d.tenant_id = ? ORDER BY d.id DESC LIMIT 1",
            's',
            [$selected_tenant]
        );

        if (($_GET['export'] ?? '') === 'tenant_payments') {
            $rows = [];
            foreach ($payments as $pm) {
                $rows[] = [
                    $pm['payment_date'],
                    $pm['property_name'] . ' - ' . $pm['unit_name'],
                    $pm['payment_method'],
                    $pm['reference_code'] ?: '—',
                    $pm['amount_paid'],
                    $pm['tax_amount'],
                ];
            }
            export_csv("tenant_{$selected_tenant}_payments.csv", ['Date', 'Property & Unit', 'Method', 'Reference', 'Amount Paid', 'Tax'], $rows);
        }

        $tenant_report = [
            'info' => $t_info,
            'current_tenancy' => $current_tenancy,
            'lease_history' => $leaseHistory,
            'payments' => $payments,
            'total_paid' => (float) array_sum(array_column($payments, 'amount_paid')),
            'total_tax' => (float) array_sum(array_column($payments, 'tax_amount')),
            'deposit' => $deposit,
        ];
    }
}

$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $first = strtoupper(substr($parts[0] ?? 'U', 0, 1));
    $second = isset($parts[1]) ? strtoupper(substr($parts[1], 0, 1)) : '';
    return $first . $second;
};

$extractArrearsNote = static function (?string $notes): ?string {
    if (!$notes || strpos($notes, 'Arrears at move-out:') === false) {
        return null;
    }
    $part = substr($notes, strpos($notes, 'Arrears at move-out:') + strlen('Arrears at move-out:'));
    $part = explode(' | ', $part)[0];
    return trim($part) ?: null;
};

$exportUrl = '';
if ($tab === 'portfolio') {
    $exportUrl = 'reports.php?tab=portfolio&export=portfolio_units';
} elseif ($tab === 'property' && $selected_prop > 0 && $prop_report) {
    $exportUrl = 'reports.php?tab=property&prop_id=' . $selected_prop . '&export=property_leases';
} elseif ($tab === 'tenant' && $selected_tenant !== '' && $tenant_report) {
    $exportUrl = 'reports.php?tab=tenant&tenant_id=' . urlencode($selected_tenant) . '&export=tenant_payments';
}

ob_start(); ?>
<nav class="report-seg-tabs seg-glide-tabs no-print" id="reportViewTabs" aria-label="Report Views">
    <span class="seg-glide" aria-hidden="true"></span>
    <a href="reports.php?tab=portfolio" data-report-tab="portfolio"
        class="report-seg-btn <?php echo $tab === 'portfolio' ? 'active' : ''; ?>">
        <i class="fas fa-chart-pie"></i><span>Portfolio</span>
    </a>
    <a href="reports.php?tab=property<?php echo $selected_prop > 0 ? '&prop_id=' . $selected_prop : ''; ?>"
        data-report-tab="property" class="report-seg-btn <?php echo $tab === 'property' ? 'active' : ''; ?>">
        <i class="fas fa-building"></i><span>Property</span>
    </a>
    <a href="reports.php?tab=tenant<?php echo $selected_tenant !== '' ? '&tenant_id=' . urlencode($selected_tenant) : ''; ?>"
        data-report-tab="tenant" class="report-seg-btn <?php echo $tab === 'tenant' ? 'active' : ''; ?>">
        <i class="fas fa-user"></i><span>Tenant</span>
    </a>
</nav>
<button type="button" class="btn tax-header-control tax-header-btn no-print" onclick="window.print()">
    <i class="fas fa-print text-secondary"></i><span>Print</span>
</button>
<a href="<?php echo h($exportUrl ?: '#'); ?>" id="reportExportBtn"
    class="btn tax-header-control tax-header-btn-primary no-print <?php echo $exportUrl === '' ? 'd-none' : ''; ?>">
    <i class="fas fa-download"></i><span>Export CSV</span>
</a>
<?php
$headerActions = ob_get_clean();

$extraHead = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
@media print {
    .reports-modern .bento-panel {
        break-inside: auto !important;
        overflow: visible !important;
        height: auto !important;
        margin-bottom: 16px;
    }
    .reports-modern .table-responsive {
        overflow: visible !important;
    }
    .reports-modern .col-xl-8,
    .reports-modern .col-xl-4,
    .reports-modern .col-lg-8,
    .reports-modern .col-lg-4 {
        width: 100% !important;
        max-width: 100% !important;
        flex: 0 0 100% !important;
    }
    .reports-modern table thead {
        display: table-header-group;
    }
    .reports-modern table tr {
        break-inside: avoid;
    }
}
</style>';
page_header('Reports & Analytics', $extraHead, [
    'subtitle' => 'Portfolio performance, unit tenancy history, and tenant payment ledgers',
    'actions' => $headerActions,
]);
?>

<<div class="container-fluid px-0 reports-modern" id="reportTabContent">

    <?php if ($tab === 'portfolio'): ?>
        <div class="row g-3 g-xl-4 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top">
                        <span class="bento-kpi-title">Lifetime Revenue</span>
                        <span class="bento-kpi-icon tone-success"><i class="fas fa-coins"></i></span>
                    </div>
                    <div class="bento-kpi-hero">
                        <span class="bento-kpi-value text-success tabular-nums"><?php echo money($totalRevenue); ?></span>
                    </div>
                    <div class="bento-progress mt-3">
                        <div class="bento-progress-fill bg-success" style="width: 100%;"></div>
                    </div>
                    <div class="bento-kpi-foot">
                        <span>Approved receipts</span>
                        <a href="payments.php" class="text-primary text-decoration-none fw-semibold">Payments &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top">
                        <span class="bento-kpi-title">Net Income</span>
                        <span class="bento-kpi-icon <?php echo $netIncome >= 0 ? 'tone-primary' : 'tone-warning'; ?>">
                            <i class="fas fa-wallet"></i>
                        </span>
                    </div>
                    <div class="bento-kpi-hero">
                        <span
                            class="bento-kpi-value <?php echo $netIncome >= 0 ? 'text-dark' : 'text-danger'; ?> tabular-nums">
                            <?php echo money($netIncome); ?>
                        </span>
                        <span class="trend-pill <?php echo $netMargin >= 0 ? 'tone-success' : 'tone-danger'; ?>">
                            <?php echo $netMargin; ?>%
                        </span>
                    </div>
                    <div class="bento-progress mt-3">
                        <?php $expRatio = $totalRevenue > 0 ? min(100, round(($totalExpenses / $totalRevenue) * 100, 1)) : 0; ?>
                        <div class="bento-progress-fill bg-primary" style="width: <?php echo max(0, 100 - $expRatio); ?>%;">
                        </div>
                    </div>
                    <div class="bento-kpi-foot">
                        <span>Exp: <strong><?php echo money($totalExpenses); ?></strong></span>
                        <a href="expenses.php" class="text-primary text-decoration-none fw-semibold">Expenses &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top">
                        <span class="bento-kpi-title">Total Tax Collected</span>
                        <span class="bento-kpi-icon tone-warning"><i class="fas fa-calculator"></i></span>
                    </div>
                    <div class="bento-kpi-hero">
                        <span class="bento-kpi-value text-warning tabular-nums"><?php echo money($totalTax); ?></span>
                    </div>
                    <div class="bento-progress mt-3">
                        <?php $taxRatePct = $totalRevenue > 0 ? min(100, round(($totalTax / $totalRevenue) * 100 * 4, 1)) : 0; ?>
                        <div class="bento-progress-fill bg-warning" style="width: <?php echo $taxRatePct; ?>%;"></div>
                    </div>
                    <div class="bento-kpi-foot">
                        <span>From approved rent</span>
                        <a href="taxes.php" class="text-primary text-decoration-none fw-semibold">Tax Report &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top">
                        <span class="bento-kpi-title">Occupancy Rate</span>
                        <span class="bento-kpi-icon tone-primary"><i class="fas fa-building"></i></span>
                    </div>
                    <div class="bento-kpi-hero">
                        <span class="bento-kpi-value tabular-nums"><?php echo $occupancy_rate; ?>%</span>
                        <span class="trend-pill tone-primary"><?php echo $occ_count; ?>/<?php echo $prop_count; ?></span>
                    </div>
                    <div class="bento-progress mt-3">
                        <div class="bento-progress-fill bg-primary" style="width: <?php echo $occupancy_rate; ?>%;"></div>
                    </div>
                    <div class="bento-kpi-foot">
                        <span>Occupied: <strong><?php echo $occ_count; ?></strong></span>
                        <span>Vacant: <strong><?php echo $vac_count; ?></strong></span>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($prop_count > 0): ?>
            <?php
            $sortedByRev = $unitDirectory;
            usort($sortedByRev, static fn($a, $b) => ((float) $b['lifetime_paid']) <=> ((float) $a['lifetime_paid']));
            $topRevUnits = array_slice($sortedByRev, 0, 6);
            $revLabels = array_map(static fn($u) => $u['property_name'] . ' (' . $u['unit_name'] . ')', $topRevUnits);
            $revValues = array_map(static fn($u) => (float) $u['lifetime_paid'], $topRevUnits);
            ?>
            <div class="row g-3 g-xl-4 mb-4">
                <div class="col-12 col-xl-8">
                    <div class="bento-panel h-100">
                        <div class="bento-panel-head">
                            <div>
                                <h6 class="mb-0 fw-bold">Top Revenue-Generating Units</h6>
                                <small class="text-muted">Lifetime approved collections by unit</small>
                            </div>
                        </div>
                        <div class="bento-chart-wrap">
                            <canvas id="topUnitRevenueChart" data-labels="<?php echo h(json_encode($revLabels)); ?>"
                                data-values="<?php echo h(json_encode($revValues)); ?>"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-xl-4">
                    <div class="bento-panel h-100 d-flex flex-column">
                        <div class="bento-panel-head">
                            <div>
                                <h6 class="mb-0 fw-bold">Unit Availability</h6>
                                <small class="text-muted"><?php echo $prop_count; ?> total units in portfolio</small>
                            </div>
                        </div>
                        <div class="bento-donut-wrap flex-grow-1">
                            <canvas id="reportOccDonut" data-occ="<?php echo (int) $occ_count; ?>"
                                data-vac="<?php echo (int) $vac_count; ?>"></canvas>
                            <div class="donut-center">
                                <div class="donut-pct tabular-nums"><?php echo $occupancy_rate; ?>%</div>
                                <div class="donut-sub">Occupied</div>
                            </div>
                        </div>
                        <div class="bento-kpi-foot pt-2 border-top mt-2">
                            <span><i class="fas fa-circle text-primary me-1" style="font-size:.55rem;"></i> Occupied:
                                <strong><?php echo $occ_count; ?></strong></span>
                            <span><i class="fas fa-circle text-secondary me-1 opacity-50" style="font-size:.55rem;"></i> Vacant:
                                <strong><?php echo $vac_count; ?></strong></span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="bento-panel p-0 overflow-hidden">
            <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-layer-group me-2 text-primary"></i>Portfolio Unit Directory
                    </h6>
                    <span class="d-none" id="portUnitCount"></span>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                    <?php if ($prop_count > 0): ?>
                        <form class="m-0" onsubmit="return false;">
                            <div class="smart-search-group smart-search-compact">
                                <i class="fas fa-search smart-search-icon"></i>
                                <input type="text" id="portUnitSearch" class="smart-search-input"
                                    placeholder="Search property, unit, or tenant..." autocomplete="off">
                                <kbd class="smart-search-kbd" id="portUnitKbd" title="Press / to search">/</kbd>
                                <button type="button" class="smart-search-clear d-none" id="portUnitClear" title="Clear search"
                                    aria-label="Clear search">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </form>

                        <div class="filter-chips seg-glide-tabs" id="portUnitChips">
                            <span class="seg-glide" aria-hidden="true"></span>
                            <button type="button" class="filter-chip active" data-chip="all">
                                All <span class="filter-chip-count"><?php echo $prop_count; ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-chip="occupied">
                                Occupied <span class="filter-chip-count"><?php echo $occ_count; ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-chip="vacant">
                                Vacant <span class="filter-chip-count"><?php echo $vac_count; ?></span>
                            </button>
                        </div>
                    <?php endif; ?>

                    <a href="properties.php" class="btn btn-sm btn-light rounded-pill px-3">Manage Units</a>
                </div>
            </div>

            <?php if ($prop_count === 0): ?>
                <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:56px;height:56px;">
                        <i class="fas fa-building text-primary"></i>
                    </div>
                    <h6 class="fw-bold mb-1">No Properties Found</h6>
                    <p class="text-muted small mb-3">Add properties and units to see portfolio analytics.</p>
                    <a href="properties.php" class="btn btn-sm btn-primary">Add Property</a>
                </div>
            <?php else: ?>

                <div class="active-filter-bar d-none no-print" id="portUnitActiveBar"></div>

                <div id="portUnitTableWrap" class="table-responsive">
                    <table class="table table-hover mb-0" id="portUnitTable">
                        <thead>
                            <tr>
                                <th>Property &amp; Unit</th>
                                <th>Occupant</th>
                                <th>Status</th>
                                <th class="text-end">Monthly Rent</th>
                                <th class="text-end">Lifetime Paid</th>
                                <th class="text-end no-print">Inspect</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unitDirectory as $u):
                                $isOcc = ($u['is_occupied'] ?? '') === 'occupied';
                                $tName = $isOcc ? trim((string) ($u['tenant_name'] ?? '')) : '';
                                ?>
                                <tr data-occ="<?php echo $isOcc ? 'occupied' : 'vacant'; ?>"
                                    data-property="<?php echo h($u['property_name']); ?>"
                                    data-unit="<?php echo h($u['unit_name']); ?>" data-tenant="<?php echo h($tName); ?>">
                                    <td>
                                        <div class="fw-semibold text-dark" data-hl="property"><?php echo h($u['property_name']); ?>
                                        </div>
                                        <div class="small text-muted" data-hl="unit"><?php echo h($u['unit_name']); ?></div>
                                    </td>
                                    <td>
                                        <?php if ($isOcc && $tName !== ''): ?>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="mini-avatar"><?php echo h($initialsOf($tName)); ?></span>
                                                <span class="fw-medium" data-hl="tenant"><?php echo h($tName); ?></span>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic" data-hl="tenant" data-fallback="Vacant">Vacant</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($isOcc): ?>
                                            <span class="badge badge-occupied">Occupied</span>
                                        <?php else: ?>
                                            <span class="badge badge-unoccupied">Vacant</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end tabular-nums"><?php echo money($u['rent']); ?></td>
                                    <td class="text-end fw-bold text-success tabular-nums"><?php echo money($u['lifetime_paid']); ?>
                                    </td>
                                    <td class="text-end no-print">
                                        <a href="reports.php?tab=property&amp;prop_id=<?php echo (int) $u['id']; ?>"
                                            class="btn-icon btn-icon-primary" data-bs-toggle="tooltip" data-bs-placement="top"
                                            title="Property Insights" aria-label="Property Insights">
                                            <i class="fas fa-arrow-up-right-from-square"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div id="portUnitEmpty"
                    class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:52px;height:52px;">
                        <i class="fas fa-search text-primary"></i>
                    </div>
                    <h6 class="fw-bold mb-1">No Matching Units</h6>
                    <p class="text-muted small mb-3">No units match your current search or filter.</p>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="portUnitReset">Reset Filters</button>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($tab === 'property'): ?>
        <div class="bento-panel mb-4">
            <form method="GET" action="reports.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="property">
                <div class="col-md-7 col-lg-6">
                    <label for="propSelect" class="form-label small fw-bold text-uppercase text-muted mb-1">
                        Select Property Unit
                    </label>
                    <select id="propSelect" name="prop_id" class="form-select" onchange="this.form.submit()">
                        <option value="">-- Choose a property unit --</option>
                        <?php foreach ($all_properties as $p): ?>
                            <option value="<?php echo (int) $p['id']; ?>" <?php echo $selected_prop === (int) $p['id'] ? 'selected' : ''; ?>>
                                <?php echo h($p['property_name'] . ' - ' . $p['unit_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($selected_prop > 0): ?>
                    <div class="col-md-5 col-lg-6 d-flex gap-2 justify-content-md-end no-print">
                        <a href="reports.php?tab=property<?php echo $prev_prop_id > 0 ? '&prop_id=' . $prev_prop_id : ''; ?>"
                            class="btn btn-sm btn-light rounded-pill px-3 <?php echo $prev_prop_id <= 0 ? 'disabled' : ''; ?>">
                            <i class="fas fa-chevron-left me-1"></i>Prev Unit
                        </a>
                        <a href="reports.php?tab=property<?php echo $next_prop_id > 0 ? '&prop_id=' . $next_prop_id : ''; ?>"
                            class="btn btn-sm btn-light rounded-pill px-3 <?php echo $next_prop_id <= 0 ? 'disabled' : ''; ?>">
                            Next Unit<i class="fas fa-chevron-right ms-1"></i>
                        </a>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($prop_report):
            $isOccProp = $prop_report['info']['is_occupied'] === 'occupied';
            $curTenantName = $isOccProp && $prop_report['current_tenant']
                ? trim($prop_report['current_tenant']['first_name'] . ' ' . $prop_report['current_tenant']['surname'])
                : '';
            ?>
            <div class="bento-panel mb-4 <?php echo $isOccProp ? 'border-success-subtle' : 'border-warning-subtle'; ?>"
                style="background: <?php echo $isOccProp ? 'linear-gradient(90deg, #ecfdf5 0%, #fff 55%)' : 'linear-gradient(90deg, #fffbeb 0%, #fff 55%)'; ?>;">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <span class="bento-kpi-icon <?php echo $isOccProp ? 'tone-success' : 'tone-warning'; ?>"
                            style="width:44px;height:44px;">
                            <i class="fas <?php echo $isOccProp ? 'fa-user-check' : 'fa-door-open'; ?>"></i>
                        </span>
                        <div>
                            <div class="small text-muted fw-semibold">
                                <?php echo h($prop_report['info']['property_name'] . ' — ' . $prop_report['info']['unit_name']); ?>
                            </div>
                            <h6 class="mb-0 fw-bold">
                                <?php echo $isOccProp
                                    ? 'Occupied by ' . h($curTenantName !== '' ? $curTenantName : 'Active Tenant')
                                    : 'Vacant — Ready to Rent Out'; ?>
                            </h6>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2 no-print">
                        <?php if ($isOccProp && !empty($prop_report['info']['tenant_id'])): ?>
                            <a href="reports.php?tab=tenant&amp;tenant_id=<?php echo urlencode($prop_report['info']['tenant_id']); ?>"
                                class="btn btn-sm btn-light rounded-pill px-3">View Tenant</a>
                        <?php elseif (!$isOccProp): ?>
                            <a href="rent_out.php?property_id=<?php echo (int) $prop_report['info']['id']; ?>"
                                class="btn btn-sm btn-primary">Rent Out Unit</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="row g-3 g-xl-4 mb-4">
                <div class="col-12 col-sm-4">
                    <div class="bento-kpi h-100">
                        <div class="bento-kpi-top">
                            <span class="bento-kpi-title">Lifetime Unit Revenue</span>
                            <span class="bento-kpi-icon tone-success"><i class="fas fa-coins"></i></span>
                        </div>
                        <div class="bento-kpi-hero">
                            <span
                                class="bento-kpi-value text-success tabular-nums"><?php echo money($prop_report['revenue']); ?></span>
                        </div>
                        <div class="bento-kpi-foot">
                            <span>Base Rate: <strong><?php echo money($prop_report['info']['rent']); ?>/mo</strong></span>
                            <span>Leases: <strong><?php echo count($prop_report['history']); ?></strong></span>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-4">
                    <div class="bento-kpi h-100">
                        <div class="bento-kpi-top">
                            <span class="bento-kpi-title">Unit Expenses</span>
                            <span class="bento-kpi-icon tone-warning"><i class="fas fa-receipt"></i></span>
                        </div>
                        <div class="bento-kpi-hero">
                            <span class="bento-kpi-value tabular-nums"><?php echo money($prop_report['expenses']); ?></span>
                        </div>
                        <div class="bento-kpi-foot">
                            <span>Recorded costs for this unit</span>
                            <a href="expenses.php?property_id=<?php echo (int) $prop_report['info']['id']; ?>"
                                class="text-primary text-decoration-none fw-semibold">Details &rarr;</a>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-4">
                    <div class="bento-kpi h-100">
                        <div class="bento-kpi-top">
                            <span class="bento-kpi-title">Net Unit Contribution</span>
                            <span class="bento-kpi-icon tone-primary"><i class="fas fa-chart-line"></i></span>
                        </div>
                        <div class="bento-kpi-hero">
                            <span
                                class="bento-kpi-value <?php echo $prop_report['net'] >= 0 ? 'text-primary' : 'text-danger'; ?> tabular-nums">
                                <?php echo money($prop_report['net']); ?>
                            </span>
                        </div>
                        <div class="bento-kpi-foot">
                            <span>Revenue minus unit expenses</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bento-panel p-0 overflow-hidden">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-history me-2 text-primary"></i>Tenancy History</h6>
                    <span
                        class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo count($prop_report['history']); ?>
                        lease(s)</span>
                </div>
                <?php if (empty($prop_report['history'])): ?>
                    <div class="text-center py-5 px-3 text-muted small">No lease history recorded for this unit yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Tenant</th>
                                    <th>Start Date</th>
                                    <th>End / Move-Out</th>
                                    <th class="text-end">Monthly Rent</th>
                                    <th class="text-end">Total Paid</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($prop_report['history'] as $hRow): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="mini-avatar"><?php echo h($initialsOf($hRow['tenant_name'])); ?></span>
                                                <span class="fw-semibold"><?php echo h($hRow['tenant_name']); ?></span>
                                            </div>
                                        </td>
                                        <td class="tabular-nums"><?php echo fmt_date($hRow['start_date']); ?></td>
                                        <td>
                                            <?php if ($hRow['move_out_date']): ?>
                                                <span class="tabular-nums"><?php echo fmt_date($hRow['move_out_date']); ?></span>
                                            <?php elseif (($hRow['lease_status'] ?? '') === 'Active'): ?>
                                                <span class="badge badge-occupied">Active</span>
                                            <?php else: ?>
                                                <span class="tabular-nums"><?php echo fmt_date($hRow['end_date']); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end tabular-nums"><?php echo money($hRow['monthly_rent']); ?></td>
                                        <td class="text-end fw-bold text-success tabular-nums"><?php echo money($hRow['total_paid']); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($selected_prop > 0): ?>
            <div class="bento-panel text-center py-5 text-muted small">Property not found.</div>
        <?php endif; ?>

    <?php elseif ($tab === 'tenant'): ?>
        <div class="bento-panel mb-4">
            <form method="GET" action="reports.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="tenant">
                <div class="col-md-7 col-lg-6">
                    <label for="tenantSelect" class="form-label small fw-bold text-uppercase text-muted mb-1">
                        Select Tenant Account
                    </label>
                    <select id="tenantSelect" name="tenant_id" class="form-select" onchange="this.form.submit()">
                        <option value="">-- Choose a tenant --</option>
                        <?php foreach ($all_tenants as $t): ?>
                            <option value="<?php echo h($t['id_number']); ?>" <?php echo $selected_tenant === (string) $t['id_number'] ? 'selected' : ''; ?>>
                                <?php echo h($t['first_name'] . ' ' . $t['surname'] . ' (' . $t['id_number'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <?php if ($tenant_report):
            $fullTName = trim($tenant_report['info']['first_name'] . ' ' . $tenant_report['info']['surname']);
            $hasActiveLease = !empty($tenant_report['current_tenancy']);
            ?>
            <div class="row g-3 g-xl-4">
                <div class="col-12 col-lg-4">
                    <div class="bento-panel h-100">
                        <div class="d-flex align-items-center gap-3 pb-3 mb-3 border-bottom">
                            <span class="mini-avatar tone-success" style="width:44px;height:44px;font-size:0.9rem;">
                                <?php echo h($initialsOf($fullTName)); ?>
                            </span>
                            <div class="min-w-0">
                                <h6 class="mb-0 fw-bold text-truncate"><?php echo h($fullTName); ?></h6>
                                <small class="text-muted">ID: <?php echo h($tenant_report['info']['id_number']); ?></small>
                                <div class="mt-1">
                                    <a href="activity_log.php?user_id=<?php echo urlencode($tenant_report['info']['id_number']); ?>"
                                        class="small text-decoration-none fw-semibold">
                                        <i class="fas fa-history me-1"></i>Full Activity Log
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div class="tenant-info-list mb-4">
                            <div class="tenant-info-row">
                                <span class="text-muted">Phone</span>
                                <span
                                    class="fw-semibold tabular-nums"><?php echo h($tenant_report['info']['phone_no'] ?: '—'); ?></span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Active Unit</span>
                                <?php if ($hasActiveLease): ?>
                                    <span class="fw-semibold text-success text-end">
                                        <?php echo h($tenant_report['current_tenancy']['property_name'] . ' - ' . $tenant_report['current_tenancy']['unit_name']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted fst-italic">None</span>
                                <?php endif; ?>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Total Paid</span>
                                <span
                                    class="fw-bold text-success tabular-nums"><?php echo money($tenant_report['total_paid']); ?></span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Tax Contributed</span>
                                <span
                                    class="fw-bold text-warning tabular-nums"><?php echo money($tenant_report['total_tax']); ?></span>
                            </div>
                        </div>

                        <div class="p-3 rounded-4 bg-light border">
                            <div class="small fw-bold text-uppercase text-muted mb-2" style="font-size:0.7rem;">
                                <i class="fas fa-vault me-1 text-primary"></i>Security Deposit
                            </div>
                            <?php if ($tenant_report['deposit']): ?>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted">Paid:</span>
                                    <span
                                        class="fw-bold tabular-nums"><?php echo money($tenant_report['deposit']['amount_paid']); ?></span>
                                </div>
                                <?php if ((float) ($tenant_report['deposit']['deductions'] ?? 0) > 0): ?>
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span class="text-muted">Deductions:</span>
                                        <span
                                            class="fw-semibold text-danger tabular-nums"><?php echo money($tenant_report['deposit']['deductions']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php
                                $depStatus = ($tenant_report['deposit']['status'] === 'Pending' && ($tenant_report['deposit']['lease_status'] ?? '') === 'Ended')
                                    ? 'Never Paid'
                                    : $tenant_report['deposit']['status'];
                                ?>
                                <div class="d-flex justify-content-between small align-items-center mt-2 pt-2 border-top">
                                    <span class="text-muted">Status:</span>
                                    <span><?php echo status_badge($depStatus); ?></span>
                                </div>
                            <?php else: ?>
                                <div class="small text-muted">No deposit recorded.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-8">
                    <div class="bento-panel p-0 overflow-hidden h-100">
                        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-receipt me-2 text-primary"></i>Payment History</h6>
                            <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill">
                                <?php echo count($tenant_report['payments']); ?> payment(s)
                            </span>
                        </div>
                        <?php if (empty($tenant_report['payments'])): ?>
                            <div class="text-center py-5 px-3 text-muted small">No approved payments recorded for this tenant.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Property &amp; Unit</th>
                                            <th>Method</th>
                                            <th class="text-end">Amount</th>
                                            <th class="text-end no-print">Receipt</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tenant_report['payments'] as $pm): ?>
                                            <tr>
                                                <td class="text-nowrap tabular-nums"><?php echo fmt_date($pm['payment_date']); ?></td>
                                                <td>
                                                    <div class="fw-semibold"><?php echo h($pm['property_name']); ?></div>
                                                    <div class="small text-muted"><?php echo h($pm['unit_name']); ?></div>
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge bg-light text-dark border"><?php echo h($pm['payment_method']); ?></span>
                                                    <?php if (!empty($pm['reference_code'])): ?>
                                                        <div class="small text-muted tabular-nums"><?php echo h($pm['reference_code']); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end fw-bold text-success tabular-nums">
                                                    <?php echo money($pm['amount_paid']); ?>
                                                </td>
                                                <td class="text-end no-print">
                                                    <a href="receipt.php?id=<?php echo (int) $pm['receipt_id']; ?>"
                                                        class="btn-icon btn-icon-primary" data-bs-toggle="tooltip"
                                                        data-bs-placement="top" title="View Receipt" aria-label="View Receipt">
                                                        <i class="fas fa-file-invoice"></i>
                                                    </a>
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

            <div class="bento-panel p-0 overflow-hidden mt-4">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-rotate-left me-2 text-primary"></i>Lease History</h6>
                    <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill">
                        <?php echo count($tenant_report['lease_history']); ?> lease(s)
                    </span>
                </div>
                <?php if (empty($tenant_report['lease_history'])): ?>
                    <div class="text-center py-5 px-3 text-muted small">No leases recorded for this tenant yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Property &amp; Unit</th>
                                    <th>Period</th>
                                    <th class="text-end">Monthly Rent</th>
                                    <th class="text-end">Total Paid</th>
                                    <th>Deposit &amp; Arrears Outcome</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tenant_report['lease_history'] as $lh):
                                    $isActiveLease = ($lh['status'] === 'Active');
                                    $arrearsNote = $extractArrearsNote($lh['notes']);
                                    $endLabel = $isActiveLease
                                        ? null
                                        : fmt_date($lh['move_out_date'] ?: $lh['end_date']);
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?php echo h($lh['property_name']); ?></div>
                                            <div class="small text-muted"><?php echo h($lh['unit_name']); ?></div>
                                        </td>
                                        <td class="small">
                                            <?php echo fmt_date($lh['start_date']); ?> &rarr;
                                            <?php echo $isActiveLease ? '<span class="badge badge-occupied">Active</span>' : h($endLabel); ?>
                                        </td>
                                        <td class="text-end tabular-nums"><?php echo money($lh['monthly_rent']); ?></td>
                                        <td class="text-end fw-bold text-success tabular-nums"><?php echo money($lh['total_paid']); ?>
                                        </td>
                                        <td class="small">
                                            <div>
                                                <span class="text-muted fw-semibold me-1">Deposit:</span>
                                                <?php if ($lh['deposit_status']):
                                                    $lhDepStatus = ($lh['deposit_status'] === 'Pending' && $lh['status'] === 'Ended')
                                                        ? 'Never Paid'
                                                        : $lh['deposit_status'];
                                                    ?>
                                                    <?php echo status_badge($lhDepStatus); ?>
                                                    <?php if ($lh['deposit_status'] === 'Refunded'): ?>
                                                        <div class="text-muted mt-1">
                                                            Refunded <?php echo money($lh['deposit_refund_amount']); ?>
                                                            <?php if ((float) $lh['deposit_deductions'] > 0): ?>
                                                                (<span class="text-danger"><?php echo money($lh['deposit_deductions']); ?>
                                                                    deducted</span>)
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">&mdash;</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($arrearsNote):
                                                $isWriteOff = stripos($arrearsNote, 'Written off:') !== false;
                                                $isCollected = stripos($arrearsNote, 'Collected:') !== false;
                                                ?>
                                                <div
                                                    class="mt-1 pt-1 border-top <?php echo $isWriteOff ? 'text-danger' : ($isCollected ? 'text-success' : 'text-warning'); ?>">
                                                    <span class="fw-semibold">
                                                        <i
                                                            class="fas <?php echo $isWriteOff ? 'fa-triangle-exclamation' : ($isCollected ? 'fa-check-circle' : 'fa-info-circle'); ?> me-1"></i><?php echo $isWriteOff ? 'Rent Write-off:' : ($isCollected ? 'Arrears Collected:' : 'Move-out Arrears:'); ?>
                                                    </span>
                                                    <?php echo h($arrearsNote); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($selected_tenant !== ''): ?>
            <div class="bento-panel text-center py-5 text-muted small">Tenant not found.</div>
        <?php endif; ?>
    <?php endif; ?>

    </div>

    <?php
    $revLabelsJson = json_encode($revLabels ?? []);
    $revValuesJson = json_encode($revValues ?? []);
    $occC = (int) $occ_count;
    $vacC = (int) $vac_count;

    $reportsJs = <<<'JS'
    document.addEventListener('DOMContentLoaded', function () {
    var reportContent = document.getElementById('reportTabContent');
    var reportTabs = document.getElementById('reportViewTabs');

    function initReportWidgets() {
        if (typeof initSmartTable === 'function' && document.getElementById('portUnitTable')) {
            initSmartTable({
                inputId: 'portUnitSearch',
                clearId: 'portUnitClear',
                kbdId: 'portUnitKbd',
                activeBarId: 'portUnitActiveBar',
                countId: 'portUnitCount',
                tableId: 'portUnitTable',
                tableWrapId: 'portUnitTableWrap',
                emptyStateId: 'portUnitEmpty',
                resetBtnId: 'portUnitReset',
                chipsId: 'portUnitChips',
                itemLabel: 'unit(s)',
                searchFields: ['property', 'unit', 'tenant'],
                placeholders: {
                    all: 'Search property, unit, or tenant...'
                },
                chipLabels: {
                    occupied: 'Occupied',
                    vacant: 'Vacant'
                },
                matchChip: function (row, chip) {
                    if (chip === 'all') return true;
                    return row.dataset.occ === chip;
                }
            });
        }

        if (reportContent) {
            reportContent.querySelectorAll('.smart-search-compact').forEach(function (box) {
                if (box.dataset.compactBound === '1') return;
                box.dataset.compactBound = '1';
                box.addEventListener('click', function () {
                    var inp = box.querySelector('.smart-search-input');
                    if (inp) inp.focus();
                });
            });

            reportContent.querySelectorAll('.seg-glide-tabs').forEach(function (container) {
                var active = container.querySelector('.active');
                if (active && typeof moveSegGlide === 'function') {
                    moveSegGlide(container, active, true);
                }
                if (container.dataset.glideBound !== '1') {
                    container.dataset.glideBound = '1';
                    container.addEventListener('click', function (e) {
                        var btn = e.target.closest('.report-seg-btn, .filter-chip');
                        if (btn && container.contains(btn) && typeof moveSegGlide === 'function') {
                            moveSegGlide(container, btn, false);
                        }
                    });
                }
            });
        }

        if (typeof Chart === 'undefined') return;

        var revEl = document.getElementById('topUnitRevenueChart');
        if (revEl) {
            var revLabels = JSON.parse(revEl.dataset.labels || '[]');
            var revValues = JSON.parse(revEl.dataset.values || '[]');
            new Chart(revEl, {
                type: 'bar',
                data: {
                    labels: revLabels,
                    datasets: [{
                        label: 'Lifetime Paid (Kshs)',
                        data: revValues,
                        backgroundColor: '#2563eb',
                        borderRadius: 6,
                        barThickness: 18
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { font: { family: 'Inter', size: 11 }, color: '#64748b' } },
                        y: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 11 }, color: '#334155' } }
                    }
                }
            });
        }

        var donEl = document.getElementById('reportOccDonut');
        if (donEl) {
            var occC = parseInt(donEl.dataset.occ || '0', 10);
            var vacC = parseInt(donEl.dataset.vac || '0', 10);
            new Chart(donEl, {
                type: 'doughnut',
                data: {
                    labels: ['Occupied', 'Vacant'],
                    datasets: [{
                        data: [occC, vacC],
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
    }

    function loadReportTab(urlStr, pushHistory) {
        if (!reportContent) return;
        reportContent.style.opacity = '0.55';
        fetch(urlStr, { headers: { 'X-Requested-With': 'fetch' } })
            .then(function (res) { return res.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextContent = doc.getElementById('reportTabContent');
                if (nextContent) {
                    reportContent.innerHTML = nextContent.innerHTML;
                }

                var nextExport = doc.getElementById('reportExportBtn');
                var curExport = document.getElementById('reportExportBtn');
                if (nextExport && curExport) {
                    curExport.href = nextExport.getAttribute('href') || '#';
                    curExport.className = nextExport.className;
                }

                var targetTab = new URL(urlStr, window.location.origin).searchParams.get('tab') || 'portfolio';
                if (reportTabs) {
                    var activeBtn = null;
                    reportTabs.querySelectorAll('[data-report-tab]').forEach(function (b) {
                        var isMatch = b.dataset.reportTab === targetTab;
                        b.classList.toggle('active', isMatch);
                        if (isMatch) activeBtn = b;
                    });
                    if (activeBtn && typeof moveSegGlide === 'function') {
                        moveSegGlide(reportTabs, activeBtn, false);
                    }
                }

                if (pushHistory) {
                    window.history.pushState({}, '', urlStr);
                }
                initReportWidgets();
            })
            .finally(function () {
                reportContent.style.opacity = '';
            });
    }

    initReportWidgets();

    if (reportTabs) {
        reportTabs.addEventListener('click', function (e) {
            var link = e.target.closest('a[data-report-tab]');
            if (!link) return;
            e.preventDefault();
            loadReportTab(link.href, true);
        });
    }

    if (reportContent) {
        reportContent.addEventListener('click', function (e) {
            var link = e.target.closest('a[href*="reports.php?tab="]');
            if (!link) return;
            e.preventDefault();
            loadReportTab(link.href, true);
        });
    }

    window.addEventListener('popstate', function () {
        loadReportTab(window.location.href, false);
    });
});
JS;

    page_footer($reportsJs);
    ?>