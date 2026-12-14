<?php
require_once 'helpers.php';
require_tenant();

$me = current_user_id();
$leaseId = (int) ($_GET['lease_id'] ?? 0);

$lease = db_one(
    "SELECT id FROM leases WHERE id = ? AND tenant_id = ?",
    'is',
    [$leaseId, $me]
);
if (!$lease) {
    http_response_code(404);
    exit;
}

$history = db_all(
    "SELECT r.id AS receipt_id, r.payment_date, r.payment_method, r.reference_code,
            SUM(p.amount_paid) AS total_amount,
            MIN(p.payment_due_date) AS from_due,
            MAX(p.payment_due_date) AS to_due,
            COUNT(p.id) AS cycle_count,
            r.received_by, r.status, r.remarks
     FROM receipts r
     JOIN payments p ON p.receipt_id = r.id
     WHERE p.lease_id = ?
     GROUP BY r.id
     ORDER BY r.created_at DESC",
    'i',
    [$leaseId]
);

if (empty($history)): ?>
    <div class="text-center py-3 text-muted small">No payments recorded for this lease.</div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Receipt No.</th>
                    <th>Date</th>
                    <th>Covers</th>
                    <th>Amount</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td><?php echo receipt_no($h['receipt_id']); ?></td>
                        <td class="tabular-nums"><?php echo date('d M Y', strtotime($h['payment_date'])); ?></td>
                        <td class="small tabular-nums">
                            <?php echo fmt_date($h['from_due']); ?> &rarr; <?php echo fmt_date($h['to_due']); ?>
                        </td>
                        <td class="fw-semibold tabular-nums"><?php echo money($h['total_amount']); ?></td>
                        <td>
                            <?php if ($h['received_by']): ?>
                                <a href="receipt.php?id=<?php echo (int) $h['receipt_id']; ?>" target="_blank"
                                    class="btn-icon btn-icon-primary" title="Print Receipt"><i class="fas fa-print"></i></a>
                            <?php elseif ($h['status'] === 'Declined'): ?>
                                <span class="badge bg-danger rounded-pill">Declined</span>
                            <?php else: ?>
                                <span class="badge bg-warning text-dark rounded-pill">Pending</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif;