<?php
require_once 'helpers.php';
require_admin();

$years = payment_years();
$currentYear = (int) date('Y');
if (!in_array($currentYear, $years, true)) {
    array_unshift($years, $currentYear);
}
$year = isset($_GET['year']) ? (int) $_GET['year'] : $currentYear;
$prevYear = $year - 1;
$months = db_all(
    "SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS month,
            MONTH(p.payment_date) AS month_num,
            COUNT(*) AS payment_count,
            SUM(p.amount_paid) AS collected,
            SUM(p.tax_amount) AS tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     WHERE r.received_by IS NOT NULL AND YEAR(p.payment_date) = ?
     GROUP BY month, month_num
     ORDER BY month DESC",
    'i',
    [$year]
);

$byProperty = db_all(
    "SELECT COALESCE(pr.id, 0) AS property_id,
            COALESCE(pr.property_name, 'Deleted Property') AS property_name,
            COALESCE(pr.unit_name, '—') AS unit_name,
            COUNT(*) AS payment_count,
            SUM(p.amount_paid) AS collected,
            SUM(p.tax_amount) AS tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     LEFT JOIN properties pr ON pr.id = p.property_id
     WHERE r.received_by IS NOT NULL AND YEAR(p.payment_date) = ?
     GROUP BY COALESCE(pr.id, 0), COALESCE(pr.property_name, 'Deleted Property'), COALESCE(pr.unit_name, '—')
     ORDER BY tax DESC, collected DESC",
    'i',
    [$year]
);

$yearReceipts = db_all(
    "SELECT p.property_id,
            DATE_FORMAT(p.payment_date, '%Y-%m') AS ym,
            p.payment_date,
            p.amount_paid,
            p.tax_amount,
            p.tax_rate,
            r.id AS receipt_id,
            r.payment_method,
            r.reference_code,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            COALESCE(pr.property_name, 'Deleted Property') AS property_name,
            COALESCE(pr.unit_name, '—') AS unit_name
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     LEFT JOIN users u ON p.tenant_id = u.id_number
     LEFT JOIN properties pr ON p.property_id = pr.id
     WHERE r.received_by IS NOT NULL AND YEAR(p.payment_date) = ?
     ORDER BY p.payment_date DESC, p.id DESC",
    'i',
    [$year]
);

$prevTotals = db_one(
    "SELECT COALESCE(SUM(p.amount_paid), 0) AS collected,
            COALESCE(SUM(p.tax_amount), 0) AS tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     WHERE r.received_by IS NOT NULL AND YEAR(p.payment_date) = ?",
    'i',
    [$prevYear]
);
$prevYearCollected = (float) ($prevTotals['collected'] ?? 0);
$prevYearTax = (float) ($prevTotals['tax'] ?? 0);

$overall = db_one(
    "SELECT COALESCE(SUM(p.amount_paid), 0) AS total_collected,
            COALESCE(SUM(p.tax_amount), 0) AS total_tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     WHERE r.received_by IS NOT NULL"
);
$allTimeCollected = (float) ($overall['total_collected'] ?? 0);
$allTimeTax = (float) ($overall['total_tax'] ?? 0);

$yearlyCollected = (float) array_sum(array_column($months, 'collected'));
$yearlyTax = (float) array_sum(array_column($months, 'tax'));
$yearlyPaymentsCount = (int) array_sum(array_column($months, 'payment_count'));

$effectiveTaxRate = $yearlyCollected > 0 ? round(($yearlyTax / $yearlyCollected) * 100, 1) : 0.0;
$allTimeTaxRate = $allTimeCollected > 0 ? round(($allTimeTax / $allTimeCollected) * 100, 1) : 0.0;
$avgMonthlyTax = count($months) > 0 ? ($yearlyTax / count($months)) : 0.0;

$calcDelta = static function (float $curr, float $prev): ?float {
    if ($prev <= 0) {
        return $curr > 0 ? 100.0 : null;
    }
    return round((($curr - $prev) / $prev) * 100, 1);
};
$collectedDelta = $calcDelta($yearlyCollected, $prevYearCollected);
$taxDelta = $calcDelta($yearlyTax, $prevYearTax);

