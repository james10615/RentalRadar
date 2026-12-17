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
    $reason = mb_substr(clean($_POST['decline_reason'] ?? ''), 0, 255, 'UTF-8');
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
            $reqRef = normalize_reference($request['reference_code']);
            try {
                with_reference_lock($reqRef, function () use ($reqRef, $requestId, $newTotal, $request, $depositStatus, $deposit) {
                    if (reference_exists($reqRef, $requestId)) {
                        throw new UserError('Transaction code already recorded.');
                    }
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
                            $reqRef,
                            $depositStatus,
                            (int) $deposit['id'],
                        ]
                    );
                });
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    throw new UserError('Transaction code already recorded.');
                }
                throw $e;
            }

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
    $rawRef = $_POST['reference_code'] ?? '';
    $date = clean($_POST['paid_date'] ?? '');
    $adminId = current_user_id();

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
        $ref = normalize_reference($rawRef);
        $result = db_transaction(function () use ($depId, $amountPaid, $method, $ref, $date, $adminId) {
            $deposit = db_one(
                "SELECT id, tenant_id, amount_due, amount_paid, status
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
            $requestId = 0;

            try {
                with_reference_lock($ref, function () use ($ref, $newTotal, $date, $method, $status, $depId, $deposit, $amountPaid, $adminId, &$requestId) {
                    if (reference_exists($ref)) {
                        throw new UserError('Transaction code already recorded.');
                    }
                    db_exec(
                        "UPDATE deposits SET amount_paid = ?, paid_date = ?, paid_at = NOW(), payment_method = ?, reference_code = ?, status = ? WHERE id = ?",
                        'dssssi',
                        [$newTotal, $date, $method, $ref, $status, $depId]
                    );
                    $requestId = (int) db_insert(
                        "INSERT INTO deposit_payment_requests
                            (deposit_id, tenant_id, amount, payment_date, payment_method, reference_code, notes, status, reviewed_by, reviewed_at)
                         VALUES (?, ?, ?, ?, ?, ?, 'Recorded by admin', 'Approved', ?, NOW())",
                        'isdssss',
                        [$depId, $deposit['tenant_id'], $amountPaid, $date, $method, $ref, $adminId]
                    );
                });
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    throw new UserError('Transaction code already recorded.');
                }
                throw $e;
            }

            return [
                'status' => $status,
                'tenant_id' => $deposit['tenant_id'],
                'request_id' => $requestId,
            ];
        });

        log_activity(
            'deposit_paid',
            "Deposit #$depId updated. Paid: $amountPaid. Status: {$result['status']}"
        );

        notify_tenant(
            $result['tenant_id'],
            'deposit_payment_recorded',
            'A deposit payment of ' . money($amountPaid)
            . ' was recorded by management. Deposit status: ' . $result['status'] . '.',
            'tenant_deposit.php?highlight=req-' . $result['request_id']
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
    $rawRefRef = $_POST['refund_reference'] ?? '';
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
        $refRef = normalize_reference($rawRefRef);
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

            try {
                with_reference_lock($refRef, function () use ($refRef, $deductions, $reason, $refundAmount, $refDate, $refMethod, $depId) {
                    if (reference_exists($refRef)) {
                        throw new UserError('Transaction code already recorded.');
                    }
                    db_exec(
                        "UPDATE deposits
                         SET deductions = ?, deduction_reason = ?, refund_amount = ?, refund_date = ?,
                             refunded_at = NOW(), refund_method = ?, refund_reference = ?, status = 'Refunded'
                         WHERE id = ?",
                        'dsdsssi',
                        [$deductions, $reason, $refundAmount, $refDate, $refMethod, $refRef, $depId]
                    );
                });
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    throw new UserError('Transaction code already recorded.');
                }
                throw $e;
            }

            return [
                'tenant_id' => $dep['tenant_id'],
                'refund_amount' => $refundAmount,
            ];
        });

        log_activity('deposit_refunded', "Deposit #$depId refunded. Deductions: $deductions");
        $refundMsg = 'Your deposit refund of ' . money($result['refund_amount']) . ' has been processed.';
        if ($deductions > 0) {
            $refundMsg .= ' Deduction: ' . money($deductions) . ($reason !== '' ? ' — Reason: ' . $reason : '') . '.';
        }
        notify_tenant($result['tenant_id'], 'deposit_refunded', $refundMsg, 'tenant_deposit.php');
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

