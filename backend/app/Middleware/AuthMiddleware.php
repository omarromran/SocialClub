<?php

declare(strict_types=1);

namespace SocialClub\Middleware;

require_once __DIR__ . '/../Models/auth.php';

final class AuthMiddleware
{
    public static function handle(callable $next): void
    {
        requireLogin();
        $next();
    }
}
