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

$endedLease = !$lease ? db_one(
    "SELECT l.move_out_date, p.property_name, p.unit_name,
            d.amount_due, d.amount_paid, d.deductions, d.deduction_reason,
            d.refund_amount, d.refund_date, d.refund_method, d.refund_reference,
            d.status AS deposit_status
     FROM leases l
     JOIN properties p ON p.id = l.property_id
     LEFT JOIN deposits d ON d.lease_id = l.id
     WHERE l.tenant_id = ? AND l.status = 'Ended'
     ORDER BY COALESCE(l.move_out_at, l.move_out_date) DESC, l.id DESC
     LIMIT 1",
    's',
    [$me]
) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_deposit_payment'])) {
    csrf_verify();

    $amount = (float) ($_POST['amount'] ?? 0);
    $paymentDate = clean($_POST['payment_date'] ?? '');
    $method = clean($_POST['payment_method'] ?? '');
    $rawReference = $_POST['reference_code'] ?? '';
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

        $reference = normalize_reference($rawReference);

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

        $pendingTotal = (float) db_value(
            "SELECT COALESCE(SUM(amount), 0)
             FROM deposit_payment_requests
             WHERE deposit_id = ? AND tenant_id = ? AND status = 'Pending'",
            'is',
            [(int) $deposit['id'], $me]
        );

        $available = max(0, $remaining - $pendingTotal);

        if ($available <= 0.004) {
            throw new UserError('You already have pending deposit payment requests covering the full remaining balance.');
        }

        if ($amount > $available + 0.004) {
            throw new UserError('Your request cannot exceed the available balance of ' . money($available) . '.');
        }

        with_reference_lock($reference, function () use ($deposit, $me, $amount, $paymentDate, $method, $reference, $notes) {
            if (reference_exists($reference)) {
                throw new UserError('Transaction code already recorded.');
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
                    $reference,
                    $notes ?: null,
                ]
            );
        });

        log_activity('deposit_payment_requested', 'Tenant requested deposit payment of ' . money($amount));
        flash('success', 'Deposit payment submitted for admin approval.');
    } catch (Throwable $e) {
        flash_exception($e, 'Request failed: ');
    }

    redirect('tenant_deposit.php?tab=deposit#deposit-requests-section');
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
                (lease_id, property_id, tenant_id, intended_move_out_date, message, admin_seen)
             VALUES (?, ?, ?, ?, ?, 0)",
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

    redirect('tenant_deposit.php?tab=moveout#move-out-notices-section');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_move_out_notice'])) {
    csrf_verify();

    $noticeId = (int) ($_POST['notice_id'] ?? 0);

    try {
        if ($noticeId <= 0) {
            throw new UserError('Invalid move-out notice.');
        }

        $updated = db_exec(
            "UPDATE move_out_notices
            SET status = 'Withdrawn', reviewed_at = NOW(), admin_seen = 0
            WHERE id = ? AND tenant_id = ? AND status IN ('Pending', 'Acknowledged')",
            'is',
            [$noticeId, $me]
        );

        if ($updated === 0) {
            throw new UserError('Only pending or acknowledged notices can be withdrawn.');
        }

        log_activity('move_out_notice_withdrawn', 'Tenant withdrew move-out notice #' . $noticeId);
        flash('success', 'Move-out notice withdrawn.');
    } catch (Throwable $e) {
        flash_exception($e, 'Withdrawal failed: ');
    }

    redirect('tenant_deposit.php?tab=moveout#move-out-notices-section');
}

$paymentRequests = ($lease && !empty($lease['deposit_id'])) ? db_all(
    "SELECT id, amount, payment_date, payment_method, reference_code, notes,
            status, decline_reason, created_at
     FROM deposit_payment_requests
     WHERE deposit_id = ? AND tenant_id = ?
     ORDER BY created_at DESC",
    'is',
    [(int) $lease['deposit_id'], $me]
) : [];

$pendingRequestTotal = 0.0;
foreach ($paymentRequests as $pr) {
    if ($pr['status'] === 'Pending') {
        $pendingRequestTotal += (float) $pr['amount'];
    }
}

