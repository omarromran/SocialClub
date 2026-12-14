<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid request.');
}

$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
if (!$postId || !in_array($action, ['like', 'comment', 'share'], true)) {
    http_response_code(400);
    exit('Invalid post action.');
}

$db = getDB();
$postQuery = $db->prepare('SELECT id, user_id FROM posts WHERE id = ? LIMIT 1');
$postQuery->execute([$postId]);
$post = $postQuery->fetch();
if (!$post) {
    http_response_code(404);
    exit('Post not found.');
}

if ($action === 'like') {
    $likeQuery = $db->prepare('SELECT user_id FROM likes WHERE user_id = ? AND post_id = ? LIMIT 1');
    $likeQuery->execute([$user['id'], $postId]);
    if ($likeQuery->fetch()) {
        $delete = $db->prepare('DELETE FROM likes WHERE user_id = ? AND post_id = ?');
        $delete->execute([$user['id'], $postId]);
    } else {
        $insert = $db->prepare('INSERT INTO likes (user_id, post_id) VALUES (?, ?)');
        $insert->execute([$user['id'], $postId]);
        if ((int) $post['user_id'] !== (int) $user['id']) {
            $notification = $db->prepare('INSERT INTO notifications (user_id, type, from_user_id, post_id) VALUES (?, ?, ?, ?)');
            $notification->execute([$post['user_id'], 'like', $user['id'], $postId]);
        }
    }
}

if ($action === 'comment') {
    $comment = trim($_POST['comment'] ?? '');
    if ($comment === '' || strlen($comment) > 500) {
        http_response_code(422);
        exit('Comments must be between 1 and 500 characters.');
    }
    $insert = $db->prepare('INSERT INTO comments (user_id, post_id, content) VALUES (?, ?, ?)');
    $insert->execute([$user['id'], $postId, $comment]);
    if ((int) $post['user_id'] !== (int) $user['id']) {
        $notification = $db->prepare('INSERT INTO notifications (user_id, type, from_user_id, post_id) VALUES (?, ?, ?, ?)');
        $notification->execute([$post['user_id'], 'comment', $user['id'], $postId]);
    }
}

if ($action === 'share') {
    $insert = $db->prepare('INSERT INTO shares (user_id, post_id) VALUES (?, ?)');
    $insert->execute([$user['id'], $postId]);
}

$returnTo = $_POST['return_to'] ?? '';
if (preg_match('/^post\\.php\\?id=\\d+$/', $returnTo)) {
    redirect($returnTo);
}
redirect('index.php#post-' . $postId);
