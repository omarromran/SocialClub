<?php
/** Small, dependency-free content recommender. */

function textToVector(string $text): array
{
    $text = mb_strtolower($text, 'UTF-8');
    $stop = array_flip(['the','and','for','that','this','with','from','have','your','you','are','was','were','will','about','into','when','what','where','which','not','but','على','في','من','إلى','عن','مع','هذا','هذه','ذلك','التي','كان','كانت','هو','هي','و','يا','ما','لا','لم','لن']);
    $counts = [];
    if (preg_match_all('/[\p{L}\p{N}#_]+/u', $text, $matches)) {
        foreach ($matches[0] as $raw) {
            $term = ltrim($raw, '#_');
            if ($term === '' || mb_strlen($term, 'UTF-8') < 3 || isset($stop[$term])) continue;
            $counts[$term] = ($counts[$term] ?? 0) + (str_starts_with($raw, '#') ? 3 : 1);
        }
    }
    arsort($counts, SORT_NUMERIC);
    $counts = array_slice($counts, 0, 30, true);
    $length = 0.0;
    foreach ($counts as $value) $length += $value * $value;
    $length = sqrt($length);
    if ($length <= 0) return [];
    foreach ($counts as $term => $value) $counts[$term] = $value / $length;
    return $counts;
}

function cosine(array $a, array $b): float
{
    if (!$a || !$b) return 0.0;
    $dot = 0.0;
    if (count($a) > count($b)) [$a, $b] = [$b, $a];
    foreach ($a as $term => $weight) $dot += (float) $weight * (float) ($b[$term] ?? 0);
    return max(0.0, min(1.0, $dot));
}

function recommenderPostText(array $post): string
{
    return trim(implode(' ', array_filter([(string) ($post['content'] ?? ''), (string) ($post['link_title'] ?? ''), (string) ($post['media_alt'] ?? '')])));
}

function indexPost(int $postId): void
{
    if ($postId <= 0) return;
    $db = getDB();
    $q = $db->prepare('SELECT id, content, link_title, media_alt FROM posts WHERE id = ? LIMIT 1');
    $q->execute([$postId]);
    $post = $q->fetch();
    if (!$post) return;
    $vector = textToVector(recommenderPostText($post));
    $db->prepare('INSERT INTO post_vectors (post_id, vector) VALUES (?, ?) ON DUPLICATE KEY UPDATE vector = VALUES(vector), created_at = CURRENT_TIMESTAMP')->execute([$postId, json_encode($vector, JSON_UNESCAPED_UNICODE)]);
    $db->prepare('DELETE FROM post_neighbors WHERE post_id = ? OR neighbor_id = ?')->execute([$postId, $postId]);
    $vectors = $db->query('SELECT post_id, vector FROM post_vectors WHERE post_id <> ' . (int) $postId . ' ORDER BY created_at DESC LIMIT 500')->fetchAll();
    $scores = [];
    foreach ($vectors as $row) {
        $score = cosine($vector, json_decode((string) $row['vector'], true) ?: []);
        if ($score > 0.05) $scores[(int) $row['post_id']] = $score;
    }
    arsort($scores, SORT_NUMERIC);
    $insert = $db->prepare('INSERT INTO post_neighbors (post_id, neighbor_id, similarity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE similarity = VALUES(similarity)');
    foreach (array_slice($scores, 0, 10, true) as $neighborId => $score) {
        $insert->execute([$postId, $neighborId, number_format($score, 4, '.', '')]);
        $insert->execute([$neighborId, $postId, number_format($score, 4, '.', '')]);
    }
}

