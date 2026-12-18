<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
$user = requireLogin();
$db = getDB();
$query = $db->prepare('SELECT u.id, u.username, u.avatar, MAX(m.created_at) last_at FROM users u INNER JOIN messages m ON ((m.sender_id = ? AND m.receiver_id = u.id) OR (m.receiver_id = ? AND m.sender_id = u.id)) WHERE u.status = "active" AND u.id <> ? GROUP BY u.id ORDER BY last_at DESC LIMIT 3');
$query->execute([$user['id'], $user['id'], $user['id']]);
$targets = $query->fetchAll();
$seen = array_fill_keys(array_map(static fn($row) => (int) $row['id'], $targets), true);
if (count($targets) < 3) {
    $followQuery = $db->prepare('SELECT DISTINCT u.id, u.username, u.avatar FROM users u INNER JOIN follows f ON ((f.following_id = u.id AND f.follower_id = ?) OR (f.follower_id = u.id AND f.following_id = ?)) WHERE f.status = "accepted" AND u.status = "active" AND u.id <> ? ORDER BY f.created_at DESC LIMIT 10');
    $followQuery->execute([$user['id'], $user['id'], $user['id']]);
    foreach ($followQuery->fetchAll() as $row) { if (!isset($seen[(int) $row['id']])) { $targets[] = $row; $seen[(int) $row['id']] = true; if (count($targets) >= 3) break; } }
}
jsonResponse(['targets' => array_map(static fn($row) => ['id' => (int) $row['id'], 'username' => $row['username'], 'avatar' => $row['avatar']], $targets)]);
