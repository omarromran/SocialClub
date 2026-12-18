<?php
require_once __DIR__ . '/../Models/auth.php';
require_once __DIR__ . '/../Models/security.php';

$admin = requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid security request.');
}

$db = getDB();
$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'password_change_lock') {
        $enabled = filter_var($_POST['enabled'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1]]);
        $days = filter_var($_POST['days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
        if ($enabled === false || $days === false) {
            throw new RuntimeException('Choose a valid password lock setting.');
        }
        $db->prepare('UPDATE security_controls SET password_change_lock_enabled = ?, password_change_lock_days = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1')->execute([$enabled, $days, $admin['id']]);
        startSession();
        $_SESSION['admin_flash'] = ['message' => $enabled ? "Password changes are locked for {$days} day(s) after a password update." : 'Password change lock disabled.', 'error' => false];
        redirect('admin.php#notice');
    }

    if ($action === 'login_lock') {
        $enabled = filter_var($_POST['enabled'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1]]);
        if ($enabled === false) {
            throw new RuntimeException('Choose a valid login lock setting.');
        }
        $db->prepare('UPDATE security_controls SET login_disabled = ?, session_generation = session_generation + 1, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1')->execute([$enabled, $admin['id']]);
        if ($enabled) {
            logoutUser();
            redirect('login.php');
        }
        startSession();
        $_SESSION['admin_flash'] = ['message' => 'Login lock disabled. You can sign in again.', 'error' => false];
        redirect('admin.php#notice');
    }

    throw new RuntimeException('Unknown security action.');
} catch (Throwable $error) {
    startSession();
    $_SESSION['admin_flash'] = ['message' => $error instanceof RuntimeException ? $error->getMessage() : 'The security setting could not be updated.', 'error' => true];
    redirect('admin.php#notice');
}
