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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    csrf_verify();
    $id = (int) $_POST['mark_read'];
    db_exec("UPDATE maintenance_messages m JOIN maintenance_requests r ON r.id = m.request_id SET m.is_read = 1 WHERE m.request_id = ? AND r.tenant_id = ? AND m.sender = 'admin'", 'is', [$id, $me]);
    db_exec("UPDATE maintenance_requests SET tenant_seen = 1 WHERE id = ? AND tenant_id = ?", 'is', [$id, $me]);
    http_response_code(204);
    exit;
}

// --- New request ---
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
        db_insert(
            "INSERT INTO maintenance_requests (property_id, tenant_id, title, description, status, tenant_seen, admin_seen)
             VALUES (?, ?, ?, ?, 'Open', 1, 0)",
            'isss',
            [$prop['id'], $me, $title, $desc]
        );
        log_activity('maintenance_requested', "Tenant $me requested: $title");
        flash('success', 'Repair request submitted.');
    } catch (Throwable $e) {
        flash_exception($e);
    }
    redirect('tenant_maintenance.php');
}

// --- Reply / reopen ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    csrf_verify();
    $id = (int) ($_POST['request_id'] ?? 0);
    $msg = ucfirst(mb_substr(clean($_POST['message'] ?? ''), 0, 2000));

    try {
        $req = db_one("SELECT id, property_id, status FROM maintenance_requests WHERE id = ? AND tenant_id = ?", 'is', [$id, $me]);
        if (!$req) {
            throw new UserError('Request not found.');
        }
        if ($msg === '') {
            throw new UserError('Please enter a message.');
        }
        $reopen = ($req['status'] === 'Resolved');
        if ($reopen && (!$prop || (int) $prop['id'] !== (int) $req['property_id'])) {
            throw new UserError('This request is closed and can no longer be reopened.');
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
    $_SESSION['reopen_modal'] = 'thread' . $id;
    redirect('tenant_maintenance.php' . (isset($_GET['page']) ? '?page=' . (int) $_GET['page'] : ''));
}

// --- List ---
$pg = paginate((int) db_value("SELECT COUNT(*) FROM maintenance_requests WHERE tenant_id = ?", 's', [$me]), 10);
$requests = db_all(
    "SELECT r.*,
            (SELECT COUNT(*) FROM maintenance_messages m WHERE m.request_id = r.id AND m.sender <> 'system') AS msg_count,
            COALESCE((SELECT MAX(m.created_at) FROM maintenance_messages m WHERE m.request_id = r.id), r.created_at) AS last_activity
     FROM maintenance_requests r
     WHERE r.tenant_id = ?
     ORDER BY last_activity DESC, r.id DESC
     LIMIT ? OFFSET ?",
    'sii',
    [$me, $pg['per'], $pg['offset']]
);
$threads = maint_threads(array_column($requests, 'id'));

page_header('Maintenance', '', [
    'subtitle' => $prop
        ? 'Reporting for ' . $prop['property_name'] . ' - ' . $prop['unit_name']
        : 'You need an active lease to request repairs.',
    'actions' => '<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newRequest"'
        . ($prop ? '' : ' disabled') . '><i class="fas fa-plus me-1"></i> New Request</button>',
]);
?>

<div class="container-fluid px-0">

    <div class="card table-card">
        <div class="card-body p-0">
            <?php if (empty($requests)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-tools text-muted fa-2x mb-3 d-block"></i>
                    <h6 class="fw-bold mb-1">No requests yet</h6>
                    <p class="text-muted small mb-0">Repair requests you submit will appear here.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th class="ps-4">Last activity</th>
                                <th>Request</th>
                                <th>Status</th>
                                <th class="text-center pe-4">Chat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $r): ?>
                                <tr class="maint-row" data-bs-toggle="modal" data-bs-target="#thread<?= (int) $r['id'] ?>">
                                    <td class="ps-4 small text-nowrap"><?= date('d M Y, H:i', strtotime($r['last_activity'])) ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">
                                            <?= h($r['title']) ?>
                                            <?php if (!(int) $r['tenant_seen']): ?>
                                                <span class="badge bg-primary ms-1" style="font-size:0.6rem;">NEW</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="small text-muted text-truncate" style="max-width:320px;">
                                            <?= h($r['description']) ?>
                                        </div>
                                    </td>
                                    <td><?= status_badge($r['status']) ?></td>
                                    <td class="text-center pe-4">
                                        <i class="fas fa-comment-alt text-muted"></i>
                                        <span class="small"><?= (int) $r['msg_count'] ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="px-3 pt-3"><?= pagination_html($pg) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="newRequest" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">New Maintenance Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Issue title</label>
                    <input type="text" name="title" class="form-control" maxlength="150" placeholder="e.g. Leaking pipe"
                        required>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-bold">Description</label>
                    <textarea name="description" class="form-control" rows="4" maxlength="2000"
                        placeholder="Describe the problem in detail..." required></textarea>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="submit_request" class="btn btn-primary">Submit Request</button>
            </div>
        </form>
    </div>
</div>

<?php foreach ($requests as $r):
    $id = (int) $r['id'];
    $resolved = ($r['status'] === 'Resolved');
    $unread = maint_has_unread($r, $threads[$id] ?? [], 'tenant');
    $canReopen = $prop && (int) $prop['id'] === (int) $r['property_id'];
    ?>
    <div class="modal fade" id="thread<?= $id ?>" data-id="<?= $id ?>" data-unread="<?= $unread ? 1 : 0 ?>" tabindex="-1"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold"><?= h($r['title']) ?></h5>
                        <div class="small"><?= status_badge($r['status']) ?></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?= maint_thread_html($r, $threads[$id] ?? [], 'tenant') ?>
                    <?php if ($resolved && !$canReopen): ?>
                        <p class="small text-muted mb-0">This request is closed.</p>
                    <?php else: ?>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="request_id" value="<?= $id ?>">
                            <?php if ($resolved): ?>
                                <p class="small text-muted mb-2">Not satisfied with the outcome? Tell us what is still wrong to
                                    reopen this request.</p>
                            <?php endif; ?>
                            <textarea name="message" class="form-control mb-2" rows="2" maxlength="2000"
                                placeholder="<?= $resolved ? 'What is still wrong?' : 'Write a message to the admin...' ?>"
                                required></textarea>
                            <button type="submit" name="send_message"
                                class="btn <?= $resolved ? 'btn-warning' : 'btn-primary' ?> w-100">
                                <?= $resolved ? 'Reopen Request' : 'Send' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php
db_exec("UPDATE tenant_notifications SET is_read = 1 WHERE tenant_id = ? AND type = 'maintenance_update'", 's', [$me]);
page_footer(
    "var CSRF = " . json_encode(csrf_token()) . ";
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
});"
);
