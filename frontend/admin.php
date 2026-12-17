<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/algorithm_lab.php';
$user = requireAdmin();
$db = getDB();
$labUsers = labUsers($db); $labTruth = labGroundTruth(); $labStats = labStats($db);
$labUserId = (int) ($_GET['lab_user'] ?? ($labUsers[0]['id'] ?? 0));
$labUserIds = array_map('intval', array_column($labUsers, 'id'));
if (!in_array($labUserId, $labUserIds, true)) $labUserId = (int)($labUsers[0]['id'] ?? 0);
$labFeed = $labUserId ? getRecommendedFeed($labUserId, max(1, (int)($_GET['lab_page'] ?? 1))) : [];
$labPersonaQuery = $db->prepare('SELECT vector, interaction_count FROM user_persona WHERE user_id=?'); $labPersonaQuery->execute([$labUserId]); $labPersona = $labPersonaQuery->fetch();
$features = $db->query('SELECT feature_key, label, description, is_enabled, updated_at, updated_by FROM features ORDER BY label')->fetchAll();
$trendRange = in_array($_GET['range'] ?? '7', ['7', '30', 'all'], true) ? $_GET['range'] : '7';
$overview = analyticsOverview($trendRange);
$dailyActivity = analyticsDailyActivity($trendRange);
$signups = analyticsSignups($trendRange);
$topPosts = analyticsTopPosts($trendRange);
$activeUsers = analyticsActiveUsers($trendRange);
$followedUsers = analyticsMostFollowed();
$searchTerms = analyticsSearchTerms($trendRange);
$trendingTopics = analyticsTrendingTopics($trendRange);
$moderation = analyticsModeration($trendRange);

