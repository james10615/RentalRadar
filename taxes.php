<?php
require_once 'helpers.php';
require_admin();

$years = payment_years();
$year = isset($_GET['year']) ? (int) $_GET['year'] : (isset($years[0]) ? $years[0] : (int) date('Y'));

$months = db_all(
    "SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS month,
            COUNT(*) AS payment_count,
            SUM(p.amount_paid) AS collected,
            SUM(p.tax_amount) AS tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     WHERE r.received_by IS NOT NULL AND YEAR(p.payment_date) = ?
     GROUP BY month
     ORDER BY month DESC",
    'i',
    [$year]
);

$byProperty = db_all(
    "SELECT pr.property_name, pr.unit_name,
            COUNT(*) AS payment_count,
            SUM(p.amount_paid) AS collected,
            SUM(p.tax_amount) AS tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     JOIN properties pr ON pr.id = p.property_id
     WHERE r.received_by IS NOT NULL AND YEAR(p.payment_date) = ?
     GROUP BY pr.id, pr.property_name, pr.unit_name
     ORDER BY tax DESC",
    'i',
    [$year]
);

$yearlyCollected = array_sum(array_column($months, 'collected'));
$yearlyTax = array_sum(array_column($months, 'tax'));

$overall = db_one(
    "SELECT COALESCE(SUM(p.amount_paid), 0) AS total_collected, COALESCE(SUM(p.tax_amount), 0) AS total_tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     WHERE r.received_by IS NOT NULL"
);
$allTimeCollected = (float) ($overall['total_collected'] ?? 0);
$allTimeTax = (float) ($overall['total_tax'] ?? 0);

if (($_GET['export'] ?? '') === 'monthly') {
    $rows = [];
    foreach ($months as $m) {
        $rows[] = [$m['month'], $m['payment_count'], $m['collected'], $m['tax']];
    }
    $rows[] = ['TOTAL', '', $yearlyCollected, $yearlyTax];
    export_csv("tax_monthly_$year.csv", ['Month', 'Payments', 'Collected', 'Tax'], $rows);
}

if (($_GET['export'] ?? '') === 'property') {
    $rows = [];
    foreach ($byProperty as $p) {
        $rows[] = [$p['property_name'] . ' - ' . $p['unit_name'], $p['payment_count'], $p['collected'], $p['tax']];
    }
    $rows[] = ['TOTAL', '', $yearlyCollected, $yearlyTax];
    export_csv("tax_by_property_$year.csv", ['Property', 'Payments', 'Collected', 'Tax'], $rows);
}

page_header('Tax Management');
?>



<div class="container-fluid px-0">
    <div class="filter-section d-flex align-items-center justify-content-between">
        <div>
            <h5 class="mb-0 fw-bold" style="color: #0f172a;">Fiscal Report</h5>
            <p class="text-muted small mb-0">Analyzing rent and tax contributions</p>
        </div>
        <form method="GET" class="d-flex align-items-center gap-3" style="max-width:300px">
            <div class="flex-grow-1">
                <label for="year" class="form-label small fw-bold mb-1">Reporting Year</label>
                <select name="year" id="year" class="form-select" onchange="this.form.submit()">
                    <?php if (!in_array($year, $years, true)): ?>
                        <option value="<?php echo (int) $year; ?>" selected><?php echo (int) $year; ?></option>
                    <?php endif; ?>
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo selected($y, $year); ?>><?php echo $y; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-5">
        <div class="col-6 col-md-3">
            <div class="card tax-kpi-card p-3">
                <div class="card-body">
                    <span class="section-tag bg-light text-success border border-success">Yearly</span>
                    <div class="kpi-icon-box bg-success text-white"><i class="fas fa-coins"></i></div>
                    <div class="kpi-label">Rent Collected</div>
                    <div class="kpi-value"><?php echo money($yearlyCollected); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card tax-kpi-card p-3">
                <div class="card-body">
                    <span class="section-tag bg-light text-warning border border-warning">Yearly</span>
                    <div class="kpi-icon-box bg-warning text-dark"><i class="fas fa-calculator"></i></div>
                    <div class="kpi-label">Taxes Collected</div>
                    <div class="kpi-value"><?php echo money($yearlyTax); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card tax-kpi-card p-3 border-start border-4 border-dark">
                <div class="card-body">
                    <span class="section-tag bg-dark text-white">Lifetime</span>
                    <div class="kpi-icon-box bg-dark text-white"><i class="fas fa-chart-line"></i></div>
                    <div class="kpi-label">Total Rent</div>
                    <div class="kpi-value"><?php echo money($allTimeCollected); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card tax-kpi-card p-3 border-start border-4 border-info">
                <div class="card-body">
                    <span class="section-tag bg-info text-white">Lifetime</span>
                    <div class="kpi-icon-box bg-info text-white"><i class="fas fa-file-invoice-dollar"></i></div>
                    <div class="kpi-label">Total Tax</div>
                    <div class="kpi-value"><?php echo money($allTimeTax); ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (count($months) === 0): ?>
        <div class="text-center py-5">
            <i class="fas fa-folder-open fa-3x text-muted mb-3 d-block"></i>
            <p class="text-muted">No financial records found for the year <?php echo (int) $year; ?>.</p>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card table-card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-building me-2 text-primary"></i>Property Contribution</h5>
                        <a href="?year=<?php echo (int) $year; ?>&export=property" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-download me-1"></i> CSV
                        </a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Property & Unit</th>
                                    <th>Payments</th>
                                    <th>Collected</th>
                                    <th>Tax</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($byProperty as $p): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?php echo h($p['property_name']); ?></div>
                                            <div class="small text-muted"><?php echo h($p['unit_name']); ?></div>
                                        </td>
                                        <td><?php echo (int) $p['payment_count']; ?></td>
                                        <td><?php echo money($p['collected']); ?></td>
                                        <td class="text-primary fw-bold"><?php echo money($p['tax']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="2">Annual Total</td>
                                    <td><?php echo money($yearlyCollected); ?></td>
                                    <td class="text-primary"><?php echo money($yearlyTax); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card table-card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-calendar-alt me-2 text-primary"></i>Monthly Breakdown</h5>
                        <a href="?year=<?php echo (int) $year; ?>&export=monthly" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-download me-1"></i> CSV
                        </a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Month</th>
                                    <th>Payments</th>
                                    <th>Collected</th>
                                    <th>Tax</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($months as $m): ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo h($m['month']); ?></td>
                                        <td><?php echo (int) $m['payment_count']; ?></td>
                                        <td><?php echo money($m['collected']); ?></td>
                                        <td class="text-primary fw-bold"><?php echo money($m['tax']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="2">Annual Total</td>
                                    <td><?php echo money($yearlyCollected); ?></td>
                                    <td class="text-primary"><?php echo money($yearlyTax); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>


        </div>
    <?php endif; ?>

</div>

<?php page_footer(); ?>