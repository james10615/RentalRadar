<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_property'])) {
    csrf_verify();
    
    $name = clean($_POST['property_name'] ?? '');
    $unit = clean($_POST['unit_name'] ?? '');
    $type = clean($_POST['property_type'] ?? '');
    $address = clean($_POST['address'] ?? '');
    $size = (float) ($_POST['size'] ?? 0);
    $rent = (float) ($_POST['rent'] ?? 0);
    $deposit = (float) ($_POST['deposit'] ?? 0);

    if ($name === '' || $unit === '' || $type === '' || $address === '') {
        flash_reopen('danger', 'Please fill in all the property details.', 'addPropertyModal');
    } elseif ($rent <= 0 || $deposit < 0 || $size < 0) {
        flash_reopen('danger', 'Rent must be above 0, and size and deposit cannot be negative.', 'addPropertyModal');
    } elseif ((int) db_value("SELECT COUNT(*) FROM properties WHERE property_name = ? AND unit_name = ?", 'ss', [$name, $unit]) > 0) {
        flash_reopen('danger', 'A property with that name and unit already exists.', 'addPropertyModal');
    } else {
        try {
            db_insert(
                "INSERT INTO properties (property_name, unit_name, property_type, address, size, rent, deposit, is_occupied)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'un-occupied')",
                'ssssddd',
                [$name, $unit, $type, $address, $size, $rent, $deposit]
            );
            log_activity('property_added', $name . ' - ' . $unit);
            flash('success', 'Property added successfully.');
            redirect('properties.php');
        } catch (Throwable $e) {
            flash('danger', 'Database error: Could not add property.', 'addPropertyModal');
            flash_exception($e);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_property'])) {
    csrf_verify();
    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $modalId = 'editPropertyModal' . $propertyId;

    $name = clean($_POST['property_name'] ?? '');
    $unit = clean($_POST['unit_name'] ?? '');
    $type = clean($_POST['property_type'] ?? '');
    $address = clean($_POST['address'] ?? '');
    $size = (float) ($_POST['size'] ?? 0);
    $rent = (float) ($_POST['rent'] ?? 0);
    $deposit = (float) ($_POST['deposit'] ?? 0);

    if ($name === '' || $unit === '' || $type === '' || $address === '') {
        flash_reopen('danger', 'Please fill in all required details.', $modalId);
    } elseif ($rent <= 0 || $deposit < 0 || $size < 0) {
        flash_reopen('danger', 'Rent must be above 0, and size/deposit cannot be negative.', $modalId);
    } elseif ((int) db_value("SELECT COUNT(*) FROM properties WHERE property_name = ? AND unit_name = ? AND id <> ?", 'ssi', [$name, $unit, $propertyId]) > 0) {
        flash_reopen('danger', 'Another property already has that name and unit.', $modalId);
    } else {
        try {
            db_exec(
                "UPDATE properties SET property_name = ?, unit_name = ?, property_type = ?, address = ?,
                        size = ?, rent = ?, deposit = ? WHERE id = ?",
                'ssssdddi',
                [$name, $unit, $type, $address, $size, $rent, $deposit, $propertyId]
            );
            flash('success', 'Property updated successfully.');
            log_activity('property_updated', "Updated property ID: $propertyId");
            redirect('properties.php');
        } catch (Throwable $e) {
            flash('danger', 'Database error: Could not update property.', $modalId);
            flash_exception($e);
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_property_id'])) {
    csrf_verify();
    $delete_id = (int) $_POST['delete_property_id'];
    $prop = db_one("SELECT is_occupied, property_name, unit_name FROM properties WHERE id = ?", 'i', [$delete_id]);

    if (!$prop) {
        flash('warning', 'Property not found.');
    } elseif ($prop['is_occupied'] === 'occupied') {
        flash('danger', 'Cannot remove an occupied property. End the tenancy first.');
    } else {
        $activeLeases = (int) db_value("SELECT COUNT(*) FROM leases WHERE property_id = ? AND status = 'Active'", 'i', [$delete_id]);
        if ($activeLeases > 0) {
            flash('danger', 'Cannot remove: this property still has an active lease.');
        } else {
            db_exec("DELETE FROM properties WHERE id = ?", 'i', [$delete_id]);
            flash('success', h($prop['property_name'] . ' - ' . $prop['unit_name']) . ' removed.');
        }
    }
    redirect('properties.php');
}

$search = trim((string) ($_GET['search'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));

$where = ["1=1"];
$params = [];
$types = "";

if ($search !== '') {
    $where[] = "(p.property_name LIKE ? OR p.unit_name LIKE ? OR p.property_type LIKE ? OR CONCAT(u.first_name, ' ', u.surname) LIKE ?)";
    $term = "%$search%";
    array_push($params, $term, $term, $term, $term);
    $types .= "ssss";
}
if ($filterStatus === 'occupied' || $filterStatus === 'un-occupied') {
    $where[] = "p.is_occupied = ?";
    $params[] = $filterStatus;
    $types .= "s";
}
$whereClause = implode(" AND ", $where);

$properties = db_all(
    "SELECT p.*, CONCAT(u.first_name, ' ', u.surname) AS tenant_name
     FROM properties p LEFT JOIN users u ON p.tenant_id = u.id_number
     WHERE $whereClause ORDER BY p.id",
    $types,
    $params
);

page_header('');
?>

<div class="container-fluid px-0">
    <div class="sticky-page-header">
        <div>
            <h4 class="mb-0 fw-bold" style="color: #0f172a;">Property Portfolio</h4>
            <p class="text-muted small mb-0">Manage your units, pricing, and occupancy status.</p>
        </div>
        <button type="button" class="btn btn-primary btn-add" data-bs-toggle="modal" data-bs-target="#addPropertyModal">
            <i class="fas fa-plus me-2"></i>Add New Property
        </button>
    </div>



    <div class="filter-card mb-4">
        <form method="GET" action="properties.php" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label class="form-label small fw-bold">Search Name, Unit, Type or Tenant</label>
                <input type="text" name="search" class="form-control" style="padding: 7px 12px;" placeholder="Search..." value="<?php echo h($search); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Status</label>
                <select name="status" class="form-select" style="padding: 7px 12px;">
                    <option value="">All</option>
                    <option value="occupied" <?php echo selected($filterStatus, 'occupied'); ?>>Occupied</option>
                    <option value="un-occupied" <?php echo selected($filterStatus, 'un-occupied'); ?>>Un-occupied</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <a href="properties.php" class="btn btn-outline-secondary w-100">Reset</a>
            </div>
        </form>
    </div>



    <?php if (count($properties) > 0): ?>
        <div class="card table-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-building me-2 text-primary"></i>Property List</h5>
                <span class="text-muted small"><?php echo count($properties); ?> result(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th class="text-muted">ID</th>
                            <th>Property & Unit</th>
                            <th>Details</th>
                            <th>Pricing</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                         <?php foreach ($properties as $p):
                            $occupied = $p['is_occupied'] === 'occupied'; 
                            $arrears = null;
                            $currentRentDisplay = (float) $p['rent'];
                            if ($occupied) {
                                $activeLeaseId = (int) db_value("SELECT id FROM leases WHERE property_id = ? AND status = 'Active'", 'i', [$p['id']]);
                                $arrears = compute_arrears([
                                    'rent_due_date' => $p['rent_due_date'],
                                    'move_in_date' => $p['move_in_date'],
                                    'lease_id' => $activeLeaseId,
                                    'base_rent' => (float)$p['rent'],
                                ], date('Y-m-d'));
                                $currentRentDisplay = rent_for_cycle($activeLeaseId, $p['rent_due_date'] ?: date('Y-m-d'), (float) $p['rent']);
                            }
                            ?>
                            <tr>
                                <td class="text-muted small"><?php echo (int) $p['id']; ?></td>
                                <td>
                                    <div class="fw-bold"><?php echo h($p['property_name']); ?></div>
                                    <div class="small text-muted"><?php echo h($p['unit_name']); ?></div>
                                </td>
                                <td>
                                    <div class="small"><strong>Type:</strong> <?php echo h($p['property_type']); ?></div>
                                    <div class="small text-muted"><i class="fas fa-map-marker-alt me-1"></i> <?php echo h($p['address']); ?></div>
                                    <div class="small text-muted"><i class="fas fa-expand-arrows-alt me-1"></i> <?php echo h($p['size']); ?> sqft</div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?php echo money($currentRentDisplay); ?>/mo<?php echo ($occupied && (float) $currentRentDisplay !== (float) $p['rent']) ? ' <span class="badge bg-light text-dark border" style="font-size:0.6rem;">Updated</span>' : ''; ?></div>
                                    <div class="small text-muted">Dep: <?php echo money($p['deposit']); ?></div>
                                </td>
                                <td>
                                    <?php if ($occupied): ?>
                                        <span class="badge badge-occupied">Occupied</span>
                                        <?php if (trim((string) $p['tenant_name']) !== ''): ?>
                                            <div class="small mt-1 fw-medium"><?php echo h($p['tenant_name']); ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-unoccupied">Un-occupied</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <button class="btn btn-outline-secondary btn-action" data-bs-toggle="modal" data-bs-target="#editPropertyModal<?php echo $p['id']; ?>">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <form action="properties.php" method="POST" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="delete_property_id" value="<?php echo (int) $p['id']; ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-action"
                                                <?php echo $occupied ? 'disabled title="Cannot delete occupied units"' : 'onclick="return confirm(\'Are you sure you want to delete this unit?\');"'; ?>>
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>

                            <div class="modal fade" id="editPropertyModal<?php echo $p['id']; ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold">Edit Property #<?php echo $p['id']; ?></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                                                                       
                                            <form action="properties.php" method="POST">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="property_id" value="<?php echo (int) $p['id']; ?>">
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Property Name</label>
                                                        <input type="text" class="form-control" name="property_name" value="<?php echo h($p['property_name']); ?>" required>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">Unit Name</label>
                                                        <input type="text" class="form-control" name="unit_name" value="<?php echo h($p['unit_name']); ?>" required>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">Property Type</label>
                                                        <input type="text" class="form-control" name="property_type" value="<?php echo h($p['property_type']); ?>" required>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">Address</label>
                                                        <input type="text" class="form-control" name="address" value="<?php echo h($p['address']); ?>" required>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Size (sqft)</label>
                                                        <input type="number" class="form-control" name="size" step="0.01" value="<?php echo h($p['size']); ?>" required>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Rent</label>
                                                        <div class="input-group">
                                                            <span class="input-group-text">Kshs</span>
                                                            <input type="number" class="form-control" name="rent" step="0.01" value="<?php echo h($p['rent']); ?>" required>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Deposit</label>
                                                        <div class="input-group">
                                                            <span class="input-group-text">Kshs</span>
                                                            <input type="number" class="form-control" name="deposit" step="0.01" value="<?php echo h($p['deposit']); ?>" required>
                                                        </div>
                                                    </div>
                                                </div>

                                                <?php if ($occupied): ?>
                                                    <div class="card mt-4 p-3 bg-light border-0 shadow-sm" style="border-radius:12px;">
                                                        <h6 class="fw-bold mb-3"><i class="fas fa-user-check me-2"></i>Occupancy</h6>
                                                                                                                <div class="row mb-3">
                                                            <div class="col-sm-6">
                                                                <div class="small text-muted">Current Tenant</div>
                                                                <div class="fw-bold"><?php echo h($p['tenant_name']); ?></div>
                                                            </div>
                                                            <div class="col-sm-6">
                                                                <div class="small text-muted">Current Rent</div>
                                                                <div class="fw-bold"><?php echo money($currentRentDisplay); ?></div>
                                                            </div>
                                                        </div>
                                                                                                                <div class="row mb-3">
                                                            <div class="col-sm-6">
                                                                <div class="small text-muted">Balance</div>
                                                                <?php if ($arrears && $arrears['owed'] < -0.004): ?>
                                                                    <div class="fw-bold text-success">
                                                                        Advance: <?php echo money(abs($arrears['owed'])); ?>
                                                                    </div>
                                                                     <div class="small text-muted">For <?php echo date('M Y', strtotime($arrears['next_due'])); ?></div>
                                                                <?php elseif ($arrears && $arrears['owed'] > 0.004): ?>
                                                                    <div class="fw-bold text-danger"><?php echo money($arrears['owed']); ?></div>
                                                                <?php else: ?>
                                                                    <div class="fw-bold text-success">Clear</div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                        <a href="move_out.php" class="btn btn-outline-warning btn-sm rounded-pill px-3">
                                                            <i class="fas fa-door-open me-1"></i> Move Out This Tenant
                                                        </a>
                                                    </div>
                                                <?php endif; ?>

                                                <div class="text-end mt-4">
                                                    <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" name="update_property" class="btn btn-primary px-4">Update Property</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
    <div class="card table-card text-center py-5 text-muted">
        <?php if ($search !== '' || $filterStatus !== ''): ?>
            No properties match your search.
        <?php else: ?>
            No properties found.
        <?php endif; ?>
    </div>
<?php endif; ?>

    <div class="modal fade" id="addPropertyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Add New Property</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    
                    <form action="properties.php" method="POST">
                        <?php echo csrf_field(); ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Property Name</label>
                                <input type="text" class="form-control" name="property_name" maxlength="255" required placeholder="e.g. Sunrise Apartments">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Unit Name/Number</label>
                                <input type="text" class="form-control" name="unit_name" maxlength="255" required placeholder="e.g. Unit A1">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Property Type</label>
                                <input type="text" class="form-control" name="property_type" maxlength="255" placeholder="e.g. 2 Bedroom" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Physical Address</label>
                                <input type="text" class="form-control" name="address" required placeholder="e.g. 123 Main St, Nairobi">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Size (sqft)</label>
                                <input type="number" class="form-control" name="size" step="0.01" min="0" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Monthly Rent</label>
                                <div class="input-group">
                                    <span class="input-group-text">Kshs</span>
                                    <input type="number" class="form-control" name="rent" step="0.01" min="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Security Deposit</label>
                                <div class="input-group">
                                    <span class="input-group-text">Kshs</span>
                                    <input type="number" class="form-control" name="deposit" step="0.01" min="0" required>
                                </div>
                            </div>
                        </div>
                        <div class="text-end mt-4">
                            <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary px-4" name="add_property">Save Property</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php page_footer(); ?>
