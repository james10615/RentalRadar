<?php
require_once 'helpers.php';
require_tenant();

$me = current_user_id();
$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['make_payment'])) {
    csrf_verify();
    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $amount = (float) ($_POST['payment_amount'] ?? 0);
    $taxRate = (float) ($_POST['tax_rate'] ?? DEFAULT_TAX_RATE);
    $method = (string) ($_POST['payment_method'] ?? 'Cash');
    $reference = (string) ($_POST['reference_code'] ?? '');
    $paymentDate = trim((string) ($_POST['payment_date'] ?? ''));
    $remarks = trim((string) ($_POST['remarks'] ?? ''));
    $remarks = $remarks === '' ? null : substr($remarks, 0, 255);

    if ($paymentDate === '') {
        $paymentDate = $today;
    }

    try {
        if ($propertyId <= 0) {
            throw new UserError('Property not found.');
        }
        if ($amount <= 0) {
            throw new UserError('Amount must be above 0.');
        }

        $result = db_transaction(function () use ($propertyId, $amount, $taxRate, $method, $reference, $paymentDate, $remarks) {
            return record_payment($propertyId, $amount, $taxRate, $method, $reference, $paymentDate, $remarks);
        });

        log_activity('tenant_payment_request', "Tenant $me requested payment of " . number_format($amount, 2));
        flash('success', 'Payment request submitted! Please wait for the admin to verify your payment.');
    } catch (Throwable $e) {
        flash_exception($e, 'Payment failed: ');
    }
    redirect('tenant_dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_notification'])) {
    csrf_verify();
    $nid = (int) ($_POST['notification_id'] ?? 0);
    db_exec("UPDATE tenant_notifications SET is_read = 1 WHERE id = ? AND tenant_id = ?", 'is', [$nid, $me]);
    redirect('tenant_dashboard.php');
}

$property = db_one(
    "SELECT p.id, p.property_name, p.unit_name, p.rent, p.deposit, p.rent_due_date, p.move_in_date,
            l.id AS lease_id, l.start_date, l.end_date, l.monthly_rent, l.status,
            u.first_name, u.surname
     FROM properties p
     JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
     JOIN users u ON u.id_number = p.tenant_id
     WHERE u.id_number = ?",
    's',
    [$me]
);

$maintCount = (int) db_value(
    "SELECT COUNT(*) FROM maintenance_requests WHERE tenant_id = ? AND status IN ('Open', 'In Progress')",
    's',
    [$me]
);

$notifications = db_all(
    "SELECT id, type, message, link, created_at FROM tenant_notifications
     WHERE tenant_id = ? AND is_read = 0 ORDER BY created_at DESC",
    's',
    [$me]
);

$newPaymentIds = [];
foreach ($notifications as $n) {
    if ($n['type'] === 'payment_approved' && preg_match('/id=(\d+)/', (string) $n['link'], $m)) {
        $newPaymentIds[] = (int) $m[1];
    }
}

if ($property) {
    $arrears = compute_arrears([
        'rent_due_date' => $property['rent_due_date'],
        'move_in_date' => $property['move_in_date'],
        'lease_id' => $property['lease_id'],
        'base_rent' => $property['monthly_rent'],
    ], $today);

    $recentPayments = db_all(
        "SELECT p.amount_paid, p.payment_status, r.created_at, r.id AS receipt_id, r.received_by,
                r.status AS receipt_status, r.remarks AS receipt_remarks
         FROM payments p
         JOIN receipts r ON p.receipt_id = r.id
         WHERE p.lease_id = ?
         ORDER BY r.created_at DESC LIMIT 4",
        'i',
        [$property['lease_id']]
    );
} else {
    $recentPayments = [];
    $arrears = null;
}

page_header('');
$highlightId = clean($_GET['highlight'] ?? '');
?>

