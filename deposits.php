<?php
require_once 'helpers.php';
require_admin();

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (isset($_POST['approve_deposit_request']) || isset($_POST['decline_deposit_request']))
) {
    csrf_verify();

    $requestId = (int) ($_POST['request_id'] ?? 0);
    $approve = isset($_POST['approve_deposit_request']);
    $reason = substr(clean($_POST['decline_reason'] ?? ''), 0, 255);
    $adminId = current_user_id();

    try {
        if ($requestId <= 0) {
            throw new UserError('Invalid deposit payment request.');
        }

        if (!$approve && $reason === '') {
            throw new UserError('A decline reason is required.');
        }

        $result = db_transaction(function () use ($requestId, $approve, $reason, $adminId) {
            $request = db_one(
                "SELECT id, deposit_id, tenant_id, amount, payment_date,
                        payment_method, reference_code
                 FROM deposit_payment_requests
                 WHERE id = ? AND status = 'Pending'
                 FOR UPDATE",
                'i',
                [$requestId]
            );

            if (!$request) {
                throw new UserError('This request has already been reviewed or no longer exists.');
            }

            if (!$approve) {
                db_exec(
                    "UPDATE deposit_payment_requests
                     SET status = 'Declined', reviewed_by = ?, reviewed_at = NOW(),
                         decline_reason = ?
                     WHERE id = ?",
                    'ssi',
                    [$adminId, $reason, $requestId]
                );

                return [
                    'approved' => false,
                    'tenant_id' => $request['tenant_id'],
                ];
            }

            $deposit = db_one(
                "SELECT id, amount_due, amount_paid, status
                 FROM deposits
                 WHERE id = ? AND tenant_id = ?
                 FOR UPDATE",
                'is',
                [(int) $request['deposit_id'], $request['tenant_id']]
            );

            if (!$deposit || !in_array($deposit['status'], ['Pending', 'Partial'], true)) {
                throw new UserError('This deposit can no longer receive a payment.');
            }

            $remaining = (float) $deposit['amount_due'] - (float) $deposit['amount_paid'];

            if ((float) $request['amount'] > $remaining + 0.004) {
                throw new UserError('This request exceeds the remaining deposit balance.');
            }

            $newTotal = round((float) $deposit['amount_paid'] + (float) $request['amount'], 2);
            $depositStatus = $newTotal >= (float) $deposit['amount_due'] ? 'Paid' : 'Partial';

            db_exec(
                "UPDATE deposits
                 SET amount_paid = ?, paid_date = ?, paid_at = NOW(),
                     payment_method = ?, reference_code = ?, status = ?
                 WHERE id = ?",
                'dssssi',
                [
                    $newTotal,
                    $request['payment_date'],
                    $request['payment_method'],
                    $request['reference_code'],
                    $depositStatus,
                    (int) $deposit['id'],
                ]
            );

            db_exec(
                "UPDATE deposit_payment_requests
                 SET status = 'Approved', reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ?",
                'si',
                [$adminId, $requestId]
            );

            return [
                'approved' => true,
                'tenant_id' => $request['tenant_id'],
                'amount' => (float) $request['amount'],
                'deposit_status' => $depositStatus,
            ];
        });

        if ($result['approved']) {
            log_activity('deposit_payment_approved', "Deposit request #$requestId approved.");

            notify_tenant(
                $result['tenant_id'],
                'deposit_payment_approved',
                'Your deposit payment of ' . money($result['amount'])
                . ' was approved. Deposit status: ' . $result['deposit_status'] . '.',
                'tenant_deposit.php?highlight=req-' . $requestId
            );

            flash('success', 'Deposit payment approved and applied.');
        } else {
            log_activity('deposit_payment_declined', "Deposit request #$requestId declined.");

            notify_tenant(
                $result['tenant_id'],
                'deposit_payment_declined',
                'Your deposit payment request was declined: ' . $reason,
                'tenant_deposit.php?highlight=req-' . $requestId
            );

            flash('warning', 'Deposit payment request declined.');
        }
    } catch (Throwable $e) {
        flash_exception($e, 'Review failed: ');
    }

    redirect('deposits.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_deposit'])) {
    csrf_verify();

    $depId = (int) ($_POST['deposit_id'] ?? 0);
    $amountPaid = (float) ($_POST['amount_paid'] ?? 0);
    $method = clean($_POST['payment_method'] ?? '');
    $ref = clean($_POST['reference_code'] ?? '');
    $ref = $ref === '' ? null : substr($ref, 0, 100);
    $date = clean($_POST['paid_date'] ?? '');

    try {
        if ($depId <= 0 || $amountPaid <= 0) {
            throw new UserError('Enter a valid deposit payment amount.');
        }

        if (!validate_input($date, 'date') || $date > date('Y-m-d')) {
            throw new UserError('Enter a valid payment date that is not in the future.');
        }

        if (!in_array($method, payment_methods(), true)) {
            throw new UserError('Choose a valid payment method.');
        }

        $result = db_transaction(function () use ($depId, $amountPaid, $method, $ref, $date) {
            $deposit = db_one(
                "SELECT id, amount_due, amount_paid, status
                 FROM deposits
                 WHERE id = ?
                 FOR UPDATE",
                'i',
                [$depId]
            );

            if (!$deposit) {
                throw new UserError('Deposit record not found.');
            }

            if (!in_array($deposit['status'], ['Pending', 'Partial'], true)) {
                throw new UserError('This deposit can no longer receive payments.');
            }

            $remaining = (float) $deposit['amount_due'] - (float) $deposit['amount_paid'];

            if ($amountPaid > $remaining + 0.004) {
                throw new UserError('Payment cannot exceed the remaining deposit balance of ' . money($remaining) . '.');
            }

            $newTotal = round((float) $deposit['amount_paid'] + $amountPaid, 2);
            $status = $newTotal >= (float) $deposit['amount_due'] ? 'Paid' : 'Partial';

            db_exec(
                "UPDATE deposits SET amount_paid = ?, paid_date = ?, paid_at = NOW(), payment_method = ?, reference_code = ?, status = ? WHERE id = ?",
                'dssssi',
                [$newTotal, $date, $method, $ref, $status, $depId]
            );

            return ['status' => $status];
        });

        log_activity(
            'deposit_paid',
            "Deposit #$depId updated. Paid: $amountPaid. Status: {$result['status']}"
        );

        flash('success', 'Deposit payment recorded successfully.');
    } catch (Throwable $e) {
        flash_exception($e, 'Payment failed: ');
    }

    redirect('deposits.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_refund'])) {
    csrf_verify();
    $depId = (int) ($_POST['deposit_id'] ?? 0);
    $deductions = round((float) ($_POST['deductions'] ?? 0), 2);
    $reason = clean($_POST['deduction_reason'] ?? '');
    $refMethod = clean($_POST['refund_method'] ?? 'Cash');
    $refRef = clean($_POST['refund_reference'] ?? '');
    $refRef = ($refRef === '') ? null : substr($refRef, 0, 100);
    $refDate = clean($_POST['refund_date'] ?? date('Y-m-d'));

    try {
        if ($depId <= 0) {
            throw new UserError('Deposit record not found.');
        }
        if ($deductions < 0) {
            throw new UserError('Deductions cannot be negative.');
        }
        if (!in_array($refMethod, payment_methods(), true)) {
            throw new UserError('Choose a valid refund method.');
        }
        if (!validate_input($refDate, 'date') || $refDate > date('Y-m-d')) {
            throw new UserError('Enter a valid refund date that is not in the future.');
        }

        $result = db_transaction(function () use ($depId, $deductions, $reason, $refMethod, $refRef, $refDate) {
            $dep = db_one(
                "SELECT tenant_id, amount_paid, status FROM deposits WHERE id = ? FOR UPDATE",
                'i',
                [$depId]
            );
            if (!$dep) {
                throw new UserError('Deposit record not found.');
            }
            if ($dep['status'] !== 'Awaiting Refund') {
                throw new UserError('Cannot refund: Tenant must be moved out before processing a deposit refund.');
            }

            $paidAmount = (float) $dep['amount_paid'];
            $refundAmount = round($paidAmount - $deductions, 2);

            if ($refundAmount < 0) {
                throw new UserError('Deductions cannot exceed the paid deposit amount (' . money($paidAmount) . ').');
            }

            db_exec(
                "UPDATE deposits
                 SET deductions = ?, deduction_reason = ?, refund_amount = ?, refund_date = ?,
                     refunded_at = NOW(), refund_method = ?, refund_reference = ?, status = 'Refunded'
                 WHERE id = ?",
                'dsdsssi',
                [$deductions, $reason, $refundAmount, $refDate, $refMethod, $refRef, $depId]
            );

            return [
                'tenant_id' => $dep['tenant_id'],
                'refund_amount' => $refundAmount,
            ];
        });

        log_activity('deposit_refunded', "Deposit #$depId refunded. Deductions: $deductions");
        notify_tenant($result['tenant_id'], 'deposit_refunded', 'Your deposit refund of ' . money($result['refund_amount']) . ' has been processed.');
        flash('success', 'Deposit processed and refund recorded.');
    } catch (Throwable $e) {
        flash_exception($e, 'Refund failed: ');
    }
    redirect('deposits.php');
}

