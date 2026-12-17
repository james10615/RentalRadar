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

$sort = $_GET['sort'] ?? 'owed';
if (!in_array($sort, ['owed', 'days'], true)) {
    $sort = 'owed';
}
usort($arrearsList, function ($x, $y) use ($sort) {
    if ($sort === 'days') {
        return $y['arrears']['days'] <=> $x['arrears']['days'];
    }
    return $y['arrears']['owed'] <=> $x['arrears']['owed'];
});

$totalOwed = (float) array_sum(array_map(fn($r) => $r['arrears']['owed'], $arrearsList));
$tenantCount = count($arrearsList);
$avgDays = $tenantCount > 0
    ? (int) round(array_sum(array_map(fn($r) => $r['arrears']['days'], $arrearsList)) / $tenantCount)
    : 0;
$criticalCount = count(array_filter($arrearsList, fn($r) => $r['arrears']['cycles'] >= 2));
$oneMonthCount = max(0, $tenantCount - $criticalCount);
$criticalPct = $tenantCount > 0 ? round(($criticalCount / $tenantCount) * 100, 1) : 0.0;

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

$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $first = strtoupper(substr($parts[0] ?? 'T', 0, 1));
    $second = isset($parts[1]) ? strtoupper(substr($parts[1], 0, 1)) : '';
    return $first . $second;
};

ob_start(); ?>
<form method="GET" action="arrears.php" class="m-0 no-print">
    <select name="sort" class="form-select tax-header-control tax-year-select" aria-label="Sort arrears"
        onchange="this.form.submit()">
        <option value="owed" <?php echo selected($sort, 'owed'); ?>>Sort: Owed (High–Low)</option>
        <option value="days" <?php echo selected($sort, 'days'); ?>>Sort: Overdue Days</option>
    </select>
</form>
<button type="button" class="btn tax-header-control tax-header-btn no-print" onclick="window.print()">
    <i class="fas fa-print text-secondary"></i><span>Print</span>
</button>
<a href="?<?php echo h(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>"
    class="btn tax-header-control tax-header-btn-primary no-print">
    <i class="fas fa-download"></i><span>Export CSV</span>
</a>

<?php
$headerActions = ob_get_clean();
$printCss = '<style>
@media print {
    .bento-panel {
        break-inside: auto !important;
        overflow: visible !important;
    }
    .table-responsive {
        overflow: visible !important;
    }
    #arrearsTable thead {
        display: table-header-group;
    }
    #arrearsTable tr {
        break-inside: avoid;
    }
}
</style>';

