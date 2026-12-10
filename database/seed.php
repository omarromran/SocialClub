<?php
require_once __DIR__ . '/../config/db.php';

$db = getDB();
$adminCheck = $db->prepare("SELECT id FROM users WHERE role = ? LIMIT 1");
$adminCheck->execute(['admin']);

if ($adminCheck->fetch()) {
    exit('Seed refused: an admin user already exists.');
}

$features = [
    'messaging',
    'comments',
    'sharing',
    'likes',
    'video_upload',
    'notifications',
    'recommendations',
];

try {
    $db->beginTransaction();

    $featureInsert = $db->prepare(
        'INSERT INTO features (name, is_enabled) VALUES (?, ?) '
        . 'ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled)'
    );
    foreach ($features as $feature) {
        $featureInsert->execute([$feature, 1]);
    }

    $userInsert = $db->prepare(
        'INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)'
    );
    $userInsert->execute([
        'admin',
        'admin@socialclub.test',
        password_hash('Admin@123', PASSWORD_DEFAULT),
        'admin',
    ]);

    $db->commit();
    echo 'Seed complete: admin user and default features created.';
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo 'Seed failed. Please check the database setup.';
}
