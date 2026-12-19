<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
$user = requireLogin();
$db = getDB();
$query = $db->prepare('SELECT u.id, u.username, u.avatar FROM users u WHERE u.status = "active" AND u.id <> ? AND u.role <> "admin" ORDER BY u.username ASC LIMIT 100');
$query->execute([$user['id']]);
$targets = $query->fetchAll();
jsonResponse(['targets' => array_map(static fn($row) => ['id' => (int) $row['id'], 'username' => $row['username'], 'avatar' => avatarUrl($row['avatar']), 'name' => $row['username']], $targets)]);
