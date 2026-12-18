<?php

declare(strict_types=1);

use SocialClub\Controllers\PageController;
use SocialClub\Core\Router;

require_once __DIR__ . '/../app/Core/Router.php';
require_once __DIR__ . '/../app/Controllers/PageController.php';

$router = new Router();
$router->get('/', static fn () => PageController::home());
$router->get('/login', static fn () => PageController::view('login.php'));
$router->get('/signup', static fn () => PageController::view('signup.php'));

return $router;
