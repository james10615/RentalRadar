<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
    csrf_verify();

    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $category = clean($_POST['category'] ?? '');
    $description = clean($_POST['description'] ?? '');
    $description = $description === '' ? null : substr($description, 0, 255);
    $amount = (float) ($_POST['amount'] ?? 0);
    $expenseDate = clean($_POST['expense_date'] ?? '');

    if (!in_array($category, expense_categories(), true)) {
        flash_reopen('danger', 'Please select a valid category.', 'addExpenseModal');
    } elseif ($amount <= 0) {
        flash_reopen('danger', 'Amount must be above 0.', 'addExpenseModal');
    } elseif (!validate_input($expenseDate, 'date') || $expenseDate > date('Y-m-d')) {
        flash_reopen('danger', 'Please provide a valid date that is not in the future.', 'addExpenseModal');
    } elseif ($propertyId > 0 && (int) db_value("SELECT COUNT(*) FROM properties WHERE id = ?", 'i', [$propertyId]) === 0) {
        flash_reopen('danger', 'Selected property not found.', 'addExpenseModal');
    } else {
        try {
            db_insert(
                "INSERT INTO expenses (property_id, category, description, amount, expense_date, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)",
                'issdss',
                [$propertyId > 0 ? $propertyId : null, $category, $description, $amount, $expenseDate, current_user_id()]
            );
            log_activity('expense_added', $category . ' - ' . money($amount));
            flash('success', 'Expense recorded successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Could not save expense.', 'addExpenseModal');
        }
    }
    redirect('expenses.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_expense_id'])) {
    csrf_verify();
    $delId = (int) $_POST['delete_expense_id'];
    try {
        $deleted = db_transaction(function () use ($delId) {
            $row = db_one(
                "SELECT e.id, e.category, e.description, e.amount, e.expense_date,
                        p.property_name, p.unit_name
                 FROM expenses e
                 LEFT JOIN properties p ON p.id = e.property_id
                 WHERE e.id = ?
                 FOR UPDATE",
                'i',
                [$delId]
            );
            if (!$row) {
                return null;
            }
            $n = db_exec("DELETE FROM expenses WHERE id = ?", 'i', [$delId]);
            return $n > 0 ? $row : null;
        });

        if ($deleted) {
            $unit = !empty($deleted['property_name'])
                ? $deleted['property_name'] . ' - ' . $deleted['unit_name']
                : 'General';
            $desc = trim((string) ($deleted['description'] ?? ''));
            $summary = "Expense #$delId ({$deleted['category']}, " . money($deleted['amount'])
                . ", {$deleted['expense_date']}, $unit"
                . ($desc !== '' ? ", \"$desc\"" : '')
                . ') removed';
            log_activity('expense_deleted', $summary);
            flash('success', 'Expense removed.');
        } else {
            flash('warning', 'Expense not found.');
        }
    } catch (Throwable $e) {
        flash_exception($e);
    }
    redirect('expenses.php');
}

$years = array_map('intval', array_column(db_all("SELECT DISTINCT YEAR(expense_date) AS y FROM expenses ORDER BY y DESC"), 'y'));
$year = isset($_GET['year']) ? (int) $_GET['year'] : (isset($years[0]) ? $years[0] : (int) date('Y'));
$filterProperty = (int) ($_GET['property_id'] ?? 0);
$filterCategory = clean($_GET['category'] ?? '');

$where = ["YEAR(e.expense_date) = ?"];
$params = [$year];
$types = "i";

if ($filterProperty > 0) {
    $where[] = "e.property_id = ?";
    $params[] = $filterProperty;
    $types .= "i";
}
if ($filterCategory !== '') {
    $where[] = "e.category = ?";
    $params[] = $filterCategory;
    $types .= "s";
}
$whereClause = implode(" AND ", $where);
$expenses = db_all(
    "SELECT e.id, e.category, e.description, e.amount, e.expense_date, e.created_at,
            p.property_name, p.unit_name,
            CONCAT(u.first_name, ' ', u.surname) AS recorded_by
     FROM expenses e
     LEFT JOIN properties p ON e.property_id = p.id
     LEFT JOIN users u ON e.created_by = u.id_number
     WHERE $whereClause
     ORDER BY e.expense_date DESC, e.id DESC",
    $types,
    $params
);
$total_count = count($expenses);

