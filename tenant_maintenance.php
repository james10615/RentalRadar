<?php
require_once 'helpers.php';
require_tenant();

$me = current_user_id();
$prop = db_one(
    "SELECT p.id, p.property_name, p.unit_name
     FROM properties p
     JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
     WHERE p.tenant_id = ?",
    's',
    [$me]
);

$activeLeaseScope = db_one(
    "SELECT l.property_id, l.start_date,
            (SELECT MAX(COALESCE(l2.move_out_at, CONCAT(l2.move_out_date, ' 23:59:59')))
             FROM leases l2
             WHERE l2.tenant_id = l.tenant_id
               AND l2.property_id = l.property_id
               AND l2.status = 'Ended'
               AND l2.id < l.id) AS prev_move_out_at
     FROM leases l
     WHERE l.tenant_id = ? AND l.status = 'Active'
     ORDER BY l.id DESC LIMIT 1",
    's',
    [$me]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    csrf_verify();
    $id = (int) $_POST['mark_read'];
    if ($id <= 0) {
        http_response_code(400);
        exit;
    }
    if (!db_value("SELECT id FROM maintenance_requests WHERE id = ? AND tenant_id = ?", 'is', [$id, $me])) {
        http_response_code(404);
        exit;
    }
    db_exec("UPDATE maintenance_messages m JOIN maintenance_requests r ON r.id = m.request_id SET m.is_read = 1 WHERE m.request_id = ? AND r.tenant_id = ? AND m.sender = 'admin'", 'is', [$id, $me]);
    db_exec("UPDATE maintenance_requests SET tenant_seen = 1 WHERE id = ? AND tenant_id = ?", 'is', [$id, $me]);
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_request'])) {
    csrf_verify();
    $title = ucfirst(mb_substr(clean($_POST['title'] ?? ''), 0, 150));
    $desc = ucfirst(mb_substr(clean($_POST['description'] ?? ''), 0, 2000));

    try {
        if (!$prop) {
            throw new UserError('You must have an active lease to request repairs.');
        }
        if ($title === '' || $desc === '') {
            throw new UserError('Please provide a title and a description.');
        }
        db_transaction(function () use ($prop, $me, $title, $desc) {
            $lockName = 'rr_maint_' . $me;
            if ((int) db_value("SELECT GET_LOCK(?, 5)", 's', [$lockName]) !== 1) {
                throw new UserError('Could not submit request. Please try again.');
            }
            try {
                $dup = db_one(
                    "SELECT id FROM maintenance_requests
                     WHERE tenant_id = ? AND property_id = ?
                       AND LOWER(title) = LOWER(?) AND LOWER(description) = LOWER(?)
                       AND (status IN ('Open', 'In Progress') OR created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND))
                     LIMIT 1",
                    'siss',
                    [$me, (int) $prop['id'], $title, $desc]
                );
                if ($dup) {
                    throw new UserError('You already have an open maintenance request with these details.');
                }

                db_insert(
                    "INSERT INTO maintenance_requests (property_id, tenant_id, title, description, status, tenant_seen, admin_seen)
                     VALUES (?, ?, ?, ?, 'Open', 1, 0)",
                    'isss',
                    [(int) $prop['id'], $me, $title, $desc]
                );
            } finally {
                db_value("SELECT RELEASE_LOCK(?)", 's', [$lockName]);
            }
        });
        log_activity('maintenance_requested', "Tenant $me requested: $title");
        flash('success', 'Repair request submitted.');
    } catch (Throwable $e) {
        flash_exception($e);
    }
    redirect('tenant_maintenance.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    csrf_verify();
    $id = (int) ($_POST['request_id'] ?? 0);
    $msg = ucfirst(mb_substr(clean($_POST['message'] ?? ''), 0, 2000));

    try {
        $req = db_one("SELECT id, property_id, status, created_at FROM maintenance_requests WHERE id = ? AND tenant_id = ?", 'is', [$id, $me]);
        if (!$req) {
            throw new UserError('Request not found.');
        }
        if ($msg === '') {
            throw new UserError('Please enter a message.');
        }
        $reopen = ($req['status'] === 'Resolved');
        $sameActiveStay = $prop
            && (int) $prop['id'] === (int) $req['property_id']
            && $activeLeaseScope
            && $req['created_at'] >= $activeLeaseScope['start_date']
            && (empty($activeLeaseScope['prev_move_out_at']) || $req['created_at'] > $activeLeaseScope['prev_move_out_at']);
        if ($reopen && !$sameActiveStay) {
            throw new UserError('This request is from a previous tenancy and can no longer be reopened.');
        }

        db_transaction(function () use ($id, $msg, $reopen) {
            if ($reopen) {
                db_insert("INSERT INTO maintenance_messages (request_id, sender, message) VALUES (?, 'system', 'Reopened by tenant')", 'i', [$id]);
            }
            db_insert("INSERT INTO maintenance_messages (request_id, sender, message) VALUES (?, 'tenant', ?)", 'is', [$id, $msg]);
            db_exec("UPDATE maintenance_requests SET admin_seen = 0, status = IF(status = 'Resolved', 'Open', status) WHERE id = ?", 'i', [$id]);
        });

        log_activity($reopen ? 'maintenance_reopened' : 'maintenance_message', "Tenant $me on request #$id");
        flash('success', $reopen ? 'Request reopened.' : 'Message sent.');
    } catch (Throwable $e) {
        flash_exception($e);
    }

    $redirectParams = array_filter([
    'filter' => $_GET['filter'] ?? '',
    'q' => $_GET['q'] ?? '',
    'page' => isset($_GET['page']) ? (int) $_GET['page'] : '',
    'open' => $id,
], fn($v) => $v !== '');
    redirect('tenant_maintenance.php' . ($redirectParams ? '?' . http_build_query($redirectParams) : ''));
}

