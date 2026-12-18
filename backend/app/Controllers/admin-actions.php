<?php
require_once __DIR__ . '/../Models/auth.php';

$admin = requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid request.');
}

$db = getDB();
$action = (string) ($_POST['action'] ?? '');
$targetId = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);
$reason = trim((string) ($_POST['reason'] ?? ''));
$allowed = ['suspend_user', 'unsuspend_user', 'delete_user', 'remove_post', 'restore_post', 'remove_comment', 'restore_comment', 'read_feedback', 'resolve_feedback'];

if (!$targetId || !in_array($action, $allowed, true)) {
    http_response_code(400);
    exit('Invalid moderation action.');
}

function adminFlash(string $message, bool $error = false): void
{
    startSession();
    $_SESSION['admin_flash'] = ['message' => $message, 'error' => $error];
    redirect('admin.php#' . (str_contains($_POST['action'] ?? '', 'user') ? 'users' : 'content'));
}

try {
    $db->beginTransaction();
    $targetType = '';
    $logAction = $action;

    if (in_array($action, ['read_feedback', 'resolve_feedback'], true)) {
        $targetType = 'feedback'; $query = $db->prepare('SELECT id FROM feedback WHERE id = ? LIMIT 1'); $query->execute([$targetId]); if (!$query->fetch()) throw new RuntimeException('Feedback not found.');
        $db->prepare('UPDATE feedback SET status = ? WHERE id = ?')->execute([$action === 'resolve_feedback' ? 'resolved' : 'read', $targetId]); $message = $action === 'resolve_feedback' ? 'Feedback resolved.' : 'Feedback marked as read.';
    } elseif (in_array($action, ['suspend_user', 'unsuspend_user', 'delete_user'], true)) {
        $query = $db->prepare('SELECT id, role, avatar, status FROM users WHERE id = ? LIMIT 1');
        $query->execute([$targetId]);
        $target = $query->fetch();
        if (!$target) {
            throw new RuntimeException('User not found.');
        }
        if ((int) $target['id'] === (int) $admin['id'] || $target['role'] === 'admin') {
            throw new RuntimeException('Administrators cannot suspend or delete administrator accounts.');
        }

        $targetType = 'user';
        if ($action === 'delete_user') {
            $mediaQuery = $db->prepare('SELECT media_url FROM posts WHERE user_id = ? AND media_url IS NOT NULL');
            $mediaQuery->execute([$targetId]);
            $targetMedia = $mediaQuery->fetchAll(PDO::FETCH_COLUMN);
            $deleteNotifications = $db->prepare(
                'DELETE FROM notifications
                 WHERE user_id = ? OR from_user_id = ?
                    OR post_id IN (SELECT id FROM posts WHERE user_id = ?)'
            );
            $deleteNotifications->execute([$targetId, $targetId, $targetId]);
            $delete = $db->prepare('DELETE FROM users WHERE id = ?');
            $delete->execute([$targetId]);
            $message = 'User deleted.';
        } else {
            $status = $action === 'suspend_user' ? 'suspended' : 'active';
            $update = $db->prepare('UPDATE users SET status = ? WHERE id = ?');
            $update->execute([$status, $targetId]);
            $message = $status === 'suspended' ? 'User suspended.' : 'User unsuspended.';
        }
    } elseif (in_array($action, ['remove_post', 'restore_post'], true)) {
        $targetType = 'post';
        $removed = $action === 'remove_post' ? 1 : 0;
        $query = $db->prepare('SELECT id FROM posts WHERE id = ? LIMIT 1');
        $query->execute([$targetId]);
        if (!$query->fetch()) {
            throw new RuntimeException('Post not found.');
        }
        $update = $db->prepare('UPDATE posts SET is_removed = ?, removed_at = ?, removed_by = ? WHERE id = ?');
        $update->execute([$removed, $removed ? date('Y-m-d H:i:s') : null, $removed ? $admin['id'] : null, $targetId]);
        $message = $removed ? 'Post removed.' : 'Post restored.';
    } else {
        $targetType = 'comment';
        $removed = $action === 'remove_comment' ? 1 : 0;
        $query = $db->prepare('SELECT id FROM comments WHERE id = ? LIMIT 1');
        $query->execute([$targetId]);
        if (!$query->fetch()) {
            throw new RuntimeException('Comment not found.');
        }
        $update = $db->prepare('UPDATE comments SET is_removed = ?, removed_at = ?, removed_by = ? WHERE id = ?');
        $update->execute([$removed, $removed ? date('Y-m-d H:i:s') : null, $removed ? $admin['id'] : null, $targetId]);
        $message = $removed ? 'Comment removed.' : 'Comment restored.';
    }

    $audit = $db->prepare('INSERT INTO admin_actions (admin_id, action, target_type, target_id, reason) VALUES (?, ?, ?, ?, ?)');
    $audit->execute([$admin['id'], $logAction, $targetType, $targetId, $reason !== '' ? $reason : null]);
    $db->commit();

    if ($action === 'delete_user' && !empty($target['avatar'])) {
        $uploadsRoot = realpath(__DIR__ . '/../../../uploads/avatars');
        $avatarPath = realpath(__DIR__ . '/../../../' . ltrim((string) $target['avatar'], '/'));
        if ($uploadsRoot && $avatarPath && str_starts_with($avatarPath, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($avatarPath)) {
            @unlink($avatarPath);
        }
    }
    if ($action === 'delete_user') {
        foreach ($targetMedia ?? [] as $mediaUrl) {
            cleanupPostMedia($mediaUrl);
        }
    }
    adminFlash($message);
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    adminFlash($error instanceof RuntimeException ? $error->getMessage() : 'The moderation action could not be completed.', true);
}
