<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();
requireFeature('follow');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid request.');
}

$targetId = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
if (!$targetId || $targetId === (int) $user['id'] || !in_array($action, ['follow', 'unfollow'], true)) {
    http_response_code(400);
    exit('Invalid follow action.');
}

$db = getDB();
$targetQuery = $db->prepare('SELECT id, username FROM users WHERE id = ? AND status = ? LIMIT 1');
$targetQuery->execute([$targetId, 'active']);
$target = $targetQuery->fetch();
if (!$target) {
    http_response_code(404);
    exit('User not found.');
}

if ($action === 'follow') {
    $follow = $db->prepare('INSERT IGNORE INTO follows (follower_id, following_id, status) VALUES (?, ?, ?)');
    $follow->execute([$user['id'], $targetId, 'accepted']);
    if ($follow->rowCount() > 0) {
        $notification = $db->prepare('INSERT INTO notifications (user_id, type, from_user_id) VALUES (?, ?, ?)');
        $notification->execute([$targetId, 'follow', $user['id']]);
    }
} else {
    $unfollow = $db->prepare('DELETE FROM follows WHERE follower_id = ? AND following_id = ?');
    $unfollow->execute([$user['id'], $targetId]);
}

redirect('profile.php?user=' . rawurlencode($target['username']));
