<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();
$db = getDB();
$messageError = '';

$sharedPostId = filter_var($_GET['share_post'] ?? $_POST['shared_post_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$sharedPost = null;
if ($sharedPostId) {
    $sharedQuery = $db->prepare(
        'SELECT p.id, p.content, u.username FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.id = ? AND p.is_hidden = 0 LIMIT 1'
    );
    $sharedQuery->execute([$sharedPostId]);
    $sharedPost = $sharedQuery->fetch();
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
            $content = 'Shared post from @' . $sharedPost['username'] . ': ' . $sharedPost['content'] . ' [post #' . $sharedPostId . ']';
            $insert = $db->prepare('INSERT INTO messages (sender_id, receiver_id, content) VALUES (?, ?, ?)');
            $insert->execute([$user['id'], $recipient['id'], $content]);
            $shareInsert = $db->prepare('INSERT INTO shares (user_id, post_id) VALUES (?, ?)');
            $shareInsert->execute([$user['id'], $sharedPostId]);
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
    'SELECT m.id, m.sender_id, m.receiver_id, m.content, m.created_at,
            sender.username AS sender_username, receiver.username AS receiver_username
     FROM messages m
     INNER JOIN users sender ON sender.id = m.sender_id
     INNER JOIN users receiver ON receiver.id = m.receiver_id
     WHERE m.sender_id = ? OR m.receiver_id = ?
     ORDER BY m.created_at ASC'
);
$conversationQuery->execute([$user['id'], $user['id']]);
$conversationRows = $conversationQuery->fetchAll();
$conversations = [];
foreach ($conversationRows as $row) {
    $partnerId = (int) $row['sender_id'] === (int) $user['id'] ? (int) $row['receiver_id'] : (int) $row['sender_id'];
    $partnerName = (int) $row['sender_id'] === (int) $user['id'] ? $row['receiver_username'] : $row['sender_username'];
    $conversations[$partnerId] = ['id' => $partnerId, 'username' => $partnerName, 'last' => $row['content']];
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
         WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
         ORDER BY m.created_at ASC'
    );
    $threadQuery->execute([$user['id'], $partner['id'], $partner['id'], $user['id']]);
    $thread = $threadQuery->fetchAll();
    $read = $db->prepare('UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ?');
    $read->execute([$partner['id'], $user['id']]);
}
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
  <link rel="stylesheet" href="assets/css/messages.css">
  <title>Messages · The Social Club</title>
</head>
<body>
  <div class="app-shell">
    <?php require __DIR__ . '/../includes/nav.php'; ?>
    <main class="app-main">
      <div class="app-main__content app-main__content--messages">
        <div class="dm-shell" id="dm-shell">
          <section class="dm-inbox" aria-label="Direct message conversations">
            <header class="dm-inbox__header">
              <h1 class="dm-inbox__title">Messages</h1>
              <button class="dm-icon-btn" id="new-message-btn" type="button" aria-label="New message" title="New message">+</button>
            </header>
            <ul class="dm-inbox__list" id="conversations-list" role="list">
              <?php if (!$conversations): ?>
                <li class="dm-empty-state"><strong>No messages yet</strong><p>Start a conversation with someone from their profile.</p></li>
              <?php else: ?>
                <?php foreach ($conversations as $conversation): ?>
                  <li class="dm-conv-item<?= $partner && (int) $partner['id'] === $conversation['id'] ? ' is-active' : '' ?>">
                    <a href="messages.php?with=<?= rawurlencode($conversation['username']) ?>">
                      <strong><?= e($conversation['username']) ?></strong>
                      <span><?= e($conversation['last']) ?></span>
                    </a>
                  </li>
                <?php endforeach; ?>
              <?php endif; ?>
            </ul>
          </section>

          <section class="dm-thread" aria-label="Conversation thread">
            <?php if ($partner): ?>
              <div class="dm-thread-view">
                <header class="dm-thread__header"><h2><?= e($partner['username']) ?></h2></header>
                <div class="dm-thread__messages" role="log" aria-live="polite">
                  <?php foreach ($thread as $message): ?>
                    <p class="<?= (int) $message['sender_id'] === (int) $user['id'] ? 'is-mine' : '' ?>"><strong><?= e($message['username']) ?></strong> <?= e($message['content']) ?></p>
                  <?php endforeach; ?>
                </div>
                <?php if ($sharedPost): ?><p class="message">Sharing post from @<?= e($sharedPost['username']) ?>.</p><?php endif; ?>
                <form class="dm-composer__form" method="post" action="messages.php?with=<?= rawurlencode($partner['username']) ?>">
                  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                  <input type="hidden" name="receiver_id" value="<?= (int) $partner['id'] ?>">
                  <?php if ($sharedPostId): ?><input type="hidden" name="shared_post_id" value="<?= (int) $sharedPostId ?>"><?php endif; ?>
                  <?php if (!$sharedPostId): ?><textarea name="content" rows="2" placeholder="Write a message..." required><?= e($_POST['content'] ?? '') ?></textarea><?php endif; ?>
                  <button class="btn" type="submit"><?= $sharedPostId ? 'Share post' : 'Send' ?></button>
                </form>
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
