<?php
/** ADMIN_HELPER - Admin page guard */

require_once __DIR__ . '/../../includes/autoload.php';

function requireAdmin() {
    // Must be logged in
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../auth/login.php?error=admin_access_required');
        exit;
    }
    
    // Must be an admin
    if (!isset($_SESSION['is_admin']) || $_SESSION['is_admin'] != 1) {
        header('Location: ../../index.php?error=admin_only');
        exit;
    }
}
