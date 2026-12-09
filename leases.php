<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_rent'])) {
    csrf_verify();
    $leaseId = (int) ($_POST['lease_id'] ?? 0);
    $newRent = (float) ($_POST['new_rent'] ?? 0);
    $effectiveDate = clean($_POST['effective_date'] ?? '');
    $reason = clean($_POST['reason'] ?? '');
    $reason = $reason === '' ? null : substr($reason, 0, 255);
    $modalId = 'rentChangeModal' . $leaseId;

    try {
        $lease = db_one("SELECT id, property_id, monthly_rent, start_date FROM leases WHERE id = ? AND status = 'Active'", 'i', [$leaseId]);
        if (!$lease) {
            throw new UserError('Lease not found or already ended.');
        }
        if ($newRent <= 0) {
            throw new UserError('New rent must be above 0.');
        }
        if (!validate_input($effectiveDate, 'date')) {
            throw new UserError('Please provide a valid effective date.');
        }
        if ($effectiveDate < $lease['start_date']) {
            throw new UserError('Effective date cannot be before the lease start date.');
        }

        $currentRent = rent_for_cycle($leaseId, $effectiveDate, (float) $lease['monthly_rent']);
        if (abs($currentRent - $newRent) < 0.005) {
            throw new UserError('New rent must be different from the current rent (' . money($currentRent) . ').');
        }

        db_insert(
            "INSERT INTO rent_changes (lease_id, property_id, old_rent, new_rent, effective_date, reason, changed_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            'iiddsss',
            [$leaseId, (int) $lease['property_id'], $currentRent, $newRent, $effectiveDate, $reason, current_user_id()]
        );

        log_activity('rent_changed', "Lease #$leaseId: " . money($currentRent) . ' -> ' . money($newRent) . ' effective ' . $effectiveDate);
        flash('success', 'Rent change recorded. It takes effect from ' . fmt_date($effectiveDate) . '.');
    } catch (Throwable $e) {
        if ($e instanceof UserError) {
            flash('danger', $e->getMessage(), $modalId);
        } else {
            error_log('RentalRadar rent change failed: ' . $e->getMessage());
            flash('danger', 'Could not save rent change.', $modalId);
        }
    }
    redirect('leases.php');
}

$today = date('Y-m-d');

$leases_data = db_all(
    "SELECT l.id AS lease_id, l.status, l.start_date, l.end_date, l.move_out_date, l.monthly_rent, l.notes,
            p.id AS property_id, p.property_name, p.unit_name, p.rent_due_date, p.move_in_date,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name, u.id_number AS tenant_id, u.phone_no,
            (SELECT COALESCE(SUM(p_inner.amount_paid), 0) 
             FROM payments p_inner 
             JOIN receipts r_inner ON p_inner.receipt_id = r_inner.id 
             WHERE p_inner.lease_id = l.id AND r_inner.received_by IS NOT NULL) as total_paid_approved
     FROM leases l
     JOIN properties p ON p.id = l.property_id
     JOIN users u ON u.id_number = l.tenant_id
     ORDER BY l.status ASC, l.start_date DESC"
);


$leases = [];
foreach ($leases_data as $row) {
    if ($row['status'] === 'Active') {
        $row['arrears'] = compute_arrears_optimized($row);
        $row['current_rent_display'] = rent_for_cycle($row['lease_id'], $row['rent_due_date'] ?: $today, (float) $row['monthly_rent']);
    } else {
        $row['arrears'] = null;
        $row['current_rent_display'] = (float) $row['monthly_rent'];
    }
    $leases[] = $row;
}

$currentTab = ($_GET['tab'] ?? 'active') === 'ended' ? 'ended' : 'active';

ob_start(); ?>
<nav class="report-seg-tabs no-print" aria-label="Lease Views">
    <a href="leases.php?tab=active" class="report-seg-btn <?php echo $currentTab === 'active' ? 'active' : ''; ?>">
        <i class="fas fa-circle-check"></i><span>Active</span>
    </a>
    <a href="leases.php?tab=ended" class="report-seg-btn <?php echo $currentTab === 'ended' ? 'active' : ''; ?>">
        <i class="fas fa-box-archive"></i><span>Ended</span>
    </a>
