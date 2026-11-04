<?php
declare(strict_types=1);
/**
 * Static, read-only template dependency gate.
 * All template includes in app/Template.php must point to private, existing
 * regular files; missing historical templates must not be copied blindly.
 * Does not call any Template method, connect to DB or send emails.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$source = $root . '/app/Template.php';
$privateRoot = $root . '/templates';
$problems = [];
if (!is_file($source) || is_link($source) || !is_dir($privateRoot)
    || is_link($privateRoot)) {
    fwrite(STDERR, "NO_GO_TEMPLATE_ROOT_UNAVAILABLE\n");
    exit(2);
}
$body = file_get_contents($source);
if (!is_string($body)) {
    fwrite(STDERR, "NO_GO_TEMPLATE_SOURCE_UNAVAILABLE\n");
    exit(2);
}
preg_match_all("~IntranetPrivateTemplatePath::resolve\\(['\"]([^'\"]+)['\"]\\)~", $body, $matches);
$references = array_values(array_unique($matches[1]));
sort($references, SORT_STRING);
$missing = [];
$unsafe = [];
foreach ($references as $relative) {
    if (preg_match('~^templates/[A-Za-z0-9_/-]+\\.php$~D', $relative) !== 1
        || str_contains($relative, '..')) {
        $unsafe[] = $relative;
        continue;
    }
    $path = $root . '/' . $relative;
    if (!is_file($path) || is_link($path)) $missing[] = $relative;
}
$status = count($references) > 0 && $missing === [] && $unsafe === []
    ? 'STATIC_PRIVATE_TEMPLATES_PRESENT' : 'NO_GO_TEMPLATE_DEPENDENCIES';
echo json_encode([
    'audit' => 'INTRA_PRIVATE_TEMPLATE_REFERENCES_V1',
    'status' => $status,
    'references' => count($references),
    'missing_private_templates' => $missing,
    'unsafe_paths' => $unsafe,
    'runtime_verified' => false,
    'safe_to_deploy' => false,
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($status === 'STATIC_PRIVATE_TEMPLATES_PRESENT' ? 0 : 2);
