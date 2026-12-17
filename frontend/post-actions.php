<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/recommendation.php';
require_once __DIR__ . '/../includes/recommender.php';
$user = requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid request.');
}

$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
if (!$postId || !in_array($action, ['like', 'comment', 'share', 'delete'], true)) {
    http_response_code(400);
    exit('Invalid post action.');
}

$db = getDB();
$postQuery = $db->prepare('SELECT id, user_id, media_url, is_removed FROM posts WHERE id = ? LIMIT 1');
$postQuery->execute([$postId]);
$post = $postQuery->fetch();
if (!$post) {
    http_response_code(404);
    exit('Post not found.');
}
if (!canViewUserContent((int) $user['id'], (int) $post['user_id']) && (int) $post['user_id'] !== (int) $user['id']) {
    http_response_code(403); exit('This account is private.');
}
if (in_array($action, ['like', 'comment', 'share'], true)) {
    requireFeature($action === 'share' ? 'shares' : $action . 's');
}
if ((int) $post['is_removed'] === 1 && $action !== 'delete') {
    http_response_code(410);
    exit('This post was removed.');
}

function isSafePostReturnTarget(string $target, string $action): bool
{
    if ($target === '' || preg_match('/[\r\n\0\\\\]/', $target) || str_contains($target, '//')) {
        return false;
    }

    $parts = parse_url($target);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
        return false;
    }

    $path = $parts['path'] ?? '';
    $query = $parts['query'] ?? '';

    if ($path === 'index.php') {
        return $query === '';
    }

    if ($path === 'post.php') {
        return $action !== 'delete' && preg_match('/^id=\d+$/', $query) === 1;
    }

    if ($path === 'profile.php') {
        if ($query === '') {
            return true;
        }
        parse_str($query, $params);
        return array_keys($params) === ['user'] && is_string($params['user']) && $params['user'] !== '';
    }

    if ($path === 'search.php') {
        if ($query === '') {
            return true;
        }
        parse_str($query, $params);
        return array_keys($params) === ['q'] && is_string($params['q']);
    }

    return false;
}

if ($action === 'like') {
    $likeQuery = $db->prepare('SELECT user_id FROM likes WHERE user_id = ? AND post_id = ? LIMIT 1');
    $likeQuery->execute([$user['id'], $postId]);
    if ($likeQuery->fetch()) {
        $delete = $db->prepare('DELETE FROM likes WHERE user_id = ? AND post_id = ?');
        $delete->execute([$user['id'], $postId]);
        updateInterest((int)$user['id'], postTopics($postId), -1); try { updatePersona((int)$user['id'], $postId, -1); } catch (Throwable $e) { error_log('Recommendation like hook: ' . $e->getMessage()); }
    } else {
        $insert = $db->prepare('INSERT INTO likes (user_id, post_id) VALUES (?, ?)');
        $insert->execute([$user['id'], $postId]);
        updateInterest((int)$user['id'], postTopics($postId), 1); try { updatePersona((int)$user['id'], $postId, 1); } catch (Throwable $e) { error_log('Recommendation like hook: ' . $e->getMessage()); }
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
    updateInterest((int)$user['id'], postTopics($postId), 3); try { updatePersona((int)$user['id'], $postId, 3); } catch (Throwable $e) { error_log('Recommendation comment hook: ' . $e->getMessage()); }
    if ((int) $post['user_id'] !== (int) $user['id']) {
        $notification = $db->prepare('INSERT INTO notifications (user_id, type, from_user_id, post_id) VALUES (?, ?, ?, ?)');
        $notification->execute([$post['user_id'], 'comment', $user['id'], $postId]);
    }
}

if ($action === 'share') {
    $insert = $db->prepare('INSERT INTO shares (user_id, post_id) VALUES (?, ?)');
    $insert->execute([$user['id'], $postId]);
    updateInterest((int)$user['id'], postTopics($postId), 4); try { updatePersona((int)$user['id'], $postId, 4); } catch (Throwable $e) { error_log('Recommendation share hook: ' . $e->getMessage()); }
}

if ($action === 'delete') {
    if (!canDeletePost($post, $user)) {
        http_response_code(403);
        exit('You are not allowed to delete this post.');
    }

    try {
        $db->beginTransaction();

        $deleteNotifications = $db->prepare('DELETE FROM notifications WHERE post_id = ?');
        $deleteNotifications->execute([$postId]);

        $deletePost = $db->prepare('DELETE FROM posts WHERE id = ?');
        $deletePost->execute([$postId]);

        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        http_response_code(500);
        exit('Failed to delete post.');
    }

    cleanupPostMedia($post['media_url'] ?? null);
}

$returnTo = trim((string) ($_POST['return_to'] ?? ''));
if (isSafePostReturnTarget($returnTo, $action)) {
    redirect($returnTo);
}
redirect($action === 'delete' ? 'index.php' : 'index.php#post-' . $postId);
