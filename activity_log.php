<?php
require_once 'helpers.php';
require_admin();

$search = trim((string) ($_GET['search'] ?? ''));
$scope = trim((string) ($_GET['scope'] ?? 'all'));
if (!in_array($scope, ['all', 'details', 'admin', 'action', 'ip'], true)) {
    $scope = 'all';
}

$importantActions = [
    'payment_approved',
    'tenant_payment_request',
    'deposit_payment_requested',
    'deposit_payment_approved',
    'deposit_paid',
    'password_changed',
    'tenant_password_reset',
    'tenant_registered',
    'tenant_activated',
    'tenant_reactivated',
    'tenant_deactivated',
    'property_added',
    'tenancy_started',
    'move_out_notice_submitted',
    'maintenance_requested',
    'maintenance_reopened',
    'maintenance_dismissed',
];

$filter_action = trim((string) ($_GET['action'] ?? ''));
if ($filter_action !== '' && !in_array($filter_action, $importantActions, true)) {
    $filter_action = '';
}

$filter_user = trim((string) ($_GET['user_id'] ?? ''));
$filter_user_name = '';
if ($filter_user !== '') {
    $filter_user_name = (string) (db_value(
        "SELECT CONCAT(first_name, ' ', surname) FROM users WHERE id_number = ?",
        's',
        [$filter_user]
    ) ?? $filter_user);
}

$rangeOptions = [
    'today' => ['label' => 'Today', 'sql' => "DATE(al.created_at) = CURRENT_DATE()"],
    '7days' => ['label' => 'Last 7 Days', 'sql' => "al.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"],
    '30days' => ['label' => 'Last 30 Days', 'sql' => "al.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"],
    'all' => ['label' => 'All Time', 'sql' => "1=1"],
];
$range = $_GET['range'] ?? ($filter_user !== '' ? 'all' : '7days');
if (!array_key_exists($range, $rangeOptions)) {
    $range = '7days';
}

$where = [$rangeOptions[$range]['sql']];
$params = [];
$types = "";

if ($search !== '') {
    $term = "%$search%";
    if ($scope === 'details') {
        $where[] = "al.details LIKE ?";
        $params[] = $term;
        $types .= "s";
    } elseif ($scope === 'admin') {
        $where[] = "CONCAT(u.first_name, ' ', u.surname) LIKE ?";
        $params[] = $term;
        $types .= "s";
    } elseif ($scope === 'action') {
        $where[] = "al.action LIKE ?";
        $params[] = $term;
        $types .= "s";
    } elseif ($scope === 'ip') {
        $where[] = "al.ip LIKE ?";
        $params[] = $term;
        $types .= "s";
    } else {
        $where[] = "(al.details LIKE ? OR CONCAT(u.first_name, ' ', u.surname) LIKE ? OR al.action LIKE ? OR al.ip LIKE ?)";
        array_push($params, $term, $term, $term, $term);
        $types .= "ssss";
    }
}

if ($filter_action !== '') {
    $where[] = "al.action = ?";
    $params[] = $filter_action;
    $types .= "s";
}

