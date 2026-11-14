<?php
require_once 'helpers.php';
require_admin();

$search = trim((string) ($_GET['search'] ?? ''));
$filter_action = trim((string) ($_GET['action'] ?? ''));

$rangeOptions = [
    'today' => ['label' => 'Today', 'sql' => "DATE(al.created_at) = CURRENT_DATE()"],
    '7days' => ['label' => 'Last 7 Days', 'sql' => "al.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"],
    '30days' => ['label' => 'Last 30 Days', 'sql' => "al.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"],
    'all' => ['label' => 'All Time', 'sql' => "1=1"],
];
$range = $_GET['range'] ?? '7days';
if (!array_key_exists($range, $rangeOptions)) {
    $range = '7days';
}

$where = [$rangeOptions[$range]['sql']];
$params = [];
$types = "";

if ($search !== '') {
    $where[] = "(al.details LIKE ? OR u.first_name LIKE ? OR u.surname LIKE ?)";
    $term = "%$search%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $types .= "sss";
}

if ($filter_action !== '') {
    $where[] = "al.action = ?";
    $params[] = $filter_action;
    $types .= "s";
}

$where_clause = implode(" AND ", $where);

$total_count = (int) db_value(
    "SELECT COUNT(*) FROM activity_log al LEFT JOIN users u ON al.user_id = u.id_number WHERE $where_clause",
    $types,
    $params
);

$pg = paginate($total_count);

$logs = db_all(
    "SELECT al.id, al.created_at, al.action, al.details, al.ip, 
            CONCAT(u.first_name, ' ', u.surname) AS admin_name
     FROM activity_log al
     LEFT JOIN users u ON al.user_id = u.id_number
     WHERE $where_clause
     ORDER BY al.id DESC
     LIMIT ? OFFSET ?",
    $types . "ii",
    array_merge($params, [$pg['per'], $pg['offset']])
);

$unique_actions = db_all("SELECT DISTINCT action FROM activity_log ORDER BY action ASC");

$stats_total = $total_count;
$stats_today = (int) db_value("SELECT COUNT(*) FROM activity_log WHERE DATE(created_at) = CURRENT_DATE()");
$stats_admins = (int) db_value("SELECT COUNT(DISTINCT user_id) FROM activity_log");

page_header('System Activity Log');
?>


<div class="container-fluid px-0">

    <!-- Quick Stats Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card log-kpi p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-primary text-white"><i class="fas fa-list"></i></div>
                    <div class="text-muted small fw-medium">Total Audit Entries</div>
                    <div class="fs-4 fw-bold"><?php echo number_format($stats_total); ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card log-kpi p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-success text-white"><i class="fas fa-calendar-day"></i></div>
                    <div class="text-muted small fw-medium">Actions Today</div>
                    <div class="fs-4 fw-bold"><?php echo number_format($stats_today); ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card log-kpi p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-info text-white"><i class="fas fa-user-shield"></i></div>
                    <div class="text-muted small fw-medium">Unique Admins</div>
                    <div class="fs-4 fw-bold"><?php echo number_format($stats_admins); ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="filter-card mb-4">
        <form method="GET" action="activity_log.php" class="row g-3 align-items-end">
                        <div class="col-md-4">
                <label class="form-label small fw-bold">Search Details or Admin</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control border-start-0" style="padding: 7px 12px;"
                        placeholder="Search keyword..." value="<?php echo h($search); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Filter by Action</label>
                <select name="action" class="form-select" style="padding: 7px 12px;">
                    <option value="">All System Actions</option>
                    <?php foreach ($unique_actions as $ua): ?>
                        <option value="<?php echo h($ua['action']); ?>" <?php echo selected($filter_action, $ua['action']); ?>>
                            <?php echo h(ucfirst(str_replace('_', ' ', $ua['action']))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Time Range</label>
                <select name="range" class="form-select" style="padding: 7px 12px;">
                    <?php foreach ($rangeOptions as $key => $opt): ?>
                        <option value="<?php echo h($key); ?>" <?php echo selected($range, $key); ?>><?php echo h($opt['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <a href="activity_log.php" class="btn btn-outline-secondary w-100">Reset</a>
            </div>
        </form>
    </div>

    <div class="card table-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-history me-2 text-primary"></i>Activity Timeline</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Administrator</th>
                        <th>Action</th>
                        <th>Details</th>
                        <th class="text-end">IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fas fa-folder-open fa-2x mb-3 d-block"></i>
                                No activity logs found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log):
                            $action = $log['action'];
                            $badgeClass = 'action-generic';
                            if (strpos($action, 'login') !== false)
                                $badgeClass = 'action-login';
                            elseif (strpos($action, 'delete') !== false || strpos($action, 'remove') !== false)
                                $badgeClass = 'action-delete';
                            elseif (strpos($action, 'update') !== false || strpos($action, 'reset') !== false)
                                $badgeClass = 'action-update';
                            ?>
                            <tr>
                                <td class="text-nowrap">
                                    <div class="fw-semibold"><?php echo fmt_date($log['created_at']); ?></div>
                                    <div class="small text-muted"><?php echo date('H:i:s', strtotime($log['created_at'])); ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="avatar-sm me-2 bg-light rounded-circle d-flex align-items-center justify-content-center"
                                            style="width:30px; height:30px; font-size:0.7rem; font-weight:bold;">
                                            <?php echo strtoupper(substr($log['admin_name'] ?? 'S', 0, 1)); ?>
                                        </div>
                                        <span class="fw-medium"><?php echo h($log['admin_name'] ?: 'System'); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge-action <?php echo $badgeClass; ?>">
                                        <?php echo h(str_replace('_', ' ', $log['action'])); ?>
                                    </span>
                                </td>
                                <td class="text-muted"><?php echo h($log['details']); ?></td>
                                <td class="text-end">
                                    <span class="text-muted small font-monospace"><?php echo h($log['ip']); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php echo pagination_html($pg); ?>

</div>

<?php page_footer(); ?>