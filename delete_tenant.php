<?php
require_once 'helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['id_number'])) {
    redirect('tenant_registration.php');
}
csrf_verify();

$id = trim($_POST['id_number']);

try {
    $tenant = db_transaction(function () use ($id) {
        $tenant = db_one(
            "SELECT first_name, surname FROM users WHERE id_number = ? AND role = 'tenant' FOR UPDATE",
            's',
            [$id]
        );
        if (!$tenant) {
            return null;
        }

        $assigned = (int) db_value(
            "SELECT COUNT(*) FROM properties WHERE tenant_id = ? FOR UPDATE",
            's',
            [$id]
        );
        $activeLeases = (int) db_value(
            "SELECT COUNT(*) FROM leases WHERE tenant_id = ? AND status = 'Active' FOR UPDATE",
            's',
            [$id]
        );
        if ($assigned > 0 || $activeLeases > 0) {
            throw new UserError('Cannot deactivate: this tenant is still assigned to a property. Move them out first.');
        }

        db_exec("UPDATE users SET is_active = 0 WHERE id_number = ? AND role = 'tenant'", 's', [$id]);
        return $tenant;
    });

    if (!$tenant) {
        flash('warning', 'Tenant not found.');
    } else {
        log_activity('tenant_deactivated', $id . ' ' . $tenant['first_name'] . ' ' . $tenant['surname']);
        flash('success', 'Tenant account deactivated successfully.');
    }
} catch (Throwable $e) {
    flash_exception($e);
}
redirect('tenant_registration.php');