$q = trim((string) ($_GET['q'] ?? ''));
$showAllHistory = (($_GET['history'] ?? '') === '1');

$countSql = "SELECT COUNT(*) AS all_cnt,
                    SUM(status IN ('Open', 'In Progress')) AS active_cnt,
                    SUM(status = 'Resolved') AS resolved_cnt,
                    SUM(CASE WHEN (tenant_seen = 0 OR EXISTS (
                        SELECT 1 FROM maintenance_messages m
                        WHERE m.request_id = maintenance_requests.id
                          AND m.sender = 'admin' AND m.is_read = 0
                    )) THEN 1 ELSE 0 END) AS unread_cnt
             FROM maintenance_requests
             WHERE tenant_id = ?";
$countTypes = 's';
$countParams = [$me];
if ($activeLeaseScope && !$showAllHistory) {
    $countSql .= " AND property_id = ? AND DATE(created_at) >= ?";
    $countTypes .= 'is';
    $countParams[] = (int) $activeLeaseScope['property_id'];
    $countParams[] = $activeLeaseScope['start_date'];
}
$counts = db_one($countSql, $countTypes, $countParams);

$unreadCnt   = (int) ($counts['unread_cnt']   ?? 0);
$activeCnt   = (int) ($counts['active_cnt']   ?? 0);
$resolvedCnt = (int) ($counts['resolved_cnt'] ?? 0);

$validFilters = ['all', 'active', 'resolved', 'unread'];
$rawFilter = $_GET['filter'] ?? null;
if ($rawFilter !== null && in_array($rawFilter, $validFilters, true)) {
    $filter = $rawFilter;
} else {
    if ($unreadCnt > 0) {
        $filter = 'unread';
    } elseif ($activeCnt > 0) {
        $filter = 'active';
    } elseif ($resolvedCnt > 0) {
        $filter = 'resolved';
    } else {
        $filter = 'all';
    }
}

$where = ['r.tenant_id = ?'];
$types = 's';
$params = [$me];

if ($activeLeaseScope && !$showAllHistory) {
    $where[] = 'r.property_id = ? AND DATE(r.created_at) >= ?';
    $types .= 'is';
    $params[] = (int) $activeLeaseScope['property_id'];
    $params[] = $activeLeaseScope['start_date'];
}

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(r.title LIKE ? OR r.description LIKE ?)';
    $types .= 'ss';
    array_push($params, $like, $like);
}

