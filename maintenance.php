<?php
require_once 'helpers.php';
require_admin();

$statuses = ['Open', 'In Progress', 'Resolved'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    csrf_verify();
    $id = (int) $_POST['mark_read'];
    if ($id <= 0) {
        http_response_code(400);
        exit;
    }
    if (!db_value("SELECT id FROM maintenance_requests WHERE id = ?", 'i', [$id])) {
        http_response_code(404);
        exit;
    }
    db_exec("UPDATE maintenance_messages SET is_read = 1 WHERE request_id = ? AND sender = 'tenant'", 'i', [$id]);
    db_exec("UPDATE maintenance_requests SET admin_seen = 1 WHERE id = ?", 'i', [$id]);
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply'])) {
    csrf_verify();
    $id = (int) ($_POST['request_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $msg = ucfirst(mb_substr(clean($_POST['message'] ?? ''), 0, 2000));
    $show = true;

    try {
        $req = db_one("SELECT tenant_id, title, status FROM maintenance_requests WHERE id = ?", 'i', [$id]);
        if (!$req || !in_array($status, $statuses, true)) {
            throw new UserError('Invalid request.');
        }
        $changed = $status !== $req['status'];
        if (!$changed && $msg === '') {
            throw new UserError('Type a message or change the status.');
        }

        db_transaction(function () use ($id, $status, $msg, $changed) {
            if ($changed) {
                db_insert("INSERT INTO maintenance_messages (request_id, sender, message) VALUES (?, 'system', ?)", 'is', [$id, 'Status changed to ' . $status]);
            }
            if ($msg !== '') {
                db_insert("INSERT INTO maintenance_messages (request_id, sender, message) VALUES (?, 'admin', ?)", 'is', [$id, $msg]);
            }
            db_exec("UPDATE maintenance_requests SET status = ?, tenant_seen = 0, admin_seen = 1 WHERE id = ?", 'si', [$status, $id]);
        });

        log_activity('maintenance_updated', "Request #$id: $status" . ($msg !== '' ? ' + message' : ''));
        $t = mb_strimwidth($req['title'], 0, 60, '...');
        notify_tenant(
            $req['tenant_id'],
            'maintenance_update',
            $msg !== '' ? 'New reply on your request "' . $t . '".' : 'Your request "' . $t . '" was updated to ' . $status . '.',
            'tenant_maintenance.php'
        );
        flash('success', $msg !== '' ? 'Update sent to tenant.' : 'Status updated to ' . $status . '.');

        $f = $_GET['status'] ?? 'all';
        $show = ($f === 'all' || $f === $status);
    } catch (Throwable $e) {
        flash_exception($e);
    }

    $redirectParams = $_GET;
    if ($show) {
        $redirectParams['open'] = $id;
    } else {
        unset($redirectParams['open']);
    }
    redirect('maintenance.php' . ($redirectParams ? '?' . http_build_query($redirectParams) : ''));
}

$counts = db_one(
    "SELECT SUM(admin_seen = 0 OR EXISTS (
                SELECT 1 FROM maintenance_messages m
                WHERE m.request_id = maintenance_requests.id AND m.sender = 'tenant' AND m.is_read = 0
            )) AS u,
            SUM(status = 'Open') AS o,
            SUM(status = 'In Progress') AS p,
            SUM(status = 'Resolved') AS d
     FROM maintenance_requests"
);

if (isset($_GET['status'])) {
    $statusFilter = $_GET['status'];
    if ($statusFilter !== 'unread' && !in_array($statusFilter, $statuses, true)) {
        $statusFilter = 'unread';
    }
} else {
    if ((int) ($counts['u'] ?? 0) > 0) {
        $statusFilter = 'unread';
    } elseif ((int) ($counts['o'] ?? 0) > 0) {
        $statusFilter = 'Open';
    } elseif ((int) ($counts['p'] ?? 0) > 0) {
        $statusFilter = 'In Progress';
    } else {
        $statusFilter = 'Resolved';
    }
}
$q = trim((string) ($_GET['q'] ?? ''));
$scope = trim((string) ($_GET['scope'] ?? 'all'));
if (!in_array($scope, ['all', 'request', 'tenant', 'property'], true)) {
    $scope = 'all';
}
$sort = trim((string) ($_GET['sort'] ?? 'recent'));
if (!in_array($sort, ['recent', 'unread', 'oldest'], true)) {
    $sort = 'recent';
}

