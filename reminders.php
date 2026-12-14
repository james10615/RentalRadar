<?php
require_once 'helpers.php';
require_admin();

function at_endpoint()
{
    return AT_SANDBOX
        ? 'https://api.sandbox.africastalking.com/version1/messaging'
        : 'https://api.africastalking.com/version1/messaging';
}

function send_sms_at($phone, $message)
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'response' => 'cURL extension not available on this server.'];
    }
    $fields = ['username' => AT_USERNAME, 'to' => $phone, 'message' => $message];
    if (AT_SENDER_ID !== '') {
        $fields['from'] = AT_SENDER_ID;
    }
    $ch = curl_init(at_endpoint());
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_HTTPHEADER => ['apiKey: ' . AT_API_KEY, 'Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
    ]);
    $result = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($result === false) {
        return ['ok' => false, 'response' => 'cURL error: ' . $err];
    }
    $data = json_decode($result, true);
    $status = $data['SMSMessageData']['Recipients'][0]['status'] ?? null;
    return ['ok' => ($status === 'Success'), 'response' => substr($result, 0, 250)];
}

function send_sms_bulk_at(array $jobs, int $concurrency = 20): array
{
    if (!function_exists('curl_multi_init')) {
        $results = [];
        foreach ($jobs as $idx => $job) {
            $results[$idx] = send_sms_at($job['phone'], $job['message']);
        }
        return $results;
    }

    $results = [];
    foreach (array_chunk($jobs, max(1, $concurrency), true) as $chunk) {
        $mh = curl_multi_init();
        $handles = [];

        foreach ($chunk as $idx => $job) {
            $fields = ['username' => AT_USERNAME, 'to' => $job['phone'], 'message' => $job['message']];
            if (AT_SENDER_ID !== '') {
                $fields['from'] = AT_SENDER_ID;
            }
            $ch = curl_init(at_endpoint());
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($fields),
                CURLOPT_HTTPHEADER => ['apiKey: ' . AT_API_KEY, 'Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running && $status === CURLM_OK) {
                if (curl_multi_select($mh, 1.0) === -1) {
                    usleep(10000);
                }
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($handles as $idx => $ch) {
            $body = curl_multi_getcontent($ch);
            $err = curl_error($ch);
            if ($err !== '' || $body === false || $body === null) {
                $results[$idx] = ['ok' => false, 'response' => 'cURL error: ' . $err];
            } else {
                $data = json_decode($body, true);
                $statusText = $data['SMSMessageData']['Recipients'][0]['status'] ?? null;
                $results[$idx] = ['ok' => ($statusText === 'Success'), 'response' => substr($body, 0, 250)];
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
    }

    return $results;
}

function send_email_at($email, $subject, $message)
{
    if (!EMAIL_REMINDERS) {
        return ['ok' => false, 'response' => 'Email reminders disabled in config.php (EMAIL_REMINDERS = false).'];
    }
    $sent = @mail($email, $subject, $message, 'From: ' . MAIL_FROM);
    return ['ok' => $sent, 'response' => $sent ? 'Sent via mail()' : 'mail() returned false - check server mail setup.'];
}

function send_reminder_message($tenant, $message)
{
    if (AT_API_KEY !== '' && AT_USERNAME !== '') {
        $phone = normalize_phone($tenant['phone_no']);
        if ($phone) {
            $r = send_sms_at($phone, $message);
            return ['channel' => 'SMS', 'recipient' => $phone, 'ok' => $r['ok'], 'response' => $r['response']];
        }
        return ['channel' => 'SMS', 'recipient' => (string) $tenant['phone_no'], 'ok' => false, 'response' => 'Phone number could not be normalized.'];
    }
    if (!empty($tenant['email']) && EMAIL_REMINDERS) {
        $r = send_email_at($tenant['email'], APP_NAME . ' - Rent Reminder', $message);
        return ['channel' => 'Email', 'recipient' => $tenant['email'], 'ok' => $r['ok'], 'response' => $r['response']];
    }
    return [
        'channel' => 'SMS',
        'recipient' => (string) $tenant['phone_no'],
        'ok' => false,
        'response' => 'No reminder channel configured. Set AT_API_KEY in config.php for SMS, or EMAIL_REMINDERS for email.'
    ];
}

function reminder_message($category, $tenant, $r, $a)
{
    $place = $r['property_name'] . ' - ' . $r['unit_name'];
    if ($category === 'Overdue') {
        return 'Dear ' . $tenant['first_name'] . ', our records show an outstanding balance of '
            . money($a['owed']) . ' on your rental at ' . $place . ' (due since ' . fmt_date($r['rent_due_date']) . '). '
            . 'Kindly settle this as soon as possible. - ' . APP_NAME;
    }
    return 'Dear ' . $tenant['first_name'] . ', this is a reminder that your rent of '
        . money($a['current_rent']) . ' for ' . $place . ' is due on ' . fmt_date($r['rent_due_date']) . '. '
        . 'Kindly ensure timely payment. - ' . APP_NAME;
}

function last_reminder_sent($tenantId, $propertyId, $category)
{
    return db_value(
        "SELECT created_at FROM reminder_log WHERE tenant_id = ? AND property_id = ? AND reminder_type = ? ORDER BY created_at DESC LIMIT 1",
        'sis',
        [$tenantId, $propertyId, $category]
    );
}

function log_reminder($tenantId, $propertyId, $category, $dueDate, $result, $message)
{
    db_insert(
        "INSERT INTO reminder_log (tenant_id, property_id, reminder_type, due_date, channel, recipient, message, status, response)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'sisssssss',
        [$tenantId, $propertyId, $category, $dueDate, $result['channel'], $result['recipient'], $message, $result['ok'] ? 'Sent' : 'Failed', $result['response']]
    );
}

$today = date('Y-m-d');
$rentals = fetch_active_rentals();
$candidates = [];
foreach ($rentals as $r) {
    $a = compute_arrears($r, $today);
    $category = null;
    if ($a['owed'] > 0.004) {
        $category = 'Overdue';
    } else {
        $daysUntil = (int) floor((strtotime($r['rent_due_date']) - strtotime($today)) / 86400);
        if ($daysUntil >= 0 && $daysUntil <= REMINDER_DAYS_BEFORE) {
            $category = 'Due Soon';
        }
    }
    if ($category === null) {
        continue;
    }

    $lastSent = last_reminder_sent($r['tenant_id'], $r['id'], $category);
    $cooldownActive = $lastSent && (strtotime($today) - strtotime($lastSent)) < (REMINDER_COOLDOWN_DAYS * 86400);

    $candidates[] = [
        'r' => $r,
        'a' => $a,
        'category' => $category,
        'last_sent' => $lastSent,
        'cooldown_active' => $cooldownActive,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_bulk'])) {
    csrf_verify();
    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }
    ignore_user_abort(true);

    $sent = 0;
    $skipped = 0;
    $smsEnabled = (AT_API_KEY !== '' && AT_USERNAME !== '');
    $smsJobs = [];
    $smsMeta = [];

    foreach ($candidates as $idx => $c) {
        if ($c['cooldown_active']) {
            $skipped++;
            continue;
        }
        $r = $c['r'];
        $tenant = ['first_name' => $r['first_name'], 'phone_no' => $r['phone_no'], 'email' => $r['email']];
        $message = reminder_message($c['category'], $tenant, $r, $c['a']);

        if ($smsEnabled) {
            $phone = normalize_phone($tenant['phone_no']);
            if ($phone) {
                $smsJobs[$idx] = ['phone' => $phone, 'message' => $message];
                $smsMeta[$idx] = ['c' => $c, 'phone' => $phone, 'message' => $message];
                continue;
            }
            $result = ['channel' => 'SMS', 'recipient' => (string) $tenant['phone_no'], 'ok' => false, 'response' => 'Phone number could not be normalized.'];
        } else {
            $result = send_reminder_message($tenant, $message);
        }

        log_reminder($r['tenant_id'], $r['id'], $c['category'], $r['rent_due_date'], $result, $message);
        if ($result['ok']) {
            $sent++;
        } else {
            $skipped++;
        }
    }

    if ($smsJobs) {
        $bulkResults = send_sms_bulk_at($smsJobs, 20);
        foreach ($bulkResults as $idx => $res) {
            $meta = $smsMeta[$idx];
            $r = $meta['c']['r'];
            $result = ['channel' => 'SMS', 'recipient' => $meta['phone'], 'ok' => $res['ok'], 'response' => $res['response']];
            log_reminder($r['tenant_id'], $r['id'], $meta['c']['category'], $r['rent_due_date'], $result, $meta['message']);
            if ($result['ok']) {
                $sent++;
            } else {
                $skipped++;
            }
        }
    }

    log_activity('reminders_sent', "Bulk run: $sent sent, $skipped skipped/failed");
    flash('success', "Reminder run complete: $sent sent, $skipped skipped or failed.");
    redirect('reminders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_manual'])) {
    csrf_verify();
    $propertyId = (int) ($_POST['property_id'] ?? 0);

    $match = null;
    foreach ($candidates as $c) {
        if ((int) $c['r']['id'] === $propertyId) {
            $match = $c;
            break;
        }
    }

    if (!$match) {
        flash('warning', 'This tenant no longer needs a reminder (balance may already be clear).');
    } else {
        $r = $match['r'];
        $tenant = ['first_name' => $r['first_name'], 'phone_no' => $r['phone_no'], 'email' => $r['email']];
        $message = reminder_message($match['category'], $tenant, $r, $match['a']);
        $result = send_reminder_message($tenant, $message);
        log_reminder($r['tenant_id'], $r['id'], $match['category'], $r['rent_due_date'], $result, $message);
        log_activity('reminder_manual', "Property {$r['id']}, tenant {$r['tenant_id']}, channel {$result['channel']}, ok=" . ($result['ok'] ? '1' : '0'));
        flash($result['ok'] ? 'success' : 'warning', $result['ok'] ? 'Reminder sent.' : 'Reminder not sent: ' . $result['response']);
    }
    redirect('reminders.php');
}

$dueSoonCount = count(array_filter($candidates, fn($c) => $c['category'] === 'Due Soon'));
$overdueCount = count(array_filter($candidates, fn($c) => $c['category'] === 'Overdue'));
$sentToday = (int) db_value("SELECT COUNT(*) FROM reminder_log WHERE DATE(created_at) = CURRENT_DATE() AND status = 'Sent'");
$smsConfigured = (AT_API_KEY !== '' && AT_USERNAME !== '');
$emailConfigured = EMAIL_REMINDERS;

$histTotal = (int) db_value("SELECT COUNT(*) FROM reminder_log");
$pg = paginate($histTotal);
$history = db_all(
    "SELECT rl.*, CONCAT(u.first_name, ' ', u.surname) AS tenant_name, p.property_name, p.unit_name
     FROM reminder_log rl
     LEFT JOIN users u ON rl.tenant_id = u.id_number
     LEFT JOIN properties p ON rl.property_id = p.id
     ORDER BY rl.created_at DESC
     LIMIT ? OFFSET ?",
    'ii',
    [$pg['per'], $pg['offset']]
);

$headerActions = '';
if (count($candidates) > 0) {
    ob_start(); ?>
    <form method="POST" action="reminders.php" class="m-0"
        onsubmit="return confirm('Send reminders to all eligible tenants now?');">
        <?php echo csrf_field(); ?>
        <button type="submit" name="send_bulk" class="btn tax-header-control tax-header-btn-primary no-print">
            <i class="fas fa-paper-plane"></i><span>Send All Eligible</span>
        </button>
    </form>
    <?php
    $headerActions = ob_get_clean();
}

page_header('Rent Reminders', '', [
    'subtitle' => 'Nudge tenants who are due soon or overdue.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">

    <?php if (!$smsConfigured && !$emailConfigured): ?>
        <div class="alert alert-warning rounded-4 shadow-sm border-0 p-3 mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i>
            No reminder channel is configured yet. Set <code>AT_API_KEY</code>/<code>AT_USERNAME</code> in
            <code>config.php</code> to enable SMS, or set <code>EMAIL_REMINDERS</code> to <code>true</code> for email.
            Reminders below will be logged as "Skipped" until one is configured.
        </div>
    <?php endif; ?>

    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Due Soon</span>
                    <span class="bento-kpi-icon tone-warning"><i class="fas fa-bell"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value text-warning tabular-nums"><?php echo $dueSoonCount; ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Within <strong><?php echo REMINDER_DAYS_BEFORE; ?></strong> day(s) of due date</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Overdue</span>
                    <span class="bento-kpi-icon tone-danger"><i class="fas fa-exclamation-circle"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value text-danger tabular-nums"><?php echo $overdueCount; ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Outstanding balances</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Sent Today</span>
                    <span class="bento-kpi-icon tone-success"><i class="fas fa-check-circle"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value text-success tabular-nums"><?php echo $sentToday; ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Successful reminders since midnight</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Channels Ready</span>
                    <span class="bento-kpi-icon tone-primary"><i class="fas fa-sliders-h"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="trend-pill <?php echo $smsConfigured ? 'tone-success' : 'tone-danger'; ?>">
                        SMS <?php echo $smsConfigured ? 'On' : 'Off'; ?>
                    </span>
                    <span class="trend-pill <?php echo $emailConfigured ? 'tone-success' : 'tone-danger'; ?>">
                        Email <?php echo $emailConfigured ? 'On' : 'Off'; ?>
                    </span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Configure in <code>config.php</code></span>
                </div>
            </div>
        </div>
    </div>

    <div class="bento-panel p-0 overflow-hidden mb-4">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i class="fas fa-user-clock me-2 text-primary"></i>Tenants Needing a Reminder
                </h6>
                <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo count($candidates); ?>
                    tenant(s)</span>
            </div>
        </div>

        <?php if (empty($candidates)): ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:56px;height:56px;">
                    <i class="fas fa-check-circle text-primary"></i>
                </div>
                <h6 class="fw-bold mb-1">All Caught Up</h6>
                <p class="text-muted small mb-0">No tenants currently need a reminder.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Property &amp; Tenant</th>
                            <th>Category</th>
                            <th>Due Date</th>
                            <th>Amount</th>
                            <th>Last Reminder</th>
                            <th class="text-end no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($candidates as $c):
                            $r = $c['r'];
                            $a = $c['a']; ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?php echo h($r['property_name'] . ' - ' . $r['unit_name']); ?></div>
                                    <div class="small text-muted"><?php echo h($r['tenant_name']); ?></div>
                                </td>
                                <td><?php echo status_badge($c['category'] === 'Overdue' ? 'Overdue' : 'Due soon'); ?></td>
                                <td class="tabular-nums"><?php echo fmt_date($r['rent_due_date']); ?></td>
                                <td
                                    class="fw-bold tabular-nums <?php echo $c['category'] === 'Overdue' ? 'text-danger' : ''; ?>">
                                    <?php echo money($c['category'] === 'Overdue' ? $a['owed'] : $a['current_rent']); ?>
                                </td>
                                <td class="small text-muted">
                                    <?php if ($c['last_sent']): ?>
                                        <?php echo date('d M Y, H:i', strtotime($c['last_sent'])); ?>
                                        <?php if ($c['cooldown_active']): ?><span
                                                class="badge bg-light text-dark border ms-1">Cooldown</span><?php endif; ?>
                                    <?php else: ?>
                                        Never
                                    <?php endif; ?>
                                </td>
                                <td class="text-end no-print">
                                    <form method="POST" action="reminders.php" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="property_id" value="<?php echo (int) $r['id']; ?>">
                                        <button type="submit" name="send_manual"
                                            class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                            <i class="fas fa-paper-plane me-1"></i> Send Now
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="bento-panel p-0 overflow-hidden">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i class="fas fa-history me-2 text-primary"></i>Reminder History</h6>
                <span
                    class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo number_format($histTotal); ?>
                    entr<?php echo $histTotal === 1 ? 'y' : 'ies'; ?></span>
            </div>
        </div>

        <?php if (empty($history)): ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:56px;height:56px;">
                    <i class="fas fa-history text-primary"></i>
                </div>
                <h6 class="fw-bold mb-1">No Reminders Sent Yet</h6>
                <p class="text-muted small mb-0">Once you send reminders, they'll appear here for audit.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Sent</th>
                            <th>Tenant &amp; Property</th>
                            <th>Type</th>
                            <th>Channel</th>
                            <th>Recipient</th>
                            <th>Status</th>
                            <th>Response</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td class="small tabular-nums"><?php echo date('d M Y, H:i', strtotime($h['created_at'])); ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?php echo h($h['tenant_name'] ?: $h['tenant_id']); ?></div>
                                    <div class="small text-muted">
                                        <?php echo h(trim(($h['property_name'] ?? '') . ' ' . ($h['unit_name'] ?? ''))) ?: '—'; ?>
                                    </div>
                                </td>
                                <td><?php echo h($h['reminder_type']); ?></td>
                                <td><?php echo h($h['channel']); ?></td>
                                <td class="small text-muted"><?php echo h($h['recipient']); ?></td>
                                <td><?php echo status_badge($h['status']); ?></td>
                                <td class="small text-muted" style="max-width:260px;"><?php echo h($h['response']); ?></td>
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