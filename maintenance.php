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
        db_transaction(function () use ($id, $status, $notes) {
            db_exec(
                "UPDATE maintenance_requests SET status = ?, admin_notes = ?, tenant_seen = 0, admin_seen = 1 WHERE id = ?",
                'ssi',
                [$status, $notes, $id]
            );
            db_insert(
                "INSERT INTO maintenance_status_log (request_id, status, notes) VALUES (?, ?, ?)",
                'iss',
                [$id, $status, $notes]
            );
        });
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

// --- Filters -----------------------------------------------------------
$validStatuses = ['Open', 'In Progress', 'Resolved'];
$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = 'all';
}
$q = trim((string) ($_GET['q'] ?? ''));

$where = [];
$types = '';
$params = [];

if ($statusFilter !== 'all') {
    $where[] = 'r.status = ?';
    $types .= 's';
    $params[] = $statusFilter;
}

if ($q !== '') {
    $where[] = "(r.title LIKE ? OR r.description LIKE ? OR CONCAT(u.first_name, ' ', u.surname) LIKE ? OR p.property_name LIKE ? OR p.unit_name LIKE ?)";
    $like = '%' . $q . '%';
    $types .= 'sssss';
    array_push($params, $like, $like, $like, $like, $like);
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// --- Counts for filter pills (unaffected by the search term, so counts stay meaningful) ---
$statusCounts = db_one(
    "SELECT
        SUM(status = 'Open') AS open_count,
        SUM(status = 'In Progress') AS progress_count,
        SUM(status = 'Resolved') AS resolved_count,
        COUNT(*) AS total_count
     FROM maintenance_requests"
);

// --- Total + pagination --------------------------------------------------
$total = (int) db_value(
    "SELECT COUNT(*) FROM maintenance_requests r
     JOIN properties p ON r.property_id = p.id
     JOIN users u ON r.tenant_id = u.id_number
     $whereSql",
    $types,
    $params
);

$pg = paginate($total, 6);

$pageTypes = $types . 'ii';
$pageParams = array_merge($params, [$pg['per'], $pg['offset']]);

$requests = db_all(
    "SELECT r.*, p.property_name, p.unit_name,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name, u.phone_no
     FROM maintenance_requests r
     JOIN properties p ON r.property_id = p.id
     JOIN users u ON r.tenant_id = u.id_number
     $whereSql
     ORDER BY r.created_at DESC
     LIMIT ? OFFSET ?",
    $pageTypes,
    $pageParams
);

$messagesByRequest = [];
$statusLogByRequest = [];
if (!empty($requests)) {
    $ids = array_column($requests, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $rows = db_all(
        "SELECT * FROM maintenance_messages WHERE request_id IN ($placeholders) ORDER BY created_at ASC",
        $types,
        $ids
    );
    foreach ($rows as $m) {
        $messagesByRequest[$m['request_id']][] = $m;
    }

    $logRows = db_all(
        "SELECT * FROM maintenance_status_log WHERE request_id IN ($placeholders) ORDER BY created_at ASC",
        $types,
        $ids
    );
    foreach ($logRows as $lg) {
        $statusLogByRequest[$lg['request_id']][] = $lg;
    }
}

$highlightId = (int) ($_GET['highlight'] ?? 0);

$statusAccent = [
    'Open' => ['color' => '#ef4444', 'icon' => 'fa-exclamation-circle', 'badge' => 'danger'],
    'In Progress' => ['color' => '#f59e0b', 'icon' => 'fa-tools', 'badge' => 'warning'],
    'Resolved' => ['color' => '#10b981', 'icon' => 'fa-check-circle', 'badge' => 'success'],
];

$timelineSteps = ['Open', 'In Progress', 'Resolved'];

function maint_pill_url($status, $q)
{
    $params = [];
    if ($status !== 'all') {
        $params['status'] = $status;
    }
    if ($q !== '') {
        $params['q'] = $q;
    }
    $qs = http_build_query($params);
    return 'maintenance.php' . ($qs ? '?' . $qs : '');
}

page_header('');
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Maintenance</h4>
            <p class="text-muted small mb-0">Manage and track property repairs across your portfolio.</p>
        </div>
    </div>

    <div class="card table-card mb-4">
        <div class="card-header">
            <div class="maint-toolbar">
                <div class="maint-pills">
                    <a href="<?php echo h(maint_pill_url('all', $q)); ?>"
                        class="maint-pill<?php echo $statusFilter === 'all' ? ' active' : ''; ?>">
                        All <span
                            class="maint-pill-count"><?php echo (int) ($statusCounts['total_count'] ?? 0); ?></span>
                    </a>
                    <a href="<?php echo h(maint_pill_url('Open', $q)); ?>"
                        class="maint-pill maint-pill-danger<?php echo $statusFilter === 'Open' ? ' active' : ''; ?>">
                        Open <span
                            class="maint-pill-count"><?php echo (int) ($statusCounts['open_count'] ?? 0); ?></span>
                    </a>
                    <a href="<?php echo h(maint_pill_url('In Progress', $q)); ?>"
                        class="maint-pill maint-pill-warning<?php echo $statusFilter === 'In Progress' ? ' active' : ''; ?>">
                        In Progress <span
                            class="maint-pill-count"><?php echo (int) ($statusCounts['progress_count'] ?? 0); ?></span>
                    </a>
                    <a href="<?php echo h(maint_pill_url('Resolved', $q)); ?>"
                        class="maint-pill maint-pill-success<?php echo $statusFilter === 'Resolved' ? ' active' : ''; ?>">
                        Resolved <span
                            class="maint-pill-count"><?php echo (int) ($statusCounts['resolved_count'] ?? 0); ?></span>
                    </a>
                </div>
                <form method="GET" action="maintenance.php" class="maint-search">
                    <?php if ($statusFilter !== 'all'): ?>
                        <input type="hidden" name="status" value="<?php echo h($statusFilter); ?>">
                    <?php endif; ?>
                    <div class="input-group">
                        <input type="text" name="q" class="form-control" placeholder="Search title, tenant, property..."
                            value="<?php echo h($q); ?>">
                        <button type="submit" class="btn btn-outline-secondary"><i class="fas fa-search"></i></button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card-body">
            <?php if (empty($requests)): ?>
                <div class="small text-muted text-center py-5">
                    <i class="fas fa-circle-check text-success me-2"></i>
                    No maintenance requests match that filter.
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($requests as $r):
                        $accent = $statusAccent[$r['status']] ?? $statusAccent['Open'];
                        $isHighlight = ((int) $r['id'] === $highlightId);
                        ?>
                        <div class="col-md-6 col-xl-4">
                            <div id="maint-card-<?php echo (int) $r['id']; ?>"
                                class="maint-card-v2<?php echo $isHighlight ? ' highlight-maint-card' : ''; ?>"
                                style="--maint-accent: <?php echo $accent['color']; ?>;">
                                <div class="maint-card-top">
                                    <span class="maint-status-badge"
                                        style="background: <?php echo $accent['color']; ?>1a; color: <?php echo $accent['color']; ?>;">
                                        <i class="fas <?php echo $accent['icon']; ?>"></i> <?php echo h($r['status']); ?>
                                    </span>
                                    <?php if ((int) $r['admin_seen'] === 0): ?>
                                        <span class="badge bg-primary ms-1" style="font-size: 0.6rem;">NEW</span>
                                    <?php endif; ?>
                                    <span
                                        class="maint-card-time"><?php echo date('d M, H:i', strtotime($r['created_at'])); ?></span>
                                </div>
                                <div class="maint-card-title"><?php echo h($r['title']); ?></div>
                                <div class="maint-card-meta">
                                    <span><i class="fas fa-building"></i>
                                        <?php echo h($r['property_name'] . ' ' . $r['unit_name']); ?></span>
                                    <span><i class="fas fa-user"></i> <?php echo h($r['tenant_name']); ?></span>
                                </div>
                                <div class="maint-card-desc"><?php echo h($r['description']); ?></div>
                                <button type="button" class="btn btn-light btn-sm w-100 rounded-pill mt-2"
                                    data-bs-toggle="modal" data-bs-target="#updateModal<?php echo $r['id']; ?>">
                                    View <i class="fas fa-chevron-right ms-1" style="font-size: 0.7rem;"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php echo pagination_html($pg); ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php foreach ($requests as $r):
    $isResolved = ($r['status'] === 'Resolved');
    $currentIdx = array_search($r['status'], $timelineSteps, true);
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

                <div class="maint-timeline px-4 pt-3">
                    <?php foreach ($timelineSteps as $i => $step):
                        $state = $i < $currentIdx ? 'done' : ($i === $currentIdx ? 'active' : '');
                        ?>
                        <div class="maint-timeline-step <?php echo $state; ?>">
                            <span class="maint-timeline-dot"></span>
                            <span class="maint-timeline-label"><?php echo h($step); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php $log = $statusLogByRequest[$r['id']] ?? []; ?>
                <?php if (!empty($log)): ?>
                    <div class="px-4 pt-3">
                        <label class="small fw-bold text-muted d-block mb-2">Status History</label>
                        <div class="maint-log-list">
                            <?php foreach ($log as $lg): ?>
                                <div class="maint-log-entry">
                                    <?php echo status_badge($lg['status']); ?>
                                    <div class="flex-grow-1"><?php echo h($lg['notes']); ?></div>
                                    <span
                                        class="maint-log-time"><?php echo date('d M, H:i', strtotime($lg['created_at'])); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php $thread = $messagesByRequest[$r['id']] ?? []; ?>
                <?php if (!empty($thread)): ?>
                    <div class="px-4 pt-3">
                        <div class="maint-msg-thread">
                            <?php foreach ($thread as $m): ?>
                                <div class="maint-msg-bubble from-<?php echo h($m['sender']); ?>">
                                    <?php echo h($m['message']); ?>
                                    <span class="maint-msg-time"><?php echo date('d M, H:i', strtotime($m['created_at'])); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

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
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close
                            Record</button>
                    </div>
                <?php else: ?>
                    <form method="POST" action="maintenance.php" class="maint-update-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
                        <div class="modal-body">
                            <div class="p-3 rounded-3 bg-light border mb-3">
                                <h6 class="fw-bold mb-1"><?php echo h($r['title']); ?></h6>
                                <p class="small text-muted mb-1"><?php echo h($r['description']); ?></p>
                                <div class="small text-muted">
                                    <i class="fas fa-building"></i>
                                    <?php echo h($r['property_name'] . ' ' . $r['unit_name']); ?> &bull;
                                    <i class="fas fa-user"></i> <?php echo h($r['tenant_name']); ?>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Change Status To</label>
                                <select name="status" class="form-select rounded-3 maint-status-select" required>
                                    <option value="Open" <?php echo ($r['status'] === 'Open') ? 'selected' : ''; ?>>Open</option>
                                    <option value="In Progress" <?php echo ($r['status'] === 'In Progress') ? 'selected' : ''; ?>>
                                        In Progress</option>
                                    <option value="Resolved" <?php echo ($r['status'] === 'Resolved') ? 'selected' : ''; ?>>
                                        Resolved</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold maint-notes-label">Note for this update</label>
                                <textarea name="admin_notes" class="form-control rounded-3 maint-notes-textarea" rows="3"
                                    placeholder="What changed? This gets added to the request's history." required></textarea>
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
$maintJs = "document.querySelectorAll('.maint-update-form').forEach(function (form) {
    var sel = form.querySelector('.maint-status-select');
    var label = form.querySelector('.maint-notes-label');
    sel.addEventListener('change', function () {
        label.textContent = 'Note for marking as \"' + sel.value + '\"';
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