$whereSql = 'WHERE ' . implode(' AND ', $where);
$requests = db_all(
    "SELECT r.*,
            (SELECT COUNT(*) FROM maintenance_messages m WHERE m.request_id = r.id AND m.sender <> 'system') AS msg_count,
            COALESCE((SELECT MAX(m.created_at) FROM maintenance_messages m WHERE m.request_id = r.id), r.created_at) AS last_activity
     FROM maintenance_requests r
     $whereSql
     ORDER BY FIELD(r.status, 'Open', 'In Progress', 'Resolved'), last_activity DESC, r.id DESC",
    $types,
    $params
);
$threads = maint_threads(array_column($requests, 'id'));
$reopenId = (int) ($_GET['open'] ?? 0);

$itemMeta = [];
foreach ($requests as $r) {
    $id = (int) $r['id'];
    $unread = maint_has_unread($r, $threads[$id] ?? [], 'tenant');
    $matches = true;
    if ($filter === 'active') {
        $matches = in_array($r['status'], ['Open', 'In Progress'], true);
    } elseif ($filter === 'resolved') {
        $matches = ($r['status'] === 'Resolved');
    } elseif ($filter === 'unread') {
        $matches = $unread;
    }
    $itemMeta[$id] = ['unread' => $unread, 'status' => $r['status'], 'matches' => $matches];
}

function tenant_step_index($status)
{
    $map = ['In Progress' => 2, 'Resolved' => 3];
    return $map[$status] ?? 1;
}

page_header('Maintenance', '', [
    'subtitle' => $prop
        ? 'Reporting for ' . $prop['property_name'] . ' · ' . $prop['unit_name']
        : 'You need an active lease to request repairs.',
    'actions' => '<button type="button" class="btn tax-header-control tax-header-btn-primary no-print" data-bs-toggle="modal" data-bs-target="#newRequest"'
        . ($prop ? '' : ' disabled') . '><i class="fas fa-plus"></i><span>New Request</span></button>',
]);
?>

