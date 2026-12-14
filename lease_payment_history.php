<?php
require_once 'helpers.php';
require_admin();

$leaseId = (int) ($_GET['lease_id'] ?? 0);

$lease = db_one(
    "SELECT id FROM leases WHERE id = ? AND status = 'Ended'",
    'i',
    [$leaseId]
);
if (!$lease) {
    http_response_code(404);
    exit;
}

$history = db_all(
    "SELECT payment_date, payment_due_date, amount_paid, payment_status
     FROM payments WHERE lease_id = ? ORDER BY payment_due_date DESC, id DESC",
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
                    <th>Paid On</th>
                    <th>For Month</th>
                    <th>Amount</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td class="tabular-nums"><?php echo fmt_date($h['payment_date']); ?></td>
                        <td class="tabular-nums"><?php echo fmt_date($h['payment_due_date']); ?></td>
                        <td class="fw-semibold tabular-nums"><?php echo money($h['amount_paid']); ?></td>
                        <td><?php echo status_badge($h['payment_status']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif;