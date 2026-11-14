<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_deposit'])) {
    csrf_verify();
    $depId = (int) ($_POST['deposit_id'] ?? 0);
    $amountPaid = (float) ($_POST['amount_paid'] ?? 0);
    $method = clean($_POST['payment_method'] ?? 'Cash');
    $ref = clean($_POST['reference_code'] ?? '');
    $ref = ($ref === '') ? null : $ref;
    $date = clean($_POST['paid_date'] ?? date('Y-m-d'));

    try {
        $dep = db_one("SELECT amount_due, amount_paid FROM deposits WHERE id = ?", 'i', [$depId]);
        if (!$dep)
            throw new UserError('Deposit record not found.');

        $newTotalPaid = (float) $dep['amount_paid'] + $amountPaid;
        $dueAmount = (float) $dep['amount_due'];
        $status = ($newTotalPaid >= $dueAmount) ? 'Paid' : 'Partial';

        db_exec(
            "UPDATE deposits SET amount_paid = ?, paid_date = ?, payment_method = ?, reference_code = ?, status = ? WHERE id = ?",
            'dssssi',
            [$newTotalPaid, $date, $method, $ref, $status, $depId]
        );

        log_activity('deposit_paid', "Deposit #$depId updated. Paid: $amountPaid. Status: $status");
        flash('success', 'Deposit payment recorded successfully.');
    } catch (Throwable $e) {
        flash_exception($e, 'Payment failed: ');
    }
    redirect('deposits.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_refund'])) {
    csrf_verify();
    $depId = (int) ($_POST['deposit_id'] ?? 0);
    $deductions = (float) ($_POST['deductions'] ?? 0);
    $reason = clean($_POST['deduction_reason'] ?? '');
    $refMethod = clean($_POST['refund_method'] ?? 'Cash');
    $refRef = clean($_POST['refund_reference'] ?? '');
    $refRef = ($refRef === '') ? null : $refRef;
    $refDate = clean($_POST['refund_date'] ?? date('Y-m-d'));

    try {
        $dep = db_one("SELECT amount_paid, status FROM deposits WHERE id = ?", 'i', [$depId]);
        if (!$dep)
            throw new UserError('Deposit record not found.');

        if ($dep['status'] !== 'Awaiting Refund') {
            throw new UserError('Cannot refund: Tenant must be moved out before processing a deposit refund.');
        }

        $paidAmount = (float) $dep['amount_paid'];
        $refundAmount = $paidAmount - $deductions;

        if ($refundAmount < 0) {
            throw new UserError('Deductions cannot exceed the paid deposit amount (' . money($paidAmount) . ').');
        }

        db_exec(
            "UPDATE deposits SET deductions = ?, deduction_reason = ?, refund_amount = ?, refund_date = ?, refund_method = ?, refund_reference = ?, status = 'Refunded' WHERE id = ?",
            'dsdsssi',
            [$deductions, $reason, $refundAmount, $refDate, $refMethod, $refRef, $depId]
        );

        log_activity('deposit_refunded', "Deposit #$depId refunded. Deductions: $deductions");
        flash('success', 'Deposit processed and refund recorded.');
    } catch (Throwable $e) {
        flash_exception($e, 'Refund failed: ');
    }
    redirect('deposits.php');
}


$deposits = db_all(
    "SELECT d.*, p.property_name, p.unit_name, CONCAT(u.first_name, ' ', u.surname) AS tenant_name, l.status AS lease_status
     FROM deposits d
     JOIN properties p ON d.property_id = p.id
     JOIN users u ON d.tenant_id = u.id_number
     LEFT JOIN leases l ON d.lease_id = l.id
     ORDER BY d.created_at DESC"
);

page_header('');
?>


