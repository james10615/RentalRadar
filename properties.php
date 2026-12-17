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
            error_log('RentalRadar add property failed: ' . $e->getMessage());
            flash('danger', 'Database error: Could not add property.', 'addPropertyModal');
        }
    }
    redirect('properties.php');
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
            error_log('RentalRadar update property failed: ' . $e->getMessage());
            flash('danger', 'Database error: Could not update property.', $modalId);
        }
    }
    redirect('properties.php');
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
        $leaseCount = (int) db_value("SELECT COUNT(*) FROM leases WHERE property_id = ?", 'i', [$delete_id]);
        if ($leaseCount > 0) {
            flash('danger', 'Cannot remove: this property has lease history (deposits, payments, or maintenance records).');
        } else {
            db_exec("DELETE FROM properties WHERE id = ?", 'i', [$delete_id]);
            flash('success', $prop['property_name'] . ' - ' . $prop['unit_name'] . ' removed.');
        }
    }
    redirect('properties.php');
}

$properties = db_all(
    "SELECT p.*, CONCAT(u.first_name, ' ', u.surname) AS tenant_name,
            l.id AS active_lease_id,
            (SELECT COUNT(*) FROM leases lh WHERE lh.property_id = p.id) AS lease_count
     FROM properties p
     LEFT JOIN users u ON p.tenant_id = u.id_number
     LEFT JOIN leases l ON l.property_id = p.id AND l.status = 'Active'
     ORDER BY p.id"
);

page_header('Property Portfolio', '', [
    'subtitle' => 'Manage your units, pricing, and occupancy status.',
    'actions' => '<button type="button" class="btn tax-header-control tax-header-btn-primary no-print" data-bs-toggle="modal" data-bs-target="#addPropertyModal">'
        . '<i class="fas fa-plus"></i><span>Add New Property</span></button>',
]);
?>

