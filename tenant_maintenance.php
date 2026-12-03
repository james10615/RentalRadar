<?php
require_once 'helpers.php';
require_login();

if (current_role() !== 'tenant') {
    redirect('admin_dashboard.php');
}

$me = current_user_id();

$prop = db_one(
    "SELECT p.id, p.property_name, p.unit_name 
     FROM properties p 
     JOIN leases l ON l.property_id = p.id AND l.status = 'Active' 
     WHERE p.tenant_id = ?",
    's',
    [$me]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_request'])) {
    csrf_verify();
    $title = strtoupper(clean($_POST['title'] ?? ''));
    $desc = ucfirst(clean($_POST['description'] ?? ''));
    $priority = $_POST['priority'] ?? 'Medium';
    if (!in_array($priority, ['Low', 'Medium', 'High'], true)) {
        $priority = 'Medium';
    }

    if ($prop) {
        if ($title === '') {
            flash('danger', 'Please provide a title for the request.');
        } else {
            try {
                db_exec(
                    "INSERT INTO maintenance_requests (property_id, tenant_id, title, description, priority, status, tenant_seen) 
                     VALUES (?, ?, ?, ?, ?, 'Open', 1)",
                    'issss',
                    [$prop['id'], $me, $title, $desc, $priority]
                );
                log_activity('maintenance_requested', "Tenant $me requested: $title");
                flash('success', 'Repair request submitted successfully.');
            } catch (Throwable $e) {
                flash_exception($e);
            }
        }
    } else {
        flash('danger', 'You must have an active lease to request repairs.');
    }
    redirect('tenant_maintenance.php');
}

page_header('Maintenance Requests');

try {
    $requests = db_all(
        "SELECT r.*, p.property_name, p.unit_name 
         FROM maintenance_requests r 
         JOIN properties p ON r.property_id = p.id 
         WHERE r.tenant_id = ? 
         ORDER BY r.created_at DESC",
        's',
        [$me]
    );
} catch (Throwable $e) {
    $requests = [];
}
?>


<div class="container-fluid px-0">
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card detail-card">
                <div class="card-header">
                    <i class="fas fa-tools me-2 text-primary"></i>Report an Issue
                </div>
                <div class="card-body">
                    <?php if (!$prop) { ?>
                        <div class="alert alert-warning small">
                            You currently have no active lease. Please contact management to rent a property before
                            requesting repairs.
                        </div>
                    <?php } else { ?>
                        <p class="small text-muted mb-4">Reporting for:
                            <strong><?php echo h($prop['property_name'] . ' - ' . $prop['unit_name']); ?></strong>
                        </p>
                        <form method="POST" action="tenant_maintenance.php">
                            <?php echo csrf_field(); ?>
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Issue Title</label>
                                <input type="text" name="title" class="form-control" placeholder="e.g. Leaking pipe"
                                    required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Description</label>
                                <textarea name="description" class="form-control" rows="4"
                                    placeholder="Describe the problem in detail..."></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Priority Level</label>
                                <select name="priority" class="form-select" style="border-radius: 10px; padding: 12px;">
                                    <option value="Low">Low - Minor issue</option>
                                    <option value="Medium" selected>Medium - Needs attention</option>
                                    <option value="High">High - Urgent/Emergency</option>
                                </select>
                            </div>
                            <button type="submit" name="submit_request"
                                class="btn btn-primary w-100 rounded-pill py-2 fw-bold">Submit Request</button>
                        </form>
                    <?php } ?>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card detail-card">
                <div class="card-header">
                    <i class="fas fa-history me-2 text-primary"></i>My Request History
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Date</th>
                                    <th>Issue</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th class="text-end pe-4">Admin Note</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($requests)) { ?>
                                    <tr>
                                        <td colspan="5" class="p-0 border-0">
                                            <div
                                                class="d-flex flex-column align-items-center justify-content-center text-center py-5">
                                                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                                                    style="width:64px;height:64px;">
                                                    <i class="fas fa-tools text-primary fa-lg"></i>
                                                </div>
                                                <h6 class="fw-bold mb-1">No Requests Yet</h6>
                                                <p class="text-muted small mb-0">Repair requests you submit will appear
                                                    here.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php } else {
                                    foreach ($requests as $r) {
                                        $isUnread = (isset($r['tenant_seen']) && $r['tenant_seen'] == 0);
                                        ?>
                                        <tr class="<?php echo $isUnread ? 'row-unread' : ''; ?>">
                                            <td class="ps-4">
                                                <?php echo fmt_date($r['created_at']); ?>
                                                <?php if ($isUnread) { ?>
                                                    <span class="badge bg-primary ms-1" style="font-size: 0.6rem;">NEW</span>
                                                <?php } ?>
                                            </td>
                                            <td>
                                                <div class="fw-bold"><?php echo h($r['title']); ?></div>
                                                <div class="small text-muted"><?php echo h($r['description']); ?></div>
                                            </td>
                                            <td>
                                                <span
                                                    class="badge <?php echo $r['priority'] === 'High' ? 'bg-danger' : ($r['priority'] === 'Medium' ? 'bg-warning text-dark' : 'bg-info'); ?>">
                                                    <?php echo h($r['priority']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo status_badge($r['status']); ?></td>
                                            <?php
                                            $noteDisplay = $r['admin_notes'] ?: '—';
                                            $noteDisplay = preg_replace(
                                                '/Tenant moved out on (.+?) - request closed automatically\./',
                                                'This request was closed automatically because your tenancy ended on $1.',
                                                $noteDisplay
                                            );
                                            ?>
                                            <td class="text-end pe-4 small italic">
                                                <?php echo h($noteDisplay); ?>
                                            </td>
                                        </tr>
                                    <?php }
                                } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
db_exec("UPDATE maintenance_requests SET tenant_seen = 1 WHERE tenant_id = ?", 's', [$me]);
db_exec("UPDATE tenant_notifications SET is_read = 1 WHERE tenant_id = ? AND type = 'maintenance_update'", 's', [$me]);
page_footer();
?>