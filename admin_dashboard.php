<?php
require_once __DIR__ . '/helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_maintenance'])) {
    csrf_verify();
    try {
        db_exec("UPDATE maintenance_requests SET admin_seen = 1 WHERE status = 'Open' AND admin_seen = 0");
        log_activity('maintenance_dismissed', 'Admin dismissed open maintenance alert');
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
$totalRent = 0.0;
$monthlyRent = 0.0;
$totalTaxes = 0.0;
$monthlyTaxes = 0.0;

$properties = [];
$recentPayments = [];
$dashboardErrors = [];

$pendingCount = 0;
$pendingDepositReqCount = 0;
$pendingMoveOutNoticeCount = 0;
$withdrawnNoticeAlertCount = 0;
$pendingRefundsCount = 0;
$oldestRefundRow = null;
$openMaintCount = 0;
$openMaintRow = null;

try {
    $alerts = db_one(
        "SELECT
            (SELECT COUNT(*) FROM receipts WHERE received_by IS NULL AND status = 'Pending') AS pending_payments,
            (SELECT COUNT(*) FROM deposit_payment_requests WHERE status = 'Pending') AS pending_deposit_reqs,
            (SELECT COUNT(*) FROM move_out_notices WHERE status = 'Pending') AS pending_move_out,
            (SELECT COUNT(*) FROM move_out_notices WHERE status = 'Withdrawn' AND admin_seen = 0) AS withdrawn_move_out,
            (SELECT COUNT(*) FROM deposits WHERE status = 'Awaiting Refund') AS pending_refunds,
            (SELECT id FROM deposits WHERE status = 'Awaiting Refund' ORDER BY created_at ASC LIMIT 1) AS oldest_refund_id,
            (SELECT COUNT(*) FROM maintenance_requests WHERE status = 'Open' AND admin_seen = 0) AS open_maint,
            (SELECT id FROM maintenance_requests WHERE status = 'Open' AND admin_seen = 0 ORDER BY created_at ASC LIMIT 1) AS oldest_maint_id"
    );

    if ($alerts !== null) {
        $pendingCount = (int) $alerts['pending_payments'];
        $pendingDepositReqCount = (int) $alerts['pending_deposit_reqs'];
        $pendingMoveOutNoticeCount = (int) $alerts['pending_move_out'];
        $withdrawnNoticeAlertCount = (int) $alerts['withdrawn_move_out'];
        $pendingRefundsCount = (int) $alerts['pending_refunds'];
        $oldestRefundRow = $alerts['oldest_refund_id'] ? ['id' => $alerts['oldest_refund_id']] : null;
        $openMaintCount = (int) $alerts['open_maint'];
        $openMaintRow = $alerts['oldest_maint_id'] ? ['id' => $alerts['oldest_maint_id']] : null;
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
} catch (Throwable $e) {
    $dashboardErrors[] = 'Property statistics could not be loaded.';
}

try {
    $properties = db_all(
        "SELECT p.id, p.property_name, p.unit_name, p.is_occupied,
                CONCAT(u.first_name, ' ', u.surname) AS tenant_name
         FROM properties p
         LEFT JOIN users u ON p.tenant_id = u.id_number
         ORDER BY (p.is_occupied = 'occupied') DESC, p.id
         LIMIT 5"
    );
} catch (Throwable $e) {
    $dashboardErrors[] = 'Property list could not be loaded.';
}

try {
    $totals = db_one(
        "SELECT
            COALESCE(SUM(p.amount_paid), 0) AS total_rent,
            COALESCE(SUM(p.tax_amount), 0) AS total_taxes,
            COALESCE(SUM(CASE WHEN MONTH(p.payment_date) = MONTH(CURRENT_DATE()) AND YEAR(p.payment_date) = YEAR(CURRENT_DATE()) THEN p.amount_paid ELSE 0 END), 0) AS monthly_rent,
            COALESCE(SUM(CASE WHEN MONTH(p.payment_date) = MONTH(CURRENT_DATE()) AND YEAR(p.payment_date) = YEAR(CURRENT_DATE()) THEN p.tax_amount ELSE 0 END), 0) AS monthly_taxes
         FROM payments p
         JOIN receipts r ON p.receipt_id = r.id
         WHERE r.received_by IS NOT NULL"
    );

    if ($totals !== null) {
        $totalRent = (float) $totals['total_rent'];
        $totalTaxes = (float) $totals['total_taxes'];
        $monthlyRent = (float) $totals['monthly_rent'];
        $monthlyTaxes = (float) $totals['monthly_taxes'];
    }
} catch (Throwable $e) {
    $dashboardErrors[] = 'Financial totals could not be loaded.';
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
         LIMIT 5"
    );
} catch (Throwable $e) {
    $dashboardErrors[] = 'Recent payments could not be loaded.';
}

page_header('Admin Dashboard');
?>

<div class="container-fluid px-0">

    <?php if ($pendingCount > 0): ?>
        <div class="alert alert-warning rounded-4 shadow-sm border-0 p-3 mb-4 d-flex justify-content-between align-items-center"
            role="alert">
            <div>
                <i class="fas fa-clock me-2"></i>
                <strong>Attention:</strong> There are <strong><?php echo $pendingCount; ?></strong> payment request(s)
                awaiting your approval.
            </div>
            <a href="payments.php" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold">Review Now</a>
        </div>
    <?php endif; ?>

    <?php if ($pendingDepositReqCount > 0): ?>
        <div class="alert alert-info rounded-4 shadow-sm border-0 p-3 mb-4 d-flex justify-content-between align-items-center"
            role="alert">
            <div>
                <i class="fas fa-vault me-2"></i>
                <strong>Attention:</strong> There are <strong><?php echo $pendingDepositReqCount; ?></strong> deposit
                payment
                request(s) awaiting your approval.
            </div>
            <a href="deposits.php" class="btn btn-info btn-sm rounded-pill px-3 fw-bold text-white">Review Now</a>
        </div>
    <?php endif; ?>

    <?php if ($pendingMoveOutNoticeCount > 0): ?>
        <div class="alert alert-warning rounded-4 shadow-sm border-0 p-3 mb-4 d-flex justify-content-between align-items-center"
            role="alert">
            <div>
                <i class="fas fa-door-open me-2"></i>
                <strong>Attention:</strong> There are <strong><?php echo $pendingMoveOutNoticeCount; ?></strong> pending
                move-out notice(s) awaiting review.
            </div>
            <a href="move_out.php#move-out-notices" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold">Review Now</a>
        </div>
    <?php endif; ?>

    <?php if ($withdrawnNoticeAlertCount > 0): ?>
        <div class="alert alert-secondary rounded-4 shadow-sm border-0 p-3 mb-4 d-flex justify-content-between align-items-center"
            role="alert">
            <div>
                <i class="fas fa-undo me-2"></i>
                <strong>Notice Withdrawn:</strong> <strong><?php echo $withdrawnNoticeAlertCount; ?></strong> move-out
                notice withdrawal(s) occurred.
            </div>
            <a href="move_out.php#move-out-notices" class="btn btn-secondary btn-sm rounded-pill px-3 fw-bold">View
                Notices</a>
        </div>
    <?php endif; ?>

    <?php if ($pendingRefundsCount > 0): ?>
        <div class="alert alert-info rounded-4 shadow-sm border-0 p-3 mb-4 d-flex justify-content-between align-items-center"
            role="alert">
            <div>
                <i class="fas fa-hand-holding-usd me-2"></i>
                <strong>Reminder:</strong> There are <strong><?php echo $pendingRefundsCount; ?></strong> deposit(s)
                awaiting refund for moved-out tenants.
            </div>
            <a href="deposits.php<?php echo $oldestRefundRow ? '?highlight=' . (int) $oldestRefundRow['id'] : ''; ?>"
                class="btn btn-info btn-sm rounded-pill px-3 fw-bold text-white">Review Now</a>
        </div>
    <?php endif; ?>

    <?php if ($openMaintCount > 0): ?>
        <div class="alert alert-danger rounded-4 shadow-sm border-0 p-3 mb-4 d-flex justify-content-between align-items-center"
            role="alert">
            <div>
                <i class="fas fa-tools me-2"></i>
                <strong>Attention:</strong> There are <strong><?php echo $openMaintCount; ?></strong> open maintenance
                request(s) needing action.
            </div>
            <div class="d-flex gap-2">
                <a href="maintenance.php<?php echo $openMaintRow ? '?highlight=' . (int) $openMaintRow['id'] : ''; ?>"
                    class="btn btn-danger btn-sm rounded-pill px-3 fw-bold">Review Now</a>
                <form method="POST" action="admin_dashboard.php" class="m-0">
                    <?php echo csrf_field(); ?>
                    <button type="submit" name="dismiss_maintenance"
                        class="btn btn-outline-danger btn-sm rounded-pill px-3">
                        Dismiss
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach (array_unique($dashboardErrors) as $message): ?>
        <div class="alert alert-warning alert-dismissible fade show rounded-4" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i> <?php echo h($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endforeach; ?>

    <div class="row g-4 mb-5">

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card kpi-card h-100 p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-primary text-white">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="kpi-label">Total Properties</div>
                    <div class="kpi-value"><?php echo number_format($totalProperties); ?></div>
                    <div class="kpi-split"
                        style="border-top: 1px solid #e2e8f0; margin-top: 1rem; padding-top: 1rem; display: flex; justify-content: space-between;">
                        <div class="kpi-split-item">
                            <span class="small-label"
                                style="display: block; font-size: 0.7rem; text-transform: uppercase; color: #94a3b8; font-weight: 600;">Occupied</span>
                            <span class="small-value"
                                style="font-size: 0.9rem; font-weight: 600; color: #334155;"><?php echo number_format($occupiedProperties); ?></span>
                        </div>
                        <div class="kpi-split-item text-end">
                            <span class="small-label"
                                style="display: block; font-size: 0.7rem; text-transform: uppercase; color: #94a3b8; font-weight: 600;">Vacant</span>
                            <span class="small-value"
                                style="font-size: 0.9rem; font-weight: 600; color: #334155;"><?php echo number_format($totalProperties - $occupiedProperties); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card kpi-card h-100 p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-success text-white">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="kpi-label">Rent Collected</div>
                    <div class="kpi-value"><?php echo money($totalRent); ?></div>
                    <div class="kpi-split"
                        style="border-top: 1px solid #e2e8f0; margin-top: 1rem; padding-top: 1rem; display: flex; justify-content: space-between;">
                        <div class="kpi-split-item">
                            <span class="small-label"
                                style="display: block; font-size: 0.7rem; text-transform: uppercase; color: #94a3b8; font-weight: 600;">This
                                Month</span>
                            <span class="small-value"
                                style="font-size: 0.9rem; font-weight: 600; color: #334155;"><?php echo money($monthlyRent); ?></span>
                        </div>
                        <div class="kpi-split-item text-end">
                            <span class="small-label"
                                style="display: block; font-size: 0.7rem; text-transform: uppercase; color: #94a3b8; font-weight: 600;">All
                                Time</span>
                            <span class="small-value"
                                style="font-size: 0.9rem; font-weight: 600; color: #334155;"><?php echo money($totalRent); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card kpi-card h-100 p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-warning text-dark">
                        <i class="fas fa-calculator"></i>
                    </div>
                    <div class="kpi-label">Taxes Collected</div>
                    <div class="kpi-value"><?php echo money($totalTaxes); ?></div>
                    <div class="kpi-split"
                        style="border-top: 1px solid #e2e8f0; margin-top: 1rem; padding-top: 1rem; display: flex; justify-content: space-between;">
                        <div class="kpi-split-item">
                            <span class="small-label"
                                style="display: block; font-size: 0.7rem; text-transform: uppercase; color: #94a3b8; font-weight: 600;">This
                                Month</span>
                            <span class="small-value"
                                style="font-size: 0.9rem; font-weight: 600; color: #334155;"><?php echo money($monthlyTaxes); ?></span>
                        </div>
                        <div class="kpi-split-item text-end">
                            <span class="small-label"
                                style="display: block; font-size: 0.7rem; text-transform: uppercase; color: #94a3b8; font-weight: 600;">All
                                Time</span>
                            <span class="small-value"
                                style="font-size: 0.9rem; font-weight: 600; color: #334155;"><?php echo money($totalTaxes); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <div class="card table-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-list-ul me-2 text-primary"></i>Property Status</h5>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-pill"><?php echo number_format($totalProperties); ?>
                            units</span>
                        <a href="properties.php" class="btn btn-sm btn-link text-decoration-none p-0">View All</a>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($properties)): ?>
                        <div
                            class="d-flex flex-column align-items-center justify-content-center text-center h-100 py-5 px-3">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                style="width:64px;height:64px;">
                                <i class="fas fa-building text-primary fa-lg"></i>
                            </div>
                            <h6 class="fw-bold mb-1">No Properties Found</h6>
                            <p class="text-muted small mb-3">Properties and unit occupancy statuses will appear here.</p>
                            <a href="properties.php" class="btn btn-sm btn-primary">Add Property</a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Unit</th>
                                        <th>Tenant</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($properties as $property):
                                        $val = strtolower(trim((string) ($property['is_occupied'] ?? '')));
                                        $isOccupied = in_array($val, ['occupied', '1', 'yes', 'true'], true);
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold"><?php echo h($property['property_name']); ?></div>
                                                <div class="small text-muted"><?php echo h($property['unit_name']); ?></div>
                                            </td>
                                            <td>
                                                <?php $name = trim((string) ($property['tenant_name'] ?? '')); ?>
                                                <?php echo $name !== '' ? h($name) : '<span class="text-muted italic">Vacant</span>'; ?>
                                            </td>
                                            <td>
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
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="card table-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-history me-2 text-primary"></i>Recent Approved Payments</h5>
                    <a href="payments.php" class="btn btn-sm btn-link text-decoration-none p-0">View All</a>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($recentPayments)): ?>
                        <div
                            class="d-flex flex-column align-items-center justify-content-center text-center h-100 py-5 px-3">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                style="width:64px;height:64px;">
                                <i class="fas fa-receipt text-primary fa-lg"></i>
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
                                        <th>Date & Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentPayments as $payment): ?>
                                        <tr class="align-middle">
                                            <td>
                                                <div class="fw-semibold text-truncate" style="max-width: 160px;">
                                                    <?php echo h($payment['tenant_name'] ?: 'Unknown'); ?>
                                                </div>
                                                <div class="small text-muted text-truncate" style="max-width: 160px;">
                                                    <?php echo h($payment['property_name'] . ' - ' . $payment['unit_name']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-success"><?php echo money($payment['amount_paid']); ?>
                                                </div>
                                                <?php echo status_badge($payment['payment_status']); ?>
                                            </td>
                                            <td class="small text-muted text-nowrap">
                                                <?php echo date('d M Y, H:i', strtotime($payment['created_at'])); ?>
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

<?php page_footer(); ?>