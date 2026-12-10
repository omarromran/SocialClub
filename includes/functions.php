<?php
// Escape text for safe HTML output.
function e($str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

// Redirect to a relative application path.
function redirect($path): void
{
    header('Location: ' . $path);
    exit;
}

// Return JSON for future API endpoints.
function jsonResponse($data, $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
