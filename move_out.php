<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['move_out'])) {
    csrf_verify();

    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $moveOutDate = clean($_POST['move_out_date'] ?? '');
    $notes = clean($_POST['notes'] ?? '');
    $notes = $notes === '' ? null : substr($notes, 0, 255);
    $modalId = 'moveOutModal' . $propertyId;

    if ($propertyId <= 0) {
        flash_reopen('danger', 'Please select a property.', 'moveOutModal');
        redirect('move_out.php');
    }

    if (!validate_input($moveOutDate, 'date') || $moveOutDate > date('Y-m-d')) {
        flash_reopen('danger', 'Move-out date must be a valid date that is not in the future.', $modalId);
        redirect('move_out.php');
    }

    // Check property is occupied
    $prop = db_one(
        "SELECT id, property_name, unit_name, tenant_id FROM properties WHERE id = ? AND is_occupied = 'occupied'",
        'i',
        [$propertyId]
    );
    if (!$prop) {
        flash_reopen('danger', 'That property is not occupied.', $modalId);
        redirect('move_out.php');
    }

    // Arrears pre-check before any DB writes
    $arrearsRow = db_one(
        "SELECT p.id, p.tenant_id, p.rent_due_date, p.move_in_date,
                l.id AS lease_id, l.monthly_rent AS base_rent, l.start_date,
                CONCAT(u.first_name,' ',u.surname) AS tenant_name,
                p.property_name, p.unit_name
         FROM properties p
         JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
         JOIN users u ON u.id_number = p.tenant_id
         WHERE p.id = ?",
        'i',
        [$propertyId]
    );

    $arrears = $arrearsRow ? compute_arrears($arrearsRow, date('Y-m-d')) : null;

    if ($arrears && $arrears['owed'] > 0.004 && empty($_POST['confirm_arrears'])) {
        flash_reopen(
            'danger',
            'This tenant owes ' . money($arrears['owed']) . ' in unpaid rent. Tick "I confirm the arrears are settled or written off" to proceed.',
            $modalId
        );
        redirect('move_out.php');
    }

    try {
        db_transaction(function () use ($propertyId, $moveOutDate, $notes) {
            db_exec(
                "UPDATE leases SET status = 'Ended', move_out_date = ?, notes = CONCAT(COALESCE(notes,''), ?) WHERE property_id = ? AND status = 'Active'",
                'ssi',
                [$moveOutDate, ($notes ? ' | Move-out note: ' . $notes : ''), $propertyId]
            );
            db_exec(
                "UPDATE properties SET is_occupied = 'un-occupied', tenant_id = NULL, move_in_date = NULL, rent_due_date = NULL WHERE id = ?",
                'i',
                [$propertyId]
            );
            db_exec(
                "UPDATE deposits SET status = 'Awaiting Refund' WHERE lease_id = (SELECT id FROM leases WHERE property_id = ? AND status = 'Ended' ORDER BY id DESC LIMIT 1) AND status IN ('Paid', 'Partial')",
                'i',
                [$propertyId]
            );

            $closeNote = 'Tenant moved out on ' . fmt_date($moveOutDate) . ' - request closed automatically.';
            db_exec(
                "UPDATE maintenance_requests
                 SET status = 'Resolved',
                     admin_notes = CONCAT_WS(' | ', NULLIF(admin_notes, ''), ?),
                     tenant_seen = 1
                 WHERE property_id = ? AND status IN ('Open', 'In Progress')",
                'si',
                [$closeNote, $propertyId]
            );
        });

        log_activity('move_out', 'Property ' . $propertyId . ', moved out ' . $moveOutDate);

        $depositRow = db_one(
            "SELECT id, amount_paid FROM deposits WHERE lease_id = (SELECT id FROM leases WHERE property_id = ? AND status = 'Ended' ORDER BY id DESC LIMIT 1) AND status = 'Awaiting Refund'",
            'i',
            [$propertyId]
        );

        if ($depositRow && (float) $depositRow['amount_paid'] > 0.004) {
            notify_tenant($prop['tenant_id'], 'deposit_pending', 'Your deposit of ' . money($depositRow['amount_paid']) . ' is being processed for refund.');

            flash('warning', 'Move-out recorded. A deposit of ' . money($depositRow['amount_paid']) . ' is awaiting refund - <a href="deposits.php?highlight=' . (int) $depositRow['id'] . '" class="alert-link">process it in Deposits</a>.', 'general', true);
        } else {
            flash('success', 'Move-out recorded. The property is now available.');
        }
    } catch (Throwable $e) {
        flash('danger', 'A system error occurred. Please try again.', $modalId);
        flash_exception($e);
    }

    redirect('move_out.php');
}