$yearlyTotal = (float) db_value("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE YEAR(expense_date) = ?", 'i', [$year]);
$monthlyTotal = (float) db_value(
    "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE MONTH(expense_date) = MONTH(CURRENT_DATE()) AND YEAR(expense_date) = YEAR(CURRENT_DATE())"
);

$allTimeExpenses = (float) db_value("SELECT COALESCE(SUM(amount),0) FROM expenses");
$allTimeRevenue = (float) db_value("SELECT COALESCE(SUM(amount_paid),0) FROM payments p JOIN receipts r ON p.receipt_id = r.id WHERE r.received_by IS NOT NULL");
$netIncome = $allTimeRevenue - $allTimeExpenses;
$byCategory = db_all(
    "SELECT category, COUNT(*) AS cnt, SUM(amount) AS total
     FROM expenses WHERE YEAR(expense_date) = ?
     GROUP BY category ORDER BY total DESC",
    'i',
    [$year]
);

$byProperty = db_all(
    "SELECT COALESCE(p.property_name, 'General / Portfolio-wide') AS property_name,
            p.unit_name,
            SUM(e.amount) AS total, COUNT(*) AS cnt
     FROM expenses e
     LEFT JOIN properties p ON e.property_id = p.id
     WHERE YEAR(e.expense_date) = ?
     GROUP BY e.property_id, p.property_name, p.unit_name
     ORDER BY total DESC",
    'i',
    [$year]
);

$allProperties = db_all("SELECT id, property_name, unit_name FROM properties ORDER BY property_name, unit_name");
ob_start(); ?>
<form method="GET" action="expenses.php" class="m-0">
    <?php if ($filterProperty > 0): ?><input type="hidden" name="property_id"
            value="<?php echo $filterProperty; ?>"><?php endif; ?>
    <?php if ($filterCategory !== ''): ?><input type="hidden" name="category"
            value="<?php echo h($filterCategory); ?>"><?php endif; ?>
    <select name="year" class="form-select tax-header-control tax-year-select" aria-label="Filter by year"
        onchange="this.form.submit()">
        <?php if (!in_array($year, $years, true)): ?>
            <option value="<?php echo (int) $year; ?>" selected><?php echo (int) $year; ?></option>
        <?php endif; ?>
        <?php foreach ($years as $y): ?>
            <option value="<?php echo $y; ?>" <?php echo selected($y, $year); ?>><?php echo $y; ?></option>
        <?php endforeach; ?>
    </select>
</form>
<a href="taxes.php?year=<?php echo (int) $year; ?>" class="btn tax-header-control tax-header-btn no-print">
    <i class="fas fa-calculator text-warning"></i><span>Taxes</span>
</a>
<button type="button" class="btn tax-header-control tax-header-btn-primary no-print" data-bs-toggle="modal"
    data-bs-target="#addExpenseModal">
    <i class="fas fa-plus"></i><span>Add Expense</span>
</button>
<?php
$headerActions = ob_get_clean();

page_header('Expenses', '', [
    'subtitle' => 'Track property costs and see your real net income.',
    'actions' => $headerActions,
]);
?>

