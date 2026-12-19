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
    $reason = mb_substr(clean($_POST['decline_reason'] ?? ''), 0, 255, 'UTF-8');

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
                    "UPDATE receipts SET received_by = ?, approved_at = NOW() WHERE id = ?",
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
    $remarks = ($remarks === '') ? null : mb_substr($remarks, 0, 255, 'UTF-8');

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
            db_exec("UPDATE receipts SET received_by = ?, approved_at = NOW() WHERE id = ?", 'si', [current_user_id(), $res['receipt_id']]);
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
$payScope = trim((string) ($_GET['pscope'] ?? 'all'));
if (!in_array($payScope, ['all', 'receipt', 'tenant', 'property', 'ref'], true)) {
    $payScope = 'all';
}

$highlightPending = ($_GET['highlight'] ?? '') === 'pending-payments';
$payMethod = trim((string) ($_GET['pmethod'] ?? ''));
$tab = $_GET['tab'] ?? 'status';
if (!in_array($tab, ['status', 'history'], true))
    $tab = 'status';

$payWhere = "r.received_by IS NOT NULL";
$payParams = [];
$payTypes = "";

if ($payMethod !== '') {
    $payWhere .= " AND r.payment_method = ?";
    $payParams[] = $payMethod;
    $payTypes .= "s";
}