startSession();
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$userSearch = trim((string) ($_GET['user_q'] ?? ''));
$userStatus = in_array($_GET['user_status'] ?? 'all', ['all', 'active', 'suspended'], true) ? $_GET['user_status'] : 'all';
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
$userQuery = $db->prepare("SELECT u.id, u.username, u.email, u.role, u.status, u.avatar, u.created_at, COUNT(p.id) AS post_count
    FROM users u LEFT JOIN posts p ON p.user_id = u.id
    $whereSql GROUP BY u.id ORDER BY u.created_at DESC LIMIT :page_limit OFFSET :page_offset");
foreach ($userParams as $name => $value) {
    $userQuery->bindValue($name, $value, PDO::PARAM_STR);
}
$userQuery->bindValue(':page_limit', 20, PDO::PARAM_INT);
$userQuery->bindValue(':page_offset', ($userPage - 1) * 20, PDO::PARAM_INT);
$userQuery->execute();
$users = $userQuery->fetchAll();

$contentTab = in_array($_GET['content_tab'] ?? 'posts', ['posts', 'comments', 'reported', 'feedback'], true) ? $_GET['content_tab'] : 'posts';
$feedbackStatus = in_array($_GET['feedback_status'] ?? 'all', ['all', 'new', 'read', 'resolved'], true) ? $_GET['feedback_status'] : 'all';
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
?>
<!doctype html>
<html lang="en" dir="ltr" data-theme="tech-saas">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="assets/css/tokens.css"><link rel="stylesheet" href="assets/css/base.css"><link rel="stylesheet" href="assets/css/components.css"><link rel="stylesheet" href="assets/css/layout.css"><link rel="stylesheet" href="assets/css/admin.css"><link rel="stylesheet" href="assets/css/media-posts.css">
  <title>Admin · The Social Club</title>
</head>
<body>
  <div class="admin">
    <aside class="admin-side">
      <a class="app-brand admin-logo" href="index.php">The Social Club</a>
      <nav class="admin-nav" aria-label="Admin sections">
        <a href="#users">Manage users</a><a href="#content">Moderate content</a><a href="#features">Manage features</a><a href="#trends">Analyze trends</a><a href="#algorithm-lab">Algorithm Lab</a><a href="#trending-topics">Trending topics</a><a href="#notice">System post</a>
      </nav>
      <div class="admin-side__foot"><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn" type="submit">Log out</button></form></div>
    </aside>
    <main class="admin-main">
      <header class="admin-top"><div><p class="eyebrow">Dashboard</p><h1>Admin dashboard</h1></div><fieldset class="theme-picker" aria-label="Choose theme"><legend>Theme</legend><label><input id="theme-tech" type="radio" name="theme" checked><span>Tech</span></label><label><input id="theme-ocean" type="radio" name="theme"><span>Ocean</span></label><label><input id="theme-forest" type="radio" name="theme"><span>Forest</span></label><label><input id="theme-mocha" type="radio" name="theme"><span>Mocha</span></label><label><input id="theme-sleek" type="radio" name="theme"><span>Dark</span></label></fieldset></header>
      <?php if ($flash): ?><p class="admin-flash<?= !empty($flash['error']) ? ' is-error' : '' ?>" role="status"><?= e($flash['message']) ?></p><?php endif; ?>

      <section class="panel" id="users">
        <h2>Manage users</h2><p class="lede">Search members, review account status, and manage access.</p>
        <form class="toolbar" method="get" action="admin.php#users"><input type="hidden" name="user_page" value="1"><label class="field"><span class="sr-only">Search users</span><input type="search" name="user_q" value="<?= e($userSearch) ?>" placeholder="Search username or email"></label><label class="field"><span class="sr-only">Filter status</span><select name="user_status"><option value="all"<?= $userStatus === 'all' ? ' selected' : '' ?>>All statuses</option><option value="active"<?= $userStatus === 'active' ? ' selected' : '' ?>>Active</option><option value="suspended"<?= $userStatus === 'suspended' ? ' selected' : '' ?>>Suspended</option></select></label><button class="chip" type="submit">Search</button></form>
        <div class="table-wrap"><table><thead><tr><th>Member</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th><th>Posts</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($users as $member): ?><tr><td><span class="admin-member"><?php if (!empty($member['avatar'])): ?><img src="../<?= e($member['avatar']) ?>" alt=""><?php else: ?><span><?= e(strtoupper(substr($member['username'], 0, 1))) ?></span><?php endif; ?><strong><?= e($member['username']) ?></strong></span></td><td><?= e($member['email']) ?></td><td><?= e(ucfirst($member['role'])) ?></td><td><span class="status-badge status-badge--<?= e($member['status']) ?>"><?= e(ucfirst($member['status'])) ?></span></td><td><?= e(date('M j, Y', strtotime($member['created_at']))) ?></td><td><?= (int) $member['post_count'] ?></td><td><?php if ($member['role'] !== 'admin'): ?><div class="admin-actions"><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $member['id'] ?>"><input type="hidden" name="action" value="<?= $member['status'] === 'suspended' ? 'unsuspend_user' : 'suspend_user' ?>"><button class="chip" type="submit"><?= $member['status'] === 'suspended' ? 'Unsuspend' : 'Suspend' ?></button></form><form method="post" action="admin-actions.php" onsubmit="return confirm('Delete this user and their dependent data? This cannot be undone.')"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $member['id'] ?>"><input type="hidden" name="action" value="delete_user"><button class="chip chip--danger" type="submit">Delete</button></form></div><?php else: ?><span class="muted">Protected</span><?php endif; ?></td></tr><?php endforeach; ?>
        <?php if (!$users): ?><tr><td colspan="7"><p class="empty-state">No users match this filter.</p></td></tr><?php endif; ?></tbody></table></div>
        <?php if ($userPages > 1): ?><nav class="admin-pagination" aria-label="User pages"><?php for ($page = 1; $page <= $userPages; $page++): ?><a class="chip<?= $page === $userPage ? ' is-current' : '' ?>" href="<?= e(adminPageUrl(['user_page' => $page])) ?>#users"><?= $page ?></a><?php endfor; ?></nav><?php endif; ?>
      </section>

      <section class="panel" id="content"><h2>Moderate content</h2><p class="lede">Review posts, comments, reports, and member feedback.</p><nav class="admin-tabs" aria-label="Moderation views"><a class="<?= $contentTab === 'posts' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'posts'])) ?>#content">Posts</a><a class="<?= $contentTab === 'comments' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'comments'])) ?>#content">Comments</a><a class="<?= $contentTab === 'reported' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'reported'])) ?>#content">Reported</a><a class="<?= $contentTab === 'feedback' ? 'is-active' : '' ?>" href="<?= e(adminPageUrl(['content_tab' => 'feedback'])) ?>#content">Feedback</a></nav>
        <?php if ($contentTab === 'posts'): ?><div class="moderation-list"><?php foreach ($posts as $post): ?><article class="moderation-item"><div><strong>@<?= e($post['username']) ?></strong><time><?= e(date('M j, Y · H:i', strtotime($post['created_at']))) ?></time><p><?= e($post['content'] ?: '[Media post]') ?></p><small><?= (int) $post['report_count'] ?> report(s) · <?= $post['is_removed'] ? 'Removed' : 'Visible' ?></small></div><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="action" value="<?= $post['is_removed'] ? 'restore_post' : 'remove_post' ?>"><button class="chip<?= !$post['is_removed'] ? ' chip--danger' : '' ?>" type="submit"><?= $post['is_removed'] ? 'Restore' : 'Remove' ?></button></form></article><?php endforeach; ?><?php if (!$posts): ?><p class="empty-state">No posts found.</p><?php endif; ?></div>
        <?php elseif ($contentTab === 'comments'): ?><div class="moderation-list"><?php foreach ($comments as $comment): ?><article class="moderation-item"><div><strong>@<?= e($comment['username']) ?></strong><time><?= e(date('M j, Y · H:i', strtotime($comment['created_at']))) ?></time><p><?= e($comment['content']) ?></p><small><?= (int) $comment['report_count'] ?> report(s) · <?= $comment['is_removed'] ? 'Removed' : 'Visible' ?></small></div><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $comment['id'] ?>"><input type="hidden" name="action" value="<?= $comment['is_removed'] ? 'restore_comment' : 'remove_comment' ?>"><button class="chip<?= !$comment['is_removed'] ? ' chip--danger' : '' ?>" type="submit"><?= $comment['is_removed'] ? 'Restore' : 'Remove' ?></button></form></article><?php endforeach; ?><?php if (!$comments): ?><p class="empty-state">No comments found.</p><?php endif; ?></div>
        <?php else: ?><div class="moderation-list"><?php foreach ($reports as $report): ?><article class="moderation-item"><div><strong><?= e($report['post_id'] ? 'Post' : 'Comment') ?> by @<?= e($report['author'] ?? 'unknown') ?></strong><time>Reported by @<?= e($report['reporter']) ?> · <?= e(date('M j, Y · H:i', strtotime($report['created_at']))) ?></time><p><?= e($report['reason'] ?: 'No reason provided') ?></p><small><?= e($report['post_content'] ?? $report['comment_content'] ?? 'Content unavailable') ?></small></div><?php if ($report['status'] === 'open'): ?><form method="post" action="report-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="resolve"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>"><button class="chip" type="submit">Resolve</button></form><?php else: ?><span class="status-badge">Resolved</span><?php endif; ?></article><?php endforeach; ?><?php if (!$reports): ?><p class="empty-state">No reports found.</p><?php endif; ?></div><?php endif; ?>
      </section>

      <section class="panel" id="features"><h2>Manage features</h2><p class="lede">Turn platform features on or off. Disabled features are also blocked server-side.</p><div class="feature-list"><?php foreach ($features as $feature): ?><article class="feature-row"><div><strong><?= e($feature['label']) ?></strong><p><?= e($feature['description']) ?></p><small><?= $feature['is_enabled'] ? 'Enabled' : 'Disabled' ?><?= $feature['updated_at'] ? ' · Updated ' . e($feature['updated_at']) : '' ?></small></div><form method="post" action="feature-actions.php"<?= !$feature['is_enabled'] ? '' : (in_array($feature['feature_key'], ['posting', 'messaging'], true) ? ' onsubmit="return confirm(\'Disable this feature?\')"' : '') ?>><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="feature_key" value="<?= e($feature['feature_key']) ?>"><input type="hidden" name="is_enabled" value="<?= $feature['is_enabled'] ? 0 : 1 ?>"><button class="chip<?= $feature['is_enabled'] ? '' : ' chip--danger' ?>" type="submit"><?= $feature['is_enabled'] ? 'Disable' : 'Enable' ?></button></form></article><?php endforeach; ?><?php if (!$features): ?><p class="empty-state">No feature settings found. Features remain available.</p><?php endif; ?></div></section>
      <section class="panel" id="trends"><div class="trends-heading"><div><h2>Analyze trends</h2><p class="lede">Engagement and popular-content reports from active members.</p></div><form class="toolbar trends-filter" method="get" action="admin.php#trends"><label class="field">Date range<select name="range"><option value="7"<?= $trendRange === '7' ? ' selected' : '' ?>>Last 7 days</option><option value="30"<?= $trendRange === '30' ? ' selected' : '' ?>>Last 30 days</option><option value="all"<?= $trendRange === 'all' ? ' selected' : '' ?>>All time</option></select></label><button class="chip" type="submit">Apply</button><a class="chip" href="admin-export.php?range=<?= e($trendRange) ?>">Export CSV</a></form></div><div class="stats"><?php foreach ([['users','Users'],['new_users','New users'],['posts','Posts'],['comments','Comments'],['likes','Likes'],['shares','Shares'],['messages','Messages'],['engagement_rate','Engagement rate']] as [$key,$label]): ?><div class="stat"><strong><?= e($overview[$key]) ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?></div><div class="trend-charts"><div class="chart-card"><h3>Daily activity</h3><canvas id="activity-chart" aria-label="Daily posts, comments and likes chart"></canvas><p class="chart-fallback" id="activity-fallback" hidden>Charts are unavailable in this browser.</p></div><div class="chart-card"><h3>New signups</h3><canvas id="signup-chart" aria-label="Daily new signups chart"></canvas><p class="chart-fallback" id="signup-fallback" hidden>Charts are unavailable in this browser.</p></div></div><div class="trend-tables"><div><h3>Top posts</h3><div class="table-wrap"><table><thead><tr><th>Post</th><th>Score</th><th>Likes</th><th>Comments</th><th>Shares</th></tr></thead><tbody><?php foreach ($topPosts as $row): ?><tr><td><a href="post.php?id=<?= (int)$row['id'] ?>">@<?= e($row['username']) ?>: <?= e(mb_strimwidth($row['content'] ?: '[Media post]', 0, 60, '…')) ?></a></td><td><?= (int)$row['score'] ?></td><td><?= (int)$row['likes'] ?></td><td><?= (int)$row['comments'] ?></td><td><?= (int)$row['shares'] ?></td></tr><?php endforeach; ?><?php if (!$topPosts): ?><tr><td colspan="5">No data for this period.</td></tr><?php endif; ?></tbody></table></div></div><div><h3>Most active users</h3><div class="table-wrap"><table><thead><tr><th>User</th><th>Score</th><th>Posts</th><th>Comments</th><th>Likes</th></tr></thead><tbody><?php foreach ($activeUsers as $row): ?><tr><td>@<?= e($row['username']) ?></td><td><?= (int)$row['score'] ?></td><td><?= (int)$row['posts'] ?></td><td><?= (int)$row['comments'] ?></td><td><?= (int)$row['likes'] ?></td></tr><?php endforeach; ?><?php if (!$activeUsers): ?><tr><td colspan="5">No data for this period.</td></tr><?php endif; ?></tbody></table></div></div><div><h3>Most followed users</h3><ul class="rank"><?php foreach ($followedUsers as $row): ?><li><span>@<?= e($row['username']) ?></span><strong><?= (int)$row['followers'] ?></strong></li><?php endforeach; ?><?php if (!$followedUsers): ?><li>No data for this period.</li><?php endif; ?></ul></div><div><h3>Top search terms</h3><ul class="rank"><?php foreach ($searchTerms as $row): ?><li><span><?= e($row['term']) ?></span><strong><?= (int)$row['searches'] ?></strong></li><?php endforeach; ?><?php if (!$searchTerms): ?><li>No data for this period.</li><?php endif; ?></ul></div></div><p class="lede">Moderation: <?= (int)$moderation['open_reports'] ?> open reports · <?= (int)$moderation['removed_posts'] ?> removed posts · <?= (int)$moderation['removed_comments'] ?> removed comments · <?= (int)$moderation['suspended_users'] ?> suspended users.</p></section>
      <section class="panel" id="notice"><h2>System post</h2><p class="lede">If people cannot log in or post, publish a site-wide notice from here. It is saved as a system post.</p><form class="notice-form" action="#notice" method="get"><label class="field">Notice<textarea name="caption" maxlength="500" required placeholder="We're fixing login issues. Hang tight — your posts are safe."></textarea></label><label class="field">Optional image<input type="file" name="image" accept="image/*"></label><button class="btn" type="submit" disabled>Publish notice</button></form><ul class="cards"><li>No system posts loaded.</li></ul></section>
    <?php if ($contentTab === 'feedback'): ?><section class="panel" id="feedback-admin"><h2>Feedback</h2><div class="moderation-list"><?php foreach ($feedback as $item): ?><article class="moderation-item"><div><strong><?= e(ucfirst($item['category'])) ?> · @<?= e($item['username'] ?? 'deleted user') ?></strong><time><?= e(date('M j, Y · H:i', strtotime($item['created_at']))) ?></time><p><?= nl2br(e($item['message'])) ?></p><small><?= e(ucfirst($item['status'])) ?></small></div><?php if ($item['status'] !== 'resolved'): ?><form method="post" action="admin-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int) $item['id'] ?>"><button class="chip" name="action" value="<?= $item['status'] === 'new' ? 'read_feedback' : 'resolve_feedback' ?>" type="submit"><?= $item['status'] === 'new' ? 'Mark read' : 'Resolve' ?></button></form><?php endif; ?></article><?php endforeach; ?><?php if (!$feedback): ?><p class="empty-state">No feedback found.</p><?php endif; ?></div></section><?php endif; ?>
      <section class="panel" id="trending-topics"><h2>Trending topics</h2><p class="lede">Top topics by post count and engagement in the selected range.</p><ul class="rank"><?php foreach ($trendingTopics as $row): ?><li><span>#<?= e($row['topic']) ?></span><strong><?= (int)$row['posts'] ?> posts · <?= (int)$row['engagement'] ?> engagement</strong></li><?php endforeach; ?><?php if (!$trendingTopics): ?><li>No topic data for this period.</li><?php endif; ?></ul></section>
      <section class="panel" id="algorithm-lab"><h2>Algorithm Lab</h2><p class="lede">Inspect the recommender on demo users. Only “Apply for real” changes a persona.</p>
        <form class="toolbar" method="get" action="admin.php#algorithm-lab"><label class="field">Demo user<select name="lab_user"><?php foreach ($labUsers as $labMember): ?><option value="<?= (int)$labMember['id'] ?>"<?= (int)$labMember['id']===$labUserId?' selected':'' ?>><?= e($labMember['username']) ?></option><?php endforeach; ?></select></label><button class="chip" type="submit">Inspect</button></form>
        <div class="stats"><div class="stat"><strong><?= (int)$labStats['demo_users'] ?></strong><span>Demo users</span></div><div class="stat"><strong><?= (int)$labStats['posts'] ?></strong><span>Posts</span></div><div class="stat"><strong><?= (int)$labStats['likes'] ?></strong><span>Likes</span></div><div class="stat"><strong><?= (int)($labPersona['interaction_count'] ?? 0) ?></strong><span>Interactions</span></div></div>
        <?php if ($labUserId): ?><p><strong>True interests:</strong> <?= e(implode(', ', $labTruth[(string)$labUserId]['interests'] ?? ['not available'])) ?></p><p><strong>Persona terms:</strong> <?= e(implode(', ', array_keys(array_slice(json_decode((string)($labPersona['vector'] ?? '{}'), true) ?: [], 0, 15, true)))) ?></p>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>Preview</th><th>Author</th><th>Topic</th><th>Similarity</th><th>Bucket</th><th>Reason</th><th>Action</th></tr></thead><tbody><?php foreach ($labFeed as $position=>$labPost): ?><tr><td><?= $position+1 ?></td><td><?= e(mb_strimwidth((string)($labPost['content'] ?: '[media]'),0,80,'…')) ?></td><td><?= e($labPost['username']) ?></td><td><?= e(labTopic((string)$labPost['content'])) ?></td><td><?= e(number_format((float)($labPost['similarity'] ?? 0),3)) ?></td><td><?= e($labPost['bucket'] ?? '') ?></td><td><?= e($labPost['reason'] ?? '') ?></td><td><form method="post" action="algorithm-lab-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="user_id" value="<?= $labUserId ?>"><input type="hidden" name="post_id" value="<?= (int)$labPost['id'] ?>"><button class="chip" name="action" value="simulate" type="submit">Simulate like</button><button class="chip chip--danger" name="action" value="apply" type="submit" onclick="return confirm('Apply this simulated like to the real persona?')">Apply for real</button></form></td></tr><?php endforeach; ?><?php if (!$labFeed): ?><tr><td colspan="8">No feed data. Run the demo seeder and backfill first.</td></tr><?php endif; ?></tbody></table></div><form method="post" action="algorithm-lab-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="user_id" value="<?= $labUserId ?>"><button class="chip" name="action" value="reset" type="submit">Reset persona view</button></form><?php endif; ?></section>
    </main>
  </div>
</body>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script><script>const activity=<?= json_encode($dailyActivity) ?>, signups=<?= json_encode($signups) ?>;function drawCharts(){if(typeof Chart==='undefined'){document.querySelectorAll('.chart-fallback').forEach(e=>e.hidden=false);return;}const styles=getComputedStyle(document.body),accent=styles.getPropertyValue('--accent').trim()||'#6366f1',muted=styles.getPropertyValue('--text-secondary').trim()||'#64748b';new Chart(document.getElementById('activity-chart'),{type:'line',data:{labels:activity.map(x=>x.date),datasets:['posts','comments','likes'].map((k,i)=>({label:k,data:activity.map(x=>x[k]),borderColor:[accent,muted,'#22c55e'][i],tension:.25}))},options:{responsive:true,maintainAspectRatio:false}});new Chart(document.getElementById('signup-chart'),{type:'line',data:{labels:signups.map(x=>x.date),datasets:[{label:'Signups',data:signups.map(x=>x.signups),borderColor:accent,tension:.25}]},options:{responsive:true,maintainAspectRatio:false}})}window.addEventListener('load',drawCharts);</script>
</html>
