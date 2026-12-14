<?php
require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
if ($user && $user['role'] === 'admin') {
    redirect('frontend/admin.php');
}
if ($user) {
    redirect('frontend/index.php');
}

redirect('frontend/login.php');