$moveOutNotices = $lease ? db_all(
    "SELECT id, intended_move_out_date, message, status, admin_note, created_at
     FROM move_out_notices
     WHERE lease_id = ? AND tenant_id = ?
     ORDER BY created_at DESC",
    'is',
    [(int) $lease['lease_id'], $me]
) : [];

$newRequestIds = [];
$newNoticeIds = [];
$depositNotifs = db_all(
    "SELECT type, link FROM tenant_notifications
     WHERE tenant_id = ? AND is_read = 0
     AND type IN ('deposit_payment_approved', 'deposit_payment_declined',
                  'deposit_payment_recorded',
                  'move_out_notice_acknowledged', 'move_out_notice_declined')",
    's',
    [$me]
);
foreach ($depositNotifs as $n) {
    if (
        in_array($n['type'], ['deposit_payment_approved', 'deposit_payment_declined', 'deposit_payment_recorded'], true)
        && preg_match('/highlight=req-(\d+)/', (string) $n['link'], $m)
    ) {
        $newRequestIds[] = (int) $m[1];
    } elseif (
        in_array($n['type'], ['move_out_notice_acknowledged', 'move_out_notice_declined'], true)
        && preg_match('/highlight=notice-(\d+)/', (string) $n['link'], $m)
    ) {
        $newNoticeIds[] = (int) $m[1];
    }
}


$highlightId = clean($_GET['highlight'] ?? '');
$tab = $_GET['tab'] ?? '';
if (!in_array($tab, ['deposit', 'moveout'], true)) {
    $tab = (strpos($highlightId, 'notice-') === 0) ? 'moveout' : 'deposit';
}

$headerActions = '';
if ($lease) {
    ob_start(); ?>
    <nav class="report-seg-tabs seg-glide-tabs no-print" aria-label="Deposit Views">
        <span class="seg-glide" aria-hidden="true"></span>
        <a href="tenant_deposit.php?tab=deposit" data-tab-target="#depositPane" data-tab-param="deposit"
            class="report-seg-btn <?php echo $tab === 'deposit' ? 'active' : ''; ?>">
            <i class="fas fa-vault"></i><span>Deposit</span>
        </a>
        <a href="tenant_deposit.php?tab=moveout" data-tab-target="#moveoutPane" data-tab-param="moveout"
            class="report-seg-btn <?php echo $tab === 'moveout' ? 'active' : ''; ?>">
            <i class="fas fa-door-open"></i><span>Move-Out</span>
        </a>
    </nav>
    <?php
    $headerActions = ob_get_clean();
}

page_header('My Deposit & Move-Out', '', [
    'icon' => $tab === 'moveout' ? 'fa-door-open' : 'fa-vault',
    'tone' => $tab === 'moveout' ? 'warning' : 'primary',
    'subtitle' => 'Track your deposit and communicate your plans securely.',
    'actions' => $headerActions,
]);

$amountDue = (float) ($lease['amount_due'] ?? 0);
$amountPaid = (float) ($lease['amount_paid'] ?? 0);
$remaining = max(0, $amountDue - $amountPaid);
$availableToRequest = max(0, $remaining - $pendingRequestTotal);
$progress = $amountDue > 0 ? min(100, ($amountPaid / $amountDue) * 100) : 0;
?>

