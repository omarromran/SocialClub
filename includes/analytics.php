<?php
require_once __DIR__ . '/../config/db.php';

function analyticsRange(string $range): array
{
    $range = in_array($range, ['7', '30', 'all'], true) ? $range : '7';
    return [$range, $range === 'all' ? null : date('Y-m-d 00:00:00', strtotime('-' . ((int) $range - 1) . ' days'))];
}

function analyticsWhere(?string $from, string $column, array &$params, string $prefix = 'from'): string
{
    if ($from === null) {
        return '';
    }
    $params[$prefix] = $from;
    return " AND $column >= :$prefix";
}

function analyticsOverview(string $range): array
{
    [$range, $from] = analyticsRange($range); $db = getDB(); $params = [];
    $date = analyticsWhere($from, 'created_at', $params);
    $values = [];
    foreach ([
        'users' => ['users', 'status = "active"', ''],
        'new_users' => ['users', 'status = "active"', $date],
        'posts' => ['posts p INNER JOIN users u ON u.id = p.user_id', 'p.is_removed = 0 AND u.status = "active"', str_replace('created_at', 'p.created_at', $date)],
        'comments' => ['comments c INNER JOIN users u ON u.id = c.user_id INNER JOIN posts p ON p.id = c.post_id', 'c.is_removed = 0 AND p.is_removed = 0 AND u.status = "active"', str_replace('created_at', 'c.created_at', $date)],
        'likes' => ['likes l INNER JOIN users u ON u.id = l.user_id INNER JOIN posts p ON p.id = l.post_id', 'p.is_removed = 0 AND u.status = "active"', str_replace('created_at', 'l.created_at', $date)],
        'shares' => ['shares s INNER JOIN users u ON u.id = s.user_id INNER JOIN posts p ON p.id = s.post_id', 'p.is_removed = 0 AND u.status = "active"', str_replace('created_at', 's.created_at', $date)],
        'messages' => ['messages m INNER JOIN users s ON s.id = m.sender_id INNER JOIN users r ON r.id = m.receiver_id', 's.status = "active" AND r.status = "active"', str_replace('created_at', 'm.created_at', $date)],
    ] as $key => [$table, $where, $rangeSql]) {
        $query = $db->prepare("SELECT COUNT(*) FROM $table WHERE $where$rangeSql"); $query->execute($params); $values[$key] = (int) $query->fetchColumn();
    }
    $values['engagement_rate'] = $values['posts'] > 0 ? round(($values['likes'] + $values['comments'] + $values['shares']) / $values['posts'], 2) : 0;
    return $values;
}

function analyticsDailyActivity(string $range): array
{
    [$range, $from] = analyticsRange($range); $db = getDB(); $days = $range === 'all' ? 30 : (int) $range;
    if ($range === 'all') { $first = $db->query('SELECT MIN(created_at) FROM posts')->fetchColumn(); $days = $first ? max(1, (int) ((time() - strtotime($first)) / 86400) + 1) : 1; }
    $start = new DateTime($from ?: '-' . ($days - 1) . ' days'); $start->setTime(0, 0);
    $result = [];
    for ($i = 0; $i < $days; $i++) { $day = $start->format('Y-m-d'); $result[$day] = ['date' => $day, 'posts' => 0, 'comments' => 0, 'likes' => 0]; $start->modify('+1 day'); }
    $end = end($result)['date'] . ' 23:59:59';
    $queries = [
        'posts' => 'SELECT DATE(p.created_at) d, COUNT(*) n FROM posts p INNER JOIN users u ON u.id=p.user_id WHERE p.is_removed=0 AND u.status="active" AND p.created_at BETWEEN ? AND ? GROUP BY DATE(p.created_at)',
        'comments' => 'SELECT DATE(c.created_at) d, COUNT(*) n FROM comments c INNER JOIN posts p ON p.id=c.post_id INNER JOIN users u ON u.id=c.user_id WHERE c.is_removed=0 AND p.is_removed=0 AND u.status="active" AND c.created_at BETWEEN ? AND ? GROUP BY DATE(c.created_at)',
        'likes' => 'SELECT DATE(l.created_at) d, COUNT(*) n FROM likes l INNER JOIN posts p ON p.id=l.post_id INNER JOIN users u ON u.id=l.user_id WHERE p.is_removed=0 AND u.status="active" AND l.created_at BETWEEN ? AND ? GROUP BY DATE(l.created_at)',
    ];
    foreach ($queries as $type => $sql) { $q = $db->prepare($sql); $q->execute([$from ?: $result[array_key_first($result)]['date'] . ' 00:00:00', $end]); foreach ($q as $row) if (isset($result[$row['d']])) $result[$row['d']][$type] = (int) $row['n']; }
    return array_values($result);
}

function analyticsSignups(string $range): array
{
    [$range, $from] = analyticsRange($range); $db=getDB(); $start=$from; if($range==='all'){ $first=$db->query('SELECT MIN(created_at) FROM users')->fetchColumn(); $start=$first ? date('Y-m-d 00:00:00',strtotime($first)) : date('Y-m-d 00:00:00'); } $days=max(1,(int)((time()-strtotime($start))/86400)+1); $q=$db->prepare('SELECT DATE(created_at) d, COUNT(*) n FROM users WHERE status="active" AND created_at >= ? GROUP BY DATE(created_at)'); $q->execute([$start]); $counts=[]; foreach($q as $row)$counts[$row['d']]=(int)$row['n']; $out=[]; for($i=0;$i<$days;$i++){ $d=date('Y-m-d',strtotime($start.' +'.$i.' days')); $out[]=['date'=>$d,'signups'=>$counts[$d]??0]; } return $out;
}