if ($filter_user !== '') {
    $where[] = "al.user_id = ?";
    $params[] = $filter_user;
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
$unique_actions = array_values(array_filter(
    $unique_actions,
    fn($ua) => in_array($ua['action'], $importantActions, true)
));
usort($unique_actions, function ($a, $b) use ($importantActions) {
    return array_search($a['action'], $importantActions, true)
        <=> array_search($b['action'], $importantActions, true);
});

$stats_total = $total_count;
$stats_today = (int) db_value("SELECT COUNT(*) FROM activity_log WHERE DATE(created_at) = CURRENT_DATE()");
$stats_admins = (int) db_value("SELECT COUNT(DISTINCT user_id) FROM activity_log");

page_header('System Activity Log');
?>

<div class="container-fluid px-0">
    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-md-4">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Total Audit Entries</span>
                    <span class="bento-kpi-icon tone-primary"><i class="fas fa-list"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo number_format($stats_total); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>All-time system activity</span>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Actions Today</span>
                    <span class="bento-kpi-icon tone-success"><i class="fas fa-calendar-day"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span
                        class="bento-kpi-value text-success tabular-nums"><?php echo number_format($stats_today); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Since midnight</span>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Unique Admins</span>
                    <span class="bento-kpi-icon tone-warning"><i class="fas fa-user-shield"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo number_format($stats_admins); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Distinct administrators on record</span>
                </div>
            </div>
        </div>
    </div>

    <div class="bento-panel p-0 overflow-hidden" id="activityLogCard">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <h6 class="mb-0 fw-bold"><i class="fas fa-history me-2 text-primary"></i>Activity Timeline</h6>

            <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                <form method="GET" action="activity_log.php#activityLogCard" id="logSearchForm" class="m-0">
                    <input type="hidden" name="range" value="<?php echo h($range); ?>">
                    <?php if ($filter_action !== ''): ?><input type="hidden" name="action"
                            value="<?php echo h($filter_action); ?>"><?php endif; ?>
                    <?php if ($filter_user !== ''): ?><input type="hidden" name="user_id"
                            value="<?php echo h($filter_user); ?>"><?php endif; ?>
                    <div class="smart-search-group smart-search-compact">
                        <i class="fas fa-search smart-search-icon"></i>
                        <input type="text" name="search" id="logSearchInput" class="smart-search-input"
                            placeholder="Search activity logs..." autocomplete="off" value="<?php echo h($search); ?>">
                        <kbd class="smart-search-kbd <?php echo $search !== '' ? 'd-none' : ''; ?>" id="logSearchKbd"
                            title="Press / to search">/</kbd>
                        <button type="button" class="smart-search-clear <?php echo $search === '' ? 'd-none' : ''; ?>"
                            id="logSearchClear" title="Clear search" aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </form>

                <div class="report-seg-tabs seg-glide-tabs" id="logRangeTabs" role="tablist" aria-label="Time range">
                    <span class="seg-glide" aria-hidden="true"></span>
                    <?php
                    $baseChipQuery = array_filter([
                        'search' => $search,
                        'scope' => $scope !== 'all' ? $scope : '',
                        'action' => $filter_action,
                        'user_id' => $filter_user,
                    ], fn($v) => $v !== '');
                    foreach ($rangeOptions as $key => $opt):
                        $rHref = 'activity_log.php?' . http_build_query(array_merge($baseChipQuery, ['range' => $key])) . '#activityLogCard';
                        ?>
                        <a href="<?php echo h($rHref); ?>"
                            class="report-seg-btn <?php echo $range === $key ? 'active' : ''; ?>">
                            <?php echo h($opt['label']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <form method="GET" action="activity_log.php#activityLogCard" id="logActionForm" class="m-0">
                    <input type="hidden" name="range" value="<?php echo h($range); ?>">
                    <?php if ($search !== ''): ?><input type="hidden" name="search"
                            value="<?php echo h($search); ?>"><?php endif; ?>
                    <?php if ($filter_user !== ''): ?><input type="hidden" name="user_id"
                            value="<?php echo h($filter_user); ?>"><?php endif; ?>
                    <select name="action" id="logActionFilter" class="form-select form-select-sm rounded-pill"
                        aria-label="Filter by action"
                        style="height: 38px; padding: 0 34px 0 14px; line-height: 36px; font-size: 0.8rem; font-weight: 600;">
                        <option value="">All System Actions</option>
                        <?php foreach ($unique_actions as $ua): ?>
                            <option value="<?php echo h($ua['action']); ?>" <?php echo selected($filter_action, $ua['action']); ?>>
                                <?php echo h(ucfirst(str_replace('_', ' ', $ua['action']))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </div>

        <div id="activityLogBody">

            <?php
            $hasActive = ($search !== '' || $filter_action !== '' || $range !== '7days' || $filter_user !== '');
            if ($hasActive):
                $scopeLabels = ['all' => 'All', 'details' => 'Details', 'admin' => 'Admin', 'action' => 'Action', 'ip' => 'IP'];
                $noSearchHref = 'activity_log.php?' . http_build_query(array_filter(['range' => $range, 'action' => $filter_action, 'user_id' => $filter_user], fn($v) => $v !== '')) . '#activityLogCard';
                $noActionHref = 'activity_log.php?' . http_build_query(array_filter(['range' => $range, 'search' => $search, 'scope' => $scope !== 'all' ? $scope : '', 'user_id' => $filter_user], fn($v) => $v !== '')) . '#activityLogCard';
                $noUserHref = 'activity_log.php?' . http_build_query(array_filter(['range' => $range, 'search' => $search, 'scope' => $scope !== 'all' ? $scope : '', 'action' => $filter_action], fn($v) => $v !== '')) . '#activityLogCard';
                $noRangeHref = 'activity_log.php?' . http_build_query($baseChipQuery) . '#activityLogCard';
                ?>
                <div class="active-filter-bar">
                    <span class="text-muted fw-semibold">Active:</span>
                    <?php if ($filter_user !== ''): ?>
                        <span class="active-pill">
                            Tenant: <?php echo h($filter_user_name); ?>
                            <a href="<?php echo h($noUserHref); ?>" class="text-decoration-none text-reset fw-bold"
                                aria-label="Remove tenant filter">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($search !== ''): ?>
                        <span class="active-pill">
                            <?php echo h($scopeLabels[$scope]); ?>: "<?php echo h($search); ?>"
                            <a href="<?php echo h($noSearchHref); ?>" class="text-decoration-none text-reset fw-bold"
                                aria-label="Remove search">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($filter_action !== ''): ?>
                        <span class="active-pill">
                            Action: <?php echo h(ucfirst(str_replace('_', ' ', $filter_action))); ?>
                            <a href="<?php echo h($noActionHref); ?>" class="text-decoration-none text-reset fw-bold"
                                aria-label="Remove action filter">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($range !== '7days'): ?>
                        <span class="active-pill">
                            Range: <?php echo h($rangeOptions[$range]['label']); ?>
                            <a href="<?php echo h($noRangeHref); ?>" class="text-decoration-none text-reset fw-bold"
                                aria-label="Reset range">&times;</a>
                        </span>
                    <?php endif; ?>
                    <a href="activity_log.php#activityLogCard"
                        class="btn btn-link btn-sm text-decoration-none p-0 ms-auto">Clear all</a>
                </div>
            <?php endif; ?>

            <?php if (empty($logs)): ?>
                <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:56px;height:56px;">
                        <i class="fas fa-history text-primary fa-lg"></i>
                    </div>
                    <h6 class="fw-bold mb-1"><?php echo $hasActive ? 'No Matching Entries' : 'No Activity Logs'; ?></h6>
                    <p class="text-muted small mb-3">
                        <?php echo $hasActive ? 'No audit entries match your current search or filters.' : 'System activity entries will appear here.'; ?>
                    </p>
                    <?php if ($hasActive): ?>
                        <a href="activity_log.php#activityLogCard" class="btn btn-sm btn-outline-secondary">Reset Filters</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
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
                                        <div class="small text-muted">
                                            <?php echo date('H:i:s', strtotime($log['created_at'])); ?>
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
                        </tbody>
                    </table>
                </div>
                <?php if ($pg['pages'] > 1): ?>
                    <div class="px-4 py-3 border-top"><?php echo pagination_html($pg); ?></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$logJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    var logBody = document.getElementById('activityLogBody');
    var rangeTabs = document.getElementById('logRangeTabs');
    var lForm = document.getElementById('logSearchForm');
    var lInput = document.getElementById('logSearchInput');
    var lClear = document.getElementById('logSearchClear');
    var lKbd = document.getElementById('logSearchKbd');
    var aForm = document.getElementById('logActionForm');
    var aSelect = document.getElementById('logActionFilter');
    var activeAbort = null;

    function syncLogIndicators() {
        if (!lInput) return;
        var hasVal = lInput.value.trim() !== '';
        if (lClear) lClear.classList.toggle('d-none', !hasVal);
        if (lKbd) lKbd.classList.toggle('d-none', hasVal || document.activeElement === lInput);
    }

    function setHidden(form, name, val) {
        if (!form) return;
        var el = form.querySelector('input[name="' + name + '"]');
        if (!val) {
            if (el) el.remove();
        } else {
            if (!el) {
                el = document.createElement('input');
                el.type = 'hidden';
                el.name = name;
                form.prepend(el);
            }
            el.value = val;
        }
    }

    function syncControlsFromUrl(urlObj) {
        var nextRange = urlObj.searchParams.get('range') || '7days';
        var nextQ = urlObj.searchParams.get('search') || '';
        var nextAction = urlObj.searchParams.get('action') || '';

        if (lInput && lInput.value !== nextQ) lInput.value = nextQ;
        syncLogIndicators();

        if (aSelect && aSelect.value !== nextAction) aSelect.value = nextAction;

        setHidden(lForm, 'range', nextRange);
        setHidden(lForm, 'action', nextAction);
        setHidden(aForm, 'range', nextRange);
        setHidden(aForm, 'search', nextQ);

        if (rangeTabs) {
            var activeBtn = null;
            rangeTabs.querySelectorAll('a.report-seg-btn').forEach(function (btn) {
                var btnRange = new URL(btn.href, location.origin).searchParams.get('range') || '7days';
                var isMatch = btnRange === nextRange;
                btn.classList.toggle('active', isMatch);
                if (isMatch) activeBtn = btn;
            });
            if (activeBtn && typeof moveSegGlide === 'function') {
                moveSegGlide(rangeTabs, activeBtn, false);
            }
        }
    }

    function loadLogUrl(urlStr, pushHistory) {
        if (!logBody) return;
        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        var urlObj = new URL(urlStr, location.origin);
        urlObj.hash = '';
        syncControlsFromUrl(urlObj);

        logBody.style.opacity = '0.55';
        fetch(urlObj.toString(), {signal: activeAbort.signal, headers: {'X-Requested-With': 'fetch'}})
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextBody = doc.getElementById('activityLogBody');
                if (!nextBody) {
                    location.href = urlObj.toString();
                    return;
                }
                logBody.innerHTML = nextBody.innerHTML;
                logBody.style.opacity = '';
                if (pushHistory) {
                    history.pushState({logUrl: urlObj.toString()}, '', urlObj.toString());
                }
            })
            .catch(function (err) {
                if (err.name !== 'AbortError') {
                    logBody.style.opacity = '';
                    location.href = urlObj.toString();
                }
            });
    }

    function buildUrlFromState(overrides) {
        var urlObj = new URL(location.pathname, location.origin);
        var cur = new URL(location.href);
        var range = overrides.hasOwnProperty('range') ? overrides.range : (cur.searchParams.get('range') || '7days');
        var search = overrides.hasOwnProperty('search') ? overrides.search : (lInput ? lInput.value.trim() : '');
        var action = overrides.hasOwnProperty('action') ? overrides.action : (aSelect ? aSelect.value : '');
        var userId = cur.searchParams.get('user_id') || '';

        if (range) urlObj.searchParams.set('range', range);
        if (search) urlObj.searchParams.set('search', search);
        if (action) urlObj.searchParams.set('action', action);
        if (userId) urlObj.searchParams.set('user_id', userId);
        return urlObj.toString();
    }

    if (rangeTabs) {
        rangeTabs.addEventListener('click', function (e) {
            var btn = e.target.closest('a.report-seg-btn');
            if (!btn) return;
            e.preventDefault();
            var nextRange = new URL(btn.href, location.origin).searchParams.get('range') || '7days';
            loadLogUrl(buildUrlFromState({range: nextRange}), true);
        });
    }

    if (aSelect) {
        aSelect.addEventListener('change', function () {
            loadLogUrl(buildUrlFromState({action: aSelect.value}), true);
        });
    }

    if (logBody) {
        logBody.addEventListener('click', function (e) {
            var link = e.target.closest('.active-filter-bar a, .pagination a, a[href*="activity_log.php"]');
            if (!link || link.target === '_blank') return;
            e.preventDefault();
            loadLogUrl(link.href, true);
        });
    }

    window.addEventListener('popstate', function () {
        loadLogUrl(location.href, false);
    });

    if (lForm && lInput) {
        var lTimer;

        lForm.addEventListener('submit', function (e) {
            e.preventDefault();
            clearTimeout(lTimer);
            loadLogUrl(buildUrlFromState({search: lInput.value.trim()}), true);
        });

        lInput.addEventListener('focus', syncLogIndicators);
        lInput.addEventListener('blur', syncLogIndicators);
        lInput.addEventListener('input', function () {
            syncLogIndicators();
            clearTimeout(lTimer);
            lTimer = setTimeout(function () {
                loadLogUrl(buildUrlFromState({search: lInput.value.trim()}), false);
            }, 350);
        });

        if (lClear) {
            lClear.addEventListener('click', function () {
                lInput.value = '';
                clearTimeout(lTimer);
                loadLogUrl(buildUrlFromState({search: ''}), true);
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
            var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || document.querySelector('.modal.show')) return;
            e.preventDefault();
            lInput.focus();
        });
    }
});
JS;
page_footer($logJs);