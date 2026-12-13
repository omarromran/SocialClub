<?php
require_once __DIR__ . '/../includes/auth.php';

startSession();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid logout request.');
}

logoutUser();
redirect('login.php');