if (($_GET['export'] ?? '') === 'monthly') {
    $rows = [];
    foreach ($months as $m) {
        $rate = (float) $m['collected'] > 0 ? round(((float) $m['tax'] / (float) $m['collected']) * 100, 2) . '%' : '0%';
        $rows[] = [$m['month'], $m['payment_count'], $m['collected'], $m['tax'], $rate];
    }
    $rows[] = ['TOTAL', $yearlyPaymentsCount, $yearlyCollected, $yearlyTax, $effectiveTaxRate . '%'];
    export_csv("tax_monthly_$year.csv", ['Month', 'Payments', 'Rent Collected', 'Tax Collected', 'Effective Rate'], $rows);
}

if (($_GET['export'] ?? '') === 'property') {
    $rows = [];
    foreach ($byProperty as $p) {
        $share = $yearlyTax > 0 ? round(((float) $p['tax'] / $yearlyTax) * 100, 2) . '%' : '0%';
        $rows[] = [$p['property_name'] . ' - ' . $p['unit_name'], $p['payment_count'], $p['collected'], $p['tax'], $share];
    }
    $rows[] = ['TOTAL', $yearlyPaymentsCount, $yearlyCollected, $yearlyTax, '100%'];
    export_csv("tax_by_property_$year.csv", ['Property & Unit', 'Payments', 'Rent Collected', 'Tax Collected', 'Tax Share'], $rows);
}

$monthMap = [];
foreach ($months as $m) {
    $monthMap[(int) $m['month_num']] = $m;
}

$fullYearMonths = [];
$chartLabels = [];
$chartRent = [];
$chartTax = [];
for ($mNum = 1; $mNum <= 12; $mNum++) {
    $ym = sprintf('%04d-%02d', $year, $mNum);
    $label = date('M', mktime(0, 0, 0, $mNum, 1, $year));
    $row = $monthMap[$mNum] ?? null;

    $cVal = $row ? (float) $row['collected'] : 0.0;
    $tVal = $row ? (float) $row['tax'] : 0.0;
    $cntVal = $row ? (int) $row['payment_count'] : 0;

    $chartLabels[] = $label;
    $chartRent[] = $cVal;
    $chartTax[] = $tVal;

    $fullYearMonths[] = [
        'ym' => $ym,
        'label' => date('F Y', mktime(0, 0, 0, $mNum, 1, $year)),
        'short' => $label,
        'payment_count' => $cntVal,
        'collected' => $cVal,
        'tax' => $tVal,
        'has_activity' => $cntVal > 0,
    ];
}

$fullYearMonthsDesc = array_reverse($fullYearMonths);

$topProps = array_slice($byProperty, 0, 6);
$topPropLabels = array_map(static fn($p) => $p['property_name'] . ' (' . $p['unit_name'] . ')', $topProps);
$topPropTaxes = array_map(static fn($p) => (float) $p['tax'], $topProps);

ob_start(); ?>
<span class="tax-rate-pill" data-bs-toggle="tooltip" title="Effective tax rate for <?php echo (int) $year; ?>">
    <i class="fas fa-percent text-warning"></i>
    <span>Eff. Rate: <strong><?php echo $effectiveTaxRate; ?>%</strong></span>
</span>
<form method="GET" action="taxes.php" class="m-0">
    <select name="year" id="year" class="form-select tax-header-control tax-year-select"
        aria-label="Reporting Year" onchange="this.form.submit()">
        <?php if (!in_array($year, $years, true)): ?>
            <option value="<?php echo (int) $year; ?>" selected><?php echo (int) $year; ?></option>
        <?php endif; ?>
        <?php foreach ($years as $y): ?>
            <option value="<?php echo $y; ?>" <?php echo selected($y, $year); ?>>FY <?php echo $y; ?></option>
        <?php endforeach; ?>
    </select>
</form>
<button type="button" class="btn tax-header-control tax-header-btn no-print" onclick="window.print()">
    <i class="fas fa-print text-secondary"></i>
    <span>Print Summary</span>
