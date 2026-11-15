<?php
require_once 'helpers.php';
require_admin();

$today = date('Y-m-d');

$rentals = fetch_active_rentals();
$arrearsList = [];

foreach ($rentals as $r) {
    $a = compute_arrears($r, $today);
    if ($a['owed'] > 0.004) {
        $r['arrears'] = $a;
        $arrearsList[] = $r;
    }
}

// --- Search filter ---
$search = trim((string) ($_GET['search'] ?? ''));
if ($search !== '') {
    $term = strtolower($search);
    $arrearsList = array_filter($arrearsList, function ($r) use ($term) {
        return strpos(strtolower($r['tenant_name']), $term) !== false
            || strpos(strtolower($r['property_name']), $term) !== false
            || strpos(strtolower($r['unit_name']), $term) !== false;
    });
}

// --- Sort ---
$sort = $_GET['sort'] ?? 'owed';
usort($arrearsList, function ($x, $y) use ($sort) {
    if ($sort === 'days') {
        return $y['arrears']['days'] <=> $x['arrears']['days'];
    }
    return $y['arrears']['owed'] <=> $x['arrears']['owed'];
});

// --- KPIs ---
$totalOwed = array_sum(array_map(fn($r) => $r['arrears']['owed'], $arrearsList));
$tenantCount = count($arrearsList);
$avgDays = $tenantCount > 0
    ? round(array_sum(array_map(fn($r) => $r['arrears']['days'], $arrearsList)) / $tenantCount)
    : 0;
$criticalCount = count(array_filter($arrearsList, fn($r) => $r['arrears']['cycles'] >= 2));

if (($_GET['export'] ?? '') === 'csv') {
    $rows = [];
    foreach ($arrearsList as $r) {
        $a = $r['arrears'];
        $rows[] = [
            $r['tenant_name'],
            $r['phone_no'],
            $r['property_name'] . ' - ' . $r['unit_name'],
            $a['cycles'],
            $a['days'],
            $r['rent_due_date'],
            number_format($a['owed'], 2),
        ];
    }
    export_csv(
        'arrears_' . date('Y-m-d') . '.csv',
        ['Tenant', 'Phone', 'Property', 'Cycles Owed', 'Days Overdue', 'Current Due Date', 'Total Owed'],
        $rows
    );
}

page_header('');
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div class="page-header-title-group">

            <div>
                <h4 class="mb-0 fw-bold" style="color: #0f172a;">Arrears</h4>
                <p class="text-muted small mb-0">Tenants with an outstanding balance, ranked by what they owe.</p>
            </div>
        </div>
        <a href="?<?php echo h(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>"
            class="btn btn-outline-success px-4 py-2 rounded-3 fw-semibold">
            <i class="fas fa-download me-2"></i>Export CSV
        </a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-danger text-white"><i class="fas fa-exclamation-circle"></i></div>
                    <div class="kpi-label">Tenants in Arrears</div>
                    <div class="kpi-value"><?php echo number_format($tenantCount); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-dark text-white"><i class="fas fa-wallet"></i></div>
                    <div class="kpi-label">Total Owed</div>
                    <div class="kpi-value"><?php echo money($totalOwed); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-warning text-dark"><i class="fas fa-calendar-alt"></i></div>
                    <div class="kpi-label">Avg. Days Overdue</div>
                    <div class="kpi-value"><?php echo $avgDays; ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-danger text-white"><i class="fas fa-triangle-exclamation"></i></div>
                    <div class="kpi-label">2+ Months Overdue</div>
                    <div class="kpi-value"><?php echo $criticalCount; ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="filter-card mb-4">
        <form method="GET" action="arrears.php" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label class="form-label small fw-bold">Search Tenant or Property</label>
                <input type="text" name="search" class="form-control" style="padding: 7px 12px;" placeholder="Search..."
                    value="<?php echo h($search); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Sort By</label>
                <select name="sort" class="form-select" style="padding: 7px 12px;" onchange="this.form.submit()">
                    <option value="owed" <?php echo selected($sort, 'owed'); ?>>Amount Owed (High to Low)</option>
                    <option value="days" <?php echo selected($sort, 'days'); ?>>Days Overdue (Most to Least)</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <a href="arrears.php" class="btn btn-outline-secondary w-100">Reset</a>
            </div>
        </form>
    </div>

    <?php if (empty($arrearsList)): ?>
        <div class="card table-card text-center py-5">
            <i class="fas fa-circle-check fa-3x text-success mb-3 d-block"></i>
            <p class="text-muted mb-0">
                <?php echo $search !== '' ? 'No arrears match your search.' : 'No tenants currently in arrears. Everyone is up to date!'; ?>
            </p>
        </div>
    <?php else: ?>
        <div class="card table-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list me-2 text-danger"></i>Outstanding Balances</h5>
                <span class="text-muted small"><?php echo count($arrearsList); ?> tenant(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Property & Tenant</th>
                            <th>Contact</th>
                            <th>Cycles Owed</th>
                            <th>Days Overdue</th>
                            <th>Current Due Date</th>
                            <th>Total Owed</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($arrearsList as $r):
                            $a = $r['arrears']; ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?php echo h($r['tenant_name']); ?></div>
                                    <div class="small text-muted">
                                        <?php echo h($r['property_name'] . ' - ' . $r['unit_name']); ?>
                                    </div>
                                </td>
                                <td class="small">
                                    <div><i class="fas fa-phone me-1 text-muted"></i><?php echo h($r['phone_no']); ?></div>
                                    <?php if (!empty($r['email'])): ?>
                                        <div class="text-muted"><i class="fas fa-envelope me-1"></i><?php echo h($r['email']); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($a['cycles'] >= 2): ?>
                                        <span class="badge bg-danger"><?php echo $a['cycles']; ?> months</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark"><?php echo $a['cycles']; ?> month</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-semibold"><?php echo $a['days']; ?> day(s)</td>
                                <td><?php echo fmt_date($r['rent_due_date']); ?></td>
                                <td class="fw-bold text-danger"><?php echo money($a['owed']); ?></td>
                                <td class="text-end">
                                    <div class="d-flex gap-2 justify-content-end">
                                        <a href="payments.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                            <i class="fas fa-receipt me-1"></i> Payments
                                        </a>
                                        <a href="reminders.php" class="btn btn-outline-warning btn-sm rounded-pill px-3">
                                            <i class="fas fa-bell me-1"></i> Remind
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php page_footer(); ?>