<?php

declare(strict_types=1);

namespace SocialClub\Middleware;

require_once __DIR__ . '/../Models/functions.php';

final class CsrfMiddleware
{
    public static function handle(callable $next): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
            http_response_code(403);
            exit('Invalid request.');
        }

        $next();
    }
}