$groups = ['refund' => [], 'due' => [], 'clear' => [], 'refunded' => [], 'never_paid' => []];
foreach ($deposits as &$d) {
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
unset($d);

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
    'pending' => [
        'title' => 'Pending Deposits',
        'icon' => 'fa-hourglass-half',
        'note' => 'Deposits awaiting payment or refund processing.',
        'empty_title' => 'No Pending Deposits',
        'empty_icon' => 'fa-hourglass-half',
        'empty_tone' => 'warning',
        'empty' => 'No deposit payments or refunds are currently awaiting action.',
    ],
    'active' => [
        'title' => 'Active Deposits',
        'icon' => 'fa-circle-check',
        'note' => 'Current tenants with deposit fully settled.',
        'empty_title' => 'No Active Deposits',
        'empty_icon' => 'fa-circle-check',
        'empty_tone' => 'success',
        'empty' => 'No current tenants have fully settled deposits yet.',
    ],
    'archive' => [
        'title' => 'Archived Deposits',
        'icon' => 'fa-box-archive',
        'note' => 'Closed deposits — refunded or never paid.',
        'empty_title' => 'No Archived Deposits',
        'empty_icon' => 'fa-box-archive',
        'empty_tone' => 'secondary',
        'empty' => 'Closed deposits that were refunded or never paid will appear here.',
    ],
];
$meta = $tabMeta[$tab];
$tabRows = [
    'pending' => array_merge($groups['due'], $groups['refund']),
    'active' => $groups['clear'],
    'archive' => array_merge($groups['refunded'], $groups['never_paid']),
];
$currentRows = $tabRows[$tab];

