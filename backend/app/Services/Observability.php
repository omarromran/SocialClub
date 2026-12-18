<?php

declare(strict_types=1);

namespace SocialClub\Services;

require_once __DIR__ . '/../Models/functions.php';
require_once __DIR__ . '/../../config/db.php';

final class Observability
{
    private static array $context = [];
    private static array $logs = [];
    private static array $spans = [];

    public static function startRequest(string $traceId, string $spanId, string $requestId, string $operation, array $attributes = []): void
    {
        self::$context = [
            'trace_id' => $traceId,
            'request_id' => $requestId,
            'operation' => $operation,
        ];
        self::startSpan($operation, $attributes, $spanId);
        self::$context['span_id'] = $spanId;
    }

    public static function context(): array
    {
        return self::$context;
    }

    public static function startSpan(string $name, array $attributes = [], ?string $spanId = null): string
    {
        $spanId ??= bin2hex(random_bytes(8));
        self::$spans[$spanId] = [
            'trace_id' => self::$context['trace_id'] ?? bin2hex(random_bytes(16)),
            'span_id' => $spanId,
            'parent_span_id' => self::$context['span_id'] ?? null,
            'service' => 'socialclub',
            'operation' => substr($name, 0, 160),
            'started_at' => microtime(true),
            'attributes' => self::mask($attributes),
        ];
        return $spanId;
    }

    public static function finishSpan(string $spanId, string $status = 'ok', array $attributes = [], ?\Throwable $error = null): void
    {
        if (!isset(self::$spans[$spanId])) return;
        $span = self::$spans[$spanId];
        self::$spans[$spanId]['duration_ms'] = round((microtime(true) - $span['started_at']) * 1000, 2);
        self::$spans[$spanId]['status'] = $status;
        self::$spans[$spanId]['attributes'] = self::mask(array_merge($span['attributes'], $attributes));
        if ($error) {
            self::$spans[$spanId]['error_type'] = get_class($error);
            self::$spans[$spanId]['error_message'] = substr($error->getMessage(), 0, 500);
        }
    }

    public static function log(string $level, string $event, string $message, array $context = []): void
    {
        self::$logs[] = [
            'trace_id' => self::$context['trace_id'] ?? null,
            'span_id' => self::$context['span_id'] ?? null,
            'level' => strtolower($level),
            'event' => substr($event, 0, 120),
            'service' => 'socialclub',
            'operation' => self::$context['operation'] ?? null,
            'user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
            'message' => substr($message, 0, 1000),
            'context' => self::mask($context),
        ];
    }

