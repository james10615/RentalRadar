<?php
require_once 'helpers.php';
require_tenant();

$me = current_user_id();
$today = date('Y-m-d');

$activeLeaseId = (int) db_value(
    "SELECT id FROM leases WHERE tenant_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1",
    's',
    [$me]
);
$showAllHistory = (($_GET['history'] ?? '') === '1');

$where = ["r.tenant_id = ?"];
$params = [$me];
$types = "s";

if ($activeLeaseId > 0 && !$showAllHistory) {
    $where[] = "p.lease_id = ?";
    $params[] = $activeLeaseId;
    $types .= "i";
}

$whereClause = implode(" AND ", $where);

$total = 0;
$newPaymentIds = [];
$payments = [];

if ($activeLeaseId > 0) {
    $notifRows = db_all(
        "SELECT link FROM tenant_notifications WHERE tenant_id = ? AND is_read = 0 AND type = 'payment_approved'",
        's',
        [$me]
    );
    foreach ($notifRows as $n) {
        if (preg_match('/id=(\d+)/', (string) $n['link'], $m)) {
            $newPaymentIds[] = (int) $m[1];
        }
    }
    $payments = db_all(
        "SELECT r.id AS receipt_id, r.payment_date, r.created_at, r.payment_method, r.reference_code,
                SUM(p.amount_paid) AS total_amount,
                MIN(p.payment_due_date) AS from_due,
                MAX(p.payment_due_date) AS to_due,
                COUNT(p.id) AS cycle_count,
                pr.property_name, pr.unit_name, r.received_by, r.status, r.remarks
         FROM receipts r
         JOIN payments p ON p.receipt_id = r.id
         LEFT JOIN properties pr ON pr.id = r.property_id
         WHERE $whereClause
         GROUP BY r.id
         ORDER BY r.created_at DESC",
        $types,
        $params
    );
    $total = count($payments);
}

$pastLeases = db_all(
    "SELECT l2.id AS past_lease_id, l2.start_date, l2.end_date, l2.move_out_date,
            pr2.property_name, pr2.unit_name,
            COALESCE(SUM(pay.amount_paid), 0) AS total_paid
     FROM leases l2
     JOIN properties pr2 ON pr2.id = l2.property_id
     LEFT JOIN payments pay ON pay.lease_id = l2.id
     WHERE l2.tenant_id = ? AND l2.status = 'Ended'
     GROUP BY l2.id
     ORDER BY l2.start_date DESC",
    's',
    [$me]
);

$tab = $_GET['tab'] ?? '';
if (!in_array($tab, ['receipts', 'previous'], true)) {
    $tab = 'receipts';
}

$headerActions = '';
if ($activeLeaseId > 0 && !empty($pastLeases)) {
    ob_start(); ?>
    <nav class="report-seg-tabs seg-glide-tabs no-print" aria-label="Payment Views">
        <span class="seg-glide" aria-hidden="true"></span>
        <a href="tenant_payments.php?tab=receipts" data-tab-target="#myReceiptsPane" data-tab-param="receipts"
            class="report-seg-btn <?php echo $tab === 'receipts' ? 'active' : ''; ?>">
            <i class="fas fa-receipt"></i><span>My Receipts</span>
            <span class="maint-seg-count"><?php echo $total; ?></span>
        </a>
        <a href="tenant_payments.php?tab=previous" data-tab-target="#previousLeasesPane" data-tab-param="previous"
            class="report-seg-btn <?php echo $tab === 'previous' ? 'active' : ''; ?>">
            <i class="fas fa-box-archive"></i><span>Previous Leases</span>
            <span class="maint-seg-count"><?php echo count($pastLeases); ?></span>
        </a>
    </nav>
    <?php
    $headerActions = ob_get_clean();
}

page_header('Payment History', '', [
    'subtitle' => 'A complete record of all your rent payments and receipts.',
    'actions' => $headerActions,
]);
$highlightId = clean($_GET['highlight'] ?? '');
?>

