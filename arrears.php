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
page_header('Arrears', '', [
    'subtitle' => 'Tenants with an outstanding balance, ranked by what they owe.',
    'actions' => '<a href="?' . h(http_build_query(array_merge($_GET, ['export' => 'csv']))) . '" class="btn btn-outline-success">'
        . '<i class="fas fa-download me-2"></i>Export CSV</a>',
]);
?>

<div class="container-fluid px-0">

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

    <?php if (empty($arrearsList)): ?>
        <div class="card table-card text-center py-5">
            <i class="fas fa-circle-check fa-3x text-success mb-3 d-block"></i>
            <p class="text-muted mb-0">
                No tenants currently in arrears. Everyone is up to date!
            </p>
        </div>
    <?php else: ?>
        <?php $oneMonthCount = $tenantCount - $criticalCount; ?>
        <div class="card table-card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h5 class="mb-0"><i class="fas fa-list me-2 text-danger"></i>Outstanding Balances</h5>
                    <span class="text-muted small" id="arrearsResultCount">Showing <?php echo $tenantCount; ?> of
                        <?php echo $tenantCount; ?> tenant(s)</span>
                </div>
                <select class="form-select form-select-sm w-auto" aria-label="Sort arrears"
                    onchange="location.href='arrears.php?sort=' + encodeURIComponent(this.value)">
                    <option value="owed" <?php echo selected($sort, 'owed'); ?>>Sort: Amount Owed (High–Low)</option>
                    <option value="days" <?php echo selected($sort, 'days'); ?>>Sort: Days Overdue (Most–Least)</option>
                </select>
            </div>

            <div class="table-toolbar">
                <form id="arrearsSearchForm" class="m-0">
                    <div class="smart-search-group">
                        <select id="arrearsSearchScope" class="smart-search-scope" aria-label="Search field">
                            <option value="all">All Fields</option>
                            <option value="tenant">Tenant</option>
                            <option value="property">Property</option>
                            <option value="unit">Unit</option>
                            <option value="phone">Phone</option>
                        </select>
                        <i class="fas fa-search smart-search-icon"></i>
                        <input type="text" id="arrearsSearchInput" class="smart-search-input"
                            placeholder="Search tenant, property, unit or phone..." autocomplete="off">
                        <kbd class="smart-search-kbd" id="arrearsSearchKbd" title="Press / to search">/</kbd>
                        <button type="button" class="smart-search-clear d-none" id="arrearsSearchClear" title="Clear search"
                            aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </form>

                <div class="filter-chips" id="arrearsFilterChips">
                    <button type="button" class="filter-chip active" data-chip="all">
                        All <span class="filter-chip-count"><?php echo $tenantCount; ?></span>
                    </button>
                    <button type="button" class="filter-chip" data-chip="1">
                        1 Month <span class="filter-chip-count"><?php echo $oneMonthCount; ?></span>
                    </button>
                    <button type="button" class="filter-chip" data-chip="2plus">
                        2+ Months <span class="filter-chip-count"><?php echo $criticalCount; ?></span>
                    </button>
                </div>
            </div>

            <div class="active-filter-bar d-none" id="arrearsActiveFilterBar"></div>

            <div class="table-responsive" id="arrearsTableWrap">
                <table class="table table-hover mb-0" id="arrearsTable">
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
                            <tr data-tenant="<?php echo h($r['tenant_name']); ?>"
                                data-property="<?php echo h($r['property_name']); ?>"
                                data-unit="<?php echo h($r['unit_name']); ?>" data-phone="<?php echo h($r['phone_no']); ?>"
                                data-cycles="<?php echo (int) $a['cycles']; ?>">
                                <td>
                                    <div class="fw-bold" data-hl="tenant"><?php echo h($r['tenant_name']); ?></div>
                                    <div class="small text-muted">
                                        <span data-hl="property"><?php echo h($r['property_name']); ?></span> -
                                        <span data-hl="unit"><?php echo h($r['unit_name']); ?></span>
                                    </div>
                                </td>
                                <td class="small">
                                    <div><i class="fas fa-phone me-1 text-muted"></i><span
                                            data-hl="phone"><?php echo h($r['phone_no']); ?></span></div>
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
                                    <div class="d-flex gap-1 justify-content-end">
                                        <a href="payments.php" class="btn-icon btn-icon-primary" data-bs-toggle="tooltip"
                                            data-bs-placement="top" title="Record Payment" aria-label="Record Payment">
                                            <i class="fas fa-receipt"></i>
                                        </a>
                                        <a href="reminders.php" class="btn-icon btn-icon-danger" data-bs-toggle="tooltip"
                                            data-bs-placement="top" title="Send Reminder" aria-label="Send Reminder">
                                            <i class="fas fa-bell"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="card-body d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="arrearsLiveEmptyState">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-search text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">No Matching Arrears</h6>
                <p class="text-muted small mb-3">No tenants match your active search or overdue filter.</p>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="arrearsLiveResetBtn">Clear
                    Filters</button>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
$arrearsJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    if (!document.getElementById('arrearsTable')) return;
    initSmartTable({
        inputId: 'arrearsSearchInput',
        scopeId: 'arrearsSearchScope',
        clearId: 'arrearsSearchClear',
        kbdId: 'arrearsSearchKbd',
        activeBarId: 'arrearsActiveFilterBar',
        countId: 'arrearsResultCount',
        tableWrapId: 'arrearsTableWrap',
        emptyStateId: 'arrearsLiveEmptyState',
        resetBtnId: 'arrearsLiveResetBtn',
        chipsId: 'arrearsFilterChips',
        tableId: 'arrearsTable',
        itemLabel: 'tenant(s)',
        searchFields: ['tenant', 'property', 'unit', 'phone'],
        placeholders: {
            all: 'Search tenant, property, unit or phone...',
            tenant: 'Search by tenant name...',
            property: 'Search by property name...',
            unit: 'Search by unit name...',
            phone: 'Search by phone number...'
        },
        scopeLabels: { all: 'All', tenant: 'Tenant', property: 'Property', unit: 'Unit', phone: 'Phone' },
        chipLabels: { '1': '1 Month', '2plus': '2+ Months' },
        matchChip: function (row, chip) {
            if (chip === 'all') return true;
            var cycles = parseInt(row.dataset.cycles || '0', 10);
            return chip === '2plus' ? cycles >= 2 : cycles < 2;
        }
    });
});
JS;
page_footer($arrearsJs);