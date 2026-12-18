<?php

declare(strict_types=1);

namespace SocialClub\Middleware;

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../Services/Observability.php';

final class ApiGatewayMiddleware
{
    private const GET_LIMIT_PER_MINUTE = 120;
    private const POST_LIMIT_PER_MINUTE = 30;
    private const MAX_QUERY_LENGTH = 4096;
    private const MAX_BODY_BYTES = 20971520;

    public static function handle(?callable $next = null): void
    {
        if (defined('SOCIALCLUB_API_GATEWAY_PASSED')) {
            if ($next) $next();
            return;
        }
        define('SOCIALCLUB_API_GATEWAY_PASSED', true);

        self::startSession();
        $startedAt = microtime(true);
        $requestId = bin2hex(random_bytes(12));
        $traceHeader = (string) ($_SERVER['HTTP_X_TRACE_ID'] ?? '');
        $traceId = preg_match('/^[a-f0-9]{32}$/i', $traceHeader) ? strtolower($traceHeader) : bin2hex(random_bytes(16));
        $rootSpanId = bin2hex(random_bytes(8));
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        $ip = self::clientIp();

        \SocialClub\Services\Observability::startRequest($traceId, $rootSpanId, $requestId, "HTTP {$method} {$path}", [
            'http.method' => $method,
            'http.route' => substr($path, 0, 255),
            'client.ip' => $ip,
        ]);
        $applicationSpanId = \SocialClub\Services\Observability::startSpan("PHP application {$method} {$path}", [
            'component' => 'php_application',
            'request_id' => $requestId,
        ]);

        header('X-Request-Id: ' . $requestId);
        header('X-Trace-Id: ' . $traceId);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if ($method === 'POST') header('Cache-Control: no-store');

        register_shutdown_function(static function () use ($startedAt, $requestId, $traceId, $rootSpanId, $applicationSpanId, $method, $path, $ip): void {
            $status = http_response_code() ?: 200;
            $durationMs = (microtime(true) - $startedAt) * 1000;
            $lastError = error_get_last();
            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
            $fatal = is_array($lastError) && in_array((int) ($lastError['type'] ?? 0), $fatalTypes, true);
            if ($fatal) $status = 500;
            $spanStatus = $status >= 500 ? 'error' : ($status >= 400 ? 'client_error' : 'ok');
            $completionAttributes = ['http.status_code' => $status];
            if ($fatal) $completionAttributes['fatal_error'] = substr((string) ($lastError['message'] ?? 'Fatal PHP error'), 0, 500);
            \SocialClub\Services\Observability::finishSpan($applicationSpanId, $spanStatus, $completionAttributes);
            \SocialClub\Services\Observability::finishSpan($rootSpanId, $spanStatus, $completionAttributes);
            if ($fatal) \SocialClub\Services\Observability::log('error', 'php.fatal', 'Fatal PHP error during request', ['error_type' => $lastError['type'] ?? null, 'error_message' => $lastError['message'] ?? null, 'error_file' => $lastError['file'] ?? null, 'error_line' => $lastError['line'] ?? null]);
            \SocialClub\Services\Observability::log($status >= 500 ? 'error' : ($status >= 400 ? 'warn' : 'info'), 'request.completed', 'HTTP request completed', [
                'http.status_code' => $status,
                'duration_ms' => round($durationMs, 2),
            ]);
            self::record($requestId, $traceId, $rootSpanId, $method, $path, $ip, $status, $durationMs);
            \SocialClub\Services\Observability::flush();
        });

        if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            self::deny('Method not allowed.', 405);
        }
        if (strlen((string) ($_SERVER['QUERY_STRING'] ?? '')) > self::MAX_QUERY_LENGTH) {
            self::deny('Request query is too large.', 414);
        }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > self::MAX_BODY_BYTES) {
            self::deny('Request body is too large.', 413);
        }
        if (str_contains($path, '..') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            self::deny('Invalid request path.', 400);
        }
        self::verifySameOrigin();
        if (!self::allowRate($ip, $method, (int) ($_SESSION['user_id'] ?? 0))) {
            self::deny('Too many requests. Please try again shortly.', 429);
        }
        if ($method === 'POST' && !self::verifyCsrfToken($_POST['csrf'] ?? null)) {
            self::deny('Invalid request token.', 403);
        }

        if ($next) $next();
    }

    private static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        if (function_exists('\\startSession')) {
            \startSession();
            return;
        }
        session_start();
    }

    private static function verifySameOrigin(): void
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '') return;
        $originParts = parse_url($origin);
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $originHost = (string) ($originParts['host'] ?? '');
        $originPort = isset($originParts['port']) ? ':' . $originParts['port'] : '';
        $requestHost = $host;
        if ($originHost === '' || strtolower($originHost . $originPort) !== strtolower($requestHost)) {
            self::deny('Cross-origin request blocked.', 403);
        }
    }

    private static function verifyCsrfToken(mixed $token): bool
    {
        return is_string($token)
            && isset($_SESSION['csrf_token'])
            && hash_equals((string) $_SESSION['csrf_token'], $token);
    }

    private static function clientIp(): string
    {
        return filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: 'unknown';
    }

    private static function allowRate(string $ip, string $method, int $userId): bool
    {
        $limit = $method === 'POST' ? self::POST_LIMIT_PER_MINUTE : self::GET_LIMIT_PER_MINUTE;
        $identity = $userId > 0 ? 'user:' . $userId : 'ip:' . $ip;
        $bucket = substr($identity . ':' . $method, 0, 191);
        $db = \getDB();
        $q = $db->prepare('INSERT INTO api_rate_limits (bucket_key, window_started_at, request_count) VALUES (?, NOW(), 1)
            ON DUPLICATE KEY UPDATE
                request_count = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 1 MINUTE), 1, request_count + 1),
                window_started_at = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 1 MINUTE), NOW(), window_started_at)');
        $q->execute([$bucket]);
        $check = $db->prepare('SELECT request_count FROM api_rate_limits WHERE bucket_key = ? LIMIT 1');
        $check->execute([$bucket]);
        return (int) $check->fetchColumn() <= $limit;
    }

    private static function record(string $requestId, string $traceId, string $rootSpanId, string $method, string $path, string $ip, int $status, float $durationMs): void
    {
        try {
            $db = \getDB();
            $q = $db->prepare('INSERT INTO api_request_metrics (request_id, trace_id, root_span_id, method, path, ip_address, user_id, status_code, duration_ms)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $q->execute([$requestId, $traceId, $rootSpanId, $method, substr($path, 0, 255), $ip, (int) ($_SESSION['user_id'] ?? 0) ?: null, $status, round($durationMs, 2)]);
        } catch (\Throwable $error) {
            error_log('API gateway metrics failure: ' . $error->getMessage());
        }
    }

    private static function deny(string $message, int $status): never
    {
        http_response_code($status);
        $acceptsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($acceptsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo $message;
        }
        exit;
    }
}