<div class="container-fluid px-0">
    <?php if ($activeLeaseId <= 0 && empty($pastLeases)): ?>
        <div class="bento-panel d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                style="width:56px;height:56px;">
                <i class="fas fa-receipt text-primary fa-lg"></i>
            </div>
            <h6 class="fw-bold mb-1">No Payments or Leases Yet</h6>
            <p class="text-muted small mb-0">Your payment history and lease receipts will appear here once a lease is
                active.</p>
        </div>
    <?php endif; ?>

    <?php if ($activeLeaseId > 0): ?>
        <div id="myReceiptsPane" class="<?php echo $tab === 'receipts' ? '' : 'd-none'; ?>">
            <div class="bento-panel p-0 overflow-hidden" id="tenantPaymentsCard">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold"><i class="fas fa-receipt me-2 text-primary"></i>My Receipts</h6>
                        <span class="d-none" id="tpResultCount"></span>
                    </div>

                    <?php if (!empty($payments)): ?>
                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                            <div class="smart-search-group smart-search-compact">
                                <i class="fas fa-search smart-search-icon"></i>
                                <input type="text" id="tpSearchInput" class="smart-search-input"
                                    placeholder="Search receipt, property or ref..." autocomplete="off">
                                <kbd class="smart-search-kbd" id="tpSearchKbd" title="Press / to search">/</kbd>
                                <button type="button" class="smart-search-clear d-none" id="tpSearchClear" title="Clear search"
                                    aria-label="Clear search">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>

                            <div class="filter-chips seg-glide-tabs" id="tpFilterChips">
                                <span class="seg-glide" aria-hidden="true"></span>
                                <button type="button" class="filter-chip active" data-chip="all">All</button>
                                <button type="button" class="filter-chip" data-chip="approved">Approved</button>
                                <button type="button" class="filter-chip" data-chip="pending">Pending</button>
                                <button type="button" class="filter-chip" data-chip="declined">Declined</button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="active-filter-bar d-none no-print" id="tpActiveFilterBar"></div>

                <?php if (empty($payments)): ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:56px;height:56px;">
                            <i class="fas fa-receipt text-primary"></i>
                        </div>
                        <h6 class="fw-bold mb-1">No Payment History</h6>
                        <p class="text-muted small mb-0">Your rent payments and receipts will appear here.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive" id="tpTableWrap">
                        <table class="table table-hover mb-0" id="tpTable">
                            <thead>
                                <tr>
                                    <th>Receipt No.</th>
                                    <th>Date & Time</th>
                                    <th>Property / Unit</th>
                                    <th>Covers</th>
                                    <th>Amount Paid</th>
                                    <th>Method</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $p):
                                    $rowStatus = $p['received_by'] ? 'approved' : ($p['status'] === 'Declined' ? 'declined' : 'pending');
                                    ?>
                                    <tr id="payment-history-row-<?php echo (int) $p['receipt_id']; ?>"
                                        class="<?php echo $highlightId === 'pay-' . $p['receipt_id'] ? 'table-highlight-row' : ''; ?>"
                                        data-receipt="<?php echo h(receipt_no($p['receipt_id']) . ' ' . $p['receipt_id']); ?>"
                                        data-property="<?php echo h(($p['property_name'] ?? '') . ' ' . ($p['unit_name'] ?? '')); ?>"
                                        data-ref="<?php echo h($p['reference_code'] ?? ''); ?>"
                                        data-status="<?php echo $rowStatus; ?>">
                                        <td><span class="receipt-no" data-hl="receipt">
                                                <?php echo receipt_no($p['receipt_id']); ?>
                                            </span></td>
                                        <td>
                                            <div class="fw-semibold tabular-nums">
                                                <?php echo date('d M Y', strtotime($p['payment_date'])); ?>
                                            </div>
                                            <div class="small text-muted tabular-nums">
                                                <?php echo date('H:i', strtotime($p['created_at'])); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="fw-semibold" data-hl="property">
                                                <?php echo h($p['property_name']); ?>
                                            </div>
                                            <div class="small text-muted">
                                                <?php echo h($p['unit_name']); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="small tabular-nums">
                                                <?php echo fmt_date($p['from_due']); ?> &rarr;
                                                <?php echo fmt_date($p['to_due']); ?>
                                            </div>
                                            <div class="small text-muted" style="font-size:0.7rem;">
                                                <?php echo (int) $p['cycle_count']; ?> month(s)
                                            </div>
                                        </td>
                                        <td class="fw-bold tabular-nums">
                                            <?php echo money($p['total_amount']); ?>
                                            <?php if (in_array((int) $p['receipt_id'], $newPaymentIds, true)): ?>
                                                <span class="badge bg-success rounded-pill ms-1">New</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border">
                                                <?php echo h($p['payment_method']); ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($p['received_by']): ?>
                                                <a href="receipt.php?id=<?php echo (int) $p['receipt_id']; ?>" target="_blank"
                                                    class="btn-icon btn-icon-primary" data-bs-toggle="tooltip" data-bs-placement="top"
                                                    title="Print Receipt" aria-label="Print Receipt">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            <?php elseif ($p['status'] === 'Declined'): ?>
                                                <span class="badge bg-danger rounded-pill" data-bs-toggle="tooltip"
                                                    data-bs-placement="top"
                                                    title="Reason: <?php echo h($p['remarks'] ?: 'No reason provided'); ?>">
                                                    <i class="fas fa-times-circle me-1"></i> Declined
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark rounded-pill">
                                                    <i class="fas fa-clock me-1"></i> Pending Approval
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                        id="tpLiveEmptyState">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            id="tpLiveEmptyIconWrap" style="width:52px;height:52px;">
                            <i class="fas fa-search text-primary" id="tpLiveEmptyIcon"></i>
                        </div>
                        <h6 class="fw-bold mb-1" id="tpLiveEmptyTitle">No Matching Receipts</h6>
                        <p class="text-muted small mb-0" id="tpLiveEmptyText">No receipts match your search or status filter.
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if (!empty($pastLeases)): ?>
        <div id="previousLeasesPane" class="<?php echo ($activeLeaseId <= 0 || $tab === 'previous') ? '' : 'd-none'; ?>">
            <div class="bento-panel p-0 overflow-hidden">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-box-archive me-2 text-primary"></i>Previous Leases (
                        <?php echo count($pastLeases); ?>)
                    </h6>
                </div>
                <div class="accordion accordion-flush" id="prevLeaseAccordion">
                    <?php foreach ($pastLeases as $pl):
                        $plId = (int) $pl['past_lease_id']; ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#prevLeaseCollapse<?php echo $plId; ?>" aria-expanded="false">
                                    <div class="d-flex justify-content-between w-100 me-3">
                                        <span>
                                            <?php echo h($pl['property_name'] . ' — ' . $pl['unit_name']); ?>
                                        </span>
                                        <span class="small text-muted">
                                            <?php echo fmt_date($pl['start_date']); ?> &rarr;
                                            <?php echo fmt_date($pl['move_out_date'] ?: $pl['end_date']); ?>
                                            &bull; Paid:
                                            <?php echo money($pl['total_paid']); ?>
                                        </span>
                                    </div>
                                </button>
                            </h2>
                            <div id="prevLeaseCollapse<?php echo $plId; ?>"
                                class="accordion-collapse collapse prev-lease-collapse" data-lease-id="<?php echo $plId; ?>"
                                data-loaded="0" data-bs-parent="#prevLeaseAccordion">
                                <div class="accordion-body p-0">
                                    <div class="text-center py-3 text-muted small"><i class="fas fa-spinner fa-spin"></i></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
