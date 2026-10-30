<?php
declare(strict_types=1);

/**
 * Runtime for REAL PHP entrypoints compiled under htdocs/public.
 * Private application sources remain in htdocs/app, in the original hierarchy.
 * This is NOT an HTTP router, does not take paths from request parameters,
 * and never executes or exposes a private source file via a URL.
 */
function prismaWebPublicBootstrap(string $relativePath): void
{
    if (strlen($relativePath) > 180
        || preg_match('~^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\\.php$~D', $relativePath) !== 1
        || str_contains($relativePath, '..')) {
        http_response_code(404);
        exit('Not found');
    }
    $appRoot = realpath(__DIR__);
    $publicRoot = realpath(dirname(__DIR__) . '/public');
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $executed = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $expected = $publicRoot === false ? false
        : realpath($publicRoot . '/' . $relativePath);
    if ($appRoot === false || $publicRoot === false || basename($publicRoot) !== 'public'
        || $documentRoot !== $publicRoot || $executed === false || $expected !== $executed) {
        http_response_code(404);
        exit('Not found');
    }
    $privateSource = realpath($appRoot . '/' . $relativePath);
    if ($privateSource === false
        || !str_starts_with($privateSource, $appRoot . DIRECTORY_SEPARATOR)
        || !is_file($privateSource)) {
        error_log('WEB_DEV_PRIVATE_SOURCE_NOT_FOUND');
        http_response_code(503);
        exit('Service unavailable');
    }
    $privateDir = dirname($privateSource);
    if (defined('WEB_PRIVATE_SOURCE_DIR') && WEB_PRIVATE_SOURCE_DIR !== $privateDir) {
        error_log('WEB_DEV_MULTIPLE_PUBLIC_ENTRYPOINTS');
        http_response_code(500);
        exit('Service unavailable');
    }
    if (!defined('WEB_PRIVATE_SOURCE_DIR')) {
        define('WEB_PRIVATE_SOURCE_DIR', $privateDir);
        define('WEB_PRIVATE_SOURCE_FILE', $privateSource);
    }
    if (!chdir($privateDir)) {
        error_log('WEB_DEV_PRIVATE_SOURCE_CWD_UNAVAILABLE');
        http_response_code(503);
        exit('Service unavailable');
    }
    set_include_path($appRoot . PATH_SEPARATOR . $privateDir . PATH_SEPARATOR . get_include_path());
}
