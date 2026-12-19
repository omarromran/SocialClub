<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
$user = requireLogin();
$db = getDB();
$requestQuery = $db->prepare('SELECT f.follower_id, u.username, u.avatar FROM follows f INNER JOIN users u ON u.id=f.follower_id WHERE f.following_id=? AND f.status="pending" AND u.status="active" ORDER BY f.created_at DESC');
$requestQuery->execute([$user['id']]); $followRequests = $requestQuery->fetchAll();
$acceptedQuery = $db->prepare('SELECT n.created_at, u.username, u.avatar FROM notifications n INNER JOIN users u ON u.id=n.from_user_id WHERE n.user_id=? AND n.type="follow_accepted" AND u.status="active" ORDER BY n.created_at DESC LIMIT 20');
$acceptedQuery->execute([$user['id']]); $acceptedNotifications = $acceptedQuery->fetchAll();

$activityQuery = $db->prepare(
    '(SELECT CONCAT("follow-", f.follower_id, "-", f.following_id, "-", f.created_at) AS activity_id,
             "follow" AS type, f.created_at, actor.username AS actor_username, actor.avatar AS actor_avatar,
             NULL AS post_id, NULL AS post_content, NULL AS media_url, NULL AS media_type, NULL AS media_mime, NULL AS media_alt, NULL AS link_url, NULL AS link_title, NULL AS link_domain, NULL AS detail
      FROM follows f INNER JOIN users actor ON actor.id = f.follower_id
      WHERE f.following_id = ? AND f.status = "accepted" AND f.follower_id <> ? AND actor.status = "active")
     UNION ALL
     (SELECT CONCAT("like-", l.user_id, "-", l.post_id) AS activity_id,
             "like" AS type, l.created_at, actor.username AS actor_username, actor.avatar AS actor_avatar,
             p.id AS post_id, p.content AS post_content, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, NULL AS detail
      FROM likes l INNER JOIN posts p ON p.id = l.post_id
      INNER JOIN users actor ON actor.id = l.user_id
      WHERE p.user_id = ? AND l.user_id <> ? AND p.is_removed = 0 AND actor.status = "active")
     UNION ALL
     (SELECT CONCAT("comment-", c.id) AS activity_id,
             "comment" AS type, c.created_at, actor.username AS actor_username, actor.avatar AS actor_avatar,
             p.id AS post_id, p.content AS post_content, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, c.content AS detail
      FROM comments c INNER JOIN posts p ON p.id = c.post_id
      INNER JOIN users actor ON actor.id = c.user_id
      WHERE p.user_id = ? AND c.user_id <> ? AND p.is_removed = 0 AND c.is_removed = 0 AND actor.status = "active")
     UNION ALL
     (SELECT CONCAT("share-", s.id) AS activity_id,
             "share" AS type, s.created_at, actor.username AS actor_username, actor.avatar AS actor_avatar,
             p.id AS post_id, p.content AS post_content, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, NULL AS detail
      FROM shares s INNER JOIN posts p ON p.id = s.post_id
      INNER JOIN users actor ON actor.id = s.user_id
      WHERE p.user_id = ? AND s.user_id <> ? AND p.is_removed = 0 AND actor.status = "active")
     UNION ALL
     (SELECT CONCAT("message-", m.id) AS activity_id,
             "message" AS type, m.created_at, actor.username AS actor_username, actor.avatar AS actor_avatar,
             NULL AS post_id, NULL AS post_content, NULL AS media_url, NULL AS media_type, NULL AS media_mime, NULL AS media_alt, NULL AS link_url, NULL AS link_title, NULL AS link_domain, m.content AS detail
      FROM messages m INNER JOIN users actor ON actor.id = m.sender_id
      WHERE m.receiver_id = ? AND actor.status = "active")
     ORDER BY created_at DESC, activity_id DESC'
);
$activityQuery->execute([
    $user['id'], $user['id'],
    $user['id'], $user['id'],
    $user['id'], $user['id'],
    $user['id'], $user['id'],
    $user['id'],
]);
$notifications = $activityQuery->fetchAll();

// Mark stored notification rows as read when the activity page is opened.
$markRead = $db->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
$markRead->execute([$user['id']]);
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css">
  <link rel="stylesheet" href="assets/css/base.css">
  <link rel="stylesheet" href="assets/css/components.css">
  <link rel="stylesheet" href="assets/css/layout.css">
  <link rel="stylesheet" href="assets/css/activity.css"><link rel="stylesheet" href="assets/css/media-posts.css">
  <title>My Notifications · The Social Club</title>
