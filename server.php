<?php
// Development router for the PHP built-in server.
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';

// Normalise path for API requests. Anything that targets /api or /api/...
// is proxied to api/index.php so that we can run everything on a single
// php -S instance without a separate process or reverse proxy.
if (str_starts_with($uri, '/api')) {
    // The API expects to be the executing script. Adjust a couple of
    // superglobals so session cookies and relative paths behave as if the
    // request hit api/index.php directly.
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    $_SERVER['PHP_SELF'] = '/api/index.php';
    $_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/api/index.php';
    chdir(__DIR__ . '/api');

    require __DIR__ . '/api/index.php';
    return;
}

$publicDir = __DIR__ . '/public';
$publicReal = realpath($publicDir) ?: $publicDir;

$path = realpath($publicDir . $uri);

if ($path !== false && str_starts_with($path, $publicReal) && is_file($path)) {
    // Let the built-in server handle static files (CSS, JS, images...).
    return false;
}

// Fallback to the main landing page.
http_response_code(200);
header('Content-Type: text/html; charset=utf-8');
readfile($publicDir . '/index.html');
