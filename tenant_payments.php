<?php
require_once 'helpers.php';
require_tenant();

$me = current_user_id();
$today = date('Y-m-d');
$total = (int) db_value("SELECT COUNT(DISTINCT receipt_id) FROM payments WHERE tenant_id = ?", 's', [$me]);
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
     WHERE r.tenant_id = ?
     GROUP BY r.id
     ORDER BY r.created_at DESC
     LIMIT ? OFFSET ?",
    'sii',
    [$me, $pg['per'], $pg['offset']]
);

page_header('');
$highlightId = clean($_GET['highlight'] ?? '');
?>


<div class="container-fluid px-0">

    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Payment History</h4>
            <p class="text-muted small mb-0">A complete record of all your rent payments and receipts.</p>
        </div>
        <a href="tenant_dashboard.php" class="btn btn-outline-secondary rounded-pill px-4">
            <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
        </a>
    </div>

    <div class="card payment-card">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-receipt me-2 text-primary"></i>My Receipts</h5>
        </div>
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
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">No payments found in your history.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payments as $p): ?>
                            <tr id="payment-history-row-<?php echo (int) $p['receipt_id']; ?>"
                                class="<?php echo $highlightId === 'pay-' . $p['receipt_id'] ? 'table-highlight-row' : ''; ?>">
                                <td><span class="receipt-no">
                                        <?php echo receipt_no($p['receipt_id']); ?>
                                    </span></td>
                                <td>
                                    <div class="fw-semibold">
                                        <?php echo date('d M Y', strtotime($p['payment_date'])); ?>
                                    </div>
                                    <div class="small text-muted">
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
                                    <div class="small">
                                        <?php echo fmt_date($p['from_due']); ?> &rarr;
                                        <?php echo fmt_date($p['to_due']); ?>
                                    </div>
                                    <div class="small text-muted" style="font-size:0.7rem;">
                                        <?php echo (int) $p['cycle_count']; ?> month(s)
                                    </div>
                                </td>
                                <td class="fw-bold">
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
                                            class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                            <i class="fas fa-download me-1"></i> Receipt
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
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="p-3">
            <?php echo pagination_html($pg); ?>
        </div>
    </div>
</div>





<?php
$scrollTargetId = '';
if ($highlightId !== '' && strpos($highlightId, 'pay-') === 0) {
    $scrollTargetId = 'payment-history-row-' . (int) substr($highlightId, 4);
}

$pageJs = $scrollTargetId !== ''
    ? "var hl = document.getElementById('" . $scrollTargetId . "'); if (hl) { hl.scrollIntoView({behavior: 'smooth', block: 'center'}); }"
    : "";


page_footer($pageJs);
?>