$pendingDepositRequests = db_all(
    "SELECT r.id, r.amount, r.payment_date, r.payment_method, r.reference_code,
            r.notes, r.created_at, d.amount_due, d.amount_paid,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            p.property_name, p.unit_name
     FROM deposit_payment_requests r
     JOIN deposits d ON d.id = r.deposit_id
     JOIN users u ON u.id_number = r.tenant_id
     JOIN properties p ON p.id = d.property_id
     WHERE r.status = 'Pending'
     ORDER BY r.created_at ASC"
);

$deposits = db_all(
    "SELECT d.*, p.property_name, p.unit_name,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            l.status AS lease_status, l.move_out_date, l.move_out_at
     FROM deposits d
     JOIN properties p ON d.property_id = p.id
     JOIN users u ON d.tenant_id = u.id_number
     LEFT JOIN leases l ON d.lease_id = l.id
     ORDER BY
        CASE
            WHEN d.status = 'Refunded' THEN COALESCE(d.refunded_at, d.refund_date)
WHEN d.status = 'Awaiting Refund' THEN COALESCE(l.move_out_at, l.move_out_date)
WHEN d.status IN ('Paid', 'Partial') THEN COALESCE(d.paid_at, d.paid_date)
WHEN d.status = 'Pending' AND l.status = 'Ended' THEN COALESCE(l.move_out_at, l.move_out_date)
            ELSE DATE(d.created_at)
        END DESC,
        d.created_at DESC,
        d.id DESC"
);

