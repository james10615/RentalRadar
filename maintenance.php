<?php
require_once 'helpers.php';
require_admin();

$statuses = ['Open', 'In Progress', 'Resolved'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    csrf_verify();
    $id = (int) $_POST['mark_read'];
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
        flash('success', 'Update sent to tenant.');

        $f = $_GET['status'] ?? 'all';
        $show = ($f === 'all' || $f === $status);
    } catch (Throwable $e) {
        flash_exception($e);
    }
    if ($show) {
        $_SESSION['reopen_modal'] = 'thread' . $id;
    }
    redirect($_SERVER['REQUEST_URI']);
}

// --- Filters + list ---
$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, $statuses, true)) {
    $statusFilter = 'all';
}
$q = trim((string) ($_GET['q'] ?? ''));
$scope = trim((string) ($_GET['scope'] ?? 'all'));
if (!in_array($scope, ['all', 'request', 'tenant', 'property'], true)) {
    $scope = 'all';
}

$where = [];
$types = '';
$params = [];
if ($statusFilter !== 'all') {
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

$counts = db_one(
    "SELECT COUNT(*) AS t, SUM(status = 'Open') AS o, SUM(status = 'In Progress') AS p, SUM(status = 'Resolved') AS d
     FROM maintenance_requests"
);
$total = (int) db_value("SELECT COUNT(*) $from", $types, $params);
$pg = paginate($total, 10);

$requests = db_all(
    "SELECT r.*, p.property_name, p.unit_name,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            (SELECT COUNT(*) FROM maintenance_messages m WHERE m.request_id = r.id AND m.sender <> 'system') AS msg_count,
            COALESCE((SELECT MAX(m.created_at) FROM maintenance_messages m WHERE m.request_id = r.id), r.created_at) AS last_activity
     $from
     ORDER BY last_activity DESC, r.id DESC
     LIMIT ? OFFSET ?",
    $types . 'ii',
    array_merge($params, [$pg['per'], $pg['offset']])
);
$threads = maint_threads(array_column($requests, 'id'));

$pills = [
    'all' => ['All', 't'],
    'Open' => ['Open', 'o'],
    'In Progress' => ['In Progress', 'p'],
    'Resolved' => ['Resolved', 'd'],
];

page_header('Maintenance', '', [
    'subtitle' => 'Requests from tenants. Click a row to reply or change its status.',
]);
?>

<div class="container-fluid px-0">

    <div class="card table-card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-wrench me-2 text-primary"></i>Maintenance Requests</h5>
            <span class="badge bg-light text-dark border"><?= $total ?> request(s)</span>
        </div>

        <div class="table-toolbar">
            <form method="GET" action="maintenance.php" id="maintSearchForm" class="m-0">
                <?php if ($statusFilter !== 'all'): ?>
                    <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
                <?php endif; ?>
                <div class="smart-search-group">
                    <select name="scope" id="maintSearchScope" class="smart-search-scope" aria-label="Search field">
                        <option value="all" <?= selected($scope, 'all') ?>>All Fields</option>
                        <option value="request" <?= selected($scope, 'request') ?>>Request</option>
                        <option value="tenant" <?= selected($scope, 'tenant') ?>>Tenant</option>
                        <option value="property" <?= selected($scope, 'property') ?>>Property</option>
                    </select>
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

            <div class="filter-chips">
                <?php
                $baseChipQuery = array_filter([
                    'q' => $q,
                    'scope' => $scope !== 'all' ? $scope : '',
                ], fn($v) => $v !== '');
                foreach ($pills as $key => [$label, $k]):
                    $chipQuery = $key === 'all' ? $baseChipQuery : array_merge($baseChipQuery, ['status' => $key]);
                    $chipHref = 'maintenance.php' . ($chipQuery ? '?' . http_build_query($chipQuery) : '');
                    ?>
                    <a href="<?= h($chipHref) ?>"
                        class="filter-chip text-decoration-none<?= $statusFilter === $key ? ' active' : '' ?>">
                        <?= h($label) ?> <span class="filter-chip-count"><?= (int) ($counts[$k] ?? 0) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($q !== '' || $statusFilter !== 'all'):
            $scopeLabels = ['all' => 'All', 'request' => 'Request', 'tenant' => 'Tenant', 'property' => 'Property'];
            $noSearchHref = 'maintenance.php' . ($statusFilter !== 'all' ? '?status=' . urlencode($statusFilter) : '');
            $noStatusHref = 'maintenance.php' . ($baseChipQuery ? '?' . http_build_query($baseChipQuery) : '');
            ?>
            <div class="active-filter-bar">
                <span class="text-muted fw-semibold">Active:</span>
                <?php if ($q !== ''): ?>
                    <span class="active-pill">
                        <?= h($scopeLabels[$scope]) ?>: "<?= h($q) ?>"
                        <a href="<?= h($noSearchHref) ?>" class="text-decoration-none text-reset fw-bold"
                            aria-label="Remove search">&times;</a>
                    </span>
                <?php endif; ?>
                <?php if ($statusFilter !== 'all'): ?>
                    <span class="active-pill">
                        Status: <?= h($statusFilter) ?>
                        <a href="<?= h($noStatusHref) ?>" class="text-decoration-none text-reset fw-bold"
                            aria-label="Remove status filter">&times;</a>
                    </span>
                <?php endif; ?>
                <a href="maintenance.php" class="btn btn-link btn-sm text-decoration-none p-0 ms-auto">Clear all</a>
            </div>
        <?php endif; ?>

        <div class="card-body p-0">
            <?php if (empty($requests)): ?>
                <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:64px;height:64px;">
                        <i class="fas fa-wrench text-primary fa-lg"></i>
                    </div>
                    <h6 class="fw-bold mb-1">
                        <?= ($q !== '' || $statusFilter !== 'all') ? 'No Matching Requests' : 'No Maintenance Requests' ?>
                    </h6>
                    <p class="text-muted small mb-3">
                        <?= ($q !== '' || $statusFilter !== 'all') ? 'No maintenance requests match your current search or status filter.' : 'Tenant maintenance requests will appear here.' ?>
                    </p>
                    <?php if ($q !== '' || $statusFilter !== 'all'): ?>
                        <a href="maintenance.php" class="btn btn-sm btn-outline-secondary">Reset Filters</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Request</th>
                                <th>Tenant & Unit</th>
                                <th>Status</th>
                                <th>Last activity</th>
                                <th class="text-center">Chat</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $r): ?>
                                <tr class="maint-row" data-bs-toggle="modal" data-bs-target="#thread<?= (int) $r['id'] ?>">
                                    <td>
                                        <div class="fw-semibold">
                                            <?= h($r['title']) ?>
                                            <?php if (!(int) $r['admin_seen']): ?>
                                                <span class="badge bg-primary ms-1" style="font-size:0.6rem;">NEW</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="small text-muted text-truncate" style="max-width:280px;">
                                            <?= h($r['description']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= h($r['tenant_name']) ?></div>
                                        <div class="small text-muted"><?= h($r['property_name'] . ' ' . $r['unit_name']) ?>
                                        </div>
                                    </td>
                                    <td><?= status_badge($r['status']) ?></td>
                                    <td class="small text-muted text-nowrap">
                                        <?= date('d M Y, H:i', strtotime($r['last_activity'])) ?>
                                    </td>
                                    <td class="text-center">
                                        <i class="fas fa-comment-alt text-muted"></i>
                                        <span class="small"><?= (int) $r['msg_count'] ?></span>
                                    </td>
                                    <td class="text-end">
                                        <span data-bs-toggle="tooltip" data-bs-placement="top" title="View & Reply">
                                            <button type="button" class="btn-icon btn-icon-primary" data-bs-toggle="modal"
                                                data-bs-target="#thread<?= (int) $r['id'] ?>" onclick="event.stopPropagation();"
                                                aria-label="View & Reply">
                                                <i class="fas fa-comments"></i>
                                            </button>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($pg['pages'] > 1): ?>
                    <div class="px-3 pt-3"><?= pagination_html($pg) ?></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php foreach ($requests as $r):
    $id = (int) $r['id'];
    $unread = maint_has_unread($r, $threads[$id] ?? [], 'admin'); ?>
    <div class="modal fade" id="thread<?= $id ?>" data-id="<?= $id ?>" data-unread="<?= $unread ? 1 : 0 ?>" tabindex="-1"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold"><?= h($r['title']) ?></h5>
                        <div class="small text-muted">
                            <?= h($r['tenant_name'] . ' · ' . $r['property_name'] . ' ' . $r['unit_name']) ?>
                            <?= status_badge($r['status']) ?>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?= maint_thread_html($r, $threads[$id] ?? [], 'admin') ?>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="request_id" value="<?= $id ?>">
                        <select name="status" class="form-select mb-2">
                            <?php foreach ($statuses as $s): ?>
                                <option value="<?= h($s) ?>" <?= selected($r['status'], $s) ?>><?= h($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <textarea name="message" class="form-control mb-2" rows="2" maxlength="2000"
                            placeholder="Write a reply to the tenant (optional if only changing status)"></textarea>
                        <button type="submit" name="reply" class="btn btn-primary w-100">Send</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php
$maintJs = "var CSRF = " . json_encode(csrf_token()) . ";\n" . <<<'JS'
document.querySelectorAll('.modal').forEach(function (m) {
    m.addEventListener('shown.bs.modal', function () {
        var t = m.querySelector('.maint-msg-thread');
        if (t) { t.scrollTop = t.scrollHeight; }
        if (m.dataset.unread === '1') {
            var f = new FormData();
            f.append('csrf_token', CSRF);
            f.append('mark_read', m.dataset.id);
            fetch(location.href, {method: 'POST', body: f});
            m.dataset.unread = '0';
        }
    });
    m.addEventListener('hidden.bs.modal', function () {
        m.querySelectorAll('.maint-msg-bubble.unread').forEach(function (b) {
            b.classList.remove('unread');
        });
    });
});

document.addEventListener('DOMContentLoaded', function () {
    var mForm = document.getElementById('maintSearchForm');
    var mInput = document.getElementById('maintSearchInput');
    var mScope = document.getElementById('maintSearchScope');
    var mClear = document.getElementById('maintSearchClear');
    var mKbd = document.getElementById('maintSearchKbd');

    if (mForm && mInput) {
        var mTimer;
        var mPlaceholders = {
            all: 'Search title, tenant, property...',
            request: 'Search by title or description...',
            tenant: 'Search by tenant name...',
            property: 'Search by property or unit...'
        };
        if (mScope && mPlaceholders[mScope.value]) {
            mInput.placeholder = mPlaceholders[mScope.value];
        }

        function syncMaintIndicators() {
            var hasVal = mInput.value.trim() !== '';
            if (mClear) mClear.classList.toggle('d-none', !hasVal);
            if (mKbd) mKbd.classList.toggle('d-none', hasVal || document.activeElement === mInput);
        }

        mInput.addEventListener('focus', syncMaintIndicators);
        mInput.addEventListener('blur', syncMaintIndicators);
        mInput.addEventListener('input', function () {
            syncMaintIndicators();
            clearTimeout(mTimer);
            mTimer = setTimeout(function () {
                mForm.submit();
            }, 2000);
        });

        if (mScope) {
            mScope.addEventListener('change', function () {
                mInput.placeholder = mPlaceholders[mScope.value] || mPlaceholders.all;
                if (mInput.value.trim() !== '') {
                    mForm.submit();
                } else {
                    mInput.focus();
                }
            });
        }

        if (mClear) {
            mClear.addEventListener('click', function () {
                mInput.value = '';
                mForm.submit();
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
