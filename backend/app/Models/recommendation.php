<?php
// Explainable recommendation helpers. All weights are intentionally bounded and auditable.

function availableGenres(): array
{
    // Keep legacy `general` rows valid in storage without exposing that category.
    return ['news' => 'News', 'technology' => 'Technology', 'sports' => 'Sports', 'food' => 'Food', 'travel' => 'Travel', 'music' => 'Music', 'gaming' => 'Gaming', 'movies' => 'Movies', 'fashion' => 'Fashion', 'business' => 'Business', 'fitness' => 'Fitness'];
}

function normalizeGenre(?string $genre): string
{
    $genre = strtolower(trim((string) $genre));
    return array_key_exists($genre, availableGenres()) ? $genre : 'general';
}

function genreLabel(?string $genre): string
{
    return availableGenres()[normalizeGenre($genre)];
}

function renderGenreControl(array $post, array $user, string $returnTo): string
{
    $genre = normalizeGenre($post['genre'] ?? 'general');
    if ($genre === 'general') return '';
    $postId = (int) ($post['id'] ?? 0);
    if ($postId <= 0 || (int) ($post['user_id'] ?? 0) !== (int) ($user['id'] ?? 0)) {
        return '<span class="post-card__genre">' . e(genreLabel($genre)) . '</span>';
    }
    $options = '';
    foreach (availableGenres() as $key => $label) {
        $selected = $key === $genre ? ' selected' : '';
        $options .= '<option value="' . e($key) . '"' . $selected . '>' . e($label) . '</option>';
    }
    return '<button class="post-card__genre post-genre-trigger" type="button" data-genre-modal="genre-modal-' . $postId . '" aria-haspopup="dialog">' . e(genreLabel($genre)) . '</button>'
        . '<dialog class="post-genre-modal" id="genre-modal-' . $postId . '"><form method="post" action="post-actions.php"><input type="hidden" name="csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="post_id" value="' . $postId . '"><input type="hidden" name="post_action" value="update_genre"><input type="hidden" name="return_to" value="' . e($returnTo) . '"><h2>Choose a label</h2><label class="field">Post label<select name="genre">' . $options . '</select></label><div class="post-genre-modal__actions"><button class="btn btn--outline" type="button" data-genre-modal-close>Cancel</button><button class="btn" type="submit">Save</button></div></form></dialog>';
}

function inferGenre(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $keywords = [
        'news' => ['news', 'headline', 'breaking', 'politics', 'election', 'government', 'report', 'current events'],
        'technology' => ['tech', 'coding', 'code', 'php', 'javascript', 'software', 'programming', 'computer', 'ai'],
        'sports' => ['sport', 'football', 'soccer', 'basketball', 'tennis', 'match', 'fitness'],
        'food' => ['food', 'recipe', 'cook', 'cooking', 'restaurant', 'coffee', 'cake'],
        'travel' => ['travel', 'trip', 'vacation', 'เที่ยว', 'flight', 'hotel', 'beach'],
        'music' => ['music', 'song', 'album', 'concert', 'guitar', 'singer'],
        'gaming' => ['game', 'gaming', 'playstation', 'xbox', 'nintendo', 'esports'],
        'movies' => ['movie', 'film', 'cinema', 'series', 'actor', 'netflix'],
        'fashion' => ['fashion', 'style', 'outfit', 'clothes', 'design'],
        'business' => ['business', 'startup', 'finance', 'marketing', 'company', 'career'],
    ];
    foreach ($keywords as $genre => $words) foreach ($words as $word) if (str_contains($text, $word)) return $genre;
    return 'general';
}

function genreInteractionWeight(string $action): float
{
    return ['like' => 1.0, 'comment' => 3.0, 'share' => 5.0][$action] ?? 0.0;
}

function updateGenreScore(int $userId, ?string $genre, float $delta): void
{
    if ($userId <= 0 || $delta == 0.0) return;
    $stmt = getDB()->prepare('INSERT INTO user_genre_scores (user_id, genre, score, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE score = LEAST(100, GREATEST(-100, score + VALUES(score))), updated_at = NOW()');
    $stmt->execute([$userId, normalizeGenre($genre), $delta]);
}

