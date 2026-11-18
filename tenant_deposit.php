<?php
require_once 'helpers.php';
require_tenant();

$me = current_user_id();
$today = date('Y-m-d');

$lease = db_one(
    "SELECT l.id AS lease_id, p.id AS property_id, p.property_name, p.unit_name,
            d.id AS deposit_id, d.amount_due, d.amount_paid, d.status AS deposit_status
     FROM leases l
     JOIN properties p ON p.id = l.property_id
     LEFT JOIN deposits d ON d.lease_id = l.id
     WHERE l.tenant_id = ? AND l.status = 'Active'
     ORDER BY l.id DESC
     LIMIT 1",
    's',
    [$me]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_deposit_payment'])) {
    csrf_verify();

    $amount = (float) ($_POST['amount'] ?? 0);
    $paymentDate = clean($_POST['payment_date'] ?? '');
    $method = clean($_POST['payment_method'] ?? '');
    $reference = substr(clean($_POST['reference_code'] ?? ''), 0, 30);
    $notes = substr(clean($_POST['notes'] ?? ''), 0, 255);

    try {
        if (!$lease || empty($lease['deposit_id'])) {
            throw new UserError('No active deposit record was found.');
        }

        if ($amount <= 0) {
            throw new UserError('Enter a valid payment amount.');
        }

        if (!validate_input($paymentDate, 'date') || $paymentDate > $today) {
            throw new UserError('Enter a valid payment date that is not in the future.');
        }

        if (!in_array($method, payment_methods(), true)) {
            throw new UserError('Choose a valid payment method.');
        }

        if (in_array($method, ['M-Pesa', 'Bank'], true) && $reference === '') {
            throw new UserError('A reference code is required for M-Pesa and Bank payments.');
        }

        $deposit = db_one(
            "SELECT id, amount_due, amount_paid, status
             FROM deposits
             WHERE id = ? AND tenant_id = ? AND lease_id = ?",
            'isi',
            [(int) $lease['deposit_id'], $me, (int) $lease['lease_id']]
        );

        if (!$deposit || !in_array($deposit['status'], ['Pending', 'Partial'], true)) {
            throw new UserError('This deposit cannot receive a payment request.');
        }

        $remaining = (float) $deposit['amount_due'] - (float) $deposit['amount_paid'];

        if ($amount > $remaining + 0.004) {
            throw new UserError('Your request cannot exceed the remaining balance of ' . money($remaining) . '.');
        }

        $pending = (int) db_value(
            "SELECT COUNT(*)
             FROM deposit_payment_requests
             WHERE deposit_id = ? AND tenant_id = ? AND status = 'Pending'",
            'is',
            [(int) $deposit['id'], $me]
        );

        if ($pending > 0) {
            throw new UserError('You already have a deposit payment awaiting review.');
        }

        db_insert(
            "INSERT INTO deposit_payment_requests
                (deposit_id, tenant_id, amount, payment_date, payment_method, reference_code, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            'isdssss',
            [
                (int) $deposit['id'],
                $me,
                $amount,
                $paymentDate,
                $method,
                $reference ?: null,
                $notes ?: null,
            ]
        );

        log_activity('deposit_payment_requested', 'Tenant requested deposit payment of ' . money($amount));
        flash('success', 'Deposit payment submitted for admin approval.');
    } catch (Throwable $e) {
        flash_exception($e, 'Request failed: ');
    }

    redirect('tenant_deposit.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_move_out_notice'])) {
    csrf_verify();

    $moveOutDate = clean($_POST['intended_move_out_date'] ?? '');
    $message = substr(clean($_POST['message'] ?? ''), 0, 500);

    try {
        if (!$lease) {
            throw new UserError('You do not have an active lease.');
        }

        if (!validate_input($moveOutDate, 'date') || $moveOutDate < $today) {
            throw new UserError('Choose today or a future intended move-out date.');
        }

        $pending = (int) db_value(
            "SELECT COUNT(*)
             FROM move_out_notices
             WHERE lease_id = ? AND tenant_id = ? AND status = 'Pending'",
            'is',
            [(int) $lease['lease_id'], $me]
        );

        if ($pending > 0) {
            throw new UserError('You already have a move-out notice awaiting review.');
        }

        db_insert(
            "INSERT INTO move_out_notices
                (lease_id, property_id, tenant_id, intended_move_out_date, message)
             VALUES (?, ?, ?, ?, ?)",
            'iisss',
            [
                (int) $lease['lease_id'],
                (int) $lease['property_id'],
                $me,
                $moveOutDate,
                $message ?: null,
            ]
        );

        log_activity('move_out_notice_submitted', 'Tenant submitted intended move-out date: ' . $moveOutDate);
        flash('success', 'Your move-out notice was sent to the property manager.');
    } catch (Throwable $e) {
        flash_exception($e, 'Notice failed: ');
    }

    redirect('tenant_deposit.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_move_out_notice'])) {
    csrf_verify();

    $noticeId = (int) ($_POST['notice_id'] ?? 0);

    db_exec(
        "UPDATE move_out_notices
         SET status = 'Withdrawn'
         WHERE id = ? AND tenant_id = ? AND status = 'Pending'",
        'is',
        [$noticeId, $me]
    );

    flash('success', 'Move-out notice withdrawn.');
    redirect('tenant_deposit.php');
}