function updatePersona(int $userId, int $postId, float $weight): void
{
    if ($userId <= 0 || $postId <= 0 || $weight == 0.0) return;
    $db = getDB();
    $q = $db->prepare('SELECT vector FROM post_vectors WHERE post_id = ?'); $q->execute([$postId]);
    $postVector = json_decode((string) $q->fetchColumn(), true) ?: [];
    if (!$postVector) return;
    $q = $db->prepare('SELECT vector, interaction_count FROM user_persona WHERE user_id = ?'); $q->execute([$userId]);
    $old = $q->fetch(); $persona = json_decode((string) ($old['vector'] ?? '{}'), true) ?: [];
    foreach ($persona as $term => $value) $persona[$term] = (float) $value * 0.98;
    foreach ($postVector as $term => $value) $persona[$term] = ($persona[$term] ?? 0.0) + $weight * (float) $value;
    $persona = array_filter($persona, static fn($value) => abs((float) $value) >= 0.01);
    uasort($persona, static fn($a, $b) => abs($b) <=> abs($a)); $persona = array_slice($persona, 0, 50, true);
    $length = sqrt(array_sum(array_map(static fn($value) => $value * $value, $persona)));
    if ($length > 0) foreach ($persona as $term => $value) $persona[$term] = $value / $length;
    $count = max(0, (int) ($old['interaction_count'] ?? 0) + ($weight < 0 ? -1 : 1));
    $db->prepare('INSERT INTO user_persona (user_id, vector, interaction_count) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE vector = VALUES(vector), interaction_count = VALUES(interaction_count), updated_at = CURRENT_TIMESTAMP')->execute([$userId, json_encode($persona, JSON_UNESCAPED_UNICODE), $count]);
}

function recommenderVisibilitySql(int $userId): string
{
    return "p.is_hidden = 0 AND p.is_removed = 0 AND u.status = 'active' AND p.user_id <> " . $userId . "
        AND (u.is_private = 0 OR u.role = 'admin' OR EXISTS (SELECT 1 FROM follows f WHERE f.follower_id = " . $userId . " AND f.following_id = u.id AND f.status = 'accepted'))
        AND NOT EXISTS (SELECT 1 FROM hidden_posts h WHERE h.user_id = " . $userId . " AND h.post_id = p.id)
        AND NOT EXISTS (SELECT 1 FROM likes l WHERE l.user_id = " . $userId . " AND l.post_id = p.id)
        AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.user_id = " . $userId . " AND c.post_id = p.id AND c.is_removed = 0)";
}

function recommenderPostRows(array $rows, array $persona, int $userId): array
{
    $buckets = ['liked' => [], 'similar_less' => [], 'explore' => []];
    foreach ($rows as $row) {
        $vector = json_decode((string) ($row['vector'] ?? ''), true) ?: [];
        $sim = cosine($persona, $vector);
        if ((int) $row['followed']) $sim = min(1.0, $sim + 0.1);
        $row['similarity'] = $sim;
        if ($sim >= 0.25) { $row['bucket'] = 'LIKED'; $row['reason'] = 'Matches your interests'; $buckets['liked'][] = $row; }
        elseif ($sim >= 0.05) { $row['bucket'] = 'SIMILAR_LESS'; $row['reason'] = 'Related to what you like'; $buckets['similar_less'][] = $row; }
        elseif ((int) $row['like_count'] + (int) $row['comment_count'] > 0 || strtotime($row['created_at']) >= time() - 86400) { $row['bucket'] = 'EXPLORE'; $row['reason'] = 'Something new for you'; $buckets['explore'][] = $row; }
    }
    usort($buckets['liked'], 'recommenderSort'); usort($buckets['similar_less'], 'recommenderSort');
    mt_srand($userId + (int) date('Ymd')); shuffle($buckets['explore']);
    return $buckets;
}

function recommenderSort(array $a, array $b): int { return ((float) $b['similarity'] <=> (float) $a['similarity']) ?: (strcmp((string) $b['created_at'], (string) $a['created_at'])); }

