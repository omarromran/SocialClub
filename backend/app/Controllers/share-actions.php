<?php
require_once __DIR__ . '/../Models/auth.php';
require_once __DIR__ . '/../Models/recommendation.php';
require_once __DIR__ . '/../Models/recommender.php';
$user = requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) jsonResponse(['error' => 'Invalid request.'], 403);
$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
$recipients = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['recipients'] ?? [])))));
if (!$postId || !$recipients) jsonResponse(['error' => 'Choose at least one person.'], 422);
$db = getDB();
$postQuery = $db->prepare('SELECT p.id,p.user_id,p.content,p.genre,u.username FROM posts p JOIN users u ON u.id=p.user_id WHERE p.id=? AND p.is_removed=0 AND u.status="active"');
$postQuery->execute([$postId]); $post = $postQuery->fetch();
if (!$post || !canViewUserContent((int)$user['id'], (int)$post['user_id'])) jsonResponse(['error' => 'Post not available.'], 404);
$valid = $db->prepare('SELECT id FROM users WHERE id=? AND id<>? AND status="active"');
$message = 'Shared a post from @' . $post['username'] . ': ' . (string)$post['content'] . ' [post #' . $postId . ']';
$insertMessage = $db->prepare('INSERT INTO messages (sender_id,receiver_id,content) VALUES (?,?,?)');
$insertShare = $db->prepare('INSERT INTO shares (user_id,post_id) VALUES (?,?)');
foreach ($recipients as $recipient) {
    $valid->execute([$recipient, $user['id']]);
    if (!$valid->fetchColumn()) continue;
    $insertMessage->execute([$user['id'], $recipient, $message]);
    $insertShare->execute([$user['id'], $postId]);
}
if ((int)$post['user_id'] !== (int)$user['id']) {
    $notification = $db->prepare('INSERT INTO notifications (user_id, type, from_user_id, post_id) VALUES (?, "share", ?, ?)');
    $notification->execute([$post['user_id'], $user['id'], $postId]);
}
updateInterest((int)$user['id'], postTopics($postId), 4); updateGenreScore((int)$user['id'], $post['genre'] ?? null, genreInteractionWeight('share'));
try { updatePersona((int)$user['id'], $postId, 4); } catch (Throwable $e) { error_log('Share recommendation hook: ' . $e->getMessage()); }
jsonResponse(['ok' => true]);