<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Security Deposits</h4>
            <p class="text-muted small mb-0">Manage tenant deposits. <span class="text-primary fw-bold">Awaiting
                    Refund</span> indicates a moved-out tenant.</p>
        </div>
    </div>

    <div class="card table-card">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-vault me-2 text-primary"></i>Deposit Ledger</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Tenant & Property</th>
                        <th>Remaining Due</th>
                        <th>Total Paid</th>
                        <th>Deductions</th>
                        <th>Status</th>
                        <th>Refunded</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($deposits)) { ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">No deposit records found.</td>
                        </tr>
                    <?php } else {
                        foreach ($deposits as $d) {
                            $remainingDue = (float) $d['amount_due'] - (float) $d['amount_paid'];
                            $movedOut = ($d['lease_status'] === 'Ended');
                            $neverPaid = ($d['status'] === 'Pending' && $movedOut);
                            $rowClass = ($d['status'] === 'Refunded' || $neverPaid) ? 'table-light text-muted' : '';
                            ?>
                            <tr class="<?php echo $rowClass; ?>">
                                <td>
                                    <div class="fw-bold"><?php echo h($d['tenant_name']); ?></div>
                                    <div class="small text-muted">
                                        <?php echo h($d['property_name'] . ' - ' . $d['unit_name']); ?>
                                        <?php if ($movedOut): ?>
                                            <span class="badge bg-secondary ms-1" style="font-size:0.6rem;">
                                                <i class="fas fa-door-open me-1"></i>Moved Out
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($neverPaid): ?>
                                        <span
                                            class="text-muted small text-decoration-line-through"><?php echo money($remainingDue); ?></span>
                                    <?php elseif ($remainingDue <= 0): ?>
                                        <span
                                            class="<?php echo $d['status'] === 'Refunded' ? 'text-muted' : 'text-success'; ?> fw-bold">Clear</span>
                                    <?php else: ?>
                                        <span class="text-danger fw-bold"><?php echo money($remainingDue); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo money($d['amount_paid']); ?></td>
                                <td class="<?php echo $movedOut ? 'text-danger fw-medium' : 'text-muted small'; ?>">
                                    <?php echo $movedOut ? money($d['deductions']) : 'Not applicable yet'; ?>
                                </td>
                                <td>
                                    <?php if ($neverPaid): ?>
                                        <span class="badge bg-light text-muted border"><i class="fas fa-ban me-1"></i>Never
                                            Paid</span>
                                    <?php else: ?>
                                        <?php echo status_badge($d['status']); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo money($d['refund_amount']); ?></td>
                                <td class="text-end">
                                    <?php if ($d['status'] === 'Pending' && $d['lease_status'] === 'Ended') { ?>
                                        <span class="text-muted small"><i class="fas fa-circle-info me-1"></i>Tenant moved out -
                                            deposit was never paid</span>
                                    <?php } elseif ($d['status'] === 'Pending' || $d['status'] === 'Partial') { ?>
                                        <button class="btn btn-outline-primary btn-sm rounded-pill px-3" data-bs-toggle="modal"
                                            data-bs-target="#payModal<?php echo $d['id']; ?>">
                                            <i class="fas fa-plus me-1"></i> Record Payment
                                        </button>
                                    <?php } elseif ($d['status'] === 'Awaiting Refund') { ?>
                                        <button class="btn btn-warning btn-sm rounded-pill px-3 fw-bold" data-bs-toggle="modal"
                                            data-bs-target="#refundModal<?php echo $d['id']; ?>">
                                            <i class="fas fa-hand-holding-usd me-1"></i> Process Refund
                                        </button>
                                    <?php } else { ?>
                                        <span class="text-muted small">No Action Needed</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php }
                    } ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php foreach ($deposits as $d): ?>
        <?php if (($d['status'] === 'Pending' || $d['status'] === 'Partial') && $d['lease_status'] !== 'Ended'): ?>
            <div class="modal fade" id="payModal<?php echo $d['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Record Deposit Payment</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" action="deposits.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="deposit_id" value="<?php echo $d['id']; ?>">
                            <div class="modal-body">
                                <div class="alert alert-info small mb-4">
                                    Recording payment for <strong><?php echo h($d['tenant_name']); ?></strong>. <br>
                                    Remaining Balance: <strong
                                        class="text-danger"><?php echo money((float) $d['amount_due'] - (float) $d['amount_paid']); ?></strong>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Amount to Pay (Kshs)</label>
                                    <input type="number" name="amount_paid" class="form-control" step="0.01" min="0.01" required
                                        placeholder="0.00">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Payment Method</label>
                                    <select name="payment_method" class="form-select" required>
                                        <?php foreach (payment_methods() as $m): ?>
                                            <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Reference Code</label>
                                    <input type="text" name="reference_code" class="form-control"
                                        placeholder="M-Pesa or Bank Ref">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Payment Date</label>
                                    <input type="date" name="paid_date" class="form-control"
                                        value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn-light rounded-pill px-4"
                                    data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="pay_deposit"
                                    class="btn btn-primary rounded-pill px-4 fw-bold">Confirm Payment</button>
                            </div>
                        </form>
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
                                    class="btn btn-success rounded-pill px-4 fw-bold">Settle Deposit</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<?php page_footer(); ?>