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
            flash_exception($e);
        }
    }
    redirect('expenses.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_expense_id'])) {
    csrf_verify();
    $delId = (int) $_POST['delete_expense_id'];
    try {
        $n = db_exec("DELETE FROM expenses WHERE id = ?", 'i', [$delId]);
        if ($n > 0) {
            log_activity('expense_deleted', "Expense #$delId removed");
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

$total_count = (int) db_value(
    "SELECT COUNT(*) FROM expenses e WHERE $whereClause",
    $types,
    $params
);
$pg = paginate($total_count);

$expenses = db_all(
    "SELECT e.id, e.category, e.description, e.amount, e.expense_date, e.created_at,
            p.property_name, p.unit_name,
            CONCAT(u.first_name, ' ', u.surname) AS recorded_by
     FROM expenses e
     LEFT JOIN properties p ON e.property_id = p.id
     LEFT JOIN users u ON e.created_by = u.id_number
     WHERE $whereClause
     ORDER BY e.expense_date DESC, e.id DESC
     LIMIT ? OFFSET ?",
    $types . "ii",
    array_merge($params, [$pg['per'], $pg['offset']])
);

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

$extraStyle = '<style>
    .reg-section-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        font-weight: 700;
        color: #94a3b8;
        margin: 1.25rem 0 0.75rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .reg-section-label:first-of-type { margin-top: 0; }
    .reg-section-label i { font-size: 0.8rem; color: #0d6efd; }
</style>';

page_header('', $extraStyle);
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Expenses</h4>
            <p class="text-muted small mb-0">Track property costs and see your real net income.</p>
        </div>
        <button type="button" class="btn btn-primary px-4 py-2 rounded-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
            <i class="fas fa-plus me-2"></i>Add Expense
        </button>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-danger text-white"><i class="fas fa-receipt"></i></div>
                    <div class="kpi-label">Expenses This Month</div>
                    <div class="kpi-value"><?php echo money($monthlyTotal); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-warning text-dark"><i class="fas fa-calendar-alt"></i></div>
                    <div class="kpi-label"><?php echo (int) $year; ?> Total</div>
                    <div class="kpi-value"><?php echo money($yearlyTotal); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3">
                <div class="card-body">
                    <div class="kpi-icon bg-dark text-white"><i class="fas fa-wallet"></i></div>
                    <div class="kpi-label">Lifetime Expenses</div>
                    <div class="kpi-value"><?php echo money($allTimeExpenses); ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card p-3 border-start border-4 <?php echo $netIncome >= 0 ? 'border-success' : 'border-danger'; ?>">
                <div class="card-body">
                    <div class="kpi-icon <?php echo $netIncome >= 0 ? 'bg-success' : 'bg-danger'; ?> text-white"><i class="fas fa-chart-line"></i></div>
                    <div class="kpi-label">Net Income (Lifetime)</div>
                    <div class="kpi-value <?php echo $netIncome >= 0 ? 'text-success' : 'text-danger'; ?>"><?php echo money($netIncome); ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="filter-card mb-4">
        <form method="GET" action="expenses.php" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Year</label>
                <select name="year" class="form-select" style="padding: 7px 12px;" onchange="this.form.submit()">
                    <?php if (!in_array($year, $years, true)): ?>
                        <option value="<?php echo (int) $year; ?>" selected><?php echo (int) $year; ?></option>
                    <?php endif; ?>
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo selected($y, $year); ?>><?php echo $y; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">Property</label>
                <select name="property_id" class="form-select" style="padding: 7px 12px;" onchange="this.form.submit()">
                    <option value="0">All Properties</option>
                    <?php foreach ($allProperties as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>" <?php echo selected($filterProperty, $p['id']); ?>>
                            <?php echo h($p['property_name'] . ' - ' . $p['unit_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Category</label>
                <select name="category" class="form-select" style="padding: 7px 12px;" onchange="this.form.submit()">
                    <option value="">All Categories</option>
                    <?php foreach (expense_categories() as $c): ?>
                        <option value="<?php echo h($c); ?>" <?php echo selected($filterCategory, $c); ?>><?php echo h($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <a href="expenses.php" class="btn btn-outline-secondary w-100">Reset</a>
            </div>
        </form>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card table-card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fas fa-tags me-2 text-primary"></i>By Category (<?php echo (int) $year; ?>)</h5></div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Category</th><th>Count</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            <?php if (empty($byCategory)): ?>
                                <tr><td colspan="3" class="text-center py-4 text-muted small">No expenses recorded for <?php echo (int) $year; ?>.</td></tr>
                            <?php else: foreach ($byCategory as $c): ?>
                                <tr>
                                    <td class="fw-semibold"><?php echo h($c['category']); ?></td>
                                    <td><?php echo (int) $c['cnt']; ?></td>
                                    <td class="text-end fw-bold text-danger"><?php echo money($c['total']); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card table-card h-100">
                <div class="card-header"><h5 class="mb-0"><i class="fas fa-building me-2 text-primary"></i>By Property (<?php echo (int) $year; ?>)</h5></div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Property</th><th>Count</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            <?php if (empty($byProperty)): ?>
                                <tr><td colspan="3" class="text-center py-4 text-muted small">No expenses recorded for <?php echo (int) $year; ?>.</td></tr>
                            <?php else: foreach ($byProperty as $p): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo h($p['property_name']); ?></div>
                                        <?php if ($p['unit_name']): ?><div class="small text-muted"><?php echo h($p['unit_name']); ?></div><?php endif; ?>
                                    </td>
                                    <td><?php echo (int) $p['cnt']; ?></td>
                                    <td class="text-end fw-bold text-danger"><?php echo money($p['total']); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card table-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-list me-2 text-primary"></i>Expense Records</h5>
            <span class="text-muted small"><?php echo $total_count; ?> record(s)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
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
                    <?php if (empty($expenses)): ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted">No expenses match these filters.</td></tr>
                    <?php else: foreach ($expenses as $e): ?>
                        <tr>
                            <td><?php echo fmt_date($e['expense_date']); ?></td>
                            <td><span class="badge bg-light text-dark border"><?php echo h($e['category']); ?></span></td>
                            <td>
                                <?php if ($e['property_name']): ?>
                                    <div class="small fw-semibold"><?php echo h($e['property_name'] . ' - ' . $e['unit_name']); ?></div>
                                <?php else: ?>
                                    <span class="text-muted small italic">General</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?php echo h($e['description'] ?: '—'); ?></td>
                            <td class="small"><?php echo h($e['recorded_by'] ?: '—'); ?></td>
                            <td class="text-end fw-bold text-danger"><?php echo money($e['amount']); ?></td>
                            <td class="text-end">
                                <form action="expenses.php" method="POST" class="d-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="delete_expense_id" value="<?php echo (int) $e['id']; ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3"
                                        onclick="return confirm('Remove this expense record?');">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php echo pagination_html($pg); ?>
</div>

<div class="modal fade" id="addExpenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-receipt me-2 text-primary"></i>Record Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?php echo render_modal_flash('addExpenseModal'); ?>
                <form method="POST" action="expenses.php">
                    <?php echo csrf_field(); ?>

                    <div class="reg-section-label"><i class="fas fa-tags"></i> Category &amp; Property</div>
                    <div class="row g-3 mb-2">
                        <div class="col-md-6">
                            <label for="exp_category" class="form-label">Category</label>
                            <select id="exp_category" name="category" class="form-select" required>
                                <option value="" disabled selected>Select category...</option>
                                <?php foreach (expense_categories() as $c): ?>
                                    <option value="<?php echo h($c); ?>"><?php echo h($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="exp_property" class="form-label">Property</label>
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

                    <div class="reg-section-label"><i class="fas fa-money-bill-wave"></i> Amount &amp; Date</div>
                    <div class="row g-3 mb-2">
                        <div class="col-md-6">
                            <label for="exp_amount" class="form-label">Amount (Kshs)</label>
                            <div class="input-group">
                                <span class="input-group-text">Kshs</span>
                                <input type="number" id="exp_amount" name="amount" class="form-control" step="0.01" min="0.01" required placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="exp_date" class="form-label">Expense Date</label>
                            <input type="date" id="exp_date" name="expense_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="exp_description" class="form-label">Description</label>
                        <textarea id="exp_description" name="description" class="form-control" rows="2" maxlength="255" placeholder="Optional - e.g. Plumber callout for unit A1"></textarea>
                    </div>

                    <div class="text-end mt-4">
                        <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_expense" class="btn btn-primary px-4 fw-bold">
                            <i class="fas fa-plus me-2"></i>Save Expense
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>