function extractTopics(string $text): array
{
    $text = mb_strtolower($text, 'UTF-8');
    $stop = array_flip(['the','and','for','that','this','with','from','have','your','you','are','was','were','will','about','into','when','what','where','which','على','في','من','إلى','عن','مع','هذا','هذه','ذلك','التي','كان','كانت','هو','هي','و','يا']);
    $topics = [];
    if (preg_match_all('/#([\p{L}\p{N}_-]{1,50})/u', $text, $matches)) {
        foreach ($matches[1] as $topic) $topics[mb_substr($topic, 0, 50, 'UTF-8')] = true;
    }
    if (preg_match_all('/[\p{L}\p{N}]{4,}/u', preg_replace('/#[\p{L}\p{N}_-]+/u', '', $text), $matches)) {
        foreach ($matches[0] as $topic) if (!isset($stop[$topic])) $topics[mb_substr($topic, 0, 50, 'UTF-8')] = true;
    }
    return array_slice(array_keys($topics), 0, 8);
}

function storePostTopics(int $postId, array $topics): void
{
    $stmt = getDB()->prepare('INSERT IGNORE INTO post_topics (post_id, topic) VALUES (?, ?)');
    foreach ($topics as $topic) $stmt->execute([$postId, $topic]);
}

function updateInterest(int $userId, array $topics, float $delta): void
{
    if (!$topics || $userId <= 0) return;
    $db = getDB();
    $stmt = $db->prepare('INSERT INTO user_interests (user_id, topic, weight, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE weight = LEAST(50, GREATEST(-50, weight + VALUES(weight))), updated_at = NOW()');
    foreach (array_unique($topics) as $topic) $stmt->execute([$userId, mb_substr((string) $topic, 0, 50, 'UTF-8'), $delta]);
}

function postTopics(int $postId): array
{
    $q = getDB()->prepare('SELECT topic FROM post_topics WHERE post_id = ? ORDER BY topic'); $q->execute([$postId]);
    return array_column($q->fetchAll(), 'topic');
}

function getForYouFeed(int $userId, int $page, int $perPage = 20): array
{
    $page = max(1, $page); $perPage = min(50, max(1, $perPage)); $offset = ($page - 1) * $perPage;
    $sql = <<<'SQL'
SELECT p.id, p.user_id, p.content, p.genre, p.created_at, p.media_url, p.media_type, p.media_mime, p.media_alt, p.link_url, p.link_title, p.link_domain, u.username, u.avatar,
 (SELECT COUNT(*) FROM likes l JOIN users lu ON lu.id=l.user_id WHERE l.post_id=p.id AND lu.status='active') like_count,
 (SELECT COUNT(*) FROM comments c JOIN users cu ON cu.id=c.user_id WHERE c.post_id=p.id AND c.is_removed=0 AND cu.status='active') comment_count,
 (SELECT COUNT(*) FROM shares s JOIN users su ON su.id=s.user_id WHERE s.post_id=p.id AND su.status='active') share_count,
 EXISTS(SELECT 1 FROM likes ol WHERE ol.post_id=p.id AND ol.user_id=?) liked,
 COALESCE((SELECT LEAST(5, SUM(GREATEST(0, i.weight) * POW(0.95, TIMESTAMPDIFF(DAY,i.updated_at,NOW())))/5) FROM post_topics pt JOIN user_interests i ON i.user_id=? AND i.topic=pt.topic WHERE pt.post_id=p.id AND i.weight >= .1),0) interest_match,
 COALESCE((SELECT LEAST(5, GREATEST(0, gs.score) / 20) FROM user_genre_scores gs WHERE gs.user_id=? AND gs.genre=p.genre),0) genre_match,
 EXISTS(SELECT 1 FROM follows f WHERE f.follower_id=? AND f.following_id=p.user_id AND f.status='accepted') from_followed_author,
 EXISTS(SELECT 1 FROM follows f1 JOIN follows f2 ON f2.follower_id=f1.following_id AND f2.following_id=p.user_id AND f2.status='accepted' WHERE f1.follower_id=? AND f1.status='accepted' AND f1.following_id<>p.user_id) friend_of_friend_author,
 (UNIX_TIMESTAMP(NOW())-UNIX_TIMESTAMP(p.created_at))/3600 age_hours,
 (UNIX_TIMESTAMP(NOW())-UNIX_TIMESTAMP(p.created_at)) < 86400 new_post_boost
FROM posts p JOIN users u ON u.id=p.user_id
WHERE p.is_hidden=0 AND p.is_removed=0 AND u.status='active' AND p.user_id<>?
 AND p.created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
 AND (p.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) OR (SELECT COUNT(*) FROM posts cp JOIN users cu2 ON cu2.id=cp.user_id WHERE cp.is_removed=0 AND cp.is_hidden=0 AND cu2.status='active' AND cp.created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY)) < 40)
 AND u.role='user' AND (u.is_private=0 OR EXISTS(SELECT 1 FROM follows pv WHERE pv.follower_id=? AND pv.following_id=u.id AND pv.status='accepted'))
 AND NOT EXISTS(SELECT 1 FROM hidden_posts hp WHERE hp.user_id=? AND hp.post_id=p.id)
