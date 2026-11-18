<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_request'])) {
    csrf_verify();

    $id = (int) ($_POST['request_id'] ?? 0);
    $status = clean($_POST['status'] ?? 'Open');
    $notes = ucfirst(trim(clean($_POST['admin_notes'] ?? '')));

    if ($id <= 0) {
        flash('danger', 'Invalid request ID.');
        redirect('maintenance.php');
    }

    try {
        db_exec(
            "UPDATE maintenance_requests SET status = ?, admin_notes = ?, tenant_seen = 0 WHERE id = ?",
            'ssi',
            [$status, $notes, $id]
        );
        log_activity('maintenance_updated', "Request #$id updated to $status");

        $req = db_one("SELECT tenant_id, title FROM maintenance_requests WHERE id = ?", 'i', [$id]);
        if ($req) {
            notify_tenant($req['tenant_id'], 'maintenance_update', 'Your request "' . $req['title'] . '" was updated to ' . $status . '.', 'tenant_maintenance.php');
        }

        flash('success', 'Maintenance request updated successfully.');
    } catch (Throwable $e) {
        flash_exception($e);
    }
    redirect('maintenance.php');
}

$all_requests = db_all(
    "SELECT r.*, p.property_name, p.unit_name, 
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name, u.phone_no
     FROM maintenance_requests r
     JOIN properties p ON r.property_id = p.id
     JOIN users u ON r.tenant_id = u.id_number
     ORDER BY r.created_at DESC"
);

$highlightId = (int) ($_GET['highlight'] ?? 0);

$grouped = [
    'Open' => [],
    'In Progress' => [],
    'Resolved' => []
];

foreach ($all_requests as $r) {
    $status = $r['status'];
    if (array_key_exists($status, $grouped)) {
        $grouped[$status][] = $r;
    } else {
        $grouped['Open'][] = $r;
    }
}

