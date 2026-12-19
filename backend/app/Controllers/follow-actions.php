<?php
require_once __DIR__ . '/../Models/auth.php';
require_once __DIR__ . '/../Models/recommendation.php';
require_once __DIR__ . '/../Models/recommender.php';
$user = requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) { http_response_code(403); exit('Invalid request.'); }
requireFeature('follow');
$db = getDB(); $action = (string) ($_POST['action'] ?? ''); $targetId = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);
$ajax = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || ($_POST['ajax'] ?? '') === '1';
$fail = static function (string $message, int $code = 400) use ($ajax): void { if ($ajax) jsonResponse(['error' => $message], $code); http_response_code($code); exit($message); };
if (!$targetId || $targetId === (int) $user['id'] || !in_array($action, ['follow','unfollow','cancel_request','accept_request','reject_request','remove_follower'], true)) $fail('Invalid follow action.');
$target = null;
if (in_array($action, ['follow','unfollow','cancel_request'], true)) {
    $query = $db->prepare('SELECT id, username, is_private FROM users WHERE id = ? AND status = "active" LIMIT 1'); $query->execute([$targetId]); $target = $query->fetch();
    if (!$target) $fail('User not found.', 404);
}
try {
    $db->beginTransaction();
    if ($action === 'follow') {
        $existing = $db->prepare('SELECT status FROM follows WHERE follower_id = ? AND following_id = ? LIMIT 1'); $existing->execute([$user['id'], $targetId]);
        if (!$existing->fetch()) {
            $status = (int) $target['is_private'] ? 'pending' : 'accepted';
            $insert = $db->prepare('INSERT INTO follows (follower_id, following_id, status) VALUES (?, ?, ?)'); $insert->execute([$user['id'], $targetId, $status]);
            if ($status === 'accepted') {
                $topicQuery=$db->prepare('SELECT topic FROM post_topics pt JOIN posts p ON p.id=pt.post_id WHERE p.user_id=? GROUP BY topic ORDER BY COUNT(*) DESC LIMIT 8');
                $topicQuery->execute([$targetId]);
                updateInterest((int)$user['id'], array_column($topicQuery->fetchAll(), 'topic'), 2);
            }
            $notification = $db->prepare('INSERT INTO notifications (user_id, type, from_user_id) VALUES (?, ?, ?)'); $notification->execute([$targetId, $status === 'pending' ? 'follow_request' : 'follow', $user['id']]);
        }
    } elseif ($action === 'unfollow') {
        $db->prepare('DELETE FROM follows WHERE follower_id = ? AND following_id = ? AND status = "accepted"')->execute([$user['id'], $targetId]);
    } elseif ($action === 'cancel_request') {
        $db->prepare('DELETE FROM follows WHERE follower_id = ? AND following_id = ? AND status = "pending"')->execute([$user['id'], $targetId]);
        $db->prepare('DELETE FROM notifications WHERE user_id = ? AND from_user_id = ? AND type = "follow_request"')->execute([$targetId, $user['id']]);
    } elseif (in_array($action, ['accept_request','reject_request'], true)) {
        $requester = $db->prepare('SELECT follower_id FROM follows WHERE follower_id = ? AND following_id = ? AND status = "pending" LIMIT 1'); $requester->execute([$targetId, $user['id']]); $requesterId = $requester->fetchColumn();
        if (!$requesterId) $fail('Follow request not found.', 404);
        $db->prepare('DELETE FROM notifications WHERE user_id = ? AND from_user_id = ? AND type = "follow_request"')->execute([$user['id'], $requesterId]);
        if ($action === 'accept_request') { $db->prepare('UPDATE follows SET status = "accepted" WHERE follower_id = ? AND following_id = ?')->execute([$requesterId, $user['id']]); $db->prepare('INSERT INTO notifications (user_id, type, from_user_id) VALUES (?, "follow_accepted", ?)')->execute([$requesterId, $user['id']]); }
        else $db->prepare('DELETE FROM follows WHERE follower_id = ? AND following_id = ?')->execute([$requesterId, $user['id']]);
    } else {
        $db->prepare('DELETE FROM follows WHERE follower_id = ? AND following_id = ? AND status = "accepted"')->execute([$targetId, $user['id']]);
    }
    $db->commit();
} catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); $fail('Unable to update follow status.', 500); }
$followed = $action === 'follow' && (($status ?? '') === 'accepted');
if ($followed) {
    // Following is a meaningful signal too: gently seed the persona from the
    // followed account without allowing one follow to dominate the feed.
    $recentPosts = $db->prepare('SELECT id FROM posts WHERE user_id=? AND is_removed=0 ORDER BY created_at DESC LIMIT 5');
    $recentPosts->execute([$targetId]);
    foreach ($recentPosts->fetchAll(PDO::FETCH_COLUMN) as $recentPostId) {
        try { updatePersona((int)$user['id'], (int)$recentPostId, .35); } catch (Throwable $error) { error_log('Follow recommendation hook: ' . $error->getMessage()); }
    }
}
$state = getFollowState((int) $user['id'], (int) $targetId);
if ($ajax) jsonResponse(['ok' => true, 'state' => $state]);
redirect('profile.php?user=' . rawurlencode($target['username'] ?? $user['username']));
