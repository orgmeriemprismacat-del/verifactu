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
// The newer original Intranet/Template no longer calls the removed
// legacy inscription mail methods, whose three private source templates
// do not exist. Before reintroducing methods, reconcile original + codi-drive
// and provide real, reviewed templates; never invent placeholder content.
$removed = [
    'getTemplate_Inscripcions_EnviamentInscripcio',
    'getTemplate_Inscripcions_EnviamentNovellUsoc',
];
$legacyConsumers = [];
$reintroduced = [];
foreach ($removed as $method) {
    if (preg_match('~\bfunction\s+' . preg_quote($method, '~') . '\s*\(~', $body)) {
        $reintroduced[] = $method;
    }
}
foreach (['app', 'public'] as $folder) {
    $directory = $root . '/' . $folder;
    if (!is_dir($directory) || is_link($directory)) {
        $legacyConsumers[] = $folder . ':MISSING_OR_UNSAFE';
        continue;
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($entries as $entry) {
        if (!$entry->isFile() || $entry->getExtension() !== 'php') continue;
        $path = $entry->getPathname();
        if ($entry->isLink() || !is_readable($path)) {
            $legacyConsumers[] = $path . ':UNSAFE_PHP';
            continue;
        }
        $content = file_get_contents($path);
        if (!is_string($content)) {
            $legacyConsumers[] = $path . ':UNREADABLE';
            continue;
        }
        foreach ($removed as $method) {
            if (preg_match('~(?:->|::)\s*' . preg_quote($method, '~') . '\s*\(~', $content)) {
                $legacyConsumers[] = $folder . '/' . substr($path, strlen($directory) + 1) . ':' . $method;
            }
        }
    }
}
sort($legacyConsumers, SORT_STRING);
sort($reintroduced, SORT_STRING);

$status = count($references) > 0 && $missing === [] && $unsafe === [] && $legacyConsumers === [] && $reintroduced === []
    ? 'STATIC_PRIVATE_TEMPLATES_PRESENT' : 'NO_GO_TEMPLATE_DEPENDENCIES';
echo json_encode([
    'audit' => 'INTRA_PRIVATE_TEMPLATE_REFERENCES_V1',
    'status' => $status,
    'references' => count($references),
    'missing_private_templates' => $missing,
    'unsafe_paths' => $unsafe,
    'removed_legacy_method_consumers' => $legacyConsumers,
    'removed_legacy_methods_reintroduced' => $reintroduced,
    'runtime_verified' => false,
    'safe_to_deploy' => false,
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($status === 'STATIC_PRIVATE_TEMPLATES_PRESENT' ? 0 : 2);
