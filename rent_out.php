<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rent_out_property'])) {
    csrf_verify();
    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $tenantId = clean($_POST['tenant_id'] ?? '');
    $moveIn = clean($_POST['move_in_date'] ?? '');
    $months = 0;
    $taxRate = (float) ($_POST['tax_rate'] ?? DEFAULT_TAX_RATE);

    $firstPaid = !empty($_POST['first_month_paid']);
    $rentMethod = clean($_POST['rent_method'] ?? 'Cash');
    $rentRef = clean($_POST['rent_reference'] ?? '');
    $rentRef = ($rentRef === '') ? null : $rentRef;
    $rentDate = clean($_POST['rent_payment_date'] ?? '');
    if ($rentDate === '') {
        $rentDate = date('Y-m-d');
    }

    $depositPaid = !empty($_POST['deposit_paid']);
    $depAmountInput = (float) ($_POST['dep_amount'] ?? 0);
    $depMethod = clean($_POST['dep_method'] ?? 'Cash');
    $depRef = clean($_POST['dep_reference'] ?? '');
    $depRef = ($depRef === '') ? null : $depRef;
    $depDate = clean($_POST['dep_payment_date'] ?? '');
    if ($depDate === '') {
        $depDate = date('Y-m-d');
    }

    try {
        if ($propertyId <= 0 || $tenantId === '') {
            throw new UserError('Please select a property and a tenant.');
        }
        if (!validate_input($moveIn, 'date')) {
            throw new UserError('Invalid move-in date.');
        }
        if ($taxRate < 0 || $taxRate > 100) {
            throw new UserError('Invalid tax rate.');
        }
        if (!$firstPaid) {
            throw new UserError('First month\'s rent must be collected before renting out.');
        }

        $result = db_transaction(function () use ($propertyId, $tenantId, $moveIn, $months, $taxRate, $firstPaid, $rentMethod, $rentRef, $rentDate, $depositPaid, $depMethod, $depRef, $depDate, $depAmountInput) {
            $prop = db_one("SELECT id, rent, deposit FROM properties WHERE id = ? AND is_occupied = 'un-occupied' FOR UPDATE", 'i', [$propertyId]);
            if (!$prop) {
                throw new UserError('That property is no longer available.');
            }
            if ((int) db_value("SELECT COUNT(*) FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$tenantId]) === 0) {
                throw new UserError('Selected tenant does not exist.');
            }
            if ((int) db_value("SELECT COUNT(*) FROM leases WHERE tenant_id = ? AND status = 'Active'", 's', [$tenantId]) > 0) {
                throw new UserError('This tenant already has an active lease on another property.');
            }
            $unrefunded = db_one(
                "SELECT id, amount_paid FROM deposits WHERE tenant_id = ? AND status = 'Awaiting Refund' ORDER BY id DESC LIMIT 1",
                's',
                [$tenantId]
            );
            if ($unrefunded) {
                throw new UserError('Cannot start a new lease: this tenant has an unsettled deposit of ' . money($unrefunded['amount_paid']) . ' awaiting refund in Deposits.');
            }
            $wasInactive = ((int) db_value("SELECT is_active = 0 FROM users WHERE id_number = ?", 's', [$tenantId])) === 1;
            db_exec("UPDATE users SET is_active = 1 WHERE id_number = ? AND role = 'tenant'", 's', [$tenantId]);
            if ($wasInactive) {
                db_exec("DELETE FROM login_attempts WHERE id_number = ?", 's', [$tenantId]);
            }

            $rent = (float) $prop['rent'];
            $depositAmt = (float) $prop['deposit'];
            $endDate = null;

            $leaseId = db_insert(
                "INSERT INTO leases (property_id, tenant_id, start_date, end_date, monthly_rent, status) VALUES (?, ?, ?, ?, ?, 'Active')",
                'isssd',
                [$propertyId, $tenantId, $moveIn, $endDate, $rent]
            );

            if ($depositPaid && $depositAmt > 0) {
                if ($depAmountInput <= 0 || $depAmountInput > $depositAmt + 0.004) {
                    throw new UserError('Deposit amount must be between 0.01 and ' . money($depositAmt) . '.');
                }
                $depPaidAmt = min($depAmountInput, $depositAmt);
                $depStatus = ($depPaidAmt + 0.004 >= $depositAmt) ? 'Paid' : 'Partial';
            } elseif ($depositPaid) {
                $depPaidAmt = 0;
                $depStatus = 'Paid';
            } else {
                $depPaidAmt = 0;
                $depStatus = 'Pending';
            }
            db_insert(
                "INSERT INTO deposits (lease_id, property_id, tenant_id, amount_due, amount_paid, paid_date, payment_method, reference_code, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'iisddssss',
                [$leaseId, $propertyId, $tenantId, $depositAmt, $depPaidAmt, $depDate, $depMethod, $depRef, $depStatus]
            );

            db_exec(
                "UPDATE properties SET tenant_id = ?, move_in_date = ?, rent_due_date = ?, is_occupied = 'occupied' WHERE id = ?",
                'sssi',
                [$tenantId, $moveIn, $moveIn, $propertyId]
            );

            $receiptId = null;
            if ($firstPaid) {
                $pay = record_payment($propertyId, $rent, $taxRate, $rentMethod, $rentRef, $rentDate, 'First month');
                $receiptId = $pay['receipt_id'];
            }

            db_exec(
                "UPDATE tenant_notifications SET is_read = 1 WHERE tenant_id = ? AND is_read = 0",
                's',
                [$tenantId]
            );
            db_exec(
                "UPDATE maintenance_requests SET tenant_seen = 1 WHERE tenant_id = ? AND tenant_seen = 0",
                's',
                [$tenantId]
            );

            return ['lease_id' => $leaseId, 'receipt_id' => $receiptId, 'reactivated' => $wasInactive];
        });

        log_activity('tenancy_started', 'Property ' . $propertyId . ', tenant ' . $tenantId);

        if (!empty($result['reactivated'])) {
            log_activity('tenant_reactivated', 'Tenant ' . $tenantId . ' reactivated via rent-out');
            flash('success', 'Property rented out successfully. This tenant account has been reactivated — they keep signing in with their existing password.');
        } else {
            flash('success', 'Property rented out successfully.');
        }
    } catch (Throwable $e) {
        flash_exception($e, 'Rent out failed: ');
    }
    redirect('rent_out.php');
}