$paymentRequests = db_all(
    "SELECT amount, payment_date, payment_method, reference_code, notes,
            status, decline_reason, created_at
     FROM deposit_payment_requests
     WHERE tenant_id = ?
     ORDER BY created_at DESC",
    's',
    [$me]
);

$moveOutNotices = db_all(
    "SELECT id, intended_move_out_date, message, status, admin_note, created_at
     FROM move_out_notices
     WHERE tenant_id = ?
     ORDER BY created_at DESC",
    's',
    [$me]
);

$extraStyle = '<style>
.deposit-hero {
    background: linear-gradient(135deg, #eff6ff, #f8fafc);
    border: 1px solid #dbeafe;
    border-radius: 20px;
}
.deposit-progress { height: 10px; border-radius: 99px; }
.request-card { border: 1px solid #e2e8f0; border-radius: 16px; }
</style>';

page_header('', $extraStyle);

$amountDue = (float) ($lease['amount_due'] ?? 0);
$amountPaid = (float) ($lease['amount_paid'] ?? 0);
$remaining = max(0, $amountDue - $amountPaid);
$progress = $amountDue > 0 ? min(100, ($amountPaid / $amountDue) * 100) : 0;
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold">My Deposit & Move-Out</h4>
            <p class="text-muted small mb-0">Track your deposit and communicate your plans securely.</p>
        </div>
    </div>

    <?php if (!$lease): ?>
        <div class="alert alert-info rounded-4 border-0 shadow-sm p-4">
            You do not currently have an active lease.
        </div>
    <?php else: ?>
        <div class="deposit-hero p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <div class="text-muted small mb-1">Your home</div>
                    <h5 class="mb-0 fw-bold"><?php echo h($lease['property_name'] . ' - ' . $lease['unit_name']); ?></h5>
                </div>
                <span class="badge text-bg-<?php echo $remaining > 0 ? 'warning' : 'success'; ?> align-self-center px-3 py-2">
                    <?php echo $remaining > 0 ? 'Deposit balance due' : 'Deposit paid in full'; ?>
                </span>
            </div>

            <?php if (!empty($lease['deposit_id'])): ?>
                <div class="row g-3 mt-2">
                    <div class="col-md-4">
                        <div class="text-muted small">Deposit required</div>
                        <div class="fs-5 fw-bold"><?php echo money($amountDue); ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Paid</div>
                        <div class="fs-5 fw-bold text-success"><?php echo money($amountPaid); ?></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Remaining</div>
                        <div class="fs-5 fw-bold <?php echo $remaining > 0 ? 'text-danger' : 'text-success'; ?>">
                            <?php echo money($remaining); ?>
                        </div>
                    </div>
                </div>
                <div class="progress deposit-progress mt-3">
                    <div class="progress-bar bg-success" style="width: <?php echo $progress; ?>%"></div>
                </div>
            <?php else: ?>
                <div class="alert alert-warning mb-0 mt-3">Your lease has no deposit record yet. Contact the property manager.</div>
            <?php endif; ?>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="request-card card h-100">
                    <div class="card-body p-4">
                        <h5 class="fw-bold"><i class="fas fa-vault text-primary me-2"></i>Submit Deposit Payment</h5>
                        <p class="text-muted small">Your payment is recorded only after manager approval.</p>

                        <?php if (!empty($lease['deposit_id']) && $remaining > 0): ?>
                            <form method="post" action="tenant_deposit.php">
                                <?php echo csrf_field(); ?>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Amount (Kshs)</label>
                                        <input name="amount" type="number" min="0.01" max="<?php echo h($remaining); ?>"
                                            step="0.01" class="form-control" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Payment date</label>
                                        <input name="payment_date" type="date" value="<?php echo h($today); ?>"
                                            max="<?php echo h($today); ?>" class="form-control" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Method</label>
                                        <select name="payment_method" class="form-select deposit-method-select"
                                            data-reference-group="tenantDepositReference" required>
                                            <?php foreach (payment_methods() as $method): ?>
                                                <option value="<?php echo h($method); ?>"><?php echo h($method); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 d-none" id="tenantDepositReference">
                                        <label class="form-label">Reference code</label>
                                        <input name="reference_code" class="form-control" maxlength="30">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Note <span class="text-muted">(optional)</span></label>
                                        <textarea name="notes" class="form-control" rows="2" maxlength="255"></textarea>
                                    </div>
                                </div>
                                <button type="submit" name="request_deposit_payment" class="btn btn-primary w-100 mt-3">
                                    Submit for Approval
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="alert alert-success mb-0">No deposit payment is currently required.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="request-card card h-100">
                    <div class="card-body p-4">
                        <h5 class="fw-bold"><i class="fas fa-door-open text-warning me-2"></i>Plan Your Move-Out</h5>
                        <p class="text-muted small">Send your intended date to the property manager. This does not end your lease automatically.</p>

                        <form method="post" action="tenant_deposit.php">
                            <?php echo csrf_field(); ?>
                            <div class="mb-3">
                                <label class="form-label">Intended move-out date</label>
                                <input name="intended_move_out_date" type="date" min="<?php echo h($today); ?>"
                                    class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Message <span class="text-muted">(optional)</span></label>
                                <textarea name="message" class="form-control" rows="3" maxlength="500"
                                    placeholder="Share anything the manager should know."></textarea>
                            </div>
                            <button type="submit" name="submit_move_out_notice" class="btn btn-warning w-100">
                                Send Move-Out Notice
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card table-card h-100">
                    <div class="card-header"><i class="fas fa-clock me-2 text-primary"></i>Deposit Payment Requests</div>
                    <div class="card-body p-0">
                        <?php if (empty($paymentRequests)): ?>
                            <p class="text-muted text-center py-4 mb-0">No payment requests yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead><tr><th>Amount</th><th>Method</th><th>Status</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($paymentRequests as $request): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold"><?php echo money($request['amount']); ?></div>
                                                    <div class="small text-muted"><?php echo fmt_date($request['payment_date']); ?></div>
                                                </td>
                                                <td>
                                                    <?php echo h($request['payment_method']); ?>
                                                    <?php if ($request['reference_code']): ?>
                                                        <div class="small text-muted"><?php echo h($request['reference_code']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php echo status_badge($request['status']); ?>
                                                    <?php if ($request['decline_reason']): ?>
                                                        <div class="small text-danger mt-1"><?php echo h($request['decline_reason']); ?></div>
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

            <div class="col-lg-6">
                <div class="card table-card h-100">
                    <div class="card-header"><i class="fas fa-paper-plane me-2 text-warning"></i>Move-Out Notices</div>
                    <div class="card-body p-0">
                        <?php if (empty($moveOutNotices)): ?>
                            <p class="text-muted text-center py-4 mb-0">No move-out notices submitted.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead><tr><th>Intended date</th><th>Status</th><th></th></tr></thead>
                                    <tbody>
                                        <?php foreach ($moveOutNotices as $notice): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold"><?php echo fmt_date($notice['intended_move_out_date']); ?></div>
                                                    <?php if ($notice['message']): ?>
                                                        <div class="small text-muted"><?php echo h($notice['message']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php echo status_badge($notice['status']); ?>
                                                    <?php if ($notice['admin_note']): ?>
                                                        <div class="small text-muted mt-1"><?php echo h($notice['admin_note']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($notice['status'] === 'Pending'): ?>
                                                        <form method="post" action="tenant_deposit.php">
                                                            <?php echo csrf_field(); ?>
                                                            <input type="hidden" name="notice_id" value="<?php echo (int) $notice['id']; ?>">
                                                            <button type="submit" name="withdraw_move_out_notice"
                                                                class="btn btn-sm btn-outline-secondary">Withdraw</button>
                                                        </form>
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
        </div>
    <?php endif; ?>
</div>

<?php
$pageJs = "
document.querySelectorAll('.deposit-method-select').forEach(function (select) {
    var group = document.getElementById(select.dataset.referenceGroup);
    var input = group.querySelector('input');

    function toggleReference() {
        var show = select.value === 'M-Pesa' || select.value === 'Bank';
        group.classList.toggle('d-none', !show);
        if (!show) input.value = '';
    }

    select.addEventListener('change', toggleReference);
    toggleReference();
});
";

page_footer($pageJs);