$where = [];
$types = '';
$params = [];
if ($statusFilter === 'unread') {
    $where[] = "(r.admin_seen = 0 OR EXISTS (
        SELECT 1 FROM maintenance_messages m
        WHERE m.request_id = r.id AND m.sender = 'tenant' AND m.is_read = 0
    ))";
} elseif (in_array($statusFilter, $statuses, true)) {
    $where[] = 'r.status = ?';
    $types .= 's';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $like = '%' . $q . '%';
    if ($scope === 'request') {
        $where[] = '(r.title LIKE ? OR r.description LIKE ?)';
        $types .= 'ss';
        array_push($params, $like, $like);
    } elseif ($scope === 'tenant') {
        $where[] = "CONCAT(u.first_name, ' ', u.surname) LIKE ?";
        $types .= 's';
        $params[] = $like;
    } elseif ($scope === 'property') {
        $where[] = '(p.property_name LIKE ? OR p.unit_name LIKE ?)';
        $types .= 'ss';
        array_push($params, $like, $like);
    } else {
        $where[] = "(r.title LIKE ? OR r.description LIKE ? OR CONCAT(u.first_name, ' ', u.surname) LIKE ? OR p.property_name LIKE ? OR p.unit_name LIKE ?)";
        $types .= 'sssss';
        array_push($params, $like, $like, $like, $like, $like);
    }
}

$from = "FROM maintenance_requests r
         JOIN properties p ON r.property_id = p.id
         JOIN users u ON r.tenant_id = u.id_number "
    . ($where ? 'WHERE ' . implode(' AND ', $where) : '');

$orderMap = [
    'unread' => 'r.admin_seen ASC, last_activity DESC, r.id DESC',
    'oldest' => 'r.created_at ASC, r.id ASC',
];

$orderBy = $orderMap[$sort] ?? 'last_activity DESC, r.id DESC';
$total = (int) db_value("SELECT COUNT(*) $from", $types, $params);
$pg = paginate($total, 15);
$requests = db_all(
    "SELECT r.*, p.property_name, p.unit_name,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            (SELECT COUNT(*) FROM maintenance_messages m WHERE m.request_id = r.id AND m.sender <> 'system') AS msg_count,
            COALESCE((SELECT MAX(m.created_at) FROM maintenance_messages m WHERE m.request_id = r.id), r.created_at) AS last_activity
     $from
     ORDER BY $orderBy
     LIMIT ? OFFSET ?",
    $types . 'ii',
    array_merge($params, [$pg['per'], $pg['offset']])
);

$threads = maint_threads(array_column($requests, 'id'));
$rawOpen = $_GET['open'] ?? ($_GET['highlight'] ?? '');
$requestedOpen = ($rawOpen === 'oldest_unseen')
    ? (int) db_value("SELECT id FROM maintenance_requests WHERE admin_seen = 0 ORDER BY created_at ASC, id ASC LIMIT 1")
    : (int) $rawOpen;
$activeId = 0;
if ($requests) {
    $ids = array_map(fn($r) => (int) $r['id'], $requests);
    if (in_array($requestedOpen, $ids, true)) {
        $activeId = $requestedOpen;
    }
}

$pills = [
    'unread' => ['Unread', 'u'],
    'Open' => ['Open', 'o'],
    'In Progress' => ['In Progress', 'p'],
    'Resolved' => ['Resolved', 'd'],
];

$baseQuery = array_filter([
    'q' => $q,
    'scope' => $scope !== 'all' ? $scope : '',
    'sort' => $sort !== 'recent' ? $sort : '',
], fn($v) => $v !== '');

$actionParams = $_GET;
unset($actionParams['open']);
$actionSuffix = $actionParams ? '?' . http_build_query($actionParams) : '';

function maint_initials($name)
{
    $parts = preg_split('/\s+/', trim((string) $name));
    $a = mb_strtoupper(mb_substr($parts[0] ?? 'T', 0, 1));
    $b = mb_strtoupper(mb_substr($parts[1] ?? '', 0, 1));
    return $a . $b;
}

function maint_rel_time($datetime)
{
    $ts = strtotime((string) $datetime);
    if (!$ts) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . 'm ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . 'h ago';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . 'd ago';
    }
    return date('d M Y', $ts);
}

page_header('Maintenance', '', [
    'subtitle' => 'Dispatch queue & live tenant repair threads.',
]);
?>