$properties = db_all("SELECT id, property_name, unit_name, property_type, rent, deposit FROM properties WHERE is_occupied = 'un-occupied' ORDER BY property_name, unit_name");
$tenants = db_all(
    "SELECT u.id_number, u.first_name, u.surname, u.lastname, u.phone_no, u.is_active,
            (SELECT d.id FROM deposits d WHERE d.tenant_id = u.id_number AND d.status = 'Awaiting Refund' ORDER BY d.id DESC LIMIT 1) AS unrefunded_deposit_id,
            (SELECT COALESCE(SUM(d.amount_paid), 0) FROM deposits d WHERE d.tenant_id = u.id_number AND d.status = 'Awaiting Refund') AS unrefunded_deposit_amt,
            (SELECT CONCAT(p2.property_name, ' - ', p2.unit_name, ': ',
                    TRIM(SUBSTRING(l2.notes, LOCATE('Arrears at move-out:', l2.notes) + LENGTH('Arrears at move-out:'))))
             FROM leases l2
             JOIN properties p2 ON p2.id = l2.property_id
             WHERE l2.tenant_id = u.id_number AND l2.status = 'Ended'
               AND l2.notes LIKE '%Arrears at move-out:%'
               AND l2.notes NOT LIKE '%Arrears at move-out:%Collected:%'
             ORDER BY COALESCE(l2.move_out_at, l2.move_out_date) DESC, l2.id DESC
             LIMIT 1) AS past_arrears_info,
            (SELECT COUNT(*) FROM leases l3 WHERE l3.tenant_id = u.id_number AND l3.status = 'Ended') AS past_lease_count,
            (SELECT MAX(COALESCE(l3.move_out_at, l3.move_out_date)) FROM leases l3 WHERE l3.tenant_id = u.id_number AND l3.status = 'Ended') AS last_moveout,
            (SELECT CONCAT(p4.property_name, ' - ', p4.unit_name, ': ', d4.deduction_reason)
             FROM deposits d4
             JOIN leases l4 ON l4.id = d4.lease_id
             JOIN properties p4 ON p4.id = d4.property_id
             WHERE d4.tenant_id = u.id_number AND d4.deductions > 0
             ORDER BY COALESCE(d4.refunded_at, d4.refund_date) DESC, d4.id DESC
             LIMIT 1) AS past_deduction_info,
            (SELECT d4.deductions FROM deposits d4
             WHERE d4.tenant_id = u.id_number AND d4.deductions > 0
             ORDER BY COALESCE(d4.refunded_at, d4.refund_date) DESC, d4.id DESC
             LIMIT 1) AS past_deduction_amt
     FROM users u
     WHERE u.role = 'tenant'
       AND u.id_number NOT IN (SELECT tenant_id FROM leases WHERE status = 'Active')
     ORDER BY (u.is_active = 0), u.first_name, u.surname"
);
$today = date('Y-m-d');
$preselectedTenant = clean($_GET['tenant_id'] ?? '');

