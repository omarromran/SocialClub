<?php
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Seed is available only from localhost.');
}

require_once __DIR__ . '/../config/db.php';

$db = getDB();
$adminCheck = $db->prepare("SELECT id FROM users WHERE role = ? LIMIT 1");
$adminCheck->execute(['admin']);

if ($adminCheck->fetch()) {
    exit('Seed refused: an admin user already exists.');
}

$features = [
    ['posting', 'Posting', 'Create new posts.'], ['comments', 'Comments', 'Reply to posts.'],
    ['likes', 'Likes', 'Like and unlike posts.'], ['shares', 'Shares', 'Share posts into messages.'],
    ['messaging', 'Messaging', 'Send direct messages.'], ['search', 'Search', 'Search people and posts.'],
    ['follow', 'Following', 'Follow other members.'], ['media_uploads', 'Media uploads', 'Upload media attachments.'],
    ['recommendations', 'Recommendations', 'Personalized For you feed and suggestions.'],
];

try {
    $db->beginTransaction();

    $featureInsert = $db->prepare(
        'INSERT IGNORE INTO features (name, feature_key, label, description, is_enabled) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($features as [$key, $label, $description]) {
        $featureInsert->execute([$key, $key, $label, $description, 1]);
    }

    $userInsert = $db->prepare(
        'INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)'
    );
    $userInsert->execute([
        'admin',
        'admin@socialclub.test',
        password_hash('thesocialclubadmin', PASSWORD_DEFAULT),
        'admin',
    ]);

    $demoUsers = [];
    $demoInsert = $db->prepare('INSERT INTO users (username, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)');
    for ($i = 1; $i <= 5; $i++) {
        $demoInsert->execute(['member' . $i, 'member' . $i . '@socialclub.test', password_hash('Member@123', PASSWORD_DEFAULT), 'user', date('Y-m-d H:i:s', strtotime('-' . ($i * 3) . ' days'))]);
        $demoUsers[] = (int) $db->lastInsertId();
    }
    $db->prepare('UPDATE users SET is_private = 1 WHERE id IN (?, ?)')->execute([$demoUsers[1], $demoUsers[3]]);
    $followInsert = $db->prepare('INSERT INTO follows (follower_id, following_id, status) VALUES (?, ?, ?)');
    $followInsert->execute([$demoUsers[0], $demoUsers[1], 'pending']);
    $followInsert->execute([$demoUsers[2], $demoUsers[1], 'pending']);
    $followInsert->execute([$demoUsers[0], $demoUsers[2], 'accepted']);
    $notificationInsert = $db->prepare('INSERT INTO notifications (user_id, type, from_user_id) VALUES (?, ?, ?)');
    $notificationInsert->execute([$demoUsers[1], 'follow_request', $demoUsers[0]]);
    $notificationInsert->execute([$demoUsers[1], 'follow_request', $demoUsers[2]]);
    $postInsert = $db->prepare('INSERT INTO posts (user_id, content, created_at) VALUES (?, ?, ?)');
    $postIds = [];
    $topics = [
        ['sports', 'football', 'Training tips for the weekend match #sports #football'],
        ['food', 'cooking', 'A simple recipe for a warm family dinner #food #cooking'],
        ['tech', 'php', 'Building a faster PHP app with clean database queries #tech #php'],
        ['travel', 'adventure', 'A quiet travel guide to places worth exploring #travel #adventure'],
        ['music', 'guitar', 'Practicing a new melody and sharing the playlist #music #guitar'],
    ];
    for ($i = 0; $i < 25; $i++) {
        $owner = $demoUsers[$i % count($demoUsers)];
        $topic = $topics[$i % count($topics)];
        $postInsert->execute([$owner, $topic[2] . ' Demo post #' . ($i + 1), date('Y-m-d H:i:s', strtotime('-' . ($i * 2) . ' hours'))]);
        $postIds[] = (int) $db->lastInsertId();
    }
    $linkPostInsert = $db->prepare('INSERT INTO posts (user_id, content, link_url, link_title, link_domain, created_at) VALUES (?, ?, ?, ?, ?, ?)');
    $linkPostInsert->execute([$demoUsers[0], 'A useful resource for the community.', 'https://www.php.net/docs.php', 'PHP documentation', 'www.php.net', date('Y-m-d H:i:s', strtotime('-1 day'))]);
    $linkPostInsert->execute([$demoUsers[1], 'Read more about secure database access.', 'https://www.php.net/pdo', 'PDO documentation', 'www.php.net', date('Y-m-d H:i:s', strtotime('-2 days'))]);
    $likeInsert = $db->prepare('INSERT IGNORE INTO likes (user_id, post_id, created_at) VALUES (?, ?, ?)');
    $commentInsert = $db->prepare('INSERT INTO comments (user_id, post_id, content, created_at) VALUES (?, ?, ?, ?)');
    $shareInsert = $db->prepare('INSERT INTO shares (user_id, post_id, created_at) VALUES (?, ?, ?)');
    $searchInsert = $db->prepare('INSERT INTO searches (user_id, query, created_at) VALUES (?, ?, ?)');
    foreach ($postIds as $index => $postId) {
        $likeInsert->execute([$demoUsers[($index + 1) % 5], $postId, date('Y-m-d H:i:s', strtotime('-' . $index . ' days'))]);
        if ($index % 2 === 0) $commentInsert->execute([$demoUsers[($index + 2) % 5], $postId, 'A useful demo reply.', date('Y-m-d H:i:s', strtotime('-' . $index . ' days'))]);
        if ($index % 3 === 0) $shareInsert->execute([$demoUsers[($index + 3) % 5], $postId, date('Y-m-d H:i:s', strtotime('-' . $index . ' days'))]);
    }
    foreach (['community', 'demo', 'update', 'member'] as $index => $term) $searchInsert->execute([$demoUsers[$index], $term, date('Y-m-d H:i:s', strtotime('-' . $index . ' days'))]);
    $feedbackInsert = $db->prepare('INSERT INTO feedback (user_id, category, message) VALUES (?, ?, ?)');
    $feedbackInsert->execute([$demoUsers[0], 'suggestion', 'Add a way to pin useful community posts.']);
    $feedbackInsert->execute([$demoUsers[1], 'bug', 'The demo feedback item is ready for review.']);

    $db->commit();
    echo 'Seed complete: admin user and default features created.';
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo 'Seed failed. Please check the database setup.';
}
