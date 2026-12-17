<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_rent'])) {
    csrf_verify();
    $leaseId = (int) ($_POST['lease_id'] ?? 0);
    $newRent = (float) ($_POST['new_rent'] ?? 0);
    $effectiveDate = clean($_POST['effective_date'] ?? '');
    $reason = clean($_POST['reason'] ?? '');
    $reason = $reason === '' ? null : substr($reason, 0, 255);
    $modalId = 'rentChangeModal' . $leaseId;

    try {
        $lease = db_one(
            "SELECT l.id, l.property_id, l.monthly_rent, l.start_date, p.move_in_date, p.rent_due_date
             FROM leases l
             JOIN properties p ON p.id = l.property_id
             WHERE l.id = ? AND l.status = 'Active'",
            'i',
            [$leaseId]
        );
        if (!$lease) {
            throw new UserError('Lease not found or already ended.');
        }
        if ($newRent <= 0) {
            throw new UserError('New rent must be above 0.');
        }
        if (!validate_input($effectiveDate, 'date')) {
            throw new UserError('Please provide a valid effective date.');
        }

        $anchorDate = $lease['move_in_date'] ?: ($lease['rent_due_date'] ?: $lease['start_date']);
        $nextCycleDue = next_cycle_after($anchorDate, date('Y-m-d'));
        if ($effectiveDate < $nextCycleDue) {
            throw new UserError('Rent changes take effect from the next rent cycle (' . fmt_date($nextCycleDue) . ') or later so prior arrears are not affected.');
        }

        $currentRent = rent_for_cycle($leaseId, $effectiveDate, (float) $lease['monthly_rent']);
        if (abs($currentRent - $newRent) < 0.005) {
            throw new UserError('New rent must be different from the current rent (' . money($currentRent) . ').');
        }

        db_insert(
            "INSERT INTO rent_changes (lease_id, property_id, old_rent, new_rent, effective_date, reason, changed_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            'iiddsss',
            [$leaseId, (int) $lease['property_id'], $currentRent, $newRent, $effectiveDate, $reason, current_user_id()]
        );

        log_activity('rent_changed', "Lease #$leaseId: " . money($currentRent) . ' -> ' . money($newRent) . ' effective ' . $effectiveDate);
        flash('success', 'Rent change recorded. It takes effect from ' . fmt_date($effectiveDate) . '.');
    } catch (Throwable $e) {
        if ($e instanceof UserError) {
            flash('danger', $e->getMessage(), $modalId);
        } else {
            error_log('RentalRadar rent change failed: ' . $e->getMessage());
            flash('danger', 'Could not save rent change.', $modalId);
        }
    }
    redirect('leases.php');
}

$today = date('Y-m-d');
$leases_data = db_all(
    "SELECT l.id AS lease_id, l.status, l.start_date, l.end_date, l.move_out_date, l.monthly_rent, l.notes,
            p.id AS property_id, p.property_name, p.unit_name, p.rent_due_date, p.move_in_date,
            CONCAT(u.first_name, ' ', u.surname) AS tenant_name, u.id_number AS tenant_id, u.phone_no,
            (SELECT COALESCE(SUM(p_inner.amount_paid), 0) 
             FROM payments p_inner 
             JOIN receipts r_inner ON p_inner.receipt_id = r_inner.id 
             WHERE p_inner.lease_id = l.id AND r_inner.received_by IS NOT NULL) as total_paid_approved
     FROM leases l
     JOIN properties p ON p.id = l.property_id
     JOIN users u ON u.id_number = l.tenant_id
     ORDER BY l.status ASC, l.start_date DESC"
);

$leases = [];
foreach ($leases_data as $row) {
    if ($row['status'] === 'Active') {
        $row['arrears'] = compute_arrears_optimized($row)
            ?? ['owed' => 0.0, 'next_due' => null, 'current_balance' => 0.0];
        $row['current_rent_display'] = rent_for_cycle($row['lease_id'], $row['arrears']['next_due'] ?: $today, (float) $row['monthly_rent']);
    } else {
        $row['arrears'] = ['owed' => 0.0, 'next_due' => null, 'current_balance' => 0.0];
        $row['current_rent_display'] = (float) $row['monthly_rent'];
    }
    $leases[] = $row;
}

$currentTab = ($_GET['tab'] ?? 'active') === 'ended' ? 'ended' : 'active';
$activeLeaseCount = count(array_filter($leases, function ($l) {
    return $l['status'] === 'Active';
}));

