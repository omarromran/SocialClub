<?php
require_once __DIR__ . '/../../config/db.php';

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
        $query = $db->prepare("SELECT COUNT(*) FROM $table WHERE $where$rangeSql");
        $query->execute($rangeSql === '' ? [] : $params);
        $values[$key] = (int) $query->fetchColumn();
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

function analyticsUserGenreScores(array $userIds): array
{
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn($id) => $id > 0)));
    if (!$userIds) return [];
    $placeholders = implode(',', array_fill(0, count($userIds), '?'));
    $q = getDB()->prepare("SELECT ugs.user_id, ugs.genre, ugs.score
        FROM user_genre_scores ugs INNER JOIN users u ON u.id = ugs.user_id
        WHERE ugs.user_id IN ($placeholders) AND ugs.score > 0
        ORDER BY ugs.user_id ASC, ugs.score DESC, ugs.genre ASC");
    $q->execute($userIds);
    $out = [];
    foreach ($q->fetchAll() as $row) {
        $userId = (int) $row['user_id'];
        if (count($out[$userId] ?? []) >= 3) continue;
        $out[$userId][] = ['genre' => $row['genre'], 'score' => (float) $row['score']];
    }
    return $out;
}

function analyticsGatewayOverview(): array
{
    $q = getDB()->query("SELECT COUNT(*) total_requests,
        COALESCE(SUM(status_code >= 400), 0) client_or_server_errors,
        COALESCE(SUM(status_code >= 500), 0) server_errors,
        COALESCE(SUM(status_code = 429), 0) rate_limited,
        COALESCE(AVG(duration_ms), 0) avg_duration_ms
        FROM api_request_metrics
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $row = $q->fetch() ?: [];
    return [
        'total_requests' => (int) ($row['total_requests'] ?? 0),
        'client_or_server_errors' => (int) ($row['client_or_server_errors'] ?? 0),
        'server_errors' => (int) ($row['server_errors'] ?? 0),
        'rate_limited' => (int) ($row['rate_limited'] ?? 0),
        'avg_duration_ms' => round((float) ($row['avg_duration_ms'] ?? 0), 2),
    ];
}

function analyticsGatewayRoutes(int $limit = 12): array
{
    $limit = min(50, max(1, $limit));
    $q = getDB()->query("SELECT method, path, COUNT(*) requests,
        SUM(status_code >= 400) errors,
        ROUND(AVG(duration_ms), 2) avg_duration_ms,
        MAX(created_at) last_seen
        FROM api_request_metrics
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        GROUP BY method, path
        ORDER BY requests DESC, last_seen DESC
        LIMIT $limit");
    return $q->fetchAll();
}

function analyticsMostFollowed(): array { return getDB()->query("SELECT u.username,COUNT(f.follower_id) followers FROM users u LEFT JOIN follows f ON f.following_id=u.id AND f.status='accepted' INNER JOIN users follower ON follower.id=f.follower_id WHERE u.status='active' GROUP BY u.id ORDER BY followers DESC LIMIT 10")->fetchAll(); }
function analyticsSearchTerms(string $range): array { [, $from]=analyticsRange($range); $q=getDB()->prepare('SELECT query AS term,COUNT(*) searches FROM searches s INNER JOIN users u ON u.id=s.user_id WHERE u.status="active"'.($from?' AND s.created_at >= ?':'').' GROUP BY query ORDER BY searches DESC LIMIT 10'); $q->execute($from?[$from]:[]); return $q->fetchAll(); }
function analyticsTrendingTopics(string $range): array { [, $from]=analyticsRange($range); $params=[]; $where=$from?' AND p.created_at >= ?':''; if($from)$params[]=$from; $q=getDB()->prepare("SELECT COALESCE(NULLIF(p.genre, ''), 'general') genre, COUNT(*) posts, SUM((SELECT COUNT(*) FROM likes l WHERE l.post_id=p.id) + 2*(SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id AND c.is_removed=0) + 3*(SELECT COUNT(*) FROM shares s WHERE s.post_id=p.id)) engagement FROM posts p JOIN users u ON u.id=p.user_id WHERE p.is_removed=0 AND p.is_hidden=0 AND u.status='active'$where GROUP BY genre ORDER BY posts DESC, engagement DESC LIMIT 10"); $q->execute($params); return $q->fetchAll(); }
function analyticsModeration(string $range): array { [, $from]=analyticsRange($range); $db=getDB(); $date=$from?' AND created_at >= ?':''; $out=[]; foreach(['open_reports'=>['reports','status="open"', ''], 'removed_posts'=>['posts','is_removed=1',$date], 'removed_comments'=>['comments','is_removed=1',$date], 'suspended_users'=>['users','status="suspended"',$date]] as $key=>[$table,$where,$suffix]) { $q=$db->prepare("SELECT COUNT(*) FROM $table WHERE $where$suffix"); $q->execute($from&&$suffix?[$from]:[]); $out[$key]=(int)$q->fetchColumn(); } return $out; }

function analyticsObservabilityHealth(): array
{
    $checks = [];
    $started = microtime(true);
    try { getDB()->query('SELECT 1')->fetchColumn(); $checks[] = ['name' => 'MySQL database', 'status' => 'healthy', 'detail' => round((microtime(true) - $started) * 1000, 2) . ' ms']; }
    catch (Throwable $error) { $checks[] = ['name' => 'MySQL database', 'status' => 'down', 'detail' => 'Connection failed']; }
    $uploads = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'uploads';
    $checks[] = ['name' => 'Uploads storage', 'status' => is_dir($uploads) && is_writable($uploads) ? 'healthy' : 'degraded', 'detail' => is_dir($uploads) ? (is_writable($uploads) ? 'Writable' : 'Not writable') : 'Missing'];
    try { $count = (int) getDB()->query("SELECT COUNT(*) FROM api_request_metrics WHERE created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)")->fetchColumn(); $checks[] = ['name' => 'API gateway', 'status' => 'healthy', 'detail' => $count . ' requests in 5 minutes']; }
    catch (Throwable $error) { $checks[] = ['name' => 'API gateway', 'status' => 'down', 'detail' => 'Metrics table unavailable']; }
    $checks[] = ['name' => 'PHP runtime', 'status' => 'healthy', 'detail' => PHP_VERSION];
    $memory = memory_get_usage(true);
    $memoryLimit = ini_get('memory_limit');
    $checks[] = ['name' => 'PHP memory', 'status' => 'healthy', 'detail' => round($memory / 1048576, 1) . ' MB used / ' . ($memoryLimit ?: 'unlimited') . ' limit'];
    return $checks;
}

function analyticsObservabilityLogs(array $filters = []): array
{
    $where = [];
    $params = [];
    $level = (string) ($filters['level'] ?? '');
    $search = trim((string) ($filters['search'] ?? ''));
    $trace = trim((string) ($filters['trace_id'] ?? ''));
    if (in_array($level, ['info', 'warn', 'error'], true)) { $where[] = 'l.level = ?'; $params[] = $level; }
    if ($search !== '') { $where[] = '(l.message LIKE ? OR l.event_name LIKE ? OR l.operation LIKE ?)'; $term = '%' . $search . '%'; array_push($params, $term, $term, $term); }
    if (preg_match('/^[a-f0-9]{32}$/i', $trace)) { $where[] = 'l.trace_id = ?'; $params[] = strtolower($trace); }
    $sql = 'SELECT l.*, u.username FROM observability_logs l LEFT JOIN users u ON u.id = l.user_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY l.created_at DESC, l.id DESC LIMIT 100';
    $q = getDB()->prepare($sql); $q->execute($params); return $q->fetchAll();
}

function analyticsObservabilityTraces(int $limit = 40): array
{
    $limit = min(100, max(1, $limit));
    $q = getDB()->query("SELECT m.request_id, m.trace_id, m.method, m.path, m.status_code, m.duration_ms, m.user_id, m.created_at, COUNT(s.id) span_count
        FROM api_request_metrics m LEFT JOIN observability_spans s ON s.trace_id = m.trace_id
        GROUP BY m.id ORDER BY m.created_at DESC LIMIT {$limit}");
    return $q->fetchAll();
}

function analyticsObservabilityRecentRequests(int $limit = 5): array
{
    $limit = min(5, max(1, $limit));
    $q = getDB()->query("SELECT m.*, (SELECT COUNT(*) FROM observability_spans s WHERE s.trace_id = m.trace_id) span_count, (SELECT COUNT(*) FROM observability_logs l WHERE l.trace_id = m.trace_id) log_count
        FROM api_request_metrics m ORDER BY m.created_at DESC, m.id DESC LIMIT {$limit}");
    $requests = [];
    foreach ($q->fetchAll() as $request) {
        $trace = analyticsObservabilityTrace((string) ($request['trace_id'] ?? ''));
        $request['spans'] = $trace['spans'];
        $request['logs'] = $trace['logs'];
        $requests[] = $request;
    }
    return $requests;
}

function analyticsObservabilityChartData(): array
{
    $db = getDB();
    $requests = $db->query("SELECT DATE_FORMAT(created_at, '%H:%i') label, duration_ms, status_code FROM api_request_metrics WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) ORDER BY created_at DESC LIMIT 12")->fetchAll();
    $requests = array_reverse($requests);
    $hourlyMetrics = $db->query("SELECT DATE_FORMAT(MIN(created_at), '%H:00') label, COUNT(*) value FROM api_request_metrics WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d %H') ORDER BY MIN(created_at) DESC LIMIT 12")->fetchAll();
    $hourlyMetrics = array_reverse($hourlyMetrics);
    $hourlyLogs = $db->query("SELECT DATE_FORMAT(MIN(created_at), '%H:00') label, COUNT(*) value FROM observability_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d %H') ORDER BY MIN(created_at) DESC LIMIT 12")->fetchAll();
    $hourlyLogs = array_reverse($hourlyLogs);
    return [
        'traces' => array_map(static fn(array $row): array => ['label' => $row['label'], 'value' => 1], $requests),
        'logs' => array_map(static fn(array $row): array => ['label' => $row['label'], 'value' => (int) $row['value']], $hourlyLogs),
        'metrics' => array_map(static fn(array $row): array => ['label' => $row['label'], 'value' => (int) $row['value']], $hourlyMetrics),
        'latency' => array_map(static fn(array $row): array => ['label' => $row['label'], 'value' => (float) $row['duration_ms']], $requests),
    ];
}

function analyticsObservabilitySnapshot(): array
{
    $db = getDB();
    $logs = (int) $db->query("SELECT COUNT(*) FROM observability_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    $metrics = (int) $db->query("SELECT COUNT(*) FROM api_request_metrics WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    $latency = (float) $db->query("SELECT COALESCE(AVG(duration_ms), 0) FROM api_request_metrics WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    return ['traces' => $metrics, 'logs' => $logs, 'metrics' => $metrics, 'latency' => round($latency, 2)];
}

function analyticsObservabilityTrace(string $traceId): array
{
    if (!preg_match('/^[a-f0-9]{32}$/i', $traceId)) return ['spans' => [], 'logs' => []];
    $db = getDB(); $traceId = strtolower($traceId);
    $span = $db->prepare('SELECT * FROM observability_spans WHERE trace_id = ? ORDER BY started_at ASC, id ASC'); $span->execute([$traceId]);
    $log = $db->prepare('SELECT l.*, u.username FROM observability_logs l LEFT JOIN users u ON u.id = l.user_id WHERE l.trace_id = ? ORDER BY l.created_at ASC, l.id ASC'); $log->execute([$traceId]);
    return ['spans' => $span->fetchAll(), 'logs' => $log->fetchAll()];
}

function analyticsObservabilityRules(): array { return getDB()->query('SELECT * FROM observability_alert_rules ORDER BY enabled DESC, name ASC')->fetchAll(); }
function analyticsObservabilityAlerts(): array { return getDB()->query('SELECT a.*, r.name rule_name FROM observability_alerts a INNER JOIN observability_alert_rules r ON r.id = a.rule_id ORDER BY FIELD(a.status, "open", "acknowledged", "resolved"), a.opened_at DESC LIMIT 50')->fetchAll(); }
function analyticsObservabilityIncidents(): array { return getDB()->query('SELECT i.*, u.username owner_name FROM observability_incidents i LEFT JOIN users u ON u.id = i.owner_id ORDER BY FIELD(i.status, "open", "investigating", "resolved"), i.opened_at DESC LIMIT 50')->fetchAll(); }
function analyticsObservabilityRetention(): int { try { return max(1, min(3650, (int) (getDB()->query('SELECT retention_days FROM observability_settings WHERE id = 1')->fetchColumn() ?: 30))); } catch (Throwable $error) { return 30; } }
