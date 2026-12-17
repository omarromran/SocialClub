<?php
// Escape text for safe HTML output.
function e($str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

// Redirect to a relative application path.
function redirect($path): void
{
    header('Location: ' . $path);
    exit;
}

// Return JSON for future API endpoints.
function jsonResponse($data, $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Return the current session CSRF token.
function csrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// Check a submitted CSRF token.
function verifyCsrf($token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Check whether the user is allowed to delete a post.
function canDeletePost(array $post, array $user): bool
{
    $userId = (int) ($user['id'] ?? 0);
    $postUserId = (int) ($post['user_id'] ?? 0);
    if ($userId <= 0) {
        return false;
    }

    return ($postUserId > 0 && $postUserId === $userId)
        || ($user['role'] ?? '') === 'admin';
}

// Render the delete-post form button for authorized users.
function renderDeletePostForm(int $postId, string $returnTo = 'index.php'): string
{
    $csrf = e(csrfToken());
    $returnInput = $returnTo !== ''
        ? '<input type="hidden" name="return_to" value="' . e($returnTo) . '">'
        : '';

    return '<form class="post-delete-form" method="post" action="post-actions.php">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '">'
        . '<input type="hidden" name="post_id" value="' . $postId . '">'
        . '<input type="hidden" name="action" value="delete">'
        . $returnInput
        . '<button class="post-icon-button post-icon-button--danger" type="submit" aria-label="Delete post" title="Delete post">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/><path d="M10 11v6M14 11v6"/></svg>'
        . '</button>'
        . '</form>';
}

function renderReportForm(string $targetType, int $targetId, string $returnTo = 'index.php'): string
{
    return '<form class="report-form" method="post" action="report-actions.php">'
        . '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="action" value="report">'
        . '<input type="hidden" name="target_type" value="' . e($targetType) . '"><input type="hidden" name="target_id" value="' . $targetId . '"><input type="hidden" name="return_to" value="' . e($returnTo) . '">'
        . '<label class="sr-only">Report reason<select name="reason"><option value="spam">Spam</option><option value="harassment">Harassment</option><option value="hate">Hate or abuse</option><option value="other">Other</option></select></label><button class="post-icon-button" type="submit">Report</button></form>';
}
