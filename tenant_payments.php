<?php
require_once 'helpers.php';
require_tenant();

$me = current_user_id();
$today = date('Y-m-d');
$q = trim((string) ($_GET['q'] ?? ''));
$scope = trim((string) ($_GET['scope'] ?? 'all'));
if (!in_array($scope, ['all', 'receipt', 'property', 'ref'], true)) {
    $scope = 'all';
}
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($statusFilter, ['all', 'approved', 'pending', 'declined'], true)) {
    $statusFilter = 'all';
}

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

if ($statusFilter === 'approved') {
    $where[] = "r.received_by IS NOT NULL";
} elseif ($statusFilter === 'declined') {
    $where[] = "r.received_by IS NULL AND r.status = 'Declined'";
} elseif ($statusFilter === 'pending') {
    $where[] = "r.received_by IS NULL AND (r.status IS NULL OR r.status <> 'Declined')";
}

if ($q !== '') {
    $term = like_term($q);
    if ($scope === 'receipt') {
        $digits = preg_replace('/\D+/', '', $q);
        if ($digits !== '') {
            $where[] = "CAST(r.id AS CHAR) LIKE ?";
            $params[] = "%$digits%";
            $types .= "s";
        } else {
            $where[] = "1=0";
        }
    } elseif ($scope === 'property') {
        $where[] = "(pr.property_name LIKE ? OR pr.unit_name LIKE ?)";
        array_push($params, $term, $term);
        $types .= "ss";
    } elseif ($scope === 'ref') {
        $where[] = "r.reference_code LIKE ?";
        $params[] = $term;
        $types .= "s";
    } else {
        $where[] = "(pr.property_name LIKE ? OR pr.unit_name LIKE ? OR r.reference_code LIKE ? OR CAST(r.id AS CHAR) LIKE ?)";
        array_push($params, $term, $term, $term, $term);
        $types .= "ssss";
    }
}
$whereClause = implode(" AND ", $where);

$total = (int) db_value(
    "SELECT COUNT(DISTINCT r.id)
     FROM receipts r
     JOIN payments p ON p.receipt_id = r.id
     LEFT JOIN properties pr ON pr.id = r.property_id
     WHERE $whereClause",
    $types,
    $params
);
$pg = paginate($total);
$newPaymentIds = [];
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
     ORDER BY r.created_at DESC
     LIMIT ? OFFSET ?",
    $types . 'ii',
    array_merge($params, [$pg['per'], $pg['offset']])
);

page_header('Payment History', '', [
    'subtitle' => 'A complete record of all your rent payments and receipts.',
]);
$highlightId = clean($_GET['highlight'] ?? '');
?>

