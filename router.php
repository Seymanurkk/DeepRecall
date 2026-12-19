<?php
/**
 * DeepRecall Security Router for PHP Built-in Development Server (`php -S 127.0.0.1:8088 router.php`)
 * Mirrors Apache .htaccess protections locally so dotfiles (.env, .git), config.php,
 * storage/, cli/, mcp/, and raw vault/*.md files can NEVER be fetched over HTTP.
 */

declare(strict_types=1);

$uriPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$decodedPath = rawurldecode($uriPath);

// Block dotfiles, path traversal, config files, internal directories, and raw vault markdown
$blockedPattern = '#(^|/)\.|^/(config(\.local)?(\.example)?\.php|router\.php|README\.md)$|^/(cli|storage|mcp)/|^/vault/(?!assets/)#i';
if (strpos($decodedPath, '..') !== false || preg_match($blockedPattern, $decodedPath)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("403 Forbidden\n");
}

$fullPath = __DIR__ . $decodedPath;
if ($decodedPath !== '/' && is_file($fullPath)) {
    return false; // Let PHP built-in server serve allowed static assets & api/*.php
}

require __DIR__ . '/index.php';
