<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['id_number'])) {
    redirect('tenant_registration.php');
}
csrf_verify();

$id = trim($_POST['id_number']);
$tenant = db_one("SELECT first_name, surname FROM users WHERE id_number = ? AND role = 'tenant'", 's', [$id]);

if (!$tenant) {
    flash('warning', 'Tenant not found.');
} else {
    $properties = (int) db_value("SELECT COUNT(*) FROM properties WHERE tenant_id = ?", 's', [$id]);

    if ($properties > 0) {
        flash('danger', 'Cannot deactivate: this tenant is still assigned to a property. Move them out first.');
    } else {
        try {
            db_exec("UPDATE users SET is_active = 0 WHERE id_number = ? AND role = 'tenant'", 's', [$id]);

            log_activity('tenant_deactivated', $id . ' ' . $tenant['first_name'] . ' ' . $tenant['surname']);
            flash('success', 'Tenant account deactivated successfully.');
        } catch (Throwable $e) {
            flash_exception($e);
        }
    }
}
redirect('tenant_registration.php');
