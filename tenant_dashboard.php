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

<div class="container-fluid px-0 dash-modern">

    <!-- Modern Hero Header -->
    <div class="sticky-page-header tenant-hero-header">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h4 class="mb-0 fw-bold" style="color: #0f172a;">
                    Hello, <?php echo h($property['first_name'] ?? 'Tenant'); ?>!
                </h4>
                <?php if ($property): ?>
                    <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 py-1 fw-semibold">
                        <i
                            class="fas fa-home me-1"></i><?php echo h($property['property_name'] . ' · ' . $property['unit_name']); ?>
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-muted small mb-0 mt-1">Manage your rent, receipts, and home requests in one place.</p>
        </div>
        <?php if ($property): ?>
            <button type="button" class="btn btn-primary rounded-pill px-4 fw-semibold" data-bs-toggle="modal"
                data-bs-target="#payRentModal">
                <i class="fas fa-credit-card me-2"></i>Pay Rent
            </button>
        <?php endif; ?>
    </div>

    <!-- Unified Notification Center (Admin-style pills) -->
    <?php
    $notifMap = [
        'payment_approved' => ['fa-check-circle', 'success', 'Payment Approved'],
        'payment_declined' => ['fa-times-circle', 'danger', 'Payment Declined'],
        'deposit_pending' => ['fa-hourglass-half', 'info', 'Deposit Pending'],
        'deposit_refunded' => ['fa-hand-holding-usd', 'info', 'Deposit Refunded'],
        'maintenance_update' => ['fa-tools', 'info', 'Repair Update'],
    ];
    $notifCount = count($notifications);
    $recentReceiptIds = array_map('intval', array_column($recentPayments, 'receipt_id'));
    ?>
    <div class="action-center-bar mb-4 <?php echo $notifCount > 0 ? 'has-items' : 'is-clear'; ?>">
        <div class="action-center-head">
            <span class="action-center-dot"></span>
            <span class="fw-semibold">
                <?php echo $notifCount > 0
                    ? $notifCount . ' new notification(s)'
                    : 'All caught up — no unread notifications'; ?>
            </span>
        </div>
        <?php if ($notifCount > 0): ?>
            <div class="action-center-pills">
                <?php foreach ($notifications as $n):
                    [$icon, $tone, $label] = $notifMap[$n['type']] ?? ['fa-bell', 'secondary', 'Notice'];
                    $viewHref = $n['link'] ?? '';
                    if ($viewHref !== '' && in_array($n['type'], ['payment_approved', 'payment_declined'], true)) {
                        $rid = preg_match('/id=(\d+)/', (string) $viewHref, $m) ? (int) $m[1] : 0;
                        if ($rid > 0 && in_array($rid, $recentReceiptIds, true)) {
                            $viewHref = 'tenant_dashboard.php?highlight=pay-' . $rid . '#recent-payments-section';
                        } elseif ($rid > 0) {
                            $viewHref = 'tenant_payments.php?highlight=pay-' . $rid;
                        } else {
                            $viewHref = 'tenant_dashboard.php#recent-payments-section';
                        }
                    }
                    ?>
                    <div class="action-pill-wrap">
                        <a href="<?php echo h($viewHref !== '' ? $viewHref : '#'); ?>"
                            class="action-pill tone-<?php echo h($tone); ?>" data-bs-toggle="tooltip"
                            title="<?php echo h($n['message'] . ' (' . date('d M, H:i', strtotime($n['created_at'])) . ')'); ?>">
                            <i class="fas <?php echo h($icon); ?>"></i>
                            <span><?php echo h($label); ?></span>
                            <?php if ($viewHref !== ''): ?>
                                <i class="fas fa-arrow-right action-pill-arrow"></i>
                            <?php endif; ?>
                        </a>
                        <form method="POST" action="tenant_dashboard.php" class="m-0 d-inline">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="notification_id" value="<?php echo (int) $n['id']; ?>">
                            <button type="submit" name="dismiss_notification" class="action-dismiss-btn"
                                data-bs-toggle="tooltip" title="Dismiss" aria-label="Dismiss notification">
                                <i class="fas fa-times"></i>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$property): ?>
        <div class="bento-panel text-center py-5">
            <i class="fas fa-building-circle-exclamation fa-3x text-muted mb-3 d-block"></i>
            <h5 class="fw-bold">No Active Lease Found</h5>
            <p class="text-muted small mb-3">Once an admin assigns you to a unit, your lease and payment details will appear
                here.</p>
            <a href="profile.php" class="btn btn-primary rounded-pill px-4">Update My Profile</a>
        </div>
    <?php else:
        $owed = (float) $arrears['owed'];
        $monthlyRent = (float) $property['monthly_rent'];
        $todayDt = new DateTime($today);
        $dueDt = new DateTime($arrears['next_due']);
        $daysUntil = (int) $todayDt->diff($dueDt)->format('%r%a');
        $monthsUnpaid = $monthlyRent > 0 ? (int) ceil($owed / $monthlyRent) : 0;

        $balanceTone = $owed > 0.004 ? 'danger' : ($owed < -0.004 ? 'success' : 'primary');
        $balanceLabel = $owed > 0.004 ? 'Overdue' : ($owed < -0.004 ? 'In Credit' : 'Up to Date');
        $balanceProgress = $owed > 0.004 && $monthlyRent > 0 ? min(100, round(($owed / $monthlyRent) * 100)) : 100;
        $suggestedPay = $owed > 0.004 ? $owed : (float) $arrears['current_rent'];
        ?>

        <!-- Urgent Rent Alert / Reminder -->
        <?php if ($owed > 0.004): ?>
            <div class="action-center-bar has-items mb-4"
                style="background: linear-gradient(90deg, #fef2f2 0%, #fff 55%); border-color: #fecaca;">
                <div class="action-center-head">
                    <span class="action-center-dot"
                        style="background:#ef4444; box-shadow:0 0 0 4px rgba(239,68,68,.18);"></span>
                    <div>
                        <strong class="text-danger">Rent Overdue:</strong>
                        You have an outstanding balance of <strong class="tabular-nums"><?php echo money($owed); ?></strong>.
                        Please clear it promptly to avoid lease issues.
                    </div>
                </div>
                <button type="button" class="btn btn-danger btn-sm rounded-pill px-3 fw-bold" data-bs-toggle="modal"
                    data-bs-target="#payRentModal">Pay Now</button>
            </div>
        <?php elseif ($daysUntil >= 0 && $daysUntil <= 3): ?>
            <div class="action-center-bar has-items mb-4">
                <div class="action-center-head">
                    <span class="action-center-dot"></span>
                    <div>
                        <strong>Rent Reminder:</strong>
                        Next rent of <strong class="tabular-nums"><?php echo money($arrears['current_rent']); ?></strong> is due
                        <strong><?php echo $daysUntil === 0 ? 'today' : 'in ' . $daysUntil . ' day(s)'; ?></strong>
                        (<?php echo fmt_date($arrears['next_due']); ?>).
                    </div>
                </div>
                <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold" data-bs-toggle="modal"
                    data-bs-target="#payRentModal">Pay Now</button>
            </div>
        <?php endif; ?>

        <!-- Modern Bento KPI Grid -->
        <div class="row g-3 g-xl-4 mb-4">

            <!-- KPI 1: Balance -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top">
                        <span class="bento-kpi-title">Current Balance</span>
                        <span class="bento-kpi-icon tone-<?php echo $balanceTone; ?>"><i class="fas fa-wallet"></i></span>
                    </div>
                    <div class="bento-kpi-hero">
                        <span
                            class="bento-kpi-value tabular-nums <?php echo $owed > 0.004 ? 'text-danger' : ($owed < -0.004 ? 'text-success' : ''); ?>">
                            <?php echo $owed < -0.004 ? money(abs($owed)) : money($owed); ?>
                        </span>
                        <span class="trend-pill tone-<?php echo $balanceTone; ?>"><?php echo $balanceLabel; ?></span>
                    </div>
                    <div class="bento-progress mt-3">
                        <div class="bento-progress-fill bg-<?php echo $owed > 0.004 ? 'danger' : 'success'; ?>"
                            style="width: <?php echo $balanceProgress; ?>%;"></div>
                    </div>
                    <div class="bento-kpi-foot">
                        <span>Monthly Rent: <strong><?php echo money($monthlyRent); ?></strong></span>
                        <?php if ($monthsUnpaid > 1): ?>
                            <span class="text-danger fw-semibold"><?php echo $monthsUnpaid; ?> mos unpaid</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- KPI 2: Next Payment Due -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top">
                        <span class="bento-kpi-title">Next Payment Due</span>
                        <span class="bento-kpi-icon tone-warning"><i class="fas fa-calendar-check"></i></span>
                    </div>
                    <div class="bento-kpi-hero">
                        <span class="bento-kpi-value tabular-nums"><?php echo fmt_date($arrears['next_due']); ?></span>
                        <?php if ($daysUntil < 0): ?>
                            <span class="trend-pill tone-danger"><?php echo abs($daysUntil); ?>d late</span>
                        <?php elseif ($daysUntil === 0): ?>
                            <span class="trend-pill tone-danger">Today</span>
                        <?php else: ?>
                            <span class="trend-pill tone-primary">In <?php echo $daysUntil; ?>d</span>
                        <?php endif; ?>
                    </div>
                    <div class="bento-progress mt-3">
                        <div class="bento-progress-fill bg-warning"
                            style="width: <?php echo $daysUntil <= 0 ? 100 : max(10, min(100, 100 - ($daysUntil * 3))); ?>%;">
                        </div>
                    </div>
                    <div class="bento-kpi-foot">
                        <span>Cycle Rent: <strong><?php echo money($arrears['current_rent']); ?></strong></span>
                        <span>Balance: <strong><?php echo money($arrears['current_balance']); ?></strong></span>
                    </div>
                </div>
            </div>

            <!-- KPI 3: Lease Term -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top">
                        <span class="bento-kpi-title">Lease Ends</span>
                        <span class="bento-kpi-icon tone-primary"><i class="fas fa-file-contract"></i></span>
                    </div>
                    <div class="bento-kpi-hero">
                        <span class="bento-kpi-value tabular-nums">
                            <?php echo $property['end_date'] ? fmt_date($property['end_date']) : 'Open-ended'; ?>
                        </span>
                        <span class="trend-pill tone-success">Active</span>
                    </div>
                    <div class="bento-progress mt-3">
                        <div class="bento-progress-fill bg-primary" style="width: 100%;"></div>
                    </div>
                    <div class="bento-kpi-foot">
                        <span>Move-in: <strong><?php echo fmt_date($property['move_in_date']); ?></strong></span>
                        <span>Deposit: <strong><?php echo money($property['deposit']); ?></strong></span>
                    </div>
                </div>
            </div>

            <!-- KPI 4: Quick Actions -->
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="bento-kpi h-100">
                    <div class="bento-kpi-top mb-2">
                        <span class="bento-kpi-title">Quick Actions</span>
                        <span class="bento-kpi-icon tone-slate"><i class="fas fa-bolt"></i></span>
                    </div>
                    <div class="quick-action-grid">
                        <button type="button" class="quick-action-tile border-0 text-start" data-bs-toggle="modal"
                            data-bs-target="#payRentModal">
                            <i class="fas fa-credit-card text-success"></i>
                            <span>Pay Rent</span>
                        </button>
                        <a href="tenant_payments.php" class="quick-action-tile">
                            <i class="fas fa-receipt text-primary"></i>
                            <span>Receipts</span>
                        </a>
                        <a href="tenant_maintenance.php" class="quick-action-tile">
                            <i class="fas fa-tools text-warning"></i>
                            <span>Repairs<?php echo $maintCount > 0 ? ' (' . $maintCount . ')' : ''; ?></span>
                        </a>
                        <a href="tenant_deposit.php" class="quick-action-tile">
                            <i class="fas fa-vault text-info"></i>
                            <span>Deposit</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Split Bento Panels -->
        <div class="row g-3 g-xl-4">
            <div class="col-lg-5">
                <div class="bento-panel h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="bento-panel-head">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-home me-2 text-primary"></i>My Home Details</h6>
                            <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3">Active Lease</span>
                        </div>
                        <div class="tenant-info-list">
                            <div class="tenant-info-row">
                                <span class="text-muted">Property / Unit</span>
                                <span
                                    class="fw-semibold text-dark"><?php echo h($property['property_name'] . ' - ' . $property['unit_name']); ?></span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Monthly Rent</span>
                                <span
                                    class="fw-semibold text-dark tabular-nums"><?php echo money($property['monthly_rent']); ?></span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Security Deposit</span>
                                <span
                                    class="fw-semibold text-dark tabular-nums"><?php echo money($property['deposit']); ?></span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Move-in Date</span>
                                <span
                                    class="fw-semibold text-dark tabular-nums"><?php echo fmt_date($property['move_in_date']); ?></span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Active Repairs</span>
                                <span class="fw-semibold">
                                    <?php if ($maintCount > 0): ?>
                                        <span class="badge bg-danger rounded-pill"><?php echo $maintCount; ?> Open</span>
                                    <?php else: ?>
                                        <span class="text-muted">None</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex gap-2 mt-4">
                        <button class="btn btn-primary rounded-pill flex-grow-1 fw-semibold" data-bs-toggle="modal"
                            data-bs-target="#payRentModal">
                            <i class="fas fa-credit-card me-2"></i>Submit Payment
                        </button>
                        <a href="tenant_maintenance.php" class="btn btn-outline-secondary rounded-pill px-3">
                            <i class="fas fa-tools"></i>
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-lg-7" id="recent-payments-section">
                <div class="bento-panel p-0 overflow-hidden h-100">
                    <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0">
                        <h6 class="mb-0 fw-bold"><i class="fas fa-receipt me-2 text-primary"></i>Recent Payments</h6>
                        <a href="tenant_payments.php" class="btn btn-link btn-sm text-decoration-none p-0">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-4">Date &amp; Time</th>
                                        <th>Amount</th>
                                        <th class="text-end pe-4">Status / Receipt</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentPayments)): ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-5 text-muted small">No payments recorded yet.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($recentPayments as $p): ?>
                                            <tr id="recent-payment-row-<?php echo (int) $p['receipt_id']; ?>"
                                                class="align-middle <?php echo $highlightId === 'pay-' . $p['receipt_id'] ? 'table-highlight-row' : ''; ?>">
                                                <td class="ps-4 text-muted small tabular-nums">
                                                    <?php echo date('d M Y, H:i', strtotime($p['created_at'])); ?>
                                                </td>
                                                <td class="fw-bold tabular-nums">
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

        <!-- Payment Modal -->
        <div class="modal fade" id="payRentModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 rounded-4 shadow">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold"><i class="fas fa-credit-card me-2 text-primary"></i>Payment Request
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST" action="tenant_dashboard.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="property_id" value="<?php echo (int) $property['id']; ?>">
                        <div class="modal-body">
                            <div class="alert alert-info small rounded-4 border-0 mb-3">
                                <i class="fas fa-info-circle me-2"></i> Your payment will be reviewed by the admin before
                                being recorded.
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Amount to Pay (Kshs)</label>
                                <input type="number" name="payment_amount" class="form-control form-control-lg tabular-nums"
                                    step="0.01" min="0.01" required
                                    value="<?php echo $suggestedPay > 0 ? h(number_format($suggestedPay, 2, '.', '')) : ''; ?>"
                                    placeholder="0.00">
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
                            <div class="mb-2">
                                <label class="form-label fw-semibold">Remarks (Optional)</label>
                                <textarea name="remarks" class="form-control" rows="2"
                                    placeholder="Note for the landlord..."></textarea>
                            </div>
                            <input type="hidden" name="tax_rate" value="<?php echo h(DEFAULT_TAX_RATE); ?>">
                        </div>
                        <div class="modal-footer border-0 pt-0">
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

<?php
$scrollTargetId = '';
if ($highlightId !== '' && strpos($highlightId, 'pay-') === 0) {
    $scrollTargetId = 'recent-payment-row-' . (int) substr($highlightId, 4);
}

$pageJs = "var pmSel = document.getElementById('paymentMethodSelect'); if (pmSel) { pmSel.addEventListener('change', function () { document.getElementById('referenceCodeWrap').style.display = this.value === 'Cash' ? 'none' : ''; }); }";
if ($scrollTargetId !== '') {
    $pageJs .= " var hl = document.getElementById('" . $scrollTargetId . "'); if (hl) { hl.scrollIntoView({behavior: 'smooth', block: 'center'}); }";
}

page_footer($pageJs);
?>