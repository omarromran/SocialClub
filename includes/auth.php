<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

function startSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'path' => '/',
    ]);
    session_start();
}

function logoutUser(): void
{
    startSession();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
    }

    session_destroy();
}

function currentUser(): ?array
{
    startSession();

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $query = getDB()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $query->execute([(int) $_SESSION['user_id']]);
    $user = $query->fetch();

    if (!$user || $user['status'] === 'suspended') {
        logoutUser();
        return null;
    }

    return $user;
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        redirect('login.php');
    }

    return $user;
}

function requireAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'admin') {
        header('Location: index.php', true, 403);
        exit;
    }

    return $user;
}