page_header('Arrears', $printCss, [
    'subtitle' => 'Tenants with an outstanding balance, ranked by what they owe.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">
    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Tenants in Arrears</span>
                    <span class="bento-kpi-icon tone-danger"><i class="fas fa-exclamation-circle"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo number_format($tenantCount); ?></span>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-danger"
                        style="width: <?php echo $tenantCount > 0 ? 100 : 0; ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>1 Mo: <strong><?php echo $oneMonthCount; ?></strong></span>
                    <span>2+ Mo: <strong><?php echo $criticalCount; ?></strong></span>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Total Owed</span>
                    <span class="bento-kpi-icon tone-warning"><i class="fas fa-wallet"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value text-danger tabular-nums"><?php echo money($totalOwed); ?></span>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-warning"
                        style="width: <?php echo $totalOwed > 0 ? 100 : 0; ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>Uncollected rent balance</span>
                    <a href="payments.php" class="text-primary text-decoration-none fw-semibold">Payments &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Avg. Days Overdue</span>
                    <span class="bento-kpi-icon tone-primary"><i class="fas fa-calendar-alt"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo $avgDays; ?> <small
                            class="fs-6 fw-semibold text-muted">days</small></span>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-primary"
                        style="width: <?php echo min(100, round(($avgDays / 60) * 100)); ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>Across overdue accounts</span>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">2+ Months Overdue</span>
                    <span class="bento-kpi-icon tone-danger"><i class="fas fa-triangle-exclamation"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value text-danger tabular-nums"><?php echo $criticalCount; ?></span>
                    <span class="trend-pill tone-danger"><?php echo $criticalPct; ?>%</span>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-danger" style="width: <?php echo $criticalPct; ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>High-priority follow-up</span>
                    <a href="reminders.php" class="text-primary text-decoration-none fw-semibold">Reminders &rarr;</a>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($arrearsList)): ?>
        <div class="bento-panel text-center py-5">
            <i class="fas fa-circle-check fa-3x text-success mb-3 d-block"></i>
            <h6 class="fw-bold mb-1">All Accounts Up to Date</h6>
            <p class="text-muted small mb-0">No tenants currently in arrears.</p>
        </div>
    <?php else: ?>
        <div class="bento-panel p-0 overflow-hidden">
            <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-list me-2 text-danger"></i>Outstanding Balances</h6>
                    <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill" id="arrearsResultCount">
                        Showing
                        <?php echo $tenantCount; ?> of
                        <?php echo $tenantCount; ?> tenant(s)
                    </span>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                    <div class="smart-search-group smart-search-compact">
                        <i class="fas fa-search smart-search-icon"></i>
                        <input type="text" id="arrearsSearchInput" class="smart-search-input"
                            placeholder="Search tenant, property, unit or phone..." autocomplete="off">
                        <kbd class="smart-search-kbd" id="arrearsSearchKbd" title="Press / to search">/</kbd>
                        <button type="button" class="smart-search-clear d-none" id="arrearsSearchClear" title="Clear search"
                            aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div class="filter-chips seg-glide-tabs" id="arrearsFilterChips">
                        <span class="seg-glide" aria-hidden="true"></span>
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
            </div>

            <div class="active-filter-bar d-none no-print" id="arrearsActiveFilterBar"></div>
            <div class="table-responsive" id="arrearsTableWrap">
                <table class="table table-hover mb-0" id="arrearsTable">
                    <thead>
                        <tr>
                            <th>Property &amp; Tenant</th>
                            <th>Contact</th>
                            <th>Cycles Owed</th>
                            <th>Days Overdue</th>
                            <th>Current Due Date</th>
                            <th class="text-end">Total Owed</th>
                            <th class="text-end no-print">Action</th>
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
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="mini-avatar <?php echo $a['cycles'] >= 2 ? 'tone-danger' : ''; ?>">
                                            <?php echo h($initialsOf($r['tenant_name'])); ?>
                                        </span>
                                        <div>
                                            <div class="fw-bold" data-hl="tenant"><?php echo h($r['tenant_name']); ?></div>
                                            <div class="small text-muted">
                                                <span data-hl="property"><?php echo h($r['property_name']); ?></span> -
                                                <span data-hl="unit"><?php echo h($r['unit_name']); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="small">
                                    <div class="tabular-nums"><i class="fas fa-phone me-1 text-muted"></i><span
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
                                <td class="fw-semibold tabular-nums"><?php echo $a['days']; ?> day(s)</td>
                                <td class="tabular-nums"><?php echo fmt_date($r['rent_due_date']); ?></td>
                                <td class="text-end fw-bold text-danger tabular-nums"><?php echo money($a['owed']); ?></td>
                                <td class="text-end no-print">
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
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="5" class="text-end text-uppercase small text-muted">Total Outstanding Balance</td>
                            <td class="text-end text-danger tabular-nums"><?php echo money($totalOwed); ?></td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="arrearsLiveEmptyState">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    id="arrearsLiveEmptyIconWrap" style="width:56px;height:56px;">
                    <i class="fas fa-search text-primary" id="arrearsLiveEmptyIcon"></i>
                </div>
                <h6 class="fw-bold mb-1" id="arrearsLiveEmptyTitle">No Matching Arrears</h6>
                <p class="text-muted small mb-3" id="arrearsLiveEmptyText">No tenants match your active search or overdue filter.</p>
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
            all: 'Search tenant, property, unit or phone...'
        },
        chipLabels: { '1': '1 Month', '2plus': '2+ Months' },
        matchChip: function (row, chip) {
            if (chip === 'all') return true;
            var cycles = parseInt(row.dataset.cycles || '0', 10);
            return chip === '2plus' ? cycles >= 2 : cycles < 2;
        }
    });

    var arrearsEmptyStates = {
        search: {
            wrapClass: 'bg-primary bg-opacity-10',
            iconClass: 'fas fa-search text-primary',
            title: 'No Matching Arrears',
            text: 'No tenants match your active search or overdue filter.',
            showReset: true
        },
        all: {
            wrapClass: 'bg-success bg-opacity-10',
            iconClass: 'fas fa-check-circle text-success',
            title: 'No Tenants in Arrears',
            text: 'All tenants are currently up to date with their rent.',
            showReset: false
        },
        '1': {
            wrapClass: 'bg-warning bg-opacity-10',
            iconClass: 'fas fa-calendar-check text-warning',
            title: 'No 1-Month Arrears',
            text: 'There are currently no tenants overdue by 1 month.',
            showReset: false
        },
        '2plus': {
            wrapClass: 'bg-success bg-opacity-10',
            iconClass: 'fas fa-shield-alt text-success',
            title: 'No Critical Arrears',
            text: 'There are currently no tenants overdue by 2 or more months.',
            showReset: false
        }
    };

    var arrearsSearchInput = document.getElementById('arrearsSearchInput');
    var arrearsChipsWrap = document.getElementById('arrearsFilterChips');
    var arrearsSearchClear = document.getElementById('arrearsSearchClear');
    var arrearsActiveBar = document.getElementById('arrearsActiveFilterBar');
    var arrearsIconWrap = document.getElementById('arrearsLiveEmptyIconWrap');
    var arrearsIcon = document.getElementById('arrearsLiveEmptyIcon');
    var arrearsTitle = document.getElementById('arrearsLiveEmptyTitle');
    var arrearsText = document.getElementById('arrearsLiveEmptyText');
    var arrearsResetBtn = document.getElementById('arrearsLiveResetBtn');

    function updateArrearsEmptyState() {
        var hasSearch = arrearsSearchInput && arrearsSearchInput.value.trim() !== '';
        var activeChipEl = arrearsChipsWrap ? arrearsChipsWrap.querySelector('.filter-chip.active') : null;
        var key = hasSearch ? 'search' : (activeChipEl ? activeChipEl.dataset.chip : 'all');
        var cfg = arrearsEmptyStates[key] || arrearsEmptyStates.all;

        if (arrearsIconWrap) {
            arrearsIconWrap.className = 'rounded-circle d-flex align-items-center justify-content-center mb-3 ' + cfg.wrapClass;
        }
        if (arrearsIcon) arrearsIcon.className = cfg.iconClass;
        if (arrearsTitle) arrearsTitle.textContent = cfg.title;
        if (arrearsText) {
            arrearsText.textContent = cfg.text;
            arrearsText.className = 'text-muted small ' + (cfg.showReset ? 'mb-3' : 'mb-0');
        }
        if (arrearsResetBtn) {
            arrearsResetBtn.classList.toggle('d-none', !cfg.showReset);
        }
    }

    if (arrearsSearchInput) {
        arrearsSearchInput.addEventListener('input', function () {
            setTimeout(updateArrearsEmptyState, 90);
        });
    }
    if (arrearsChipsWrap) {
        arrearsChipsWrap.addEventListener('click', function (e) {
            if (e.target.closest('.filter-chip')) setTimeout(updateArrearsEmptyState, 0);
        });
    }
    if (arrearsSearchClear) {
        arrearsSearchClear.addEventListener('click', function () {
            setTimeout(updateArrearsEmptyState, 0);
        });
    }
    if (arrearsActiveBar) {
        arrearsActiveBar.addEventListener('click', function (e) {
            if (e.target.closest('[data-clear]')) setTimeout(updateArrearsEmptyState, 0);
        });
    }
    if (arrearsResetBtn) {
        arrearsResetBtn.addEventListener('click', function () {
            setTimeout(updateArrearsEmptyState, 0);
        });
    }

    updateArrearsEmptyState();
});
JS;
page_footer($arrearsJs);
?>