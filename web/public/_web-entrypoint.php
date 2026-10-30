<?php
declare(strict_types=1);

/**
 * WEB-DEV public entrypoint adapter (copy this SAME audited template to each
 * permitted public PHP entrypoint; do NOT expose the template itself).
 *
 * htdocs/public/index.php             -> htdocs/app/index.php
 * htdocs/public/pagina_curs.php       -> htdocs/app/pagina_curs.php
 * htdocs/public/ajax/xyz.php          -> htdocs/app/ajax/xyz.php
 *
 * This deliberately preserves the original app/ file hierarchy, __DIR__,
 * dirname(__DIR__) and relative includes. New PHP code belongs to app/, not
 * to public/. No arbitrary request path or query parameter becomes a file.
 */
$publicRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$requestedScript = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
if ($publicRoot === false || $requestedScript === false
    || basename($publicRoot) !== 'public'
    || !str_starts_with($requestedScript, $publicRoot . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    exit('Not found');
}
$relativeScript = substr($requestedScript, strlen($publicRoot) + 1);
$validEntrypoint = preg_match(
    '/^(?:index|pagina(?:_[A-Za-z0-9_]+)?|resposta[A-Za-z0-9_-]*|realitzaPagament[A-Za-z0-9_-]*|uc116-acceptar-oferta)\.php$/D',
    $relativeScript
) === 1 || preg_match(
    '/^ajax\/(?:[A-Za-z0-9_-]+\/)*[A-Za-z0-9_-]+\.php$/D',
    $relativeScript
) === 1;
unset($requestedScript);
if (!$validEntrypoint) {
    http_response_code(404);
    exit('Not found');
}
$privateRoot = realpath(dirname($publicRoot) . '/app');
$target = $privateRoot === false
    ? false : realpath($privateRoot . DIRECTORY_SEPARATOR . $relativeScript);
if ($target === false || $privateRoot === false
    || !str_starts_with($target, $privateRoot . DIRECTORY_SEPARATOR)
    || !is_file($target)
    || !chdir(dirname($target))) {
    error_log('WEB_DEV_PRIVATE_ENTRYPOINT_UNAVAILABLE');
    http_response_code(503);
    exit('Service unavailable');
}
// Old entrypoints still contain includes such as include("Curs.php") and
// include("../inc/Helper.php"). Preserve the lexical root search path.
set_include_path($privateRoot . PATH_SEPARATOR . get_include_path());
require $target;