<div class="container-fluid px-0">
    <div class="bento-panel p-0 overflow-hidden" id="tenantPaymentsCard">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i class="fas fa-receipt me-2 text-primary"></i>My Receipts</h6>
                <span
                    class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo number_format($total); ?>
                    receipt(s)</span>
            </div>
        </div>

        <div class="table-toolbar no-print">
            <form method="GET" action="tenant_payments.php" id="tpSearchForm" class="m-0">
                <?php if ($statusFilter !== 'all'): ?>
                    <input type="hidden" name="status" value="<?php echo h($statusFilter); ?>">
                <?php endif; ?>
                <div class="smart-search-group">
                    <select name="scope" id="tpSearchScope" class="smart-search-scope" aria-label="Search field">
                        <option value="all" <?php echo selected($scope, 'all'); ?>>All Fields</option>
                        <option value="receipt" <?php echo selected($scope, 'receipt'); ?>>Receipt #</option>
                        <option value="property" <?php echo selected($scope, 'property'); ?>>Property</option>
                        <option value="ref" <?php echo selected($scope, 'ref'); ?>>Ref Code</option>
                    </select>
                    <i class="fas fa-search smart-search-icon"></i>
                    <input type="text" name="q" id="tpSearchInput" class="smart-search-input"
                        placeholder="Search receipts, property or ref..." autocomplete="off"
                        value="<?php echo h($q); ?>">
                    <kbd class="smart-search-kbd <?php echo $q !== '' ? 'd-none' : ''; ?>" id="tpSearchKbd"
                        title="Press / to search">/</kbd>
                    <button type="button" class="smart-search-clear <?php echo $q === '' ? 'd-none' : ''; ?>"
                        id="tpSearchClear" title="Clear search" aria-label="Clear search">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </form>

            <div class="filter-chips">
                <?php
                $baseChipQuery = array_filter([
                    'q' => $q,
                    'scope' => $scope !== 'all' ? $scope : '',
                ], fn($v) => $v !== '');
                $statusChips = ['all' => 'All', 'approved' => 'Approved', 'pending' => 'Pending', 'declined' => 'Declined'];
                foreach ($statusChips as $key => $label):
                    $cQuery = $key === 'all' ? $baseChipQuery : array_merge($baseChipQuery, ['status' => $key]);
                    $cHref = 'tenant_payments.php' . ($cQuery ? '?' . http_build_query($cQuery) : '');
                    ?>
                    <a href="<?php echo h($cHref); ?>"
                        class="filter-chip text-decoration-none <?php echo $statusFilter === $key ? 'active' : ''; ?>">
                        <?php echo h($label); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php
        $hasActive = ($q !== '' || $statusFilter !== 'all');
        if ($hasActive):
            $scopeLabels = ['all' => 'All', 'receipt' => 'Receipt #', 'property' => 'Property', 'ref' => 'Ref Code'];
            $noSearchHref = 'tenant_payments.php' . ($statusFilter !== 'all' ? '?status=' . urlencode($statusFilter) : '');
            $noStatusHref = 'tenant_payments.php' . ($baseChipQuery ? '?' . http_build_query($baseChipQuery) : '');
            ?>
            <div class="active-filter-bar">
                <span class="text-muted fw-semibold">Active:</span>
                <?php if ($q !== ''): ?>
                    <span class="active-pill">
                        <?php echo h($scopeLabels[$scope]); ?>: "<?php echo h($q); ?>"
                        <a href="<?php echo h($noSearchHref); ?>" class="text-decoration-none text-reset fw-bold"
                            aria-label="Remove search">&times;</a>
                    </span>
                <?php endif; ?>
                <?php if ($statusFilter !== 'all'): ?>
                    <span class="active-pill">
                        Status: <?php echo h(ucfirst($statusFilter)); ?>
                        <a href="<?php echo h($noStatusHref); ?>" class="text-decoration-none text-reset fw-bold"
                            aria-label="Remove status filter">&times;</a>
                    </span>
                <?php endif; ?>
                <a href="tenant_payments.php" class="btn btn-link btn-sm text-decoration-none p-0 ms-auto">Clear all</a>
            </div>
        <?php endif; ?>

        <?php if (empty($payments)): ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:56px;height:56px;">
                    <i class="fas fa-receipt text-primary"></i>
                </div>
                <h6 class="fw-bold mb-1"><?php echo $hasActive ? 'No Matching Receipts' : 'No Payment History'; ?></h6>
                <p class="text-muted small mb-3">
                    <?php echo $hasActive ? 'No receipts match your current search or status filter.' : 'Your rent payments and receipts will appear here.'; ?>
                </p>
                <?php if ($hasActive): ?>
                    <a href="tenant_payments.php" class="btn btn-sm btn-outline-secondary">Reset Filters</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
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
                        <?php foreach ($payments as $p): ?>
                            <tr id="payment-history-row-<?php echo (int) $p['receipt_id']; ?>"
                                class="<?php echo $highlightId === 'pay-' . $p['receipt_id'] ? 'table-highlight-row' : ''; ?>">
                                <td><span class="receipt-no">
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
                                    <div class="fw-semibold">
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
                                        <span class="badge bg-danger rounded-pill" data-bs-toggle="tooltip" data-bs-placement="top"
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
            <?php if ($pg['pages'] > 1): ?>
                <div class="px-4 py-3 border-top">
                    <?php echo pagination_html($pg); ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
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
    var tpForm = document.getElementById('tpSearchForm');
    var tpInput = document.getElementById('tpSearchInput');
    var tpScope = document.getElementById('tpSearchScope');
    var tpClear = document.getElementById('tpSearchClear');
    var tpKbd = document.getElementById('tpSearchKbd');

    if (tpForm && tpInput) {
        var tpTimer;
        var tpPlaceholders = {
            all: 'Search receipts, property or ref...',
            receipt: 'Search by receipt number...',
            property: 'Search by property or unit...',
            ref: 'Search by reference code...'
        };
        if (tpScope && tpPlaceholders[tpScope.value]) {
            tpInput.placeholder = tpPlaceholders[tpScope.value];
        }

        function syncTpIndicators() {
            var hasVal = tpInput.value.trim() !== '';
            if (tpClear) tpClear.classList.toggle('d-none', !hasVal);
            if (tpKbd) tpKbd.classList.toggle('d-none', hasVal || document.activeElement === tpInput);
        }

        tpInput.addEventListener('focus', syncTpIndicators);
        tpInput.addEventListener('blur', syncTpIndicators);
        tpInput.addEventListener('input', function () {
            syncTpIndicators();
            clearTimeout(tpTimer);
            tpTimer = setTimeout(function () {
                tpForm.submit();
            }, 2000);
        });

        if (tpScope) {
            tpScope.addEventListener('change', function () {
                tpInput.placeholder = tpPlaceholders[tpScope.value] || tpPlaceholders.all;
                if (tpInput.value.trim() !== '') {
                    tpForm.submit();
                } else {
                    tpInput.focus();
                }
            });
        }

        if (tpClear) {
            tpClear.addEventListener('click', function () {
                tpInput.value = '';
                tpForm.submit();
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
            var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || document.querySelector('.modal.show')) return;
            e.preventDefault();
            tpInput.focus();
        });
    }
});
JS;

page_footer($pageJs);
?>