    public static function flush(): void
    {
        if (!self::$logs && !self::$spans) return;
        try {
            $db = \getDB();
            $db->beginTransaction();
            $logQuery = $db->prepare('INSERT INTO observability_logs (trace_id, span_id, level, event_name, service, operation, user_id, message, context_json)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach (self::$logs as $log) {
                $logQuery->execute([$log['trace_id'], $log['span_id'], $log['level'], $log['event'], $log['service'], $log['operation'], $log['user_id'], $log['message'], json_encode($log['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
            $spanQuery = $db->prepare('INSERT INTO observability_spans (trace_id, span_id, parent_span_id, service, operation, started_at, duration_ms, status, attributes_json, error_type, error_message)
                VALUES (?, ?, ?, ?, ?, FROM_UNIXTIME(?), ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE duration_ms=VALUES(duration_ms), status=VALUES(status), attributes_json=VALUES(attributes_json), error_type=VALUES(error_type), error_message=VALUES(error_message)');
            foreach (self::$spans as $span) {
                $spanQuery->execute([$span['trace_id'], $span['span_id'], $span['parent_span_id'], $span['service'], $span['operation'], $span['started_at'], $span['duration_ms'] ?? 0, $span['status'] ?? 'ok', json_encode($span['attributes'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $span['error_type'] ?? null, $span['error_message'] ?? null]);
            }
            $db->commit();
        } catch (\Throwable $error) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            error_log('Observability flush failure: ' . $error->getMessage());
        } finally {
            self::$logs = [];
            self::$spans = [];
        }
    }

    public static function retentionDays(): int
    {
        try {
            $value = \getDB()->query('SELECT retention_days FROM observability_settings WHERE id = 1')->fetchColumn();
            return max(1, min(3650, (int) ($value ?: 30)));
        } catch (\Throwable $error) {
            return 30;
        }
    }

    public static function prune(): void
    {
        try {
            $days = self::retentionDays();
            $db = \getDB();
            $cutoff = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
            $db->exec("DELETE FROM observability_logs WHERE created_at < {$cutoff}");
            $db->exec("DELETE FROM observability_spans WHERE started_at < {$cutoff}");
            $db->exec("DELETE FROM api_request_metrics WHERE created_at < {$cutoff}");
        } catch (\Throwable $error) {
            error_log('Observability retention failure: ' . $error->getMessage());
        }
    }

    public static function mask(mixed $value): mixed
    {
        if (is_array($value)) {
            $masked = [];
            foreach ($value as $key => $item) {
                $keyString = strtolower((string) $key);
                $masked[$key] = preg_match('/password|passwd|token|secret|authorization|cookie|csrf|api[_-]?key/', $keyString)
                    ? '[REDACTED]'
                    : self::mask($item);
            }
            return $masked;
        }
        if (is_string($value)) return strlen($value) > 2000 ? substr($value, 0, 2000) . '…' : $value;
        return $value;
    }

    public static function evaluateAlerts(): void
    {
        $db = \getDB();
        $rules = $db->query('SELECT * FROM observability_alert_rules WHERE enabled = 1')->fetchAll();
        foreach ($rules as $rule) {
            $window = max(1, min(1440, (int) $rule['window_minutes']));
            $windowSql = (string) $window;
            $metric = (string) $rule['metric_key'];
            if ($metric === 'error_rate') {
                $q = $db->query("SELECT COUNT(*) total, COALESCE(SUM(status_code >= 500), 0) errors FROM api_request_metrics WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$windowSql} MINUTE)");
                $row = $q->fetch() ?: [];
                $value = ((int) ($row['total'] ?? 0)) > 0 ? ((int) $row['errors'] / (int) $row['total']) * 100 : 0;
                $message = '5xx error rate is ' . round($value, 2) . '%';
            } elseif ($metric === 'avg_latency_ms') {
                $q = $db->query("SELECT COALESCE(AVG(duration_ms), 0) value FROM api_request_metrics WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$windowSql} MINUTE)");
                $value = (float) $q->fetchColumn();
                $message = 'Average request latency is ' . round($value, 2) . ' ms';
            } elseif ($metric === 'rate_limited') {
                $q = $db->query("SELECT COUNT(*) FROM api_request_metrics WHERE status_code = 429 AND created_at >= DATE_SUB(NOW(), INTERVAL {$windowSql} MINUTE)");
                $value = (float) $q->fetchColumn();
                $message = 'Rate-limited requests: ' . (int) $value;
            } else {
                continue;
            }
            if ($value < (float) $rule['threshold']) continue;
            $open = $db->prepare('SELECT id FROM observability_alerts WHERE rule_id = ? AND status IN ("open","acknowledged") LIMIT 1');
            $open->execute([(int) $rule['id']]);
            if ($open->fetchColumn()) continue;
            $insert = $db->prepare('INSERT INTO observability_alerts (rule_id, severity, status, observed_value, message) VALUES (?, ?, "open", ?, ?)');
            $insert->execute([(int) $rule['id'], $rule['severity'], $value, $message]);
            $alertId = (int) $db->lastInsertId();
            $incident = $db->prepare('INSERT INTO observability_incidents (alert_id, title, severity, status, summary) VALUES (?, ?, ?, "open", ?)');
            $incident->execute([$alertId, $rule['name'], $rule['severity'], $message]);
        }
    }
}
