<?php
require_once 'helpers.php';
require_admin();

$all_properties = db_all("SELECT id, property_name, unit_name FROM properties ORDER BY property_name, unit_name");
$all_tenants = db_all("SELECT id_number, first_name, surname FROM users WHERE role = 'tenant' ORDER BY first_name, surname");

$selected_prop = (int) ($_GET['prop_id'] ?? 0);
$selected_tenant = clean($_GET['tenant_id'] ?? '');
$tab = $_GET['tab'] ?? 'portfolio';
$prop_report = null;

if ($selected_prop > 0) {
    $prop_info = db_one("SELECT * FROM properties WHERE id = ?", 'i', [$selected_prop]);
    if ($prop_info) {
        $current_tenant = null;
        if ($prop_info['is_occupied'] === 'occupied') {
            $current_tenant = db_one("SELECT first_name, surname FROM users WHERE id_number = ?", 's', [$prop_info['tenant_id']]);
        }

        $total_revenue = (float) db_value(
            "SELECT COALESCE(SUM(p.amount_paid), 0) FROM payments p
             JOIN receipts r ON p.receipt_id = r.id
             WHERE p.property_id = ? AND r.received_by IS NOT NULL",
            'i',
            [$selected_prop]
        );

        $history = db_all(
            "SELECT l.start_date, l.end_date, l.move_out_date, l.monthly_rent,
                    CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
                    (SELECT COALESCE(SUM(p2.amount_paid), 0)
                     FROM payments p2
                     JOIN receipts r2 ON p2.receipt_id = r2.id
                     WHERE p2.property_id = l.property_id AND p2.lease_id = l.id AND r2.received_by IS NOT NULL) AS total_paid
             FROM leases l
             JOIN users u ON l.tenant_id = u.id_number
             WHERE l.property_id = ?
             ORDER BY l.start_date DESC",
            'i',
            [$selected_prop]
        );

        $prop_report = [
            'info' => $prop_info,
            'current_tenant' => $current_tenant,
            'revenue' => $total_revenue,
            'history' => $history
        ];
    }
}

