<?php
require_once 'helpers.php';
require_admin();

$since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_MINUTES * 60);

// Accounts/IPs currently locked out right now, per the same rule login.php enforces.
$lockedIps = db_all(
    "SELECT ip, COUNT(*) AS attempts, MAX(attempted_at) AS last_attempt
     FROM login_attempts WHERE attempted_at >= ? GROUP BY ip HAVING attempts >= ?",
    'si',
    [$since, MAX_LOGIN_ATTEMPTS * 2]
);
$lockedIds = db_all(
    "SELECT id_number, COUNT(*) AS attempts, MAX(attempted_at) AS last_attempt
     FROM login_attempts
     WHERE attempted_at >= ? AND id_number NOT LIKE 'reset:%' AND id_number NOT LIKE 'register:%'
     GROUP BY id_number HAVING attempts >= ?",
    'si',
    [$since, MAX_LOGIN_ATTEMPTS]
);

$total = (int) db_value("SELECT COUNT(*) FROM login_attempts");
$pg = paginate($total);
$attempts = db_all(
    "SELECT id, ip, id_number, attempted_at FROM login_attempts ORDER BY attempted_at DESC LIMIT ? OFFSET ?",
    'ii',
    [$pg['per'], $pg['offset']]
);

function attempt_label($idNumber)
{
    if (strpos((string) $idNumber, 'reset:') === 0) {
        return 'Password reset: ' . h(substr($idNumber, 6));
    }
    if ($idNumber === 'register:first_admin') {
        return 'First-admin registration';
    }
    return h($idNumber);
}

page_header('');
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Login Security</h4>
            <p class="text-muted small mb-0">Failed sign-in, reset and registration attempts. Window: <?php echo LOGIN_LOCK_MINUTES; ?> minute(s), limit: <?php echo MAX_LOGIN_ATTEMPTS; ?>/account, <?php echo MAX_LOGIN_ATTEMPTS * 2; ?>/IP.</p>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-danger text-white"><i class="fas fa-ban"></i></div>
                    <div class="kpi-label">IPs Currently Locked Out</div>
                    <div class="kpi-value"><?php echo count($lockedIps); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-warning text-dark"><i class="fas fa-user-lock"></i></div>
                    <div class="kpi-label">Accounts Currently Locked Out</div>
                    <div class="kpi-value"><?php echo count($lockedIds); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-primary text-white"><i class="fas fa-list"></i></div>
                    <div class="kpi-label">Total Logged Attempts</div>
                    <div class="kpi-value"><?php echo number_format($total); ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($lockedIps) || !empty($lockedIds)): ?>
        <div class="card table-card mb-4">
            <div class="card-header"><h5 class="mb-0 text-danger"><i class="fas fa-triangle-exclamation me-2"></i>Currently Locked Out</h5></div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Type</th><th>Identifier</th><th>Attempts</th><th>Last Attempt</th></tr></thead>
                    <tbody>
                        <?php foreach ($lockedIps as $l): ?>
                            <tr>
                                <td><span class="badge bg-danger">IP</span></td>
                                <td class="font-monospace"><?php echo h($l['ip']); ?></td>
                                <td><?php echo (int) $l['attempts']; ?></td>
                                <td><?php echo date('d M Y, H:i', strtotime($l['last_attempt'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($lockedIds as $l): ?>
                            <tr>
                                <td><span class="badge bg-warning text-dark">Account</span></td>
                                <td><?php echo h($l['id_number']); ?></td>
                                <td><?php echo (int) $l['attempts']; ?></td>
                                <td><?php echo date('d M Y, H:i', strtotime($l['last_attempt'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <div class="card table-card">
        <div class="card-header"><h5 class="mb-0"><i class="fas fa-history me-2 text-primary"></i>Recent Attempts</h5></div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Time</th><th>IP Address</th><th>Target</th></tr></thead>
                <tbody>
                    <?php if (empty($attempts)): ?>
                        <tr><td colspan="3" class="text-center py-5 text-muted">No failed attempts logged.</td></tr>
                    <?php else: foreach ($attempts as $a): ?>
                        <tr>
                            <td class="small text-nowrap"><?php echo date('d M Y, H:i:s', strtotime($a['attempted_at'])); ?></td>
                            <td class="font-monospace small"><?php echo h($a['ip']); ?></td>
                            <td><?php echo attempt_label($a['id_number']); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php echo pagination_html($pg); ?>
</div>

<?php page_footer(); ?>