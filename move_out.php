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
    $adminNote = mb_substr(clean($_POST['admin_note'] ?? ''), 0, 255, 'UTF-8');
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
                'tenant_deposit.php?highlight=notice-' . $noticeId
            );

            flash('warning', 'Move-out notice declined.');
        }
    } catch (Throwable $e) {
        flash_exception($e, 'Notice review failed: ');
    }

    redirect('move_out.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_withdrawn_notice'])) {
    csrf_verify();
    $ids = array_filter(array_map('intval', explode(',', $_POST['notice_ids'] ?? '')));
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        db_exec(
            "UPDATE move_out_notices SET admin_seen = 1 WHERE id IN ($placeholders)",
            str_repeat('i', count($ids)),
            $ids
        );
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['move_out'])) {
    csrf_verify();

    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $moveOutDate = clean($_POST['move_out_date'] ?? '');
    $notes = clean($_POST['notes'] ?? '');
    $notes = $notes === '' ? null : mb_substr($notes, 0, 255, 'UTF-8');
    $modalId = 'moveOutModal' . $propertyId;

    if ($propertyId <= 0) {
        flash_reopen('danger', 'Please select a property.', 'moveOutModal');
        redirect('move_out.php');
    }

    if (!validate_input($moveOutDate, 'date') || $moveOutDate > date('Y-m-d')) {
        flash_reopen('danger', 'Move-out date must be a valid date that is not in the future.', $modalId);
        redirect('move_out.php');
    }

    $arrearsResolution = mb_substr(clean($_POST['arrears_resolution'] ?? ''), 0, 255, 'UTF-8');
    $arrearsType = clean($_POST['arrears_type'] ?? '');

    try {
        $moveOutResult = db_transaction(function () use ($propertyId, $moveOutDate, $notes, $arrearsResolution, $arrearsType) {
            $prop = db_one(
                "SELECT id, property_name, unit_name, tenant_id
                 FROM properties
                 WHERE id = ? AND is_occupied = 'occupied'
                 FOR UPDATE",
                'i',
                [$propertyId]
            );
            if (!$prop) {
                throw new UserError('That property is not occupied.');
            }

            $activeLease = db_one(
                "SELECT id FROM leases WHERE property_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1 FOR UPDATE",
                'i',
                [$propertyId]
            );
            if (!$activeLease) {
                throw new UserError('This tenancy has already been moved out.');
            }
            $leaseId = (int) $activeLease['id'];

            $arrearsRow = db_one(
                "SELECT p.id, p.tenant_id, p.rent_due_date, p.move_in_date,
                        l.id AS lease_id, l.monthly_rent AS base_rent, l.start_date,
                        CONCAT(u.first_name,' ',u.surname) AS tenant_name,
                        p.property_name, p.unit_name
                 FROM properties p
                 JOIN leases l ON l.id = ?
                 JOIN users u ON u.id_number = p.tenant_id
                 WHERE p.id = ?",
                'ii',
                [$leaseId, $propertyId]
            );

            $arrears = $arrearsRow ? compute_arrears($arrearsRow, date('Y-m-d')) : null;
            $hasArrears = $arrears && $arrears['owed'] > 0.004;

            if ($hasArrears && !in_array($arrearsType, ['collected', 'written_off'], true)) {
                throw new UserError('Please choose whether the arrears were collected or written off.');
            }
            if ($hasArrears && $arrearsResolution === '') {
                throw new UserError('Please note how the arrears of ' . money($arrears['owed']) . ' were resolved.');
            }

            $isWriteOff = $hasArrears && $arrearsType === 'written_off';
            $isCollected = $hasArrears && $arrearsType === 'collected';
            $collectedAmount = 0.0;

            if ($isCollected) {
                $taxRate = defined('DEFAULT_TAX_RATE') ? (float) DEFAULT_TAX_RATE : 0.0;
                record_payment(
                    $propertyId,
                    $arrears['owed'],
                    $taxRate,
                    'Cash',
                    null,
                    $moveOutDate,
                    'Arrears collected at move-out: ' . $arrearsResolution
                );
                $collectedAmount = (float) $arrears['owed'];
            }

            $arrearsNote = $hasArrears
                ? ' | Arrears at move-out: ' . money($arrears['owed'])
                . ' — ' . ($isWriteOff ? 'Written off: ' : 'Collected: ') . $arrearsResolution
                : '';
            db_exec(
                "UPDATE leases SET status = 'Ended', move_out_date = ?, move_out_at = NOW(), notes = CONCAT(COALESCE(notes,''), ?) WHERE id = ? AND status = 'Active'",
                'ssi',
                [$moveOutDate, ($notes ? ' | Move-out note: ' . $notes : '') . $arrearsNote, $leaseId]
            );

            if ($isWriteOff) {
                $writeOffDesc = 'Unpaid rent written off at move-out (Lease #' . $leaseId . '): ' . $arrearsResolution;
                $alreadyWrittenOff = (int) db_value(
                    "SELECT COUNT(*) FROM expenses WHERE property_id = ? AND category = 'Bad Debt / Write-off' AND description LIKE ?",
                    'is',
                    [$propertyId, 'Unpaid rent written off at move-out (Lease #' . $leaseId . '):%']
                ) > 0;
                if (!$alreadyWrittenOff) {
                    db_insert(
                        "INSERT INTO expenses (property_id, category, description, amount, expense_date, created_by)
                         VALUES (?, 'Bad Debt / Write-off', ?, ?, ?, ?)",
                        'isdss',
                        [
                            $propertyId,
                            $writeOffDesc,
                            $arrears['owed'],
                            $moveOutDate,
                            current_user_id(),
                        ]
                    );
                }
            }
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
            db_exec(
                "UPDATE move_out_notices
                 SET status = 'Acknowledged',
                     admin_note = COALESCE(NULLIF(admin_note, ''), 'Closed automatically on move-out.'),
                     reviewed_at = COALESCE(reviewed_at, NOW()),
                     admin_seen = 1
                 WHERE lease_id = (SELECT id FROM leases WHERE property_id = ? AND status = 'Ended' ORDER BY id DESC LIMIT 1)
                   AND status = 'Pending'",
                'i',
                [$propertyId]
            );

            $closeNote = 'Tenant moved out on ' . fmt_date($moveOutDate) . ' - request closed automatically.';
            db_exec(
                "INSERT INTO maintenance_messages (request_id, sender, message)
     SELECT id, 'system', ? FROM maintenance_requests WHERE property_id = ? AND status IN ('Open', 'In Progress')",
                'si',
                [$closeNote, $propertyId]
            );
            db_exec(
                "UPDATE maintenance_requests SET status = 'Resolved', tenant_seen = 1
     WHERE property_id = ? AND status IN ('Open', 'In Progress')",
                'i',
                [$propertyId]
            );
            return ['prop' => $prop, 'collected_amount' => $collectedAmount];
        });
        $prop = $moveOutResult['prop'];
        $collectedAmount = $moveOutResult['collected_amount'];

        log_activity('move_out', 'Property ' . $propertyId . ', moved out ' . $moveOutDate);

        if ($collectedAmount > 0.004) {
            notify_tenant(
                $prop['tenant_id'],
                'payment_approved',
                'An arrears payment of ' . money($collectedAmount) . ' was recorded on your account at move-out.',
                'tenant_payments.php'
            );
        }

        $depositRow = db_one(
            "SELECT id, amount_paid FROM deposits WHERE lease_id = (SELECT id FROM leases WHERE property_id = ? AND status = 'Ended' ORDER BY id DESC LIMIT 1) AND status = 'Awaiting Refund'",
            'i',
            [$propertyId]
        );

        $collectedNote = $collectedAmount > 0.004
            ? ' Arrears of ' . money($collectedAmount) . ' were recorded as a payment.'
            : '';

        if ($depositRow && (float) $depositRow['amount_paid'] > 0.004) {
            notify_tenant(
                $prop['tenant_id'],
                'deposit_pending',
                'You have been moved out of ' . $prop['property_name'] . ' - ' . $prop['unit_name'] . '. Your deposit of ' . money($depositRow['amount_paid']) . ' is being processed for refund.',
                'tenant_deposit.php'
            );

            flash('warning', 'Move-out recorded.' . $collectedNote . ' A deposit of ' . money($depositRow['amount_paid']) . ' is awaiting refund - <a href="deposits.php?highlight=' . (int) $depositRow['id'] . '" class="alert-link">process it in Deposits</a>.', 'general', true, true);
        } else {
            flash('success', 'Move-out recorded.' . $collectedNote . ' The property is now available.');
        }
    } catch (Throwable $e) {
        if ($e instanceof UserError) {
            flash('warning', $e->getMessage());
        } else {
            error_log('RentalRadar move_out failed: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            flash('danger', 'A system error occurred. Please try again.', $modalId);
        }
    }

    redirect('move_out.php');
}

$highlightPending = ($_GET['highlight'] ?? '') === 'pending-notices';
$highlightWithdrawn = ($_GET['highlight'] ?? '') === 'withdrawn';
$tab = $_GET['tab'] ?? 'tenancies';
if (!in_array($tab, ['tenancies', 'notices'], true)) {
    $tab = 'tenancies';
}

$occupied = db_all(
    "SELECT p.id, p.property_name, p.unit_name, p.rent_due_date, p.move_in_date,
            l.id AS lease_id, l.monthly_rent AS base_rent, l.monthly_rent, l.start_date,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name
     FROM properties p
     JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
     JOIN users u ON u.id_number = l.tenant_id
     WHERE p.is_occupied = 'occupied'
     ORDER BY p.property_name, p.unit_name"
);

foreach ($occupied as &$occ) {
    $occ['_arrears'] = compute_arrears($occ, date('Y-m-d'));
}
unset($occ);

$pendingNotices = db_all(
    "SELECT n.id, n.intended_move_out_date, n.message, n.status, n.admin_note,
            n.reviewed_at, n.created_at, n.admin_seen,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            p.property_name, p.unit_name
     FROM move_out_notices n
     JOIN users u ON u.id_number = n.tenant_id
     JOIN properties p ON p.id = n.property_id
     WHERE n.status = 'Pending'
     ORDER BY n.created_at DESC, n.id DESC"
);

$workedNotices = db_all(
    "SELECT n.id, n.tenant_id, n.intended_move_out_date, n.message, n.status, n.admin_note,
            n.reviewed_at, n.created_at, n.admin_seen,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            p.property_name, p.unit_name
     FROM move_out_notices n
     JOIN users u ON u.id_number = n.tenant_id
     JOIN properties p ON p.id = n.property_id
     WHERE n.status <> 'Pending'
     ORDER BY COALESCE(n.reviewed_at, n.created_at) DESC, n.id DESC"
);

$workedTotal = count($workedNotices);
$acknowledgedCount = 0;
$declinedCount = 0;
$withdrawnCount = 0;
$unseenWithdrawnNotices = [];
foreach ($workedNotices as $wn) {
    if ($wn['status'] === 'Acknowledged') {
        $acknowledgedCount++;
    } elseif ($wn['status'] === 'Declined') {
        $declinedCount++;
    } elseif ($wn['status'] === 'Withdrawn') {
        $withdrawnCount++;
        if ((int) $wn['admin_seen'] === 0) {
            $unseenWithdrawnNotices[] = $wn;
        }
    }
}

$noticesByTenant = [];
foreach ($workedNotices as $wn) {
    $tid = $wn['tenant_id'];
    if (!isset($noticesByTenant[$tid])) {
        $noticesByTenant[$tid] = [
            'tenant_id' => $tid,
            'tenant_name' => $wn['tenant_name'],
            'latest' => $wn,
            'history' => [],
            'statuses' => [],
        ];
    } else {
        $noticesByTenant[$tid]['history'][] = $wn;
    }
    $noticesByTenant[$tid]['statuses'][$wn['status']] = true;
}
uasort($noticesByTenant, function ($a, $b) {
    return strcasecmp($a['tenant_name'], $b['tenant_name']);
});

$today = date('Y-m-d');
$occupiedCount = count($occupied);
$overdueCount = 0;
$upToDateCount = 0;
foreach ($occupied as $r) {
    if (!empty($r['rent_due_date']) && $r['rent_due_date'] < $today) {
        $overdueCount++;
    } else {
        $upToDateCount++;
    }
}

function moveout_initials($name)
{
    $parts = preg_split('/\s+/', trim((string) $name));
    $a = mb_strtoupper(mb_substr($parts[0] ?? 'T', 0, 1));
    $b = mb_strtoupper(mb_substr($parts[1] ?? '', 0, 1));
    return $a . $b;
}

ob_start();
?>
<nav class="report-seg-tabs seg-glide-tabs no-print" aria-label="Move-Out Views">
    <span class="seg-glide" aria-hidden="true"></span>
    <a href="move_out.php?tab=tenancies" data-tab-target="#activeTenanciesPane" data-tab-param="tenancies"
        class="report-seg-btn <?php echo $tab === 'tenancies' ? 'active' : ''; ?>">
        <i class="fas fa-sign-out-alt"></i><span>Active Tenancies</span>
        <span class="maint-seg-count"><?php echo $occupiedCount; ?></span>
    </a>
    <a href="move_out.php?tab=notices" data-tab-target="#noticesPane" data-tab-param="notices"
        class="report-seg-btn <?php echo $tab === 'notices' ? 'active' : ''; ?>">
        <i class="fas fa-bell"></i><span>Move-Out Notices</span>
        <?php if ($workedTotal > 0): ?>
            <span class="maint-seg-count"><?php echo $workedTotal; ?></span>
        <?php endif; ?>
    </a>
</nav>
<?php
$headerActions = ob_get_clean();

page_header('Tenancy Termination', '', [
    'icon' => $tab === 'notices' ? 'fa-bell' : 'fa-door-open',
    'tone' => $tab === 'notices' ? 'primary' : 'warning',
    'subtitle' => $tab === 'notices'
        ? 'Review processed, declined, and withdrawn tenant move-out notices.'
        : 'End an active lease and mark a property as available for new tenants.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">
    <?php if (!empty($unseenWithdrawnNotices)): ?>
        <div id="withdrawnNoticeAlert" class="alert alert-warning alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4<?php echo $highlightWithdrawn ? ' card-highlight-ring' : ''; ?>"
            role="alert" data-notice-ids="<?php echo h(implode(',', array_column($unseenWithdrawnNotices, 'id'))); ?>">
            <?php echo csrf_field(); ?>
                <div class="d-flex align-items-start gap-2">
                    <i class="fas fa-undo mt-1"></i>
                <div>
                    <strong>Move-Out Request Withdrawn:</strong>
                    <?php if (count($unseenWithdrawnNotices) > 1): ?>
                        <?php echo count($unseenWithdrawnNotices); ?> tenants have withdrawn their move-out requests:
                    <?php endif; ?>
                    <ul class="mb-0 mt-1 ps-3">
                        <?php foreach ($unseenWithdrawnNotices as $uw):
                            $withdrawnAt = !empty($uw['reviewed_at']) ? date('d M Y, H:i', strtotime($uw['reviewed_at'])) : ''; ?>
                            <li class="mb-1">
                                <?php echo h($uw['tenant_name']); ?> (<?php echo h($uw['property_name'] . ' · ' . $uw['unit_name']); ?>)
                                — intended date
                                <?php echo fmt_date($uw['intended_move_out_date']); ?><?php echo $withdrawnAt ? ' · withdrawn ' . h($withdrawnAt) : ''; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($pendingNotices)): ?>
        <div class="bento-panel mb-5 shadow-lg border-0<?php echo $highlightPending ? ' card-highlight-ring' : ''; ?>" id="pending-move-out-notices">
            <div class="bento-panel-head">
                <div class="d-flex align-items-center gap-2">
                    <span class="rounded-circle bg-warning bg-opacity-10 d-flex align-items-center justify-content-center"
                        style="width:32px;height:32px;">
                        <i class="fas fa-clock text-warning"></i>
                    </span>
                    <h6 class="mb-0 fw-bold">Pending Move-Out Notices</h6>
                    <span class="badge rounded-pill bg-danger"><?php echo count($pendingNotices); ?> waiting</span>
                </div>
            </div>
            <div class="table-responsive border rounded-3 overflow-hidden">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tenant</th>
                            <th>Property</th>
                            <th>Intended Date</th>
                            <th>Message</th>
                            <th>Submitted</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody class="align-middle">
                        <?php foreach ($pendingNotices as $notice):
                            $nid = (int) $notice['id'];
                            $isUnseen = !$notice['admin_seen']; ?>
                            <tr>
                                <td>
                                    <span class="fw-semibold"><?php echo h($notice['tenant_name']); ?></span>
                                    <?php if ($isUnseen): ?>
                                        <span class="badge bg-danger ms-1" style="font-size:0.6rem;">NEW</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($notice['property_name'] . ' - ' . $notice['unit_name']); ?></td>
                                <td class="fw-bold tabular-nums"><?php echo fmt_date($notice['intended_move_out_date']); ?></td>
                                <td class="small text-muted" style="max-width: 240px;">
                                    <?php echo h($notice['message'] ?: 'No message provided.'); ?>
                                </td>
                                <td class="tabular-nums"><?php echo fmt_date($notice['created_at']); ?></td>
                                <td class="text-end">
                                    <div class="d-flex gap-2 justify-content-end">
                                        <button type="button" class="btn btn-success btn-sm rounded-pill px-3"
                                            data-bs-toggle="modal" data-bs-target="#acknowledgeMoveOut<?php echo $nid; ?>">
                                            <i class="fas fa-check me-1"></i> Acknowledge
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm rounded-pill px-3"
                                            data-bs-toggle="modal" data-bs-target="#declineMoveOut<?php echo $nid; ?>">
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

        <?php foreach ($pendingNotices as $notice):
            $nid = (int) $notice['id']; ?>
            <div class="modal fade" id="acknowledgeMoveOut<?php echo $nid; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="post" action="move_out.php" class="modal-content moveout-modal">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="notice_id" value="<?php echo $nid; ?>">

                        <div class="moveout-modal-hero">
                            <span class="moveout-hero-icon tone-success"><i class="fas fa-check"></i></span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Notice Review</div>
                                <h5 class="modal-title fw-bold mb-0">Acknowledge Move-Out Notice</h5>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body pt-0">
                            <div class="moveout-summary-card mb-3">
                                <div class="d-flex align-items-center gap-2 pb-3 mb-3 border-bottom">
                                    <span
                                        class="mini-avatar tone-success"><?php echo h(moveout_initials($notice['tenant_name'])); ?></span>
                                    <div>
                                        <div class="fw-bold text-dark"><?php echo h($notice['tenant_name']); ?></div>
                                        <div class="small text-muted">
                                            <?php echo h($notice['property_name'] . ' · ' . $notice['unit_name']); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="moveout-summary-grid">
                                    <div>
                                        <span class="moveout-meta-label">Intended Date</span>
                                        <span
                                            class="moveout-meta-val tabular-nums"><?php echo fmt_date($notice['intended_move_out_date']); ?></span>
                                    </div>
                                    <div>
                                        <span class="moveout-meta-label">Submitted</span>
                                        <span
                                            class="moveout-meta-val tabular-nums"><?php echo date('d M Y', strtotime($notice['created_at'])); ?></span>
                                    </div>
                                </div>
                                <div class="mt-3 pt-2 border-top">
                                    <span class="moveout-meta-label">Tenant Message</span>
                                    <div class="small text-dark mt-1">
                                        <?php echo h($notice['message'] ?: 'No message provided.'); ?>
                                    </div>
                                </div>
                            </div>

                            <div class="moveout-info-strip">
                                <i class="fas fa-info-circle text-success"></i>
                                <span>This acknowledges the notice only. Use <strong>Active Tenancies</strong> below once the
                                    tenant vacates.</span>
                            </div>
                        </div>

                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="acknowledge_move_out_notice" class="btn btn-success">
                                Confirm Acknowledgement
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal fade" id="declineMoveOut<?php echo $nid; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="post" action="move_out.php" class="modal-content moveout-modal">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="notice_id" value="<?php echo $nid; ?>">

                        <div class="moveout-modal-hero">
                            <span class="moveout-hero-icon tone-danger"><i class="fas fa-times"></i></span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Notice Review</div>
                                <h5 class="modal-title fw-bold mb-0">Decline Move-Out Notice</h5>
                                <div class="small text-muted">
                                    <?php echo h($notice['tenant_name'] . ' · ' . $notice['property_name'] . ' ' . $notice['unit_name']); ?>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body pt-0">
                            <label class="form-label small fw-bold d-block">Quick reason</label>
                            <div class="maint-quick-chips mb-3">
                                <button type="button" class="maint-quick-chip moveout-chip"
                                    data-target="#declineNote<?php echo $nid; ?>"
                                    data-text="Insufficient notice period as per your lease agreement.">Insufficient
                                    notice</button>
                                <button type="button" class="maint-quick-chip moveout-chip"
                                    data-target="#declineNote<?php echo $nid; ?>"
                                    data-text="Please settle outstanding rent arrears before scheduling move-out.">Outstanding
                                    balance</button>
                                <button type="button" class="maint-quick-chip moveout-chip"
                                    data-target="#declineNote<?php echo $nid; ?>"
                                    data-text="Please contact management to agree on an inspection and handover date.">Need
                                    inspection date</button>
                            </div>
                            <label for="declineNote<?php echo $nid; ?>" class="form-label small fw-bold">Reason shown to
                                tenant</label>
                            <textarea name="admin_note" id="declineNote<?php echo $nid; ?>" class="form-control" rows="3"
                                maxlength="255" placeholder="Explain why this notice cannot be accepted..." required></textarea>
                        </div>

                        <div class="modal-footer border-0 pt-0">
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

    <div id="activeTenanciesPane" class="<?php echo $tab === 'tenancies' ? '' : 'd-none'; ?>">
        <div class="bento-panel p-0 overflow-hidden">
            <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-sign-out-alt me-2 text-warning"></i>Active Tenancies</h6>
                    <span class="d-none" id="moveOutResultCount"></span>
                </div>

                <?php if ($occupiedCount > 0): ?>
                    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                        <div class="smart-search-group smart-search-compact">
                            <i class="fas fa-search smart-search-icon"></i>
                            <input type="text" id="moveOutSearchInput" class="smart-search-input"
                                placeholder="Search property, unit, or tenant..." autocomplete="off">
                            <kbd class="smart-search-kbd" id="moveOutSearchKbd" title="Press / to search">/</kbd>
                            <button type="button" class="smart-search-clear d-none" id="moveOutSearchClear" title="Clear search"
                                aria-label="Clear search">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <div class="filter-chips seg-glide-tabs" id="moveOutFilterChips">
                            <span class="seg-glide" aria-hidden="true"></span>
                            <button type="button" class="filter-chip active" data-chip="all">
                                All <span class="filter-chip-count"><?php echo $occupiedCount; ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-chip="overdue">
                                Overdue Rent <span class="filter-chip-count"><?php echo $overdueCount; ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-chip="uptodate">
                                Up to Date <span class="filter-chip-count"><?php echo $upToDateCount; ?></span>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($occupiedCount > 0): ?>
                <div class="active-filter-bar d-none no-print" id="moveOutActiveBar"></div>
            <?php endif; ?>

            <?php if ($occupiedCount === 0): ?>
                <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-warning bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:56px;height:56px;">
                        <i class="fas fa-door-open text-warning"></i>
                    </div>
                    <h6 class="fw-bold mb-1">No Active Tenancies</h6>
                    <p class="text-muted small mb-0">No occupied properties are currently available to move out.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive" id="moveOutTableWrap">
                    <table class="table table-hover mb-0 align-middle" id="moveOutTable">
                        <thead>
                            <tr>
                                <th>Property &amp; Unit</th>
                                <th>Tenant</th>
                                <th>Monthly Rent</th>
                                <th>Moved In</th>
                                <th>Next Rent Due</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($occupied as $r):
                                $isOverdue = !empty($r['rent_due_date']) && $r['rent_due_date'] < $today;
                                ?>
                                <tr data-property="<?php echo h($r['property_name']); ?>"
                                    data-unit="<?php echo h($r['unit_name']); ?>" data-tenant="<?php echo h($r['tenant_name']); ?>"
                                    data-rent-status="<?php echo $isOverdue ? 'overdue' : 'uptodate'; ?>">
                                    <td>
                                        <div class="fw-bold" data-hl="property"><?php echo h($r['property_name']); ?></div>
                                        <div class="small text-muted" data-hl="unit"><?php echo h($r['unit_name']); ?></div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="mini-avatar"><?php echo h(moveout_initials($r['tenant_name'])); ?></span>
                                            <span class="fw-semibold" data-hl="tenant"><?php echo h($r['tenant_name']); ?></span>
                                        </div>
                                    </td>
                                    <td class="fw-semibold tabular-nums"><?php echo money($r['monthly_rent']); ?></td>
                                    <td class="small text-muted tabular-nums"><?php echo fmt_date($r['start_date']); ?></td>
                                    <td>
                                        <span
                                            class="badge bg-light text-dark border tabular-nums"><?php echo fmt_date($r['rent_due_date']); ?></span>
                                    </td>
                                    <td class="text-end">
                                        <span data-bs-toggle="tooltip" data-bs-placement="top" title="Process Move Out">
                                            <button type="button" class="btn-icon btn-icon-warning" data-bs-toggle="modal"
                                                data-bs-target="#moveOutModal<?php echo (int) $r['id']; ?>"
                                                aria-label="Process Move Out">
                                                <i class="fas fa-door-open"></i>
                                            </button>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                    id="moveOutEmptyState">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        id="moveOutEmptyIconWrap" style="width:52px;height:52px;">
                        <i class="fas fa-search text-primary" id="moveOutEmptyIcon"></i>
                    </div>
                    <h6 class="fw-bold mb-1" id="moveOutEmptyTitle">No Matching Tenancies</h6>
                    <p class="text-muted small mb-3" id="moveOutEmptyText">No active tenancies match your search criteria.</p>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="moveOutResetBtn">Clear Filters</button>
                </div>
            <?php endif; ?>
        </div>

        <?php foreach ($occupied as $r):
            $pid = (int) $r['id']; ?>
            <div class="modal fade" id="moveOutModal<?php echo $pid; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content moveout-modal">
                        <div class="moveout-modal-hero">
                            <span class="moveout-hero-icon tone-warning"><i class="fas fa-door-open"></i></span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Tenancy Termination</div>
                                <h5 class="modal-title fw-bold mb-0 text-truncate">
                                    <?php echo h($r['property_name'] . ' · ' . $r['unit_name']); ?>
                                </h5>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <form method="POST" action="move_out.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="property_id" value="<?php echo $pid; ?>">
                            <div class="modal-body pt-0">
                                <div class="moveout-summary-card mb-3">
                                    <div
                                        class="d-flex align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
                                        <div class="d-flex align-items-center gap-2">
                                            <span
                                                class="mini-avatar"><?php echo h(moveout_initials($r['tenant_name'])); ?></span>
                                            <div>
                                                <div class="moveout-meta-label">Tenant</div>
                                                <div class="fw-bold text-dark"><?php echo h($r['tenant_name']); ?></div>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <div class="moveout-meta-label">Monthly Rent</div>
                                            <div class="fw-bold text-dark tabular-nums"><?php echo money($r['monthly_rent']); ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="moveout-summary-grid">
                                        <div>
                                            <span class="moveout-meta-label">Moved In</span>
                                            <span
                                                class="moveout-meta-val tabular-nums"><?php echo fmt_date($r['start_date']); ?></span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Next Rent Due</span>
                                            <span
                                                class="moveout-meta-val tabular-nums"><?php echo fmt_date($r['rent_due_date']); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="move_out_date_<?php echo $pid; ?>" class="form-label small fw-bold">Move-Out
                                        Date</label>
                                    <input type="date" class="form-control" name="move_out_date"
                                        id="move_out_date_<?php echo $pid; ?>" value="<?php echo h($today); ?>"
                                        max="<?php echo h($today); ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label for="notes_<?php echo $pid; ?>" class="form-label small fw-bold">Handover Notes
                                        (optional)</label>
                                    <div class="maint-quick-chips mb-2">
                                        <button type="button" class="maint-quick-chip moveout-chip"
                                            data-target="#notes_<?php echo $pid; ?>"
                                            data-text="Keys returned, property left in good condition.">Keys returned · Good
                                            condition</button>
                                        <button type="button" class="maint-quick-chip moveout-chip"
                                            data-target="#notes_<?php echo $pid; ?>"
                                            data-text="Keys returned, minor cleaning/repairs noted.">Minor cleaning
                                            noted</button>
                                        <button type="button" class="maint-quick-chip moveout-chip"
                                            data-target="#notes_<?php echo $pid; ?>"
                                            data-text="Final utility meter readings recorded at handover.">Meter readings
                                            recorded</button>
                                    </div>
                                    <textarea class="form-control" name="notes" id="notes_<?php echo $pid; ?>" maxlength="255"
                                        rows="2" placeholder="e.g. Property left in good condition, keys returned."></textarea>
                                </div>

                                <?php $moArrears = $r['_arrears'] ?? null;
                                $moHasArrears = $moArrears && $moArrears['owed'] > 0.004; ?>
                                <?php if ($moHasArrears): ?>
                                    <div class="moveout-info-strip mb-3"
                                        style="background:#fef2f2;border-color:#fecaca;color:#991b1b;">
                                        <i class="fas fa-triangle-exclamation"></i>
                                        <span>This tenant owes <strong><?php echo money($moArrears['owed']); ?></strong> in unpaid
                                            rent.</span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($moHasArrears): ?>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-danger">How were the arrears resolved?</label>
                                        <select class="form-select mb-2" name="arrears_type" id="arrears_type_<?php echo $pid; ?>"
                                            required>
                                            <option value="" disabled selected>Choose...</option>
                                            <option value="collected">Collected (cash/transfer not yet recorded in Payments)
                                            </option>
                                            <option value="written_off">Written off (uncollectable — logs as an expense)</option>
                                        </select>
                                        <input type="text" class="form-control" name="arrears_resolution"
                                            id="arrears_resolution_<?php echo $pid; ?>" maxlength="255" required
                                            placeholder="Brief detail, e.g. 'Tenant unreachable after move-out' or 'Deducted from deposit'">
                                    </div>
                                <?php endif; ?>

                                <div class="moveout-impact-strip">
                                    <div class="moveout-impact-title">What happens on confirm</div>
                                    <div class="moveout-impact-items">
                                        <span><i class="fas fa-file-contract text-warning"></i>Lease ended</span>
                                        <span><i class="fas fa-home text-success"></i>Unit available</span>
                                        <span><i class="fas fa-vault text-primary"></i>Deposit queued</span>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer border-0 pt-0">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="move_out" class="btn btn-warning fw-bold">Confirm Move Out</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div id="noticesPane" class="<?php echo $tab === 'notices' ? '' : 'd-none'; ?>">
        <div class="bento-panel p-0 overflow-hidden" id="move-out-notices">
            <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-bell me-2 text-primary"></i>Tenant Move-Out Notices</h6>
                    <span class="small fw-semibold text-primary" id="noticesResultCount"></span>
                </div>

                <?php if ($workedTotal > 0): ?>
                    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                        <div class="smart-search-group smart-search-compact">
                            <i class="fas fa-search smart-search-icon"></i>
                            <input type="text" id="noticesSearchInput" class="smart-search-input"
                                placeholder="Search property, unit, or tenant..." autocomplete="off">
                            <kbd class="smart-search-kbd" id="noticesSearchKbd" title="Press / to search">/</kbd>
                            <button type="button" class="smart-search-clear d-none" id="noticesSearchClear" title="Clear search"
                                aria-label="Clear search">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <div class="filter-chips seg-glide-tabs" id="noticesFilterChips">
                            <span class="seg-glide" aria-hidden="true"></span>
                            <button type="button" class="filter-chip active" data-chip="all"
                                title="Total processed notices (rows grouped by tenant)">
                                All <span class="filter-chip-count"><?php echo $workedTotal; ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-chip="Acknowledged"
                                title="Total acknowledged notices (rows grouped by tenant)">
                                Acknowledged <span class="filter-chip-count"><?php echo $acknowledgedCount; ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-chip="Declined"
                                title="Total declined notices (rows grouped by tenant)">
                                Declined <span class="filter-chip-count"><?php echo $declinedCount; ?></span>
                            </button>
                            <button type="button" class="filter-chip" data-chip="Withdrawn"
                                title="Total withdrawn notices (rows grouped by tenant)">
                                Withdrawn <span class="filter-chip-count"><?php echo $withdrawnCount; ?></span>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($workedTotal > 0): ?>
                <div class="active-filter-bar d-none no-print" id="noticesActiveBar"></div>
            <?php endif; ?>

            <?php if ($workedTotal === 0): ?>
                <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:56px;height:56px;">
                        <i class="fas fa-bell-slash text-primary"></i>
                    </div>
                    <h6 class="fw-bold mb-1">No Processed Move-Out Notices</h6>
                    <p class="text-muted small mb-0">Acknowledged, declined, and withdrawn tenant move-out notices will appear
                        here.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive" id="noticesTableWrap">
                    <table class="table table-hover mb-0 align-middle" id="noticesTable">
                        <thead>
                            <tr>
                                <th>Tenant &amp; Property</th>
                                <th>Intended Date</th>
                                <th>Message</th>
                                <th>Date &amp; Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($noticesByTenant as $group):
                                $notice = $group['latest'];
                                $history = $group['history'];
                                $hasHistory = !empty($history);
                                $collapseId = 'noticeHistory_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $group['tenant_id']);
                                $isReviewed = !empty($notice['reviewed_at']);
                                $displayTs = $isReviewed ? $notice['reviewed_at'] : $notice['created_at'];
                                $allProps = implode(' ', array_unique(array_column(array_merge([$notice], $history), 'property_name')));
                                $allUnits = implode(' ', array_unique(array_column(array_merge([$notice], $history), 'unit_name')));
                                $allStatuses = implode(' ', array_keys($group['statuses']));
                                ?>
                                <tr class="<?php echo $hasHistory ? 'archive-tenant-row' : ''; ?> js-notice-parent"
                                    <?php if ($hasHistory): ?>
                                        data-bs-toggle="collapse"
                                        data-bs-target="#<?php echo h($collapseId); ?>"
                                        aria-expanded="false"
                                        aria-controls="<?php echo h($collapseId); ?>"
                                    <?php endif; ?>
                                    data-tenant="<?php echo h($group['tenant_name']); ?>"
                                    data-property="<?php echo h($allProps); ?>"
                                    data-unit="<?php echo h($allUnits); ?>"
                                    data-statuses="<?php echo h($allStatuses); ?>"
                                    data-target="<?php echo $hasHistory ? h($collapseId) : ''; ?>">
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span
                                                class="mini-avatar"><?php echo h(moveout_initials($group['tenant_name'])); ?></span>
                                            <div class="flex-grow-1">
                                                <div class="fw-semibold d-flex align-items-center gap-1">
                                                    <span data-hl="tenant"><?php echo h($group['tenant_name']); ?></span>
                                                    <?php if ($hasHistory): ?>
                                                        <span class="badge bg-light text-muted border rounded-pill" style="font-size:0.65rem;">
                                                            +<?php echo count($history); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="small text-muted">
                                                    <span data-hl="property"><?php echo h($notice['property_name']); ?></span>
                                                    &middot;
                                                    <span data-hl="unit"><?php echo h($notice['unit_name']); ?></span>
                                                </div>
                                            </div>
                                            <?php if ($hasHistory): ?>
                                                <i class="fas fa-chevron-right archive-chevron text-muted small ms-auto"></i>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="fw-semibold tabular-nums text-nowrap">
                                        <?php echo fmt_date($notice['intended_move_out_date']); ?>
                                    </td>
                                    <td class="small text-muted" style="max-width: 280px;">
                                        <?php echo h($notice['message'] ?: 'No message provided.'); ?>
                                    </td>
                                    <td class="small tabular-nums text-nowrap">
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
                                        <?php elseif ($notice['admin_note']): ?>
                                            <div class="small text-muted mt-1"><?php echo h($notice['admin_note']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php if ($hasHistory): ?>
                                    <tr class="collapse js-notice-child" id="<?php echo h($collapseId); ?>">
                                        <td colspan="5" class="bg-light px-4 py-3">
                                            <div class="small fw-semibold text-muted text-uppercase mb-2" style="letter-spacing:0.05em;">
                                                Previous Notice History (<?php echo count($history); ?>)
                                            </div>
                                            <div class="table-responsive border rounded-3 overflow-hidden bg-white">
                                                <table class="table table-sm mb-0 align-middle">
                                                    <thead>
                                                        <tr>
                                                            <th>Property &amp; Unit</th>
                                                            <th>Intended Date</th>
                                                            <th>Message</th>
                                                            <th>Date &amp; Time</th>
                                                            <th>Status</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($history as $hNotice):
                                                            $hReviewed = !empty($hNotice['reviewed_at']);
                                                            $hDisplayTs = $hReviewed ? $hNotice['reviewed_at'] : $hNotice['created_at']; ?>
                                                            <tr>
                                                                <td class="small">
                                                                    <?php echo h($hNotice['property_name']); ?> &middot; <?php echo h($hNotice['unit_name']); ?>
                                                                </td>
                                                                <td class="small fw-semibold tabular-nums text-nowrap">
                                                                    <?php echo fmt_date($hNotice['intended_move_out_date']); ?>
                                                                </td>
                                                                <td class="small text-muted" style="max-width: 240px;">
                                                                    <?php echo h($hNotice['message'] ?: 'No message provided.'); ?>
                                                                </td>
                                                                <td class="small tabular-nums text-nowrap">
                                                                    <div><?php echo $hDisplayTs ? h(date('d M Y, H:i', strtotime($hDisplayTs))) : '—'; ?></div>
                                                                    <div class="text-muted" style="font-size:0.72rem;">
                                                                        <?php echo $hReviewed ? 'Reviewed' : 'Created'; ?>
                                                                    </div>
                                                                </td>
                                                                <td>
                                                                    <?php echo status_badge($hNotice['status']); ?>
                                                                    <?php if ($hNotice['status'] === 'Withdrawn'): ?>
                                                                        <div class="small text-muted mt-1">Withdrawn by tenant.</div>
                                                                    <?php elseif ($hNotice['admin_note']): ?>
                                                                        <div class="small text-muted mt-1"><?php echo h($hNotice['admin_note']); ?></div>
                                                                    <?php endif; ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                    id="noticesEmptyState">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        id="noticesEmptyIconWrap" style="width:52px;height:52px;">
                        <i class="fas fa-search text-primary" id="noticesEmptyIcon"></i>
                    </div>
                    <h6 class="fw-bold mb-1" id="noticesEmptyTitle">No Matching Notices</h6>
                    <p class="text-muted small mb-3" id="noticesEmptyText">No move-out notices match your search criteria.</p>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="noticesResetBtn">Clear Filters</button>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php
db_exec("UPDATE move_out_notices SET admin_seen = 1 WHERE admin_seen = 0 AND status <> 'Withdrawn'");

$moveOutJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    function bindEmptyState(cfg) {
        var searchInput = document.getElementById(cfg.inputId);
        var chipsWrap = document.getElementById(cfg.chipsId);
        var searchClear = document.getElementById(cfg.clearId);
        var activeBar = document.getElementById(cfg.activeBarId);
        var iconWrap = document.getElementById(cfg.iconWrapId);
        var icon = document.getElementById(cfg.iconId);
        var title = document.getElementById(cfg.titleId);
        var text = document.getElementById(cfg.textId);
        var resetBtn = document.getElementById(cfg.resetBtnId);

        function update() {
            var hasSearch = searchInput && searchInput.value.trim() !== '';
            var activeChipEl = chipsWrap ? chipsWrap.querySelector('.filter-chip.active') : null;
            var key = hasSearch ? 'search' : (activeChipEl ? activeChipEl.dataset.chip : 'all');
            var state = cfg.states[key] || cfg.states.all;

            if (iconWrap) {
                iconWrap.className = 'rounded-circle d-flex align-items-center justify-content-center mb-3 ' + state.wrapClass;
            }
            if (icon) icon.className = state.iconClass;
            if (title) title.textContent = state.title;
            if (text) {
                text.textContent = state.text;
                text.className = 'text-muted small ' + (state.showReset ? 'mb-3' : 'mb-0');
            }
            if (resetBtn) {
                resetBtn.classList.toggle('d-none', !state.showReset);
            }
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                setTimeout(update, 90);
            });
        }
        if (chipsWrap) {
            chipsWrap.addEventListener('click', function (e) {
                if (e.target.closest('.filter-chip')) setTimeout(update, 0);
            });
        }
        if (searchClear) {
            searchClear.addEventListener('click', function () {
                setTimeout(update, 0);
            });
        }
        if (activeBar) {
            activeBar.addEventListener('click', function (e) {
                if (e.target.closest('[data-clear]')) setTimeout(update, 0);
            });
        }
        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                setTimeout(update, 0);
            });
        }

        update();
    }

    var withdrawnAlert = document.getElementById('withdrawnNoticeAlert');
        if (withdrawnAlert) {
            withdrawnAlert.addEventListener('close.bs.alert', function () {
                var ids = withdrawnAlert.dataset.noticeIds;
                var token = withdrawnAlert.querySelector('input[name="csrf_token"]');
                if (!ids || !token) return;
                var body = new URLSearchParams();
                body.set('dismiss_withdrawn_notice', '1');
                body.set('notice_ids', ids);
                body.set('csrf_token', token.value);
                fetch('move_out.php', { method: 'POST', body: body });
                });
        }

    if (document.getElementById('noticesTable')) {
        (function () {
            var input = document.getElementById('noticesSearchInput');
            var clearBtn = document.getElementById('noticesSearchClear');
            var kbdBadge = document.getElementById('noticesSearchKbd');
            var activeBar = document.getElementById('noticesActiveBar');
            var countEl = document.getElementById('noticesResultCount');
            var tableWrap = document.getElementById('noticesTableWrap');
            var emptyState = document.getElementById('noticesEmptyState');
            var resetBtn = document.getElementById('noticesResetBtn');
            var chipsWrap = document.getElementById('noticesFilterChips');
            var chips = document.querySelectorAll('#noticesFilterChips .filter-chip');
            var parentRows = Array.prototype.slice.call(
                document.querySelectorAll('#noticesTable > tbody > tr.js-notice-parent')
            );
            var totalTenants = parentRows.length;
            var activeChip = 'all';
            var chipLabels = {
                Acknowledged: 'Acknowledged',
                Declined: 'Declined',
                Withdrawn: 'Withdrawn'
            };

            function escapeHtml(str) {
                return str.replace(/[&<>"']/g, function (m) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
                });
            }

            function syncChipsGlide() {
                if (!chipsWrap || typeof moveSegGlide !== 'function') return;
                var active = chipsWrap.querySelector('.filter-chip.active');
                if (active) moveSegGlide(chipsWrap, active, false);
            }

            function renderActiveBar(rawQ, chip) {
                if (!activeBar) return;
                var pills = [];
                if (rawQ) {
                    pills.push(
                        '<span class="active-pill">Search: "' + escapeHtml(rawQ) + '" ' +
                        '<button type="button" data-clear="search" aria-label="Remove search">&times;</button></span>'
                    );
                }
                if (chip !== 'all' && chipLabels[chip]) {
                    pills.push(
                        '<span class="active-pill">Filter: ' + chipLabels[chip] + ' ' +
                        '<button type="button" data-clear="chip" aria-label="Remove filter">&times;</button></span>'
                    );
                }
                if (pills.length) {
                    activeBar.innerHTML =
                        '<span class="text-muted fw-semibold">Active:</span>' +
                        pills.join('') +
                        '<button type="button" class="btn btn-link btn-sm text-decoration-none p-0 ms-auto" data-clear="all">Clear all</button>';
                    activeBar.classList.remove('d-none');
                } else {
                    activeBar.classList.add('d-none');
                    activeBar.innerHTML = '';
                }
            }

            function applyFilter() {
                var rawQ = input ? input.value.trim() : '';
                var q = rawQ.toLowerCase();
                var visible = 0;

                if (clearBtn) clearBtn.classList.toggle('d-none', rawQ === '');
                if (kbdBadge) kbdBadge.classList.toggle('d-none', rawQ !== '');

                parentRows.forEach(function (row) {
                    var statuses = (row.dataset.statuses || '').split(' ');
                    var chipMatch = activeChip === 'all' || statuses.indexOf(activeChip) !== -1;
                    var hay = ((row.dataset.tenant || '') + ' ' + (row.dataset.property || '') + ' ' + (row.dataset.unit || '')).toLowerCase();
                    var textMatch = !q || hay.indexOf(q) !== -1;
                    var show = chipMatch && textMatch;

                    row.style.display = show ? '' : 'none';
                    if (show) visible++;

                    if (!show && row.dataset.target) {
                        var child = document.getElementById(row.dataset.target);
                        if (child) {
                            child.classList.remove('show');
                            row.setAttribute('aria-expanded', 'false');
                        }
                    }
                });

                if (countEl) {
                    countEl.textContent = 'Showing ' + visible + ' of ' + totalTenants + ' tenant(s)';
                }
                if (tableWrap) tableWrap.classList.toggle('d-none', visible === 0);
                if (emptyState) {
                    emptyState.classList.toggle('d-none', visible > 0);
                    emptyState.classList.toggle('d-flex', visible === 0);
                }

                renderActiveBar(rawQ, activeChip);
            }

            if (input) input.addEventListener('input', applyFilter);
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    input.value = '';
                    applyFilter();
                    input.focus();
                });
            }
            chips.forEach(function (chip) {
                chip.addEventListener('click', function () {
                    chips.forEach(function (c) { c.classList.remove('active'); });
                    chip.classList.add('active');
                    activeChip = chip.dataset.chip;
                    applyFilter();
                });
            });
            if (activeBar) {
                activeBar.addEventListener('click', function (e) {
                    var btn = e.target.closest('[data-clear]');
                    if (!btn) return;
                    var type = btn.dataset.clear;
                    if ((type === 'search' || type === 'all') && input) input.value = '';
                    if (type === 'chip' || type === 'all') {
                        activeChip = 'all';
                        chips.forEach(function (c) {
                            c.classList.toggle('active', c.dataset.chip === 'all');
                        });
                        syncChipsGlide();
                    }
                    applyFilter();
                });
            }
            if (resetBtn) {
                resetBtn.addEventListener('click', function () {
                    if (input) input.value = '';
                    activeChip = 'all';
                    chips.forEach(function (c) {
                        c.classList.toggle('active', c.dataset.chip === 'all');
                    });
                    syncChipsGlide();
                    applyFilter();
                });
            }
            if (input) {
                document.addEventListener('keydown', function (e) {
                    if (
                        e.key === '/' &&
                        input.offsetParent !== null &&
                        !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) &&
                        !document.querySelector('.modal.show')
                    ) {
                        e.preventDefault();
                        input.focus();
                    }
                });
            }

            applyFilter();
        })();
    }

    if (document.getElementById('moveOutTable')) {
        initSmartTable({
            inputId: 'moveOutSearchInput',
            clearId: 'moveOutSearchClear',
            kbdId: 'moveOutSearchKbd',
            activeBarId: 'moveOutActiveBar',
            countId: 'moveOutResultCount',
            tableWrapId: 'moveOutTableWrap',
            emptyStateId: 'moveOutEmptyState',
            resetBtnId: 'moveOutResetBtn',
            chipsId: 'moveOutFilterChips',
            tableId: 'moveOutTable',
            itemLabel: 'tenancy(ies)',
            searchFields: ['property', 'unit', 'tenant'],
            placeholders: {
                all: 'Search property, unit, or tenant...'
            },
            chipLabels: {
                overdue: 'Overdue Rent',
                uptodate: 'Up to Date'
            },
            matchChip: function (row, chip) {
                return chip === 'all' || row.dataset.rentStatus === chip;
            }
        });

       bindEmptyState({
            inputId: 'moveOutSearchInput',
            clearId: 'moveOutSearchClear',
            activeBarId: 'moveOutActiveBar',
            chipsId: 'moveOutFilterChips',
            iconWrapId: 'moveOutEmptyIconWrap',
            iconId: 'moveOutEmptyIcon',
            titleId: 'moveOutEmptyTitle',
            textId: 'moveOutEmptyText',
            resetBtnId: 'moveOutResetBtn',
            states: {
                search: {
                    wrapClass: 'bg-primary bg-opacity-10',
                    iconClass: 'fas fa-search text-primary',
                    title: 'No Matching Tenancies',
                    text: 'No active tenancies match your search criteria.',
                    showReset: true
                },
                all: {
                    wrapClass: 'bg-primary bg-opacity-10',
                    iconClass: 'fas fa-house-user text-primary',
                    title: 'No Active Tenancies',
                    text: 'There are currently no active tenancies to manage.',
                    showReset: false
                },
                overdue: {
                    wrapClass: 'bg-success bg-opacity-10',
                    iconClass: 'fas fa-check-circle text-success',
                    title: 'No Overdue Rent',
                    text: 'All active tenancies are up to date with rent.',
                    showReset: false
                },
                uptodate: {
                    wrapClass: 'bg-warning bg-opacity-10',
                    iconClass: 'fas fa-exclamation-circle text-warning',
                    title: 'No Up-to-Date Tenancies',
                    text: 'No active tenancies are currently fully caught up on rent.',
                    showReset: false
                }
            }
        });
    }


    document.querySelectorAll('.moveout-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var target = document.querySelector(chip.dataset.target);
            if (!target) return;
            target.value = chip.dataset.text || '';
            target.focus();
        });
    });

    function syncGlideFor(paneSelector) {
        requestAnimationFrame(function () {
            var pane = document.querySelector(paneSelector);
            if (!pane || pane.classList.contains('d-none')) return;
            pane.querySelectorAll('.seg-glide-tabs').forEach(function (container) {
                var active = container.querySelector('.active');
                if (active && typeof moveSegGlide === 'function') {
                    moveSegGlide(container, active, true);
                }
            });
        });
    }

    document.querySelectorAll('[data-tab-target]').forEach(function (link) {
        link.addEventListener('click', function () {
            syncGlideFor(link.dataset.tabTarget);
        });
    });

        var openPropId = new URLSearchParams(window.location.search).get('open');
    if (openPropId) {
        var targetModalEl = document.getElementById('moveOutModal' + openPropId);
        if (targetModalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(targetModalEl).show();
        }
    }
});
JS;
page_footer($moveOutJs);