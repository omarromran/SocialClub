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
    if (!$postVector) {
        // Older posts may predate the recommender index. Index them on first interaction
        // so a like/comment can immediately teach the user's persona.
        indexPost($postId);
        $q->execute([$postId]);
        $postVector = json_decode((string) $q->fetchColumn(), true) ?: [];
    }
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
    return "p.is_hidden = 0 AND p.is_removed = 0 AND u.status = 'active' AND u.role = 'user'
        AND (u.is_private = 0 OR u.id = " . $userId . " OR u.role = 'admin' OR EXISTS (SELECT 1 FROM follows f WHERE f.follower_id = " . $userId . " AND f.following_id = u.id AND f.status = 'accepted'))
        AND NOT EXISTS (SELECT 1 FROM hidden_posts h WHERE h.user_id = " . $userId . " AND h.post_id = p.id)";

}

function topUserGenres(int $userId, int $limit = 3): array
{
    if ($userId <= 0) return [];
    $limit = min(3, max(1, $limit));
    $q = getDB()->prepare('SELECT genre, score FROM user_genre_scores WHERE user_id = ? AND score > 0 ORDER BY score DESC, genre ASC LIMIT ' . $limit);
    $q->execute([$userId]);
    return $q->fetchAll();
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
        else { $row['bucket'] = 'EXPLORE'; $row['reason'] = 'Something new for you'; $buckets['explore'][] = $row; }
    }
    usort($buckets['liked'], 'recommenderSort'); usort($buckets['similar_less'], 'recommenderSort');
    mt_srand($userId + (int) date('Ymd')); shuffle($buckets['explore']);
    return $buckets;
}

function recommenderSort(array $a, array $b): int
{
    return ((float) ($b['ranking_score'] ?? $b['similarity'] ?? 0) <=> (float) ($a['ranking_score'] ?? $a['similarity'] ?? 0))
        ?: (strcmp((string) $b['created_at'], (string) $a['created_at']))
        ?: ((int) $b['id'] <=> (int) $a['id']);
}

