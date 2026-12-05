<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rent_out_property'])) {
    csrf_verify();
    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $tenantId = clean($_POST['tenant_id'] ?? '');
    $moveIn = clean($_POST['move_in_date'] ?? '');
    $months = (int) ($_POST['lease_months'] ?? 0);
    $taxRate = (float) ($_POST['tax_rate'] ?? 0);

    $firstPaid = !empty($_POST['first_month_paid']);
    $rentMethod = clean($_POST['rent_method'] ?? 'Cash');
    $rentRef = clean($_POST['rent_reference'] ?? '');
    $rentRef = ($rentRef === '') ? null : $rentRef;
    $rentDate = clean($_POST['rent_payment_date'] ?? '');
    if ($rentDate === '')
        $rentDate = date('Y-m-d');

    $depositPaid = !empty($_POST['deposit_paid']);
    $depAmountInput = (float) ($_POST['dep_amount'] ?? 0);
    $depMethod = clean($_POST['dep_method'] ?? 'Cash');
    $depRef = clean($_POST['dep_reference'] ?? '');
    $depRef = ($depRef === '') ? null : $depRef;
    $depDate = clean($_POST['dep_payment_date'] ?? '');
    if ($depDate === '')
        $depDate = date('Y-m-d');

    try {
        if ($propertyId <= 0 || $tenantId === '')
            throw new UserError('Please select a property and a tenant.');
        if (!validate_input($moveIn, 'date'))
            throw new UserError('Invalid move-in date.');
        if ($months < 0 || $months > 120)
            throw new UserError('Lease length must be between 0 and 120 months.');
        if ($taxRate < 0 || $taxRate > 100)
            throw new UserError('Invalid tax rate.');

        $result = db_transaction(function () use ($propertyId, $tenantId, $moveIn, $months, $taxRate, $firstPaid, $rentMethod, $rentRef, $rentDate, $depositPaid, $depMethod, $depRef, $depDate, $depAmountInput) {
            $prop = db_one("SELECT id, rent, deposit FROM properties WHERE id = ? AND is_occupied = 'un-occupied' FOR UPDATE", 'i', [$propertyId]);
            if (!$prop)
                throw new UserError('That property is no longer available.');
            if ((int) db_value("SELECT COUNT(*) FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$tenantId]) === 0) {
                throw new UserError('Selected tenant does not exist.');
            }
            if ((int) db_value("SELECT COUNT(*) FROM leases WHERE tenant_id = ? AND status = 'Active'", 's', [$tenantId]) > 0) {
                throw new UserError('This tenant already has an active lease on another property.');
            }
            db_exec("UPDATE users SET is_active = 1 WHERE id_number = ? AND role = 'tenant'", 's', [$tenantId]);

            $rent = (float) $prop['rent'];
            $depositAmt = (float) $prop['deposit'];
            $endDate = $months > 0 ? date('Y-m-d', strtotime(add_months($moveIn, $months) . ' -1 day')) : null;

            $leaseId = db_insert("INSERT INTO leases (property_id, tenant_id, start_date, end_date, monthly_rent, status) VALUES (?, ?, ?, ?, ?, 'Active')", 'isssd', [$propertyId, $tenantId, $moveIn, $endDate, $rent]);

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
            db_insert("INSERT INTO deposits (lease_id, property_id, tenant_id, amount_due, amount_paid, paid_date, payment_method, reference_code, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", 'iisddssss', [$leaseId, $propertyId, $tenantId, $depositAmt, $depPaidAmt, $depDate, $depMethod, $depRef, $depStatus]);

            db_exec("UPDATE properties SET tenant_id = ?, move_in_date = ?, rent_due_date = ?, is_occupied = 'occupied' WHERE id = ?", 'sssi', [$tenantId, $moveIn, $moveIn, $propertyId]);

            $receiptId = null;
            if ($firstPaid) {
                $pay = record_payment($propertyId, $rent, $taxRate, $rentMethod, $rentRef, $rentDate, 'First month');
                $receiptId = $pay['receipt_id'];
            }
            return ['lease_id' => $leaseId, 'receipt_id' => $receiptId];
        });

        log_activity('tenancy_started', 'Property ' . $propertyId . ', tenant ' . $tenantId);
        flash('success', 'Property rented out successfully.');
    } catch (Throwable $e) {
        flash_exception($e, 'Rent out failed: ');
    }
    redirect('rent_out.php');
}

