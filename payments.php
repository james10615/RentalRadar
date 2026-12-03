<?php
require_once 'helpers.php';
require_admin();

$admin_id = current_user_id();

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (isset($_POST['approve_payment']) || isset($_POST['decline_payment']))
) {
    csrf_verify();

    $receiptId = (int) ($_POST['receipt_id'] ?? 0);
    $isApproval = isset($_POST['approve_payment']);
    $reason = substr(clean($_POST['decline_reason'] ?? ''), 0, 255);

    try {
        if ($receiptId <= 0) {
            throw new UserError('Invalid receipt.');
        }

        if (!$isApproval && $reason === '') {
            throw new UserError('A decline reason is required.');
        }

        $result = db_transaction(function () use ($receiptId, $isApproval, $reason, $admin_id) {
            $receipt = db_one(
                "SELECT id, tenant_id
                 FROM receipts
                 WHERE id = ? AND status = 'Pending' AND received_by IS NULL
                 FOR UPDATE",
                'i',
                [$receiptId]
            );

            if (!$receipt) {
                throw new UserError('This payment has already been processed or does not exist.');
            }

            if ($isApproval) {
                $paymentCount = (int) db_value(
                    "SELECT COUNT(*) FROM payments WHERE receipt_id = ?",
                    'i',
                    [$receiptId]
                );

                if ($paymentCount === 0) {
                    throw new UserError('This receipt has no payment records.');
                }

                db_exec(
                    "UPDATE receipts SET received_by = ? WHERE id = ?",
                    'si',
                    [$admin_id, $receiptId]
                );

                db_exec(
                    "UPDATE payments SET payment_status = 'Paid' WHERE receipt_id = ?",
                    'i',
                    [$receiptId]
                );

                $amount = (float) db_value(
                    "SELECT COALESCE(SUM(amount_paid), 0) FROM payments WHERE receipt_id = ?",
                    'i',
                    [$receiptId]
                );

                return [
                    'tenant_id' => $receipt['tenant_id'],
                    'amount' => $amount,
                ];
            }

            db_exec(
                "UPDATE receipts SET status = 'Declined', remarks = ? WHERE id = ?",
                'si',
                [$reason, $receiptId]
            );

            return ['tenant_id' => $receipt['tenant_id']];
        });

        if ($isApproval) {
            log_activity('payment_approved', "Receipt #$receiptId approved by admin $admin_id");

            notify_tenant(
                $result['tenant_id'],
                'payment_approved',
                'Your payment of ' . money($result['amount']) . ' was approved.',
                'receipt.php?id=' . $receiptId
            );

            flash('success', 'Payment approved. Receipt is now available for the tenant.');
        } else {
            log_activity('payment_declined', "Receipt #$receiptId declined. Reason: $reason");

            notify_tenant(
                $result['tenant_id'],
                'payment_declined',
                'Your payment was declined because: ' . $reason,
                'receipt.php?id=' . $receiptId
            );

            flash('warning', 'Payment declined. The tenant has been notified.');
        }
    } catch (Throwable $e) {
        flash_exception($e);
    }

    redirect('payments.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['make_payment'])) {
    csrf_verify();

    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $modalId = 'paymentModal' . $propertyId;
    $amount = (float) ($_POST['payment_amount'] ?? 0);
    $taxRate = (float) ($_POST['tax_rate'] ?? 0);
    $method = clean($_POST['payment_method'] ?? 'Cash');
    $reference = clean($_POST['reference_code'] ?? '');
    $reference = ($reference === '') ? null : $reference;
    $paymentDate = clean($_POST['payment_date'] ?? '');
    $remarks = clean($_POST['remarks'] ?? '');
    $remarks = ($remarks === '') ? null : substr($remarks, 0, 255);

    if ($paymentDate === '') {
        $paymentDate = date('Y-m-d');
    }


    try {
        if ($propertyId <= 0) {
            throw new UserError('Choose a property.');
        }

        if ($amount <= 0) {
            throw new UserError('Amount must be above 0.');
        }

        if (!validate_input($paymentDate, 'date') || $paymentDate > date('Y-m-d')) {
            throw new UserError('Enter a valid payment date that is not in the future.');
        }

        $result = db_transaction(function () use ($propertyId, $amount, $taxRate, $method, $reference, $paymentDate, $remarks) {
            $res = record_payment($propertyId, $amount, $taxRate, $method, $reference, $paymentDate, $remarks);
            db_exec("UPDATE receipts SET received_by = ? WHERE id = ?", 'si', [current_user_id(), $res['receipt_id']]);
            return $res;
        });

        $tenantId = db_value("SELECT tenant_id FROM receipts WHERE id = ?", 'i', [$result['receipt_id']]);
        notify_tenant($tenantId, 'payment_approved', 'A payment of ' . money($amount) . ' was recorded on your account.', 'receipt.php?id=' . $result['receipt_id']);

        flash('success', 'Payment recorded and approved - receipt ' . receipt_no($result['receipt_id']));
    } catch (Throwable $e) {
        if ($e instanceof UserError) {
            flash('danger', $e->getMessage(), $propertyId > 0 ? $modalId : 'general');
        } else {
            error_log('RentalRadar payment failed: ' . $e->getMessage());
            flash('danger', 'A system error occurred. Please try again.', $propertyId > 0 ? $modalId : 'general');
        }
    }
    redirect('payments.php');
}

$today = date('Y-m-d');

$rentals_data = db_all(
    "SELECT p.id, p.property_name, p.unit_name, p.rent, p.rent_due_date, p.move_in_date,
            l.id AS lease_id, l.monthly_rent,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            (SELECT COALESCE(SUM(p_inner.amount_paid), 0) 
             FROM payments p_inner 
             JOIN receipts r_inner ON p_inner.receipt_id = r_inner.id 
             WHERE p_inner.lease_id = l.id AND r_inner.received_by IS NOT NULL) as total_paid_approved
     FROM properties p
     JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
     JOIN users u ON u.id_number = l.tenant_id
     WHERE p.is_occupied = 'occupied'
     ORDER BY p.property_name, p.unit_name"
);

$rentals = [];
foreach ($rentals_data as $r) {
    $r['arrears'] = compute_arrears_optimized($r, $today);
    $rentals[] = $r;
}

$pendingReceipts = db_all(
    "SELECT r.id, r.payment_date, r.payment_method, 
            SUM(p.amount_paid) as total,
            CONCAT(u.first_name, ' ', u.surname) as tenant_name,
            pr.property_name, pr.unit_name
     FROM receipts r
     JOIN payments p ON p.receipt_id = r.id
     JOIN users u ON u.id_number = r.tenant_id
     JOIN properties pr ON pr.id = p.property_id
     WHERE r.received_by IS NULL AND r.status = 'Pending'
     GROUP BY r.id"
);


$paySearch = trim((string) ($_GET['psearch'] ?? ''));
$payWhere = "r.received_by IS NOT NULL";
$payParams = [];
$payTypes = "";

if ($paySearch !== '') {
    $payWhere .= " AND (u.first_name LIKE ? OR u.surname LIKE ? OR pr.property_name LIKE ? OR pr.unit_name LIKE ? OR r.reference_code LIKE ?)";
    $term = "%$paySearch%";
    array_push($payParams, $term, $term, $term, $term, $term);
    $payTypes .= "sssss";
}

$total = (int) db_value(
    "SELECT COUNT(DISTINCT r.id) FROM receipts r
     LEFT JOIN users u ON u.id_number = r.tenant_id
     LEFT JOIN properties pr ON pr.id = r.property_id
     WHERE $payWhere",
    $payTypes,
    $payParams
);
$pg = paginate($total);
$allPayments = db_all(
    "SELECT r.id AS receipt_id, r.payment_date, r.created_at, r.payment_method, r.reference_code, r.tax_rate,
            SUM(p.amount_paid) AS total_paid,
            SUM(p.tax_amount)  AS total_tax,
            MIN(p.payment_due_date) AS from_due,
            MAX(p.payment_due_date) AS to_due,
            COUNT(p.id) AS cycle_count,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            COALESCE(pr.property_name, '[removed]') AS property_name,
            COALESCE(pr.unit_name, '') AS unit_name
     FROM receipts r
     JOIN payments p ON p.receipt_id = r.id
     LEFT JOIN users u ON u.id_number = r.tenant_id
     LEFT JOIN properties pr ON pr.id = p.property_id
     WHERE $payWhere
     GROUP BY r.id
     ORDER BY r.payment_date DESC, r.id DESC
     LIMIT ? OFFSET ?",
    $payTypes . "ii",
    array_merge($payParams, [$pg['per'], $pg['offset']])
);

function rental_status($a, $today)
{
    if ($a['owed'] > 0.004)
        return 'Overdue';
    if ($a['owed'] < -0.004)
        return 'Paid in Advance';
    return 'Up to date';
}

if (($_GET['export'] ?? '') === 'history') {
    $exportRows = db_all(
        "SELECT r.id AS receipt_id, r.payment_date, r.payment_method, r.reference_code,
                SUM(p.amount_paid) AS total_paid, SUM(p.tax_amount) AS total_tax,
                MIN(p.payment_due_date) AS from_due, MAX(p.payment_due_date) AS to_due,
                CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
                COALESCE(pr.property_name, '[removed]') AS property_name,
                COALESCE(pr.unit_name, '') AS unit_name
         FROM receipts r
         JOIN payments p ON p.receipt_id = r.id
         LEFT JOIN users u ON u.id_number = r.tenant_id
         LEFT JOIN properties pr ON pr.id = p.property_id
         WHERE $payWhere
         GROUP BY r.id
         ORDER BY r.payment_date DESC, r.id DESC",
        $payTypes,
        $payParams
    );
    $rows = [];
    foreach ($exportRows as $r) {
        $rows[] = [
            receipt_no($r['receipt_id']),
            $r['payment_date'],
            $r['tenant_name'],
            trim($r['property_name'] . ' ' . $r['unit_name']),
            fmt_date($r['from_due']) . ' - ' . fmt_date($r['to_due']),
            $r['total_paid'],
            $r['total_tax'],
            $r['payment_method'],
            $r['reference_code'],
        ];
    }
    export_csv(
        'payment_history_' . date('Y-m-d') . '.csv',
        ['Receipt', 'Date', 'Tenant', 'Property', 'Covers', 'Amount Paid', 'Tax', 'Method', 'Reference'],
        $rows
    );
}

$extraStyle = '<style>
    .reg-section-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        font-weight: 700;
        color: #94a3b8;
        margin: 1.25rem 0 0.75rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .reg-section-label:first-of-type { margin-top: 0; }
    .reg-section-label i { font-size: 0.8rem; color: #0d6efd; }
</style>';

page_header('', $extraStyle);
?>

<div class="sticky-page-header">
    <div>
        <h4 class="mb-0 fw-bold" style="color: #0f172a;">Current Collections</h4>
        <p class="text-muted small mb-0">Only approved payments affect these balances.</p>
    </div>
</div>

<div class="container-fluid px-0">
    <?php if (count($pendingReceipts) > 0): ?>
        <div class="alert alert-warning rounded-4 shadow-sm border-0 p-4 mb-5">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-clock me-2"></i> Pending Approvals</h5>
                <span class="badge bg-danger"><?php echo count($pendingReceipts); ?> waiting</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover bg-white rounded-3">
                    <thead class="table-light">
                        <tr>
                            <th>Tenant</th>
                            <th>Property</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody class="align-middle">
                        <?php foreach ($pendingReceipts as $pr): ?>
                            <tr>
                                <td><?php echo h($pr['tenant_name']); ?></td>
                                <td><?php echo h($pr['property_name'] . ' - ' . $pr['unit_name']); ?></td>
                                <td class="fw-bold"><?php echo money($pr['total']); ?></td>
                                <td><?php echo fmt_date($pr['payment_date']); ?></td>
                                <td class="text-end">
                                    <div class="d-flex gap-2 justify-content-end">
                                        <button class="btn btn-success btn-sm rounded-pill px-3" data-bs-toggle="modal"
                                            data-bs-target="#approveModal<?php echo $pr['id']; ?>">
                                            <i class="fas fa-check me-1"></i> Approve
                                        </button>
                                        <button class="btn btn-danger btn-sm rounded-pill px-3" data-bs-toggle="modal"
                                            data-bs-target="#declineModal<?php echo $pr['id']; ?>">
                                            <i class="fas fa-times me-1"></i> Decline
                                        </button>
                                    </div>
                                </td>

                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>



    <?php if (count($rentals) === 0): ?>
        <div class="alert alert-info rounded-4 text-center py-4">No rented properties.</div>
    <?php else: ?>

        <div class="card table-card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-wallet me-2 text-primary"></i>Payment Status</h5>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Property & Unit</th>
                            <th>Tenant</th>
                            <th class="d-none-mobile">Rent</th>
                            <th class="d-none-mobile">Next Due</th>
                            <th>Balance</th>
                            <th class="d-none-mobile">Total Owed</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody class="align-middle">
                        <?php foreach ($rentals as $r):
                            $a = $r['arrears']; ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?php echo h($r['property_name']); ?></div>
                                    <div class="small text-muted"><?php echo h($r['unit_name']); ?></div>
                                </td>
                                <td><?php echo h($r['tenant_name']); ?></td>
                                <td><?php echo money($a['current_rent']); ?></td>
                                <td><?php echo fmt_date($a['next_due']); ?></td>
                                <td>
                                    <?php if ($a['current_balance'] < -0.004): ?>
                                        <span class="balance-credit">Credit: <?php echo money(abs($a['current_balance'])); ?></span>
                                    <?php elseif ($a['current_balance'] > 0.004): ?>
                                        <span class="balance-debt"><?php echo money($a['current_balance']); ?></span>
                                    <?php else: ?>
                                        <span class="balance-clear">Clear</span>
                                    <?php endif; ?>
                                    <div class="small text-muted"><?php echo date('M Y', strtotime($a['next_due'])); ?></div>
                                </td>
                                <td>
                                    <?php if ($a['owed'] < -0.004): ?>
                                        <span class="balance-credit">Credit: <?php echo money(abs($a['owed'])); ?></span>
                                    <?php elseif ($a['owed'] > 0.004): ?>
                                        <span class="balance-debt"><?php echo money($a['owed']); ?></span>
                                    <?php else: ?>
                                        <span class="balance-clear">Clear</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo status_badge(rental_status($a, $today)); ?></td>
                                <td class="text-end">
                                    <button class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="modal"
                                        data-bs-target="#paymentModal<?php echo (int) $r['id']; ?>">
                                        <i class="fas fa-receipt me-1"></i> Record Payment
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3 mt-5">
        <h4 class="mb-0 fw-bold" style="color: #0f172a;">Approved History</h4>
        <span class="text-muted small"><?php echo $total; ?> receipt(s)</span>
    </div>

    <div class="filter-card mb-4">
        <form method="GET" action="payments.php" class="row g-3 align-items-end">
            <div class="col-md-7">
                <label class="form-label small fw-bold">Search Tenant, Property or Reference Code</label>
                <input type="text" name="psearch" class="form-control" style="padding: 7px 12px;"
                    placeholder="Search..." value="<?php echo h($paySearch); ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Search</button>
                <a href="payments.php" class="btn btn-outline-secondary w-100">Reset</a>
            </div>
            <div class="col-md-2">
                <a href="?psearch=<?php echo urlencode($paySearch); ?>&export=history"
                    class="btn btn-outline-success w-100">
                    <i class="fas fa-download me-1"></i> CSV
                </a>
            </div>
        </form>
    </div>

    <?php if (count($allPayments) === 0): ?>
        <div class="text-center py-5 text-muted">
            <?php echo $paySearch !== '' ? 'No receipts match your search.' : 'No approved payment history available.'; ?>
        </div>
    <?php else: ?>
        <div class="card table-card">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Receipt</th>
                            <th>Date & Time</th>
                            <th>Tenant & Property</th>
                            <th>Covers</th>
                            <th>Total Paid</th>
                            <th>Method</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody class="align-middle">
                        <?php foreach ($allPayments as $p): ?>
                            <tr>
                                <td><span class="receipt-no"><?php echo receipt_no($p['receipt_id']); ?></span></td>
                                <td class="small"><?php echo date('d M Y, H:i', strtotime($p['created_at'])); ?></td>
                                <td>
                                    <div class="fw-semibold"><?php echo h($p['tenant_name'] ?? 'Unknown'); ?></div>
                                    <div class="small text-muted">
                                        <?php echo h(trim($p['property_name'] . ' ' . $p['unit_name'])); ?>
                                    </div>
                                </td>
                                <td><?php echo fmt_date($p['from_due']); ?> &rarr; <?php echo fmt_date($p['to_due']); ?></td>
                                <td class="fw-bold"><?php echo money($p['total_paid']); ?></td>
                                <td><?php echo h($p['payment_method']); ?></td>
                                <td class="text-end">
                                    <a href="receipt.php?id=<?php echo (int) $p['receipt_id']; ?>" target="_blank"
                                        class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                        <i class="fas fa-print me-1"></i> Print
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php echo pagination_html($pg); ?>
    <?php endif; ?>

    <?php foreach ($rentals as $r):
        $pid = (int) $r['id'];
        $a = $r['arrears']; ?>
        <div class="modal fade" id="paymentModal<?php echo $pid; ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold"><i
                                class="fas fa-receipt me-2 text-primary"></i><?php echo h($r['property_name'] . ' - ' . $r['unit_name']); ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <?php echo render_modal_flash('paymentModal' . $pid); ?>
                        <div class="alert alert-info small mb-4 border-0 rounded-3">
                            <i class="fas fa-circle-info me-2"></i>Tenant:
                            <strong><?php echo h($r['tenant_name']); ?></strong>
                            &bull; Current balance (<?php echo date('M Y', strtotime($a['next_due'])); ?>):
                            <strong class="<?php echo $a['current_balance'] > 0.004 ? 'text-danger' : 'text-success'; ?>">
                                <?php echo money($a['current_balance']); ?>
                            </strong>
                        </div>
                        <form method="POST" action="payments.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="property_id" value="<?php echo $pid; ?>">

                            <div class="reg-section-label"><i class="fas fa-money-bill-wave"></i> Payment Details</div>
                            <div class="row g-3 mb-2">
                                <div class="col-md-6">
                                    <label for="pay_amount_<?php echo $pid; ?>" class="form-label">Amount to Pay</label>
                                    <div class="input-group">
                                        <span class="input-group-text">Kshs</span>
                                        <input type="number" id="pay_amount_<?php echo $pid; ?>" class="form-control"
                                            name="payment_amount" step="0.01" min="0.01" required placeholder="0.00">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="pay_date_<?php echo $pid; ?>" class="form-label">Payment Date</label>
                                    <input type="date" id="pay_date_<?php echo $pid; ?>" class="form-control"
                                        name="payment_date" value="<?php echo $today; ?>" max="<?php echo $today; ?>"
                                        required>
                                </div>
                                <div class="col-md-4">
                                    <label for="pay_method_<?php echo $pid; ?>" class="form-label">Method</label>
                                    <select id="pay_method_<?php echo $pid; ?>" class="form-select" name="payment_method">
                                        <?php foreach (payment_methods() as $m): ?>
                                            <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4" id="pay_ref_wrap_<?php echo $pid; ?>" style="display: none;">
                                    <label for="pay_ref_<?php echo $pid; ?>" class="form-label">Trans. Code</label>
                                    <input type="text" id="pay_ref_<?php echo $pid; ?>" class="form-control"
                                        name="reference_code" placeholder="SJK...">
                                </div>
                                <div class="col-md-4">
                                    <label for="pay_tax_<?php echo $pid; ?>" class="form-label">Tax Rate (%)</label>
                                    <input type="number" id="pay_tax_<?php echo $pid; ?>" class="form-control"
                                        name="tax_rate" value="<?php echo h(DEFAULT_TAX_RATE); ?>" min="0" max="100"
                                        step="0.01" required>
                                </div>
                                <div class="col-12">
                                    <label for="pay_remarks_<?php echo $pid; ?>" class="form-label">Remarks</label>
                                    <input type="text" id="pay_remarks_<?php echo $pid; ?>" class="form-control"
                                        name="remarks" placeholder="Optional">
                                </div>
                            </div>

                            <button type="submit" name="make_payment" class="btn btn-primary w-100 py-2 fw-bold mt-3">
                                <i class="fas fa-check-circle me-2"></i>Submit Payment
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <?php foreach ($pendingReceipts as $pr): ?>
        <div class="modal fade" id="approveModal<?php echo (int) $pr['id']; ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title fw-bold">Approve Payment</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <form method="POST" action="payments.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="receipt_id" value="<?php echo (int) $pr['id']; ?>">

                        <div class="modal-body">
                            Approve the payment of
                            <strong>
                                <?php echo money($pr['total']); ?>
                            </strong>
                            from <strong>
                                <?php echo h($pr['tenant_name']); ?>
                            </strong>?
                        </div>

                        <div class="modal-footer border-0">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="approve_payment" class="btn btn-success">
                                <i class="fas fa-check me-1"></i> Approve Payment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <?php foreach ($pendingReceipts as $pr): ?>
        <div class="modal fade" id="declineModal<?php echo $pr['id']; ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title fw-bold">Decline Payment</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST" action="payments.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="receipt_id" value="<?php echo $pr['id']; ?>">
                        <div class="modal-body">
                            <div class="alert alert-warning small mb-3">
                                You are about to decline a payment from <strong>
                                    <?php echo h($pr['tenant_name']); ?>
                                </strong>.
                                Please provide a reason so the tenant knows why.
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Reason for Declining</label>
                                <textarea name="decline_reason" class="form-control" rows="4" required
                                    placeholder="e.g. Image of receipt is blurry, Wrong amount sent, etc."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-0">
                            <button type="button" class="btn btn-light rounded-pill px-4"
                                data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="decline_payment"
                                class="btn btn-danger rounded-pill px-4 fw-bold">Confirm Decline</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

</div>

<?php if (!empty($_GET['property_id'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modalEl = document.getElementById('paymentModal<?php echo (int) $_GET['property_id']; ?>');
            if (modalEl && typeof bootstrap !== 'undefined') {
                new bootstrap.Modal(modalEl).show();
            }
        });
    </script>
<?php endif; ?>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('select[id^="pay_method_"]').forEach(function (select) {
            const pid = select.id.replace('pay_method_', '');
            const refWrap = document.getElementById('pay_ref_wrap_' + pid);
            const refInput = document.getElementById('pay_ref_' + pid);

            function toggleRef() {
                if (select.value.toLowerCase() === 'cash') {
                    refWrap.style.display = 'none';
                    if (refInput) refInput.value = '';
                } else {
                    refWrap.style.display = '';
                }
            }

            select.addEventListener('change', toggleRef);
            toggleRef();
        });
    });
</script>

<?php page_footer(""); ?>