<div class="container-fluid px-0">

    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Hello,
                <?php echo h($property['first_name'] ?? 'Tenant'); ?>! 👋
            </h4>
            <p class="text-muted small mb-0">Welcome back to your rental portal.</p>
        </div>
    </div>

    <?php
    $notifIcons = [
        'payment_approved' => ['fa-check-circle', 'success'],
        'payment_declined' => ['fa-times-circle', 'danger'],
        'deposit_pending' => ['fa-hourglass-half', 'info'],
        'deposit_refunded' => ['fa-hand-holding-usd', 'info'],
        'maintenance_update' => ['fa-tools', 'info'],
    ];
    foreach ($notifications as $n):
        [$icon, $color] = $notifIcons[$n['type']] ?? ['fa-bell', 'secondary'];
        ?>
        <div class="alert alert-<?php echo $color; ?> rounded-4 shadow-sm border-0 p-3 mb-3 d-flex align-items-center"
            role="alert">
            <i class="fas <?php echo $icon; ?> fa-lg me-3"></i>
            <div class="flex-grow-1">
                <?php echo h($n['message']); ?>
                <div class="small text-muted">
                    <?php echo date('d M Y, H:i', strtotime($n['created_at'])); ?>
                </div>
            </div>
            <?php if (!empty($n['link'])):
                $viewHref = $n['link'];
                if (in_array($n['type'], ['payment_approved', 'payment_declined'], true)) {
                    $rid = 0;
                    if (preg_match('/id=(\d+)/', (string) $n['link'], $m)) {
                        $rid = (int) $m[1];
                    }
                    $inRecent = $rid > 0 && in_array($rid, array_map('intval', array_column($recentPayments, 'receipt_id')), true);
                    if ($inRecent) {
                        $viewHref = 'tenant_dashboard.php?highlight=pay-' . $rid . '#recent-payments-section';
                    } elseif ($rid > 0) {
                        $viewHref = 'tenant_payments.php?highlight=pay-' . $rid;
                    } else {
                        $viewHref = 'tenant_dashboard.php#recent-payments-section';
                    }
                }
                ?>
                <a href="<?php echo h($viewHref); ?>"
                    class="btn btn-sm btn-outline-<?php echo $color; ?> rounded-pill px-3 me-2">View</a>
            <?php endif; ?>
            <form method="POST" action="tenant_dashboard.php" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="notification_id" value="<?php echo (int) $n['id']; ?>">
                <button type="submit" name="dismiss_notification" class="btn-close" aria-label="Dismiss"></button>
            </form>
        </div>
    <?php endforeach; ?>

    <?php if (!$property): ?>
        <div class="card detail-card text-center py-5">
            <div class="card-body">
                <i class="fas fa-building-circle-exclamation fa-3x text-muted mb-3 d-block"></i>
                <h5 class="fw-bold">No Active Lease Found</h5>
                <a href="profile.php" class="btn btn-primary rounded-pill px-4">Update My Profile</a>
            </div>
        </div>
    <?php else: ?>

        <div class="row mb-4">
            <div class="col-12">
                <?php if ($arrears['owed'] > 0.004): ?>
                    <div class="alert alert-danger rounded-4 shadow-sm border-0 p-4 mb-3 d-flex align-items-center"
                        role="alert">
                        <i class="fas fa-exclamation-triangle fa-2x me-3"></i>
                        <div>
                            <strong class="fs-5">URGENT: Rent Overdue!</strong><br>
                            Your account has an outstanding balance of <strong
                                class="fs-5"><?php echo money($arrears['owed']); ?></strong>.
                            Please clear this balance immediately to avoid lease termination or eviction proceedings.
                        </div>
                        <a href="#payRentModal" class="btn btn-danger btn-sm rounded-pill px-3 ms-auto fw-bold"
                            data-bs-toggle="modal" data-bs-target="#payRentModal">Pay Now</a>
                    </div>
                <?php endif; ?>

                <?php
                if ($arrears['owed'] <= 0.004):
                    $today_dt = new DateTime();
                    $due_dt = new DateTime($arrears['next_due']);
                    $diff = $today_dt->diff($due_dt);
                    $daysUntil = (int) $diff->format('%r%a');

                    if ($daysUntil >= 0 && $daysUntil <= 3): ?>
                        <div class="alert alert-warning rounded-4 shadow-sm border-0 p-4 mb-3 d-flex align-items-center"
                            role="alert">
                            <i class="fas fa-bell fa-2x me-3"></i>
                            <div>
                                <strong class="fs-5">Rent Reminder</strong><br>
                                Your next rent payment of <strong
                                    class="fs-5"><?php echo money($arrears['current_rent']); ?></strong> is due in <span
                                    class="badge bg-dark"><?php echo $daysUntil; ?> day(s)</span>
                                (<?php echo fmt_date($arrears['next_due']); ?>).
                            </div>
                            <a href="#payRentModal" class="btn btn-warning btn-sm rounded-pill px-3 ms-auto fw-bold"
                                data-bs-toggle="modal" data-bs-target="#payRentModal">Pay Now</a>
                        </div>
                    <?php endif;
                endif; ?>
            </div>
        </div>

        <div class="row g-4 mb-5">
            <div class="col-md-4">
                <div class="card tenant-kpi p-3 h-100">
                    <div class="card-body">
                        <div class="kpi-icon bg-primary text-white"><i class="fas fa-wallet"></i></div>
                        <div class="kpi-label">Current Balance</div>
                        <div
                            class="kpi-value <?php echo $arrears['owed'] > 0 ? 'text-danger' : ($arrears['owed'] < 0 ? 'text-success' : ''); ?>">
                            <?php echo ($arrears['owed'] < -0.004) ? 'Credit: ' . money(abs($arrears['owed'])) : money($arrears['owed']); ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card tenant-kpi p-3 h-100">
                    <div class="card-body">
                        <div class="kpi-icon bg-warning text-dark"><i class="fas fa-calendar-check"></i></div>
                        <div class="kpi-label">Next Payment Due</div>
                        <div class="kpi-value"><?php echo fmt_date($arrears['next_due']); ?></div>
                        <?php
                        $monthsUnpaid = $property['monthly_rent'] > 0
                            ? (int) ceil($arrears['owed'] / $property['monthly_rent'])
                            : 0;
                        ?>
                        <div class="small text-danger fw-bold mt-1" style="min-height:1.2em;">
                            <?php echo $monthsUnpaid > 1 ? $monthsUnpaid . ' months unpaid' : ''; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card tenant-kpi p-3 h-100">
                    <div class="card-body">
                        <div class="kpi-icon bg-info text-white"><i class="fas fa-file-contract"></i></div>
                        <div class="kpi-label">Lease Ends</div>
                        <div class="kpi-value">
                            <?php echo $property['end_date'] ? fmt_date($property['end_date']) : 'Open-ended'; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card detail-card h-100">
                    <div class="card-header"><span><i class="fas fa-home me-2 text-primary"></i>My Home Details</span></div>
                    <div class="card-body">
                        <div class="info-row">
                            <span class="info-label">Property / Unit</span>
                            <span
                                class="info-value"><?php echo h($property['property_name'] . ' - ' . $property['unit_name']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Monthly Rent</span>
                            <span class="info-value"><?php echo money($property['monthly_rent']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Move-in Date</span>
                            <span class="info-value"><?php echo fmt_date($property['move_in_date']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Lease Status</span>
                            <span class="info-value"><span class="status-pill bg-success text-white">Active</span></span>
                        </div>
                        <div class="mt-4 d-grid">
                            <button class="btn btn-primary rounded-pill py-2 fw-bold" data-bs-toggle="modal"
                                data-bs-target="#payRentModal">
                                <i class="fas fa-credit-card me-2"></i>Submit Payment Request
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6" id="recent-payments-section">
                <div class="card detail-card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-receipt me-2 text-primary"></i>Recent Payments</span>
                        <a href="tenant_payments.php" class="btn btn-link btn-sm text-decoration-none p-0">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4">Date & Time</th>
                                        <th>Amount</th>
                                        <th class="text-end pe-4">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentPayments)): ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted small">No payments recorded yet.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($recentPayments as $p): ?>
                                            <tr id="recent-payment-row-<?php echo (int) $p['receipt_id']; ?>"
                                                class="align-middle <?php echo $highlightId === 'pay-' . $p['receipt_id'] ? 'table-highlight-row' : ''; ?>">
                                                <td class="ps-4"><?php echo date('d M Y, H:i', strtotime($p['created_at'])); ?></td>
                                                <td class="fw-bold">
                                                    <?php echo money($p['amount_paid']); ?>
                                                    <?php if (in_array((int) $p['receipt_id'], $newPaymentIds, true)): ?>
                                                        <span class="badge bg-success rounded-pill ms-1">New</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end pe-4">
                                                    <?php if ($p['received_by']): ?>
                                                        <a href="receipt.php?id=<?php echo (int) $p['receipt_id']; ?>" target="_blank"
                                                            class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                                            <i class="fas fa-download me-1"></i> Receipt
                                                        </a>
                                                    <?php elseif (($p['receipt_status'] ?? '') === 'Declined'): ?>
                                                        <span class="badge bg-danger rounded-pill" data-bs-toggle="tooltip"
                                                            title="Reason: <?php echo h($p['receipt_remarks'] ?? ''); ?>">Declined</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning text-dark rounded-pill">Pending Approval</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-12">
                <div class="card detail-card border-start border-4 border-info">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="fw-bold mb-1"><i class="fas fa-tools me-2 text-info"></i>Maintenance Requests</h5>
                            <p class="text-muted small mb-0">Report issues to the landlord.</p>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <?php if ($maintCount > 0): ?>
                                <span class="badge bg-danger rounded-pill"><?php echo $maintCount; ?> Active</span>
                            <?php endif; ?>

                            <a href="tenant_maintenance.php" class="btn btn-outline-primary rounded-pill px-4">Request
                                Repair</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="payRentModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-0">
                        <h5 class="modal-title fw-bold"><i class="fas fa-credit-card me-2 text-primary"></i>Payment Request
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST" action="tenant_dashboard.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="property_id" value="<?php echo (int) $property['id']; ?>">
                        <div class="modal-body">
                            <div class="alert alert-info small rounded-4 mb-4">
                                <i class="fas fa-info-circle me-2"></i> Your payment will be reviewed by the admin before
                                being recorded.
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Amount to Pay (Kshs)</label>
                                <input type="number" name="payment_amount" class="form-control form-control-lg" step="0.01"
                                    min="0.01" required placeholder="0.00">
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Method</label>
                                    <select name="payment_method" class="form-select" id="paymentMethodSelect">
                                        <?php foreach (payment_methods() as $m): ?>
                                            <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Payment Date</label>
                                    <input type="date" name="payment_date" class="form-control"
                                        value="<?php echo h($today); ?>" max="<?php echo h($today); ?>" required>
                                </div>
                            </div>
                            <div class="mb-3" id="referenceCodeWrap" style="display:none;">
                                <label class="form-label fw-semibold">Transaction / Reference Code (Optional)</label>
                                <input type="text" name="reference_code" class="form-control"
                                    placeholder="M-PESA code or Bank Ref">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Remarks (Optional)</label>
                                <textarea name="remarks" class="form-control" rows="2"
                                    placeholder="Note for the landlord..."></textarea>
                            </div>
                            <input type="hidden" name="tax_rate" value="<?php echo h(DEFAULT_TAX_RATE); ?>">
                        </div>
                        <div class="modal-footer border-0">
                            <button type="button" class="btn btn-light rounded-pill px-4"
                                data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="make_payment"
                                class="btn btn-primary rounded-pill px-4 fw-bold">Submit for Approval</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>



<script>
    document.getElementById('paymentMethodSelect').addEventListener('change', function () {
        document.getElementById('referenceCodeWrap').style.display = this.value === 'Cash' ? 'none' : '';
    });
</script>

<?php
$scrollTargetId = '';
if ($highlightId !== '' && strpos($highlightId, 'pay-') === 0) {
    $scrollTargetId = 'recent-payment-row-' . (int) substr($highlightId, 4);
}

$pageJs = $scrollTargetId !== ''
    ? "var hl = document.getElementById('" . $scrollTargetId . "'); if (hl) { hl.scrollIntoView({behavior: 'smooth', block: 'center'}); }"
    : "";

page_footer($pageJs);
?>