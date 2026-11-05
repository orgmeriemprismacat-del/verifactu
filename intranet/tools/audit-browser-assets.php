<?php
declare(strict_types=1);

/**
 * Read-only, CLI-only audit of literal browser CSS/JS references.
 * No HTTP, DB, secrets, filesystem writes or automatic deployment approval.
 * Usage: php intranet/tools/audit-browser-assets.php [--root=/path/to/intranet]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

if ($argc > 2 || ($argc === 2 && !str_starts_with($argv[1], '--root='))) {
    fwrite(STDERR, "Usage: php intranet/tools/audit-browser-assets.php [--root=/path/to/intranet]\n");
    exit(2);
}
$givenRoot = $argc === 2 ? substr($argv[1], strlen('--root=')) : dirname(__DIR__);
$root = realpath($givenRoot);
if (!is_string($root) || !is_dir($root)) {
    echo json_encode(['audit' => 'INTRANET_BROWSER_ASSET_REFERENCES_V1',
        'status' => 'INVALID_ROOT', 'safe_to_deploy' => false], JSON_THROW_ON_ERROR), "\n";
    exit(2);
}
$public = $root . '/public';
$violations = [];
$missing = [];
$checkedSources = 0;
$checkedReferences = 0;

foreach (['css', 'js'] as $kind) {
    if (is_dir($root . '/' . $kind) || is_link($root . '/' . $kind)) {
        $violations[] = 'LEGACY_ASSET_ROOT:' . $kind;
    }
    if (!is_dir($public . '/' . $kind) || is_link($public . '/' . $kind)) {
        $violations[] = 'PUBLIC_ASSET_ROOT_MISSING_OR_LINK:' . $kind;
    }
}

/** @var list<string> $sources */
$sources = array_merge(glob($root . '/*.php') ?: [], glob($public . '/*.php') ?: []);
foreach (['app', 'templates'] as $folder) {
    if (!is_dir($root . '/' . $folder) || is_link($root . '/' . $folder)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if ($file->isFile() && !$file->isLink() && in_array(strtolower($file->getExtension()), ['php', 'html'], true)) {
            $sources[] = $file->getPathname();
        }
    }
}
$sourceNames = array_fill_keys($sources, true);
$sources = array_keys($sourceNames);
sort($sources, SORT_STRING);

$record = static function (string $source, string $url, string $file) use (&$missing, &$checkedReferences, $public): void {
    ++$checkedReferences;
    $actual = $public . '/' . $file;
    if (!is_file($actual) || is_link($actual) || !is_readable($actual) || filesize($actual) < 1) {
        $missing[$source . '|' . $url] = ['source' => $source, 'url' => $url];
    }
};
$browserTag = <<<'REGEX'
~\b(?:src|href)\s*=\s*["']((?:/|\./)?(?:(?:assets/(?:css|js|vendor))|css|js)/[A-Za-z0-9_./-]+\.(?:css|js))(?=[?"'])~i
REGEX;
$publicPrefix = <<<'REGEX'
~\b(?:src|href)\s*=\s*["'](?:/|\./)?public/(?:css|js)/~i
REGEX;
foreach ($sources as $sourcePath) {
    if (is_link($sourcePath) || !is_readable($sourcePath)) {
        $violations[] = 'UNREADABLE_OR_LINKED_SOURCE:' . substr($sourcePath, strlen($root) + 1);
        continue;
    }
    $body = file_get_contents($sourcePath);
    if (!is_string($body)) {
        $violations[] = 'SOURCE_READ_ERROR:' . substr($sourcePath, strlen($root) + 1);
        continue;
    }
    ++$checkedSources;
    $source = substr($sourcePath, strlen($root) + 1);
    if (str_contains($body, '/intranet-dev/')) {
        $violations[] = 'STALE_SHARED_HOST_PREFIX:' . $source;
    }
    $body = str_replace('\"', '"', $body);
    if (preg_match($publicPrefix, $body)) {
        $violations[] = 'PUBLIC_SEGMENT_IN_BROWSER_URL:' . $source;
    }
    preg_match_all($browserTag, $body, $matches);
    foreach (array_unique($matches[1]) as $url) {
        $relative = preg_replace('~^(?:/|\./)~', '', $url);
        if (!is_string($relative) || str_contains('/' . $relative . '/', '/../') || str_contains($relative, '//')) {
            $violations[] = 'INVALID_ASSET_REFERENCE:' . $source;
            continue;
        }
        $record($source, '/' . $relative, $relative);
    }
}

// Relative CSS imports must be present within their owning public subtree.
foreach (['css', 'assets/css'] as $folder) {
    $directory = $public . '/' . $folder;
    if (!is_dir($directory) || is_link($directory)) {
        continue;
    }
    foreach (glob($directory . '/*.css') ?: [] as $stylesheet) {
        if (is_link($stylesheet) || !is_readable($stylesheet)) {
            $violations[] = 'UNSAFE_STYLESHEET:' . $folder . '/' . basename($stylesheet);
            continue;
        }
        $css = file_get_contents($stylesheet);
        if (!is_string($css)) {
            $violations[] = 'STYLESHEET_READ_ERROR:' . $folder . '/' . basename($stylesheet);
            continue;
        }
        preg_match_all('~@import\s+(?:url\(\s*)?["\']?([A-Za-z0-9_.-]+\.css)(?:\?[^"\'\)\s]*)?["\']?\s*\)?~i', $css, $imports);
        foreach (array_unique($imports[1]) as $import) {
            $relative = $folder . '/' . $import;
            $record('public/' . $folder . '/' . basename($stylesheet), '/' . $relative, $relative);
        }
    }
}
$violations = array_values(array_unique($violations));
sort($violations, SORT_STRING);
$missing = array_values($missing);
usort($missing, static fn (array $a, array $b): int => strcmp($a['source'] . '|' . $a['url'], $b['source'] . '|' . $b['url']));
$ok = $violations === [] && $missing === [];
$result = [
    'audit' => 'INTRANET_BROWSER_ASSET_REFERENCES_V1',
    'status' => $ok ? 'STATIC_REFERENCES_PRESENT_HTTP_PENDING' : 'NO_GO_MISSING_OR_UNSAFE_ASSETS',
    'safe_to_deploy' => false,
    'checked_sources' => $checkedSources,
    'checked_references' => $checkedReferences,
    'violations' => $violations,
    'missing' => $missing,
    'limitations' => 'Literal source references only; dynamic PHP/JS URLs, host DocumentRoot, headers, sessions, CSS cascade and E2E not verified',
];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($ok ? 0 : 2);