$occupied = db_all(
    "SELECT p.id, p.property_name, p.unit_name, p.rent_due_date,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            l.monthly_rent, l.start_date
     FROM properties p
     JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
     JOIN users u ON u.id_number = l.tenant_id
     WHERE p.is_occupied = 'occupied'
     ORDER BY p.property_name, p.unit_name"
);

$today = date('Y-m-d');

page_header('');
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Tenancy Termination</h4>
            <p class="text-muted small mb-0">End an active lease and mark a property as available for new tenants.</p>
        </div>
    </div>

    <?php if (count($occupied) === 0): ?>
        <div class="text-center py-5">
            <i class="fas fa-door-open fa-3x text-muted mb-3 d-block"></i>
            <p class="text-muted">No occupied properties are currently available to move out.</p>
        </div>
    <?php else: ?>
        <div class="card table-card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-sign-out-alt me-2 text-warning"></i>Active Tenancies</h5>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Property & Unit</th>
                            <th>Tenant</th>
                            <th>Monthly Rent</th>
                            <th>Moved In</th>
                            <th>Next Rent Due</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody class="align-middle">
                        <?php foreach ($occupied as $r): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?php echo h($r['property_name']); ?></div>
                                    <div class="small text-muted"><?php echo h($r['unit_name']); ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?php echo h($r['tenant_name']); ?></div>
                                </td>
                                <td><?php echo money($r['monthly_rent']); ?></td>
                                <td><?php echo fmt_date($r['start_date']); ?></td>
                                <td>
                                    <span
                                        class="badge bg-light text-dark border"><?php echo fmt_date($r['rent_due_date']); ?></span>
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-outline-warning btn-action" data-bs-toggle="modal"
                                        data-bs-target="#moveOutModal<?php echo (int) $r['id']; ?>">
                                        <i class="fas fa-door-open me-1"></i> Move Out
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach ($occupied as $r):
        $pid = (int) $r['id']; ?>
        <div class="modal fade" id="moveOutModal<?php echo $pid; ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Move Out —
                            <?php echo h($r['property_name'] . ' - ' . $r['unit_name']); ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST" action="move_out.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="property_id" value="<?php echo $pid; ?>">
                        <div class="modal-body">
                            <div class="mb-4 p-3 bg-light rounded-3 border">
                                <div class="small text-muted">Tenant Name</div>
                                <div class="fw-bold fs-5"><?php echo h($r['tenant_name']); ?></div>
                            </div>
                            <div class="mb-3">
                                <label for="move_out_date_<?php echo $pid; ?>" class="form-label">Move-Out Date</label>
                                <input type="date" class="form-control" name="move_out_date"
                                    id="move_out_date_<?php echo $pid; ?>" value="<?php echo h($today); ?>"
                                    max="<?php echo h($today); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label for="notes_<?php echo $pid; ?>" class="form-label">Move-out Notes (optional)</label>
                                <textarea class="form-control" name="notes" id="notes_<?php echo $pid; ?>" maxlength="255"
                                    rows="3" placeholder="e.g. Property left in good condition, keys returned."></textarea>
                            </div>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="confirm_arrears"
                                    id="confirm_arrears_<?php echo $pid; ?>" value="1">
                                <label class="form-check-label text-danger fw-semibold"
                                    for="confirm_arrears_<?php echo $pid; ?>">I confirm any arrears are settled or written
                                    off</label>
                            </div>
                            <div class="alert alert-warning small mb-0 border-0 rounded-3">
                                <i class="fas fa-exclamation-triangle me-2"></i> This will end the active lease and mark the
                                property as available.
                            </div>
                        </div>
                        <div class="modal-footer border-0">
                            <button type="button" class="btn btn-light rounded-pill px-4"
                                data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="move_out" class="btn btn-warning px-4 fw-bold">Confirm Move
                                Out</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php page_footer(); ?>