function getRecommendedFeed(int $userId, int $page, int $perPage = 20): array
{
    $page = max(1, $page); $perPage = min(50, max(1, $perPage));
    $db = getDB(); $q = $db->prepare('SELECT vector, interaction_count FROM user_persona WHERE user_id = ?'); $q->execute([$userId]); $personaRow = $q->fetch();
    $interactionCount = max(0, (int) ($personaRow['interaction_count'] ?? 0));
    $cold = $interactionCount < 5;
    $safeUserId = (int) $userId;
    $preferredGenres = topUserGenres($userId, 3);
    $sql = 'SELECT p.id,p.user_id,p.content,p.genre,p.created_at,p.media_url,p.media_type,p.media_mime,p.media_alt,p.link_url,p.link_title,p.link_domain,u.username,u.avatar,pv.vector,
        (SELECT COUNT(*) FROM likes l WHERE l.post_id=p.id) like_count,(SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id AND c.is_removed=0) comment_count,(SELECT COUNT(*) FROM shares s WHERE s.post_id=p.id) share_count,
         EXISTS(SELECT 1 FROM likes own_l WHERE own_l.post_id=p.id AND own_l.user_id=' . $safeUserId . ') liked,
         EXISTS(SELECT 1 FROM likes own_l WHERE own_l.post_id=p.id AND own_l.user_id=' . $safeUserId . ' UNION SELECT 1 FROM comments own_c WHERE own_c.post_id=p.id AND own_c.user_id=' . $safeUserId . ' AND own_c.is_removed=0) own_interaction,
         EXISTS(SELECT 1 FROM follows f WHERE f.follower_id=' . $safeUserId . ' AND f.following_id=p.user_id AND f.status="accepted") followed,
         COALESCE((SELECT GREATEST(0, gs.score) / GREATEST(1, (SELECT MAX(GREATEST(0, gs2.score)) FROM user_genre_scores gs2 WHERE gs2.user_id=' . $safeUserId . ')) FROM user_genre_scores gs WHERE gs.user_id=' . $safeUserId . ' AND gs.genre=p.genre), 0) genre_affinity,
         (UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(p.created_at)) < 86400 AS is_new
         FROM posts p JOIN users u ON u.id=p.user_id LEFT JOIN post_vectors pv ON pv.post_id=p.id
         JOIN (
           SELECT neighbor_id AS post_id FROM (
             SELECT pn.neighbor_id FROM post_neighbors pn JOIN (SELECT post_id FROM likes WHERE user_id=' . $safeUserId . ' UNION SELECT post_id FROM comments WHERE user_id=' . $safeUserId . ' AND is_removed=0 UNION SELECT post_id FROM shares WHERE user_id=' . $safeUserId . ') seen ON seen.post_id=pn.post_id ORDER BY pn.similarity DESC LIMIT 300
           ) neighbor_candidates
           UNION
           SELECT post_id FROM (
             SELECT tp.id AS post_id FROM posts tp WHERE tp.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY (SELECT COUNT(*) FROM likes tl WHERE tl.post_id=tp.id)+2*(SELECT COUNT(*) FROM comments tc WHERE tc.post_id=tp.id AND tc.is_removed=0)+3*(SELECT COUNT(*) FROM shares ts WHERE ts.post_id=tp.id) DESC LIMIT 150
           ) trending_candidates
           UNION
           SELECT post_id FROM (
             SELECT rp.id AS post_id FROM posts rp WHERE rp.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY rp.created_at DESC, rp.id DESC LIMIT 200
           ) recent_candidates
           UNION
           SELECT post_id FROM likes WHERE user_id=' . $safeUserId . '
           UNION
           SELECT post_id FROM comments WHERE user_id=' . $safeUserId . ' AND is_removed=0
           UNION
           SELECT random_candidates.post_id FROM (
             SELECT rp.id AS post_id FROM posts rp
             WHERE rp.is_hidden=0 AND rp.is_removed=0
             ORDER BY RAND()
             LIMIT 250
           ) random_candidates
         ) candidates ON candidates.post_id=p.id
         WHERE ' . recommenderVisibilitySql($userId) . '
           AND (p.created_at >= DATE_SUB(NOW(), INTERVAL ' . ($cold ? '90' : '30') . ' DAY)
                OR EXISTS (SELECT 1 FROM likes keep_like WHERE keep_like.user_id=' . $safeUserId . ' AND keep_like.post_id=p.id)
                OR EXISTS (SELECT 1 FROM comments keep_comment WHERE keep_comment.user_id=' . $safeUserId . ' AND keep_comment.post_id=p.id AND keep_comment.is_removed=0))
         LIMIT 650';
     $q = $db->prepare($sql); $q->execute(); $rows = $q->fetchAll();
    $persona = json_decode((string) ($personaRow['vector'] ?? '{}'), true) ?: [];
    foreach ($rows as &$row) {
        $vector = json_decode((string) ($row['vector'] ?? ''), true) ?: [];
        $similarity = cosine($persona, $vector);
        $genreAffinity = (float) ($row['genre_affinity'] ?? 0);
        $followBoost = (int) $row['followed'] ? 0.10 : 0.0;
        $ageHours = max(0.0, (time() - strtotime((string) $row['created_at'])) / 3600);
        $freshness = exp(-$ageHours / 72);
        $engagement = log1p((int) $row['like_count'] + 2 * (int) $row['comment_count'] + 3 * (int) $row['share_count']) / 6;
        $engagement = min(1.0, $engagement);

        // Personal relevance is dominant; freshness and community activity break ties.
        // Unlike the old split, this score is applied to both new and older posts.
        // Normalize genre preference against the user's strongest genre. This makes
        // the genre they interact with most rise quickly without creating a genre-only feed.
        $row['similarity'] = min(1.0, $similarity + 0.55 * $genreAffinity + $followBoost);
        $row['ranking_score'] = $cold
            ? (0.40 * $row['similarity'] + 0.35 * $freshness + 0.25 * $engagement + 0.35 * (int) $row['own_interaction'])
            : (0.62 * $row['similarity'] + 0.18 * $freshness + 0.20 * $engagement + 0.35 * (int) $row['own_interaction']);
        if ($row['similarity'] >= 0.25) { $row['bucket'] = 'LIKED'; $row['reason'] = 'Matches your interests'; }
        elseif ($row['similarity'] >= 0.05) { $row['bucket'] = 'SIMILAR_LESS'; $row['reason'] = 'Related to what you like'; }
        else { $row['bucket'] = $cold ? 'TRENDING' : 'EXPLORE'; $row['reason'] = $cold ? 'Popular right now' : 'Something new for you'; }
    }
    unset($row);
    usort($rows, 'recommenderSort');

    // Cold-start members get a broad, repeatable-but-changing mix rather than a
    // feed dominated by one genre. This gives the persona useful signal fast.
    if ($cold && count($rows) > 1) {
        mt_srand($userId + (int)date('Ymd'));
        $byGenre = [];
        foreach ($rows as $row) $byGenre[(string)($row['genre'] ?? 'explore')][] = $row;
        foreach ($byGenre as &$genreRows) shuffle($genreRows);
        unset($genreRows);
        $mixed = [];
        while ($byGenre) {
            foreach (array_keys($byGenre) as $genre) {
                if (!$byGenre[$genre]) { unset($byGenre[$genre]); continue; }
                $mixed[] = array_shift($byGenre[$genre]);
                if (!$byGenre[$genre]) unset($byGenre[$genre]);
            }
        }
        $rows = $mixed;
    }

    // Avoid a single author monopolizing the first page while preserving rank as much as possible.
    $ordered = []; $deferred = []; $authorCounts = [];
    foreach ($rows as $row) {
        $author = (int) $row['user_id'];
        if (($authorCounts[$author] ?? 0) < 2) { $ordered[] = $row; $authorCounts[$author] = ($authorCounts[$author] ?? 0) + 1; }
        else $deferred[] = $row;
    }
    $rankedRows = array_merge($ordered, $deferred);
    if ($preferredGenres && count($rankedRows) > 1) {
        // Exploration adapts with activity: new learners see more discovery,
        // established members still get a meaningful stream of new interests.
        mt_srand($userId + (int) date('Ymd'));
        // Discovery starts near half the feed and gradually settles at a
        // durable 20% floor, so the model can keep learning new interests.
        $exploreRatio = max(.20, .55 - min(.35, $interactionCount / 100));
        $exploreEvery = max(2, (int)round(1 / $exploreRatio));
        $preferredSet = array_fill_keys(array_column($preferredGenres, 'genre'), true);
        $preferredRows = [];
        $exploreRows = [];
        foreach ($rankedRows as $row) {
            if (isset($preferredSet[(string) ($row['genre'] ?? 'explore')])) $preferredRows[] = $row;
            else $exploreRows[] = $row;
        }
        $mixedRows = [];
        $lastGenre = null;
        $genreStreak = 0;
        while ($preferredRows || $exploreRows) {
            $position = count($mixedRows) + 1;
            $exploreSlot = $position % $exploreEvery === 0 && $exploreRows;
            $pool = $exploreSlot ? $exploreRows : ($preferredRows ?: $exploreRows);
            $eligible = [];
            foreach ($pool as $index => $row) {
                $genre = (string) ($row['genre'] ?? 'explore');
                if ($genreStreak < 2 || $genre !== $lastGenre) $eligible[] = $index;
            }
            if (!$eligible) {
                $pool = $exploreRows ?: $preferredRows;
                $eligible = array_keys($pool);
            }
            $selectedIndex = $eligible[array_rand($eligible)];
            $selected = $pool[$selectedIndex];
            $selectedGenre = (string) ($selected['genre'] ?? 'explore');
            $mixedRows[] = $selected;
            if ($exploreSlot || !$preferredRows) array_splice($exploreRows, $selectedIndex, 1);
            else array_splice($preferredRows, $selectedIndex, 1);
            $genreStreak = $selectedGenre === $lastGenre ? $genreStreak + 1 : 1;
            $lastGenre = $selectedGenre;
        }
        $rankedRows = $mixedRows;
    }
    return array_slice($rankedRows, ($page - 1) * $perPage, $perPage);
}

function getSimilarPosts(int $postId, int $limit = 5): array
{
    $user = currentUser(); $userId = (int) ($user['id'] ?? 0); $limit = min(20, max(1, $limit));
    if (!$userId) return [];
    $q = getDB()->prepare('SELECT p.id,p.user_id,p.content,p.created_at,p.media_url,p.media_type,p.media_mime,p.media_alt,p.link_url,p.link_title,p.link_domain,u.username,u.avatar,pn.similarity FROM post_neighbors pn JOIN posts p ON p.id=pn.neighbor_id JOIN users u ON u.id=p.user_id WHERE pn.post_id=? AND ' . recommenderVisibilitySql($userId) . ' ORDER BY pn.similarity DESC LIMIT ?');
    $q->execute([$postId, $limit]); return $q->fetchAll();
}