page_header('Rent Out Property', '', [
    'subtitle' => 'Assign a vacant unit, review tenant history, and collect initial payments.',
]);
?>

<style>
.tenant-history-strip {
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #f1f5f9;
}
.tenant-history-tile {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 10px 14px;
    border-radius: 12px;
    font-size: 0.82rem;
    line-height: 1.4;
    border: 1px solid transparent;
    height: 100%;
}
.tenant-history-tile .tile-icon {
    width: 28px;
    height: 28px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 0.8rem;
}
.tenant-history-tile.tone-info {
    background: #eff6ff;
    border-color: #bfdbfe;
    color: #1e40af;
}
.tenant-history-tile.tone-info .tile-icon {
    background: #dbeafe;
    color: #1d4ed8;
}
.tenant-history-tile.tone-warning {
    background: #fffbeb;
    border-color: #fde68a;
    color: #92400e;
}
.tenant-history-tile.tone-warning .tile-icon {
    background: #fef3c7;
    color: #d97706;
}
.tenant-history-tile.tone-danger {
    background: #fef2f2;
    border-color: #fecaca;
    color: #991b1b;
}
.tenant-history-tile.tone-danger .tile-icon {
    background: #fee2e2;
    color: #dc2626;
}
.payment-card-toggle {
    transition: border-color 0.18s ease, box-shadow 0.18s ease;
}
.payment-card-toggle.is-active-success {
    border-color: #bbf7d0;
}
.payment-card-toggle.is-active-primary {
    border-color: #bfdbfe;
    box-shadow: 0 8px 20px -12px rgba(37, 99, 235, 0.2);
}
.payment-card-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 14px;
    border-radius: 12px;
    background: #f0fdf4;
    border: 1px solid #dcfce7;
}
.payment-banner-label {
    display: block;
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
}
.dep-pending-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 20px 16px;
    border-radius: 14px;
    background: #f8fafc;
    border: 1.5px dashed #cbd5e1;
    min-height: 140px;
}
.dep-pending-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #eff6ff;
    color: #2563eb;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.9rem;
}
.summary-tax-editor {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 10px 12px;
}
</style>