<div class="container-fluid px-0">
    <div class="row g-3 g-xl-4 mb-4">
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Expenses This Month</span>
                    <span class="bento-kpi-icon tone-danger"><i class="fas fa-receipt"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value text-danger tabular-nums"><?php echo money($monthlyTotal); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span><?php echo date('F Y'); ?></span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title"><?php echo (int) $year; ?> Total</span>
                    <span class="bento-kpi-icon tone-warning"><i class="fas fa-calendar-alt"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value text-warning tabular-nums"><?php echo money($yearlyTotal); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Across <strong><?php echo count($byCategory); ?></strong>
                        categor<?php echo count($byCategory) === 1 ? 'y' : 'ies'; ?></span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Lifetime Expenses</span>
                    <span class="bento-kpi-icon tone-primary"><i class="fas fa-wallet"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span class="bento-kpi-value tabular-nums"><?php echo money($allTimeExpenses); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>All-time recorded costs</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="bento-kpi h-100">
                <div class="bento-kpi-top">
                    <span class="bento-kpi-title">Net Income (Lifetime)</span>
                    <span class="bento-kpi-icon <?php echo $netIncome >= 0 ? 'tone-success' : 'tone-danger'; ?>"><i
                            class="fas fa-chart-line"></i></span>
                </div>
                <div class="bento-kpi-hero">
                    <span
                        class="bento-kpi-value <?php echo $netIncome >= 0 ? 'text-success' : 'text-danger'; ?> tabular-nums"><?php echo money($netIncome); ?></span>
                </div>
                <div class="bento-kpi-foot">
                    <span>Revenue: <strong><?php echo money($allTimeRevenue); ?></strong></span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="bento-panel p-0 overflow-hidden h-100">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold"><i class="fas fa-tags me-2 text-primary"></i>By Category &mdash;
                            <?php echo (int) $year; ?>
                        </h6>
                        <span
                            class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo count($byCategory); ?>
                            categor<?php echo count($byCategory) === 1 ? 'y' : 'ies'; ?></span>
                    </div>
                </div>
                <?php if (empty($byCategory)): ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:56px;height:56px;">
                            <i class="fas fa-tags text-primary"></i>
                        </div>
                        <h6 class="fw-bold mb-1">No Expenses Yet</h6>
                        <p class="text-muted small mb-0">No expenses recorded for <?php echo (int) $year; ?>.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Count</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($byCategory as $c): ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo h($c['category']); ?></td>
                                        <td class="tabular-nums"><?php echo (int) $c['cnt']; ?></td>
                                        <td class="text-end fw-bold text-danger tabular-nums"><?php echo money($c['total']); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="bento-panel p-0 overflow-hidden h-100">
                <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h6 class="mb-0 fw-bold"><i class="fas fa-building me-2 text-primary"></i>By Property &mdash;
                            <?php echo (int) $year; ?>
                        </h6>
                        <span
                            class="badge bg-primary bg-opacity-10 text-primary rounded-pill"><?php echo count($byProperty); ?>
                            propert<?php echo count($byProperty) === 1 ? 'y' : 'ies'; ?></span>
                    </div>
                </div>
                <?php if (empty($byProperty)): ?>
                    <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                            style="width:56px;height:56px;">
                            <i class="fas fa-building text-primary"></i>
                        </div>
                        <h6 class="fw-bold mb-1">No Expenses Yet</h6>
                        <p class="text-muted small mb-0">No expenses recorded for <?php echo (int) $year; ?>.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Property</th>
                                    <th>Count</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($byProperty as $p): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?php echo h($p['property_name']); ?></div>
                                            <?php if ($p['unit_name']): ?>
                                                <div class="small text-muted"><?php echo h($p['unit_name']); ?></div><?php endif; ?>
                                        </td>
                                        <td class="tabular-nums"><?php echo (int) $p['cnt']; ?></td>
                                        <td class="text-end fw-bold text-danger tabular-nums"><?php echo money($p['total']); ?>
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

    <div class="bento-panel p-0 overflow-hidden" id="expenseRecordsCard">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i class="fas fa-list me-2 text-primary"></i>Expense Records</h6>
                <span class="d-none" id="expResultCount"></span>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                <div class="smart-search-group smart-search-compact">
                    <i class="fas fa-search smart-search-icon"></i>
                    <input type="text" id="expSearchInput" class="smart-search-input"
                        placeholder="Search description, category, property or recorder..." autocomplete="off">
                    <kbd class="smart-search-kbd" id="expSearchKbd" title="Press / to search">/</kbd>
                    <button type="button" class="smart-search-clear d-none" id="expSearchClear" title="Clear search"
                        aria-label="Clear search">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="GET" action="expenses.php#expenseRecordsCard" class="m-0">
                    <input type="hidden" name="year" value="<?php echo (int) $year; ?>">
                    <?php if ($filterCategory !== ''): ?><input type="hidden" name="category"
                            value="<?php echo h($filterCategory); ?>"><?php endif; ?>
                    <select name="property_id" class="form-select rounded-pill w-auto pe-5"
                        style="height:38px; padding-top:0; padding-bottom:0; background-position: right 1rem center;"
                        aria-label="Filter by property" onchange="this.form.submit()">
                        <option value="0">All Properties</option>
                        <?php foreach ($allProperties as $p): ?>
                            <option value="<?php echo (int) $p['id']; ?>" <?php echo selected($filterProperty, $p['id']); ?>>
                                <?php echo h($p['property_name'] . ' - ' . $p['unit_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </div>

        <div class="table-toolbar no-print">
            <div class="filter-chips">
                <?php
                $baseChipQuery = array_filter([
                    'year' => $year,
                    'property_id' => $filterProperty > 0 ? $filterProperty : '',
                ], fn($v) => $v !== '');
                $allCatHref = 'expenses.php?' . http_build_query($baseChipQuery) . '#expenseRecordsCard';
                ?>
                <a href="<?php echo h($allCatHref); ?>"
                    class="filter-chip text-decoration-none <?php echo $filterCategory === '' ? 'active' : ''; ?>">
                    All Categories
                </a>
                <?php foreach (expense_categories() as $c):
                    $cHref = 'expenses.php?' . http_build_query(array_merge($baseChipQuery, ['category' => $c])) . '#expenseRecordsCard';
                    ?>
                    <a href="<?php echo h($cHref); ?>"
                        class="filter-chip text-decoration-none <?php echo $filterCategory === $c ? 'active' : ''; ?>">
                        <?php echo h($c); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php
        $hasActive = ($filterCategory !== '' || $filterProperty > 0);
        if ($hasActive):
            $noCatHref = 'expenses.php?' . http_build_query($baseChipQuery) . '#expenseRecordsCard';
            $noPropHref = 'expenses.php?' . http_build_query(array_filter(['year' => $year, 'category' => $filterCategory], fn($v) => $v !== '')) . '#expenseRecordsCard';
            $propLabel = '';
            if ($filterProperty > 0) {
                foreach ($allProperties as $p) {
                    if ((int) $p['id'] === $filterProperty) {
                        $propLabel = $p['property_name'] . ' - ' . $p['unit_name'];
                        break;
                    }
                }
            }
            ?>
            <div class="active-filter-bar">
                <span class="text-muted fw-semibold">Active:</span>
                <?php if ($filterCategory !== ''): ?>
                    <span class="active-pill">
                        Category: <?php echo h($filterCategory); ?>
                        <a href="<?php echo h($noCatHref); ?>" class="text-decoration-none text-reset fw-bold"
                            aria-label="Remove category filter">&times;</a>
                    </span>
                <?php endif; ?>
                <?php if ($propLabel !== ''): ?>
                    <span class="active-pill">
                        Property: <?php echo h($propLabel); ?>
                        <a href="<?php echo h($noPropHref); ?>" class="text-decoration-none text-reset fw-bold"
                            aria-label="Remove property filter">&times;</a>
                    </span>
                <?php endif; ?>
                <a href="expenses.php?year=<?php echo (int) $year; ?>#expenseRecordsCard"
                    class="btn btn-link btn-sm text-decoration-none p-0 ms-auto">Clear all</a>
            </div>
        <?php endif; ?>

        <?php if (empty($expenses)): ?>
            <?php
            $emptyPropLabel = '';
            if ($filterProperty > 0) {
                foreach ($properties as $p) {
                    if ((int) $p['id'] === $filterProperty) {
                        $emptyPropLabel = $p['property_name'] . ' - ' . $p['unit_name'];
                        break;
                    }
                }
            }
            $catEmptyMeta = [
                'Maintenance' => ['fa-tools', 'warning'],
                'Repairs' => ['fa-wrench', 'warning'],
                'Utilities' => ['fa-bolt', 'info'],
                'Water' => ['fa-tint', 'info'],
                'Electricity' => ['fa-bolt', 'warning'],
                'Taxes' => ['fa-file-invoice-dollar', 'danger'],
                'Insurance' => ['fa-shield-alt', 'success'],
                'Management' => ['fa-user-tie', 'secondary'],
                'Security' => ['fa-lock', 'dark'],
                'Cleaning' => ['fa-broom', 'info'],
                'Internet' => ['fa-wifi', 'primary'],
                'Garbage' => ['fa-trash-alt', 'secondary'],
            ];
            [$emptyIcon, $emptyTone] = $catEmptyMeta[$filterCategory] ?? ['fa-receipt', 'primary'];
            if ($filterCategory !== '' && $filterProperty > 0) {
                $emptyTitle = 'No ' . $filterCategory . ' Expenses';
                $emptyText = 'No ' . strtolower($filterCategory) . ' expenses recorded for ' . ($emptyPropLabel !== '' ? $emptyPropLabel : 'this property') . ' in ' . (int) $year . '.';
            } elseif ($filterCategory !== '') {
                $emptyTitle = 'No ' . $filterCategory . ' Expenses';
                $emptyText = 'No ' . strtolower($filterCategory) . ' expenses recorded in ' . (int) $year . '.';
            } elseif ($filterProperty > 0) {
                $emptyTitle = 'No Property Expenses';
                $emptyText = 'No expenses recorded for ' . ($emptyPropLabel !== '' ? $emptyPropLabel : 'this property') . ' in ' . (int) $year . '.';
            } else {
                $emptyTitle = 'No Expenses Recorded';
                $emptyText = 'Recorded expenses for ' . (int) $year . ' will appear here.';
            }
            ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-<?php echo $emptyTone; ?> bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:56px;height:56px;">
                    <i class="fas <?php echo $emptyIcon; ?> text-<?php echo $emptyTone; ?> fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1"><?php echo h($emptyTitle); ?></h6>
                <p class="text-muted small mb-0"><?php echo h($emptyText); ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive" id="expTableWrap">
                <table class="table table-hover mb-0" id="expensesTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Property</th>
                            <th>Description</th>
                            <th>Recorded By</th>
                            <th class="text-end">Amount</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expenses as $e): ?>
                            <tr data-description="<?php echo h(($e['description'] ?? '') . ' ' . $e['category']); ?>"
                                data-property="<?php echo h($e['property_name'] ? $e['property_name'] . ' ' . $e['unit_name'] : 'General'); ?>"
                                data-recorder="<?php echo h($e['recorded_by'] ?: ''); ?>">
                                <td><?php echo fmt_date($e['expense_date']); ?></td>
                                <td><span class="badge bg-light text-dark border"><?php echo h($e['category']); ?></span></td>
                                <td>
                                    <?php if ($e['property_name']): ?>
                                        <div class="small fw-semibold" data-hl="property">
                                            <?php echo h($e['property_name'] . ' - ' . $e['unit_name']); ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small italic" data-hl="property">General</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted" data-hl="description"><?php echo h($e['description'] ?: '—'); ?>
                                </td>
                                <td class="small" data-hl="recorder"><?php echo h($e['recorded_by'] ?: '—'); ?></td>
                                <td class="text-end fw-bold text-danger"><?php echo money($e['amount']); ?></td>
                                <td class="text-end">
                                    <span data-bs-toggle="tooltip" data-bs-placement="top" title="Delete Expense">
                                        <button type="button" class="btn-icon btn-icon-danger" data-bs-toggle="modal"
                                            data-bs-target="#deleteExpenseModal<?php echo (int) $e['id']; ?>"
                                            aria-label="Delete Expense">
                                            <i class="far fa-trash-alt"></i>
                                        </button>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="expLiveEmptyState">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:52px;height:52px;">
                    <i class="fas fa-search text-primary"></i>
                </div>
                <h6 class="fw-bold mb-1">No Matching Expenses</h6>
                <p class="text-muted small mb-3">No expenses match your search.</p>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="expLiveResetBtn">Clear Search</button>
            </div>
            <?php foreach ($expenses as $e): ?>
                <div class="modal fade" id="deleteExpenseModal<?php echo (int) $e['id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content moveout-modal">
                            <div class="moveout-modal-hero border-bottom">
                                <div class="moveout-hero-icon tone-danger">
                                    <i class="fas fa-receipt"></i>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="moveout-hero-eyebrow">Expense Record</div>
                                    <h5 class="modal-title fw-bold mb-0">Delete Expense</h5>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>

                            <div class="modal-body p-4">
                                <div class="moveout-summary-card mb-3">
                                    <div class="moveout-summary-grid">
                                        <div>
                                            <span class="moveout-meta-label">Category</span>
                                            <span class="moveout-meta-val">
                                                <?php echo h($e['category']); ?>
                                            </span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Amount</span>
                                            <span class="moveout-meta-val">
                                                <?php echo money($e['amount']); ?>
                                            </span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Date</span>
                                            <span class="moveout-meta-val">
                                                <?php echo h(fmt_date($e['expense_date'])); ?>
                                            </span>
                                        </div>
                                        <div>
                                            <span class="moveout-meta-label">Property</span>
                                            <span class="moveout-meta-val">
                                                <?php echo $e['property_name']
                                                    ? h($e['property_name'] . ' - ' . $e['unit_name'])
                                                    : 'General'; ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php if (!empty($e['description'])): ?>
                                        <div class="mt-2 small text-muted">
                                            <strong>Description:</strong>
                                            <?php echo h($e['description']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="moveout-info-strip">
                                    <i class="fas fa-triangle-exclamation"></i>
                                    <span>This expense record will be permanently removed. This action cannot be undone.</span>
                                </div>
                            </div>
                            <form action="expenses.php" method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="delete_expense_id" value="<?php echo (int) $e['id']; ?>">
                                <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-light rounded-pill px-4"
                                        data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-danger rounded-pill px-4 fw-semibold">
                                        <i class="fas fa-trash-alt me-2"></i>Confirm Delete
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="addExpenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="expenses.php" class="modal-content moveout-modal">
            <?php echo csrf_field(); ?>
            <div class="moveout-modal-hero border-bottom">
                <span class="moveout-hero-icon tone-warning"><i class="fas fa-receipt"></i></span>
                <div class="flex-grow-1 min-w-0">
                    <div class="moveout-hero-eyebrow">Expense Tracking</div>
                    <h5 class="modal-title fw-bold mb-0">Record Expense</h5>
                    <div class="small text-muted">Log a property maintenance, utility, or operational cost.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                <?php echo render_modal_flash('addExpenseModal'); ?>
                <div class="moveout-summary-card mb-3">
                    <div class="reg-section-label mt-0"><i class="fas fa-tags"></i> Category &amp; Property</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="exp_category" class="form-label small fw-bold">Category</label>
                            <select id="exp_category" name="category" class="form-select" required>
                                <option value="" disabled selected>Select category...</option>
                                <?php foreach (expense_categories() as $c): ?>
                                    <option value="<?php echo h($c); ?>"><?php echo h($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="exp_property" class="form-label small fw-bold">Property</label>
                            <select id="exp_property" name="property_id" class="form-select">
                                <option value="0">General / Portfolio-wide</option>
                                <?php foreach ($allProperties as $p): ?>
                                    <option value="<?php echo (int) $p['id']; ?>">
                                        <?php echo h($p['property_name'] . ' - ' . $p['unit_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="moveout-summary-card mb-3">
                    <div class="reg-section-label mt-0"><i class="fas fa-money-bill-wave"></i> Amount &amp; Date</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="exp_amount" class="form-label small fw-bold">Amount (Kshs)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white fw-semibold text-muted">Kshs</span>
                                <input type="number" id="exp_amount" name="amount" class="form-control tabular-nums"
                                    step="0.01" min="0.01" required placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="exp_date" class="form-label small fw-bold">Expense Date</label>
                            <input type="date" id="exp_date" name="expense_date" class="form-control tabular-nums"
                                value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="exp_description" class="form-label small fw-bold">
                        Description <span class="text-muted fw-normal">(optional)</span>
                    </label>
                    <textarea id="exp_description" name="description" class="form-control" rows="2" maxlength="255"
                        placeholder="e.g. Plumber callout for unit A1, gate repair, electricity bill..."></textarea>
                </div>
            </div>

            <div class="modal-footer border-top bg-light px-4 py-3 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="add_expense" class="btn btn-primary rounded-pill px-4 fw-bold">
                    <i class="fas fa-plus me-1"></i> Save Expense
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$expensesJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    if (!document.getElementById('expensesTable')) return;
    initSmartTable({
        inputId: 'expSearchInput',
        clearId: 'expSearchClear',
        kbdId: 'expSearchKbd',
        countId: 'expResultCount',
        tableWrapId: 'expTableWrap',
        emptyStateId: 'expLiveEmptyState',
        resetBtnId: 'expLiveResetBtn',
        tableId: 'expensesTable',
        itemLabel: 'expense(s)',
        searchFields: ['description', 'property', 'recorder'],
        placeholders: {
            all: 'Search description, category, property or recorder...'
        }
    });
});
JS;
page_footer($expensesJs);