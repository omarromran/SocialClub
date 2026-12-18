<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/analytics.php';
require_once __DIR__ . '/../backend/app/Models/recommendation.php';
require_once __DIR__ . '/../backend/app/Models/security.php';
require_once __DIR__ . '/../backend/app/Services/Observability.php';
$user = requireAdmin();
$db = getDB();
$features = $db->query('SELECT feature_key, label, description, is_enabled, updated_at, updated_by FROM features ORDER BY label')->fetchAll();
$security = securityControls();
$requestedRange = (string) ($_GET['range'] ?? '7');
$trendRange = in_array($requestedRange, ['7', '30', 'all'], true) ? $requestedRange : '7';
$overview = analyticsOverview($trendRange);
$dailyActivity = analyticsDailyActivity($trendRange);
$signups = analyticsSignups($trendRange);
$topPosts = analyticsTopPosts($trendRange);
$activeUsers = analyticsActiveUsers($trendRange);
$followedUsers = analyticsMostFollowed();
$searchTerms = analyticsSearchTerms($trendRange);
$trendingTopics = analyticsTrendingTopics($trendRange);
$moderation = analyticsModeration($trendRange);
$observabilityRecentRequests = analyticsObservabilityRecentRequests(5);
$observabilityChartData = analyticsObservabilityChartData();
$observabilitySnapshot = analyticsObservabilitySnapshot();

