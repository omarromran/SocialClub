<?php

declare(strict_types=1);

require_once __DIR__ . '/backend/app/Middleware/ApiGatewayMiddleware.php';
\SocialClub\Middleware\ApiGatewayMiddleware::handle();
require_once __DIR__ . '/backend/routes/web.php';

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$routePath = $basePath !== '' && $basePath !== '/' && str_starts_with($requestPath, $basePath)
    ? substr($requestPath, strlen($basePath))
    : $requestPath;
$routePath = '/' . trim($routePath, '/');
if ($routePath === '//') {
    $routePath = '/';
}

// Dispatch direct frontend PHP URLs only after the gateway has approved them.
$frontendPrefix = $basePath !== '' && $basePath !== '/' ? $basePath . '/frontend/' : '/frontend/';
if (str_starts_with($requestPath, $frontendPrefix)) {
    $frontendPage = substr($requestPath, strlen($frontendPrefix));
    if (!preg_match('/^[A-Za-z0-9_-]+\.php$/', $frontendPage)) {
        http_response_code(404);
        exit('Page not found.');
    }
    $frontendFile = __DIR__ . '/frontend/' . $frontendPage;
    if (!is_file($frontendFile)) {
        http_response_code(404);
        exit('Page not found.');
    }
    require $frontendFile;
    exit;
}

$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $routePath);