page_header('');
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Maintenance Control Center</h4>
            <p class="text-muted small mb-0">Manage and track property repairs across your portfolio.</p>
        </div>
    </div>

    <?php if (!empty($grouped['Open'])): ?>
        <div class="card table-card maint-group-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0 text-danger"><i class="fas fa-exclamation-circle me-2"></i> Open Requests</h5>
                <span class="badge bg-danger rounded-pill"><?php echo count($grouped['Open']); ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ($grouped['Open'] as $i => $r): ?>
                        <div
                            class="col-md-6 col-xl-4<?php echo ($i >= 6) ? (((int) $r['id'] === $highlightId) ? ' maint-extra' : ' d-none maint-extra') : ''; ?>">
                            <div id="maint-card-<?php echo (int) $r['id']; ?>"
                                class="maint-req-card p-3 border rounded-3 bg-white shadow-sm h-100<?php echo ((int) $r['id'] === $highlightId) ? ' highlight-maint-card' : ''; ?>"
                                style="border-left: 4px solid #ef4444 !important;">
                                <div class="small text-muted mb-2" style="font-size: 0.7rem;">
                                    <i class="fas fa-building"></i>
                                    <?php echo h($r['property_name'] . ' ' . $r['unit_name']); ?> &bull;
                                    <i class="fas fa-user"></i> <?php echo h($r['tenant_name']); ?> &bull;
                                    <i class="fas fa-clock"></i> <?php echo date('d M, H:i', strtotime($r['created_at'])); ?>
                                </div>
                                <div class="fw-bold text-dark mb-1"><?php echo h($r['title']); ?></div>
                                <div class="small text-muted mb-3"><?php echo h($r['description']); ?></div>
                                <button type="button" class="btn btn-outline-primary btn-sm w-100 rounded-pill"
                                    data-bs-toggle="modal" data-bs-target="#updateModal<?php echo $r['id']; ?>">
                                    Update Status
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (count($grouped['Open']) > 6): ?>
                    <div class="text-center mt-3">
                        <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-4 maint-toggle-btn">
                            Show
                            <?php echo count($grouped['Open']) - 6; ?> more
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="small text-muted mb-4 ps-1"><i class="fas fa-circle-check text-success me-2"></i>No open requests.</div>
    <?php endif; ?>

    <?php if (!empty($grouped['In Progress'])): ?>
        <div class="card table-card maint-group-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0 text-warning"><i class="fas fa-tools me-2"></i> In Progress</h5>
                <span class="badge bg-warning text-dark rounded-pill"><?php echo count($grouped['In Progress']); ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ($grouped['In Progress'] as $i => $r): ?>
                        <div
                            class="col-md-6 col-xl-4<?php echo ($i >= 6) ? (((int) $r['id'] === $highlightId) ? ' maint-extra' : ' d-none maint-extra') : ''; ?>">
                            <div id="maint-card-<?php echo (int) $r['id']; ?>"
                                class="maint-req-card p-3 border rounded-3 bg-white shadow-sm h-100<?php echo ((int) $r['id'] === $highlightId) ? ' highlight-maint-card' : ''; ?>"
                                style="border-left: 4px solid #f59e0b !important;">
                                <div class="small text-muted mb-2" style="font-size: 0.7rem;">
                                    <i class="fas fa-building"></i>
                                    <?php echo h($r['property_name'] . ' ' . $r['unit_name']); ?> &bull;
                                    <i class="fas fa-user"></i> <?php echo h($r['tenant_name']); ?> &bull;
                                    <i class="fas fa-clock"></i> <?php echo date('d M, H:i', strtotime($r['created_at'])); ?>
                                </div>
                                <div class="fw-bold text-dark mb-1"><?php echo h($r['title']); ?></div>
                                <div class="small text-muted mb-3"><?php echo h($r['description']); ?></div>
                                <button type="button" class="btn btn-outline-warning btn-sm w-100 rounded-pill"
                                    data-bs-toggle="modal" data-bs-target="#updateModal<?php echo $r['id']; ?>">
                                    Update Status
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (count($grouped['In Progress']) > 6): ?>
                    <div class="text-center mt-3">
                        <button type="button" class="btn btn-outline-warning btn-sm rounded-pill px-4 maint-toggle-btn">
                            Show
                            <?php echo count($grouped['In Progress']) - 6; ?> more
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="small text-muted mb-4 ps-1"><i class="fas fa-circle-check text-success me-2"></i>No requests currently
            in progress.</div>
    <?php endif; ?>

    <?php if (!empty($grouped['Resolved'])): ?>
        <div class="card table-card maint-group-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0 text-success"><i class="fas fa-check-circle me-2"></i> Resolved History</h5>
                <span class="badge bg-success rounded-pill"><?php echo count($grouped['Resolved']); ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ($grouped['Resolved'] as $i => $r): ?>
                        <div
                            class="col-md-6 col-xl-4<?php echo ($i >= 6) ? (((int) $r['id'] === $highlightId) ? ' maint-extra' : ' d-none maint-extra') : ''; ?>">
                            <div id="maint-card-<?php echo (int) $r['id']; ?>"
                                class="maint-req-card p-3 border rounded-3 bg-light shadow-sm h-100 opacity-75<?php echo ((int) $r['id'] === $highlightId) ? ' highlight-maint-card' : ''; ?>"
                                style="border-left: 4px solid #10b981 !important;">
                                <div class="small text-muted mb-2" style="font-size: 0.7rem;">
                                    <i class="fas fa-building"></i>
                                    <?php echo h($r['property_name'] . ' ' . $r['unit_name']); ?> &bull;
                                    <i class="fas fa-user"></i> <?php echo h($r['tenant_name']); ?>
                                </div>
                                <div class="fw-bold text-muted mb-1"><?php echo h($r['title']); ?></div>
                                <div class="small text-muted mb-3"><?php echo h($r['admin_notes'] ?: 'No resolution notes.'); ?>
                                </div>
                                <button type="button" class="btn btn-outline-secondary btn-sm w-100 rounded-pill"
                                    data-bs-toggle="modal" data-bs-target="#updateModal<?php echo $r['id']; ?>">
                                    View Details
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (count($grouped['Resolved']) > 6): ?>
                    <div class="text-center mt-3">
                        <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-4 maint-toggle-btn">
                            Show
                            <?php echo count($grouped['Resolved']) - 6; ?> more
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="small text-muted mb-4 ps-1"><i class="fas fa-circle-check text-success me-2"></i>No resolved requests
            yet.</div>
    <?php endif; ?>
