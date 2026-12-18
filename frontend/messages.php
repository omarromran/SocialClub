<?php
require_once __DIR__ . '/../backend/app/Models/auth.php';
require_once __DIR__ . '/../backend/app/Models/recommender.php';
$user = requireLogin();
requireFeature('messaging');
$db = getDB();
$messageError = '';

$sharedPostId = filter_var($_GET['share_post'] ?? $_POST['shared_post_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$sharedPost = null;
if ($sharedPostId) {
    $sharedQuery = $db->prepare(
        'SELECT p.id, p.user_id, p.content, u.username, u.avatar FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.id = ? AND p.is_hidden = 0 AND p.is_removed = 0 AND u.status = "active" LIMIT 1'
    );
    $sharedQuery->execute([$sharedPostId]);
    $sharedPost = $sharedQuery->fetch();
    if ($sharedPost && !canViewUserContent((int) $user['id'], (int) $sharedPost['user_id'])) { $sharedPost = null; $sharedPostId = null; }
    if (!$sharedPost) {
        $sharedPostId = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $content = trim($_POST['content'] ?? '');
    $receiverId = filter_var($_POST['receiver_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    $recipientName = trim($_POST['recipient'] ?? '');

    if (!verifyCsrf($_POST['csrf'] ?? null)) {
        $messageError = 'Invalid request.';
    } else {
        if (!$receiverId && $recipientName !== '') {
            $recipientQuery = $db->prepare('SELECT id, username FROM users WHERE username = ? AND status = ? LIMIT 1');
            $recipientQuery->execute([$recipientName, 'active']);
            $recipient = $recipientQuery->fetch();
            if ($recipient) {
                $receiverId = (int) $recipient['id'];
            }
        }

        $receiverQuery = $receiverId ? $db->prepare('SELECT id, username FROM users WHERE id = ? AND status = ? LIMIT 1') : null;
        if ($receiverQuery) {
            $receiverQuery->execute([$receiverId, 'active']);
            $recipient = $receiverQuery->fetch();
        }

        if (!$recipient) {
            $messageError = 'Choose an active user to message.';
        } elseif ((int) $recipient['id'] === (int) $user['id']) {
            $messageError = 'You cannot message yourself.';
        } elseif ($sharedPost && $sharedPostId) {
            requireFeature('shares');
            $content = 'Shared post from @' . $sharedPost['username'] . ': ' . $sharedPost['content'] . ' [post #' . $sharedPostId . ']';
            $insert = $db->prepare('INSERT INTO messages (sender_id, receiver_id, content) VALUES (?, ?, ?)');
            $insert->execute([$user['id'], $recipient['id'], $content]);
            $shareInsert = $db->prepare('INSERT INTO shares (user_id, post_id) VALUES (?, ?)');
            $shareInsert->execute([$user['id'], $sharedPostId]);
            try { updatePersona((int) $user['id'], $sharedPostId, 4); } catch (Throwable $error) { error_log('Recommendation share hook: ' . $error->getMessage()); }
            redirect('messages.php?with=' . rawurlencode($recipient['username']));
        } elseif ($content === '') {
            $messageError = 'Write a message before sending.';
        } elseif (strlen($content) > 2000) {
            $messageError = 'Messages must be 2000 characters or fewer.';
        } else {
            $insert = $db->prepare('INSERT INTO messages (sender_id, receiver_id, content) VALUES (?, ?, ?)');
            $insert->execute([$user['id'], $recipient['id'], $content]);
            redirect('messages.php?with=' . rawurlencode($recipient['username']));
        }
    }
}

$conversationQuery = $db->prepare(
    'SELECT m.id, m.sender_id, m.receiver_id, m.content, m.created_at, m.is_read,
            sender.username AS sender_username, sender.avatar AS sender_avatar,
            receiver.username AS receiver_username, receiver.avatar AS receiver_avatar
     FROM messages m
     INNER JOIN users sender ON sender.id = m.sender_id
      INNER JOIN users receiver ON receiver.id = m.receiver_id
      WHERE (m.sender_id = ? OR m.receiver_id = ?)
        AND sender.status = "active" AND receiver.status = "active"
     ORDER BY m.created_at DESC, m.id DESC'
);
$conversationQuery->execute([$user['id'], $user['id']]);
$conversationRows = $conversationQuery->fetchAll();
$conversations = [];
foreach ($conversationRows as $row) {
    $partnerId = (int) $row['sender_id'] === (int) $user['id'] ? (int) $row['receiver_id'] : (int) $row['sender_id'];
    $partnerName = (int) $row['sender_id'] === (int) $user['id'] ? $row['receiver_username'] : $row['sender_username'];
    $partnerAvatar = (int) $row['sender_id'] === (int) $user['id'] ? $row['receiver_avatar'] : $row['sender_avatar'];
    if (!isset($conversations[$partnerId])) {
        $conversations[$partnerId] = [
            'id' => $partnerId,
            'username' => $partnerName,
            'avatar' => $partnerAvatar,
            'last' => $row['content'],
            'last_at' => $row['created_at'],
            'unread' => 0,
        ];
    }
    if ((int) $row['receiver_id'] === (int) $user['id'] && !(int) $row['is_read']) {
        $conversations[$partnerId]['unread']++;
    }
}

$suggestedUsers = [];
if (!$conversations) {
    $suggestedQuery = $db->prepare(
        'SELECT id, username, avatar FROM users
         WHERE status = ? AND id <> ?
         ORDER BY created_at DESC, username ASC LIMIT 20'
    );
    $suggestedQuery->execute(['active', $user['id']]);
    $suggestedUsers = $suggestedQuery->fetchAll();
}

$partner = null;
$withUsername = trim($_GET['with'] ?? '');
if ($withUsername !== '') {
    $partnerQuery = $db->prepare('SELECT id, username, avatar FROM users WHERE username = ? AND status = ? LIMIT 1');
    $partnerQuery->execute([$withUsername, 'active']);
    $partner = $partnerQuery->fetch();
}

$thread = [];
if ($partner) {
    $threadQuery = $db->prepare(
        'SELECT m.content, m.created_at, m.sender_id, u.username
         FROM messages m INNER JOIN users u ON u.id = m.sender_id
         INNER JOIN users receiver ON receiver.id = m.receiver_id
         WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
           AND u.status = "active" AND receiver.status = "active"
         ORDER BY m.created_at ASC'
    );
    $threadQuery->execute([$user['id'], $partner['id'], $partner['id'], $user['id']]);
    $thread = $threadQuery->fetchAll();
    $read = $db->prepare('UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ?');
    $read->execute([$partner['id'], $user['id']]);
}

foreach ($thread as &$message) {
    $message['shared_username'] = null;
    if (preg_match('/^Shared post from @([A-Za-z0-9_]+): (.*) \[post #(\d+)\]$/s', $message['content'], $sharedMatch)) {
        $sharedPosterQuery = $db->prepare(
        'SELECT p.user_id, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, u.username FROM posts p INNER JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.is_removed = 0 AND u.status = "active" LIMIT 1'
        );
            $sharedPosterQuery->execute([(int) $sharedMatch[3]]);
        $sharedPoster = $sharedPosterQuery->fetch();
        if ($sharedPoster && canViewUserContent((int) $user['id'], (int) $sharedPoster['user_id'])) {
            $message['shared_username'] = $sharedPoster['username'];
            $message['shared_content'] = $sharedMatch[2];
            $message['shared_post_id'] = (int) $sharedMatch[3];
            $message['shared_media_url'] = $sharedPoster['media_url'];
            $message['shared_media_type'] = $sharedPoster['media_type'];
            $message['shared_media_mime'] = $sharedPoster['media_mime'];
            $message['shared_media_alt'] = $sharedPoster['media_alt'];
            $message['shared_link_url'] = $sharedPoster['link_url'];
            $message['shared_link_title'] = $sharedPoster['link_title'];
            $message['shared_link_domain'] = $sharedPoster['link_domain'];
        } else {
            $message['shared_removed'] = true;
        }
    }
}
unset($message);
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
  <link rel="stylesheet" href="assets/css/messages.css?v=8"><link rel="stylesheet" href="assets/css/media-posts.css">
  <title>Messages · The Social Club</title>
</head>
<body>
  <div class="app-shell">
    <?php require __DIR__ . '/../backend/app/Views/partials/nav.php'; ?>
    <main class="app-main">
      <div class="app-main__content app-main__content--messages">
        <div class="dm-shell<?= $partner ? ' has-active-thread' : '' ?>" id="dm-shell">
          <section class="dm-inbox" aria-label="Direct message conversations">
            <header class="dm-inbox__header">
              <h1 class="dm-inbox__title">Messages</h1>
              <button class="dm-icon-btn" id="new-message-btn" type="button" aria-label="New message" title="New message">+</button>
            </header>
            <ul class="dm-inbox__list" id="conversations-list" role="list">
              <?php if (!$conversations): ?>
                <?php if ($suggestedUsers): ?>
                  <li class="dm-list-label">Start a conversation</li>
                  <?php foreach ($suggestedUsers as $suggestedUser): ?>
                    <li class="dm-conv-item">
                      <a href="messages.php?with=<?= rawurlencode($suggestedUser['username']) ?>" class="dm-conv-link">
                        <div class="dm-avatar dm-avatar--sm"><?php if (!empty($suggestedUser['avatar'])): ?><img src="../<?= e($suggestedUser['avatar']) ?>" alt=""><?php else: ?><?= e(strtoupper(substr($suggestedUser['username'], 0, 1))) ?><?php endif; ?></div>
                        <div class="dm-conv-body"><strong class="dm-conv-name">@<?= e($suggestedUser['username']) ?></strong><span class="dm-conv-preview">Open conversation</span></div>
                      </a>
                    </li>
                  <?php endforeach; ?>
                <?php else: ?>
                  <li class="dm-empty-state"><strong>No messages yet</strong><p>Start a conversation from a user profile.</p></li>
                <?php endif; ?>
              <?php else: ?>
                <?php foreach ($conversations as $conversation): ?>
                  <li class="dm-conv-item<?= $partner && (int) $partner['id'] === $conversation['id'] ? ' is-active' : '' ?><?= $conversation['unread'] ? ' is-unread' : '' ?>">
                    <a href="messages.php?with=<?= rawurlencode($conversation['username']) ?>" class="dm-conv-link">
                      <div class="dm-avatar dm-avatar--sm">
                        <?php if (!empty($conversation['avatar'])): ?><img src="../<?= e($conversation['avatar']) ?>" alt=""><?php else: ?><?= e(strtoupper(substr($conversation['username'], 0, 1))) ?><?php endif; ?>
                      </div>
                      <div class="dm-conv-body">
                        <div class="dm-conv-row"><strong class="dm-conv-name">@<?= e($conversation['username']) ?></strong><time class="dm-conv-time" datetime="<?= e($conversation['last_at']) ?>"><?= e(date('M j, H:i', strtotime($conversation['last_at']))) ?></time></div>
                        <p class="dm-conv-preview"><?= e($conversation['last']) ?></p>
                      </div>
                      <?php if ($conversation['unread']): ?><span class="dm-unread-badge"><?= (int) $conversation['unread'] ?></span><?php endif; ?>
                    </a>
                  </li>
                <?php endforeach; ?>
              <?php endif; ?>
            </ul>
          </section>

          <section class="dm-thread" aria-label="Conversation thread">
            <?php if ($partner): ?>
              <div class="dm-thread-view">
                <header class="dm-thread__header">
                  <a class="dm-thread__partner" href="profile.php?user=<?= rawurlencode($partner['username']) ?>">
                    <span class="dm-avatar dm-avatar--sm" aria-hidden="true"><?php if (!empty($partner['avatar'])): ?><img src="../<?= e($partner['avatar']) ?>" alt=""><?php else: ?><?= e(strtoupper(substr($partner['username'], 0, 1))) ?><?php endif; ?></span>
                    <span class="dm-thread__partner-info"><strong class="dm-thread__partner-name"><?= e($partner['username']) ?></strong><span class="dm-thread__partner-username">View profile</span></span>
                  </a>
                </header>
                <div class="dm-thread__messages" role="log" aria-live="polite">
                  <?php foreach ($thread as $message): ?>
                    <div class="dm-message <?= (int) $message['sender_id'] === (int) $user['id'] ? 'dm-message--outgoing' : 'dm-message--incoming' ?>">
                      <div class="dm-message__bubble">
                        <?php if (!empty($message['shared_username'])): ?>
                          <article class="dm-shared-post">
                            <div class="dm-shared-post__open">
                              <span class="dm-shared-post__eyebrow">Shared post</span>
                              <p><?= renderLinkifiedText($message['shared_content'] ?? '') ?></p>
                              <?= renderPostMedia(['media_url' => $message['shared_media_url'] ?? null, 'media_type' => $message['shared_media_type'] ?? null, 'media_mime' => $message['shared_media_mime'] ?? null, 'media_alt' => $message['shared_media_alt'] ?? null, 'link_url' => $message['shared_link_url'] ?? null, 'link_title' => $message['shared_link_title'] ?? null, 'link_domain' => $message['shared_link_domain'] ?? null]) ?>
                              <a class="dm-shared-post__link" href="post.php?id=<?= (int) $message['shared_post_id'] ?>">View post</a>
                            </div>
                            <a class="dm-shared-post__author" href="profile.php?user=<?= rawurlencode($message['shared_username']) ?>">@<?= e($message['shared_username']) ?></a>
                          </article>
                        <?php elseif (!empty($message['shared_removed'])): ?>
                          This post was removed.
                        <?php else: ?>
                          <?= renderLinkifiedText($message['content']) ?>
                        <?php endif; ?>
                      </div>
                      <time class="dm-message__meta" datetime="<?= e($message['created_at']) ?>"><?= e(date('M j, H:i', strtotime($message['created_at']))) ?></time>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="dm-composer">
                <?php if ($sharedPost): ?><p class="dm-preview-banner">Sharing post from @<?= e($sharedPost['username']) ?>.</p><?php endif; ?>
                <form class="dm-composer__form" method="post" action="messages.php?with=<?= rawurlencode($partner['username']) ?>">
                  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                  <input type="hidden" name="receiver_id" value="<?= (int) $partner['id'] ?>">
                  <?php if ($sharedPostId): ?><input type="hidden" name="shared_post_id" value="<?= (int) $sharedPostId ?>"><?php endif; ?>
                  <?php if (!$sharedPostId): ?><textarea class="dm-composer__input" name="content" rows="1" placeholder="Write a message..." required><?= e($_POST['content'] ?? '') ?></textarea><?php endif; ?>
                  <button class="dm-composer__send-btn dm-composer__send-btn--label" type="submit"><?= $sharedPostId ? 'Share' : 'Send' ?></button>
                </form>
                </div>
              </div>
            <?php else: ?>
              <div class="dm-placeholder" id="dm-placeholder">
                <h2>Start a conversation</h2>
                <p>Enter a username to open a private conversation.</p>
                <form class="page-form" method="get" action="messages.php">
                  <?php if ($sharedPostId): ?><input type="hidden" name="share_post" value="<?= (int) $sharedPostId ?>"><?php endif; ?>
                  <label class="field">Username<input name="with" required></label>
                  <button class="btn" type="submit">Open conversation</button>
                </form>
                <?php if ($sharedPost): ?><p class="message">Choose a username to share this post.</p><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($messageError): ?><p class="message" role="alert"><?= e($messageError) ?></p><?php endif; ?>
          </section>
        </div>
      </div>
    </main>
  </div>
  <script src="theme.js"></script>
  <script src="messages.js"></script>
</body>
</html>
