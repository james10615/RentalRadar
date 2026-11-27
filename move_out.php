<?php
require_once 'helpers.php';
require_admin();

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (isset($_POST['acknowledge_move_out_notice']) || isset($_POST['decline_move_out_notice']))
) {
    csrf_verify();

    $noticeId = (int) ($_POST['notice_id'] ?? 0);
    $acknowledge = isset($_POST['acknowledge_move_out_notice']);
    $adminNote = substr(clean($_POST['admin_note'] ?? ''), 0, 255);
    $adminId = current_user_id();

    try {
        if ($noticeId <= 0) {
            throw new UserError('Invalid move-out notice.');
        }

        if (!$acknowledge && $adminNote === '') {
            throw new UserError('A reason is required when declining a notice.');
        }

        $notice = db_transaction(function () use ($noticeId, $acknowledge, $adminNote, $adminId) {
            $notice = db_one(
                "SELECT id, tenant_id, intended_move_out_date
                 FROM move_out_notices
                 WHERE id = ? AND status = 'Pending'
                 FOR UPDATE",
                'i',
                [$noticeId]
            );

            if (!$notice) {
                throw new UserError('This move-out notice has already been reviewed or no longer exists.');
            }

            $status = $acknowledge ? 'Acknowledged' : 'Declined';

            db_exec(
                "UPDATE move_out_notices
                 SET status = ?, reviewed_by = ?, reviewed_at = NOW(), admin_note = ?
                 WHERE id = ?",
                'sssi',
                [$status, $adminId, $adminNote ?: null, $noticeId]
            );

            $notice['status'] = $status;
            $notice['admin_note'] = $adminNote;

            return $notice;
        });

        if ($notice['status'] === 'Acknowledged') {
            notify_tenant(
                $notice['tenant_id'],
                'move_out_notice_acknowledged',
                'Your intended move-out date of ' . fmt_date($notice['intended_move_out_date'])
                . ' has been acknowledged. Contact the property manager to complete move-out.',
                'tenant_deposit.php?highlight=notice-' . $noticeId
            );

            flash('success', 'Move-out notice acknowledged.');
        } else {
            notify_tenant(
                $notice['tenant_id'],
                'move_out_notice_declined',
                'Your move-out notice was declined: ' . $notice['admin_note'],
                'tenant_deposit.php?highlight=notice-' . $noticeId   // was: 'tenant_deposit.php'
            );

            flash('warning', 'Move-out notice declined.');
        }
    } catch (Throwable $e) {
        flash_exception($e, 'Notice review failed: ');
    }

    redirect('move_out.php');
}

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
                "UPDATE leases SET status = 'Ended', move_out_date = ?, move_out_at = NOW(), notes = CONCAT(COALESCE(notes,''), ?) WHERE property_id = ? AND status = 'Active'",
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

$moveOutNotices = db_all(
    "SELECT n.id, n.intended_move_out_date, n.message, n.status, n.admin_note,
            n.reviewed_at, n.created_at, n.admin_seen,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            p.property_name, p.unit_name
     FROM move_out_notices n
     JOIN users u ON u.id_number = n.tenant_id
     JOIN properties p ON p.id = n.property_id
     WHERE n.intended_move_out_date >= CURRENT_DATE() OR n.status = 'Pending'
     ORDER BY (n.status = 'Pending') DESC,
              COALESCE(n.reviewed_at, n.created_at) DESC,
              n.id DESC"
);
$pendingNoticeCount = count(array_filter($moveOutNotices, fn($n) => $n['status'] === 'Pending'));