$scrollTargetId = '';
if ($highlightId !== '' && strpos($highlightId, 'pay-') === 0) {
    $scrollTargetId = 'payment-history-row-' . (int) substr($highlightId, 4);
}

$scrollJs = $scrollTargetId !== ''
    ? "var hl = document.getElementById('" . $scrollTargetId . "'); if (hl) { hl.scrollIntoView({behavior: 'smooth', block: 'center'}); }\n"
    : "";

$pageJs = $scrollJs . <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    if (document.getElementById('tpTable')) {
        initSmartTable({
            inputId: 'tpSearchInput',
            clearId: 'tpSearchClear',
            kbdId: 'tpSearchKbd',
            activeBarId: 'tpActiveFilterBar',
            countId: 'tpResultCount',
            tableWrapId: 'tpTableWrap',
            emptyStateId: 'tpLiveEmptyState',
            chipsId: 'tpFilterChips',
            tableId: 'tpTable',
            itemLabel: 'receipt(s)',
            searchFields: ['receipt', 'property', 'ref'],
            placeholders: {
                all: 'Search receipt, property or ref...'
            },
            chipLabels: {
                approved: 'Approved',
                pending: 'Pending',
                declined: 'Declined'
            },
            matchChip: function (row, chip) {
                if (chip === 'all') return true;
                return row.dataset.status === chip;
            }
        });

        var tpEmptyStates = {
            search: {
                wrapClass: 'bg-primary bg-opacity-10',
                iconClass: 'fas fa-search text-primary',
                title: 'No Matching Receipts',
                text: 'No receipts match your search or status filter.'
            },
            all: {
                wrapClass: 'bg-primary bg-opacity-10',
                iconClass: 'fas fa-receipt text-primary',
                title: 'No Payment History',
                text: 'Your rent payments and receipts will appear here.'
            },
            approved: {
                wrapClass: 'bg-success bg-opacity-10',
                iconClass: 'fas fa-check-circle text-success',
                title: 'No Approved Payments',
                text: 'Approved rent payments and printable receipts will appear here.'
            },
            pending: {
                wrapClass: 'bg-warning bg-opacity-10',
                iconClass: 'fas fa-clock text-warning',
                title: 'No Pending Payments',
                text: 'You have no payments awaiting approval right now.'
            },
            declined: {
                wrapClass: 'bg-danger bg-opacity-10',
                iconClass: 'fas fa-times-circle text-danger',
                title: 'No Declined Payments',
                text: 'None of your submitted payments have been declined.'
            }
        };

        var tpSearchInput = document.getElementById('tpSearchInput');
        var tpChipsWrap = document.getElementById('tpFilterChips');
        var tpSearchClear = document.getElementById('tpSearchClear');
        var tpActiveBar = document.getElementById('tpActiveFilterBar');
        var tpIconWrap = document.getElementById('tpLiveEmptyIconWrap');
        var tpIcon = document.getElementById('tpLiveEmptyIcon');
        var tpTitle = document.getElementById('tpLiveEmptyTitle');
        var tpText = document.getElementById('tpLiveEmptyText');

        function updateTpEmptyState() {
            var hasSearch = tpSearchInput && tpSearchInput.value.trim() !== '';
            var activeChipEl = tpChipsWrap ? tpChipsWrap.querySelector('.filter-chip.active') : null;
            var key = hasSearch ? 'search' : (activeChipEl ? activeChipEl.dataset.chip : 'all');
            var cfg = tpEmptyStates[key] || tpEmptyStates.all;

            if (tpIconWrap) {
                tpIconWrap.className = 'rounded-circle d-flex align-items-center justify-content-center mb-3 ' + cfg.wrapClass;
            }
            if (tpIcon) tpIcon.className = cfg.iconClass;
            if (tpTitle) tpTitle.textContent = cfg.title;
            if (tpText) tpText.textContent = cfg.text;
        }

        if (tpSearchInput) {
            tpSearchInput.addEventListener('input', function () {
                setTimeout(updateTpEmptyState, 90);
            });
        }
        if (tpChipsWrap) {
            tpChipsWrap.addEventListener('click', function (e) {
                if (e.target.closest('.filter-chip')) {
                    setTimeout(updateTpEmptyState, 0);
                }
            });
        }
        if (tpSearchClear) {
            tpSearchClear.addEventListener('click', function () {
                setTimeout(updateTpEmptyState, 0);
            });
        }
        if (tpActiveBar) {
            tpActiveBar.addEventListener('click', function (e) {
                if (e.target.closest('[data-clear]')) {
                    setTimeout(updateTpEmptyState, 0);
                }
            });
        }

        updateTpEmptyState();
    }

    document.addEventListener('shown.bs.collapse', function (e) {
        var panel = e.target;
        if (!panel.classList.contains('prev-lease-collapse') || panel.dataset.loaded === '1') return;
        var body = panel.querySelector('.accordion-body');
        fetch('tenant_lease_payment_history.php?lease_id=' + panel.dataset.leaseId)
            .then(function (res) { return res.text(); })
            .then(function (html) {
                body.innerHTML = html;
                panel.dataset.loaded = '1';
            })
            .catch(function () {
                body.innerHTML = '<div class="text-center py-3 text-danger small">Failed to load payment history.</div>';
            });
    });
});
JS;

page_footer($pageJs);
?>