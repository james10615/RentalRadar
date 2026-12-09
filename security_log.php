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
page_header('Login Security', '', [
    'subtitle' => 'Failed sign-in, reset and registration attempts. Window: '
        . LOGIN_LOCK_MINUTES . ' minute(s), limit: '
        . MAX_LOGIN_ATTEMPTS . '/account, ' . (MAX_LOGIN_ATTEMPTS * 2) . '/IP.',
]);
?>

<div class="container-fluid px-0">

    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-12 col-sm-4">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">IPs Currently Locked Out</span>
                    <span class="bento-kpi-icon tone-danger"><i class="fas fa-ban"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo count($lockedIps); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Window: <strong><?php echo LOGIN_LOCK_MINUTES; ?> min</strong></span>
                    <span>Limit: <strong><?php echo MAX_LOGIN_ATTEMPTS * 2; ?>/IP</strong></span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Accounts Currently Locked Out</span>
                    <span class="bento-kpi-icon tone-warning"><i class="fas fa-user-lock"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo count($lockedIds); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Window: <strong><?php echo LOGIN_LOCK_MINUTES; ?> min</strong></span>
                    <span>Limit: <strong><?php echo MAX_LOGIN_ATTEMPTS; ?>/account</strong></span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-4">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Total Logged Attempts</span>
                    <span class="bento-kpi-icon tone-primary"><i class="fas fa-list"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo number_format($total); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>All-time failed sign-in attempts</span>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($lockedIps) || !empty($lockedIds)): ?>
        <div class="bento-panel mb-4 p-0 overflow-hidden">
            <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-triangle-exclamation me-2 text-danger"></i>Currently Locked
                        Out</h6>
                    <span
                        class="badge bg-danger bg-opacity-10 text-danger rounded-pill"><?php echo count($lockedIps) + count($lockedIds); ?>
                        locked</span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Identifier</th>
                            <th>Attempts</th>
                            <th>Last Attempt</th>
                        </tr>
                    </thead>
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

    <div class="bento-panel p-0 overflow-hidden">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i class="fas fa-history me-2 text-primary"></i>Recent Attempts</h6>
                <span
                    class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo number_format($total); ?>
                    logged</span>
            </div>
        </div>

        <?php if (empty($attempts)): ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:56px;height:56px;">
                    <i class="fas fa-shield-halved text-primary"></i>
                </div>
                <h6 class="fw-bold mb-1">No Failed Attempts</h6>
                <p class="text-muted small mb-0">Failed sign-in, reset and registration attempts will appear here.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>IP Address</th>
                            <th>Target</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attempts as $a): ?>
                            <tr>
                                <td class="small text-nowrap tabular-nums">
                                    <?php echo date('d M Y, H:i:s', strtotime($a['attempted_at'])); ?>
                                </td>
                                <td class="font-monospace small"><?php echo h($a['ip']); ?></td>
                                <td><?php echo attempt_label($a['id_number']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pg['pages'] > 1): ?>
                <div class="px-4 py-3 border-top">
                    <?php echo pagination_html($pg); ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
</div>

<?php page_footer(); ?>