$tenant_report = null;
if ($selected_tenant !== '') {
    $t_info = db_one("SELECT * FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$selected_tenant]);
    if ($t_info) {
        $current_tenancy = db_one(
            "SELECT p.property_name, p.unit_name
             FROM leases l
             JOIN properties p ON l.property_id = p.id
             WHERE l.tenant_id = ? AND l.status = 'Active'",
            's',
            [$selected_tenant]
        );

        $payments = db_all(
            "SELECT r.payment_date, r.payment_method, r.reference_code, p.amount_paid, p.payment_due_date, pr.property_name
             FROM payments p
             JOIN receipts r ON p.receipt_id = r.id
             JOIN properties pr ON p.property_id = pr.id
             WHERE p.tenant_id = ? AND r.received_by IS NOT NULL
             ORDER BY r.payment_date DESC",
            's',
            [$selected_tenant]
        );

        $deposit = db_one("SELECT amount_due, amount_paid, status, deductions, refund_amount FROM deposits WHERE tenant_id = ? ORDER BY id DESC LIMIT 1", 's', [$selected_tenant]);

        $tenant_report = [
            'info' => $t_info,
            'current_tenancy' => $current_tenancy,
            'payments' => $payments,
            'deposit' => $deposit
        ];
    }
}

$portfolioTotals = db_one(
    "SELECT COALESCE(SUM(p.amount_paid), 0) AS total_revenue,
            COALESCE(SUM(p.tax_amount), 0) AS total_tax
     FROM payments p
     JOIN receipts r ON p.receipt_id = r.id
     WHERE r.received_by IS NOT NULL"
);
$portfolio = [
    'total_revenue' => (float) ($portfolioTotals['total_revenue'] ?? 0),
    'total_tax' => (float) ($portfolioTotals['total_tax'] ?? 0),
    'occupancy_rate' => 0,
];

$prop_count = (int) db_value("SELECT COUNT(*) FROM properties", '');
$occ_count = (int) db_value("SELECT COUNT(*) FROM properties WHERE is_occupied = 'occupied'", '');
if ($prop_count > 0) {
    $portfolio['occupancy_rate'] = round(($occ_count / $prop_count) * 100, 1);
}

$vacant_units = db_all("SELECT property_name, unit_name FROM properties WHERE is_occupied = 'un-occupied'");
$occupied_units = db_all("SELECT p.property_name, p.unit_name, CONCAT(u.first_name, ' ', u.surname) as tenant 
                           FROM properties p JOIN users u ON p.tenant_id = u.id_number 
                           WHERE p.is_occupied = 'occupied'");

page_header('Reports & Analytics');
?>

<div class="container-fluid px-0">
    <ul class="nav nav-tabs mb-4" id="reportTabs">
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'portfolio' ? 'active' : ''; ?>"
                href="reports.php?tab=portfolio">Portfolio Summary</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'property' ? 'active' : ''; ?>"
                href="reports.php?tab=property">Property Insights</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'tenant' ? 'active' : ''; ?>" href="reports.php?tab=tenant">Tenant
                Insights</a>
        </li>
    </ul>

    <?php if ($tab === 'portfolio'): ?>
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card kpi-card p-4 text-center">
                    <div class="kpi-label">Lifetime Revenue</div>
                    <div class="kpi-value text-success"><?php echo money($portfolio['total_revenue']); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card kpi-card p-4 text-center">
                    <div class="kpi-label">Total Tax Collected</div>
                    <div class="kpi-value text-warning"><?php echo money($portfolio['total_tax']); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card kpi-card p-4 text-center">
                    <div class="kpi-label">Occupancy Rate</div>
                    <div class="kpi-value text-primary"><?php echo $portfolio['occupancy_rate']; ?>%</div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card table-card">
                    <div class="card-header">
                        <h5 class="mb-0 text-success"><i class="fas fa-check-circle me-2"></i>Occupied Units</h5>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Property</th>
                                    <th>Unit</th>
                                    <th>Current Tenant</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($occupied_units as $ou): ?>
                                    <tr>
                                        <td><?php echo h($ou['property_name']); ?></td>
                                        <td><?php echo h($ou['unit_name']); ?></td>
                                        <td><?php echo h($ou['tenant']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($prop_count === 0): ?>
                        <div class="text-center py-4 text-muted small">No units occupied.</div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card table-card">
                    <div class="card-header">
                        <h5 class="mb-0 text-danger"><i class="fas fa-door-open me-2"></i>Vacant Units</h5>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Property</th>
                                    <th>Unit</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($vacant_units as $vu): ?>
                                    <tr>
                                        <td><?php echo h($vu['property_name']); ?></td>
                                        <td><?php echo h($vu['unit_name']); ?></td>
                                        <td><span class="badge bg-secondary">Available</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($prop_count === 0): ?>
                        <div class="text-center py-4 text-muted small">No vacant units.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($tab === 'property'): ?>
        <div class="card table-card p-4 mb-4">
            <form method="GET" action="reports.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="property">
                <div class="col-md-6">
                    <label class="form-label fw-bold">Select Property to Analyze</label>
                    <select name="prop_id" class="form-select" onchange="this.form.submit()">
                        <option value="">-- Select Property --</option>
                        <?php foreach ($all_properties as $p): ?>
                            <option value="<?php echo $p['id']; ?>" <?php echo $selected_prop == $p['id'] ? 'selected' : ''; ?>>
                                <?php echo h($p['property_name'] . ' - ' . $p['unit_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <?php if ($prop_report): ?>
            <div
                class="alert <?php echo $prop_report['info']['is_occupied'] === 'occupied' ? 'alert-success' : 'alert-danger'; ?> rounded-4 p-4 mb-4 shadow-sm">
                <div class="d-flex align-items-center">
                    <div class="kpi-icon bg-white text-dark me-3" style="margin-bottom:0; width:50px; height:50px;">
                        <i
                            class="fas <?php echo $prop_report['info']['is_occupied'] === 'occupied' ? 'fa-user-check' : 'fa-door-open'; ?>"></i>
                    </div>
                    <div>
                        <h5 class="mb-0 fw-bold">
                            <?php if ($prop_report['info']['is_occupied'] === 'occupied'): ?>
                                Currently Occupied by:
                                <?php echo h($prop_report['current_tenant']['first_name'] . ' ' . $prop_report['current_tenant']['surname']); ?>
                            <?php else: ?>
                                Currently Vacant - Available for Rent
                            <?php endif; ?>
                        </h5>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-md-8">
                    <div class="card table-card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Tenancy History:
                                <?php echo h($prop_report['info']['property_name']); ?>
                            </h5>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Tenant</th>
                                        <th>Start Date</th>
                                        <th>End Date</th>
                                        <th>Rent</th>
                                        <th>Total Paid</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($prop_report['history'] as $h): ?>
                                        <tr>
                                            <td class="fw-bold"><?php echo h($h['tenant_name']); ?></td>
                                            <td><?php echo fmt_date($h['start_date']); ?></td>
                                            <td><?php echo $h['move_out_date'] ? fmt_date($h['move_out_date']) : '<span class="badge bg-success">Active</span>'; ?>
                                            </td>
                                            <td><?php echo money($h['monthly_rent']); ?></td>
                                            <td class="text-success fw-bold"><?php echo money($h['total_paid']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card kpi-card p-4">
                        <div class="kpi-label">Lifetime Revenue from Unit</div>
                        <div class="kpi-value text-success"><?php echo money($prop_report['revenue']); ?></div>
                        <div class="small text-muted mt-2">Total collected from all past and present tenants.</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    <?php elseif ($tab === 'tenant'): ?>
        <div class="card table-card p-4 mb-4">
            <form method="GET" action="reports.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="tenant">
                <div class="col-md-6">
                    <label class="form-label fw-bold">Select Tenant to Analyze</label>
                    <select name="tenant_id" class="form-select" onchange="this.form.submit()">
                        <option value="">-- Select Tenant --</option>
                        <?php foreach ($all_tenants as $t): ?>
                            <option value="<?php echo h($t['id_number']); ?>" <?php echo $selected_tenant == $t['id_number'] ? 'selected' : ''; ?>>
                                <?php echo h($t['first_name'] . ' ' . $t['surname']); ?> (<?php echo h($t['id_number']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <?php if ($tenant_report): ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card table-card p-4">
                        <h5 class="fw-bold mb-3"><i class="fas fa-user me-2"></i>Tenant Profile</h5>
                        <div class="mb-3">
                            <div class="small text-muted">Full Name</div>
                            <div class="fw-bold">
                                <?php echo h($tenant_report['info']['first_name'] . ' ' . $tenant_report['info']['surname']); ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="small text-muted">ID Number</div>
                            <div class="fw-bold"><?php echo h($tenant_report['info']['id_number']); ?></div>
                        </div>
                        <div class="mb-4">
                            <div class="small text-muted">Phone</div>
                            <div class="fw-bold"><?php echo h($tenant_report['info']['phone_no']); ?></div>
                        </div>

                        <div class="p-3 rounded-3 mb-4 <?php echo $tenant_report['current_tenancy'] ? 'bg-success-subtle text-success' : 'bg-light text-muted'; ?>"
                            style="border: 1px solid #dee2e6;">
                            <div class="small fw-bold text-uppercase" style="font-size: 0.7rem;">Current Status</div>
                            <?php if ($tenant_report['current_tenancy']): ?>
                                <div class="fw-bold"><i class="fas fa-home me-1"></i> Renting:
                                    <?php echo h($tenant_report['current_tenancy']['property_name'] . ' - ' . $tenant_report['current_tenancy']['unit_name']); ?>
                                </div>
                            <?php else: ?>
                                <div class="fw-bold"><i class="fas fa-door-open me-1"></i> No Active Tenancy</div>
                            <?php endif; ?>
                        </div>

                        <h6 class="fw-bold mb-2">Deposit Details</h6>
                        <?php if ($tenant_report['deposit']): ?>
                            <div class="d-flex justify-content-between small mb-1"><span>Paid:</span> <span
                                    class="fw-bold"><?php echo money($tenant_report['deposit']['amount_paid']); ?></span></div>
                            <div class="d-flex justify-content-between small"><span>Status:</span>
                                <span><?php echo status_badge($tenant_report['deposit']['status']); ?></span>
                            </div>
                        <?php else: ?>
                            <div class="small text-muted">No deposit recorded.</div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card table-card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-receipt me-2"></i>Payment History</h5>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Property</th>
                                        <th>Method</th>
                                        <th>Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tenant_report['payments'] as $p): ?>
                                        <tr>
                                            <td><?php echo fmt_date($p['payment_date']); ?></td>
                                            <td><?php echo h($p['property_name']); ?></td>
                                            <td><?php echo h($p['payment_method']); ?></td>
                                            <td class="fw-bold text-success"><?php echo money($p['amount_paid']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php page_footer(); ?>