<div class="container-fluid px-0">
    <?php if (!$prop && (int) ($counts['all_cnt'] ?? 0) === 0): ?>
        <div class="bento-panel d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                style="width:56px;height:56px;">
                <i class="fas fa-wrench text-primary fa-lg"></i>
            </div>
            <h6 class="fw-bold mb-1">No Maintenance History or Active Lease</h6>
            <p class="text-muted small mb-0">Your repair requests and updates will appear here once a lease is active.</p>
        </div>
    <?php else: ?>
    <div class="maint-shell">
        <div class="maint-command-bar">
            <div class="report-seg-tabs seg-glide-tabs" role="tablist" aria-label="Filter repairs" id="maintFilterTabs">
                <span class="seg-glide" aria-hidden="true"></span>
                <?php
                $tabIcons = [
                    'unread'   => 'fa-envelope',
                    'active'   => 'fa-wrench',
                    'resolved' => 'fa-circle-check',
                    'all'      => 'fa-list',
                ];
                $tabs = [
                    'unread'   => ['Unread',   (int) ($counts['unread_cnt']   ?? 0)],
                    'active'   => ['Active',   (int) ($counts['active_cnt']   ?? 0)],
                    'resolved' => ['Resolved', (int) ($counts['resolved_cnt'] ?? 0)],
                    'all'      => ['All',      (int) ($counts['all_cnt']      ?? 0)],
                ];
                foreach ($tabs as $key => [$label, $cnt]):
                    $tabQuery = array_filter([
                        'filter' => $key,
                        'q' => $q,
                    ], fn($v) => $v !== '');
                    $tabHref = 'tenant_maintenance.php' . ($tabQuery ? '?' . http_build_query($tabQuery) : '');
                    ?>
                    <a href="<?= h($tabHref) ?>" data-maint-filter="<?= h($key) ?>"
                        class="report-seg-btn<?= $filter === $key ? ' active' : '' ?>">
                        <i class="fas <?= h($tabIcons[$key] ?? 'fa-circle') ?>"></i><span><?= h($label) ?></span>
                        <span class="maint-seg-count"><?= $cnt ?></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="GET" action="tenant_maintenance.php" class="m-0 ms-auto" id="tenantMaintSearch">
                <input type="hidden" name="filter" value="<?= h($filter) ?>">
                <div class="smart-search-group">
                    <i class="fas fa-search smart-search-icon"></i>
                    <input type="text" name="q" id="tenantMaintSearchInput" class="smart-search-input"
                        placeholder="Search your requests..." autocomplete="off" value="<?= h($q) ?>">
                    <kbd class="smart-search-kbd" id="tenantMaintSearchKbd" title="Press / to search">/</kbd>
                    <?php if ($q !== ''): ?>
                        <a href="tenant_maintenance.php?filter=<?= urlencode($filter) ?>"
                            class="smart-search-clear text-decoration-none" title="Clear search" aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <?php if (empty($requests)): ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-wrench text-primary fa-lg"></i>
                </div>
                <?php if ($q !== ''): ?>
                    <h6 class="fw-bold mb-1">No Matching Requests</h6>
                    <p class="text-muted small mb-3">No maintenance requests match your current search.</p>
                    <a href="tenant_maintenance.php?filter=<?= urlencode($filter) ?>"
                        class="btn btn-sm btn-outline-secondary">Clear Search</a>
                <?php elseif ($filter === 'unread'): ?>
                    <h6 class="fw-bold mb-1">All Caught Up</h6>
                    <p class="text-muted small mb-0">You have no unread maintenance messages.</p>
                <?php elseif ($filter === 'active'): ?>
                    <h6 class="fw-bold mb-1">No Active Requests</h6>
                    <p class="text-muted small mb-0">No active repair requests.</p>
                <?php elseif ($filter === 'resolved'): ?>
                    <h6 class="fw-bold mb-1">No Resolved Requests</h6>
                    <p class="text-muted small mb-0">No resolved repair requests.</p>
                <?php else: ?>
                    <h6 class="fw-bold mb-1">No repair requests yet</h6>
                    <p class="text-muted small mb-3">Need something fixed? Submit a request and track its progress live here.</p>
                    <?php if ($prop): ?>
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#newRequest">
                            <i class="fas fa-plus me-1"></i>New Request
                        </button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="maint-timeline-wrap" id="maintTimelineWrap">
                <?php
                $groups = [
                    'active' => array_values(array_filter($requests, fn($r) => $r['status'] !== 'Resolved')),
                    'resolved' => array_values(array_filter($requests, fn($r) => $r['status'] === 'Resolved')),
                ];
                foreach ($groups as $groupKey => $groupItems):
                    if (!$groupItems) {
                        continue;
                    }
                    $groupHasMatch = false;
                    foreach ($groupItems as $gi) {
                        if ($itemMeta[(int) $gi['id']]['matches']) { $groupHasMatch = true; break; }
                    }
                    $groupTitle = $groupKey === 'active' ? 'Active Repairs' : 'Past & Resolved';
                    ?>
                    <div class="maint-timeline-group" style="<?= $groupHasMatch ? '' : 'display:none;' ?>">
                        <div class="maint-timeline-group-label">
                            <span><?= h($groupTitle) ?></span>
                            <span class="maint-seg-count"><?= count($groupItems) ?></span>
                        </div>
                        <div class="maint-timeline">
                            <?php foreach ($groupItems as $r):
                                $id = (int) $r['id'];
                                $meta = $itemMeta[$id];
                                $unread = $meta['unread'];
                                $step = tenant_step_index($r['status']);
                                $nodeClasses = ['In Progress' => 'node-progress', 'Resolved' => 'node-resolved'];
                                $nodeIcons = ['In Progress' => 'fa-wrench', 'Resolved' => 'fa-check'];
                                $nodeClass = $nodeClasses[$r['status']] ?? 'node-open';
                                $nodeIcon = $nodeIcons[$r['status']] ?? 'fa-circle-exclamation';
                                ?>
                                <div class="maint-timeline-item<?= $unread ? ' is-unread' : '' ?>" role="button" tabindex="0"
                                    data-bs-toggle="offcanvas" data-bs-target="#threadDrawer<?= $id ?>"
                                    aria-controls="threadDrawer<?= $id ?>"
                                    data-status="<?= h($meta['status']) ?>"
                                    data-unread="<?= $meta['unread'] ? '1' : '0' ?>"
                                    style="<?= $meta['matches'] ? '' : 'display:none;' ?>">
                                    <span class="maint-timeline-node <?= $nodeClass ?>">
                                        <i class="fas <?= $nodeIcon ?>"></i>
                                    </span>

                                    <div class="maint-timeline-content">
                                        <div class="d-flex align-items-start justify-content-between gap-2 flex-wrap">
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <h6 class="fw-bold mb-0"><?= h($r['title']) ?></h6>
                                                <?php if ($unread): ?>
                                                    <span class="badge bg-primary tenant-new-badge" style="font-size:0.62rem;">NEW UPDATE</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                <?= status_badge($r['status']) ?>
                                                <span class="small text-muted text-nowrap">
                                                    <?= date('d M Y, H:i', strtotime($r['last_activity'])) ?>
                                                </span>
                                            </div>
                                        </div>

                                        <p class="maint-timeline-desc mb-3"><?= h($r['description']) ?></p>

                                        <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                            <div class="maint-mini-progress" aria-label="Repair progress">
                                                <span class="maint-prog-step <?= $step >= 1 ? 'done' : '' ?>">Reported</span>
                                                <span class="maint-prog-line <?= $step >= 2 ? 'done' : '' ?>"></span>
                                                <span class="maint-prog-step <?= $step >= 2 ? 'done' : '' ?>">In Progress</span>
                                                <span class="maint-prog-line <?= $step >= 3 ? 'done' : '' ?>"></span>
                                                <span class="maint-prog-step <?= $step >= 3 ? 'done' : '' ?>">Resolved</span>
                                            </div>

                                            <div class="maint-timeline-cta">
                                                <span><i class="far fa-comment-dots me-1"></i><?= (int) $r['msg_count'] ?></span>
                                                <span class="text-primary fw-semibold">Open thread <i
                                                        class="fas fa-arrow-right ms-1"></i></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="maintEmptySearch">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-wrench text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">No Matching Requests</h6>
                <p class="text-muted small mb-3">No maintenance requests match your current search.</p>
                <a href="tenant_maintenance.php?filter=<?= urlencode($filter) ?>"
                    class="btn btn-sm btn-outline-secondary">Clear Search</a>
            </div>

            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="maintEmptyUnread">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-wrench text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">All Caught Up</h6>
                <p class="text-muted small mb-0">You have no unread maintenance messages.</p>
            </div>

            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="maintEmptyActive">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-wrench text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">No Active Requests</h6>
                <p class="text-muted small mb-0">No active repair requests.</p>
            </div>

            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="maintEmptyResolved">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-wrench text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">No Resolved Requests</h6>
                <p class="text-muted small mb-0">No resolved repair requests.</p>
            </div>

            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="maintEmptyAll">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-wrench text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">No repair requests yet</h6>
                <p class="text-muted small mb-3">Need something fixed? Submit a request and track its progress live
                    here.</p>
                <?php if ($prop): ?>
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#newRequest">
                        <i class="fas fa-plus me-1"></i>New Request
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="newRequest" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content moveout-modal">
            <?= csrf_field() ?>
            <div class="moveout-modal-hero border-bottom">
                <div class="moveout-hero-icon" style="background: #eff6ff; color: #2563eb;">
                    <i class="fas fa-wrench"></i>
                </div>
                <div class="flex-grow-1 min-w-0">
                    <div class="moveout-hero-eyebrow">Repair Ticket</div>
                    <h5 class="modal-title fw-bold mb-0">New Maintenance Request</h5>
                    <?php if ($prop): ?>
                        <div class="small text-muted text-truncate mt-1">
                            <i class="far fa-building me-1"></i><?= h($prop['property_name'] . ' · ' . $prop['unit_name']) ?>
                        </div>
                    <?php endif; ?>
                </div>
                <button type="button" class="btn-close align-self-start" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                <div class="mb-3">
                    <span class="moveout-meta-label mb-2">Category</span>
                    <div class="maint-quick-chips mb-0">
                        <button type="button" class="maint-quick-chip tenant-cat-chip" data-prefix="[Plumbing] ">
                            <i class="fas fa-faucet me-1"></i>Plumbing
                        </button>
                        <button type="button" class="maint-quick-chip tenant-cat-chip" data-prefix="[Electrical] ">
                            <i class="fas fa-bolt me-1"></i>Electrical
                        </button>
                        <button type="button" class="maint-quick-chip tenant-cat-chip" data-prefix="[Appliance] ">
                            <i class="fas fa-plug me-1"></i>Appliance
                        </button>
                        <button type="button" class="maint-quick-chip tenant-cat-chip" data-prefix="[Locks & Doors] ">
                            <i class="fas fa-key me-1"></i>Locks &amp; Doors
                        </button>
                        <button type="button" class="maint-quick-chip tenant-cat-chip" data-prefix="[General] ">
                            <i class="fas fa-screwdriver-wrench me-1"></i>General
                        </button>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="newReqTitle" class="moveout-meta-label mb-1">Issue Title</label>
                    <input type="text" name="title" id="newReqTitle" class="form-control" maxlength="150"
                        placeholder="e.g. Leaking kitchen sink pipe" required>
                </div>

                <div class="mb-0">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="newReqDesc" class="moveout-meta-label mb-0">Description</label>
                        <span class="small text-muted tabular-nums" id="newReqDescCount">0 / 2000</span>
                    </div>
                    <textarea name="description" id="newReqDesc" class="form-control" rows="4" maxlength="2000"
                        placeholder="Describe what happened, where it is, and preferred access times..."
                        required></textarea>
                </div>
            </div>

            <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="submit_request" class="btn btn-primary rounded-pill px-4">
                    <i class="fas fa-paper-plane me-1"></i>Submit Request
                </button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($requests as $r):
    $id = (int) $r['id'];
    $resolved = ($r['status'] === 'Resolved');
    $unread = maint_has_unread($r, $threads[$id] ?? [], 'tenant');
    $canReopen = $prop
        && (int) $prop['id'] === (int) $r['property_id']
        && $activeLeaseScope
        && $r['created_at'] >= $activeLeaseScope['start_date']
        && (empty($activeLeaseScope['prev_move_out_at']) || $r['created_at'] > $activeLeaseScope['prev_move_out_at']);
    $step = tenant_step_index($r['status']);
    ?>
    <div class="offcanvas offcanvas-end maint-offcanvas" tabindex="-1" id="threadDrawer<?= $id ?>" data-id="<?= $id ?>"
        data-unread="<?= $unread ? '1' : '0' ?>" aria-labelledby="threadDrawerLabel<?= $id ?>">
        <div class="offcanvas-header border-bottom">
            <div class="min-w-0">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h5 class="offcanvas-title fw-bold text-truncate" id="threadDrawerLabel<?= $id ?>"><?= h($r['title']) ?>
                    </h5>
                    <?= status_badge($r['status']) ?>
                </div>
                <div class="maint-mini-progress mt-2">
                    <span class="maint-prog-step <?= $step >= 1 ? 'done' : '' ?>">Reported</span>
                    <span class="maint-prog-line <?= $step >= 2 ? 'done' : '' ?>"></span>
                    <span class="maint-prog-step <?= $step >= 2 ? 'done' : '' ?>">In Progress</span>
                    <span class="maint-prog-line <?= $step >= 3 ? 'done' : '' ?>"></span>
                    <span class="maint-prog-step <?= $step >= 3 ? 'done' : '' ?>">Resolved</span>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column p-0">
            <div class="maint-drawer-thread flex-grow-1 p-3">
                <?= maint_thread_html($r, $threads[$id] ?? [], 'tenant') ?>
            </div>
            <div class="maint-composer border-top">
                <?php if ($resolved && !$canReopen): ?>
                    <p class="small text-muted mb-0">This request is closed and can no longer be reopened.</p>
                <?php else: ?>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="request_id" value="<?= $id ?>">
                        <?php if ($resolved): ?>
                            <p class="small text-muted mb-2">Not satisfied with the outcome? Send a message to reopen this request.
                            </p>
                        <?php endif; ?>
                        <div class="d-flex gap-2 align-items-end">
                            <div class="flex-grow-1">
                                <textarea name="message" class="form-control maint-reply-textarea" rows="2" maxlength="2000"
                                    placeholder="<?= $resolved ? 'Describe what is still wrong...' : 'Write a message to management... (Ctrl+Enter to send)' ?>"
                                    required></textarea>
                            </div>
                            <button type="submit" name="send_message"
                                class="btn <?= $resolved ? 'btn-warning' : 'btn-primary' ?> btn-sm px-3 flex-shrink-0">
                                <i class="fas fa-paper-plane me-1"></i><?= $resolved ? 'Reopen' : 'Send' ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php