function getRecommendedFeed(int $userId, int $page, int $perPage = 20): array
{
    $page = max(1, $page); $perPage = min(50, max(1, $perPage));
    $db = getDB(); $q = $db->prepare('SELECT vector, interaction_count FROM user_persona WHERE user_id = ?'); $q->execute([$userId]); $personaRow = $q->fetch();
    $cold = (int) ($personaRow['interaction_count'] ?? 0) < 5;
    $sql = 'SELECT p.id,p.user_id,p.content,p.created_at,p.media_url,p.media_type,p.media_mime,p.media_alt,p.link_url,p.link_title,p.link_domain,u.username,u.avatar,pv.vector,
        (SELECT COUNT(*) FROM likes l WHERE l.post_id=p.id) like_count,(SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id AND c.is_removed=0) comment_count,(SELECT COUNT(*) FROM shares s WHERE s.post_id=p.id) share_count,
        EXISTS(SELECT 1 FROM follows f WHERE f.follower_id=? AND f.following_id=p.user_id AND f.status="accepted") followed
        FROM posts p JOIN users u ON u.id=p.user_id LEFT JOIN post_vectors pv ON pv.post_id=p.id
        WHERE p.id IN (
          (SELECT pn.neighbor_id FROM post_neighbors pn JOIN (SELECT post_id FROM likes WHERE user_id=? UNION SELECT post_id FROM comments WHERE user_id=? AND is_removed=0 UNION SELECT post_id FROM shares WHERE user_id=?) seen ON seen.post_id=pn.post_id ORDER BY pn.similarity DESC LIMIT 300)
          UNION (SELECT tp.id FROM posts tp WHERE tp.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY (SELECT COUNT(*) FROM likes tl WHERE tl.post_id=tp.id)+2*(SELECT COUNT(*) FROM comments tc WHERE tc.post_id=tp.id AND tc.is_removed=0)+3*(SELECT COUNT(*) FROM shares ts WHERE ts.post_id=tp.id) DESC LIMIT 150)
          UNION (SELECT rp.id FROM posts rp WHERE rp.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY RAND() LIMIT 100)
          UNION (SELECT fp.id FROM posts fp JOIN follows ff ON ff.following_id=fp.user_id AND ff.follower_id=? AND ff.status="accepted" WHERE fp.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY fp.created_at DESC LIMIT 100)
        ) AND ' . recommenderVisibilitySql($userId) . ' AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 650';
    $q = $db->prepare($sql); $q->execute([$userId,$userId,$userId,$userId,$userId]); $rows = $q->fetchAll();
    if ($cold) {
        foreach ($rows as &$row) { $row['bucket'] = 'TRENDING'; $row['reason'] = 'Popular right now'; $row['similarity'] = 0; }
        unset($row); usort($rows, static fn($a,$b) => (((int)$b['like_count']+2*(int)$b['comment_count']+3*(int)$b['share_count']) <=> ((int)$a['like_count']+2*(int)$a['comment_count']+3*(int)$a['share_count'])) ?: strcmp($b['created_at'],$a['created_at']));
        return array_slice($rows, ($page - 1) * $perPage, $perPage);
    }
    $buckets = recommenderPostRows($rows, json_decode((string) $personaRow['vector'], true) ?: [], $userId);
    $ordered = [];
    while ($buckets['liked'] || $buckets['similar_less'] || $buckets['explore']) {
        foreach (['liked','liked','liked','liked','liked','liked','liked','liked','liked','liked','liked','liked','similar_less','similar_less','similar_less','similar_less','similar_less','similar_less','explore','explore'] as $bucket) if ($buckets[$bucket]) { $ordered[] = array_shift($buckets[$bucket]); }
        if (count($ordered) > 500) break;
    }
    $pages = [];
    while ($ordered) {
        $current = []; $authors = []; $deferred = [];
        foreach ($ordered as $row) {
            $author = (int) $row['user_id'];
            if (($authors[$author] ?? 0) >= 2) { $deferred[] = $row; continue; }
            $current[] = $row; $authors[$author] = ($authors[$author] ?? 0) + 1;
            if (count($current) >= $perPage) break;
        }
        if (!$current) break;
        $taken = array_map(static fn($row) => (int) $row['id'], $current);
        $ordered = array_values(array_filter(array_merge($deferred, $ordered), static fn($row) => !in_array((int) $row['id'], $taken, true)));
        $pages[] = $current;
    }
    return $pages[$page - 1] ?? [];
}

function getSimilarPosts(int $postId, int $limit = 5): array
{
    $user = currentUser(); $userId = (int) ($user['id'] ?? 0); $limit = min(20, max(1, $limit));
    if (!$userId) return [];
    $q = getDB()->prepare('SELECT p.id,p.user_id,p.content,p.created_at,p.media_url,p.media_type,p.media_mime,p.media_alt,p.link_url,p.link_title,p.link_domain,u.username,u.avatar,pn.similarity FROM post_neighbors pn JOIN posts p ON p.id=pn.neighbor_id JOIN users u ON u.id=p.user_id WHERE pn.post_id=? AND ' . recommenderVisibilitySql($userId) . ' ORDER BY pn.similarity DESC LIMIT ?');
    $q->execute([$postId, $limit]); return $q->fetchAll();
}
