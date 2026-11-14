<?php
require_once 'helpers.php';

if (empty($_SESSION['id_number'])) {
    redirect('login.php');
}
redirect(current_role() === 'admin' ? 'admin_dashboard.php' : 'tenant_dashboard.php');