ORDER BY (LOG(1+((SELECT COUNT(*) FROM likes l2 WHERE l2.post_id=p.id)+2*(SELECT COUNT(*) FROM comments c2 WHERE c2.post_id=p.id AND c2.is_removed=0)+3*(SELECT COUNT(*) FROM shares s2 WHERE s2.post_id=p.id)))*3 + 4*interest_match + 5*genre_match + 3*from_followed_author + 2*friend_of_friend_author + 1.5*new_post_boost - .15*age_hours) DESC, p.id DESC
LIMIT ? OFFSET ?
SQL;
    $q = getDB()->prepare($sql); $q->execute([$userId,$userId,$userId,$userId,$userId,$userId,$userId,$userId,$userId,$userId,$perPage,$offset]);
    $rows = $q->fetchAll(); $authorCounts = []; $topicStreak = []; $lastTopic = null; $streak = 0; $out = [];
    foreach ($rows as $row) {
        $topics = postTopics((int)$row['id']); $top = $topics[0] ?? '';
        if (($authorCounts[$row['user_id']] ?? 0) >= 2 || ($top !== '' && $top === $lastTopic && $streak >= 3)) continue;
        $authorCounts[$row['user_id']] = ($authorCounts[$row['user_id']] ?? 0) + 1;
        $streak = $top !== '' && $top === $lastTopic ? $streak + 1 : 1; $lastTopic = $top;
        $row['reason'] = ((float)$row['from_followed_author'] > 0) ? 'From someone you follow' : (((float)$row['genre_match'] > 0) ? 'Because you like ' . genreLabel($row['genre']) : (((float)$row['interest_match'] > 0 && $top !== '') ? 'Because you like #' . $top : (((float)$row['new_post_boost'] > 0) ? 'New post' : (((float)$row['friend_of_friend_author'] > 0) ? 'Followed by people you follow' : 'Popular right now'))));
        $out[] = $row;
    }
    return $out;
}

function getSuggestedUsers(int $userId, int $limit = 5): array
{
    $limit = min(20, max(1, $limit));
    $q = getDB()->prepare("SELECT u.id,u.username,u.avatar, (SELECT COUNT(*) FROM follows f1 JOIN follows f2 ON f2.follower_id=f1.following_id AND f2.following_id=u.id AND f2.status='accepted' WHERE f1.follower_id=? AND f1.status='accepted') mutual_count, (SELECT COUNT(*) FROM user_interests si JOIN user_interests vi ON vi.user_id=? AND vi.topic=si.topic AND vi.weight>=.1 WHERE si.user_id=u.id AND si.weight>=.1) shared_topics, (SELECT COUNT(*) FROM follows fr WHERE fr.following_id=u.id AND fr.status='accepted') follower_count FROM users u WHERE u.id<>? AND u.status='active' AND u.role<>'admin' AND NOT EXISTS (SELECT 1 FROM follows x WHERE x.follower_id=? AND x.following_id=u.id) ORDER BY mutual_count*3+shared_topics*2+LOG(1+follower_count)*.5 DESC,u.id DESC LIMIT ?");
    $q->execute([$userId,$userId,$userId,$userId,$limit]); return $q->fetchAll();
}
