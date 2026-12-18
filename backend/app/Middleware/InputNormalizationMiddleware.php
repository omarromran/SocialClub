<?php

declare(strict_types=1);

namespace SocialClub\Middleware;

final class InputNormalizationMiddleware
{
    public static function username(mixed $value): string
    {
        return strtolower(trim((string) $value));
    }

    public static function email(mixed $value): string
    {
        return strtolower(trim((string) $value));
    }

    public static function password(mixed $value): string
    {
        // Passwords are intentionally not lowercased or trimmed.
        return (string) $value;
    }

    public static function credentials(array $input): array
    {
        $input['username'] = self::username($input['username'] ?? '');
        $input['email'] = self::email($input['email'] ?? '');
        $input['password'] = self::password($input['password'] ?? '');
        if (array_key_exists('confirmPassword', $input)) {
            $input['confirmPassword'] = self::password($input['confirmPassword']);
        }
        if (array_key_exists('confirm_password', $input)) {
            $input['confirm_password'] = self::password($input['confirm_password']);
        }
        return $input;
    }

    public static function identifier(mixed $value): string
    {
        return strtolower(trim((string) $value));
    }

    public static function handle(callable $next): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $_POST = self::credentials($_POST);
        }
        $next();
    }
}
