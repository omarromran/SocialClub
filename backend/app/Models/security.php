<?php
require_once __DIR__ . '/../../config/db.php';

function securityControls(): array
{
    static $controls;
    if ($controls !== null) {
        return $controls;
    }

    $query = getDB()->query('SELECT * FROM security_controls WHERE id = 1 LIMIT 1');
    $controls = $query->fetch() ?: [
        'password_change_lock_enabled' => 0,
        'password_change_lock_days' => 7,
        'login_disabled' => 0,
        'session_generation' => 1,
    ];
    return $controls;
}

function passwordChangeLocked(array $user): bool
{
    $controls = securityControls();
    if (empty($controls['password_change_lock_enabled']) || empty($user['password_changed_at'])) {
        return false;
    }

    $days = max(1, (int) $controls['password_change_lock_days']);
    return strtotime((string) $user['password_changed_at']) >= strtotime('-' . $days . ' days');
}

function sessionGeneration(): int
{
    return max(1, (int) (securityControls()['session_generation'] ?? 1));
}