startSession();
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$userSearch = trim((string) ($_GET['user_q'] ?? ''));
$requestedUserStatus = (string) ($_GET['user_status'] ?? 'all');
$userStatus = in_array($requestedUserStatus, ['all', 'active', 'suspended'], true) ? $requestedUserStatus : 'all';
$userPage = max(1, (int) ($_GET['user_page'] ?? 1));
$userWhere = [];
$userParams = [];
if ($userSearch !== '') {
    $userWhere[] = '(u.username LIKE :user_search OR u.email LIKE :user_search)';
    $userParams[':user_search'] = '%' . $userSearch . '%';
}
if ($userStatus !== 'all') {
    $userWhere[] = 'u.status = :user_status';
    $userParams[':user_status'] = $userStatus;
}
$whereSql = $userWhere ? 'WHERE ' . implode(' AND ', $userWhere) : '';
$countQuery = $db->prepare("SELECT COUNT(*) FROM users u $whereSql");
$countQuery->execute($userParams);
$userTotal = (int) $countQuery->fetchColumn();
$userPages = max(1, (int) ceil($userTotal / 20));
$userPage = min($userPage, $userPages);
$userQuery = $db->prepare("SELECT u.id, u.username, u.email, u.role, u.status, u.avatar, u.created_at,
    COUNT(CASE WHEN p.is_removed = 0 THEN p.id END) AS post_count,
    (COUNT(CASE WHEN p.is_removed = 0 THEN p.id END)
        + 3 * (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id AND c.is_removed = 0)
        + (SELECT COUNT(*) FROM likes l WHERE l.user_id = u.id)
        + 5 * (SELECT COUNT(*) FROM shares s WHERE s.user_id = u.id)) AS activity_score
    FROM users u LEFT JOIN posts p ON p.user_id = u.id
    $whereSql GROUP BY u.id ORDER BY activity_score DESC, u.created_at DESC, u.id DESC LIMIT :page_limit OFFSET :page_offset");
foreach ($userParams as $name => $value) {
    $userQuery->bindValue($name, $value, PDO::PARAM_STR);
}
$userQuery->bindValue(':page_limit', 20, PDO::PARAM_INT);
$userQuery->bindValue(':page_offset', ($userPage - 1) * 20, PDO::PARAM_INT);
$userQuery->execute();
$users = $userQuery->fetchAll();
$userGenreScores = analyticsUserGenreScores(array_column($users, 'id'));

$requestedContentTab = (string) ($_GET['content_tab'] ?? 'posts');
$contentTab = in_array($requestedContentTab, ['posts', 'comments', 'reported', 'feedback'], true) ? $requestedContentTab : 'posts';
$requestedFeedbackStatus = (string) ($_GET['feedback_status'] ?? 'all');
$feedbackStatus = in_array($requestedFeedbackStatus, ['all', 'new', 'read', 'resolved'], true) ? $requestedFeedbackStatus : 'all';
$posts = $comments = $reports = $feedback = [];
if ($contentTab === 'posts') {
    $posts = $db->query("SELECT p.id, p.content, p.created_at, p.is_removed, p.media_url, p.media_type, p.media_alt, p.link_url, p.link_title, p.link_domain, u.username,
        (SELECT COUNT(*) FROM reports r WHERE r.post_id = p.id) AS report_count
        FROM posts p INNER JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC LIMIT 100")->fetchAll();
} elseif ($contentTab === 'comments') {
    $comments = $db->query("SELECT c.id, c.content, c.created_at, c.is_removed, u.username, p.id AS post_id,
        (SELECT COUNT(*) FROM reports r WHERE r.comment_id = c.id) AS report_count
        FROM comments c INNER JOIN users u ON u.id = c.user_id INNER JOIN posts p ON p.id = c.post_id
        ORDER BY c.created_at DESC LIMIT 100")->fetchAll();
} elseif ($contentTab === 'reported') {
    $reports = $db->query("SELECT r.id, r.reason, r.status, r.created_at, r.post_id, r.comment_id, reporter.username AS reporter,
        p.content AS post_content, pc.content AS comment_content, COALESCE(pu.username, cu.username) AS author
        FROM reports r INNER JOIN users reporter ON reporter.id = r.reporter_id
        LEFT JOIN posts p ON p.id = r.post_id LEFT JOIN users pu ON pu.id = p.user_id
        LEFT JOIN comments pc ON pc.id = r.comment_id LEFT JOIN users cu ON cu.id = pc.user_id
        ORDER BY r.status ASC, r.created_at DESC LIMIT 100")->fetchAll();
} else {
    $feedbackQuery = $db->prepare("SELECT f.id, f.category, f.message, f.status, f.created_at, u.username FROM feedback f LEFT JOIN users u ON u.id = f.user_id " . ($feedbackStatus === 'all' ? '' : 'WHERE f.status = :status ') . "ORDER BY f.status ASC, f.created_at DESC LIMIT 100");
    if ($feedbackStatus !== 'all') $feedbackQuery->bindValue(':status', $feedbackStatus);
    $feedbackQuery->execute(); $feedback = $feedbackQuery->fetchAll();
}
function adminPageUrl(array $changes = []): string
{
    $params = array_merge($_GET, $changes);
    return 'admin.php?' . http_build_query($params);
}

function adminNavIcon(string $name): string
{
    $paths = [
        'users' => '<path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="7" r="3"/><path d="M16 11a3 3 0 1 0 0-6M17 15.5h1a3 3 0 0 1 3 3V20"/>',
        'genres' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v14H6.5A2.5 2.5 0 0 0 4 19.5z"/><path d="M4 5.5v14M8 7h8M8 11h7"/>',
        'content' => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="m8 15 2.5-3 2 2 1.5-2 2 3M8 8h.01"/>',
        'features' => '<path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/><circle cx="12" cy="12" r="4"/>',
        'trends' => '<path d="M4 19V5M4 19h16"/><path d="m7 15 3-4 3 2 5-6"/>',
        'pulse' => '<path d="M3 12h4l2-6 4 12 2-6h6"/>',
        'settings' => '<path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/><circle cx="12" cy="12" r="3.5"/>',
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}
?>
<!doctype html>
<html lang="en" dir="ltr" data-theme="light" data-theme-mode="light">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="assets/css/tokens.css?v=4"><link rel="stylesheet" href="assets/css/base.css?v=4"><link rel="stylesheet" href="assets/css/components.css?v=4"><link rel="stylesheet" href="assets/css/layout.css?v=4"><link rel="stylesheet" href="assets/css/admin.css?v=13"><link rel="stylesheet" href="assets/css/media-posts.css?v=4">
  <title>Admin · The Social Club</title>
</head>
<body>
  <div class="admin">
    <aside class="admin-side">
      <a class="app-brand admin-logo" href="admin.php">The Social Club</a>
      <div class="admin-context"><span>Workspace</span><strong>Admin console</strong></div>
      <a class="admin-account" href="edit-profile.php" aria-label="Edit profile">
        <?php if (avatarUrl($user['avatar'] ?? null)): ?><span class="admin-account__avatar admin-account__avatar--image" style="background-image:url('<?= avatarUrl($user['avatar'] ?? null) ?>')" aria-hidden="true"></span><?php else: ?><span class="admin-account__avatar" aria-hidden="true"><?= e(strtoupper(substr($user['username'], 0, 1))) ?></span><?php endif; ?>
        <span class="admin-account__details"><strong><?= e($user['username']) ?></strong><small>Administrator · Edit profile</small></span>
      </a>
      <nav class="admin-nav" aria-label="Admin sections">
        <p class="admin-nav__group">Manage</p>
        <a href="#users"><span class="admin-nav__icon"><?= adminNavIcon('users') ?></span><span>Users</span></a><a href="#genre-scores"><span class="admin-nav__icon"><?= adminNavIcon('genres') ?></span><span>Genre scores</span></a><a href="#content"><span class="admin-nav__icon"><?= adminNavIcon('content') ?></span><span>Moderation</span></a><a href="#features"><span class="admin-nav__icon"><?= adminNavIcon('features') ?></span><span>Features</span></a>
        <p class="admin-nav__group">Insights</p>
        <a href="#trends"><span class="admin-nav__icon"><?= adminNavIcon('trends') ?></span><span>Trends</span></a><a href="#trending-topics"><span class="admin-nav__icon"><?= adminNavIcon('genres') ?></span><span>Trending genres</span></a><a href="#observability"><span class="admin-nav__icon"><?= adminNavIcon('pulse') ?></span><span>Observability</span></a>
        <p class="admin-nav__group">Operations</p>
        <a href="#notice"><span class="admin-nav__icon"><?= adminNavIcon('settings') ?></span><span>System controls</span></a>
      </nav>
      <div class="admin-side__foot"><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn" type="submit">Sign out</button></form></div>
    </aside>
    <main class="admin-main">
      <header class="admin-top"><div><p class="eyebrow">Administration</p><h1>Control room</h1><p class="admin-top__description">Manage The Social Club with a clear view of members, content, product controls, and system health.</p></div><fieldset class="theme-picker" aria-label="Appearance"><legend>Appearance</legend><label><input type="radio" name="theme" data-theme-choice="light"><span>Light</span></label><label><input type="radio" name="theme" data-theme-choice="dark"><span>Dark</span></label></fieldset></header>
      <?php if ($flash): ?><p class="admin-flash<?= !empty($flash['error']) ? ' is-error' : '' ?>" role="status"><?= e($flash['message']) ?></p><?php endif; ?>

      <section class="panel" id="users">
        <h2>Manage users</h2><p class="lede">Search members, review account status, and manage access.</p><p class="lede">Showing <?= $userTotal ? (($userPage - 1) * 20 + 1) . '–' . min($userPage * 20, $userTotal) . ' of ' . $userTotal : '0' ?> users.</p>
        <form class="toolbar" method="get" action="admin.php#users"><input type="hidden" name="user_page" value="1"><label class="field"><span class="sr-only">Search users</span><input type="search" name="user_q" value="<?= e($userSearch) ?>" placeholder="Search username or email"></label><label class="field"><span class="sr-only">Filter status</span><select name="user_status"><option value="all"<?= $userStatus === 'all' ? ' selected' : '' ?>>All statuses</option><option value="active"<?= $userStatus === 'active' ? ' selected' : '' ?>>Active</option><option value="suspended"<?= $userStatus === 'suspended' ? ' selected' : '' ?>>Suspended</option></select></label><button class="chip" type="submit">Search</button></form>
        <div class="table-wrap"><table><thead><tr><th>Member</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th><th>Posts</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($users as $member): ?><tr><td><span class="admin-member"><?php if (avatarUrl($member['avatar'] ?? null)): ?><img src="<?= avatarUrl($member['avatar'] ?? null) ?>" alt=""><?php else: ?><span><?= e(strtoupper(substr($member['username'], 0, 1))) ?></span><?php endif; ?><strong><?= e($member['username']) ?></strong></span></td><td><?= e($member['email']) ?></td><td><?= e(ucfirst($member['role'])) ?></td><td><span class="status-badge status-badge--<?= e($member['status']) ?>"><?= e(ucfirst($member['status'])) ?></span></td><td><?= e(date('M j, Y', strtotime($member['created_at']))) ?></td><td><?= (int) $member['post_count'] ?></td><td><?php if ($member['role'] !== 'admin'): ?><div class="admin-actions"><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $member['id'] ?>"><input type="hidden" name="action" value="<?= $member['status'] === 'suspended' ? 'unsuspend_user' : 'suspend_user' ?>"><button class="chip" type="submit"><?= $member['status'] === 'suspended' ? 'Unsuspend' : 'Suspend' ?></button></form><form method="post" action="admin-actions.php" onsubmit="return confirm('Delete this user and their dependent data? This cannot be undone.')"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $member['id'] ?>"><input type="hidden" name="action" value="delete_user"><button class="chip chip--danger" type="submit">Delete</button></form></div><?php else: ?><span class="muted">Protected</span><?php endif; ?></td></tr><?php endforeach; ?>
        <?php if (!$users): ?><tr><td colspan="7"><p class="empty-state">No users match this filter.</p></td></tr><?php endif; ?></tbody></table></div>
        <?php if ($userPages > 1): ?><nav class="admin-pagination" aria-label="User pages"><?php for ($page = 1; $page <= $userPages; $page++): ?><a class="chip<?= $page === $userPage ? ' is-current' : '' ?>" href="<?= e(adminPageUrl(['user_page' => $page])) ?>#users"><?= $page ?></a><?php endfor; ?></nav><?php endif; ?>
      </section>

      <section class="panel" id="content"><h2>Moderate content</h2><p class="lede">Review posts, comments, reports, and member feedback.</p><nav class="admin-tabs" aria-label="Moderation views"><a class="<?= $contentTab === 'posts' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'posts'])) ?>#content">Posts</a><a class="<?= $contentTab === 'comments' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'comments'])) ?>#content">Comments</a><a class="<?= $contentTab === 'reported' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'reported'])) ?>#content">Reported</a><a class="<?= $contentTab === 'feedback' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'feedback'])) ?>#content">Feedback</a></nav>
      <?php if ($contentTab === 'posts'): ?><div class="moderation-list"><?php foreach ($posts as $post): ?><article class="moderation-item"><div><strong>@<?= e($post['username']) ?></strong><time><?= e(date('M j, Y · H:i', strtotime($post['created_at']))) ?></time><p><?= renderLinkifiedText($post['content'] ?: '[Media post]') ?></p><small><?= (int) $post['report_count'] ?> report(s) · <?= $post['is_removed'] ? 'Removed' : 'Visible' ?></small></div><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="action" value="<?= $post['is_removed'] ? 'restore_post' : 'remove_post' ?>"><button class="chip<?= !$post['is_removed'] ? ' chip--danger' : '' ?>" type="submit"><?= $post['is_removed'] ? 'Restore' : 'Remove' ?></button></form></article><?php endforeach; ?><?php if (!$posts): ?><p class="empty-state">No posts found.</p><?php endif; ?></div>
      <?php elseif ($contentTab === 'comments'): ?><div class="moderation-list"><?php foreach ($comments as $comment): ?><article class="moderation-item"><div><strong>@<?= e($comment['username']) ?></strong><time><?= e(date('M j, Y · H:i', strtotime($comment['created_at']))) ?></time><p><?= renderLinkifiedText($comment['content']) ?></p><small><?= (int) $comment['report_count'] ?> report(s) · <?= $comment['is_removed'] ? 'Removed' : 'Visible' ?></small></div><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $comment['id'] ?>"><input type="hidden" name="action" value="<?= $comment['is_removed'] ? 'restore_comment' : 'remove_comment' ?>"><button class="chip<?= !$comment['is_removed'] ? ' chip--danger' : '' ?>" type="submit"><?= $comment['is_removed'] ? 'Restore' : 'Remove' ?></button></form></article><?php endforeach; ?><?php if (!$comments): ?><p class="empty-state">No comments found.</p><?php endif; ?></div>
        <?php else: ?><div class="moderation-list"><?php foreach ($reports as $report): ?><article class="moderation-item"><div><strong><?= e($report['post_id'] ? 'Post' : 'Comment') ?> by @<?= e($report['author'] ?? 'unknown') ?></strong><time>Reported by @<?= e($report['reporter']) ?> · <?= e(date('M j, Y · H:i', strtotime($report['created_at']))) ?></time><p><?= e($report['reason'] ?: 'No reason provided') ?></p><small><?= e($report['post_content'] ?? $report['comment_content'] ?? 'Content unavailable') ?></small></div><?php if ($report['status'] === 'open'): ?><form method="post" action="report-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="resolve"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>"><button class="chip" type="submit">Resolve</button></form><?php else: ?><span class="status-badge">Resolved</span><?php endif; ?></article><?php endforeach; ?><?php if (!$reports): ?><p class="empty-state">No reports found.</p><?php endif; ?></div><?php endif; ?>
      </section>

      <section class="panel" id="features"><h2>Manage features</h2><p class="lede">Turn platform features on or off. Disabled features are also blocked server-side.</p><div class="feature-list"><?php foreach ($features as $feature): ?><article class="feature-row"><div><strong><?= e($feature['label']) ?></strong><p><?= e($feature['description']) ?></p><small><?= $feature['is_enabled'] ? 'Enabled' : 'Disabled' ?><?= $feature['updated_at'] ? ' · Updated ' . e($feature['updated_at']) : '' ?></small></div><form method="post" action="feature-actions.php"<?= !$feature['is_enabled'] ? '' : (in_array($feature['feature_key'], ['posting', 'messaging'], true) ? ' onsubmit="return confirm(\'Disable this feature?\')"' : '') ?>><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="feature_key" value="<?= e($feature['feature_key']) ?>"><input type="hidden" name="is_enabled" value="<?= $feature['is_enabled'] ? 0 : 1 ?>"><button class="chip<?= $feature['is_enabled'] ? '' : ' chip--danger' ?>" type="submit"><?= $feature['is_enabled'] ? 'Disable' : 'Enable' ?></button></form></article><?php endforeach; ?><?php if (!$features): ?><p class="empty-state">No feature settings found. Features remain available.</p><?php endif; ?></div></section>
      <section class="panel" id="trends"><div class="trends-heading"><div><h2>Analyze trends</h2><p class="lede">Engagement and popular-content reports from active members.</p></div><form class="toolbar trends-filter" method="get" action="admin.php#trends"><label class="field">Date range<select name="range"><option value="7"<?= $trendRange === '7' ? ' selected' : '' ?>>Last 7 days</option><option value="30"<?= $trendRange === '30' ? ' selected' : '' ?>>Last 30 days</option><option value="all"<?= $trendRange === 'all' ? ' selected' : '' ?>>All time</option></select></label><button class="chip" type="submit">Apply</button><a class="chip" href="admin-export.php?range=<?= e($trendRange) ?>">Export CSV</a></form></div><div class="stats"><?php foreach ([['users','Users'],['new_users','New users'],['posts','Posts'],['comments','Comments'],['likes','Likes'],['shares','Shares'],['messages','Messages'],['engagement_rate','Engagement rate']] as [$key,$label]): ?><div class="stat"><strong><?= e($overview[$key]) ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?></div><div class="trend-charts"><div class="chart-card"><h3>Daily activity</h3><canvas id="activity-chart" aria-label="Daily posts, comments and likes chart"></canvas><p class="chart-fallback" id="activity-fallback" hidden>Charts are unavailable in this browser.</p></div><div class="chart-card"><h3>New signups</h3><canvas id="signup-chart" aria-label="Daily new signups chart"></canvas><p class="chart-fallback" id="signup-fallback" hidden>Charts are unavailable in this browser.</p></div></div><div class="trend-tables"><div><h3>Top posts</h3><div class="table-wrap"><table><thead><tr><th>Post</th><th>Score</th><th>Likes</th><th>Comments</th><th>Shares</th></tr></thead><tbody><?php foreach ($topPosts as $row): ?><tr><td><a href="post.php?id=<?= (int)$row['id'] ?>">@<?= e($row['username']) ?>: <?= e(mb_strimwidth($row['content'] ?: '[Media post]', 0, 60, '…')) ?></a></td><td><?= (int)$row['score'] ?></td><td><?= (int)$row['likes'] ?></td><td><?= (int)$row['comments'] ?></td><td><?= (int)$row['shares'] ?></td></tr><?php endforeach; ?><?php if (!$topPosts): ?><tr><td colspan="5">No data for this period.</td></tr><?php endif; ?></tbody></table></div></div><div><h3>Most active users</h3><div class="table-wrap"><table><thead><tr><th>User</th><th>Score</th><th>Posts</th><th>Comments</th><th>Likes</th></tr></thead><tbody><?php foreach ($activeUsers as $row): ?><tr><td>@<?= e($row['username']) ?></td><td><?= (int)$row['score'] ?></td><td><?= (int)$row['posts'] ?></td><td><?= (int)$row['comments'] ?></td><td><?= (int)$row['likes'] ?></td></tr><?php endforeach; ?><?php if (!$activeUsers): ?><tr><td colspan="5">No data for this period.</td></tr><?php endif; ?></tbody></table></div></div><div><h3>Most followed users</h3><ul class="rank"><?php foreach ($followedUsers as $row): ?><li><span>@<?= e($row['username']) ?></span><strong><?= (int)$row['followers'] ?></strong></li><?php endforeach; ?><?php if (!$followedUsers): ?><li>No data for this period.</li><?php endif; ?></ul></div><div><h3>Top search terms</h3><ul class="rank"><?php foreach ($searchTerms as $row): ?><li><span><?= e($row['term']) ?></span><strong><?= (int)$row['searches'] ?></strong></li><?php endforeach; ?><?php if (!$searchTerms): ?><li>No data for this period.</li><?php endif; ?></ul></div></div><p class="lede">Moderation: <?= (int)$moderation['open_reports'] ?> open reports · <?= (int)$moderation['removed_posts'] ?> removed posts · <?= (int)$moderation['removed_comments'] ?> removed comments · <?= (int)$moderation['suspended_users'] ?> suspended users.</p></section>
      <section class="panel" id="notice"><h2>System controls</h2><p class="lede">Publish a platform notice or apply an emergency safeguard. Server-side enforcement remains active for every control.</p><div class="security-controls"><article class="security-card"><div><h3>Password change lock</h3><p>Prevent password changes for users whose password was updated within the configured number of days.</p></div><form class="security-form" method="post" action="security-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="password_change_lock"><label class="field"><span>Lock window in days</span><input type="number" name="days" min="1" max="3650" value="<?= (int) $security['password_change_lock_days'] ?>" required></label><label class="security-toggle"><span>Enable password change lock</span><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1"<?= !empty($security['password_change_lock_enabled']) ? ' checked' : '' ?>></label><button class="chip" type="submit">Save password lock</button></form></article><article class="security-card security-card--danger"><div><h3>Disable all logins</h3><p>This invalidates all active application sessions and blocks every login, including the current admin session.</p></div><form class="security-form" method="post" action="security-actions.php" onsubmit="return confirm('Disable all logins and invalidate every active session?')"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="login_lock"><label class="security-toggle"><span>Login lock</span><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1"<?= !empty($security['login_disabled']) ? ' checked' : '' ?>></label><button class="chip chip--danger" type="submit">Save login lock</button></form></article></div><form class="notice-form" action="#notice" method="get"><label class="field">Notice<textarea name="caption" maxlength="500" required placeholder="We're fixing login issues. Hang tight - your posts are safe."></textarea></label><label class="field">Optional image<input type="file" name="image" accept="image/*"></label><button class="btn" type="submit" disabled>Publish notice</button></form><ul class="cards"><li>No system posts loaded.</li></ul></section>
      <?php if ($contentTab === 'feedback'): ?><section class="panel" id="feedback-admin"><h2>Feedback</h2><div class="moderation-list"><?php foreach ($feedback as $item): ?><article class="moderation-item"><div><strong><?= e(ucfirst($item['category'])) ?> · @<?= e($item['username'] ?? 'deleted user') ?></strong><time><?= e(date('M j, Y · H:i', strtotime($item['created_at']))) ?></time><p><?= renderLinkifiedText($item['message']) ?></p><small><?= e(ucfirst($item['status'])) ?></small></div><?php if ($item['status'] !== 'resolved'): ?><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $item['id'] ?>"><button class="chip" name="action" value="<?= $item['status'] === 'new' ? 'read_feedback' : 'resolve_feedback' ?>" type="submit"><?= $item['status'] === 'new' ? 'Mark read' : 'Resolve' ?></button></form><?php endif; ?></article><?php endforeach; ?><?php if (!$feedback): ?><p class="empty-state">No feedback found.</p><?php endif; ?></div></section><?php endif; ?>
      <section class="panel" id="trending-topics"><h2>Trending genres</h2><p class="lede">Top genres by post count and weighted engagement in the selected range.</p><ul class="rank"><?php foreach ($trendingTopics as $row): ?><li><span><?= e(genreLabel($row['genre'])) ?></span><strong><?= (int)$row['posts'] ?> posts · <?= (int)$row['engagement'] ?> engagement</strong></li><?php endforeach; ?><?php if (!$trendingTopics): ?><li>No genre data for this period.</li><?php endif; ?></ul></section>
      <section class="panel" id="genre-scores">
        <h2>User genre scores</h2>
        <p class="lede">Interaction-weighted preferences. Likes add 1 point, comments 3 points, and shares 5 points. The first three genres are used for each member’s personalized feed.</p>
        <p class="lede">Showing <?= $userTotal ? (($userPage - 1) * 20 + 1) . '–' . min($userPage * 20, $userTotal) . ' of ' . $userTotal : '0' ?> users.</p>
        <div class="table-wrap"><table><thead><tr><th>User</th><th>Rank 1</th><th>Rank 2</th><th>Rank 3</th><th>Details</th></tr></thead><tbody>
        <?php foreach ($users as $member): ?><?php $memberGenres = $userGenreScores[(int) $member['id']] ?? []; ?><tr><td><strong>@<?= e($member['username']) ?></strong></td><?php for ($rank = 0; $rank < 3; $rank++): ?><td><?php if (isset($memberGenres[$rank])): ?><?= e(genreLabel($memberGenres[$rank]['genre'])) ?> <strong><?= rtrim(rtrim(number_format($memberGenres[$rank]['score'], 1), '0'), '.') ?></strong><?php else: ?><span class="muted">—</span><?php endif; ?></td><?php endfor; ?><td><button class="chip" type="button" data-insights-user="<?= (int) $member['id'] ?>">View interactions</button></td></tr><?php endforeach; ?><?php if (!$users): ?><tr><td colspan="5">No users match this filter.</td></tr><?php endif; ?></tbody></table></div>
        <?php if ($userPages > 1): ?><nav class="admin-pagination" aria-label="User genre score pages"><?php for ($page = 1; $page <= $userPages; $page++): ?><a class="chip<?= $page === $userPage ? ' is-current' : '' ?>" href="<?= e(adminPageUrl(['user_page' => $page])) ?>#genre-scores"><?= $page ?></a><?php endfor; ?></nav><?php endif; ?>
      </section>
      <section class="panel observability-panel" id="observability">
        <header class="observability-header"><div><p class="eyebrow">System pulse</p><h2>Observability</h2><p class="lede">A focused view of the latest request activity. Select a signal to inspect its shape, then open any request for the full trace.</p></div><span class="observability-live"><i></i>Live</span></header>
        <div class="observability-tabs" role="tablist" aria-label="Telemetry signal"><button class="observability-tab is-active" type="button" role="tab" aria-selected="true" data-observability-tab="traces"><span>Traces</span><strong><?= (int) $observabilitySnapshot['traces'] ?></strong><small>requests / 24h</small></button><button class="observability-tab" type="button" role="tab" aria-selected="false" data-observability-tab="logs"><span>Logs</span><strong><?= (int) $observabilitySnapshot['logs'] ?></strong><small>events / 24h</small></button><button class="observability-tab" type="button" role="tab" aria-selected="false" data-observability-tab="metrics"><span>Metrics</span><strong><?= (int) $observabilitySnapshot['metrics'] ?></strong><small>samples / 24h</small></button><button class="observability-tab" type="button" role="tab" aria-selected="false" data-observability-tab="latency"><span>Latency</span><strong><?= e($observabilitySnapshot['latency']) ?><em> ms</em></strong><small>average / 24h</small></button></div>
        <article class="observability-chart-card"><div class="observability-chart-head"><div><p id="observability-chart-kicker">Request activity</p><h3 id="observability-chart-title">Trace volume</h3></div><span id="observability-chart-value">Latest 12 samples</span></div><div class="observability-chart" aria-label="Telemetry signal chart"><svg id="observability-chart-svg" viewBox="0 0 720 220" role="img" aria-labelledby="observability-chart-title"></svg><p id="observability-chart-empty" class="empty-state" hidden>No telemetry has been captured yet.</p></div><div class="observability-chart-axis"><span id="observability-axis-start">—</span><span>Last 24 hours</span><span id="observability-axis-end">—</span></div></article>
        <section class="observability-requests"><header><div><p class="observability-section-kicker">Request stream</p><h3>Latest five requests</h3></div><span>Click a row to inspect the complete request</span></header><div class="table-wrap"><table class="observability-requests-table"><thead><tr><th>Request</th><th>Route</th><th>Status</th><th>Latency</th><th>Captured</th></tr></thead><tbody><?php foreach ($observabilityRecentRequests as $index => $request): ?><tr><td><button class="observability-request-button" type="button" data-request-index="<?= (int) $index ?>"><span class="observability-method"><?= e($request['method']) ?></span><code><?= e(substr((string) $request['request_id'], 0, 12)) ?></code><span class="observability-open-label">Open details</span></button></td><td><code><?= e($request['path']) ?></code></td><td><span class="observability-status observability-status--<?= (int) $request['status_code'] >= 500 ? 'error' : ((int) $request['status_code'] >= 400 ? 'warn' : 'ok') ?>"><?= (int) $request['status_code'] ?></span></td><td><strong><?= e($request['duration_ms']) ?> ms</strong></td><td><time datetime="<?= e($request['created_at']) ?>"><?= e($request['created_at']) ?></time></td></tr><?php endforeach; ?><?php if (!$observabilityRecentRequests): ?><tr><td colspan="5"><p class="empty-state">No requests have been captured yet.</p></td></tr><?php endif; ?></tbody></table></div></section>
        <script id="observability-request-data" type="application/json"><?= json_encode($observabilityRecentRequests, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script><script id="observability-chart-data" type="application/json"><?= json_encode($observabilityChartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script>
      </section>
    </main>
  </div>
  <dialog class="admin-insights-modal" id="admin-insights-modal" aria-labelledby="admin-insights-title"><div class="admin-insights-modal__header"><h2 id="admin-insights-title">User interactions</h2><button class="admin-insights-close" type="button" data-insights-close aria-label="Close">×</button></div><p class="admin-insights-status" id="admin-insights-status">Loading user details…</p><div id="admin-insights-content"></div></dialog>
  <dialog class="observability-request-modal" id="observability-request-modal" aria-labelledby="observability-request-title"><div class="observability-modal-head"><div><p class="observability-section-kicker">Request detail</p><h2 id="observability-request-title">Request</h2></div><button class="observability-modal-close" type="button" aria-label="Close request details">×</button></div><div class="observability-modal-body" id="observability-request-content"></div></dialog>
  <script id="admin-chart-data" type="application/json"><?= json_encode(['activity' => $dailyActivity, 'signups' => $signups], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script><script src="theme.js"></script><script src="admin-insights.js?v=2"></script><script src="observability.js?v=1"></script><script src="admin.js?v=2"></script>
  <script>
    (() => {
      const panels = [...document.querySelectorAll('.admin-main > .panel')];
      const showPanel = () => {
        const id = window.location.hash.slice(1) || 'users';
        panels.forEach((panel) => { panel.hidden = panel.id !== id; });
      };
      showPanel();
      window.addEventListener('hashchange', showPanel);
      window.setInterval(() => {
        if (window.location.hash !== '#observability') return;
        if (document.querySelector('#observability input:focus, #observability textarea:focus, #observability select:focus')) return;
        window.location.reload();
      }, 30000);
    })();
  </script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
</body>
</html>