$highlightId = (int) ($_GET['highlight'] ?? 0);

$tab = ($_GET['tab'] ?? 'pending');
if (!in_array($tab, ['pending', 'active', 'archive'], true))
    $tab = 'pending';

ob_start(); ?>
<nav class="report-seg-tabs no-print" aria-label="Deposit Views">
    <a href="deposits.php?tab=pending" class="report-seg-btn <?php echo $tab === 'pending' ? 'active' : ''; ?>">
        <i class="fas fa-hourglass-half"></i><span>Pending</span>
    </a>
    <a href="deposits.php?tab=active" class="report-seg-btn <?php echo $tab === 'active' ? 'active' : ''; ?>">
        <i class="fas fa-circle-check"></i><span>Active</span>
    </a>
    <a href="deposits.php?tab=archive" class="report-seg-btn <?php echo $tab === 'archive' ? 'active' : ''; ?>">
        <i class="fas fa-box-archive"></i><span>Archive</span>
    </a>
</nav>
<?php
$headerActions = ob_get_clean();

page_header('Security Deposits', '', [
    'subtitle' => 'Manage tenant deposits.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">

    <?php if (!empty($pendingDepositRequests)): ?>
        <div class="card border-primary shadow-sm mb-4" id="pending-deposit-requests">
            <div class="card-header bg-primary text-white d-flex justify-content-between">
                <span><i class="fas fa-hourglass-half me-2"></i>Deposit Payment Requests</span>
                <span class="badge bg-light text-primary">
                    <?php echo count($pendingDepositRequests); ?> pending
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Tenant & Property</th>
                            <th>Payment</th>
                            <th>Submitted</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingDepositRequests as $request): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        <?php echo h($request['tenant_name']); ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?php echo h($request['property_name'] . ' - ' . $request['unit_name']); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold">
                                        <?php echo money($request['amount']); ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?php echo h($request['payment_method']); ?>
                                        <?php echo $request['reference_code'] ? ' · ' . h($request['reference_code']) : ''; ?>
                                    </div>
                                </td>
                                <td>
                                    <div>
                                        <?php echo fmt_date($request['payment_date']); ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?php echo h($request['notes'] ?: 'No note'); ?>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal"
                                        data-bs-target="#approveDepositRequest<?php echo (int) $request['id']; ?>">
                                        Approve
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                        data-bs-target="#declineDepositRequest<?php echo (int) $request['id']; ?>">
                                        Decline
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>



        <?php foreach ($pendingDepositRequests as $request): ?>
            <div class="modal fade" id="approveDepositRequest<?php echo (int) $request['id']; ?>" tabindex="-1">
                <div class="modal-dialog">
                    <form method="post" action="deposits.php" class="modal-content">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="request_id" value="<?php echo (int) $request['id']; ?>">

                        <div class="modal-header bg-success text-white">
                            <h5 class="modal-title">Approve Deposit Payment</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">
                            <p class="mb-3">Confirm that you received and verified this payment:</p>

                            <div class="rounded-3 bg-light border p-3">
                                <div><strong>Tenant:</strong>
                                    <?php echo h($request['tenant_name']); ?>
                                </div>
                                <div><strong>Property:</strong>
                                    <?php echo h($request['property_name'] . ' - ' . $request['unit_name']); ?>
                                </div>
                                <div><strong>Amount:</strong>
                                    <?php echo money($request['amount']); ?>
                                </div>
                                <div><strong>Method:</strong>
                                    <?php echo h($request['payment_method']); ?>
                                </div>
                                <?php if ($request['reference_code']): ?>
                                    <div><strong>Reference:</strong>
                                        <?php echo h($request['reference_code']); ?>
                                    </div>
                                <?php endif; ?>
                                <div><strong>Payment date:</strong>
                                    <?php echo fmt_date($request['payment_date']); ?>
                                </div>
                                <div class="mt-2 text-success small">
                                    This will update the tenant’s real deposit balance and notify them.
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="approve_deposit_request" class="btn btn-success">
                                Confirm Approval
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="modal fade" id="declineDepositRequest<?php echo (int) $request['id']; ?>" tabindex="-1">
                <div class="modal-dialog">
                    <form method="post" action="deposits.php" class="modal-content">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="request_id" value="<?php echo (int) $request['id']; ?>">
                        <div class="modal-header">
                            <h5 class="modal-title">Decline Deposit Payment</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-3">You are declining this deposit payment request:</p>

                            <div class="rounded-3 bg-light border p-3 mb-3">
                                <div><strong>Tenant:</strong> <?php echo h($request['tenant_name']); ?></div>
                                <div><strong>Amount:</strong> <?php echo money($request['amount']); ?></div>
                                <div><strong>Method:</strong> <?php echo h($request['payment_method']); ?></div>
                                <?php if ($request['reference_code']): ?>
                                    <div><strong>Reference:</strong> <?php echo h($request['reference_code']); ?></div>
                                <?php endif; ?>
                            </div>

                            <label class="form-label">Reason for declining</label>
                            <textarea name="decline_reason" class="form-control" maxlength="255"
                                placeholder="Explain what the tenant needs to correct." required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="decline_deposit_request" class="btn btn-danger">Decline</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php
    // Group deposits into categories. $deposits itself is untouched, so the modal loops below still work.
    $groups = ['refund' => [], 'due' => [], 'clear' => [], 'refunded' => [], 'never_paid' => []];
    foreach ($deposits as $d) {
        $movedOut = ($d['lease_status'] === 'Ended');
        $neverPaid = ($d['status'] === 'Pending' && $movedOut);
        $d['_moved_out'] = $movedOut;
        $d['_never_paid'] = $neverPaid;

        if ($d['status'] === 'Awaiting Refund') {
            $groups['refund'][] = $d;
        } elseif ($neverPaid) {
            $groups['never_paid'][] = $d;
        } elseif ($d['status'] === 'Refunded') {
            $groups['refunded'][] = $d;
        } elseif (in_array($d['status'], ['Pending', 'Partial'], true)) {
            $groups['due'][] = $d;
        } else {
            $groups['clear'][] = $d;
        }
    }

    function deposit_tenant_cell($d)
    {
        $movedOut = $d['_moved_out'];
        $badgeClass = $movedOut ? 'bg-secondary' : 'badge-occupied';
        $icon = $movedOut ? 'fa-door-open' : 'fa-house-user';
        $label = $movedOut ? 'Moved Out' : 'Current Tenant';
        echo '<div class="fw-bold">' . h($d['tenant_name']) . '</div>';
        echo '<div class="small text-muted mb-1">' . h($d['property_name'] . ' - ' . $d['unit_name']) . '</div>';
        echo '<span class="badge ' . $badgeClass . '" style="font-size:0.62rem;"><i class="fas ' . $icon . ' me-1"></i>' . $label . '</span>';
    }

    // Auto-select tab when a highlight is present (notification deep-link)
    if ($highlightId > 0 && !isset($_GET['tab'])) {
        foreach ($deposits as $d) {
            if ((int) $d['id'] === $highlightId) {
                if ($d['status'] === 'Refunded' || $d['_never_paid'])
                    $tab = 'archive';
                elseif ($d['status'] === 'Paid' && !$d['_moved_out'])
                    $tab = 'active';
                else
                    $tab = 'pending';
                break;
            }
        }
    }

    $tabMeta = [
        'pending' => ['title' => 'Pending Deposits', 'icon' => 'fa-hourglass-half', 'note' => 'Deposits awaiting payment or refund processing.', 'empty' => 'No deposit payments or refunds pending action.'],
        'active' => ['title' => 'Active Deposits', 'icon' => 'fa-circle-check', 'note' => 'Current tenants with deposit fully settled.', 'empty' => 'No current tenants with fully paid deposits.'],
        'archive' => ['title' => 'Archived Deposits', 'icon' => 'fa-box-archive', 'note' => 'Closed deposits — refunded or never paid.', 'empty' => 'No historical deposit records.'],
    ];
    $meta = $tabMeta[$tab];
    $tabRows = [
        'pending' => array_merge($groups['due'], $groups['refund']),
        'active' => $groups['clear'],
        'archive' => array_merge($groups['refunded'], $groups['never_paid']),
    ];
    $currentRows = $tabRows[$tab];
    ?>

    <div class="bento-panel p-0 overflow-hidden">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i
                        class="fas <?php echo $meta['icon']; ?> me-2 text-primary"></i><?php echo h($meta['title']); ?>
                </h6>
                <span
                    class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo count($currentRows); ?></span>
            </div>
            <span class="small text-muted"><?php echo h($meta['note']); ?></span>
        </div>

        <?php if (empty($currentRows)): ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:56px;height:56px;">
                    <i class="fas <?php echo $meta['icon']; ?> text-primary"></i>
                </div>
                <h6 class="fw-bold mb-1">Nothing to Show</h6>
                <p class="text-muted small mb-0"><?php echo h($meta['empty']); ?></p>
            </div>
        <?php elseif ($tab === 'pending'): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tenant &amp; Property</th>
                            <th>Status</th>
                            <th class="text-end">Remaining Due</th>
                            <th class="text-end">Total Paid</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($currentRows as $d):
                            $isDue = in_array($d['status'], ['Pending', 'Partial'], true) && $d['lease_status'] !== 'Ended';
                            $remaining = (float) $d['amount_due'] - (float) $d['amount_paid'];
                            ?>
                            <tr id="deposit-row-<?php echo (int) $d['id']; ?>"
                                class="<?php echo $highlightId === (int) $d['id'] ? 'table-highlight-row' : ''; ?>">
                                <td><?php deposit_tenant_cell($d); ?></td>
                                <td>
                                    <?php if ($isDue): ?>
                                        <span class="badge badge-overdue">Payment Due</span>
                                    <?php else: ?>
                                        <span class="badge badge-due">Awaiting Refund</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end tabular-nums">
                                    <?php if ($isDue && $remaining > 0.004): ?>
                                        <span class="text-danger fw-bold"><?php echo money($remaining); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end tabular-nums"><?php echo money($d['amount_paid']); ?></td>
                                <td class="text-end">
                                    <?php if ($isDue): ?>
                                        <button class="btn btn-outline-primary btn-sm rounded-pill px-3" data-bs-toggle="modal"
                                            data-bs-target="#payModal<?php echo $d['id']; ?>">
                                            <i class="fas fa-plus me-1"></i> Record Payment
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-warning btn-sm rounded-pill px-3 fw-bold" data-bs-toggle="modal"
                                            data-bs-target="#refundModal<?php echo $d['id']; ?>">
                                            <i class="fas fa-hand-holding-usd me-1"></i> Process Refund
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($tab === 'active'): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tenant &amp; Property</th>
                            <th>Status</th>
                            <th>Paid At</th>
                            <th class="text-end">Total Paid</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($currentRows as $d): ?>
                            <tr id="deposit-row-<?php echo (int) $d['id']; ?>"
                                class="<?php echo $highlightId === (int) $d['id'] ? 'table-highlight-row' : ''; ?>">
                                <td><?php deposit_tenant_cell($d); ?></td>
                                <td><span class="badge badge-occupied">Fully Paid</span></td>
                                <td class="small text-nowrap">
                                    <?php
                                    if ($d['paid_at'])
                                        echo date('d M Y, H:i', strtotime($d['paid_at']));
                                    elseif ($d['paid_date'])
                                        echo fmt_date($d['paid_date']);
                                    else
                                        echo '—';
                                    ?>
                                </td>
                                <td class="text-end tabular-nums"><?php echo money($d['amount_paid']); ?></td>
                                <td class="text-end"><span class="text-muted small">No Action Needed</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tenant &amp; Property</th>
                            <th>Status</th>
                            <th>Closed At</th>
                            <th class="text-end">Total Paid</th>
                            <th class="text-end">Deductions</th>
                            <th class="text-end">Refunded</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($currentRows as $d):
                            $isRefunded = ($d['status'] === 'Refunded');
                            $timestamp = $isRefunded ? $d['refunded_at'] : $d['move_out_at'];
                            $fallback = $isRefunded ? $d['refund_date'] : $d['move_out_date'];
                            ?>
                            <tr id="deposit-row-<?php echo (int) $d['id']; ?>"
                                class="table-light text-muted <?php echo $highlightId === (int) $d['id'] ? 'table-highlight-row' : ''; ?>">
                                <td><?php deposit_tenant_cell($d); ?></td>
                                <td>
                                    <?php if ($isRefunded): ?>
                                        <span class="badge bg-secondary">Refunded</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border">Never Paid</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-nowrap">
                                    <?php
                                    if ($timestamp)
                                        echo date('d M Y, H:i', strtotime($timestamp));
                                    elseif ($fallback)
                                        echo fmt_date($fallback);
                                    else
                                        echo '—';
                                    ?>
                                </td>
                                <td class="text-end tabular-nums"><?php echo money($d['amount_paid']); ?></td>
                                <td class="text-end tabular-nums text-danger"><?php echo money($d['deductions'] ?? 0); ?></td>
                                <td class="text-end tabular-nums"><?php echo money($d['refund_amount'] ?? 0); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php foreach ($deposits as $d): ?>
        <?php if (($d['status'] === 'Pending' || $d['status'] === 'Partial') && $d['lease_status'] !== 'Ended'): ?>
            <div class="modal fade" id="payModal<?php echo $d['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold"><i class="fas fa-vault me-2 text-primary"></i>Record Deposit Payment
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <?php echo render_modal_flash('payModal' . $d['id']); ?>
                            <div class="alert alert-info small mb-4 border-0 rounded-3">
                                <i class="fas fa-circle-info me-2"></i>Recording payment for
                                <strong><?php echo h($d['tenant_name']); ?></strong>. <br>
                                Remaining Balance: <strong
                                    class="text-danger"><?php echo money((float) $d['amount_due'] - (float) $d['amount_paid']); ?></strong>
                            </div>
                            <form method="POST" action="deposits.php">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="deposit_id" value="<?php echo $d['id']; ?>">

                                <div class="reg-section-label"><i class="fas fa-money-bill-wave"></i> Payment Details</div>
                                <div class="row g-3 mb-2">
                                    <div class="col-md-6">
                                        <label for="dep_amount_<?php echo $d['id']; ?>" class="form-label">Amount to Pay
                                            (Kshs)</label>
                                        <input type="number" id="dep_amount_<?php echo $d['id']; ?>" name="amount_paid"
                                            class="form-control" step="0.01" min="0.01" required placeholder="0.00">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="dep_date_<?php echo $d['id']; ?>" class="form-label">Payment Date</label>
                                        <input type="date" id="dep_date_<?php echo $d['id']; ?>" name="paid_date"
                                            class="form-control" value="<?php echo date('Y-m-d'); ?>"
                                            max="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="dep_method_<?php echo $d['id']; ?>" class="form-label">Payment
                                            Method</label>
                                        <select id="dep_method_<?php echo $d['id']; ?>" name="payment_method"
                                            class="form-select deposit-method-select"
                                            data-reference-group="dep_ref_group_<?php echo $d['id']; ?>" required>
                                            <?php foreach (payment_methods() as $m): ?>
                                                <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 d-none" id="dep_ref_group_<?php echo $d['id']; ?>">
                                        <label for="dep_ref_<?php echo $d['id']; ?>" class="form-label">Reference Code</label>
                                        <input type="text" id="dep_ref_<?php echo $d['id']; ?>" name="reference_code"
                                            class="form-control" placeholder="M-Pesa or Bank Ref">
                                    </div>
                                </div>

                                <div class="modal-footer border-0 px-0 pb-0">
                                    <button type="button" class="btn btn-light rounded-pill px-4"
                                        data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" name="pay_deposit" class="btn btn-primary rounded-pill px-4 fw-bold">
                                        <i class="fas fa-check-circle me-2"></i>Confirm Payment
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>



        <?php if ($d['status'] === 'Awaiting Refund'): ?>
            <div class="modal fade" id="refundModal<?php echo $d['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Process Refund</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" action="deposits.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="deposit_id" value="<?php echo $d['id']; ?>">
                            <div class="modal-body">
                                <div class="alert alert-warning small mb-4">
                                    Total Amount actually paid: <strong
                                        class="text-dark"><?php echo money($d['amount_paid']); ?></strong>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label text-danger fw-bold">Repair Deductions (Kshs)</label>
                                    <input type="number" name="deductions" class="form-control" step="0.01" min="0" value="0.00"
                                        required>
                                    <div class="form-text">Amount to deduct for damages/repairs.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Deduction Reason</label>
                                    <textarea name="deduction_reason" class="form-control" rows="2"
                                        placeholder="e.g. Broken window..."></textarea>
                                </div>
                                <hr class="my-4">
                                <div class="mb-3">
                                    <label class="form-label">Refund Method</label>
                                    <select name="refund_method" class="form-select">
                                        <?php foreach (payment_methods() as $m): ?>
                                            <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Refund Reference</label>
                                        <input type="text" name="refund_reference" class="form-control" placeholder="Ref Code">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Refund Date</label>
                                        <input type="date" name="refund_date" class="form-control"
                                            value="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn-light rounded-pill px-4"
                                    data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="process_refund"
                                    class="btn btn-success rounded-pill px-4 fw-bold">Settle
                                    Deposit</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<?php
$depositJs = "
document.querySelectorAll('.deposit-method-select').forEach(function (select) {
    var referenceGroup = document.getElementById(select.dataset.referenceGroup);
    var referenceInput = referenceGroup.querySelector('input');

    function toggleReference() {
        var needsReference = select.value === 'M-Pesa' || select.value === 'Bank';
        referenceGroup.classList.toggle('d-none', !needsReference);
        if (!needsReference) referenceInput.value = '';
    }

    select.addEventListener('change', toggleReference);
    toggleReference();
});
";
page_footer(
    $depositJs
    . ($highlightId > 0
        ? "var hl = document.getElementById('deposit-row-" . (int) $highlightId . "'); if (hl) hl.scrollIntoView({behavior: 'smooth', block: 'center'});"
        : "")
);
?>