</head>
<body>
  <div class="app-shell">
  <?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
    <main class="app-main">
      <div class="app-main__content">
        <section class="page-panel activity-panel">
          <p class="eyebrow">Stay in the loop</p><h1 class="page-panel__title">My Notifications</h1><p class="activity-panel__intro">Likes, comments, shares, follows, and messages in one place.</p>
          <?php if ($followRequests): ?><section class="activity-requests" aria-labelledby="requests-title"><h2 id="requests-title">Follow requests</h2><?php foreach ($followRequests as $request): ?><article class="activity-item"><div class="activity-avatar"><?php if (!empty($request['avatar'])): ?><img src="../<?= e($request['avatar']) ?>" alt="<?= e($request['username']) ?>"><?php else: ?><?= e(strtoupper(substr($request['username'], 0, 1))) ?><?php endif; ?></div><div class="activity-content"><p><a href="profile.php?user=<?= rawurlencode($request['username']) ?>"><strong>@<?= e($request['username']) ?></strong></a> wants to follow you.</p><form class="activity-request-actions" method="post" action="follow-actions.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="target_id" value="<?= (int)$request['follower_id'] ?>"><button class="btn" name="action" value="accept_request" type="submit">Accept</button><button class="btn btn--outline" name="action" value="reject_request" type="submit">Reject</button></form></div></article><?php endforeach; ?></section><?php endif; ?>
          <?php foreach ($acceptedNotifications as $accepted): ?><article class="activity-item"><div class="activity-avatar"><?php if (!empty($accepted['avatar'])): ?><img src="../<?= e($accepted['avatar']) ?>" alt="<?= e($accepted['username']) ?>"><?php else: ?><?= e(strtoupper(substr($accepted['username'], 0, 1))) ?><?php endif; ?></div><div class="activity-content"><p><a href="profile.php?user=<?= rawurlencode($accepted['username']) ?>">@<?= e($accepted['username']) ?></a> accepted your follow request.</p><time datetime="<?= e($accepted['created_at']) ?>"><?= e(date('M j, Y · H:i', strtotime($accepted['created_at']))) ?></time></div></article><?php endforeach; ?>
          <?php if (!$notifications): ?>
            <p class="empty-state">Your activity will appear here.</p>
          <?php else: ?>
            <div class="activity-list">
              <?php foreach ($notifications as $notification): ?>
                <article class="activity-item">
                  <div class="activity-avatar">
                    <?php if (!empty($notification['actor_avatar'])): ?><img src="../<?= e($notification['actor_avatar']) ?>" alt="<?= e($notification['actor_username']) ?>">
                    <?php else: ?><?= e(strtoupper(substr($notification['actor_username'], 0, 1))) ?><?php endif; ?>
                  </div>
                  <div class="activity-content">
                    <p>
                      <a href="profile.php?user=<?= rawurlencode($notification['actor_username']) ?>"><strong>@<?= e($notification['actor_username']) ?></strong></a>
                      <?php if ($notification['type'] === 'follow'): ?> followed you.
                      <?php elseif ($notification['type'] === 'like'): ?> liked your <a href="post.php?id=<?= (int) $notification['post_id'] ?>">post</a>.
                      <?php elseif ($notification['type'] === 'comment'): ?> commented on your <a href="post.php?id=<?= (int) $notification['post_id'] ?>">post</a>.
                        <?php if ($notification['detail'] !== null): ?><span class="activity-comment">“<?= renderLinkifiedText($notification['detail']) ?>”</span><?php endif; ?>
                      <?php elseif ($notification['type'] === 'share'): ?> shared your <a href="post.php?id=<?= (int) $notification['post_id'] ?>">post</a>.
                      <?php elseif ($notification['type'] === 'message'): ?> sent you a message.
                        <?php if ($notification['detail'] !== null): ?><span class="activity-comment">“<?= renderLinkifiedText($notification['detail']) ?>”</span><?php endif; ?>
                      <?php endif; ?>
                    </p>
                    <?php if (in_array($notification['type'], ['like', 'comment', 'share'], true)): ?><?= renderPostMedia($notification) ?><?php endif; ?>
                    <time datetime="<?= e($notification['created_at']) ?>"><?= e(date('M j, Y · H:i', strtotime($notification['created_at']))) ?></time>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      </div>
    </main>
  </div>
  <script src="theme.js"></script>
</body>
</html>
