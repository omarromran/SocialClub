<?php

declare(strict_types=1);

namespace SocialClub\Models;

require_once __DIR__ . '/../Core/Model.php';

final class User extends \SocialClub\Core\Model
{
    protected static string $table = 'users';
}
