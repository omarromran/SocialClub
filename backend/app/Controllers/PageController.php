<?php

declare(strict_types=1);

namespace SocialClub\Controllers;

require_once __DIR__ . '/../Models/auth.php';

final class PageController
{
    public static function home(): void
    {
        $user = currentUser();
        self::view($user ? ($user['role'] === 'admin' ? 'admin.php' : 'index.php') : 'login.php');
    }

    public static function view(string $page): void
    {
        $allowed = ['admin.php', 'index.php', 'login.php', 'signup.php'];
        if (!in_array($page, $allowed, true)) {
            http_response_code(404);
            exit('Page not found.');
        }

        require dirname(__DIR__, 3) . '/frontend/' . $page;
    }
}
