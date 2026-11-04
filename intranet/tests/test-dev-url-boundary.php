<?php
declare(strict_types=1);
/**
 * Read-only CLI audit: DEV browser URLs and source asset existence.
 * This intentionally returns NO-GO for missing legacy files. Never deploys.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$pages = glob($root . '/app/pages/*.php') ?: [];
$scripts = glob($root . '/public/js/*.js') ?: [];
$problems = [];
$missing = [];
$checkedRefs = 0;

foreach ($pages as $path) {
    if (is_link($path) || !is_readable($path)) { $problems[] = basename($path) . ':UNREADABLE'; continue; }
    $text = file_get_contents($path);
    if (!is_string($text)) { $problems[] = basename($path) . ':NOT_TEXT'; continue; }

    // Page assets (not external CDN URLs) must resolve under the DEV prefix.
    if (preg_match('~\b(?:src|href)=["\']/(?:assets/(?:css|js|vendor)|css|js)/~', $text)) {
        $problems[] = basename($path) . ':UNPREFIXED_ASSET';
    }
    if (preg_match('~\b(?:href|action)=["\']/(?:ajax/|alumnes(?:/|-)|sif(?:/|-)|uc[0-9])~', $text)) {
        $problems[] = basename($path) . ':UNPREFIXED_LINK';
    }
    preg_match_all('~\b(?:src|href)=["\']/intranet-dev/((?:assets/(?:css|js|vendor)|css|js)/[A-Za-z0-9_./-]+\.(?:css|js))(?=[?"\'])~i', $text, $assets);
    foreach (array_unique($assets[1]) as $relative) {
        ++$checkedRefs;
        $file = $root . '/public/' . $relative;
        if (!is_file($file) || is_link($file)) $missing[$relative] = true;
    }
}
foreach ($scripts as $path) {
    if (is_link($path) || !is_readable($path)) { $problems[] = basename($path) . ':UNREADABLE'; continue; }
    $text = file_get_contents($path);
    if (!is_string($text)) { $problems[] = basename($path) . ':NOT_TEXT'; continue; }
    // Exact lexical browser URL forms only. Dynamic URLs still need HTTP QA.
    if (preg_match('~["\']/(?:ajax/|alumnes(?:/|-)|sif(?:/|-)|uc[0-9]{2,3}[-/]|factura-|factures-)~', $text)) {
        $problems[] = basename($path) . ':UNPREFIXED_JS_ROUTE';
    }
    if (str_contains($text, 'https://intranet.prisma.cat/')) {
        $problems[] = basename($path) . ':PRODUCTION_HOST_IN_DEV_JS';
    }
}
if (count($pages) !== 53) $problems[] = 'PAGE_COUNT_CHANGED';
if (count($scripts) !== 63) $problems[] = 'JS_COUNT_CHANGED';
$problems = array_values(array_unique($problems));
sort($problems, SORT_STRING);
$missing = array_keys($missing);
sort($missing, SORT_STRING);
$pass = $problems === [] && $missing === [];
echo json_encode([
    'audit' => 'INTRA_DEV_BROWSER_PREFIX_AND_ASSETS_V1',
    'status' => $pass ? 'STATIC_URLS_PRESENT_HTTP_PENDING' : 'NO_GO_URLS_OR_MISSING_ASSETS',
    'page_count' => count($pages), 'js_count' => count($scripts),
    'page_asset_refs_checked' => $checkedRefs,
    'unprefixed_or_unsafe' => $problems,
    'missing_assets' => $missing,
    'safe_to_deploy' => false,
    'not_verified' => ['dynamic URLs', 'server JS versions', 'Apache Alias', 'sessions', 'HTTP E2E'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($pass ? 0 : 2);