<div class="container-fluid px-0">

    <?php
    $totalCount = count($properties);
    $occupiedCount = 0;
    $unoccupiedCount = 0;
    $arrearsCount = 0;
    $today = date('Y-m-d');

    foreach ($properties as &$p) {
        $p['_occupied'] = $p['is_occupied'] === 'occupied';
        $p['_arrears'] = null;
        $p['_current_rent'] = (float) $p['rent'];
        if ($p['_occupied'] && !empty($p['active_lease_id'])) {
            $lid = (int) $p['active_lease_id'];
            $p['_arrears'] = compute_arrears([
                'rent_due_date' => $p['rent_due_date'],
                'move_in_date' => $p['move_in_date'],
                'lease_id' => $lid,
                'base_rent' => (float) $p['rent'],
            ], $today);
            $p['_current_rent'] = rent_for_cycle($lid, $p['rent_due_date'] ?: $today, (float) $p['rent']);
        }
        $p['_has_arrears'] = $p['_occupied'] && $p['_arrears'] && $p['_arrears']['owed'] > 0.004;

        if ($p['_occupied']) {
            $occupiedCount++;
        } else {
            $unoccupiedCount++;
        }
        if ($p['_has_arrears']) {
            $arrearsCount++;
        }
    }
    unset($p);
    ?>

    <div class="bento-panel p-0 overflow-hidden">
        <div class="bento-panel-head px-4 pt-3 pb-3 border-bottom mb-0 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold"><i class="fas fa-building me-2 text-primary"></i>Property List</h6>
                <span class="d-none" id="propResultCount"></span>
            </div>

            <?php if ($totalCount > 0): ?>
                <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 no-print">
                    <form id="propSearchForm" class="m-0">
                        <div class="smart-search-group smart-search-compact">
                            <i class="fas fa-search smart-search-icon"></i>
                            <input type="text" id="propSearchInput" class="smart-search-input"
                                placeholder="Search property, unit, type, address or tenant..." autocomplete="off">
                            <kbd class="smart-search-kbd" id="propSearchKbd" title="Press / to search">/</kbd>
                            <button type="button" class="smart-search-clear d-none" id="propSearchClear"
                                title="Clear search" aria-label="Clear search">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </form>

                    <div class="filter-chips seg-glide-tabs" id="propFilterChips">
                        <span class="seg-glide" aria-hidden="true"></span>
                        <button type="button" class="filter-chip active" data-chip="all">
                            All <span class="filter-chip-count"><?php echo $totalCount; ?></span>
                        </button>
                        <button type="button" class="filter-chip" data-chip="occupied">
                            Occupied <span class="filter-chip-count"><?php echo $occupiedCount; ?></span>
                        </button>
                        <button type="button" class="filter-chip" data-chip="unoccupied">
                            Un-occupied <span class="filter-chip-count"><?php echo $unoccupiedCount; ?></span>
                        </button>
                        <button type="button" class="filter-chip" data-chip="arrears">
                            In Arrears <span class="filter-chip-count"><?php echo $arrearsCount; ?></span>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="active-filter-bar d-none no-print" id="propActiveFilterBar"></div>

        <?php if ($totalCount > 0): ?>
            <div class="table-responsive" id="propTableWrap">
                <table class="table table-hover mb-0" id="propTable">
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
                            $occupied = $p['_occupied'];
                            $arrears = $p['_arrears'];
                            $currentRentDisplay = $p['_current_rent'];
                            $tenantName = trim((string) $p['tenant_name']);
                            ?>
                            <tr data-property="<?php echo h($p['property_name']); ?>"
                                data-unit="<?php echo h($p['unit_name']); ?>" data-type="<?php echo h($p['property_type']); ?>"
                                data-address="<?php echo h($p['address']); ?>" data-tenant="<?php echo h($tenantName); ?>"
                                data-occupied="<?php echo $occupied ? '1' : '0'; ?>"
                                data-arrears="<?php echo $p['_has_arrears'] ? '1' : '0'; ?>">
                                <td class="text-muted small"><?php echo (int) $p['id']; ?></td>
                                <td>
                                    <div class="fw-bold" data-hl="property"><?php echo h($p['property_name']); ?></div>
                                    <div class="small text-muted" data-hl="unit"><?php echo h($p['unit_name']); ?></div>
                                </td>
                                <td>
                                    <div class="small"><strong>Type:</strong> <span
                                            data-hl="type"><?php echo h($p['property_type']); ?></span></div>
                                    <div class="small text-muted"><i class="fas fa-map-marker-alt me-1"></i> <span
                                            data-hl="address"><?php echo h($p['address']); ?></span></div>
                                    <div class="small text-muted"><i class="fas fa-expand-arrows-alt me-1"></i>
                                        <?php echo h($p['size']); ?> sqft</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <?php echo money($currentRentDisplay); ?>/mo<?php echo ($occupied && (float) $currentRentDisplay !== (float) $p['rent']) ? ' <span class="badge bg-light text-dark border" style="font-size:0.6rem;">Updated</span>' : ''; ?>
                                    </div>
                                    <div class="small text-muted">Dep: <?php echo money($p['deposit']); ?></div>
                                </td>
                                <td>
                                    <?php if ($occupied): ?>
                                        <span class="badge badge-occupied">Occupied</span>
                                        <?php if ($tenantName !== ''): ?>
                                            <div class="small mt-1 fw-medium" data-hl="tenant"><?php echo h($tenantName); ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-unoccupied">Un-occupied</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end align-items-center gap-1">
                                        <span data-bs-toggle="tooltip" data-bs-placement="top" title="Edit">
                                            <button type="button" class="btn-icon btn-icon-warning" data-bs-toggle="modal"
                                                data-bs-target="#editPropertyModal<?php echo (int) $p['id']; ?>"
                                                aria-label="Edit">
                                                <i class="fas fa-pen"></i>
                                            </button>
                                        </span>
                                        <?php if ($occupied || (int) $p['lease_count'] > 0): ?>
                                            <?php $deleteBlockMsg = $occupied ? 'Cannot delete occupied units' : 'Cannot delete units with lease history'; ?>
                                            <span data-bs-toggle="tooltip" data-bs-placement="top"
                                                title="<?php echo $deleteBlockMsg; ?>">
                                                <span class="btn-icon disabled" aria-disabled="true"
                                                    aria-label="<?php echo $deleteBlockMsg; ?>">
                                                    <i class="far fa-trash-alt"></i>
                                                </span>
                                            </span>
                                        <?php else: ?>
                                            <span data-bs-toggle="tooltip" data-bs-placement="top" title="Delete">
                                                <button type="button" class="btn-icon btn-icon-danger" data-bs-toggle="modal"
                                                    data-bs-target="#deletePropertyModal<?php echo (int) $p['id']; ?>"
                                                    aria-label="Delete">
                                                    <i class="far fa-trash-alt"></i>
                                                </button>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-none flex-column align-items-center justify-content-center text-center py-5 px-3"
                id="propLiveEmptyState">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    id="propLiveEmptyIconWrap" style="width:64px;height:64px;">
                    <i class="fas fa-search text-primary fa-lg" id="propLiveEmptyIcon"></i>
                </div>
                <h6 class="fw-bold mb-1" id="propLiveEmptyTitle">No Matching Properties</h6>
                <p class="text-muted small mb-3" id="propLiveEmptyText">No properties match your active search or filter criteria.</p>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="propLiveResetBtn">Clear Filters</button>
            </div>
        <?php else: ?>
            <div class="d-flex flex-column align-items-center justify-content-center text-center py-5 px-3">
                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center mb-3"
                    style="width:64px;height:64px;">
                    <i class="fas fa-building text-primary fa-lg"></i>
                </div>
                <h6 class="fw-bold mb-1">No Properties Found</h6>
                <p class="text-muted small mb-3">Add your first property unit to start managing rentals.</p>
            </div>
        <?php endif; ?>
    </div>
    <?php foreach ($properties as $p):
        $occupied = $p['_occupied'];
        $arrears = $p['_arrears'];
        $currentRentDisplay = $p['_current_rent'];
        ?>
        <div class="modal fade" id="editPropertyModal<?php echo $p['id']; ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold"><i class="fas fa-building me-2 text-primary"></i>Edit Property
                            #<?php echo $p['id']; ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <?php echo render_modal_flash('editPropertyModal' . $p['id']); ?>
                        <form action="properties.php" method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="property_id" value="<?php echo (int) $p['id']; ?>">

                            <div class="reg-section-label"><i class="fas fa-building"></i> Property Identity</div>
                            <div class="row g-3 mb-2">
                                <div class="col-md-6">
                                    <label for="e_property_name_<?php echo $p['id']; ?>" class="form-label">Property
                                        Name</label>
                                    <input type="text" id="e_property_name_<?php echo $p['id']; ?>" class="form-control"
                                        name="property_name" value="<?php echo h($p['property_name']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="e_unit_name_<?php echo $p['id']; ?>" class="form-label">Unit Name</label>
                                    <input type="text" id="e_unit_name_<?php echo $p['id']; ?>" class="form-control"
                                        name="unit_name" value="<?php echo h($p['unit_name']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="e_property_type_<?php echo $p['id']; ?>" class="form-label">Property
                                        Type</label>
                                    <input type="text" id="e_property_type_<?php echo $p['id']; ?>" class="form-control"
                                        name="property_type" value="<?php echo h($p['property_type']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="e_address_<?php echo $p['id']; ?>" class="form-label">Address</label>
                                    <input type="text" id="e_address_<?php echo $p['id']; ?>" class="form-control"
                                        name="address" value="<?php echo h($p['address']); ?>" required>
                                </div>
                            </div>

                            <div class="reg-section-label"><i class="fas fa-sack-dollar"></i> Size &amp; Pricing</div>
                            <div class="row g-3 mb-2">
                                <div class="col-md-4">
                                    <label for="e_size_<?php echo $p['id']; ?>" class="form-label">Size (sqft)</label>
                                    <input type="number" id="e_size_<?php echo $p['id']; ?>" class="form-control"
                                        name="size" step="0.01" min="0" value="<?php echo h($p['size']); ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="e_rent_<?php echo $p['id']; ?>" class="form-label">Rent</label>
                                    <div class="input-group">
                                        <span class="input-group-text">Kshs</span>
                                        <input type="number" id="e_rent_<?php echo $p['id']; ?>" class="form-control"
                                            name="rent" step="0.01" min="0.01" value="<?php echo h($p['rent']); ?>"
                                            required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label for="e_deposit_<?php echo $p['id']; ?>" class="form-label">Deposit</label>
                                    <div class="input-group">
                                        <span class="input-group-text">Kshs</span>
                                        <input type="number" id="e_deposit_<?php echo $p['id']; ?>" class="form-control"
                                            name="deposit" step="0.01" min="0" value="<?php echo h($p['deposit']); ?>"
                                            required>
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
                                                <div class="small text-muted">For
                                                    <?php echo date('M Y', strtotime($arrears['next_due'])); ?>
                                                </div>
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
                                <button type="submit" name="update_property" class="btn btn-primary px-4">Update
                                    Property</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php if (!$occupied && (int) $p['lease_count'] === 0): ?>
            <div class="modal fade" id="deletePropertyModal<?php echo (int) $p['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content moveout-modal">
                        <div class="moveout-modal-hero border-bottom">
                            <div class="moveout-hero-icon tone-danger">
                                <i class="fas fa-building-circle-xmark"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="moveout-hero-eyebrow">Property</div>
                                <h5 class="modal-title fw-bold mb-0">Delete Property</h5>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body p-4">
                            <div class="moveout-summary-card mb-3">
                                <div class="moveout-summary-grid">
                                    <div>
                                        <span class="moveout-meta-label">Property</span>
                                        <span class="moveout-meta-val">
                                            <?php echo h($p['property_name']); ?>
                                        </span>
                                    </div>
                                    <div>
                                        <span class="moveout-meta-label">Unit</span>
                                        <span class="moveout-meta-val">
                                            <?php echo h($p['unit_name']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="moveout-info-strip">
                                <i class="fas fa-triangle-exclamation"></i>
                                <span>This unit will be permanently removed. This action cannot be undone.</span>
                            </div>
                        </div>

                        <form action="properties.php" method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="delete_property_id" value="<?php echo (int) $p['id']; ?>">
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
        <?php endif; ?>
    <?php endforeach; ?>

    <div class="modal fade" id="addPropertyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fas fa-building-circle-check me-2 text-primary"></i>Add
                        New Property</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php echo render_modal_flash('addPropertyModal'); ?>
                    <form action="properties.php" method="POST">
                        <?php echo csrf_field(); ?>

                        <div class="reg-section-label"><i class="fas fa-building"></i> Property Identity</div>
                        <div class="row g-3 mb-2">
                            <div class="col-md-6">
                                <label for="p_property_name" class="form-label">Property Name</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i
                                            class="fas fa-signature text-muted"></i></span>
                                    <input type="text" id="p_property_name" class="form-control border-start-0 ps-0"
                                        name="property_name" maxlength="255" required
                                        placeholder="e.g. Sunrise Apartments">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="p_unit_name" class="form-label">Unit Name/Number</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i
                                            class="fas fa-door-closed text-muted"></i></span>
                                    <input type="text" id="p_unit_name" class="form-control border-start-0 ps-0"
                                        name="unit_name" maxlength="255" required placeholder="e.g. Unit A1">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="p_property_type" class="form-label">Property Type</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i
                                            class="fas fa-house text-muted"></i></span>
                                    <input type="text" id="p_property_type" class="form-control border-start-0 ps-0"
                                        name="property_type" maxlength="255" placeholder="e.g. 2 Bedroom" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="p_address" class="form-label">Physical Address</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i
                                            class="fas fa-map-marker-alt text-muted"></i></span>
                                    <input type="text" id="p_address" class="form-control border-start-0 ps-0"
                                        name="address" required placeholder="e.g. 123 Main St, Nairobi">
                                </div>
                            </div>
                        </div>

                        <div class="reg-section-label"><i class="fas fa-sack-dollar"></i> Size &amp; Pricing</div>
                        <div class="row g-3 mb-2">
                            <div class="col-md-4">
                                <label for="p_size" class="form-label">Size (sqft)</label>
                                <input type="number" id="p_size" class="form-control" name="size" step="0.01" min="0"
                                    required>
                            </div>
                            <div class="col-md-4">
                                <label for="p_rent" class="form-label">Monthly Rent</label>
                                <div class="input-group">
                                    <span class="input-group-text">Kshs</span>
                                    <input type="number" id="p_rent" class="form-control" name="rent" step="0.01"
                                        min="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label for="p_deposit" class="form-label">Security Deposit</label>
                                <div class="input-group">
                                    <span class="input-group-text">Kshs</span>
                                    <input type="number" id="p_deposit" class="form-control" name="deposit" step="0.01"
                                        min="0" required>
                                </div>
                            </div>
                        </div>

                        <div class="text-end mt-4">
                            <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary px-4 fw-bold" name="add_property">
                                <i class="fas fa-plus me-2"></i>Add Property
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$propSearchJs = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    initSmartTable({
        inputId: 'propSearchInput',
        clearId: 'propSearchClear',
        kbdId: 'propSearchKbd',
        activeBarId: 'propActiveFilterBar',
        countId: 'propResultCount',
        tableWrapId: 'propTableWrap',
        emptyStateId: 'propLiveEmptyState',
        resetBtnId: 'propLiveResetBtn',
        chipsId: 'propFilterChips',
        tableId: 'propTable',
        itemLabel: 'unit(s)',
        searchFields: ['property', 'unit', 'type', 'address', 'tenant'],
        placeholders: {
            all: 'Search property, unit, type, address or tenant...'
        },
        chipLabels: {
            occupied: 'Occupied',
            unoccupied: 'Un-occupied',
            arrears: 'In Arrears'
        },
        matchChip: function (row, chip) {
            if (chip === 'occupied') return row.dataset.occupied === '1';
            if (chip === 'unoccupied') return row.dataset.occupied === '0';
            if (chip === 'arrears') return row.dataset.arrears === '1';
            return true;
        }
    });

    var propEmptyStates = {
        search: {
            wrapClass: 'bg-primary bg-opacity-10',
            iconClass: 'fas fa-search text-primary fa-lg',
            title: 'No Matching Properties',
            text: 'No properties match your active search or filter criteria.',
            showReset: true
        },
        all: {
            wrapClass: 'bg-primary bg-opacity-10',
            iconClass: 'fas fa-building text-primary fa-lg',
            title: 'No Properties Found',
            text: 'Add your first property unit to start managing rentals.',
            showReset: false
        },
        occupied: {
            wrapClass: 'bg-success bg-opacity-10',
            iconClass: 'fas fa-house-user text-success fa-lg',
            title: 'No Occupied Units',
            text: 'There are currently no occupied property units.',
            showReset: false
        },
        unoccupied: {
            wrapClass: 'bg-info bg-opacity-10',
            iconClass: 'fas fa-door-open text-info fa-lg',
            title: 'No Vacant Units',
            text: 'All your property units are currently occupied.',
            showReset: false
        },
        arrears: {
            wrapClass: 'bg-success bg-opacity-10',
            iconClass: 'fas fa-check-circle text-success fa-lg',
            title: 'No Units in Arrears',
            text: 'All occupied units are up to date with rent.',
            showReset: false
        }
    };

    var propSearchInput = document.getElementById('propSearchInput');
    var propChipsWrap = document.getElementById('propFilterChips');
    var propSearchClear = document.getElementById('propSearchClear');
    var propActiveBar = document.getElementById('propActiveFilterBar');
    var propIconWrap = document.getElementById('propLiveEmptyIconWrap');
    var propIcon = document.getElementById('propLiveEmptyIcon');
    var propTitle = document.getElementById('propLiveEmptyTitle');
    var propText = document.getElementById('propLiveEmptyText');
    var propResetBtn = document.getElementById('propLiveResetBtn');

    function updatePropEmptyState() {
        var hasSearch = propSearchInput && propSearchInput.value.trim() !== '';
        var activeChipEl = propChipsWrap ? propChipsWrap.querySelector('.filter-chip.active') : null;
        var key = hasSearch ? 'search' : (activeChipEl ? activeChipEl.dataset.chip : 'all');
        var cfg = propEmptyStates[key] || propEmptyStates.all;

        if (propIconWrap) {
            propIconWrap.className = 'rounded-circle d-flex align-items-center justify-content-center mb-3 ' + cfg.wrapClass;
        }
        if (propIcon) propIcon.className = cfg.iconClass;
        if (propTitle) propTitle.textContent = cfg.title;
        if (propText) {
            propText.textContent = cfg.text;
            propText.className = 'text-muted small ' + (cfg.showReset ? 'mb-3' : 'mb-0');
        }
        if (propResetBtn) {
            propResetBtn.classList.toggle('d-none', !cfg.showReset);
        }
    }

    if (propSearchInput) {
        propSearchInput.addEventListener('input', function () {
            setTimeout(updatePropEmptyState, 90);
        });
    }
    if (propChipsWrap) {
        propChipsWrap.addEventListener('click', function (e) {
            if (e.target.closest('.filter-chip')) {
                setTimeout(updatePropEmptyState, 0);
            }
        });
    }
    if (propSearchClear) {
        propSearchClear.addEventListener('click', function () {
            setTimeout(updatePropEmptyState, 0);
        });
    }
    if (propActiveBar) {
        propActiveBar.addEventListener('click', function (e) {
            if (e.target.closest('[data-clear]')) {
                setTimeout(updatePropEmptyState, 0);
            }
        });
    }
    if (propResetBtn) {
        propResetBtn.addEventListener('click', function () {
            setTimeout(updatePropEmptyState, 0);
        });
    }

    updatePropEmptyState();
});
JS;
page_footer($propSearchJs);
?>