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
        $tenantId = db_value("SELECT tenant_id FROM deposits WHERE id = ?", 'i', [$depId]);
        notify_tenant($tenantId, 'deposit_refunded', 'Your deposit refund of ' . money($refundAmount) . ' has been processed.');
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

$highlightId = (int) ($_GET['highlight'] ?? 0);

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

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Security Deposits</h4>
            <p class="text-muted small mb-0">Manage tenant deposits.</p>
        </div>
    </div>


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

    $sections = [
        'refund' => ['title' => 'Awaiting Refund', 'icon' => 'fa-hand-holding-usd', 'badge' => 'bg-warning text-dark', 'note' => 'Tenant moved out - refund needs to be processed.'],
        'due' => ['title' => 'Deposit Payment Due', 'icon' => 'fa-exclamation-circle', 'badge' => 'bg-danger', 'note' => 'Current tenants who still owe part or all of their deposit.'],
        'clear' => ['title' => 'Active & Fully Paid', 'icon' => 'fa-circle-check', 'badge' => 'bg-success', 'note' => 'Current tenants with deposit fully settled.'],
        'refunded' => ['title' => 'Refunded', 'icon' => 'fa-box-archive', 'badge' => 'bg-secondary', 'note' => 'Closed - deposit was refunded after move-out.'],
        'never_paid' => ['title' => 'Moved Out - Never Paid', 'icon' => 'fa-ban', 'badge' => 'bg-light text-muted border', 'note' => 'Tenant moved out without ever paying a deposit. No action needed.'],
    ];

    $anyData = false;
    foreach ($sections as $key => $s):
        $rows = $groups[$key];
        if (empty($rows))
            continue;
        $anyData = true;
        ?>
        <div class="card table-card deposit-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i
                        class="fas <?php echo $s['icon']; ?> me-2 text-primary"></i><?php echo h($s['title']); ?>
                </h5>
                <span class="badge <?php echo $s['badge']; ?> rounded-pill"><?php echo count($rows); ?></span>
            </div>
            <div class="px-3 pt-3 small text-muted"><?php echo h($s['note']); ?></div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tenant & Property</th>
                            <?php if ($key === 'due'): ?>
                                <th>Remaining Due</th>
                                <th>Total Paid</th>
                            <?php elseif ($key === 'clear' || $key === 'refund'): ?>
                                <th>Total Paid</th>
                            <?php elseif ($key === 'refunded'): ?>
                                <th>Total Paid</th>
                                <th>Deductions</th>
                                <th>Refunded</th>
                            <?php endif; ?>
                            <?php if ($key !== 'never_paid'): ?>
                                <th class="text-end">Actions</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $d):
                            $remainingDue = (float) $d['amount_due'] - (float) $d['amount_paid'];
                            $rowClass = ($d['status'] === 'Refunded' || $d['_never_paid']) ? 'table-light text-muted' : '';
                            $rowClass .= ($highlightId === (int) $d['id']) ? ' table-highlight-row' : '';
                            $rowClass .= ($i >= 5) ? ' d-none deposit-extra' : '';
                            ?>
                            <tr id="deposit-row-<?php echo (int) $d['id']; ?>" class="<?php echo trim($rowClass); ?>">
                                <td><?php deposit_tenant_cell($d); ?></td>

                                <?php if ($key === 'due'): ?>
                                    <td class="text-nowrap">
                                        <?php if ($remainingDue <= 0): ?>
                                            <span class="text-success fw-bold">Clear</span>
                                        <?php else: ?>
                                            <span class="text-danger fw-bold"><?php echo money($remainingDue); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap"><?php echo money($d['amount_paid']); ?></td>
                                <?php elseif ($key === 'clear' || $key === 'refund'): ?>
                                    <td class="text-nowrap"><?php echo money($d['amount_paid']); ?></td>
                                <?php elseif ($key === 'refunded'): ?>
                                    <td class="text-nowrap"><?php echo money($d['amount_paid']); ?></td>
                                    <td class="text-nowrap text-danger fw-medium"><?php echo money($d['deductions']); ?></td>
                                    <td class="text-nowrap"><?php echo money($d['refund_amount']); ?></td>
                                <?php endif; ?>

                                <?php if ($key === 'due'): ?>
                                    <td class="text-end">
                                        <button class="btn btn-outline-primary btn-sm rounded-pill px-3" data-bs-toggle="modal"
                                            data-bs-target="#payModal<?php echo $d['id']; ?>">
                                            <i class="fas fa-plus me-1"></i> Record Payment
                                        </button>
                                    </td>
                                <?php elseif ($key === 'refund'): ?>
                                    <td class="text-end">
                                        <button class="btn btn-warning btn-sm rounded-pill px-3 fw-bold" data-bs-toggle="modal"
                                            data-bs-target="#refundModal<?php echo $d['id']; ?>">
                                            <i class="fas fa-hand-holding-usd me-1"></i> Process Refund
                                        </button>
                                    </td>
                                <?php elseif ($key === 'clear'): ?>
                                    <td class="text-end"><span class="text-muted small">No Action Needed</span></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($rows) > 5): ?>
                <div class="text-center py-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-4 deposit-toggle-btn">
                        Show <?php echo count($rows) - 5; ?> more
                    </button>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php if (!$anyData): ?>
        <div class="card table-card text-center py-5 text-muted">No deposit records found.</div>
    <?php endif; ?>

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
                                            class="form-select" required>
                                            <?php foreach (payment_methods() as $m): ?>
                                                <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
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
$toggleJs = "
document.querySelectorAll('.deposit-toggle-btn').forEach(function (btn) {
    var moreLabel = btn.textContent;
    btn.addEventListener('click', function () {
        var rows = btn.closest('.card').querySelectorAll('.deposit-extra');
        var willShow = rows.length && rows[0].classList.contains('d-none');
        rows.forEach(function (el) { el.classList.toggle('d-none', !willShow); });
        btn.textContent = willShow ? 'Show less' : moreLabel;
    });
});
";
page_footer(
    $toggleJs
    . ($highlightId > 0
        ? "var hl = document.getElementById('deposit-row-" . (int) $highlightId . "'); if (hl) { var hlExtra = hl.classList.contains('deposit-extra'); if (hlExtra) { hl.classList.remove('d-none'); var btn = hl.closest('.card').querySelector('.deposit-toggle-btn'); if (btn) btn.textContent = 'Show less'; } hl.scrollIntoView({behavior: 'smooth', block: 'center'}); }"
        : "")
);
?>