ob_start(); ?>
<nav class="report-seg-tabs seg-glide-tabs no-print" aria-label="Lease Views">
    <span class="seg-glide" aria-hidden="true"></span>
    <a href="leases.php?tab=active" data-tab-target="#activeLeasesPane" data-tab-param="active"
        class="report-seg-btn <?php echo $currentTab === 'active' ? 'active' : ''; ?>">
        <i class="fas fa-circle-check"></i><span>Active</span>
        <span class="maint-seg-count"><?php echo $activeLeaseCount; ?></span>
    </a>
    <a href="leases.php?tab=ended" data-tab-target="#endedLeasesPane" data-tab-param="ended"
        class="report-seg-btn <?php echo $currentTab === 'ended' ? 'active' : ''; ?>">
        <i class="fas fa-box-archive"></i><span>Ended</span>
    </a>
</nav>
<a href="rent_out.php" class="btn tax-header-control tax-header-btn-primary no-print">
    <i class="fas fa-file-signature"></i><span>Rent Out Property</span>
</a>
<?php
$headerActions = ob_get_clean();

page_header('Lease Agreements', '', [
    'tone' => $currentTab === 'ended' ? 'warning' : 'primary',
    'subtitle' => 'Monitor active tenancies, payment progress, and lease expirations.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">
    <?php foreach (['Active', 'Ended'] as $tab):
        $isEndedTab = ($tab === 'Ended');
        $idPrefix = $isEndedTab ? 'endedLease' : 'lease';
        $paneId = $isEndedTab ? 'endedLeasesPane' : 'activeLeasesPane';
        $isCurrentPane = ($currentTab === strtolower($tab));

        $visible = array_filter($leases, function ($l) use ($tab) {
            return $l['status'] === $tab;
        });

        $endedByTenant = [];
        if ($isEndedTab) {
            foreach ($visible as $l) {
                $endedByTenant[(string) $l['tenant_id']][] = $l;
            }
        }
        ?>
        <div id="<?php echo $paneId; ?>" class="<?php echo $isCurrentPane ? '' : 'd-none'; ?>">

            <?php if (count($visible) === 0): ?>
                <div class="bento-panel d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                    <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                        style="width:56px;height:56px;">
                        <i class="fas fa-folder-open text-primary"></i>
                    </div>
                    <h6 class="fw-bold mb-1">No <?php echo $tab; ?> Leases</h6>
                    <p class="text-muted small mb-0">No <?php echo strtolower($tab); ?> leases found.</p>
                </div>
            <?php else: ?>
                <?php
                $visibleTotal = $tab === 'Ended' ? count($endedByTenant) : count($visible);
                $overdueCount = 0;
                $dueSoonCount = 0;
                $uptodateCount = 0;
                $advanceCount = 0;
                if ($tab === 'Active') {
                    foreach ($visible as $l) {
                        $a = $l['arrears'];
                        if ($a['owed'] < -0.004)
                            $advanceCount++;
                        elseif ($a['next_due'] === $today || ($a['next_due'] && $a['next_due'] > $today && strtotime($a['next_due']) - strtotime($today) <= 7 * 86400))
                            $dueSoonCount++;
                        elseif ($a['owed'] > 0.004)
                            $overdueCount++;
                        else
                            $uptodateCount++;
                    }
                }
                ?>
                <div class="bento-panel p-0 overflow-hidden">
                    <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-list me-2 text-primary"></i><?php echo $tab; ?> Listings
                            </h6>
                            <span class="d-none" id="<?php echo $idPrefix; ?>ResultCount"></span>
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                            <form id="<?php echo $idPrefix; ?>SearchForm" class="m-0">
                                <div class="smart-search-group smart-search-compact">
                                    <i class="fas fa-search smart-search-icon"></i>
                                    <input type="text" id="<?php echo $idPrefix; ?>SearchInput" class="smart-search-input"
                                        placeholder="Search property, unit, tenant or phone..." autocomplete="off">
                                    <kbd class="smart-search-kbd" id="<?php echo $idPrefix; ?>SearchKbd"
                                        title="Press / to search">/</kbd>
                                    <button type="button" class="smart-search-clear d-none"
                                        id="<?php echo $idPrefix; ?>SearchClear" title="Clear search" aria-label="Clear search">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </form>

                            <?php if ($tab === 'Active'): ?>
                                <div class="filter-chips seg-glide-tabs" id="leaseFilterChips">
                                    <span class="seg-glide" aria-hidden="true"></span>
                                    <button type="button" class="filter-chip active" data-chip="all">
                                        All <span class="filter-chip-count"><?php echo $visibleTotal; ?></span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="Overdue">
                                        Overdue <span class="filter-chip-count"><?php echo $overdueCount; ?></span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="due">
                                        Due Soon <span class="filter-chip-count">
                                            <?php echo $dueSoonCount; ?>
                                        </span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="Up to date">
                                        Up to date <span class="filter-chip-count"><?php echo $uptodateCount; ?></span>
                                    </button>
                                    <button type="button" class="filter-chip" data-chip="Paid in Advance">
                                        Paid in Advance <span class="filter-chip-count"><?php echo $advanceCount; ?></span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="active-filter-bar d-none no-print" id="<?php echo $idPrefix; ?>ActiveFilterBar"></div>
                    <div class="table-responsive" id="<?php echo $idPrefix; ?>TableWrap">
                        <table class="table table-hover mb-0" id="<?php echo $idPrefix; ?>Table">
                            <thead>
                                <tr class="text-nowrap">
                                    <th>Property & Unit</th>
                                    <th>Tenant</th>
                                    <th>Terms</th>
                                    <th>Start Date</th>
                                    <?php if ($tab === 'Active'): ?>
                                        <th>Paid Up To</th>
                                        <th>Balance</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    <?php else: ?>
                                        <th>Move-out Date</th>
                                        <th>Duration</th>
                                        <th>Notes</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($tab === 'Active'): ?>
                                    <?php foreach ($visible as $l):
                                        $a = $l['arrears'];
                                        $endFor = $l['status'] === 'Ended' ? ($l['move_out_date'] ?: $l['end_date'] ?: $today) : $today;
                                        $monthsRunning = max(0, (int) floor((strtotime($endFor) - strtotime($l['start_date'])) / (30.44 * 86400)));
                                        $paidUpto = ($tab === 'Active' && !empty($a['next_due'])) ? $a['next_due'] : null;
                                        $leaseStatus = '';
                                        $balanceMonths = [];
                                        if ($tab === 'Active') {
                                            if ($a['owed'] < -0.004)
                                                $leaseStatus = 'Paid in Advance';
                                            elseif ($a['next_due'] === $today)
                                                $leaseStatus = 'Due today';
                                            elseif ($a['next_due'] && $a['next_due'] > $today && strtotime($a['next_due']) - strtotime($today) <= 7 * 86400)
                                                $leaseStatus = 'Due soon';
                                            elseif ($a['owed'] > 0.004)
                                                $leaseStatus = 'Overdue';
                                            else
                                                $leaseStatus = 'Up to date';
                                        }

                                        if ($tab === 'Active' && ($a['owed'] > 0.004 || $a['owed'] < -0.004)) {
                                            $anchorDate = $l['move_in_date'] ?: $a['next_due'];
                                            $baseRent = (float) $l['monthly_rent'];
                                            $lid = (int) $l['lease_id'];
                                            $remainingPaid = round((float) ($l['total_paid_approved'] ?? 0), 2);
                                            if ($anchorDate) {
                                                for ($k = 0; $k < 600; $k++) {
                                                    $cycleDue = add_months($anchorDate, $k);
                                                    $cycleRent = rent_for_cycle($lid, $cycleDue, $baseRent);
                                                    $paidForCycle = min($remainingPaid, $cycleRent);
                                                    $remainingPaid = round($remainingPaid - $paidForCycle, 2);

                                                    if ($a['owed'] > 0.004) {
                                                        if ($cycleDue > $today) {
                                                            break;
                                                        }
                                                        if ($paidForCycle < $cycleRent - 0.005) {
                                                            $balanceMonths[] = date('M', strtotime($cycleDue));
                                                        }
                                                    } else {
                                                        if ($cycleDue <= $today && $remainingPaid <= 0.004) {
                                                            break;
                                                        }
                                                        if ($cycleDue > $today) {
                                                            if ($paidForCycle > 0.004) {
                                                                $balanceMonths[] = date('M', strtotime($cycleDue));
                                                            } else {
                                                                break;
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        }

                                        ?>
                                        <tr data-property="<?php echo h($l['property_name']); ?>"
                                            data-unit="<?php echo h($l['unit_name']); ?>"
                                            data-tenant="<?php echo h($l['tenant_name']); ?>"
                                            data-phone="<?php echo h($l['phone_no']); ?>" data-status="<?php echo h($leaseStatus); ?>">
                                            <td>
                                                <div class="fw-bold" data-hl="property"><?php echo h($l['property_name']); ?></div>
                                                <div class="small text-muted" data-hl="unit"><?php echo h($l['unit_name']); ?></div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold" data-hl="tenant"><?php echo h($l['tenant_name']); ?></div>
                                                <div class="small text-muted" data-hl="phone"><?php echo h($l['phone_no']); ?></div>
                                            </td>
                                            <td>
                                                <div class="fw-bold"><?php echo money($l['current_rent_display']); ?></div>
                                                <div class="small text-muted">per
                                                    month<?php echo ((float) $l['current_rent_display'] !== (float) $l['monthly_rent']) ? ' <span class="badge bg-light text-dark border" style="font-size:0.6rem;">Updated</span>' : ''; ?>
                                                </div>
                                            </td>
                                            <td><?php echo fmt_date($l['start_date']); ?></td>

                                            <?php if ($tab === 'Active'): ?>
                                                <td>
                                                    <?php echo $paidUpto ? fmt_date($paidUpto) : '<span class="text-muted">—</span>'; ?>
                                                </td>
                                                <td>
                                                    <?php if ($a['owed'] < -0.004): ?>
                                                        <span class="text-success fw-bold">Credit: <?php echo money(abs($a['owed'])); ?></span>
                                                    <?php elseif ($a['owed'] > 0.004): ?>
                                                        <span class="text-danger fw-bold">Owed: <?php echo money($a['owed']); ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">Clear</span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($balanceMonths)): ?>
                                                        <div class="small text-muted"><?php echo h(implode(', ', $balanceMonths)); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo status_badge($leaseStatus); ?></td>
                                                <td class="text-end">
                                                    <span data-bs-toggle="tooltip" data-bs-placement="top" title="View Lease">
                                                        <button type="button" class="btn-icon btn-icon-primary" data-bs-toggle="modal"
                                                            data-bs-target="#leaseModal<?php echo (int) $l['lease_id']; ?>"
                                                            aria-label="View Lease">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                    </span>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <?php foreach ($endedByTenant as $tid => $tenantLeases):
                                        $leaseCount = count($tenantLeases);
                                        $latest = $tenantLeases[0];
                                        $safeTid = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $tid);

                                        if ($leaseCount === 1):
                                            $endFor = $latest['move_out_date'] ?: $latest['end_date'] ?: $today;
                                            $monthsRunning = max(0, (int) floor((strtotime($endFor) - strtotime($latest['start_date'])) / (30.44 * 86400)));
                                            ?>
                                            <tr data-property="<?php echo h($latest['property_name']); ?>"
                                                data-unit="<?php echo h($latest['unit_name']); ?>"
                                                data-tenant="<?php echo h($latest['tenant_name']); ?>"
                                                data-phone="<?php echo h($latest['phone_no']); ?>" data-status="">
                                                <td>
                                                    <div class="fw-bold" data-hl="property"><?php echo h($latest['property_name']); ?></div>
                                                    <div class="small text-muted" data-hl="unit"><?php echo h($latest['unit_name']); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="fw-semibold text-nowrap" data-hl="tenant">
                                                        <?php echo h($latest['tenant_name']); ?>
                                                    </div>
                                                    <div class="small text-muted" data-hl="phone"><?php echo h($latest['phone_no']); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="fw-bold"><?php echo money($latest['current_rent_display']); ?></div>
                                                    <div class="small text-muted">per month</div>
                                                </td>
                                                <td><?php echo fmt_date($latest['start_date']); ?></td>
                                                <td><?php echo fmt_date($latest['move_out_date'] ?: $latest['end_date']); ?></td>
                                                <td><?php echo $monthsRunning; ?> month(s)</td>
                                                <td class="small text-muted"><?php echo h($latest['notes'] ?? '—'); ?></td>
                                            </tr>
                                        <?php else:
                                            $allProps = [];
                                            $allUnits = [];
                                            $totalMonths = 0;
                                            $earliestStart = $latest['start_date'];
                                            $latestEnd = $latest['move_out_date'] ?: $latest['end_date'] ?: '';

                                            foreach ($tenantLeases as $tl) {
                                                $allProps[] = $tl['property_name'];
                                                $allUnits[] = $tl['unit_name'];
                                                $tlEnd = $tl['move_out_date'] ?: $tl['end_date'] ?: $today;
                                                $totalMonths += max(0, (int) floor((strtotime($tlEnd) - strtotime($tl['start_date'])) / (30.44 * 86400)));
                                                if ($tl['start_date'] < $earliestStart) {
                                                    $earliestStart = $tl['start_date'];
                                                }
                                                $tlEndRaw = $tl['move_out_date'] ?: $tl['end_date'] ?: '';
                                                if ($tlEndRaw > $latestEnd) {
                                                    $latestEnd = $tlEndRaw;
                                                }
                                            }
                                            $collapseId = 'endedHistory_' . $safeTid;
                                            ?>
                                            <tr class="ended-tenant-summary" data-history-target="#<?php echo $collapseId; ?>"
                                                style="cursor: pointer;"
                                                data-property="<?php echo h(implode(' ', array_unique($allProps))); ?>"
                                                data-unit="<?php echo h(implode(' ', array_unique($allUnits))); ?>"
                                                data-tenant="<?php echo h($latest['tenant_name']); ?>"
                                                data-phone="<?php echo h($latest['phone_no']); ?>" data-status="">
                                                <td>
                                                    <div class="fw-bold" data-hl="property"><?php echo h($latest['property_name']); ?></div>
                                                    <div class="small text-muted" data-hl="unit">
                                                        <?php echo h($latest['unit_name']); ?>
                                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border ms-1">
                                                            +<?php echo $leaseCount - 1; ?> more
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="fw-semibold d-flex align-items-center justify-content-between gap-2">
                                                        <span data-hl="tenant"
                                                            class="text-nowrap"><?php echo h($latest['tenant_name']); ?></span>
                                                        <i class="fas fa-chevron-down small text-muted ended-chevron flex-shrink-0"></i>
                                                    </div>
                                                    <div class="small text-muted" data-hl="phone"><?php echo h($latest['phone_no']); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="fw-bold"><?php echo money($latest['current_rent_display']); ?></div>
                                                    <div class="small text-muted">latest / month</div>
                                                </td>
                                                <td><?php echo fmt_date($earliestStart); ?></td>
                                                <td><?php echo fmt_date($latestEnd); ?></td>
                                                <td><?php echo $totalMonths; ?> month(s) total</td>
                                                <td class="small text-muted">
                                                    <span class="badge bg-warning bg-opacity-10 text-warning-emphasis border">
                                                        <?php echo $leaseCount; ?> ended leases
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr class="ended-history-row d-none" id="<?php echo $collapseId; ?>">
                                                <td colspan="7" class="p-0 border-0">
                                                    <div class="p-3 bg-light border-bottom">
                                                        <div class="small fw-bold text-muted mb-2">
                                                            <i class="fas fa-history me-1"></i>
                                                            Ended Lease History for <?php echo h($latest['tenant_name']); ?>
                                                            (<?php echo $leaseCount; ?>)
                                                        </div>
                                                        <div class="table-responsive">
                                                            <table class="table table-sm table-hover bg-white border mb-0 align-middle">
                                                                <thead class="table-light">
                                                                    <tr class="text-nowrap">
                                                                        <th>Property & Unit</th>
                                                                        <th>Monthly Rent</th>
                                                                        <th>Start Date</th>
                                                                        <th>Move-out Date</th>
                                                                        <th>Duration</th>
                                                                        <th>Notes</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <?php foreach ($tenantLeases as $tl):
                                                                        $tlEndFor = $tl['move_out_date'] ?: $tl['end_date'] ?: $today;
                                                                        $tlMonths = max(0, (int) floor((strtotime($tlEndFor) - strtotime($tl['start_date'])) / (30.44 * 86400)));
                                                                        ?>
                                                                        <tr>
                                                                            <td>
                                                                                <div class="fw-semibold"><?php echo h($tl['property_name']); ?>
                                                                                </div>
                                                                                <div class="small text-muted"><?php echo h($tl['unit_name']); ?>
                                                                                </div>
                                                                            </td>
                                                                            <td><?php echo money($tl['current_rent_display']); ?></td>
                                                                            <td><?php echo fmt_date($tl['start_date']); ?></td>
                                                                            <td><?php echo fmt_date($tl['move_out_date'] ?: $tl['end_date']); ?>
                                                                            </td>
                                                                            <td><?php echo $tlMonths; ?> month(s)</td>
                                                                            <td class="small text-muted"><?php echo h($tl['notes'] ?? '—'); ?>
                                                                            </td>
                                                                        </tr>
                                                                    <?php endforeach; ?>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                        id="<?php echo $idPrefix; ?>LiveEmptyState">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:52px;height:52px;">
                            <i class="fas fa-search text-primary"></i>
                        </div>
                        <h6 class="fw-bold mb-1">No Matching Leases</h6>
                        <p class="text-muted small mb-3">No leases match your active search or status filter.</p>
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                            id="<?php echo $idPrefix; ?>LiveResetBtn">Reset Filters</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php
foreach ($leases as $l):
    if ($l['status'] !== 'Active')
        continue;
    $a = $l['arrears'];
    $lid = (int) $l['lease_id'];

    $history = db_all(
        "SELECT payment_date, payment_due_date, amount_paid, tax_amount, payment_status, base_rent
         FROM payments WHERE lease_id = ? ORDER BY payment_due_date DESC, id DESC LIMIT 4",
        'i',
        [$lid]
    );

    $pastLeases = db_all(
        "SELECT l2.id AS past_lease_id, l2.start_date, l2.end_date, l2.move_out_date,
            p2.property_name, p2.unit_name,
            COALESCE(SUM(pay.amount_paid), 0) AS total_paid
     FROM leases l2
     JOIN properties p2 ON p2.id = l2.property_id
     LEFT JOIN payments pay ON pay.lease_id = l2.id
     WHERE l2.tenant_id = ? AND l2.id != ? AND l2.status = 'Ended'
     GROUP BY l2.id
     ORDER BY l2.start_date DESC",
        'si',
        [$l['tenant_id'], $lid]
    );

    $anchorDate = $l['move_in_date'] ?: $a['next_due'];
    $baseRent = (float) $l['monthly_rent'];
    $remainingPaid = round((float) ($l['total_paid_approved'] ?? 0), 2);
    $monthsRunning = 0;
    if ($anchorDate && $a['owed'] > 0.004) {
        for ($k = 0; $k < 600; $k++) {
            $cycleDue = add_months($anchorDate, $k);
            if ($cycleDue > $today) {
                break;
            }
            $cycleRent = rent_for_cycle($lid, $cycleDue, $baseRent);
            $paidForCycle = min($remainingPaid, $cycleRent);
            $remainingPaid = round($remainingPaid - $paidForCycle, 2);
            if ($paidForCycle < $cycleRent - 0.005) {
                $monthsRunning++;
            }
        }
    }
    ?>
    <div class="modal fade" id="leaseModal<?php echo $lid; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content moveout-modal">
                <div class="moveout-modal-hero border-bottom">
                    <div class="moveout-hero-icon" style="background: #eff6ff; color: #2563eb;">
                        <i class="fas fa-file-contract"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="moveout-hero-eyebrow">Active Lease Overview</div>
                        <h5 class="modal-title fw-bold text-truncate mb-0">
                            <?php echo h($l['property_name'] . ' — ' . $l['unit_name']); ?>
                        </h5>
                        <div class="small text-muted mt-1">
                            <i class="fas fa-user me-1"></i><?php echo h($l['tenant_name']); ?>
                            <?php if (!empty($l['phone_no'])): ?>
                                <span class="mx-1">&bull;</span><?php echo h($l['phone_no']); ?>
                            <?php endif; ?>
                            <span class="mx-1">&bull;</span>Since <?php echo fmt_date($l['start_date']); ?>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-md-3">
                            <div class="bento-kpi p-3 h-100">
                                <span class="bento-kpi-title">Next Due Date</span>
                                <div class="fw-bold fs-6 text-dark tabular-nums mt-2">
                                    <?php echo fmt_date($a['next_due']); ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="bento-kpi p-3 h-100">
                                <span class="bento-kpi-title"><?php echo date('M Y', strtotime($a['next_due'])); ?>
                                    Balance</span>
                                <div class="fw-bold fs-6 text-dark tabular-nums mt-2">
                                    <?php echo money($a['current_balance']); ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="bento-kpi p-3 h-100">
                                <span class="bento-kpi-title">Total Owed / Credit</span>
                                <div
                                    class="fw-bold fs-6 tabular-nums mt-2 <?php echo $a['owed'] > 0.004 ? 'text-danger' : ($a['owed'] < -0.004 ? 'text-success' : 'text-dark'); ?>">
                                    <?php echo ($a['owed'] < -0.004) ? 'Credit: ' . money(abs($a['owed'])) : money($a['owed']); ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="bento-kpi p-3 h-100">
                                <span class="bento-kpi-title">Months Running</span>
                                <div class="fw-bold fs-6 text-dark tabular-nums mt-2">
                                    <?php echo $monthsRunning; ?> <span class="small fw-normal text-muted">mo(s)</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="moveout-summary-card p-0 overflow-hidden">
                        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-white">
                            <h6 class="fw-bold mb-0 small text-uppercase text-muted" style="letter-spacing: 0.05em;">
                                <i class="fas fa-receipt me-2 text-primary"></i>Payment History (Latest 4)
                            </h6>
                            <span class="small fw-semibold text-muted">
                                Rent: <?php echo money($l['current_rent_display']); ?>/mo
                            </span>
                        </div>
                        <?php if (count($history) === 0): ?>
                            <div class="text-center py-4 text-muted small">
                                <i class="fas fa-inbox d-block mb-1 opacity-50 fs-5"></i>
                                No payments recorded yet.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Paid On</th>
                                            <th>For Month</th>
                                            <th>Amount</th>
                                            <th>Tax</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $h): ?>
                                            <tr>
                                                <td class="tabular-nums"><?php echo fmt_date($h['payment_date']); ?></td>
                                                <td class="tabular-nums"><?php echo fmt_date($h['payment_due_date']); ?></td>
                                                <td class="fw-semibold tabular-nums"><?php echo money($h['amount_paid']); ?></td>
                                                <td class="text-muted tabular-nums"><?php echo money($h['tax_amount']); ?></td>
                                                <td><?php echo status_badge($h['payment_status']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($pastLeases)): ?>
                        <div class="mt-4">
                            <h6 class="fw-bold mb-3"><i class="fas fa-box-archive me-2 text-primary"></i>Previous Leases (
                                <?php echo count($pastLeases); ?>)
                            </h6>
                            <div class="accordion" id="prevLeaseAccordion<?php echo $lid; ?>">
                                <?php foreach ($pastLeases as $pl):
                                    $plId = (int) $pl['past_lease_id']; ?>
                                    <div class="accordion-item">
                                        <h2 class="accordion-header">
                                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                                data-bs-target="#prevLeaseCollapse<?php echo $plId; ?>" aria-expanded="false">
                                                <div class="d-flex justify-content-between w-100 me-3">
                                                    <span>
                                                        <?php echo h($pl['property_name'] . ' — ' . $pl['unit_name']); ?>
                                                    </span>
                                                    <span class="small text-muted">
                                                        <?php echo fmt_date($pl['start_date']); ?> &rarr;
                                                        <?php echo fmt_date($pl['move_out_date'] ?: $pl['end_date']); ?>
                                                        &bull; Paid:
                                                        <?php echo money($pl['total_paid']); ?>
                                                    </span>
                                                </div>
                                            </button>
                                        </h2>
                                        <div id="prevLeaseCollapse<?php echo $plId; ?>"
                                            class="accordion-collapse collapse prev-lease-collapse"
                                            data-lease-id="<?php echo $plId; ?>" data-loaded="0"
                                            data-bs-parent="#prevLeaseAccordion<?php echo $lid; ?>">
                                            <div class="accordion-body p-0">
                                                <div class="text-center py-3 text-muted small">
                                                    <i class="fas fa-spinner fa-spin"></i>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div
                    class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <a href="move_out.php" class="btn btn-outline-warning btn-sm rounded-pill px-3">
                        <i class="fas fa-sign-out-alt me-1"></i>Move Out
                    </a>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3"
                            data-bs-toggle="modal" data-bs-target="#rentChangeModal<?php echo $lid; ?>">
                            <i class="fas fa-sliders-h me-1"></i>Change Rent
                        </button>
                        <a href="payments.php?property_id=<?php echo (int) $l['property_id']; ?>"
                            class="btn btn-primary btn-sm rounded-pill px-3">
                            <i class="fas fa-plus me-1"></i>Record Payment
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php
    $rentHistory = db_all(
        "SELECT old_rent, new_rent, effective_date, reason, created_at FROM rent_changes WHERE lease_id = ? ORDER BY effective_date DESC",
        'i',
        [$lid]
    );
    $nextCycleDue = next_cycle_after(
        $l['move_in_date'] ?: ($l['rent_due_date'] ?: $l['start_date']),
        date('Y-m-d')
    );
    ?>
    <div class="modal fade" id="rentChangeModal<?php echo $lid; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Rent Change —
                        <?php echo h($l['property_name'] . ' - ' . $l['unit_name']); ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php echo render_modal_flash('rentChangeModal' . $lid); ?>
                    <div class="alert alert-info small mb-4">
                        Current rent:
                        <strong><?php echo money(rent_for_cycle($lid, date('Y-m-d'), (float) $l['monthly_rent'])); ?></strong>.
                        A new rent only applies to cycles due on or after the effective date you choose; past payments are
                        untouched.
                    </div>
                    <form method="POST" action="leases.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="lease_id" value="<?php echo $lid; ?>">
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">New Monthly Rent (Kshs)</label>
                                <input type="number" name="new_rent" class="form-control" step="0.01" min="0.01" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Effective From</label>
                                <input type="date" name="effective_date" class="form-control"
                                    value="<?php echo h($nextCycleDue); ?>" min="<?php echo h($nextCycleDue); ?>" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Reason (optional)</label>
                                <input type="text" name="reason" class="form-control" maxlength="255"
                                    placeholder="e.g. Annual rent review">
                            </div>
                        </div>
                        <div class="text-end mb-4">
                            <button type="submit" name="change_rent" class="btn btn-primary px-4 fw-bold">Save Rent
                                Change</button>
                        </div>
                    </form>

                    <h6 class="fw-bold mb-3"><i class="fas fa-history me-2 text-primary"></i>Rent Change History</h6>
                    <?php if (empty($rentHistory)): ?>
                        <div class="text-center py-3 text-muted small">No rent changes recorded for this lease.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover border">
                                <thead class="table-light">
                                    <tr>
                                        <th>Effective</th>
                                        <th>Old Rent</th>
                                        <th>New Rent</th>
                                        <th>Reason</th>
                                        <th>Recorded</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rentHistory as $rc): ?>
                                        <tr>
                                            <td><?php echo fmt_date($rc['effective_date']); ?></td>
                                            <td><?php echo money($rc['old_rent']); ?></td>
                                            <td class="fw-semibold text-success"><?php echo money($rc['new_rent']); ?></td>
                                            <td class="small text-muted"><?php echo h($rc['reason'] ?: '—'); ?></td>
                                            <td class="small text-muted"><?php echo date('d M Y', strtotime($rc['created_at'])); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php
$leasesJs = "document.addEventListener('DOMContentLoaded', function () {\n"
    . "    if (document.getElementById('leaseTable')) {\n"
    . "        initSmartTable({\n"
    . "            inputId: 'leaseSearchInput',\n"
    . "            clearId: 'leaseSearchClear',\n"
    . "            kbdId: 'leaseSearchKbd',\n"
    . "            activeBarId: 'leaseActiveFilterBar',\n"
    . "            countId: 'leaseResultCount',\n"
    . "            tableWrapId: 'leaseTableWrap',\n"
    . "            emptyStateId: 'leaseLiveEmptyState',\n"
    . "            resetBtnId: 'leaseLiveResetBtn',\n"
    . "            chipsId: 'leaseFilterChips',\n"
    . "            tableId: 'leaseTable',\n"
    . "            itemLabel: 'lease(s)',\n"
    . "            searchFields: ['property', 'unit', 'tenant', 'phone'],\n"
    . "            placeholders: {\n"
    . "                all: 'Search property, unit, tenant or phone...',\n"
    . "                property: 'Search by property name...',\n"
    . "                unit: 'Search by unit name...',\n"
    . "                tenant: 'Search by tenant name...',\n"
    . "                phone: 'Search by phone number...'\n"
    . "            },\n"
    . "            chipLabels: { 'Overdue': 'Overdue', 'due': 'Due Soon', 'Up to date': 'Up to date', 'Paid in Advance': 'Paid in Advance' },\n"
    . "            matchChip: function (row, chip) {\n"
    . "                if (chip === 'all') return true;\n"
    . "                if (chip === 'due') return row.dataset.status === 'Due today' || row.dataset.status === 'Due soon';\n"
    . "                return row.dataset.status === chip;\n"
    . "            }\n"
    . "        });\n"
    . "    }\n"
    . "    if (document.getElementById('endedLeaseTable')) {\n"
    . "        initSmartTable({\n"
    . "            inputId: 'endedLeaseSearchInput',\n"
    . "            clearId: 'endedLeaseSearchClear',\n"
    . "            kbdId: 'endedLeaseSearchKbd',\n"
    . "            activeBarId: 'endedLeaseActiveFilterBar',\n"
    . "            countId: 'endedLeaseResultCount',\n"
    . "            tableWrapId: 'endedLeaseTableWrap',\n"
    . "            emptyStateId: 'endedLeaseLiveEmptyState',\n"
    . "            resetBtnId: 'endedLeaseLiveResetBtn',\n"
    . "            tableId: 'endedLeaseTable',\n"
    . "            itemLabel: 'tenant(s)',\n"
    . "            searchFields: ['property', 'unit', 'tenant', 'phone'],\n"
    . "            placeholders: {\n"
    . "                all: 'Search property, unit, tenant or phone...',\n"
    . "                property: 'Search by property name...',\n"
    . "                unit: 'Search by unit name...',\n"
    . "                tenant: 'Search by tenant name...',\n"
    . "                phone: 'Search by phone number...'\n"
    . "            }\n"
    . "        });\n"
    . "    }\n"
    . "});\n"
    . "document.addEventListener('shown.bs.collapse', function (e) {\n"
    . "    var panel = e.target;\n"
    . "    if (!panel.classList.contains('prev-lease-collapse') || panel.dataset.loaded === '1') return;\n"
    . "    var body = panel.querySelector('.accordion-body');\n"
    . "    fetch('lease_payment_history.php?lease_id=' + panel.dataset.leaseId)\n"
    . "        .then(function (res) { return res.text(); })\n"
    . "        .then(function (html) {\n"
    . "            body.innerHTML = html;\n"
    . "            panel.dataset.loaded = '1';\n"
    . "        })\n"
    . "        .catch(function () {\n"
    . "            body.innerHTML = '<div class=\"text-center py-3 text-danger small\">Failed to load payment history.</div>';\n"
    . "        });\n"
    . "});\n"
    . "document.addEventListener('click', function (e) {\n"
    . "    var summary = e.target.closest('.ended-tenant-summary');\n"
    . "    if (!summary) return;\n"
    . "    var target = document.querySelector(summary.dataset.historyTarget);\n"
    . "    if (!target) return;\n"
    . "    var isHidden = target.classList.contains('d-none');\n"
    . "    target.classList.toggle('d-none', !isHidden);\n"
    . "    target.style.display = isHidden ? 'table-row' : '';\n"
    . "    var chevron = summary.querySelector('.ended-chevron');\n"
    . "    if (chevron) {\n"
    . "        chevron.classList.toggle('fa-chevron-down', !isHidden);\n"
    . "        chevron.classList.toggle('fa-chevron-up', isHidden);\n"
    . "    }\n"
    . "});";
page_footer($leasesJs);