$properties = db_all("SELECT id, property_name, unit_name, rent, deposit FROM properties WHERE is_occupied = 'un-occupied' ORDER BY property_name, unit_name");
$tenants = db_all(
    "SELECT id_number, first_name, surname, lastname, phone_no, is_active
     FROM users
     WHERE role = 'tenant'
       AND id_number NOT IN (SELECT tenant_id FROM leases WHERE status = 'Active')
     ORDER BY (is_active = 0), first_name, surname"
);
$today = date('Y-m-d');
$preselectedTenant = clean($_GET['tenant_id'] ?? '');

page_header('Rent Out Property');
?>

<div class="container lease-form-container">
    <?php if (count($properties) === 0): ?>
        <div class="alert alert-info rounded-4 text-center py-5">
            <i class="fas fa-building-circle-exclamation fa-3x text-muted mb-3 d-block"></i>
            <p>No un-occupied properties. <a href="properties.php" class="fw-bold">Add a property</a> first.</p>
        </div>
    <?php elseif (count($tenants) === 0): ?>
        <div class="alert alert-info rounded-4 text-center py-5">
            <i class="fas fa-user-plus fa-3x text-muted mb-3 d-block"></i>
            <p>No tenants yet. <a href="tenant_registration.php" class="fw-bold">Register a tenant</a> first.</p>
        </div>
    <?php else: ?>
        <form action="rent_out.php" method="POST">
            <?php echo csrf_field(); ?>

            <div class="section-card mb-4">
                <div class="section-title"><i class="fas fa-file-signature text-primary"></i> Core Lease Details</div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Property & Unit</label>
                        <select class="form-select" name="property_id" id="propertySelect" required>
                            <option value="" disabled selected>Select property...</option>
                            <?php foreach ($properties as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>"
                                    data-deposit="<?php echo (float) $p['deposit']; ?>">
                                    <?php echo h($p['property_name'] . ' - ' . $p['unit_name'] . ' (' . money($p['rent']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Tenant</label>
                        <select class="form-select" name="tenant_id" required>
                            <option value="" disabled <?php echo $preselectedTenant === '' ? 'selected' : ''; ?>>Select
                                tenant...</option>
                            <?php foreach ($tenants as $t): ?>
                                <option value="<?php echo h($t['id_number']); ?>" <?php echo $preselectedTenant === $t['id_number'] ? 'selected' : ''; ?>>
                                    <?php echo h(trim($t['first_name'] . ' ' . $t['surname'] . ' ' . $t['lastname']) . ' (' . $t['phone_no'] . ')'); ?>
                                    <?php echo $t['is_active'] ? '' : ' - Inactive (will be reactivated)'; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium">Move-In Date</label>
                        <input type="date" class="form-control" name="move_in_date" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Lease Length (months)</label>
                        <input type="number" class="form-control" name="lease_months" min="0" max="120" value="0">
                        <div class="form-text text-muted small">Use 0 for open-ended.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-medium">Applicable Tax Rate (%)</label>
                        <input type="number" class="form-control" name="tax_rate" required min="0" max="100" step="0.01"
                            value="<?php echo h(DEFAULT_TAX_RATE); ?>">
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-5">
                <div class="col-md-6">
                    <div class="section-card">
                        <div class="section-title"><i class="fas fa-money-bill-wave text-success"></i> Rent Payment</div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="first_month_paid" value="1"
                                id="first_month_paid" checked>
                            <label class="form-check-label fw-bold" for="first_month_paid">Record first month's rent
                                now</label>
                        </div>
                        <div id="rentPaymentFields" class="payment-tile active">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small">Method</label>
                                    <select class="form-select form-select-sm method-select" name="rent_method"
                                        data-reference-group="rentReferenceGroup">
                                        <?php foreach (payment_methods() as $m): ?>
                                            <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Payment Date</label>
                                    <input type="date" class="form-control form-control-sm" name="rent_payment_date"
                                        value="<?php echo h($today); ?>" max="<?php echo h($today); ?>">
                                </div>
                                <div class="col-12 d-none" id="rentReferenceGroup">
                                    <label class="form-label small">Reference Code</label>
                                    <input type="text" class="form-control form-control-sm" name="rent_reference"
                                        maxlength="30" placeholder="e.g. SJK1234567">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="section-card">
                        <div class="section-title"><i class="fas fa-vault text-info"></i> Security Deposit</div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="deposit_paid" value="1" id="deposit_paid">
                            <label class="form-check-label fw-bold" for="deposit_paid">Record security deposit now</label>
                        </div>
                        <div id="depPaymentFields" class="payment-tile" style="display:none;">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small">Method</label>
                                    <select class="form-select form-select-sm method-select" name="dep_method"
                                        data-reference-group="depReferenceGroup">
                                        <?php foreach (payment_methods() as $m): ?>
                                            <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Payment Date</label>
                                    <input type="date" class="form-control form-control-sm" name="dep_payment_date"
                                        value="<?php echo h($today); ?>" max="<?php echo h($today); ?>">
                                </div>
                                <div class="col-12 d-none" id="depReferenceGroup">
                                    <label class="form-label small">Reference Code</label>
                                    <input type="text" class="form-control form-control-sm" name="dep_reference"
                                        maxlength="30" placeholder="e.g. SJK9876543">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small">Amount Paid (Kshs)</label>
                                    <input type="number" class="form-control form-control-sm" name="dep_amount"
                                        id="dep_amount" step="0.01" min="0.01" placeholder="Enter full or partial deposit">
                                    <div class="form-text small" id="depAmountHelp">Select a property to see required
                                        deposit.</div>
                                </div>
                            </div>
                        </div>
                        <div id="depPendingNote" class="text-muted small italic mt-2">
                            <i class="fas fa-info-circle me-1"></i> Unpaid deposits are marked as 'Pending'.
                        </div>
                    </div>
                </div>
            </div>

            <div class="text-center mb-5">
                <button type="submit" name="rent_out_property" class="btn btn-primary btn-finalize">
                    <i class="fas fa-check-circle me-2"></i> Finalize Lease Agreement
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
    (function () {
        const rentBox = document.getElementById('first_month_paid');
        const rentFields = document.getElementById('rentPaymentFields');
        const depBox = document.getElementById('deposit_paid');
        const depFields = document.getElementById('depPaymentFields');
        const depNote = document.getElementById('depPendingNote');
        const propSelect = document.getElementById('propertySelect');
        const depAmount = document.getElementById('dep_amount');
        const depHelp = document.getElementById('depAmountHelp');

        function syncDepositAmount() {
            if (!propSelect || !depAmount) return;
            const opt = propSelect.options[propSelect.selectedIndex];
            const dep = opt && opt.dataset.deposit ? parseFloat(opt.dataset.deposit) : 0;
            if (dep > 0) {
                depAmount.max = dep.toFixed(2);
                depAmount.value = dep.toFixed(2);
                if (depHelp) depHelp.textContent = 'Required deposit: Kshs ' + dep.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' (enter less for partial).';
            } else {
                depAmount.removeAttribute('max');
                depAmount.value = '';
                if (depHelp) depHelp.textContent = 'No deposit required for this property.';
            }
            if (depBox) depAmount.disabled = !depBox.checked;
        }

        if (propSelect) {
            propSelect.addEventListener('change', syncDepositAmount);
            syncDepositAmount();
        }
        if (depBox && depAmount) {
            depBox.addEventListener('change', () => {
                depAmount.disabled = !depBox.checked;
                depAmount.required = depBox.checked && !!depAmount.max;
            });
            depAmount.disabled = !depBox.checked;
        }

        function updateTile(box, fields, note) {
            if (box.checked) {
                fields.style.display = 'block';
                fields.classList.add('active');
                if (note) note.style.display = 'none';
            } else {
                fields.style.display = 'none';
                fields.classList.remove('active');
                if (note) note.style.display = 'block';
            }
        }

        if (rentBox) {
            rentBox.addEventListener('change', () => updateTile(rentBox, rentFields));
            updateTile(rentBox, rentFields);
        }
        if (depBox) {
            depBox.addEventListener('change', () => updateTile(depBox, depFields, depNote));
            updateTile(depBox, depFields, depNote);
        }
    })();

    document.querySelectorAll('.method-select').forEach(function (select) {
        const group = document.getElementById(select.dataset.referenceGroup);
        const input = group ? group.querySelector('input') : null;

        function toggleReference() {
            if (!group) return;
            const show = select.value.toLowerCase() !== 'cash';
            group.classList.toggle('d-none', !show);
            if (!show && input) input.value = '';
        }

        select.addEventListener('change', toggleReference);
        toggleReference();
    });

</script>
<?php
page_footer();
?>