$noticesPerPage = 5;
$totalNotices = count($moveOutNotices);
$totalNoticePages = max(1, (int) ceil($totalNotices / $noticesPerPage));
$noticePage = max(1, min($totalNoticePages, (int) ($_GET['notice_page'] ?? 1)));
$pagedMoveOutNotices = array_slice($moveOutNotices, ($noticePage - 1) * $noticesPerPage, $noticesPerPage);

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

    <?php if (!empty($moveOutNotices)): ?>
        <div class="card border-primary shadow-sm mb-4" id="move-out-notices">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="fas fa-bell me-2"></i>Tenant Move-Out Notices</span>
                <span class="badge bg-light text-primary">
                    <?php echo $pendingNoticeCount; ?> awaiting review
                </span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Tenant & Property</th>
                            <th>Intended Date</th>
                            <th>Message</th>
                            <th>Date & Time</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pagedMoveOutNotices as $notice): ?>
                            <?php
                            $isReviewed = !empty($notice['reviewed_at']);
                            $displayTs = $isReviewed ? $notice['reviewed_at'] : $notice['created_at'];
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        <?php echo h($notice['tenant_name']); ?>
                                        <?php if (!$notice['admin_seen']): ?>
                                            <span class="badge bg-danger ms-1" style="font-size:0.6rem;">NEW</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?php echo h($notice['property_name'] . ' - ' . $notice['unit_name']); ?>
                                    </div>
                                </td>
                                <td class="fw-semibold">
                                    <?php echo fmt_date($notice['intended_move_out_date']); ?>
                                </td>
                                <td class="small">
                                    <?php echo h($notice['message'] ?: 'No message provided.'); ?>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold">
                                        <?php echo $displayTs ? h(date('d M Y, H:i', strtotime($displayTs))) : '—'; ?>
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        <?php echo $isReviewed ? 'Reviewed' : 'Created'; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php echo status_badge($notice['status']); ?>
                                    <?php if ($notice['status'] === 'Withdrawn'): ?>
                                        <div class="small text-muted mt-1">Withdrawn by tenant.</div>
                                    <?php elseif ($notice['status'] !== 'Pending' && $notice['admin_note']): ?>
                                        <div class="small text-muted mt-1"><?php echo h($notice['admin_note']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($notice['status'] === 'Pending'): ?>
                                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal"
                                            data-bs-target="#acknowledgeMoveOut<?php echo (int) $notice['id']; ?>">
                                            Acknowledge
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                            data-bs-target="#declineMoveOut<?php echo (int) $notice['id']; ?>">
                                            Decline
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted small">
                                            <?php echo $notice['reviewed_at'] ? 'Reviewed ' . date('d M Y', strtotime($notice['reviewed_at'])) : '—'; ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalNoticePages > 1): ?>
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="small text-muted">
                        Page <?php echo (int) $noticePage; ?> of <?php echo (int) $totalNoticePages; ?>
                        (<?php echo (int) $totalNotices; ?> total)
                    </span>
                    <nav aria-label="Move-out notices pagination">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?php echo $noticePage <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link"
                                    href="?notice_page=<?php echo max(1, $noticePage - 1); ?>#move-out-notices">Prev</a>
                            </li>
                            <?php for ($p = 1; $p <= $totalNoticePages; $p++): ?>
                                <li class="page-item <?php echo $p === $noticePage ? 'active' : ''; ?>">
                                    <a class="page-link"
                                        href="?notice_page=<?php echo $p; ?>#move-out-notices"><?php echo $p; ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?php echo $noticePage >= $totalNoticePages ? 'disabled' : ''; ?>">
                                <a class="page-link"
                                    href="?notice_page=<?php echo min($totalNoticePages, $noticePage + 1); ?>#move-out-notices">Next</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>

        <?php foreach ($moveOutNotices as $notice):
            if ($notice['status'] !== 'Pending')
                continue; ?>
            <div class="modal fade" id="acknowledgeMoveOut<?php echo (int) $notice['id']; ?>" tabindex="-1">
                <div class="modal-dialog">
                    <form method="post" action="move_out.php" class="modal-content">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="notice_id" value="<?php echo (int) $notice['id']; ?>">

                        <div class="modal-header bg-success text-white">
                            <h5 class="modal-title">Acknowledge Move-Out Notice</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">
                            <p>Confirm that you acknowledge this tenant’s intended move-out:</p>
                            <div class="rounded-3 bg-light border p-3">
                                <div><strong>Tenant:</strong>
                                    <?php echo h($notice['tenant_name']); ?>
                                </div>
                                <div><strong>Property:</strong>
                                    <?php echo h($notice['property_name'] . ' - ' . $notice['unit_name']); ?>
                                </div>
                                <div><strong>Intended date:</strong>
                                    <?php echo fmt_date($notice['intended_move_out_date']); ?>
                                </div>
                                <div><strong>Message:</strong>
                                    <?php echo h($notice['message'] ?: 'No message provided.'); ?>
                                </div>
                            </div>
                            <div class="form-text mt-3">
                                This acknowledges the notice only. Use the normal Move Out action once the tenant actually
                                leaves.
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="acknowledge_move_out_notice" class="btn btn-success">
                                Confirm Acknowledgement
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal fade" id="declineMoveOut<?php echo (int) $notice['id']; ?>" tabindex="-1">
                <div class="modal-dialog">
                    <form method="post" action="move_out.php" class="modal-content">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="notice_id" value="<?php echo (int) $notice['id']; ?>">

                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title">Decline Move-Out Notice</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">
                            <p class="mb-3">Explain why this notice cannot be accepted:</p>
                            <textarea name="admin_note" class="form-control" rows="3" maxlength="255"
                                placeholder="For example: Please contact management to agree on an alternative date."
                                required></textarea>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="decline_move_out_notice" class="btn btn-danger">
                                Confirm Decline
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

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

<?php
db_exec("UPDATE move_out_notices SET admin_seen = 1 WHERE admin_seen = 0");
page_footer();
?>