if ($paySearch !== '') {
    $term = like_term($paySearch);
    if ($payScope === 'receipt') {
        $receiptDigits = preg_replace('/\D+/', '', $paySearch);
        if ($receiptDigits !== '') {
            $payWhere .= " AND CAST(r.id AS CHAR) LIKE ?";
            $payParams[] = "%$receiptDigits%";
            $payTypes .= "s";
        } else {
            $payWhere .= " AND 1=0";
        }
    } elseif ($payScope === 'tenant') {
        $payWhere .= " AND CONCAT(u.first_name, ' ', u.surname) LIKE ?";
        $payParams[] = $term;
        $payTypes .= "s";
    } elseif ($payScope === 'property') {
        $payWhere .= " AND (pr.property_name LIKE ? OR pr.unit_name LIKE ?)";
        array_push($payParams, $term, $term);
        $payTypes .= "ss";
    } elseif ($payScope === 'ref') {
        $payWhere .= " AND r.reference_code LIKE ?";
        $payParams[] = $term;
        $payTypes .= "s";
    } else {
        $payWhere .= " AND (CONCAT(u.first_name, ' ', u.surname) LIKE ? OR pr.property_name LIKE ? OR pr.unit_name LIKE ? OR r.reference_code LIKE ? OR CAST(r.id AS CHAR) LIKE ?)";
        array_push($payParams, $term, $term, $term, $term, $term);
        $payTypes .= "sssss";
    }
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
    if ($a['owed'] < -0.004)
        return 'Paid in Advance';
    if (!empty($a['next_due'])) {
        if ($a['next_due'] === $today)
            return 'Due today';
        if ($a['next_due'] > $today && strtotime($a['next_due']) - strtotime($today) <= 7 * 86400)
            return 'Due soon';
    }
    if ($a['owed'] > 0.004)
        return 'Overdue';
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
         ORDER BY COALESCE(r.approved_at, r.created_at) DESC, r.id DESC",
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
$tabBaseQuery = array_filter([
    'psearch' => $paySearch,
    'pscope' => $payScope !== 'all' ? $payScope : '',
    'pmethod' => $payMethod,
], fn($v) => $v !== '');

$statusTabUrl = 'payments.php?' . http_build_query(array_merge($tabBaseQuery, ['tab' => 'status']));
$historyTabUrl = 'payments.php?' . http_build_query(array_merge($tabBaseQuery, ['tab' => 'history']));

ob_start();
?>
<div class="report-seg-tabs seg-glide-tabs">
    <span class="seg-glide" aria-hidden="true"></span>
    <a href="<?php echo h($statusTabUrl); ?>" data-tab-target="#statusPane" data-tab-param="status"
        class="report-seg-btn <?php echo $tab === 'status' ? 'active' : ''; ?>">
        <i class="fas fa-wallet me-1"></i> Payment Status
        <span class="maint-seg-count"><?php echo count($rentals); ?></span>
    </a>
    <a href="<?php echo h($historyTabUrl); ?>" data-tab-target="#historyPane" data-tab-param="history"
        class="report-seg-btn <?php echo $tab === 'history' ? 'active' : ''; ?>">
        <i class="fas fa-history me-1"></i> Approved History
    </a>
</div>
<?php
$exportParams = array_filter([
    'psearch' => $paySearch,
    'pscope' => $payScope !== 'all' ? $payScope : '',
    'pmethod' => $payMethod,
    'export' => 'history',
], fn($v) => $v !== '');
?>
<a href="?<?php echo h(http_build_query($exportParams)); ?>" id="paymentsExportCsvBtn"
    class="tax-header-control tax-header-btn-primary <?php echo $tab === 'history' ? '' : 'd-none'; ?>">
    <i class="fas fa-download me-1"></i> Export CSV
</a>
<?php
$headerActions = ob_get_clean();

page_header('Payments', '', [
    'subtitle' => $tab === 'history'
        ? 'Review and export approved receipts.'
        : 'Only approved payments affect these balances.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">
    <div id="statusPane" class="<?php echo $tab === 'status' ? '' : 'd-none'; ?>">
        <?php if (count($pendingReceipts) > 0): ?>
            <div class="bento-panel mb-5 shadow border-0<?php echo $highlightPending ? ' card-highlight-ring' : ''; ?>"
                id="pending-payments">
                <div class="bento-panel-head">
                    <div class="d-flex align-items-center gap-2">
                        <span
                            class="rounded-circle bg-warning bg-opacity-10 d-flex align-items-center justify-content-center"
                            style="width:32px;height:32px;">
                            <i class="fas fa-clock text-warning"></i>
                        </span>
                        <h6 class="mb-0 fw-bold">Pending Approvals</h6>
                        <span class="badge rounded-pill bg-danger"><?php echo count($pendingReceipts); ?> waiting</span>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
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
            <div class="bento-panel">
                <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:64px;height:64px;">
                        <i class="fas fa-wallet text-primary fa-lg"></i>
                    </div>
                    <h6 class="fw-bold mb-1">No Rented Properties</h6>
                    <p class="text-muted small mb-0">Rented units will appear here once a lease is active.</p>
                </div>
            </div>
        <?php else: ?>

            <?php
            $rentalTotal = count($rentals);
            $overdueCount = 0;
            $dueSoonCount = 0;
            $uptodateCount = 0;
            $advanceCount = 0;
            foreach ($rentals as $r) {
                $st = rental_status($r['arrears'], $today);
                if ($st === 'Overdue')
                    $overdueCount++;
                elseif ($st === 'Paid in Advance')
                    $advanceCount++;
                elseif ($st === 'Due today' || $st === 'Due soon')
                    $dueSoonCount++;
                else
                    $uptodateCount++;
            }
            ?>

            <div class="bento-panel">
                <div class="bento-panel-head flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold"><i class="fas fa-wallet me-2 text-primary"></i>Payment Status</h6>
                        <span class="d-none" id="statusResultCount"></span>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                        <form id="statusSearchForm" class="m-0">
                            <div class="smart-search-group smart-search-compact">
                                <i class="fas fa-search smart-search-icon"></i>
                                <input type="text" id="statusSearchInput" class="smart-search-input"
                                    placeholder="Search property, unit or tenant..." autocomplete="off">
                                <kbd class="smart-search-kbd" id="statusSearchKbd" title="Press / to search">/</kbd>
                                <button type="button" class="smart-search-clear d-none" id="statusSearchClear"
                                    title="Clear search" aria-label="Clear search">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </form>

                        <div class="filter-chips seg-glide-tabs" id="statusFilterChips">
                            <span class="seg-glide" aria-hidden="true"></span>
                            <button type="button" class="filter-chip active" data-chip="all">
                                All <span class="filter-chip-count"><?php echo $rentalTotal; ?></span>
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
                    </div>
                </div>

                <div class="active-filter-bar d-none" id="statusActiveFilterBar"></div>
                <div class="table-responsive" id="statusTableWrap">
                    <table class="table table-hover mb-0" id="statusTable">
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
                                $a = $r['arrears'];
                                $st = rental_status($a, $today);
                                $owedMonths = [];
                                if ($a['owed'] > 0.004 || $a['owed'] < -0.004) {
                                    $anchorDate = $r['move_in_date'] ?: $a['next_due'];
                                    $baseRent = (float) $r['monthly_rent'];
                                    $lid = (int) $r['lease_id'];
                                    $remainingPaid = round((float) ($r['total_paid_approved'] ?? 0), 2);
                                    if ($anchorDate) {
                                        for ($k = 0; $k < 600; $k++) {
                                            $cycleDue = add_months($anchorDate, $k);
                                            $cycleRent = rent_for_cycle($lid, $cycleDue, $baseRent);
                                            $paidForCycle = min($remainingPaid, $cycleRent);
                                            $remainingPaid = round($remainingPaid - $paidForCycle, 2);

                                            if ($a['owed'] > 0.004) {
                                                if ($cycleDue > $today) {
                                                    break;
                                                }
                                                if ($paidForCycle < $cycleRent - 0.005) {
                                                    $owedMonths[] = date('M', strtotime($cycleDue));
                                                }
                                            } else {
                                                if ($cycleDue <= $today && $remainingPaid <= 0.004) {
                                                    break;
                                                }
                                                if ($cycleDue > $today) {
                                                    if ($paidForCycle > 0.004) {
                                                        $owedMonths[] = date('M', strtotime($cycleDue));
                                                    } else {
                                                        break;
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                                ?>
                                <tr data-property="<?php echo h($r['property_name']); ?>"
                                    data-unit="<?php echo h($r['unit_name']); ?>"
                                    data-tenant="<?php echo h($r['tenant_name']); ?>" data-status="<?php echo h($st); ?>">
                                    <td>
                                        <div class="fw-bold" data-hl="property"><?php echo h($r['property_name']); ?></div>
                                        <div class="small text-muted" data-hl="unit"><?php echo h($r['unit_name']); ?></div>
                                    </td>
                                    <td data-hl="tenant"><?php echo h($r['tenant_name']); ?></td>
                                    <td class="d-none-mobile"><?php echo money($a['current_rent']); ?></td>
                                    <td class="d-none-mobile"><?php echo fmt_date($a['next_due']); ?></td>
                                    <td>
                                        <?php if ($a['current_balance'] < -0.004): ?>
                                            <span class="balance-credit">Credit:
                                                <?php echo money(abs($a['current_balance'])); ?></span>
                                        <?php elseif ($a['current_balance'] > 0.004): ?>
                                            <span class="balance-debt"><?php echo money($a['current_balance']); ?></span>
                                        <?php else: ?>
                                            <span class="balance-clear">Clear</span>
                                        <?php endif; ?>
                                        <div class="small text-muted"><?php echo date('M Y', strtotime($a['next_due'])); ?>
                                        </div>
                                    </td>
                                    <td class="d-none-mobile">
                                        <?php if ($a['owed'] < -0.004): ?>
                                            <span class="text-success fw-bold">Credit: <?php echo money(abs($a['owed'])); ?></span>
                                        <?php elseif ($a['owed'] > 0.004): ?>
                                            <span class="text-danger fw-bold">Owed: <?php echo money($a['owed']); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">Clear</span>
                                        <?php endif; ?>
                                        <?php if (!empty($owedMonths)): ?>
                                            <div class="small text-muted"><?php echo h(implode(', ', $owedMonths)); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo status_badge($st); ?></td>
                                    <td class="text-end">
                                        <span data-bs-toggle="tooltip" data-bs-placement="top" title="Record Payment">
                                            <button type="button" class="btn-icon btn-icon-primary" data-bs-toggle="modal"
                                                data-bs-target="#paymentModal<?php echo (int) $r['id']; ?>"
                                                aria-label="Record Payment">
                                                <i class="fas fa-receipt"></i>
                                            </button>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                    id="statusLiveEmptyState">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:64px;height:64px;">
                        <i class="fas fa-search text-primary fa-lg"></i>
                    </div>
                    <h6 class="fw-bold mb-1">No Matching Units</h6>
                    <p class="text-muted small mb-3">No rentals match your active search or status filter.</p>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="statusLiveResetBtn">Clear
                        Filters</button>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div id="historyPane" class="<?php echo $tab === 'history' ? '' : 'd-none'; ?>">
        <div class="bento-panel" id="approvedHistoryCard">
            <div class="bento-panel-head flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-history me-2 text-primary"></i>Approved History</h6>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                    <form method="GET" action="payments.php" id="historySearchForm" class="m-0">
                        <input type="hidden" name="tab" value="history">
                        <?php if ($payMethod !== ''): ?>
                            <input type="hidden" name="pmethod" value="<?php echo h($payMethod); ?>">
                        <?php endif; ?>
                        <div class="smart-search-group smart-search-compact">
                            <i class="fas fa-search smart-search-icon"></i>
                            <input type="text" name="psearch" id="historySearchInput" class="smart-search-input"
                                placeholder="Search approved receipts..." autocomplete="off"
                                value="<?php echo h($paySearch); ?>">
                            <kbd class="smart-search-kbd <?php echo $paySearch !== '' ? 'd-none' : ''; ?>"
                                id="historySearchKbd" title="Press / to search">/</kbd>
                            <button type="button"
                                class="smart-search-clear <?php echo $paySearch === '' ? 'd-none' : ''; ?>"
                                id="historySearchClear" title="Clear search" aria-label="Clear search">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </form>

                    <div class="filter-chips seg-glide-tabs" id="historyFilterChips">
                        <span class="seg-glide" aria-hidden="true"></span>
                        <?php
                        $baseChipQuery = array_filter([
                            'tab' => 'history',
                            'psearch' => $paySearch,
                            'pscope' => $payScope !== 'all' ? $payScope : '',
                        ], fn($v) => $v !== '');
                        $allChipHref = 'payments.php?' . http_build_query($baseChipQuery);
                        ?>
                        <a href="<?php echo h($allChipHref); ?>"
                            class="filter-chip text-decoration-none <?php echo $payMethod === '' ? 'active' : ''; ?>">
                            All Methods
                        </a>
                        <?php foreach (payment_methods() as $m):
                            $mQuery = array_merge($baseChipQuery, ['pmethod' => $m]);
                            $mHref = 'payments.php?' . http_build_query($mQuery);
                            ?>
                            <a href="<?php echo h($mHref); ?>"
                                class="filter-chip text-decoration-none <?php echo $payMethod === $m ? 'active' : ''; ?>">
                                <?php echo h($m); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div id="approvedHistoryResults">
                <?php if ($paySearch !== '' || $payMethod !== ''):
                    $scopeLabels = ['all' => 'All', 'receipt' => 'Receipt #', 'tenant' => 'Tenant', 'property' => 'Property', 'ref' => 'Ref Code'];
                    $noSearchParams = array_filter(['tab' => 'history', 'pmethod' => $payMethod], fn($v) => $v !== '');
                    $noSearchHref = 'payments.php?' . http_build_query($noSearchParams);
                    $noMethodHref = 'payments.php' . ($baseChipQuery ? '?' . http_build_query($baseChipQuery) : '');
                    ?>
                    <div class="active-filter-bar">
                        <span class="text-muted fw-semibold">Active:</span>
                        <?php if ($paySearch !== ''): ?>
                            <span class="active-pill">
                                <?php echo h($scopeLabels[$payScope]); ?>: "<?php echo h($paySearch); ?>"
                                <a href="<?php echo h($noSearchHref); ?>" class="text-decoration-none text-reset fw-bold"
                                    aria-label="Remove search">&times;</a>
                            </span>
                        <?php endif; ?>
                        <?php if ($payMethod !== ''): ?>
                            <span class="active-pill">
                                Method: <?php echo h($payMethod); ?>
                                <a href="<?php echo h($noMethodHref); ?>" class="text-decoration-none text-reset fw-bold"
                                    aria-label="Remove method filter">&times;</a>
                            </span>
                        <?php endif; ?>
                        <a href="payments.php?tab=history" class="ms-auto text-decoration-none fw-semibold">Reset</a>
                    </div>
                <?php endif; ?>

                <?php if (count($allPayments) === 0): ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:64px;height:64px;">
                            <i class="fas fa-receipt text-primary fa-lg"></i>
                        </div>
                        <h6 class="fw-bold mb-1">
                            <?php echo ($paySearch !== '' || $payMethod !== '') ? 'No Matching Receipts' : 'No Approved Payment History'; ?>
                        </h6>
                        <p class="text-muted small mb-3">
                            <?php echo ($paySearch !== '' || $payMethod !== '') ? 'No approved receipts match your current search or method filter.' : 'Approved receipts will appear here once recorded.'; ?>
                        </p>
                        <?php if ($paySearch !== '' || $payMethod !== ''): ?>
                            <a href="payments.php?tab=history" class="btn btn-sm btn-outline-secondary">Reset Filters</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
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
                                                <?php if (!empty($p['reference_code'])): ?>
                                                    &bull; <span
                                                        class="font-monospace"><?php echo h($p['reference_code']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td><?php echo fmt_date($p['from_due']); ?> &rarr; <?php echo fmt_date($p['to_due']); ?>
                                        </td>
                                        <td class="fw-bold"><?php echo money($p['total_paid']); ?></td>
                                        <td><?php echo h($p['payment_method']); ?></td>
                                        <td class="text-end">
                                            <a href="receipt.php?id=<?php echo (int) $p['receipt_id']; ?>" target="_blank"
                                                class="btn-icon btn-icon-primary" data-bs-toggle="tooltip"
                                                data-bs-placement="top" title="Print Receipt" aria-label="Print Receipt">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($pg['pages'] > 1): ?>
                        <div class="px-3 pt-3">
                            <?php echo pagination_html($pg); ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (true): ?>
        <?php foreach ($rentals as $r):
            $pid = (int) $r['id'];
            $a = $r['arrears']; ?>
            <div class="modal fade" id="paymentModal<?php echo $pid; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content moveout-modal">
                        <div class="moveout-modal-hero border-bottom">
                            <div class="moveout-hero-icon" style="background: #eff6ff; color: #2563eb;">
                                <i class="fas fa-receipt"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Record Rent Payment</div>
                                <h5 class="modal-title fw-bold text-truncate mb-0">
                                    <?php echo h($r['property_name'] . ' — ' . $r['unit_name']); ?>
                                </h5>
                                <div class="small text-muted mt-1">
                                    <i class="fas fa-user me-1"></i><?php echo h($r['tenant_name']); ?>
                                    <span class="mx-1">&bull;</span>Next Due: <?php echo fmt_date($a['next_due']); ?>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body p-4">
                            <?php echo render_modal_flash('paymentModal' . $pid); ?>

                            <div class="moveout-summary-card mb-4">
                                <div class="moveout-summary-grid">
                                    <div>
                                        <span class="moveout-meta-label"><?php echo date('M Y', strtotime($a['next_due'])); ?>
                                            Balance</span>
                                        <span
                                            class="moveout-meta-val tabular-nums <?php echo $a['current_balance'] > 0.004 ? 'text-danger' : 'text-success'; ?>">
                                            <?php echo $a['current_balance'] < -0.004 ? 'Credit: ' . money(abs($a['current_balance'])) : money($a['current_balance']); ?>
                                        </span>
                                    </div>
                                    <div>
                                        <span class="moveout-meta-label">Total Owed / Credit</span>
                                        <span
                                            class="moveout-meta-val tabular-nums <?php echo $a['owed'] > 0.004 ? 'text-danger' : ($a['owed'] < -0.004 ? 'text-success' : ''); ?>">
                                            <?php echo $a['owed'] < -0.004 ? 'Credit: ' . money(abs($a['owed'])) : ($a['owed'] > 0.004 ? money($a['owed']) : 'Clear'); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <form method="POST" action="payments.php">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="property_id" value="<?php echo $pid; ?>">

                                <div class="reg-section-label mb-3"><i class="fas fa-money-bill-wave"></i> Payment Details
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="pay_amount_<?php echo $pid; ?>"
                                            class="form-label small fw-semibold text-muted">Amount to Pay</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light fw-semibold">Kshs</span>
                                            <input type="number" id="pay_amount_<?php echo $pid; ?>"
                                                class="form-control tabular-nums" name="payment_amount" step="0.01" min="0.01"
                                                required placeholder="0.00">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="pay_date_<?php echo $pid; ?>"
                                            class="form-label small fw-semibold text-muted">Payment Date</label>
                                        <input type="date" id="pay_date_<?php echo $pid; ?>" class="form-control"
                                            name="payment_date" value="<?php echo $today; ?>" max="<?php echo $today; ?>"
                                            required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="pay_method_<?php echo $pid; ?>"
                                            class="form-label small fw-semibold text-muted">Method</label>
                                        <select id="pay_method_<?php echo $pid; ?>" class="form-select" name="payment_method">
                                            <?php foreach (payment_methods() as $m): ?>
                                                <option value="<?php echo h($m); ?>"><?php echo h($m); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4" id="pay_ref_wrap_<?php echo $pid; ?>" style="display: none;">
                                        <label for="pay_ref_<?php echo $pid; ?>"
                                            class="form-label small fw-semibold text-muted">Trans. Code</label>
                                        <input type="text" id="pay_ref_<?php echo $pid; ?>" class="form-control"
                                            name="reference_code" placeholder="SJK...">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="pay_tax_<?php echo $pid; ?>"
                                            class="form-label small fw-semibold text-muted">Tax Rate (%)</label>
                                        <input type="number" id="pay_tax_<?php echo $pid; ?>" class="form-control tabular-nums"
                                            name="tax_rate" value="<?php echo h(DEFAULT_TAX_RATE); ?>" min="0" max="100"
                                            step="0.01" required>
                                    </div>
                                    <div class="col-12">
                                        <label for="pay_remarks_<?php echo $pid; ?>"
                                            class="form-label small fw-semibold text-muted">Remarks</label>
                                        <input type="text" id="pay_remarks_<?php echo $pid; ?>" class="form-control"
                                            name="remarks" placeholder="Optional note or description">
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                                    <button type="button" class="btn btn-light rounded-pill px-4"
                                        data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" name="make_payment"
                                        class="btn btn-primary rounded-pill px-4 fw-semibold">
                                        <i class="fas fa-check-circle me-2"></i>Submit Payment
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <?php foreach ($pendingReceipts as $pr):
            $rid = (int) $pr['id']; ?>
            <div class="modal fade" id="approveModal<?php echo $rid; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content moveout-modal">
                        <div class="moveout-modal-hero border-bottom">
                            <div class="moveout-hero-icon tone-success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Payment Verification</div>
                                <h5 class="modal-title fw-bold mb-0">Approve Payment</h5>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <form method="POST" action="payments.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="receipt_id" value="<?php echo $rid; ?>">

                            <div class="modal-body p-4">
                                <div class="moveout-summary-card mb-3">
                                    <div class="moveout-summary-grid">
                                        <div>
                                            <span class="moveout-meta-label">Tenant</span>
                                            <span class="moveout-meta-val"><?php echo h($pr['tenant_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Amount</span>
                                            <span
                                                class="moveout-meta-val text-success tabular-nums"><?php echo money($pr['total']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Property</span>
                                            <span
                                                class="moveout-meta-val"><?php echo h($pr['property_name'] . ' — ' . $pr['unit_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Method &amp; Date</span>
                                            <span class="moveout-meta-val"><?php echo h($pr['payment_method']); ?> &bull;
                                                <?php echo fmt_date($pr['payment_date']); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="moveout-info-strip">
                                    <i class="fas fa-receipt"></i>
                                    <span>Approving marks this payment as paid and makes the receipt available to the
                                        tenant.</span>
                                </div>
                            </div>

                            <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light rounded-pill px-4"
                                    data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="approve_payment"
                                    class="btn btn-success rounded-pill px-4 fw-semibold">
                                    <i class="fas fa-check me-2"></i>Approve Payment
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="declineModal<?php echo $rid; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content moveout-modal">
                        <div class="moveout-modal-hero border-bottom">
                            <div class="moveout-hero-icon tone-danger">
                                <i class="fas fa-times-circle"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Payment Verification</div>
                                <h5 class="modal-title fw-bold mb-0">Decline Payment</h5>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <form method="POST" action="payments.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="receipt_id" value="<?php echo $rid; ?>">

                            <div class="modal-body p-4">
                                <div class="moveout-summary-card mb-3">
                                    <div class="moveout-summary-grid">
                                        <div>
                                            <span class="moveout-meta-label">Tenant</span>
                                            <span class="moveout-meta-val"><?php echo h($pr['tenant_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Amount</span>
                                            <span
                                                class="moveout-meta-val text-danger tabular-nums"><?php echo money($pr['total']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Property</span>
                                            <span
                                                class="moveout-meta-val"><?php echo h($pr['property_name'] . ' — ' . $pr['unit_name']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Method &amp; Date</span>
                                            <span class="moveout-meta-val"><?php echo h($pr['payment_method']); ?> &bull;
                                                <?php echo fmt_date($pr['payment_date']); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label for="decline_reason_<?php echo $rid; ?>"
                                        class="form-label small fw-semibold text-muted">
                                        Reason for Declining
                                    </label>
                                    <textarea id="decline_reason_<?php echo $rid; ?>" name="decline_reason" class="form-control"
                                        rows="3" required
                                        placeholder="e.g. Receipt is blurry, wrong amount sent, or unverified reference..."></textarea>
                                    <div class="form-text">This reason will be shared with the tenant.</div>
                                </div>
                            </div>

                            <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light rounded-pill px-4"
                                    data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="decline_payment"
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

<?php
$paymentsJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    initSmartTable({
        inputId: 'statusSearchInput',
        clearId: 'statusSearchClear',
        kbdId: 'statusSearchKbd',
        activeBarId: 'statusActiveFilterBar',
        countId: 'statusResultCount',
        tableWrapId: 'statusTableWrap',
        emptyStateId: 'statusLiveEmptyState',
        resetBtnId: 'statusLiveResetBtn',
        chipsId: 'statusFilterChips',
        tableId: 'statusTable',
        itemLabel: 'unit(s)',
        searchFields: ['property', 'unit', 'tenant'],
        placeholders: {
            all: 'Search property, unit or tenant...',
            property: 'Search by property name...',
            unit: 'Search by unit name...',
            tenant: 'Search by tenant name...'
        },
        chipLabels: { 'Overdue': 'Overdue', 'due': 'Due Soon', 'Up to date': 'Up to date', 'Paid in Advance': 'Paid in Advance' },
        matchChip: function (row, chip) {
            if (chip === 'all') return true;
            if (chip === 'due') return row.dataset.status === 'Due today' || row.dataset.status === 'Due soon';
            return row.dataset.status === chip;
        }
    });

    document.querySelectorAll('[data-tab-target]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var isHistory = btn.dataset.tabParam === 'history';
            var exportBtn = document.getElementById('paymentsExportCsvBtn');
            if (exportBtn) exportBtn.classList.toggle('d-none', !isHistory);

            var pane = document.querySelector(btn.dataset.tabTarget);
            if (pane) {
                requestAnimationFrame(function () {
                    var chips = pane.querySelector('.filter-chips.seg-glide-tabs');
                    var activeChip = chips ? chips.querySelector('.filter-chip.active') : null;
                    if (chips && activeChip && typeof moveSegGlide === 'function') {
                        moveSegGlide(chips, activeChip, true);
                    }
                });
            }
        });
    });

    var hForm = document.getElementById('historySearchForm');
    var hInput = document.getElementById('historySearchInput');
    var hKbd = document.getElementById('historySearchKbd');
    var hClear = document.getElementById('historySearchClear');
    var hResults = document.getElementById('approvedHistoryResults');
    var hChipsWrap = document.getElementById('historyFilterChips');

    function syncHistoryControls(urlStr) {
        var u = new URL(urlStr, window.location.origin);
        var q = u.searchParams.get('psearch') || '';
        var m = u.searchParams.get('pmethod') || '';

        if (hInput && document.activeElement !== hInput) {
            hInput.value = q;
        }
        if (hClear) hClear.classList.toggle('d-none', q.trim() === '');
        if (hKbd) hKbd.classList.toggle('d-none', q.trim() !== '');

        if (hForm) {
            var mHidden = hForm.querySelector('input[name="pmethod"]');
            if (m) {
                if (!mHidden) {
                    mHidden = document.createElement('input');
                    mHidden.type = 'hidden';
                    mHidden.name = 'pmethod';
                    hForm.appendChild(mHidden);
                }
                mHidden.value = m;
            } else if (mHidden) {
                mHidden.remove();
            }
        }

        if (hChipsWrap) {
            var activeChip = null;
            hChipsWrap.querySelectorAll('a.filter-chip').forEach(function (a) {
                var chipMethod = new URL(a.href, window.location.origin).searchParams.get('pmethod') || '';
                var isMatch = chipMethod === m;
                a.classList.toggle('active', isMatch);
                if (isMatch) activeChip = a;
            });
            if (activeChip && typeof moveSegGlide === 'function') {
                moveSegGlide(hChipsWrap, activeChip, false);
            }
        }
    }

    function loadHistory(urlStr) {
        if (!hResults) return;
        hResults.style.opacity = '0.55';
        fetch(urlStr, { headers: { 'X-Requested-With': 'fetch' } })
            .then(function (res) { return res.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextResults = doc.getElementById('approvedHistoryResults');
                if (nextResults) {
                    hResults.innerHTML = nextResults.innerHTML;
                }
                var nextExport = doc.getElementById('paymentsExportCsvBtn');
                var curExport = document.getElementById('paymentsExportCsvBtn');
                if (nextExport && curExport) {
                    curExport.href = nextExport.href;
                }
                var nextChips = doc.getElementById('historyFilterChips');
                if (nextChips && hChipsWrap) {
                    var nextLinks = nextChips.querySelectorAll('a.filter-chip');
                    var curLinks = hChipsWrap.querySelectorAll('a.filter-chip');
                    curLinks.forEach(function (a, idx) {
                        if (nextLinks[idx]) a.href = nextLinks[idx].href;
                    });
                }
                window.history.replaceState({}, '', urlStr);
                syncHistoryControls(urlStr);
            })
            .finally(function () {
                hResults.style.opacity = '';
            });
    }

    if (hForm && hInput && hResults) {
        var hTimer;
        function submitHistoryFetch() {
            var params = new URLSearchParams(new FormData(hForm));
            if (!params.get('psearch')) params.delete('psearch');
            loadHistory('payments.php?' + params.toString());
        }

        hForm.addEventListener('submit', function (e) {
            e.preventDefault();
            clearTimeout(hTimer);
            submitHistoryFetch();
        });

        hInput.addEventListener('input', function () {
            var empty = hInput.value.trim() === '';
            if (hClear) hClear.classList.toggle('d-none', empty);
            if (hKbd) hKbd.classList.toggle('d-none', !empty);
            clearTimeout(hTimer);
            hTimer = setTimeout(submitHistoryFetch, 350);
        });

        if (hClear) {
            hClear.addEventListener('click', function () {
                hInput.value = '';
                hClear.classList.add('d-none');
                if (hKbd) hKbd.classList.remove('d-none');
                submitHistoryFetch();
                hInput.focus();
            });
        }

        document.addEventListener('keydown', function (e) {
            if (
                e.key === '/' &&
                hInput.offsetParent !== null &&
                !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) &&
                !document.querySelector('.modal.show')
            ) {
                e.preventDefault();
                hInput.focus();
            }
        });
    }

    if (hChipsWrap) {
        hChipsWrap.addEventListener('click', function (e) {
            var link = e.target.closest('a.filter-chip');
            if (!link) return;
            e.preventDefault();
            loadHistory(link.href);
        });
    }

    if (hResults) {
        hResults.addEventListener('click', function (e) {
            var link = e.target.closest('.pagination a, .active-filter-bar a, a.btn-outline-secondary');
            if (!link) return;
            e.preventDefault();
            loadHistory(link.href);
        });
    }
});
JS;
page_footer($paymentsJs);
?>