db_exec("UPDATE tenant_notifications SET is_read = 1 WHERE tenant_id = ? AND type = 'maintenance_update'", 's', [$me]);

$tenantJs = "var CSRF = " . json_encode(csrf_token()) . ";\n"
    . "var REOPEN_ID = " . json_encode($reopenId) . ";\n" . <<<'JS'
document.querySelectorAll('.maint-offcanvas').forEach(function (drawer) {
    drawer.addEventListener('shown.bs.offcanvas', function () {
        var threadBox = drawer.querySelector('.maint-drawer-thread');
        if (threadBox) threadBox.scrollTop = threadBox.scrollHeight;

        var id = drawer.dataset.id;
        var card = document.querySelector('.maint-timeline-item[data-bs-target="#threadDrawer' + id + '"]');
        if (card) {
            card.classList.remove('is-unread');
            card.dataset.unread = '0';
            var badge = card.querySelector('.tenant-new-badge');
            if (badge) badge.remove();
            var unreadTabCount = document.querySelector('#maintFilterTabs .report-seg-btn[data-maint-filter="unread"] .maint-seg-count');
            if (unreadTabCount) {
                var cnt = document.querySelectorAll('.maint-timeline-item[data-unread="1"]').length;
                unreadTabCount.textContent = cnt;
            }
        }

        if (drawer.dataset.unread === '1') {
            var f = new FormData();
            f.append('csrf_token', CSRF);
            f.append('mark_read', id);
            fetch(location.href, {method: 'POST', body: f});
            drawer.dataset.unread = '0';
        }
    });
    drawer.addEventListener('hidden.bs.offcanvas', function () {
        drawer.querySelectorAll('.maint-msg-bubble.unread').forEach(function (b) {
            b.classList.remove('unread');
        });
    });
});