<div class="container-fluid px-0">

    <?php if (!$lease): ?>
        <?php if (!empty($endedLease)):
            $depStatus = $endedLease['deposit_status'] ?? '';
            $deductions = (float) ($endedLease['deductions'] ?? 0);
            $depositPaid = (float) ($endedLease['amount_paid'] ?? 0);
            $noDepositPaid = $depositPaid <= 0.004 && $depStatus !== 'Refunded';
            $heroTone = $noDepositPaid ? 'tone-primary' : ($depStatus === 'Refunded' ? 'tone-success' : 'tone-warning');
            $heroIcon = $noDepositPaid ? 'fa-circle-info' : ($depStatus === 'Refunded' ? 'fa-hand-holding-usd' : 'fa-door-open');
            ?>
            <div class="bento-panel p-4">
                <div class="d-flex align-items-start gap-3 flex-wrap mb-4">
                    <span class="moveout-hero-icon <?php echo $heroTone; ?>">
                        <i class="fas <?php echo $heroIcon; ?>"></i>
                    </span>
                    <div>
                        <div class="moveout-hero-eyebrow">Moved Out</div>
                        <h5 class="fw-bold mb-1">
                            <?php echo h($endedLease['property_name'] . ' - ' . $endedLease['unit_name']); ?></h5>
                        <div class="small text-muted">
                            Move-out date:
                            <strong><?php echo !empty($endedLease['move_out_date']) ? fmt_date($endedLease['move_out_date']) : '—'; ?></strong>
                        </div>
                    </div>
                </div>

                <?php if ($depStatus === 'Awaiting Refund'): ?>
                    <div class="alert alert-warning border-0 rounded-4 mb-0">
                        <strong><i class="fas fa-hourglass-half me-2"></i>Deposit Refund In Progress</strong>
                        <div class="small mt-1">
                            Your deposit of <strong><?php echo money($endedLease['amount_paid']); ?></strong> is being processed by
                            management. You will be notified once the refund is completed.
                        </div>
                    </div>
                <?php elseif ($depStatus === 'Refunded'): ?>
                    <div class="alert alert-success border-0 rounded-4 mb-3">
                        <strong><i class="fas fa-check-circle me-2"></i>Deposit Refunded</strong>
                        <div class="small mt-1">
                            Your deposit settlement has been completed.
                        </div>
                    </div>
                    <div class="moveout-summary-card">
                        <div class="moveout-summary-grid">
                            <div>
                                <span class="moveout-meta-label">Deposit Paid</span>
                                <span class="moveout-meta-val tabular-nums"><?php echo money($endedLease['amount_paid']); ?></span>
                            </div>
                            <div>
                                <span class="moveout-meta-label">Deductions</span>
                                <span class="moveout-meta-val tabular-nums <?php echo $deductions > 0 ? 'text-danger' : ''; ?>">
                                    <?php echo money($deductions); ?>
                                </span>
                            </div>
                            <div>
                                <span class="moveout-meta-label">Amount Refunded</span>
                                <span
                                    class="moveout-meta-val tabular-nums text-success"><?php echo money($endedLease['refund_amount']); ?></span>
                            </div>
                            <div>
                                <span class="moveout-meta-label">Refund Method &amp; Date</span>
                                <span class="moveout-meta-val">
                                    <?php echo h($endedLease['refund_method'] ?: 'N/A'); ?>
                                    <?php if (!empty($endedLease['refund_date'])): ?>
                                        &middot; <?php echo fmt_date($endedLease['refund_date']); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if (!empty($endedLease['refund_reference'])): ?>
                                <div>
                                    <span class="moveout-meta-label">Reference Code</span>
                                    <span class="moveout-meta-val tabular-nums"><?php echo h($endedLease['refund_reference']); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($deductions > 0): ?>
                                <div>
                                    <span class="moveout-meta-label">Deduction Reason</span>
                                    <span
                                        class="moveout-meta-val"><?php echo h($endedLease['deduction_reason'] ?: 'No reason provided.'); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php elseif ($noDepositPaid): ?>
                    <div class="alert alert-info border-0 rounded-4 mb-0">
                        <strong><i class="fas fa-info-circle me-2"></i>No Deposit Was Paid</strong>
                        <div class="small mt-1">
                            No security deposit was paid for this tenancy, so there is nothing to refund and no further action is
                            needed.
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info border-0 rounded-4 mb-0">
                        You have been moved out of this unit. No deposit refund is pending.
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="bento-panel d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:56px;height:56px;">
                    <i class="fas fa-vault text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">No Deposit, Move-Out, or Active Lease</h6>
                <p class="text-muted small mb-0">Your security deposit and move-out details will appear here once a lease is active.</p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div id="depositPane" class="<?php echo $tab === 'deposit' ? '' : 'd-none'; ?>">
            <div class="deposit-hero p-4 mb-4">
                <div class="row g-3 align-items-start">
                    <div class="col-md-4">
                        <div class="text-muted small mb-1">Your home</div>
                        <h5 class="mb-0 fw-bold"><?php echo h($lease['property_name'] . ' - ' . $lease['unit_name']); ?>
                        </h5>
                    </div>
                    <div class="col-md-4 d-none d-md-block"></div>
                    <div class="col-md-4 text-md-end">
                        <span class="badge text-bg-<?php echo $remaining > 0 ? 'warning' : 'success'; ?> px-3 py-2">
                            <?php echo $remaining > 0 ? 'Deposit balance due' : 'Deposit paid in full'; ?>
                        </span>
                    </div>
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
                        <div class="col-md-4 text-md-end">
                            <div class="text-muted small">Remaining</div>
                            <div class="fs-5 fw-bold <?php echo $remaining > 0 ? 'text-danger' : 'text-success'; ?>">
                                <?php echo money($remaining); ?>
                            </div>
                        </div>
                    </div>
                    <div class="progress deposit-progress mt-3">
                        <div class="progress-bar bg-success" style="width: <?php echo $progress; ?>%"></div>
                    </div>
                    <?php if ($pendingRequestTotal > 0.004): ?>
                        <div class="small text-muted mt-2">
                            <i class="fas fa-hourglass-half me-1"></i>
                            <?php echo money($pendingRequestTotal); ?> pending review
                            <?php if ($availableToRequest > 0.004): ?>
                                &middot; <?php echo money($availableToRequest); ?> still available to request
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-warning mb-0 mt-3">Your lease has no deposit record yet. Contact the property
                        manager.</div>
                <?php endif; ?>
            </div>

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="request-card card h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <h5 class="fw-bold"><i class="fas fa-vault text-primary me-2"></i>Submit Deposit Payment</h5>
                            <p class="text-muted small">Your payment is recorded only after manager approval.</p>

                            <?php if (!empty($lease['deposit_id']) && $availableToRequest > 0.004): ?>
                                <form method="post" action="tenant_deposit.php" class="d-flex flex-column flex-grow-1">
                                    <?php echo csrf_field(); ?>
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Amount (Kshs)</label>
                                            <input name="amount" type="number" min="0.01"
                                                max="<?php echo h($availableToRequest); ?>" step="0.01" class="form-control"
                                                required>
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
                                    <button type="submit" name="request_deposit_payment" class="btn btn-primary w-100 mt-auto">
                                        Submit for Approval
                                    </button>
                                </form>
                            <?php else: ?>
                                <div
                                    class="d-flex flex-column align-items-center justify-content-center text-center flex-grow-1 py-4">
                                    <div class="rounded-circle bg-success bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                        style="width:72px;height:72px;">
                                        <i class="fas fa-circle-check text-success fa-2x"></i>
                                    </div>
                                    <?php if ($remaining > 0.004 && $availableToRequest <= 0.004): ?>
                                        <h6 class="fw-bold mb-1">Pending Approval</h6>
                                        <p class="text-muted small mb-0">
                                            Your pending payment request(s) cover the full remaining balance. Wait for them to be
                                            reviewed.
                                        </p>
                                    <?php else: ?>
                                        <h6 class="fw-bold mb-1">Deposit Fully Paid</h6>
                                        <p class="text-muted small mb-0">
                                            <?php echo !empty($lease['deposit_id']) ? 'No further deposit payment is required.' : 'No deposit payment is currently required.'; ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6" id="deposit-requests-section">
                    <div class="card table-card h-100">
                        <div class="card-header"><i class="fas fa-clock-rotate-left me-2 text-primary"></i>Deposit Payment History
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($paymentRequests)): ?>
                                <div
                                    class="d-flex flex-column align-items-center justify-content-center text-center h-100 py-5">
                                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                        style="width:64px;height:64px;">
                                        <i class="fas fa-vault text-primary fa-lg"></i>
                                    </div>
                                    <h6 class="fw-bold mb-1">No Deposit Activity</h6>
                                    <p class="text-muted small mb-0">Payment requests you submit and payments recorded by management will appear here.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Amount</th>
                                                <th>Method</th>
                                                <th>Date</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($paymentRequests as $request):
                                                $isAdminRecorded = ($request['notes'] === 'Recorded by admin');
                                                ?>
                                                <tr id="deposit-request-row-<?php echo (int) $request['id']; ?>"
                                                    class="<?php echo $highlightId === 'req-' . $request['id'] ? 'table-highlight-row' : ''; ?>">
                                                    <td>
                                                        <div class="fw-semibold"><?php echo money($request['amount']); ?></div>
                                                        <?php if ($isAdminRecorded): ?>
                                                            <div class="small text-muted">
                                                                <i class="fas fa-user-shield me-1"></i>Recorded by admin
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo h($request['payment_method']); ?>
                                                        <?php if ($request['reference_code']): ?>
                                                            <div class="small text-muted"><?php echo h($request['reference_code']); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="small text-nowrap">
                                                        <?php echo $request['created_at'] ? h(date('d M Y, H:i', strtotime($request['created_at']))) : '—'; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($isAdminRecorded): ?>
                                                            <span class="badge bg-success rounded-pill">Recorded</span>
                                                        <?php else: ?>
                                                            <?php echo status_badge($request['status']); ?>
                                                        <?php endif; ?>
                                                        <?php if (in_array((int) $request['id'], $newRequestIds, true)): ?>
                                                            <span class="badge bg-success rounded-pill ms-1">New</span>
                                                        <?php endif; ?>
                                                        <?php if ($request['decline_reason']): ?>
                                                            <div class="small text-danger mt-1">
                                                                <?php echo h($request['decline_reason']); ?></div>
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
        </div>
        <div id="moveoutPane" class="<?php echo $tab === 'moveout' ? '' : 'd-none'; ?>">
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="request-card card h-100">
                        <div class="card-body p-4 d-flex flex-column">
                            <h5 class="fw-bold"><i class="fas fa-door-open text-warning me-2"></i>Plan Your Move-Out</h5>
                            <p class="text-muted small">Send your intended date to the property manager. This does not end
                                your lease automatically.</p>
                            <form method="post" action="tenant_deposit.php" class="d-flex flex-column flex-grow-1">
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
                                <button type="submit" name="submit_move_out_notice" class="btn btn-warning w-100 mt-auto">
                                    Send Move-Out Notice
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6" id="move-out-notices-section">
                    <div class="card table-card h-100">
                        <div class="card-header"><i class="fas fa-paper-plane me-2 text-warning"></i>Move-Out Notices</div>
                        <div class="card-body p-0">
                            <?php if (empty($moveOutNotices)): ?>
                                <div
                                    class="d-flex flex-column align-items-center justify-content-center text-center h-100 py-5">
                                    <div class="rounded-circle bg-warning bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                        style="width:64px;height:64px;">
                                        <i class="fas fa-door-open text-warning fa-lg"></i>
                                    </div>
                                    <h6 class="fw-bold mb-1">No Move-Out Notices</h6>
                                    <p class="text-muted small mb-0">Notices you send to management will appear here.</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Intended date</th>
                                                <th>Sent at</th>
                                                <th>Status</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($moveOutNotices as $notice): ?>
                                                <tr id="deposit-notice-row-<?php echo (int) $notice['id']; ?>"
                                                    class="<?php echo $highlightId === 'notice-' . $notice['id'] ? 'table-highlight-row' : ''; ?>">
                                                    <td>
                                                        <div class="fw-semibold">
                                                            <?php echo fmt_date($notice['intended_move_out_date']); ?></div>
                                                        <?php if ($notice['message']): ?>
                                                            <div class="small text-muted"><?php echo h($notice['message']); ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="small text-muted">
                                                        <?php echo $notice['created_at'] ? h(date('d M Y, H:i', strtotime($notice['created_at']))) : '—'; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo status_badge($notice['status']); ?>
                                                        <?php if (in_array((int) $notice['id'], $newNoticeIds, true)): ?>
                                                            <span class="badge bg-success rounded-pill ms-1">New</span>
                                                        <?php endif; ?>
                                                        <?php if ($notice['admin_note']): ?>
                                                            <div class="small text-muted mt-1"><?php echo h($notice['admin_note']); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if (in_array($notice['status'], ['Pending', 'Acknowledged'], true)): ?>
                                                            <button type="button"
                                                                class="btn btn-sm btn-outline-<?php echo $notice['status'] === 'Acknowledged' ? 'warning' : 'secondary'; ?>"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#withdrawNoticeModal<?php echo (int) $notice['id']; ?>">
                                                                Withdraw
                                                            </button>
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

            <?php if (!empty($moveOutNotices)): ?>
                <?php foreach ($moveOutNotices as $notice): ?>
                    <?php if (in_array($notice['status'], ['Pending', 'Acknowledged'], true)): ?>
                        <div class="modal fade" id="withdrawNoticeModal<?php echo (int) $notice['id']; ?>" tabindex="-1"
                            aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <form method="post" action="tenant_deposit.php" class="modal-content moveout-modal">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="notice_id" value="<?php echo (int) $notice['id']; ?>">

                                    <div class="moveout-modal-hero">
                                        <span class="moveout-hero-icon tone-danger"><i class="fas fa-undo"></i></span>
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="moveout-hero-eyebrow">Move-Out Notice</div>
                                            <h5 class="modal-title fw-bold mb-0">Withdraw Move-Out Notice</h5>
                                            <div class="small text-muted">
                                                Your lease will remain active if you withdraw this request.
                                            </div>
                                        </div>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <div class="modal-body pt-0">
                                        <div class="moveout-summary-card mb-3">
                                            <div class="moveout-summary-grid">
                                                <div>
                                                    <span class="moveout-meta-label">Intended Date</span>
                                                    <span
                                                        class="moveout-meta-val tabular-nums"><?php echo fmt_date($notice['intended_move_out_date']); ?></span>
                                                </div>
                                                <div>
                                                    <span class="moveout-meta-label">Current Status</span>
                                                    <span class="moveout-meta-val"><?php echo status_badge($notice['status']); ?></span>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if ($notice['status'] === 'Acknowledged'): ?>
                                            <div class="moveout-impact-strip">
                                                <div class="moveout-impact-title text-warning">Already Acknowledged</div>
                                                <div class="small text-muted">
                                                    Management has already acknowledged this notice. Withdrawing it will cancel your planned
                                                    move-out and notify the property manager.
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="moveout-impact-strip">
                                                <div class="moveout-impact-title">What happens next</div>
                                                <div class="moveout-impact-items">
                                                    <span><i class="fas fa-times-circle text-danger"></i> Notice cancelled</span>
                                                    <span><i class="fas fa-bell text-primary"></i> Admin notified</span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="modal-footer border-0 pt-0">
                                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep Notice</button>
                                        <button type="submit" name="withdraw_move_out_notice" class="btn btn-danger">
                                            <i class="fas fa-undo me-1"></i> Confirm Withdrawal
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

    <?php
    $scrollTargetId = '';
    if ($highlightId !== '') {
        if (strpos($highlightId, 'req-') === 0) {
            $scrollTargetId = 'deposit-request-row-' . (int) substr($highlightId, 4);
        } elseif (strpos($highlightId, 'notice-') === 0) {
            $scrollTargetId = 'deposit-notice-row-' . (int) substr($highlightId, 7);
        }
    }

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
"
        . ($scrollTargetId !== ''
            ? "var hl = document.getElementById('" . $scrollTargetId . "'); if (hl) { hl.scrollIntoView({behavior: 'smooth', block: 'center'}); }"
            : "");

    page_footer($pageJs);