</button>
<div class="dropdown no-print">
    <button class="btn tax-header-control tax-header-btn-primary dropdown-toggle" type="button"
        data-bs-toggle="dropdown" aria-expanded="false">
        <i class="fas fa-download"></i>
        <span>Export CSV</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-4 p-2">
        <li>
            <a class="dropdown-item rounded-3 py-2" href="?year=<?php echo (int) $year; ?>&export=property">
                <i class="fas fa-building me-2 text-primary"></i>By Property (<?php echo (int) $year; ?>)
            </a>
        </li>
        <li>
            <a class="dropdown-item rounded-3 py-2" href="?year=<?php echo (int) $year; ?>&export=monthly">
                <i class="fas fa-calendar-alt me-2 text-warning"></i>Monthly Breakdown (<?php echo (int) $year; ?>)
            </a>
        </li>
    </ul>
</div>
<?php
$headerActions = ob_get_clean();

$extraHead = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
@media print {
    .tax-modern .bento-panel {
        break-inside: auto !important;
        overflow: visible !important;
        height: auto !important;
        margin-bottom: 16px;
    }
    .tax-modern .table-responsive {
        overflow: visible !important;
    }
    .tax-modern .col-xl-7,
    .tax-modern .col-xl-5 {
        width: 100% !important;
        max-width: 100% !important;
        flex: 0 0 100% !important;
    }
    .tax-modern table thead {
        display: table-header-group;
    }
    .tax-modern table tr {
        break-inside: avoid;
    }
}
</style>';
page_header('Tax Management', $extraHead, [
    'subtitle' => 'Fiscal year ' . $year . ' taxable rent summaries, unit contributions, and filing exports',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0 tax-modern">
    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">FY <?php echo (int) $year; ?> Rent</span>
                    <span class="bento-kpi-icon tone-success"><i class="fas fa-coins"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo money($yearlyCollected); ?></span>
                    <?php if ($collectedDelta !== null): ?>
                        <span class="trend-pill <?php echo $collectedDelta >= 0 ? 'tone-success' : 'tone-danger'; ?>"
                            data-bs-toggle="tooltip" title="vs FY <?php echo (int) $prevYear; ?>">
                            <i class="fas <?php echo $collectedDelta >= 0 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                            <?php echo abs($collectedDelta); ?>%
                        </span>
                    <?php endif; ?>
                </div>
                <div class="bento-progress mt-3">
                    <?php $yearlyShareOfAll = $allTimeCollected > 0 ? min(100, round(($yearlyCollected / $allTimeCollected) * 100, 1)) : 0; ?>
                    <div class="bento-progress-fill bg-success" style="width: <?php echo $yearlyShareOfAll; ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>Receipts: <strong><?php echo number_format($yearlyPaymentsCount); ?></strong></span>
                    <span>Share of all-time: <strong><?php echo $yearlyShareOfAll; ?>%</strong></span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">FY <?php echo (int) $year; ?> Tax</span>
                    <span class="bento-kpi-icon tone-warning"><i class="fas fa-calculator"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo money($yearlyTax); ?></span>
                    <?php if ($taxDelta !== null): ?>
                        <span class="trend-pill <?php echo $taxDelta >= 0 ? 'tone-success' : 'tone-danger'; ?>"
                            data-bs-toggle="tooltip" title="vs FY <?php echo (int) $prevYear; ?>">
                            <i class="fas <?php echo $taxDelta >= 0 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                            <?php echo abs($taxDelta); ?>%
                        </span>
                    <?php endif; ?>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-warning" style="width: <?php echo min(100, $effectiveTaxRate * 4); ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>Eff. Rate: <strong><?php echo $effectiveTaxRate; ?>%</strong></span>
                    <span>Avg/Active Mo: <strong><?php echo money($avgMonthlyTax); ?></strong></span>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Lifetime Taxable Rent</span>
                    <span class="bento-kpi-icon tone-primary"><i class="fas fa-chart-line"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo money($allTimeCollected); ?></span>
                    <span class="trend-pill tone-primary">All-Time</span>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-primary" style="width: 100%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>Active Units: <strong><?php echo count($byProperty); ?></strong></span>
                    <a href="reports.php?tab=portfolio" class="text-primary text-decoration-none fw-semibold">Portfolio &rarr;</a>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Lifetime Tax Collected</span>
                    <span class="bento-kpi-icon tone-slate"><i class="fas fa-file-invoice-dollar"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo money($allTimeTax); ?></span>
                    <span class="trend-pill tone-primary"><?php echo $allTimeTaxRate; ?>% avg</span>
                </div>
                <div class="bento-progress mt-3">
                    <div class="bento-progress-fill bg-dark" style="width: <?php echo min(100, $allTimeTaxRate * 4); ?>%;"></div>
                </div>
                <div class="bento-kpi-foot">
                    <span>FY <?php echo (int) $prevYear; ?>: <strong><?php echo money($prevYearTax); ?></strong></span>
                    <a href="expenses.php?year=<?php echo (int) $year; ?>" class="text-primary text-decoration-none fw-semibold">Expenses &rarr;</a>
                </div>
            </div>
        </div>
    </div>

    <?php if (count($months) === 0): ?>
        <div class="bento-panel text-center py-5">
            <div class="rounded-circle bg-warning bg-opacity-10 d-inline-flex align-items-center justify-content-center mb-3"
                style="width:64px;height:64px;">
                <i class="fas fa-folder-open text-warning fa-lg"></i>
            </div>
            <h6 class="fw-bold mb-1">No Tax Records for FY <?php echo (int) $year; ?></h6>
            <p class="text-muted small mb-3">Approved rent receipts with tax allocations for <?php echo (int) $year; ?> will appear here.</p>
            <a href="payments.php" class="btn btn-sm btn-primary">Review Payments</a>
        </div>
    <?php else: ?>

        <div class="row g-3 g-xl-4 mb-4">
            <div class="col-12 col-xl-8">
                <div class="bento-panel h-100">
                    <div class="bento-panel-head">
                        <div>
                            <h6 class="mb-0 fw-bold">Monthly Rent &amp; Tax Trajectory (FY <?php echo (int) $year; ?>)</h6>
                            <small class="text-muted">Jan &ndash; Dec approved rent vs. tax collected</small>
                        </div>
                        <span class="badge bg-warning bg-opacity-10 text-warning border border-warning-subtle rounded-pill px-3 py-1">
                            Total Tax: <?php echo money($yearlyTax); ?>
                        </span>
                    </div>
                    <div class="bento-chart-wrap">
                        <canvas id="taxTrajectoryChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-4">
                <div class="bento-panel h-100 d-flex flex-column">
                    <div class="bento-panel-head">
                        <div>
                            <h6 class="mb-0 fw-bold">Top Tax Contributors</h6>
                            <small class="text-muted">Highest tax-generating units in <?php echo (int) $year; ?></small>
                        </div>
                    </div>
                    <div class="bento-chart-wrap flex-grow-1">
                        <canvas id="topPropertyTaxChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 g-xl-4">
            <div class="col-12 col-xl-7">
                <div class="bento-panel p-0 overflow-hidden h-100">
                    <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-building me-2 text-primary"></i>Property Contribution</h6>
                            <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill" id="taxPropCount">
                                <?php echo count($byProperty); ?>
                            </span>
                        </div>
                        <a href="?year=<?php echo (int) $year; ?>&export=property" class="btn btn-sm btn-outline-secondary no-print">
                            <i class="fas fa-download me-1"></i>CSV
                        </a>
                    </div>

                    <div class="table-toolbar no-print">
                        <form class="m-0" onsubmit="return false;">
                            <div class="smart-search-group">
                                <select id="taxPropScope" class="smart-search-scope" aria-label="Search field">
                                    <option value="all">All Fields</option>
                                    <option value="property">Property</option>
                                    <option value="unit">Unit</option>
                                </select>
                                <i class="fas fa-search smart-search-icon"></i>
                                <input type="text" id="taxPropSearch" class="smart-search-input"
                                    placeholder="Search property or unit..." autocomplete="off">
                                <kbd class="smart-search-kbd" id="taxPropKbd" title="Press / to search">/</kbd>
                                <button type="button" class="smart-search-clear d-none" id="taxPropClear"
                                    title="Clear search" aria-label="Clear search">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </form>

                        <div class="filter-chips" id="taxPropChips">
                            <button type="button" class="filter-chip active" data-chip="all">All Units</button>
                            <button type="button" class="filter-chip" data-chip="taxed">With Tax</button>
                            <button type="button" class="filter-chip" data-chip="zerotax">Zero Tax</button>
                        </div>
                    </div>

                    <div class="active-filter-bar d-none no-print" id="taxPropActiveBar"></div>

                    <div id="taxPropTableWrap" class="table-responsive">
                        <table class="table table-hover mb-0" id="taxPropTable">
                            <thead>
                                <tr>
                                    <th>Property &amp; Unit</th>
                                    <th class="text-center">Payments</th>
                                    <th class="text-end">Collected</th>
                                    <th class="text-end">Tax</th>
                                    <th class="text-end">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($byProperty as $p):
                                    $pTax = (float) $p['tax'];
                                    $pCollected = (float) $p['collected'];
                                    $sharePct = $yearlyTax > 0 ? round(($pTax / $yearlyTax) * 100, 1) : 0.0;
                                    ?>
                                    <tr class="tax-drill-row"
                                        data-drill-type="property"
                                        data-drill-id="<?php echo (int) $p['property_id']; ?>"
                                        data-drill-title="<?php echo h($p['property_name'] . ' — ' . $p['unit_name']); ?>"
                                        data-property="<?php echo h($p['property_name']); ?>"
                                        data-unit="<?php echo h($p['unit_name']); ?>"
                                        data-has-tax="<?php echo $pTax > 0 ? '1' : '0'; ?>"
                                        data-bs-toggle="tooltip" data-bs-placement="top" title="Click to inspect receipts">
                                        <td>
                                            <div class="fw-semibold text-dark" data-hl="property"><?php echo h($p['property_name']); ?></div>
                                            <div class="small text-muted" data-hl="unit"><?php echo h($p['unit_name']); ?></div>
                                        </td>
                                        <td class="text-center tabular-nums"><?php echo (int) $p['payment_count']; ?></td>
                                        <td class="text-end tabular-nums"><?php echo money($pCollected); ?></td>
                                        <td class="text-end fw-bold text-primary tabular-nums"><?php echo money($pTax); ?></td>
                                        <td class="text-end" style="min-width: 110px;">
                                            <div class="d-flex align-items-center justify-content-end gap-2">
                                                <div class="bento-progress flex-grow-1" style="max-width: 54px;">
                                                    <div class="bento-progress-fill bg-primary" style="width: <?php echo $sharePct; ?>%;"></div>
                                                </div>
                                                <span class="small fw-semibold text-muted tabular-nums"><?php echo $sharePct; ?>%</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td>Annual Total</td>
                                    <td class="text-center tabular-nums"><?php echo number_format($yearlyPaymentsCount); ?></td>
                                    <td class="text-end tabular-nums"><?php echo money($yearlyCollected); ?></td>
                                    <td class="text-end text-primary tabular-nums"><?php echo money($yearlyTax); ?></td>
                                    <td class="text-end tabular-nums">100%</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div id="taxPropEmpty" class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3" style="width:52px;height:52px;">
                            <i class="fas fa-search text-primary"></i>
                        </div>
                        <h6 class="fw-bold mb-1">No Matching Units</h6>
                        <p class="text-muted small mb-3">No properties match your current search or filter.</p>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="taxPropReset">Reset Filters</button>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="bento-panel p-0 overflow-hidden h-100">
                    <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-calendar-alt me-2 text-primary"></i>Monthly Breakdown</h6>
                            <div class="filter-chips" id="taxMonthFilter">
                                <button type="button" class="filter-chip active" data-filter="active">Active (<?php echo count($months); ?>)</button>
                                <button type="button" class="filter-chip" data-filter="all">All 12</button>
                            </div>
                        </div>
                        <a href="?year=<?php echo (int) $year; ?>&export=monthly" class="btn btn-sm btn-outline-secondary no-print">
                            <i class="fas fa-download me-1"></i>CSV
                        </a>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="taxMonthTable">
                            <thead>
                                <tr>
                                    <th>Month</th>
                                    <th class="text-center">Pmt</th>
                                    <th class="text-end">Collected</th>
                                    <th class="text-end">Tax</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fullYearMonthsDesc as $fm): ?>
                                    <tr class="<?php echo $fm['has_activity'] ? 'tax-drill-row' : 'text-muted opacity-75 d-none'; ?>"
                                        data-active="<?php echo $fm['has_activity'] ? '1' : '0'; ?>"
                                        <?php if ($fm['has_activity']): ?>
                                            data-drill-type="month"
                                            data-drill-id="<?php echo h($fm['ym']); ?>"
                                            data-drill-title="<?php echo h($fm['label']); ?>"
                                            data-bs-toggle="tooltip" data-bs-placement="top" title="Click to inspect receipts"
                                        <?php endif; ?>>
                                        <td class="fw-semibold">
                                            <?php echo h($fm['label']); ?>
                                        </td>
                                        <td class="text-center tabular-nums"><?php echo (int) $fm['payment_count']; ?></td>
                                        <td class="text-end tabular-nums"><?php echo money($fm['collected']); ?></td>
                                        <td class="text-end fw-bold <?php echo $fm['tax'] > 0 ? 'text-primary' : 'text-muted'; ?> tabular-nums">
                                            <?php echo money($fm['tax']); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td>Annual Total</td>
                                    <td class="text-center tabular-nums"><?php echo number_format($yearlyPaymentsCount); ?></td>
                                    <td class="text-end tabular-nums"><?php echo money($yearlyCollected); ?></td>
                                    <td class="text-end text-primary tabular-nums"><?php echo money($yearlyTax); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="taxDrillModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-4 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <div class="page-header-eyebrow">FY <?php echo (int) $year; ?> Tax Breakdown</div>
                    <h5 class="modal-title fw-bold mb-0" id="taxDrillTitle">Receipts</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="d-flex justify-content-between align-items-center px-4 py-3 bg-light border-bottom small">
                    <span id="taxDrillMeta" class="text-muted fw-semibold"></span>
                    <div class="d-flex gap-3 tabular-nums">
                        <span>Rent: <strong id="taxDrillRentSum" class="text-dark"></strong></span>
                        <span>Tax: <strong id="taxDrillTaxSum" class="text-primary"></strong></span>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Tenant / Unit</th>
                                <th>Method</th>
                                <th class="text-end">Rent</th>
                                <th class="text-end">Tax</th>
                                <th class="text-end">Receipt</th>
                            </tr>
                        </thead>
                        <tbody id="taxDrillBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$chartLabelsJson = json_encode($chartLabels);
$chartRentJson = json_encode($chartRent);
$chartTaxJson = json_encode($chartTax);
$topPropLabelsJson = json_encode($topPropLabels);
$topPropTaxesJson = json_encode($topPropTaxes);
$receiptsJson = json_encode($yearReceipts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

$taxesJs = <<<JS
document.addEventListener('DOMContentLoaded', function () {
    if (typeof initSmartTable === 'function') {
        initSmartTable({
            inputId: 'taxPropSearch',
            scopeId: 'taxPropScope',
            clearId: 'taxPropClear',
            kbdId: 'taxPropKbd',
            activeBarId: 'taxPropActiveBar',
            countId: 'taxPropCount',
            tableId: 'taxPropTable',
            tableWrapId: 'taxPropTableWrap',
            emptyStateId: 'taxPropEmpty',
            resetBtnId: 'taxPropReset',
            chipsId: 'taxPropChips',
            itemLabel: 'unit(s)',
            searchFields: ['property', 'unit'],
            placeholders: {
                all: 'Search property or unit...',
                property: 'Search by property name...',
                unit: 'Search by unit name...'
            },
            scopeLabels: {
                all: 'All',
                property: 'Property',
                unit: 'Unit'
            },
            chipLabels: {
                taxed: 'With Tax',
                zerotax: 'Zero Tax'
            },
            matchChip: function (row, chip) {
                if (chip === 'taxed') return row.dataset.hasTax === '1';
                if (chip === 'zerotax') return row.dataset.hasTax === '0';
                return true;
            }
        });
    }

    var mFilterWrap = document.getElementById('taxMonthFilter');
    if (mFilterWrap) {
        var mRows = document.querySelectorAll('#taxMonthTable tbody tr');
        mFilterWrap.querySelectorAll('.filter-chip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                mFilterWrap.querySelectorAll('.filter-chip').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                var mode = btn.dataset.filter;
                mRows.forEach(function (r) {
                    var isActive = r.dataset.active === '1';
                    r.classList.toggle('d-none', mode === 'active' && !isActive);
                });
            });
        });
    }

    var allReceipts = {$receiptsJson};
    var drillModalEl = document.getElementById('taxDrillModal');
    if (drillModalEl && Array.isArray(allReceipts)) {
        var drillModal = new bootstrap.Modal(drillModalEl);
        var drillTitle = document.getElementById('taxDrillTitle');
        var drillMeta = document.getElementById('taxDrillMeta');
        var drillRentSum = document.getElementById('taxDrillRentSum');
        var drillTaxSum = document.getElementById('taxDrillTaxSum');
        var drillBody = document.getElementById('taxDrillBody');

        function fmtKsh(val) {
            return 'Kshs ' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        function esc(str) {
            return String(str || '').replace(/[&<>"']/g, function (m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
            });
        }

        document.querySelectorAll('.tax-drill-row').forEach(function (row) {
            row.addEventListener('click', function () {
                var type = row.dataset.drillType;
                var id = row.dataset.drillId;
                drillTitle.textContent = row.dataset.drillTitle || 'Tax Breakdown';

                var matches = allReceipts.filter(function (r) {
                    return type === 'property' ? String(r.property_id) === String(id) : String(r.ym) === String(id);
                });

                var rentSum = 0;
                var taxSum = 0;
                drillBody.innerHTML = matches.map(function (r) {
                    rentSum += parseFloat(r.amount_paid || 0);
                    taxSum += parseFloat(r.tax_amount || 0);
                    var sub = type === 'property'
                        ? esc(r.tenant_name || 'Tenant')
                        : esc((r.property_name || '') + ' - ' + (r.unit_name || ''));
                    var ref = r.reference_code ? ' <span class="text-muted">(' + esc(r.reference_code) + ')</span>' : '';
                    return '<tr>' +
                        '<td class="text-nowrap tabular-nums">' + esc(r.payment_date) + '</td>' +
                        '<td><div class="fw-semibold">' + sub + '</div></td>' +
                        '<td class="small">' + esc(r.payment_method) + ref + '</td>' +
                        '<td class="text-end tabular-nums">' + fmtKsh(r.amount_paid) + '</td>' +
                        '<td class="text-end fw-bold text-primary tabular-nums">' + fmtKsh(r.tax_amount) + '</td>' +
                        '<td class="text-end"><a href="receipt.php?id=' + encodeURIComponent(r.receipt_id) + '" class="btn btn-icon btn-icon-primary" title="View Receipt"><i class="fas fa-file-invoice"></i></a></td>' +
                    '</tr>';
                }).join('');

                drillMeta.textContent = matches.length + ' approved payment(s)';
                drillRentSum.textContent = fmtKsh(rentSum);
                drillTaxSum.textContent = fmtKsh(taxSum);
                drillModal.show();
            });
        });
    }

    if (typeof Chart === 'undefined') return;

    var trajEl = document.getElementById('taxTrajectoryChart');
    if (trajEl) {
        new Chart(trajEl, {
            data: {
                labels: {$chartLabelsJson},
                datasets: [
                    {
                        type: 'bar',
                        label: 'Rent Collected (Kshs)',
                        data: {$chartRentJson},
                        backgroundColor: 'rgba(37, 99, 235, 0.85)',
                        borderRadius: 6,
                        barPercentage: 0.55,
                        yAxisID: 'y'
                    },
                    {
                        type: 'line',
                        label: 'Tax Collected (Kshs)',
                        data: {$chartTaxJson},
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245, 158, 11, 0.14)',
                        borderWidth: 2.5,
                        pointRadius: 3.5,
                        pointBackgroundColor: '#f59e0b',
                        tension: 0.3,
                        fill: true,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'end',
                        labels: { boxWidth: 10, usePointStyle: true, font: { family: 'Inter', size: 12 } }
                    }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 11 }, color: '#64748b' } },
                    y: {
                        type: 'linear',
                        position: 'left',
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        ticks: { font: { family: 'Inter', size: 11 }, color: '#64748b' }
                    },
                    y1: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        grid: { drawOnChartArea: false },
                        ticks: { font: { family: 'Inter', size: 11 }, color: '#d97706' }
                    }
                }
            }
        });
    }

    var propChartEl = document.getElementById('topPropertyTaxChart');
    if (propChartEl) {
        new Chart(propChartEl, {
            type: 'bar',
            data: {
                labels: {$topPropLabelsJson},
                datasets: [{
                    label: 'Tax (Kshs)',
                    data: {$topPropTaxesJson},
                    backgroundColor: '#f59e0b',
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
});
JS;
page_footer($taxesJs);
?>