ob_start(); ?>
<nav class="report-seg-tabs seg-glide-tabs no-print" aria-label="Deposit Views">
    <span class="seg-glide" aria-hidden="true"></span>
    <a href="deposits.php?tab=pending" data-tab-target="#depositsPendingPane" data-tab-param="pending"
        class="report-seg-btn <?php echo $tab === 'pending' ? 'active' : ''; ?>">
        <i class="fas fa-hourglass-half"></i><span>Pending</span>
        <span class="maint-seg-count"><?php echo count($tabRows['pending']); ?></span>
    </a>
    <a href="deposits.php?tab=active" data-tab-target="#depositsActivePane" data-tab-param="active"
        class="report-seg-btn <?php echo $tab === 'active' ? 'active' : ''; ?>">
        <i class="fas fa-circle-check"></i><span>Active</span>
        <span class="maint-seg-count"><?php echo count($tabRows['active']); ?></span>
    </a>
    <a href="deposits.php?tab=archive" data-tab-target="#depositsArchivePane" data-tab-param="archive"
        class="report-seg-btn <?php echo $tab === 'archive' ? 'active' : ''; ?>">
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
        <div class="bento-panel mb-5 border-start border-4 border-warning" id="pending-deposit-requests">
            <div class="bento-panel-head">
                <div class="d-flex align-items-center gap-2">
                    <span class="rounded-circle bg-warning bg-opacity-10 d-flex align-items-center justify-content-center"
                        style="width:32px;height:32px;">
                        <i class="fas fa-clock text-warning"></i>
                    </span>
                    <h6 class="mb-0 fw-bold">Deposit Payment Requests</h6>
                    <span class="badge rounded-pill bg-danger"><?php echo count($pendingDepositRequests); ?> waiting</span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tenant</th>
                            <th>Property</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Date</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody class="align-middle">
                        <?php foreach ($pendingDepositRequests as $request):
                            $reqId = (int) $request['id']; ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?php echo h($request['tenant_name']); ?></div>
                                    <?php if (!empty($request['notes'])): ?>
                                        <div class="small text-muted"><?php echo h($request['notes']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($request['property_name'] . ' - ' . $request['unit_name']); ?></td>
                                <td class="fw-bold tabular-nums"><?php echo money($request['amount']); ?></td>
                                <td>
                                    <span><?php echo h($request['payment_method']); ?></span>
                                    <?php if (!empty($request['reference_code'])): ?>
                                        <div class="small text-muted"><?php echo h($request['reference_code']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="tabular-nums"><?php echo fmt_date($request['payment_date']); ?></td>
                                <td class="text-end">
                                    <div class="d-flex gap-2 justify-content-end">
                                        <button type="button" class="btn btn-success btn-sm rounded-pill px-3"
                                            data-bs-toggle="modal" data-bs-target="#approveDepositRequest<?php echo $reqId; ?>">
                                            <i class="fas fa-check me-1"></i> Approve
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm rounded-pill px-3"
                                            data-bs-toggle="modal" data-bs-target="#declineDepositRequest<?php echo $reqId; ?>">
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

        <?php foreach ($pendingDepositRequests as $request):
            $reqId = (int) $request['id']; ?>
            <div class="modal fade" id="approveDepositRequest<?php echo $reqId; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content moveout-modal">
                        <div class="moveout-modal-hero border-bottom">
                            <div class="moveout-hero-icon tone-success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Deposit Verification</div>
                                <h5 class="modal-title fw-bold mb-0">Approve Deposit Payment</h5>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <form method="post" action="deposits.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="request_id" value="<?php echo $reqId; ?>">

                            <div class="modal-body p-4">
                                <div class="moveout-summary-card mb-3">
                                    <div class="moveout-summary-grid">
                                        <div>
                                            <span class="moveout-meta-label">Tenant</span>
                                            <span class="moveout-meta-val"><?php echo h($request['tenant_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Amount</span>
                                            <span
                                                class="moveout-meta-val text-success tabular-nums"><?php echo money($request['amount']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Property</span>
                                            <span
                                                class="moveout-meta-val"><?php echo h($request['property_name'] . ' — ' . $request['unit_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Method &amp; Date</span>
                                            <span class="moveout-meta-val">
                                                <?php echo h($request['payment_method']); ?>
                                                <?php echo !empty($request['reference_code']) ? ' (' . h($request['reference_code']) . ')' : ''; ?>
                                                &bull; <?php echo fmt_date($request['payment_date']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="moveout-info-strip">
                                    <i class="fas fa-vault"></i>
                                    <span>Approving updates the tenant’s deposit balance and sends them a notification.</span>
                                </div>
                            </div>

                            <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light rounded-pill px-4"
                                    data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="approve_deposit_request"
                                    class="btn btn-success rounded-pill px-4 fw-semibold">
                                    <i class="fas fa-check me-2"></i>Approve Payment
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="declineDepositRequest<?php echo $reqId; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content moveout-modal">
                        <div class="moveout-modal-hero border-bottom">
                            <div class="moveout-hero-icon tone-danger">
                                <i class="fas fa-times-circle"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Deposit Verification</div>
                                <h5 class="modal-title fw-bold mb-0">Decline Deposit Payment</h5>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <form method="post" action="deposits.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="request_id" value="<?php echo $reqId; ?>">

                            <div class="modal-body p-4">
                                <div class="moveout-summary-card mb-3">
                                    <div class="moveout-summary-grid">
                                        <div>
                                            <span class="moveout-meta-label">Tenant</span>
                                            <span class="moveout-meta-val"><?php echo h($request['tenant_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Amount</span>
                                            <span
                                                class="moveout-meta-val text-danger tabular-nums"><?php echo money($request['amount']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Property</span>
                                            <span
                                                class="moveout-meta-val"><?php echo h($request['property_name'] . ' — ' . $request['unit_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Method &amp; Date</span>
                                            <span class="moveout-meta-val">
                                                <?php echo h($request['payment_method']); ?>
                                                <?php echo !empty($request['reference_code']) ? ' (' . h($request['reference_code']) . ')' : ''; ?>
                                                &bull; <?php echo fmt_date($request['payment_date']); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label for="decline_dep_reason_<?php echo $reqId; ?>"
                                        class="form-label small fw-semibold text-muted">
                                        Reason for Declining
                                    </label>
                                    <textarea id="decline_dep_reason_<?php echo $reqId; ?>" name="decline_reason"
                                        class="form-control" rows="3" maxlength="255" required
                                        placeholder="Explain what the tenant needs to correct..."></textarea>
                                    <div class="form-text">This reason will be shared with the tenant.</div>
                                </div>
                            </div>

                            <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light rounded-pill px-4"
                                    data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="decline_deposit_request"
                                    class="btn btn-danger rounded-pill px-4 fw-semibold">
                                    <i class="fas fa-times me-2"></i>Confirm Decline
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php
    function deposit_tenant_cell($d)
    {
        echo '<div class="fw-bold">' . h($d['tenant_name']) . '</div>';
        echo '<div class="small text-muted">' . h($d['property_name'] . ' - ' . $d['unit_name']) . '</div>';
    }

    function deposit_tenancy_badge($d)
    {
        $movedOut = $d['_moved_out'];
        $badgeClass = $movedOut ? 'bg-secondary' : 'badge-occupied';
        $icon = $movedOut ? 'fa-door-open' : 'fa-house-user';
        $label = $movedOut ? 'Moved Out' : 'Current Tenant';
        echo '<span class="badge ' . $badgeClass . ' text-nowrap" style="font-size:0.7rem;"><i class="fas ' . $icon . ' me-1"></i>' . $label . '</span>';
    }
    ?>

    <?php if (!empty($groups['refund'])): ?>
        <div class="alert alert-warning alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4" role="alert">
            <div class="d-flex align-items-start gap-2">
                <i class="fas fa-hand-holding-usd mt-1"></i>
                <div class="flex-grow-1">
                    <strong>Deposit Refund Reminder:</strong>
                    <?php if (count($groups['refund']) === 1):
                        $rf = $groups['refund'][0]; ?>
                        <?php echo h($rf['tenant_name']); ?> (
                        <?php echo h($rf['property_name'] . ' - ' . $rf['unit_name']); ?>)
                        has moved out and is awaiting a deposit refund of <strong>
                            <?php echo money($rf['amount_paid']); ?>
                        </strong>.
                        <button type="button" class="btn btn-sm btn-warning rounded-pill px-3 fw-bold ms-2"
                            data-bs-toggle="modal" data-bs-target="#refundModal<?php echo (int) $rf['id']; ?>">
                            Process Refund
                        </button>
                    <?php else: ?>
                        <?php echo count($groups['refund']); ?> moved-out tenants are awaiting deposit refunds:
                        <ul class="mb-0 mt-1 ps-3">
                            <?php foreach ($groups['refund'] as $rf): ?>
                                <li class="mb-1">
                                    <?php echo h($rf['tenant_name']); ?> (
                                    <?php echo h($rf['property_name'] . ' - ' . $rf['unit_name']); ?>)
                                    — <strong>
                                        <?php echo money($rf['amount_paid']); ?>
                                    </strong>
                                    <button type="button" class="btn btn-link btn-sm p-0 ms-2 fw-bold text-decoration-none"
                                        data-bs-toggle="modal" data-bs-target="#refundModal<?php echo (int) $rf['id']; ?>">
                                        Process Refund
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php foreach (['pending', 'active', 'archive'] as $paneTab):
        $paneMeta = $tabMeta[$paneTab];
        $paneRows = $tabRows[$paneTab];
        $paneId = 'deposits' . ucfirst($paneTab) . 'Pane';
        ?>
        <div id="<?php echo $paneId; ?>" class="<?php echo $tab === $paneTab ? '' : 'd-none'; ?>">
            <div class="bento-panel p-0 overflow-hidden">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold"><i
                                class="fas <?php echo $paneMeta['icon']; ?> me-2 text-primary"></i><?php echo h($paneMeta['title']); ?>
                        </h6>
                        <span
                            class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo count($paneRows); ?></span>
                    </div>
                    <span class="small text-muted"><?php echo h($paneMeta['note']); ?></span>
                </div>

                <?php if (empty($paneRows)): ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                        <div class="rounded-circle bg-<?php echo $paneMeta['empty_tone']; ?> bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:56px;height:56px;">
                            <i class="fas <?php echo $paneMeta['empty_icon']; ?> text-<?php echo $paneMeta['empty_tone']; ?>"></i>
                        </div>
                        <h6 class="fw-bold mb-1"><?php echo h($paneMeta['empty_title']); ?></h6>
                        <p class="text-muted small mb-0"><?php echo h($paneMeta['empty']); ?></p>
                    </div>
                <?php elseif ($paneTab === 'pending'): ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Tenant &amp; Property</th>
                                    <th>Tenancy</th>
                                    <th>Status</th>
                                    <th class="text-end">Remaining Due</th>
                                    <th class="text-end">Total Paid</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($paneRows as $d):
                                    $isDue = in_array($d['status'], ['Pending', 'Partial'], true) && $d['lease_status'] !== 'Ended';
                                    $remaining = (float) $d['amount_due'] - (float) $d['amount_paid'];
                                    ?>
                                    <tr id="deposit-row-<?php echo (int) $d['id']; ?>"
                                        class="<?php echo $highlightId === (int) $d['id'] ? 'table-highlight-row' : ''; ?>">
                                        <td><?php deposit_tenant_cell($d); ?></td>
                                        <td><?php deposit_tenancy_badge($d); ?></td>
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
                                                <span data-bs-toggle="tooltip" data-bs-placement="top" title="Record Payment">
                                                    <button type="button" class="btn-icon btn-icon-primary" data-bs-toggle="modal"
                                                        data-bs-target="#payModal<?php echo $d['id']; ?>" aria-label="Record Payment">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                </span>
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
                <?php elseif ($paneTab === 'active'): ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Tenant &amp; Property</th>
                                    <th>Tenancy</th>
                                    <th>Status</th>
                                    <th>Paid At</th>
                                    <th class="text-end">Total Paid</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($paneRows as $d): ?>
                                    <tr id="deposit-row-<?php echo (int) $d['id']; ?>"
                                        class="<?php echo $highlightId === (int) $d['id'] ? 'table-highlight-row' : ''; ?>">
                                        <td><?php deposit_tenant_cell($d); ?></td>
                                        <td><?php deposit_tenancy_badge($d); ?></td>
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
                <?php else:
                    $archivedByTenant = [];
                    foreach ($paneRows as $d) {
                        $tid = (string) $d['tenant_id'];
                        if (!isset($archivedByTenant[$tid])) {
                            $archivedByTenant[$tid] = [
                                'tenant_id' => $tid,
                                'tenant_name' => $d['tenant_name'],
                                'records' => [],
                                'total_paid' => 0.0,
                                'total_deductions' => 0.0,
                                'total_refunded' => 0.0,
                                'has_highlight' => false,
                            ];
                        }
                        $archivedByTenant[$tid]['records'][] = $d;
                        $archivedByTenant[$tid]['total_paid'] += (float) $d['amount_paid'];
                        $archivedByTenant[$tid]['total_deductions'] += (float) ($d['deductions'] ?? 0);
                        $archivedByTenant[$tid]['total_refunded'] += (float) ($d['refund_amount'] ?? 0);
                        if ($highlightId > 0 && (int) $d['id'] === $highlightId) {
                            $archivedByTenant[$tid]['has_highlight'] = true;
                        }
                    }
                    ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Tenant</th>
                                    <th>Records</th>
                                    <th>Latest Closed</th>
                                    <th class="text-end">Total Paid</th>
                                    <th class="text-end">Deductions</th>
                                    <th class="text-end">Refunded</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($archivedByTenant as $tGroup):
                                    $collapseId = 'archive-tenant-' . md5($tGroup['tenant_id']);
                                    $isExpanded = $tGroup['has_highlight'];
                                    $recCount = count($tGroup['records']);

                                    $firstRec = $tGroup['records'][0];
                                    $firstRefunded = ($firstRec['status'] === 'Refunded');
                                    $latestTs = $firstRefunded ? $firstRec['refunded_at'] : $firstRec['move_out_at'];
                                    $latestFb = $firstRefunded ? $firstRec['refund_date'] : $firstRec['move_out_date'];
                                    ?>
                                    <tr class="archive-tenant-row" data-bs-toggle="collapse"
                                        data-bs-target="#<?php echo $collapseId; ?>"
                                        aria-expanded="<?php echo $isExpanded ? 'true' : 'false'; ?>"
                                        aria-controls="<?php echo $collapseId; ?>">
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="fas fa-chevron-right archive-chevron text-muted small"></i>
                                                <span class="fw-bold"><?php echo h($tGroup['tenant_name']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill">
                                                <?php echo $recCount . ' ' . ($recCount === 1 ? 'record' : 'records'); ?>
                                            </span>
                                        </td>
                                        <td class="small text-nowrap text-muted">
                                            <?php
                                            if ($latestTs)
                                                echo date('d M Y, H:i', strtotime($latestTs));
                                            elseif ($latestFb)
                                                echo fmt_date($latestFb);
                                            else
                                                echo '—';
                                            ?>
                                        </td>
                                        <td class="text-end tabular-nums fw-semibold"><?php echo money($tGroup['total_paid']); ?>
                                        </td>
                                        <td class="text-end tabular-nums text-danger">
                                            <?php echo money($tGroup['total_deductions']); ?>
                                        </td>
                                        <td class="text-end tabular-nums fw-semibold">
                                            <?php echo money($tGroup['total_refunded']); ?>
                                        </td>
                                    </tr>
                                    <tr class="collapse <?php echo $isExpanded ? 'show' : ''; ?>" id="<?php echo $collapseId; ?>">
                                        <td colspan="6" class="p-0 bg-light border-bottom">
                                            <div class="ps-4 pe-3 py-2">
                                                <table class="table table-sm mb-0 bg-white rounded-3 overflow-hidden border">
                                                    <thead class="table-light">
                                                        <tr class="small text-muted">
                                                            <th>Property &amp; Unit</th>
                                                            <th>Status</th>
                                                            <th>Closed At</th>
                                                            <th class="text-end">Total Paid</th>
                                                            <th class="text-end">Deductions</th>
                                                            <th class="text-end">Refunded</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($tGroup['records'] as $d):
                                                            $isRefunded = ($d['status'] === 'Refunded');
                                                            $timestamp = $isRefunded ? $d['refunded_at'] : $d['move_out_at'];
                                                            $fallback = $isRefunded ? $d['refund_date'] : $d['move_out_date'];
                                                            ?>
                                                            <tr id="deposit-row-<?php echo (int) $d['id']; ?>"
                                                                class="text-muted <?php echo $highlightId === (int) $d['id'] ? 'table-highlight-row' : ''; ?>">
                                                                <td class="small fw-semibold text-dark">
                                                                    <?php echo h($d['property_name'] . ' - ' . $d['unit_name']); ?>
                                                                </td>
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
                                                                <td class="text-end tabular-nums small">
                                                                    <?php echo money($d['amount_paid']); ?>
                                                                </td>
                                                                <td class="text-end tabular-nums small text-danger">
                                                                    <?php echo money($d['deductions'] ?? 0); ?>
                                                                </td>
                                                                <td class="text-end tabular-nums small">
                                                                    <?php echo money($d['refund_amount'] ?? 0); ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>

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

        <?php if ($d['status'] === 'Awaiting Refund'):
            $refDepId = (int) $d['id']; ?>
            <div class="modal fade" id="refundModal<?php echo $refDepId; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="POST" action="deposits.php" class="modal-content moveout-modal">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="deposit_id" value="<?php echo $refDepId; ?>">

                        <div class="moveout-modal-hero border-bottom">
                            <span class="moveout-hero-icon tone-warning"><i class="fas fa-hand-holding-usd"></i></span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Deposit Settlement</div>
                                <h5 class="modal-title fw-bold mb-0">Process Deposit Refund</h5>
                                <div class="small text-muted text-truncate">
                                    <?php echo h($d['tenant_name'] . ' · ' . $d['property_name'] . ' - ' . $d['unit_name']); ?>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body p-4">
                            <div class="moveout-summary-card mb-3">
                                <div class="moveout-summary-grid">
                                    <div>
                                        <span class="moveout-meta-label">Deposit Held</span>
                                        <span
                                            class="moveout-meta-val tabular-nums text-primary"><?php echo money($d['amount_paid']); ?></span>
                                    </div>
                                    <div>
                                        <span class="moveout-meta-label">Moved Out</span>
                                        <span class="moveout-meta-val tabular-nums">
                                            <?php echo !empty($d['move_out_date']) ? fmt_date($d['move_out_date']) : '—'; ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-danger">Repair / Damage Deductions (Kshs)</label>
                                <input type="number" name="deductions" class="form-control" step="0.01" min="0"
                                    max="<?php echo h((float) $d['amount_paid']); ?>" value="0.00" required>
                                <div class="form-text">Leave as 0.00 to refund the full deposit held.</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold">Deduction Reason <span
                                        class="text-muted fw-normal">(optional)</span></label>
                                <textarea name="deduction_reason" class="form-control" rows="2"
                                    placeholder="e.g. Broken window, repainting, unpaid utilities..."></textarea>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Refund Method</label>
                                    <select name="refund_method" class="form-select deposit-method-select"
                                        data-reference-group="refundRefGroup<?php echo $refDepId; ?>">
                                        <?php foreach (payment_methods() as $m): ?>
                                            <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Refund Date</label>
                                    <input type="date" name="refund_date" class="form-control"
                                        value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                <div class="col-12" id="refundRefGroup<?php echo $refDepId; ?>">
                                    <label class="form-label small fw-bold">Refund Reference</label>
                                    <input type="text" name="refund_reference" class="form-control"
                                        placeholder="e.g. M-Pesa / Bank transaction code">
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-light rounded-pill px-4"
                                data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="process_refund" class="btn btn-success rounded-pill px-4 fw-bold">
                                <i class="fas fa-check me-1"></i> Settle &amp; Refund Deposit
                            </button>
                        </div>
                    </form>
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