<div class="container-fluid px-0">
    <div class="maint-shell">
        <div class="maint-command-bar">
            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 ms-auto">
                <form method="GET" action="maintenance.php" id="maintSearchForm" class="m-0">
                    <?php if ($statusFilter !== 'all'): ?>
                        <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
                    <?php endif; ?>
                    <div class="smart-search-group smart-search-compact">
                        <i class="fas fa-search smart-search-icon"></i>
                        <input type="text" name="q" id="maintSearchInput" class="smart-search-input"
                            placeholder="Search title, tenant, property..." autocomplete="off" value="<?= h($q) ?>">
                        <kbd class="smart-search-kbd<?= $q !== '' ? ' d-none' : '' ?>" id="maintSearchKbd"
                            title="Press / to search">/</kbd>
                        <button type="button" class="smart-search-clear<?= $q === '' ? ' d-none' : '' ?>"
                            id="maintSearchClear" title="Clear search" aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </form>

                <div class="report-seg-tabs seg-glide-tabs" role="tablist" aria-label="Status filter">
                    <span class="seg-glide" aria-hidden="true"></span>
                    <?php
                    $pillIcons = [
                        'unread' => 'fa-envelope',
                        'Open' => 'fa-circle-exclamation',
                        'In Progress' => 'fa-wrench',
                        'Resolved' => 'fa-list',
                    ];
                    foreach ($pills as $key => [$label, $k]):
                        $chipQuery = array_merge($baseQuery, ['status' => $key]);
                        $chipHref = 'maintenance.php?' . http_build_query($chipQuery);
                        ?>
                        <a href="<?= h($chipHref) ?>" class="report-seg-btn<?= $statusFilter === $key ? ' active' : '' ?>">
                            <i class="fas <?= h($pillIcons[$key] ?? 'fa-circle') ?>"></i><span><?= h($label) ?></span>
                            <span class="maint-seg-count"><?= (int) ($counts[$k] ?? 0) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div id="maintResultsBody">
            <?php if ($q !== ''):
                $scopeLabels = ['all' => 'All', 'request' => 'Request', 'tenant' => 'Tenant', 'property' => 'Property'];
                $noSearchQuery = array_filter(['status' => $statusFilter, 'sort' => $sort !== 'recent' ? $sort : ''], fn($v) => $v !== '');
                $noSearchHref = 'maintenance.php' . ($noSearchQuery ? '?' . http_build_query($noSearchQuery) : '');
                ?>
                <div class="active-filter-bar">
                    <span class="text-muted fw-semibold">Active:</span>
                    <span class="active-pill">
                        <?= h($scopeLabels[$scope]) ?>: "<?= h($q) ?>"
                        <a href="<?= h($noSearchHref) ?>" class="text-decoration-none text-reset fw-bold"
                            aria-label="Remove search">&times;</a>
                    </span>
                    <a href="maintenance.php?status=<?= h($statusFilter) ?>"
                        class="btn btn-link btn-sm text-decoration-none p-0 ms-auto">Clear search</a>
                </div>
            <?php endif; ?>

            <?php if (empty($requests)): ?>
                <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:64px;height:64px;">
                        <i class="fas fa-wrench text-primary fa-lg"></i>
                    </div>
                    <h6 class="fw-bold mb-1">
                        <?= $q !== '' ? 'No Matching Requests' : ($statusFilter === 'unread' ? 'All Caught Up' : 'No ' . h($statusFilter) . ' Requests') ?>
                    </h6>
                    <p class="text-muted small mb-3">
                        <?= $q !== '' ? 'No maintenance requests match your current search.' : ($statusFilter === 'unread' ? 'You have no unread maintenance messages.' : 'No maintenance requests in this status.') ?>
                    </p>
                    <?php if ($q !== ''): ?>
                        <a href="maintenance.php?status=<?= h($statusFilter) ?>" class="btn btn-sm btn-outline-secondary">Clear
                            Search</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="maint-workspace" id="maintWorkspace">
                    <aside class="maint-queue" aria-label="Maintenance queue">
                        <div class="maint-queue-head">
                            <span>Queue</span>
                            <span class="text-muted"><?= $total ?> total</span>
                        </div>
                        <div class="maint-queue-list">
                            <?php foreach ($requests as $r):
                                $id = (int) $r['id'];
                                $unread = maint_has_unread($r, $threads[$id] ?? [], 'admin');
                                $isActive = ($id === $activeId);
                                $statusSlug = strtolower(str_replace(' ', '-', $r['status']));
                                ?>
                                <button type="button"
                                    class="maint-queue-item status-<?= h($statusSlug) ?><?= $isActive ? ' is-active' : '' ?><?= $unread ? ' is-unread' : '' ?>"
                                    data-ticket-id="<?= $id ?>" data-unread="<?= $unread ? '1' : '0' ?>">
                                    <div class="maint-queue-top">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <span class="mini-avatar"><?= h(maint_initials($r['tenant_name'])) ?></span>
                                            <div class="min-w-0">
                                                <div class="maint-queue-tenant text-truncate"><?= h($r['tenant_name']) ?></div>
                                                <div class="maint-queue-unit text-truncate">
                                                    <?= h($r['property_name'] . ' · ' . $r['unit_name']) ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="maint-queue-meta">
                                            <span class="maint-queue-time"><?= h(maint_rel_time($r['last_activity'])) ?></span>
                                            <?php if ($unread): ?>
                                                <span class="maint-unread-dot" title="Unread update"></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between gap-2">
                                        <div class="maint-queue-title text-truncate"><?= h($r['title']) ?></div>
                                        <?php if ($unread): ?>
                                            <span class="badge bg-primary maint-new-badge" style="font-size:0.6rem;">NEW</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="maint-queue-preview text-truncate"><?= h($r['description']) ?></div>
                                    <div class="maint-queue-foot">
                                        <?= status_badge($r['status']) ?>
                                        <span class="maint-msg-count">
                                            <i class="far fa-comment-dots me-1"></i><?= (int) $r['msg_count'] ?>
                                        </span>
                                    </div>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($pg['pages'] > 1): ?>
                            <div class="maint-queue-pager"><?= pagination_html($pg) ?></div>
                        <?php endif; ?>
                    </aside>

                    <section class="maint-detail" aria-label="Ticket details">
                        <div class="maint-empty-state<?= $activeId === 0 ? '' : ' d-none' ?>" id="maintEmptyState">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                style="width:56px;height:56px;">
                                <i class="far fa-comments text-primary fa-lg"></i>
                            </div>
                            <h6 class="fw-bold mb-1">Select a maintenance request</h6>
                            <p class="text-muted small mb-0">Click any request on the left to view the conversation and
                                update
                                its status.</p>
                        </div>
                        <?php foreach ($requests as $r):
                            $id = (int) $r['id'];
                            $isActive = ($id === $activeId);
                            $unread = maint_has_unread($r, $threads[$id] ?? [], 'admin');
                            ?>
                            <div class="maint-detail-pane<?= $isActive ? ' is-active' : ' d-none' ?>" id="maintPane<?= $id ?>"
                                data-pane-id="<?= $id ?>" data-unread="<?= $unread ? '1' : '0' ?>">
                                <div class="maint-detail-header">
                                    <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
                                        <div class="min-w-0">
                                            <button type="button" class="btn btn-sm btn-light d-lg-none mb-2 maint-back-btn">
                                                <i class="fas fa-arrow-left me-1"></i>Back to queue
                                            </button>
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <h5 class="fw-bold mb-0"><?= h($r['title']) ?></h5>
                                                <span class="text-muted small">#<?= $id ?></span>
                                                <?= status_badge($r['status']) ?>
                                            </div>
                                            <div class="maint-detail-sub mt-1">
                                                <span><i class="far fa-user me-1"></i><?= h($r['tenant_name']) ?></span>
                                                <span><i
                                                        class="far fa-building me-1"></i><?= h($r['property_name'] . ' · ' . $r['unit_name']) ?></span>
                                                <span><i class="far fa-clock me-1"></i>Opened
                                                    <?= date('d M Y, H:i', strtotime($r['created_at'])) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="maint-detail-body">
                                    <?= maint_thread_html($r, $threads[$id] ?? [], 'admin') ?>
                                </div>

                                <div class="maint-composer">
                                    <form method="POST" action="maintenance.php<?= h($actionSuffix) ?>"
                                        class="maint-reply-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="request_id" value="<?= $id ?>">
                                        <div class="d-flex gap-2 align-items-stretch">
                                            <div class="flex-grow-1 d-flex">
                                                <textarea name="message" class="form-control maint-reply-textarea" rows="2"
                                                    maxlength="2000"
                                                    placeholder="Write a reply to <?= h($r['tenant_name']) ?>... (Ctrl+Enter to send)"></textarea>
                                            </div>
                                            <div class="d-flex flex-column gap-2 maint-composer-actions">
                                                <select name="status" class="form-select maint-status-select"
                                                    aria-label="Update status">
                                                    <?php foreach ($statuses as $s): ?>
                                                        <option value="<?= h($s) ?>" <?= selected($r['status'], $s) ?>><?= h($s) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" name="reply" class="btn btn-primary maint-send-btn w-100">
                                                    <i class="fas fa-paper-plane me-1"></i>Send
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </section>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$maintJs = "var CSRF = " . json_encode(csrf_token()) . ";\n" . <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    var resultsBody = document.getElementById('maintResultsBody');
    var segTabs = document.querySelector('.maint-command-bar .report-seg-tabs');
    var mForm = document.getElementById('maintSearchForm');
    var mInput = document.getElementById('maintSearchInput');
    var mClear = document.getElementById('maintSearchClear');
    var mKbd = document.getElementById('maintSearchKbd');
    var activeAbort = null;

    function markTicketRead(id) {
        var pane = document.getElementById('maintPane' + id);
        var btn = document.querySelector('.maint-queue-item[data-ticket-id="' + id + '"]');
        if (pane && pane.dataset.unread === '1') {
            var f = new FormData();
            f.append('csrf_token', CSRF);
            f.append('mark_read', id);
            fetch(location.href, {method: 'POST', body: f});
            pane.dataset.unread = '0';
        }
        if (btn) {
            btn.dataset.unread = '0';
            btn.classList.remove('is-unread');
            var dot = btn.querySelector('.maint-unread-dot');
            if (dot) dot.remove();
            var badge = btn.querySelector('.maint-new-badge');
            if (badge) badge.remove();
        }
    }

    function scrollThreadBottom(pane) {
        if (!pane) return;
        var body = pane.querySelector('.maint-detail-body');
        if (body) body.scrollTop = body.scrollHeight;
    }

    function bindMaintWorkspace() {
        var workspace = document.getElementById('maintWorkspace');
        var queueItems = document.querySelectorAll('.maint-queue-item');
        var panes = document.querySelectorAll('.maint-detail-pane');

        function selectTicket(id) {
            var emptyState = document.getElementById('maintEmptyState');
            if (emptyState) emptyState.classList.add('d-none');
            queueItems.forEach(function (item) {
                item.classList.toggle('is-active', item.dataset.ticketId === String(id));
            });
            panes.forEach(function (pane) {
                var active = pane.dataset.paneId === String(id);
                pane.classList.toggle('is-active', active);
                pane.classList.toggle('d-none', !active);
                if (active) {
                    scrollThreadBottom(pane);
                }
            });
            if (workspace) {
                workspace.classList.add('mobile-detail-open');
            }
            markTicketRead(id);
        }

        queueItems.forEach(function (btn) {
            btn.addEventListener('click', function () {
                selectTicket(btn.dataset.ticketId);
            });
        });

        document.querySelectorAll('.maint-back-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (workspace) workspace.classList.remove('mobile-detail-open');
            });
        });

        var initialPane = document.querySelector('.maint-detail-pane.is-active');
        if (initialPane) {
            scrollThreadBottom(initialPane);
            if (initialPane.dataset.unread === '1') {
                markTicketRead(initialPane.dataset.paneId);
            }
        }

        document.querySelectorAll('.maint-quick-chip').forEach(function (chip) {
            chip.addEventListener('click', function () {
                var composer = chip.closest('.maint-composer');
                var textarea = composer ? composer.querySelector('.maint-reply-textarea') : null;
                if (!textarea) return;
                textarea.value = chip.dataset.snippet || '';
                textarea.focus();
            });
        });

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
    }

    function syncMaintIndicators() {
        if (!mInput) return;
        var hasVal = mInput.value.trim() !== '';
        if (mClear) mClear.classList.toggle('d-none', !hasVal);
        if (mKbd) mKbd.classList.toggle('d-none', hasVal || document.activeElement === mInput);
    }

    function syncFormStatus(status) {
        if (!mForm) return;
        var statusInput = mForm.querySelector('input[name="status"]');
        if (!status || status === 'all') {
            if (statusInput) statusInput.remove();
        } else {
            if (!statusInput) {
                statusInput = document.createElement('input');
                statusInput.type = 'hidden';
                statusInput.name = 'status';
                mForm.prepend(statusInput);
            }
            statusInput.value = status;
        }
    }

    function syncStatusTabs(status, doc) {
        if (!segTabs) return;
        var currentBtns = segTabs.querySelectorAll('a.report-seg-btn');
        var nextBtns = doc ? doc.querySelectorAll('.maint-command-bar .report-seg-tabs a.report-seg-btn') : null;
        var activeBtn = null;

        currentBtns.forEach(function (btn, idx) {
            var btnStatus = new URL(btn.href, location.origin).searchParams.get('status') || 'all';
            var isMatch = btnStatus === status;
            btn.classList.toggle('active', isMatch);
            if (isMatch) activeBtn = btn;

            if (nextBtns && nextBtns[idx]) {
                btn.href = nextBtns[idx].getAttribute('href') || btn.href;
                var curCount = btn.querySelector('.maint-seg-count');
                var newCount = nextBtns[idx].querySelector('.maint-seg-count');
                if (curCount && newCount) curCount.textContent = newCount.textContent;
            }
        });

        if (activeBtn && typeof moveSegGlide === 'function') {
            moveSegGlide(segTabs, activeBtn, false);
        }
    }

    function loadMaintUrl(urlStr, pushHistory) {
        if (!resultsBody) return;
        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        var urlObj = new URL(urlStr, location.origin);
        var nextStatus = urlObj.searchParams.get('status') || 'all';
        var nextQ = urlObj.searchParams.get('q') || '';

        syncFormStatus(nextStatus);
        if (mInput && mInput.value !== nextQ) {
            mInput.value = nextQ;
        }
        syncMaintIndicators();
        syncStatusTabs(nextStatus, null);

        resultsBody.style.opacity = '0.55';
        fetch(urlObj.toString(), {signal: activeAbort.signal, headers: {'X-Requested-With': 'fetch'}})
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextBody = doc.getElementById('maintResultsBody');
                if (!nextBody) {
                    location.href = urlObj.toString();
                    return;
                }
                resultsBody.innerHTML = nextBody.innerHTML;
                resultsBody.style.opacity = '';
                syncStatusTabs(nextStatus, doc);
                bindMaintWorkspace();
                if (pushHistory) {
                    history.pushState({maintUrl: urlObj.toString()}, '', urlObj.toString());
                }
            })
            .catch(function (err) {
                if (err.name !== 'AbortError') {
                    resultsBody.style.opacity = '';
                    location.href = urlObj.toString();
                }
            });
    }

    if (segTabs) {
        segTabs.addEventListener('click', function (e) {
            var btn = e.target.closest('a.report-seg-btn');
            if (!btn) return;
            e.preventDefault();
            var urlObj = new URL(btn.href, location.origin);
            if (mInput) {
                var qVal = mInput.value.trim();
                if (qVal !== '') urlObj.searchParams.set('q', qVal);
                else urlObj.searchParams.delete('q');
            }
            loadMaintUrl(urlObj.toString(), true);
        });
    }

    if (resultsBody) {
        resultsBody.addEventListener('click', function (e) {
            var link = e.target.closest('.active-filter-bar a, a[href*="maintenance.php"]');
            if (!link || link.target === '_blank') return;
            e.preventDefault();
            loadMaintUrl(link.href, true);
        });
    }

    window.addEventListener('popstate', function () {
        loadMaintUrl(location.href, false);
    });

    bindMaintWorkspace();

    if (mForm && mInput) {
        var mTimer;

        function submitSearchAjax(pushHistory) {
            var urlObj = new URL(mForm.getAttribute('action') || 'maintenance.php', location.href);
            var fd = new FormData(mForm);
            fd.forEach(function (val, key) {
                var str = String(val).trim();
                if (str !== '') urlObj.searchParams.set(key, str);
            });
            loadMaintUrl(urlObj.toString(), pushHistory);
        }

        mForm.addEventListener('submit', function (e) {
            e.preventDefault();
            clearTimeout(mTimer);
            submitSearchAjax(true);
        });

        mInput.addEventListener('focus', syncMaintIndicators);
        mInput.addEventListener('blur', syncMaintIndicators);
        mInput.addEventListener('input', function () {
            syncMaintIndicators();
            clearTimeout(mTimer);
            mTimer = setTimeout(function () {
                submitSearchAjax(false);
            }, 350);
        });

        if (mClear) {
            mClear.addEventListener('click', function () {
                mInput.value = '';
                clearTimeout(mTimer);
                submitSearchAjax(true);
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
            var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || document.querySelector('.modal.show')) return;
            e.preventDefault();
            mInput.focus();
        });
    }
});
JS;
page_footer($maintJs);