var catChips = document.querySelectorAll('.tenant-cat-chip');
catChips.forEach(function (chip) {
    chip.addEventListener('click', function () {
        var input = document.getElementById('newReqTitle');
        if (!input) return;
        catChips.forEach(function (c) { c.classList.remove('is-selected'); });
        chip.classList.add('is-selected');
        var prefix = chip.dataset.prefix || '';
        var stripped = input.value.replace(/^\[[^\]]+\]\s*/, '');
        input.value = prefix + stripped;
        input.focus();
    });
});

var reqDesc = document.getElementById('newReqDesc');
var reqDescCount = document.getElementById('newReqDescCount');
if (reqDesc && reqDescCount) {
    reqDesc.addEventListener('input', function () {
        reqDescCount.textContent = reqDesc.value.length + ' / 2000';
    });
}

document.querySelectorAll('.maint-reply-textarea').forEach(function (ta) {
    ta.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
            e.preventDefault();
            var form = ta.closest('form');
            var submitBtn = form ? form.querySelector('button[type="submit"]') : null;
            if (submitBtn) submitBtn.click();
        }
    });
});

(function () {
    var tabBar = document.getElementById('maintFilterTabs');
    if (!tabBar) return;
    var glide = tabBar.querySelector('.seg-glide');
    var wrap = document.getElementById('maintTimelineWrap');

    function positionGlide(btn, instant) {
        if (!glide || !btn) return;
        if (typeof moveSegGlide === 'function') {
            moveSegGlide(tabBar, btn, instant);
            return;
        }
        glide.style.width = btn.offsetWidth + 'px';
        glide.style.height = btn.offsetHeight + 'px';
        glide.style.borderRadius = getComputedStyle(btn).borderRadius;
        glide.style.transform = 'translate(' + btn.offsetLeft + 'px, ' + btn.offsetTop + 'px)';
    }

    function applyFilter(filter, instant) {
        tabBar.querySelectorAll('.report-seg-btn').forEach(function (btn) {
            btn.classList.toggle('active', btn.dataset.maintFilter === filter);
        });
        positionGlide(tabBar.querySelector('.report-seg-btn.active'), instant);

        if (!wrap) return;
        var visible = 0;
        wrap.querySelectorAll('.maint-timeline-item').forEach(function (item) {
            var status = item.dataset.status;
            var unread = item.dataset.unread === '1';
            var show = true;
            if (filter === 'active') show = (status === 'Open' || status === 'In Progress');
            else if (filter === 'resolved') show = (status === 'Resolved');
            else if (filter === 'unread') show = unread;
            item.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        wrap.querySelectorAll('.maint-timeline-group').forEach(function (group) {
            var hasVis = false;
            group.querySelectorAll('.maint-timeline-item').forEach(function (it) {
                if (it.style.display !== 'none') hasVis = true;
            });
            group.style.display = hasVis ? '' : 'none';
        });
        var allEmptyIds = ['maintEmptySearch', 'maintEmptyUnread', 'maintEmptyActive', 'maintEmptyResolved', 'maintEmptyAll'];
        function hideAllEmpties() {
            allEmptyIds.forEach(function (id) {
                var el = document.getElementById(id);
                if (el) { el.classList.add('d-none'); el.classList.remove('d-flex'); }
            });
        }
        function showEmpty(id) {
            var el = document.getElementById(id);
            if (el) { el.classList.remove('d-none'); el.classList.add('d-flex'); }
        }

        if (visible === 0) {
            wrap.style.display = 'none';
            hideAllEmpties();
            var searchInput = document.querySelector('#tenantMaintSearch input[name="q"]');
            var hasSearch = searchInput && searchInput.value.trim() !== '';
            if (hasSearch) {
                showEmpty('maintEmptySearch');
            } else if (filter === 'unread') {
                showEmpty('maintEmptyUnread');
            } else if (filter === 'active') {
                showEmpty('maintEmptyActive');
            } else if (filter === 'resolved') {
                showEmpty('maintEmptyResolved');
            } else {
                showEmpty('maintEmptyAll');
            }
        } else {
            wrap.style.display = '';
            hideAllEmpties();
        }
    }

    tabBar.addEventListener('click', function (e) {
        var link = e.target.closest('.report-seg-btn');
        if (!link || !link.dataset.maintFilter) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        var filter = link.dataset.maintFilter;
        applyFilter(filter);

        var url = new URL(window.location.href);
        url.searchParams.set('filter', filter);
        history.pushState({}, '', url);

        var hiddenFilter = document.querySelector('#tenantMaintSearch input[name="filter"]');
        if (hiddenFilter) hiddenFilter.value = filter;
    });

    var initialBtn = tabBar.querySelector('.report-seg-btn.active');
    if (initialBtn) {
        applyFilter(initialBtn.dataset.maintFilter || 'all', true);
    }
    window.addEventListener('resize', function () {
        positionGlide(tabBar.querySelector('.report-seg-btn.active'), true);
    });
})();

document.addEventListener('keydown', function (e) {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'textarea' || tag === 'select'
        || document.querySelector('.modal.show') || document.querySelector('.offcanvas.show')) return;
    var searchInput = document.getElementById('tenantMaintSearchInput');
    if (!searchInput) return;
    e.preventDefault();
    searchInput.focus();
});

if (REOPEN_ID) {
    var targetDrawer = document.getElementById('threadDrawer' + REOPEN_ID);
    if (targetDrawer && window.bootstrap) {
        new bootstrap.Offcanvas(targetDrawer).show();
    }
}
JS;
page_footer($tenantJs);