function analyticsTopPosts(string $range): array
{
    [, $from] = analyticsRange($range); $params = []; $where = analyticsWhere($from, 'p.created_at', $params); $q = getDB()->prepare("SELECT p.id,p.content,u.username,COUNT(DISTINCT CASE WHEN lu.id IS NOT NULL THEN l.user_id END) likes,COUNT(DISTINCT CASE WHEN cu.id IS NOT NULL THEN c.id END) comments,COUNT(DISTINCT CASE WHEN su.id IS NOT NULL THEN s.id END) shares,(COUNT(DISTINCT CASE WHEN lu.id IS NOT NULL THEN l.user_id END)+2*COUNT(DISTINCT CASE WHEN cu.id IS NOT NULL THEN c.id END)+3*COUNT(DISTINCT CASE WHEN su.id IS NOT NULL THEN s.id END)) score FROM posts p INNER JOIN users u ON u.id=p.user_id LEFT JOIN likes l ON l.post_id=p.id LEFT JOIN users lu ON lu.id=l.user_id AND lu.status='active' LEFT JOIN comments c ON c.post_id=p.id AND c.is_removed=0 LEFT JOIN users cu ON cu.id=c.user_id AND cu.status='active' LEFT JOIN shares s ON s.post_id=p.id LEFT JOIN users su ON su.id=s.user_id AND su.status='active' WHERE p.is_removed=0 AND u.status='active'$where GROUP BY p.id ORDER BY score DESC,p.created_at DESC LIMIT 10"); $q->execute($params); return $q->fetchAll();
}

function analyticsActiveUsers(string $range): array
{
    [, $from] = analyticsRange($range); $params=[]; $postDate=$from?' AND created_at >= :pfrom':''; $commentDate=$from?' AND created_at >= :cfrom':''; $likeDate=$from?' AND l.created_at >= :lfrom':''; if($from){$params=['pfrom'=>$from,'cfrom'=>$from,'lfrom'=>$from];} $q=getDB()->prepare("SELECT u.id,u.username,COALESCE(p.n,0)+COALESCE(c.n,0)+COALESCE(l.n,0) score,COALESCE(p.n,0) posts,COALESCE(c.n,0) comments,COALESCE(l.n,0) likes FROM users u LEFT JOIN (SELECT user_id,COUNT(*) n FROM posts WHERE is_removed=0$postDate GROUP BY user_id) p ON p.user_id=u.id LEFT JOIN (SELECT user_id,COUNT(*) n FROM comments WHERE is_removed=0$commentDate GROUP BY user_id) c ON c.user_id=u.id LEFT JOIN (SELECT l.user_id,COUNT(*) n FROM likes l INNER JOIN posts p2 ON p2.id=l.post_id WHERE p2.is_removed=0$likeDate GROUP BY l.user_id) l ON l.user_id=u.id WHERE u.status='active' ORDER BY score DESC LIMIT 10"); $q->execute($params); return $q->fetchAll();
}

function analyticsMostFollowed(): array { return getDB()->query("SELECT u.username,COUNT(f.follower_id) followers FROM users u LEFT JOIN follows f ON f.following_id=u.id AND f.status='accepted' INNER JOIN users follower ON follower.id=f.follower_id WHERE u.status='active' GROUP BY u.id ORDER BY followers DESC LIMIT 10")->fetchAll(); }
function analyticsSearchTerms(string $range): array { [, $from]=analyticsRange($range); $q=getDB()->prepare('SELECT query AS term,COUNT(*) searches FROM searches s INNER JOIN users u ON u.id=s.user_id WHERE u.status="active"'.($from?' AND s.created_at >= ?':'').' GROUP BY query ORDER BY searches DESC LIMIT 10'); $q->execute($from?[$from]:[]); return $q->fetchAll(); }
function analyticsTrendingTopics(string $range): array { [, $from]=analyticsRange($range); $params=[]; $where=$from?' AND p.created_at >= ?':''; if($from)$params[]=$from; $q=getDB()->prepare("SELECT pt.topic,COUNT(DISTINCT p.id) posts,(COUNT(DISTINCT l.user_id)+2*COUNT(DISTINCT c.id)+3*COUNT(DISTINCT s.id)) engagement FROM post_topics pt JOIN posts p ON p.id=pt.post_id JOIN users u ON u.id=p.user_id LEFT JOIN likes l ON l.post_id=p.id LEFT JOIN comments c ON c.post_id=p.id AND c.is_removed=0 LEFT JOIN shares s ON s.post_id=p.id WHERE p.is_removed=0 AND u.status='active'$where GROUP BY pt.topic ORDER BY posts DESC,engagement DESC LIMIT 10"); $q->execute($params); return $q->fetchAll(); }
function analyticsModeration(string $range): array { [, $from]=analyticsRange($range); $db=getDB(); $date=$from?' AND created_at >= ?':''; $out=[]; foreach(['open_reports'=>['reports','status="open"', ''], 'removed_posts'=>['posts','is_removed=1',$date], 'removed_comments'=>['comments','is_removed=1',$date], 'suspended_users'=>['users','status="suspended"',$date]] as $key=>[$table,$where,$suffix]) { $q=$db->prepare("SELECT COUNT(*) FROM $table WHERE $where$suffix"); $q->execute($from&&$suffix?[$from]:[]); $out[$key]=(int)$q->fetchColumn(); } return $out; }
