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

function featureEnabled(string $key): bool
{
    static $features = null;
    if ($features === null) {
        $features = [];
        try {
            $query = getDB()->query('SELECT feature_key, is_enabled FROM features');
            foreach ($query->fetchAll() as $feature) {
                $features[(string) $feature['feature_key']] = (bool) $feature['is_enabled'];
            }
        } catch (Throwable $error) {
            return true;
        }
    }
    return !array_key_exists($key, $features) || $features[$key];
}

function requireFeature(string $key): void
{
    if (featureEnabled($key)) {
        return;
    }
    $acceptsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($acceptsJson) {
        jsonResponse(['error' => 'This feature is currently disabled by an administrator.'], 403);
    }
    http_response_code(403);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Feature unavailable</title></head><body><main><h1>Feature unavailable</h1><p>This feature is currently disabled by an administrator.</p><p><a href="index.php">Return home</a></p></main></body></html>';
    exit;
}

function getFollowState(int $viewerId, int $targetId): string
{
    if ($viewerId === $targetId) return 'self';
    $query = getDB()->prepare('SELECT status FROM follows WHERE follower_id = ? AND following_id = ? LIMIT 1');
    $query->execute([$viewerId, $targetId]);
    $status = $query->fetchColumn();
    return $status === 'accepted' ? 'following' : ($status === 'pending' ? 'pending' : 'none');
}

function canViewUserContent(int $viewerId, int $ownerId): bool
{
    if ($viewerId === $ownerId) return true;
    $db = getDB();
    $viewer = $db->prepare('SELECT role, status FROM users WHERE id = ? LIMIT 1'); $viewer->execute([$viewerId]); $viewerRow = $viewer->fetch();
    if ($viewerRow && $viewerRow['status'] === 'active' && $viewerRow['role'] === 'admin') return true;
    $owner = $db->prepare('SELECT is_private, role, status FROM users WHERE id = ? LIMIT 1');
    $owner->execute([$ownerId]); $row = $owner->fetch();
    if (!$row || $row['status'] !== 'active') return false;
    if ($row['role'] === 'admin' || !(int) $row['is_private']) return true;
    return getFollowState($viewerId, $ownerId) === 'following';
}

function renderReportForm(string $targetType, int $targetId, string $returnTo = 'index.php'): string
{
    return '<form class="report-form" method="post" action="report-actions.php">'
        . '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="action" value="report">'
        . '<input type="hidden" name="target_type" value="' . e($targetType) . '"><input type="hidden" name="target_id" value="' . $targetId . '"><input type="hidden" name="return_to" value="' . e($returnTo) . '">'
        . '<label class="sr-only">Report reason<select name="reason"><option value="spam">Spam</option><option value="harassment">Harassment</option><option value="hate">Hate or abuse</option><option value="other">Other</option></select></label><button class="post-icon-button" type="submit">Report</button></form>';
}

function renderPostMedia(array $post): string
{
    if (!empty($post['media_url']) && in_array($post['media_type'] ?? '', ['image', 'video'], true)) {
        $relative = ltrim((string) $post['media_url'], '/');
        if (str_starts_with($relative, 'uploads/posts/') && !str_contains($relative, '..')) {
            $src = '../' . e($relative);
            if ($post['media_type'] === 'image') {
                return '<a class="post-media post-media--image" href="' . $src . '" target="_blank" rel="noopener"><img loading="lazy" src="' . $src . '" alt="' . e($post['media_alt'] ?? '') . '"></a>';
            }
            return '<video class="post-media post-media--video" controls preload="metadata" playsinline><source src="' . $src . '" type="' . e($post['media_mime'] ?? 'video/mp4') . '"></video>';
        }
    }
    if (!empty($post['link_url']) && filter_var($post['link_url'], FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string) parse_url($post['link_url'], PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https'], true)) {
            $domain = $post['link_domain'] ?: (string) parse_url($post['link_url'], PHP_URL_HOST);
            $title = $post['link_title'] ?: $domain;
            return '<a class="post-link-card" href="' . e($post['link_url']) . '" target="_blank" rel="noopener noreferrer nofollow ugc"><strong>' . e($title) . '</strong><span>' . e($domain) . '</span></a>';
        }
    }
    return '';
}

function cleanupPostMedia(?string $mediaUrl): void
{
    if (!$mediaUrl) return;
    $root = realpath(__DIR__ . '/../uploads/posts'); $path = realpath(__DIR__ . '/../' . ltrim($mediaUrl, '/'));
    if ($root && $path && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path)) @unlink($path);
}