<div class="container-fluid px-0 dash-modern">
    <?php if (count($properties) === 0): ?>
        <div class="bento-panel text-center py-5">
            <div class="rounded-circle bg-primary bg-opacity-10 d-inline-flex align-items-center justify-content-center mb-3" style="width:60px;height:60px;">
                <i class="fas fa-building-circle-exclamation fa-lg text-primary"></i>
            </div>
            <h5 class="fw-bold mb-1">No Vacant Units Available</h5>
            <p class="text-muted small mb-3">All properties are currently occupied. Add a new unit to start a lease.</p>
            <a href="properties.php" class="btn btn-primary rounded-pill px-4">Go to Properties</a>
        </div>
    <?php elseif (count($tenants) === 0): ?>
        <div class="bento-panel text-center py-5">
            <div class="rounded-circle bg-primary bg-opacity-10 d-inline-flex align-items-center justify-content-center mb-3" style="width:60px;height:60px;">
                <i class="fas fa-user-plus fa-lg text-primary"></i>
            </div>
            <h5 class="fw-bold mb-1">No Eligible Tenants</h5>
            <p class="text-muted small mb-3">Every registered tenant already has an active lease.</p>
            <a href="tenant_registration.php" class="btn btn-primary rounded-pill px-4">Register Tenant</a>
        </div>
    <?php else: ?>
        <form action="rent_out.php" method="POST" id="rentOutForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="lease_months" value="0">

            <div class="row g-4 align-items-start">
                <div class="col-12 col-xl-8">
                    <div class="bento-panel mb-4">
                        <div class="bento-panel-head border-bottom pb-3 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="bento-kpi-icon tone-primary"><i class="fas fa-file-signature"></i></span>
                                <div>
                                    <h6 class="mb-0 fw-bold">1. Property, Tenant &amp; Move-In</h6>
                                    <small class="text-muted">Open-ended tenancy — select unit, tenant, and move-in date</small>
                                </div>
                            </div>
                            <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3">
                                <?php echo count($properties); ?> vacant
                            </span>
                        </div>

                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label for="propertySelect" class="form-label small fw-semibold text-muted text-uppercase">Property &amp; Unit</label>
                                <select class="form-select" name="property_id" id="propertySelect" required>
                                    <option value="" disabled selected>Select vacant property...</option>
                                    <?php foreach ($properties as $p): ?>
                                        <option value="<?php echo (int) $p['id']; ?>"
                                            data-name="<?php echo h($p['property_name'] . ' · ' . $p['unit_name'] . (!empty($p['property_type']) ? ' (' . $p['property_type'] . ')' : '')); ?>"
                                            data-rent="<?php echo (float) $p['rent']; ?>"
                                            data-deposit="<?php echo (float) $p['deposit']; ?>">
                                            <?php echo h($p['property_name'] . ' - ' . $p['unit_name'] . (!empty($p['property_type']) ? ' · ' . $p['property_type'] : '') . ' (' . money($p['rent']) . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="tenantSelect" class="form-label small fw-semibold text-muted text-uppercase">Tenant</label>
                                <select class="form-select" name="tenant_id" id="tenantSelect" required>
                                    <option value="" disabled <?php echo $preselectedTenant === '' ? 'selected' : ''; ?>>Select tenant...</option>
                                    <?php foreach ($tenants as $t):
                                        $fullName = trim($t['first_name'] . ' ' . $t['surname'] . ' ' . $t['lastname']);
                                        $unrefAmt = (float) ($t['unrefunded_deposit_amt'] ?? 0);
                                        $unrefId = (int) ($t['unrefunded_deposit_id'] ?? 0);
                                        $pastArrears = trim((string) ($t['past_arrears_info'] ?? ''));
                                        $pastLeaseCount = (int) ($t['past_lease_count'] ?? 0);
                                        $lastMoveout = $t['last_moveout'] ?? null;
                                        $returningLabel = $pastLeaseCount > 0
                                            ? $pastLeaseCount . ' previous lease(s)' . ($lastMoveout ? ', last ended ' . date('d M Y', strtotime($lastMoveout)) : '')
                                            : '';
                                        $pastDeductionAmt = (float) ($t['past_deduction_amt'] ?? 0);
                                        $pastDeductionInfo = trim((string) ($t['past_deduction_info'] ?? ''));
                                        $deductionLabel = $pastDeductionAmt > 0
                                            ? $pastDeductionInfo . ' (' . money($pastDeductionAmt) . ' deducted)'
                                            : '';
                                        ?>
                                        <option value="<?php echo h($t['id_number']); ?>"
                                            data-name="<?php echo h($fullName); ?>"
                                            data-unrefunded-id="<?php echo $unrefId; ?>"
                                            data-unrefunded-amt="<?php echo h($unrefAmt > 0 ? money($unrefAmt) : ''); ?>"
                                            data-past-arrears="<?php echo h($pastArrears); ?>"
                                            data-returning="<?php echo h($returningLabel); ?>"
                                            data-past-deduction="<?php echo h($deductionLabel); ?>"
                                            <?php echo $preselectedTenant === $t['id_number'] ? 'selected' : ''; ?>>
                                            <?php echo h($fullName . ' (' . $t['phone_no'] . ')'); ?>
                                            <?php echo $t['is_active'] ? '' : ' - Inactive (will reactivate)'; ?>
                                            <?php echo $pastLeaseCount > 0 ? ' [Returning]' : ''; ?>
                                            <?php echo $unrefAmt > 0 ? ' [Unrefunded Deposit]' : ''; ?>
                                            <?php echo $pastArrears !== '' ? ' [Past Arrears]' : ''; ?>
                                            <?php echo $deductionLabel !== '' ? ' [Prior Deduction]' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label for="moveInDate" class="form-label small fw-semibold text-muted text-uppercase">Move-In Date</label>
                                <input type="date" class="form-control" name="move_in_date" id="moveInDate"
                                    value="<?php echo h($today); ?>" required>
                            </div>
                        </div>

                        <div id="tenantHistoryStrip" class="tenant-history-strip d-none">
                            <div class="small fw-semibold text-muted text-uppercase mb-2" style="font-size:0.68rem;letter-spacing:0.06em;">
                                Tenant History &amp; Alerts
                            </div>
                            <div class="row g-2">
                                <div class="col-md-6 d-none" id="returningTenantInfo">
                                    <div class="tenant-history-tile tone-info">
                                        <span class="tile-icon"><i class="fas fa-rotate-left"></i></span>
                                        <div>
                                            <div class="fw-bold">Returning Tenant</div>
                                            <div id="returningTenantText"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 d-none" id="unrefundedDepositAlert">
                                    <div class="tenant-history-tile tone-danger">
                                        <span class="tile-icon"><i class="fas fa-ban"></i></span>
                                        <div>
                                            <div class="fw-bold">Unsettled Deposit (<span id="unrefundedDepositAmt"></span>)</div>
                                            <div>
                                                Refund or settle before starting a new lease.
                                                <a id="unrefundedDepositLink" href="deposits.php" class="fw-semibold text-decoration-underline text-danger ms-1">Go to Deposits</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 d-none" id="pastArrearsAlert">
                                    <div class="tenant-history-tile tone-warning">
                                        <span class="tile-icon"><i class="fas fa-triangle-exclamation"></i></span>
                                        <div>
                                            <div class="fw-bold">Past Unpaid Rent</div>
                                            <div id="pastArrearsText"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 d-none" id="pastDeductionAlert">
                                    <div class="tenant-history-tile tone-warning">
                                        <span class="tile-icon"><i class="fas fa-house-circle-exclamation"></i></span>
                                        <div>
                                            <div class="fw-bold">Prior Damage Deduction</div>
                                            <div id="pastDeductionText"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="bento-panel h-100 d-flex flex-column payment-card-toggle is-active-success" id="rentCard">
                                <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="bento-kpi-icon tone-success"><i class="fas fa-money-bill-wave"></i></span>
                                        <div>
                                            <h6 class="mb-0 fw-bold">First Month's Rent</h6>
                                            <small class="text-muted">Collect initial rent now</small>
                                        </div>
                                    </div>
                                    <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-2 py-1 fw-semibold">Required</span>
                                    <input type="hidden" name="first_month_paid" value="1" id="first_month_paid">
                                </div>

                                <div class="payment-card-banner mb-3">
                                    <div>
                                        <span class="payment-banner-label">Monthly Rent</span>
                                        <div class="fw-bold text-dark tabular-nums" id="rentAmountPreview">Kshs 0.00</div>
                                    </div>
                                    <div class="text-end">
                                        <span class="payment-banner-label">Est. Tax</span>
                                        <div class="fw-semibold text-muted tabular-nums" id="rentTaxPreview">Kshs 0.00</div>
                                    </div>
                                </div>

                                <div id="rentPaymentFields" class="flex-grow-1">
                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label class="form-label small text-muted">Method</label>
                                            <select class="form-select form-select-sm method-select" name="rent_method"
                                                data-reference-group="rentReferenceGroup" required>
                                                <?php foreach (payment_methods() as $m): ?>
                                                    <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small text-muted">Payment Date</label>
                                            <input type="date" class="form-control form-control-sm" name="rent_payment_date"
                                                value="<?php echo h($today); ?>" max="<?php echo h($today); ?>" required>
                                        </div>
                                        <div class="col-12 d-none" id="rentReferenceGroup">
                                            <label class="form-label small text-muted">Reference Code</label>
                                            <input type="text" class="form-control form-control-sm" name="rent_reference"
                                                maxlength="30" placeholder="e.g. SJK1234567">
                                        </div>
                                    </div>
                                </div>

                                <div class="payment-card-foot mt-auto pt-3 mt-3 border-top small text-muted">
                                    <i class="fas fa-check-circle text-success me-1"></i>
                                    Recorded as <strong>Paid</strong> immediately on lease start.
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="bento-panel h-100 d-flex flex-column payment-card-toggle" id="depCard">
                                <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="bento-kpi-icon tone-primary"><i class="fas fa-vault"></i></span>
                                        <div>
                                            <h6 class="mb-0 fw-bold">Security Deposit</h6>
                                            <small class="text-muted">Full or partial deposit</small>
                                        </div>
                                    </div>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" name="deposit_paid" value="1"
                                            id="deposit_paid">
                                    </div>
                                </div>

                                <div id="depPaymentFields" class="flex-grow-1" style="display:none;">
                                    <div class="row g-3">
                                        <div class="col-6">
                                            <label class="form-label small text-muted">Method</label>
                                            <select class="form-select form-select-sm method-select" name="dep_method"
                                                data-reference-group="depReferenceGroup">
                                                <?php foreach (payment_methods() as $m): ?>
                                                    <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small text-muted">Payment Date</label>
                                            <input type="date" class="form-control form-control-sm" name="dep_payment_date"
                                                value="<?php echo h($today); ?>" max="<?php echo h($today); ?>">
                                        </div>
                                        <div class="col-12 d-none" id="depReferenceGroup">
                                            <label class="form-label small text-muted">Reference Code</label>
                                            <input type="text" class="form-control form-control-sm" name="dep_reference"
                                                maxlength="30" placeholder="e.g. SJK9876543">
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <label class="form-label small text-muted mb-0">Amount Paid (Kshs)</label>
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="fillFullDepBtn">Use Full</button>
                                            </div>
                                            <input type="number" class="form-control form-control-sm tabular-nums" name="dep_amount"
                                                id="dep_amount" step="0.01" min="0.01" placeholder="Enter deposit amount">
                                            <div class="form-text small" id="depAmountHelp">Select a property to see required deposit.</div>
                                        </div>
                                    </div>
                                </div>

                                <div id="depPendingNote" class="dep-pending-box flex-grow-1">
                                    <div class="dep-pending-icon mb-2"><i class="fas fa-hourglass-half"></i></div>
                                    <div class="fw-semibold text-dark small mb-1">Collect Deposit Later</div>
                                    <div class="text-muted small" id="depRequiredPreview">
                                        Toggle on to collect now, or leave off to record as <strong>Pending</strong>.
                                    </div>
                                </div>

                                <div class="payment-card-foot mt-auto pt-3 mt-3 border-top small text-muted" id="depStatusFooter">
                                    <i class="fas fa-info-circle text-primary me-1"></i>
                                    Can be collected anytime from <strong>Deposits</strong>.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-xl-4">
                    <div class="bento-panel lease-summary-card">
                        <div class="bento-panel-head border-bottom pb-3 mb-3">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-receipt me-2 text-primary"></i>Lease Summary</h6>
                            <span class="trend-pill tone-primary">Open-ended</span>
                        </div>

                        <div class="tenant-info-list mb-3">
                            <div class="tenant-info-row">
                                <span class="text-muted">Property</span>
                                <span class="fw-semibold text-dark text-end" id="sumProperty">Not selected</span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Tenant</span>
                                <span class="fw-semibold text-dark text-end" id="sumTenant">Not selected</span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Move-In</span>
                                <span class="fw-semibold text-dark tabular-nums" id="sumMoveIn"><?php echo fmt_date($today); ?></span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Lease Term</span>
                                <span class="fw-semibold text-dark">Open-ended</span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">First Month Rent</span>
                                <span class="fw-semibold text-dark tabular-nums" id="sumRent">Kshs 0.00</span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">
                                    Est. Tax (<span id="sumTaxRate"><?php echo h(DEFAULT_TAX_RATE); ?></span>%)
                                    <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-decoration-none" id="toggleTaxEditBtn" title="Adjust tax rate">
                                        <i class="fas fa-pen" style="font-size:0.7rem;"></i>
                                    </button>
                                </span>
                                <span class="fw-semibold text-muted tabular-nums" id="sumTax">Kshs 0.00</span>
                            </div>
                            <div class="tenant-info-row">
                                <span class="text-muted">Security Deposit</span>
                                <span class="fw-semibold text-dark tabular-nums" id="sumDeposit">Pending</span>
                            </div>
                        </div>

                        <div class="summary-tax-editor mb-3 d-none" id="taxEditorWrap">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <label for="taxRateInput" class="small fw-semibold text-muted mb-0">Tax Rate (%)</label>
                                <div class="d-flex align-items-center gap-2">
                                    <input type="number" class="form-control form-control-sm tabular-nums text-end" style="width:92px;"
                                        name="tax_rate" id="taxRateInput" required min="0" max="100" step="0.01"
                                        value="<?php echo h(DEFAULT_TAX_RATE); ?>">
                                    <button type="button" class="btn btn-sm btn-light" id="closeTaxEditBtn">Done</button>
                                </div>
                            </div>
                            <div class="form-text small mb-0 mt-1">Applied to first month rent. Default: <?php echo h(DEFAULT_TAX_RATE); ?>%.</div>
                        </div>

                        <div class="summary-total-box mb-3">
                            <span class="small fw-bold text-primary text-uppercase">Collecting Today</span>
                            <span class="fs-5 fw-bold text-primary tabular-nums" id="sumTotal">Kshs 0.00</span>
                        </div>

                        <button type="submit" name="rent_out_property" id="rentOutSubmitBtn" class="btn btn-primary w-100 py-2">
                            <i class="fas fa-key me-2"></i>Confirm &amp; Rent Out
                        </button>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php
$extraJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    const propSelect = document.getElementById('propertySelect');
    const tenantSelect = document.getElementById('tenantSelect');
    const moveInInput = document.getElementById('moveInDate');
    const taxInput = document.getElementById('taxRateInput');
    const taxEditorWrap = document.getElementById('taxEditorWrap');
    const toggleTaxEditBtn = document.getElementById('toggleTaxEditBtn');
    const closeTaxEditBtn = document.getElementById('closeTaxEditBtn');
    const depBox = document.getElementById('deposit_paid');
    const depFields = document.getElementById('depPaymentFields');
    const depNote = document.getElementById('depPendingNote');
    const depAmount = document.getElementById('dep_amount');
    const depHelp = document.getElementById('depAmountHelp');
    const fillFullDepBtn = document.getElementById('fillFullDepBtn');

    const fmtKsh = (n) => 'Kshs ' + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fmtDate = (iso) => {
        if (!iso) return '—';
        const d = new Date(iso + 'T00:00:00');
        return isNaN(d) ? iso : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    };

    function syncSummary() {
        const pOpt = propSelect && propSelect.selectedIndex > 0 ? propSelect.options[propSelect.selectedIndex] : null;
        const tOpt = tenantSelect && tenantSelect.selectedIndex > 0 ? tenantSelect.options[tenantSelect.selectedIndex] : null;

        const rent = pOpt ? parseFloat(pOpt.dataset.rent || 0) : 0;
        const dep = pOpt ? parseFloat(pOpt.dataset.deposit || 0) : 0;
        const taxRate = parseFloat(taxInput ? taxInput.value : 0) || 0;
        const moveIn = moveInInput ? moveInInput.value : '';

        document.getElementById('sumProperty').textContent = pOpt ? pOpt.dataset.name : 'Not selected';
        document.getElementById('sumTenant').textContent = tOpt ? tOpt.dataset.name : 'Not selected';
        document.getElementById('sumMoveIn').textContent = fmtDate(moveIn);
        document.getElementById('sumTaxRate').textContent = taxRate;

        const rentDueToday = rent;
        const depDueToday = (depBox && depBox.checked && depAmount && !depAmount.disabled) ? (parseFloat(depAmount.value) || 0) : 0;
        const estTax = rentDueToday > 0 ? (rentDueToday * taxRate / 100) : 0;

        document.getElementById('sumRent').textContent = rentDueToday > 0 ? fmtKsh(rentDueToday) : 'Kshs 0.00';
        document.getElementById('sumTax').textContent = fmtKsh(estTax);
        document.getElementById('sumDeposit').textContent = depDueToday > 0 ? fmtKsh(depDueToday) : (dep > 0 ? 'Pending (' + fmtKsh(dep) + ')' : 'None');
        document.getElementById('sumTotal').textContent = fmtKsh(rentDueToday + depDueToday);

        const rentPreviewEl = document.getElementById('rentAmountPreview');
        const taxPreviewEl = document.getElementById('rentTaxPreview');
        const depReqPreviewEl = document.getElementById('depRequiredPreview');
        if (rentPreviewEl) rentPreviewEl.textContent = fmtKsh(rent);
        if (taxPreviewEl) taxPreviewEl.textContent = fmtKsh(estTax);
        if (depReqPreviewEl) {
            depReqPreviewEl.innerHTML = dep > 0
                ? 'Required deposit of <strong>' + fmtKsh(dep) + '</strong> will be recorded as <strong>Pending</strong>.'
                : 'Toggle on to collect now, or leave off to record as <strong>Pending</strong>.';
        }
    }

    function syncDepositAmount() {
        if (!propSelect || !depAmount) return;
        const opt = propSelect.options[propSelect.selectedIndex];
        const dep = opt && opt.dataset.deposit ? parseFloat(opt.dataset.deposit) : 0;
        if (dep > 0) {
            depAmount.max = dep.toFixed(2);
            depAmount.value = dep.toFixed(2);
            if (depHelp) depHelp.textContent = 'Required: ' + fmtKsh(dep) + ' (lower for partial).';
        } else {
            depAmount.removeAttribute('max');
            depAmount.value = '';
            if (depHelp) depHelp.textContent = 'No deposit required for this unit.';
        }
        if (depBox) {
            depAmount.disabled = !depBox.checked;
            depAmount.required = depBox.checked && dep > 0;
        }
        syncSummary();
    }

    function updateTile(box, fields, note) {
        if (!box || !fields) return;
        fields.style.display = box.checked ? 'block' : 'none';
        if (note) note.style.display = box.checked ? 'none' : 'flex';
        const card = box.closest('.payment-card-toggle');
        if (card) card.classList.toggle('is-active-primary', box.checked);
        const depFoot = document.getElementById('depStatusFooter');
        if (depFoot && box === depBox) {
            depFoot.innerHTML = box.checked
                ? '<i class="fas fa-check-circle text-primary me-1"></i> Recorded as <strong>Paid / Partial</strong> on lease start.'
                : '<i class="fas fa-info-circle text-primary me-1"></i> Can be collected anytime from <strong>Deposits</strong>.';
        }
        syncSummary();
    }

    function syncTenantHistory() {
        const strip = document.getElementById('tenantHistoryStrip');
        const alertBox = document.getElementById('unrefundedDepositAlert');
        const amtEl = document.getElementById('unrefundedDepositAmt');
        const linkEl = document.getElementById('unrefundedDepositLink');
        const submitBtn = document.getElementById('rentOutSubmitBtn');
        const arrearsBox = document.getElementById('pastArrearsAlert');
        const arrearsText = document.getElementById('pastArrearsText');
        const returningBox = document.getElementById('returningTenantInfo');
        const returningText = document.getElementById('returningTenantText');
        const deductionBox = document.getElementById('pastDeductionAlert');
        const deductionText = document.getElementById('pastDeductionText');
        if (!tenantSelect || !strip) return;

        const opt = tenantSelect.selectedIndex > 0 ? tenantSelect.options[tenantSelect.selectedIndex] : null;
        const amt = opt ? (opt.dataset.unrefundedAmt || '') : '';
        const id = opt ? (opt.dataset.unrefundedId || '') : '';
        const pastArrears = opt ? (opt.dataset.pastArrears || '') : '';
        const returning = opt ? (opt.dataset.returning || '') : '';
        const pastDeduction = opt ? (opt.dataset.pastDeduction || '') : '';

        if (alertBox) {
            if (amt) {
                if (amtEl) amtEl.textContent = amt;
                if (linkEl) linkEl.href = id ? ('deposits.php?highlight=' + id) : 'deposits.php';
                alertBox.classList.remove('d-none');
                if (submitBtn) submitBtn.disabled = true;
            } else {
                alertBox.classList.add('d-none');
                if (submitBtn) submitBtn.disabled = false;
            }
        }
        if (arrearsBox) {
            if (pastArrears) {
                if (arrearsText) arrearsText.textContent = pastArrears;
                arrearsBox.classList.remove('d-none');
            } else {
                arrearsBox.classList.add('d-none');
            }
        }
        if (returningBox) {
            if (returning) {
                if (returningText) returningText.textContent = returning;
                returningBox.classList.remove('d-none');
            } else {
                returningBox.classList.add('d-none');
            }
        }
        if (deductionBox) {
            if (pastDeduction) {
                if (deductionText) deductionText.textContent = pastDeduction;
                deductionBox.classList.remove('d-none');
            } else {
                deductionBox.classList.add('d-none');
            }
        }

        const hasAny = !!(amt || pastArrears || returning || pastDeduction);
        strip.classList.toggle('d-none', !hasAny);
    }

    if (toggleTaxEditBtn && taxEditorWrap) {
        toggleTaxEditBtn.addEventListener('click', () => {
            taxEditorWrap.classList.toggle('d-none');
            if (!taxEditorWrap.classList.contains('d-none') && taxInput) {
                taxInput.focus();
                taxInput.select();
            }
        });
    }
    if (closeTaxEditBtn && taxEditorWrap) {
        closeTaxEditBtn.addEventListener('click', () => taxEditorWrap.classList.add('d-none'));
    }

    if (propSelect) {
        propSelect.addEventListener('change', syncDepositAmount);
        syncDepositAmount();
    }
    if (tenantSelect) {
        tenantSelect.addEventListener('change', () => {
            syncSummary();
            syncTenantHistory();
        });
        syncTenantHistory();
    }
    if (moveInInput) moveInInput.addEventListener('change', syncSummary);
    if (taxInput) taxInput.addEventListener('input', syncSummary);
    if (depAmount) depAmount.addEventListener('input', syncSummary);

    if (fillFullDepBtn && propSelect && depAmount) {
        fillFullDepBtn.addEventListener('click', () => {
            const opt = propSelect.options[propSelect.selectedIndex];
            const dep = opt && opt.dataset.deposit ? parseFloat(opt.dataset.deposit) : 0;
            if (dep > 0) {
                depAmount.value = dep.toFixed(2);
                syncSummary();
            }
        });
    }

    if (depBox) {
        depBox.addEventListener('change', () => {
            if (depAmount) {
                depAmount.disabled = !depBox.checked;
                depAmount.required = depBox.checked && !!depAmount.max;
            }
            updateTile(depBox, depFields, depNote);
        });
        updateTile(depBox, depFields, depNote);
    }

    document.querySelectorAll('.method-select').forEach((select) => {
        const group = document.getElementById(select.dataset.referenceGroup);
        const input = group ? group.querySelector('input') : null;
        const toggleRef = () => {
            if (!group) return;
            const show = select.value.toLowerCase() !== 'cash';
            group.classList.toggle('d-none', !show);
            if (!show && input) input.value = '';
        };
        select.addEventListener('change', toggleRef);
        toggleRef();
    });

    syncSummary();
});
JS;
page_footer($extraJs);
?>