</nav>
<a href="rent_out.php" class="btn tax-header-control tax-header-btn-primary no-print">
    <i class="fas fa-file-signature"></i><span>Rent Out Property</span>
</a>
<?php
$headerActions = ob_get_clean();

page_header('Lease Agreements', '', [
    'subtitle' => 'Monitor active tenancies, payment progress, and lease expirations.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">
    <?php
    $tab = ($_GET['tab'] ?? 'active') === 'ended' ? 'Ended' : 'Active';
    $visible = array_filter($leases, function ($l) use ($tab) {
        return $l['status'] === $tab;
    });
    ?>

    <?php if (count($visible) === 0): ?>
        <div class="bento-panel d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                style="width:56px;height:56px;">
                <i class="fas fa-folder-open text-primary"></i>
            </div>
            <h6 class="fw-bold mb-1">No <?php echo $tab; ?> Leases</h6>
            <p class="text-muted small mb-0">No <?php echo strtolower($tab); ?> leases found.</p>
        </div>
    <?php else: ?>
        <?php
        $visibleTotal = count($visible);
        $overdueCount = 0;
        $dueSoonCount = 0;
        $uptodateCount = 0;
        $advanceCount = 0;
        if ($tab === 'Active') {
            foreach ($visible as $l) {
                $a = $l['arrears'];
                if ($a['owed'] > 0.004)
                    $overdueCount++;
                elseif ($a['owed'] < -0.004)
                    $advanceCount++;
                elseif ($l['rent_due_date'] === $today || ($l['rent_due_date'] && strtotime($l['rent_due_date']) - strtotime($today) <= 7 * 86400))
                    $dueSoonCount++;
                else
                    $uptodateCount++;
            }
        }
        ?>
        <div class="bento-panel p-0 overflow-hidden">
            <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-list me-2 text-primary"></i><?php echo $tab; ?> Listings</h6>
                    <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill"
                        id="leaseResultCount"><?php echo $visibleTotal; ?> lease(s)</span>
                </div>
            </div>

            <div class="table-toolbar no-print">
                <form id="leaseSearchForm" class="m-0">
                    <div class="smart-search-group">
                        <select id="leaseSearchScope" class="smart-search-scope" aria-label="Search field">
                            <option value="all">All Fields</option>
                            <option value="property">Property</option>
                            <option value="unit">Unit</option>
                            <option value="tenant">Tenant</option>
                            <option value="phone">Phone</option>
                        </select>
                        <i class="fas fa-search smart-search-icon"></i>
                        <input type="text" id="leaseSearchInput" class="smart-search-input"
                            placeholder="Search property, unit, tenant or phone..." autocomplete="off">
                        <kbd class="smart-search-kbd" id="leaseSearchKbd" title="Press / to search">/</kbd>
                        <button type="button" class="smart-search-clear d-none" id="leaseSearchClear" title="Clear search"
                            aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </form>

                <?php if ($tab === 'Active'): ?>
                    <div class="filter-chips" id="leaseFilterChips">
                        <button type="button" class="filter-chip active" data-chip="all">
                            All <span class="filter-chip-count"><?php echo $visibleTotal; ?></span>
                        </button>
                        <button type="button" class="filter-chip" data-chip="Overdue">
                            Overdue <span class="filter-chip-count"><?php echo $overdueCount; ?></span>
                        </button>
                        <button type="button" class="filter-chip" data-chip="due">
                            Due Soon <span class="filter-chip-count"><?php echo $dueSoonCount; ?></span>
                        </button>
                        <button type="button" class="filter-chip" data-chip="Up to date">
                            Up to date <span class="filter-chip-count"><?php echo $uptodateCount; ?></span>
                        </button>
                        <button type="button" class="filter-chip" data-chip="Paid in Advance">
                            Paid in Advance <span class="filter-chip-count"><?php echo $advanceCount; ?></span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <div class="active-filter-bar d-none no-print" id="leaseActiveFilterBar"></div>

            <div class="table-responsive" id="leaseTableWrap">
                <table class="table table-hover mb-0" id="leaseTable">
                    <thead>
                        <tr>
                            <th>Property & Unit</th>
                            <th>Tenant</th>
                            <th>Terms</th>
                            <th>Start Date</th>
                            <?php if ($tab === 'Active'): ?>
                                <th>Paid Up To</th>
                                <th>Balance</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            <?php else: ?>
                                <th>Move-out Date</th>
                                <th>Duration</th>
                                <th>Notes</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($visible as $l):
                            $a = $l['arrears'];
                            $endFor = $l['status'] === 'Ended' ? ($l['move_out_date'] ?: $l['end_date'] ?: $today) : $today;
                            $monthsRunning = max(0, (int) floor((strtotime($endFor) - strtotime($l['start_date'])) / (30.44 * 86400)));

                            $paidUpto = ($l['status'] === 'Active' && $l['rent_due_date']) ? $l['rent_due_date'] : null;
                            $leaseStatus = '';
                            if ($tab === 'Active') {
                                if ($a['owed'] > 0.004)
                                    $leaseStatus = 'Overdue';
                                elseif ($a['owed'] < -0.004)
                                    $leaseStatus = 'Paid in Advance';
                                elseif ($l['rent_due_date'] === $today)
                                    $leaseStatus = 'Due today';
                                elseif ($l['rent_due_date'] && strtotime($l['rent_due_date']) - strtotime($today) <= 7 * 86400)
                                    $leaseStatus = 'Due soon';
                                else
                                    $leaseStatus = 'Up to date';
                            }
                            ?>
                            <tr data-property="<?php echo h($l['property_name']); ?>"
                                data-unit="<?php echo h($l['unit_name']); ?>" data-tenant="<?php echo h($l['tenant_name']); ?>"
                                data-phone="<?php echo h($l['phone_no']); ?>" data-status="<?php echo h($leaseStatus); ?>">
                                <td>
                                    <div class="fw-bold" data-hl="property"><?php echo h($l['property_name']); ?></div>
                                    <div class="small text-muted" data-hl="unit"><?php echo h($l['unit_name']); ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold" data-hl="tenant"><?php echo h($l['tenant_name']); ?></div>
                                    <div class="small text-muted" data-hl="phone"><?php echo h($l['phone_no']); ?></div>
                                </td>
                                <td>
                                    <div class="fw-bold"><?php echo money($l['current_rent_display']); ?></div>
                                    <div class="small text-muted">per
                                        month<?php echo ((float) $l['current_rent_display'] !== (float) $l['monthly_rent']) ? ' <span class="badge bg-light text-dark border" style="font-size:0.6rem;">Updated</span>' : ''; ?>
                                    </div>
                                </td>
                                <td><?php echo fmt_date($l['start_date']); ?></td>

                                <?php if ($tab === 'Active'): ?>
                                    <td>
                                        <?php echo $paidUpto ? fmt_date($paidUpto) : '<span class="text-muted">—</span>'; ?>
                                    </td>
                                    <td>
                                        <?php if ($a['owed'] < -0.004): ?>
                                            <span class="text-success fw-bold">Credit: <?php echo money(abs($a['owed'])); ?></span>
                                        <?php elseif ($a['owed'] > 0.004): ?>
                                            <span class="text-danger fw-bold"><?php echo money($a['owed']); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">Clear</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        if ($a['owed'] > 0.004)
                                            echo '<span class="badge badge-overdue">Overdue</span>';
                                        elseif ($a['owed'] < -0.004)
                                            echo '<span class="badge badge-advance">Paid in Advance</span>';
                                        elseif ($l['rent_due_date'] === $today)
                                            echo '<span class="badge badge-due">Due today</span>';
                                        elseif ($l['rent_due_date'] && strtotime($l['rent_due_date']) - strtotime($today) <= 7 * 86400)
                                            echo '<span class="badge badge-due">Due soon</span>';
                                        else
                                            echo '<span class="badge badge-uptodate">Up to date</span>';
                                        ?>
                                    </td>
                                    <td class="text-end">
                                        <span data-bs-toggle="tooltip" data-bs-placement="top" title="View Lease">
                                            <button type="button" class="btn-icon btn-icon-primary" data-bs-toggle="modal"
                                                data-bs-target="#leaseModal<?php echo (int) $l['lease_id']; ?>"
                                                aria-label="View Lease">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </span>
                                    </td>
                                <?php else: ?>
                                    <td><?php echo fmt_date($l['move_out_date'] ?: $l['end_date']); ?></td>
                                    <td><?php echo $monthsRunning; ?> month(s)</td>
                                    <td class="small text-muted"><?php echo h($l['notes'] ?? '—'); ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="leaseLiveEmptyState">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:52px;height:52px;">
                    <i class="fas fa-search text-primary"></i>
                </div>
                <h6 class="fw-bold mb-1">No Matching Leases</h6>
                <p class="text-muted small mb-3">No leases match your active search or status filter.</p>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="leaseLiveResetBtn">Reset Filters</button>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
foreach ($leases as $l):
    if ($l['status'] !== 'Active')
        continue;
    $a = $l['arrears'];
    $lid = (int) $l['lease_id'];

    $history = db_all(
        "SELECT payment_date, payment_due_date, amount_paid, tax_amount, payment_status, base_rent
         FROM payments WHERE lease_id = ? ORDER BY payment_due_date DESC, id DESC LIMIT 6",
        'i',
        [$lid]
    );

    $paidUpto = add_months($l['rent_due_date'], -1);
    if ($paidUpto < $l['start_date'])
        $paidUpto = null;
    $monthsRunning = max(0, (int) floor((strtotime($today) - strtotime($l['start_date'])) / (30.44 * 86400)));
    ?>
    <div class="modal fade" id="leaseModal<?php echo $lid; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <?php echo h($l['property_name'] . ' - ' . $l['unit_name']); ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <div class="summary-box">
                                <span class="label">Next Due Date</span>
                                <span class="value"><?php echo fmt_date($a['next_due']); ?></span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="summary-box">
                                <span class="label"><?php echo date('M Y', strtotime($a['next_due'])); ?> Balance</span>
                                <span class="value"><?php echo money($a['current_balance']); ?></span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="summary-box">
                                <span class="label">Total Owed/Credit</span>
                                <span
                                    class="value <?php echo $a['owed'] > 0 ? 'text-danger' : ($a['owed'] < 0 ? 'text-success' : ''); ?>">
                                    <?php echo ($a['owed'] < 0) ? 'Credit: ' . money(abs($a['owed'])) : money($a['owed']); ?>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="summary-box">
                                <span class="label">Months Running</span>
                                <span class="value"><?php echo $monthsRunning; ?></span>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold mb-3"><i class="fas fa-receipt me-2 text-primary"></i>Payment History (Latest 6)</h6>
                    <?php if (count($history) === 0): ?>
                        <div class="text-center py-3 text-muted small">No payments recorded yet.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover border">
                                <thead class="table-light">
                                    <tr>
                                        <th>Paid On</th>
                                        <th>For Month</th>
                                        <th>Amount</th>
                                        <th>Tax</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $h): ?>
                                        <tr>
                                            <td><?php echo fmt_date($h['payment_date']); ?></td>
                                            <td><?php echo fmt_date($h['payment_due_date']); ?></td>
                                            <td class="fw-semibold"><?php echo money($h['amount_paid']); ?></td>
                                            <td><?php echo money($h['tax_amount']); ?></td>
                                            <td><?php echo status_badge($h['payment_status']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <div class="text-end mt-4">
                        <a href="payments.php?property_id=<?php echo (int) $l['property_id']; ?>"
                            class="btn btn-primary btn-sm px-3">Record Payment</a>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 ms-2" data-bs-toggle="modal"
                            data-bs-target="#rentChangeModal<?php echo $lid; ?>">
                            Change Rent
                        </button>
                        <a href="move_out.php" class="btn btn-outline-warning btn-sm px-3 ms-2">Move Out</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php
    $rentHistory = db_all(
        "SELECT old_rent, new_rent, effective_date, reason, created_at FROM rent_changes WHERE lease_id = ? ORDER BY effective_date DESC",
        'i',
        [$lid]
    );
    ?>
    <div class="modal fade" id="rentChangeModal<?php echo $lid; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Rent Change —
                        <?php echo h($l['property_name'] . ' - ' . $l['unit_name']); ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php echo render_modal_flash('rentChangeModal' . $lid); ?>
                    <div class="alert alert-info small mb-4">
                        Current rent:
                        <strong><?php echo money(rent_for_cycle($lid, date('Y-m-d'), (float) $l['monthly_rent'])); ?></strong>.
                        A new rent only applies to cycles due on or after the effective date you choose; past payments are
                        untouched.
                    </div>
                    <form method="POST" action="leases.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="lease_id" value="<?php echo $lid; ?>">
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">New Monthly Rent (Kshs)</label>
                                <input type="number" name="new_rent" class="form-control" step="0.01" min="0.01" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Effective From</label>
                                <input type="date" name="effective_date" class="form-control"
                                    value="<?php echo date('Y-m-d'); ?>" min="<?php echo h($l['start_date']); ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Reason (optional)</label>
                                <input type="text" name="reason" class="form-control" maxlength="255"
                                    placeholder="e.g. Annual rent review">
                            </div>
                        </div>
                        <div class="text-end mb-4">
                            <button type="submit" name="change_rent" class="btn btn-primary px-4 fw-bold">Save Rent
                                Change</button>
                        </div>
                    </form>

                    <h6 class="fw-bold mb-3"><i class="fas fa-history me-2 text-primary"></i>Rent Change History</h6>
                    <?php if (empty($rentHistory)): ?>
                        <div class="text-center py-3 text-muted small">No rent changes recorded for this lease.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover border">
                                <thead class="table-light">
                                    <tr>
                                        <th>Effective</th>
                                        <th>Old Rent</th>
                                        <th>New Rent</th>
                                        <th>Reason</th>
                                        <th>Recorded</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rentHistory as $rc): ?>
                                        <tr>
                                            <td><?php echo fmt_date($rc['effective_date']); ?></td>
                                            <td><?php echo money($rc['old_rent']); ?></td>
                                            <td class="fw-semibold text-success"><?php echo money($rc['new_rent']); ?></td>
                                            <td class="small text-muted"><?php echo h($rc['reason'] ?: '—'); ?></td>
                                            <td class="small text-muted"><?php echo date('d M Y', strtotime($rc['created_at'])); ?>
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
<?php endforeach; ?>

<?php
$isActiveTab = ($tab === 'Active');
$leasesJs = "document.addEventListener('DOMContentLoaded', function () {\n"
    . "    if (!document.getElementById('leaseTable')) return;\n"
    . "    initSmartTable({\n"
    . "        inputId: 'leaseSearchInput',\n"
    . "        scopeId: 'leaseSearchScope',\n"
    . "        clearId: 'leaseSearchClear',\n"
    . "        kbdId: 'leaseSearchKbd',\n"
    . "        activeBarId: 'leaseActiveFilterBar',\n"
    . "        countId: 'leaseResultCount',\n"
    . "        tableWrapId: 'leaseTableWrap',\n"
    . "        emptyStateId: 'leaseLiveEmptyState',\n"
    . "        resetBtnId: 'leaseLiveResetBtn',\n"
    . ($isActiveTab ? "        chipsId: 'leaseFilterChips',\n" : "")
    . "        tableId: 'leaseTable',\n"
    . "        itemLabel: 'lease(s)',\n"
    . "        searchFields: ['property', 'unit', 'tenant', 'phone'],\n"
    . "        placeholders: {\n"
    . "            all: 'Search property, unit, tenant or phone...',\n"
    . "            property: 'Search by property name...',\n"
    . "            unit: 'Search by unit name...',\n"
    . "            tenant: 'Search by tenant name...',\n"
    . "            phone: 'Search by phone number...'\n"
    . "        },\n"
    . "        scopeLabels: { all: 'All', property: 'Property', unit: 'Unit', tenant: 'Tenant', phone: 'Phone' }"
    . ($isActiveTab ? ",\n        chipLabels: { 'Overdue': 'Overdue', 'due': 'Due Soon', 'Up to date': 'Up to date', 'Paid in Advance': 'Paid in Advance' },\n"
        . "        matchChip: function (row, chip) {\n"
        . "            if (chip === 'all') return true;\n"
        . "            if (chip === 'due') return row.dataset.status === 'Due today' || row.dataset.status === 'Due soon';\n"
        . "            return row.dataset.status === chip;\n"
        . "        }\n" : "\n")
    . "    });\n"
    . "});";
page_footer($leasesJs);