</div>
<?php foreach ($all_requests as $r):
    $isResolved = ($r['status'] === 'Resolved');
    ?>
    <div class="modal fade" id="updateModal<?php echo $r['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header <?php echo $isResolved ? 'bg-light' : ''; ?>">
                    <h5 class="modal-title fw-bold">
                        <?php echo $isResolved ? 'Resolution Summary' : 'Update Request'; ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <?php if ($isResolved): ?>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="p-3 rounded-3 bg-light border mb-3">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <span class="badge bg-success mb-2">Resolved</span>
                                        <span class="small text-muted"><i class="fas fa-clock me-1"></i> Received:
                                            <?php echo date('d M Y, H:i', strtotime($r['created_at'])); ?></span>
                                    </div>
                                    <h6 class="fw-bold mb-1"><?php echo h($r['title']); ?></h6>
                                    <p class="small text-muted mb-0"><?php echo h($r['description']); ?></p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="text-muted small d-block">Tenant</label>
                                <div class="fw-semibold mb-3"><?php echo h($r['tenant_name']); ?></div>
                            </div>
                            <div class="col-md-6">
                                <label class="text-muted small d-block">Property</label>
                                <div class="fw-semibold mb-3"><?php echo h($r['property_name'] . ' - ' . $r['unit_name']); ?>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="p-3 rounded-3 border bg-white">
                                    <label class="fw-bold text-primary small d-block mb-2"><i
                                            class="fas fa-comment-alt me-1"></i> Resolution Notes</label>
                                    <div class="small text-dark italic">
                                        <?php echo $r['admin_notes'] ? h($r['admin_notes']) : 'No resolution notes provided by admin.'; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close
                            Record</button>
                    </div>
                <?php else: ?>
                    <form method="POST" action="maintenance.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label fw-bold">Current Status</label>
                                <select name="status" class="form-select rounded-3" required>
                                    <option value="Open" <?php echo ($r['status'] === 'Open') ? 'selected' : ''; ?>>Open</option>
                                    <option value="In Progress" <?php echo ($r['status'] === 'In Progress') ? 'selected' : ''; ?>>
                                        In Progress</option>
                                    <option value="Resolved" <?php echo ($r['status'] === 'Resolved') ? 'selected' : ''; ?>>
                                        Resolved</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Admin Notes / Resolution</label>
                                <textarea name="admin_notes" class="form-control rounded-3" rows="4"
                                    placeholder="Update the tenant on progress..."
                                    required><?php echo h($r['admin_notes']); ?></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-0">
                            <button type="button" class="btn btn-light rounded-pill px-4"
                                data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="update_request" class="btn btn-primary px-4 rounded-pill fw-bold">Save
                                Status</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php
$maintJs = "
document.querySelectorAll('.maint-toggle-btn').forEach(function (btn) {
    var moreLabel = btn.textContent;
    btn.addEventListener('click', function () {
        var cards = btn.closest('.card-body').querySelectorAll('.maint-extra');
        var willShow = cards.length && cards[0].classList.contains('d-none');
        cards.forEach(function (el) { el.classList.toggle('d-none', !willShow); });
        btn.textContent = willShow ? 'Show less' : moreLabel;
    });
});
";
if ($highlightId > 0) {
    $maintJs .= "
var hlCard = document.getElementById('maint-card-" . (int) $highlightId . "');
if (hlCard) { hlCard.scrollIntoView({behavior: 'smooth', block: 'center'}); }
";
}
page_footer($maintJs);
?>