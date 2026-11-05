<?php
declare(strict_types=1);
/** Structural gate only. Execute against a complete checkout; no DB, server or network. */
$root = dirname(__DIR__);
$fail = [];
$check = static function (bool $ok, string $message) use (&$fail): void {
    if (!$ok) $fail[] = $message;
};
$public = $root . '/public';
$check(is_dir($public) && is_file($public . '/index.php'), 'missing public/index.php');
foreach (['css', 'js', 'img', 'assets', 'ajax'] as $directory) {
    $check(is_dir($public . '/' . $directory), 'missing public/' . $directory);
}
foreach (['inc', 'templates', 'config', 'database', 'app', 'private', 'cli', 'tests',
    'tools', 'scripts', 'integration', 'legacy-idpag', 'prototypes', 'uc130'] as $name) {
    $check(!file_exists($public . '/' . $name), 'private tree exposed under public/: ' . $name);
}
foreach (['css', 'js', 'img'] as $name) {
    $check(!file_exists($root . '/' . $name), 'duplicated root asset tree: ' . $name);
}

// Only reviewed browser entrypoints and static files may live under DocumentRoot.
$allowedPublicRootPhp = array_merge(
    ['index.php', 'preparar-acces-dev.php', 'comprovar-entorn-dev.php', 'foto-perfil.php'],
    array_map('basename', glob($root . '/app/pages/*.php') ?: [])
);
$allowedPublicTopDirectories = ['ajax', 'assets', 'css', 'img', 'js'];
$allowedPublicExtensions = ['php', 'css', 'js', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg',
    'ico', 'woff', 'woff2', 'ttf', 'eot', 'txt', 'md'];
foreach (new DirectoryIterator($public) as $entry) {
    if ($entry->isDot()) continue;
    $name = $entry->getFilename();
    $check(!$entry->isLink(), 'public top-level symlink: ' . $name);
    if ($entry->isDir()) {
        $check(in_array($name, $allowedPublicTopDirectories, true),
            'unexpected public root directory: ' . $name);
    } else {
        $check($name === '.htaccess' || $name === 'README.md'
            || in_array($name, $allowedPublicRootPhp, true),
            'unexpected public root file: ' . $name);
    }
}
$publicTree = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($public, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($publicTree as $entry) {
    $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($public) + 1));
    $check(!$entry->isLink(), 'public symlink: ' . $relative);
    if ($entry->isDir()) continue;
    if (!$entry->isFile()) {
        $check(false, 'nonregular public entry: ' . $relative);
        continue;
    }
    if ($relative !== '.htaccess') {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        $check(in_array($extension, $allowedPublicExtensions, true),
            'unapproved public file extension: ' . $relative);
    }
    if (strtolower(pathinfo($relative, PATHINFO_EXTENSION)) === 'php') {
        $page = !str_contains($relative, '/') && in_array($relative, $allowedPublicRootPhp, true);
        $ajax = str_starts_with($relative, 'ajax/')
            && is_file($root . '/app/' . $relative)
            && !is_link($root . '/app/' . $relative);
        $check($page || $ajax, 'unapproved executable PHP under public: ' . $relative);
    }
}

$rootPhp = glob($root . '/*.php') ?: [];
foreach ($rootPhp as $source) {
    $filename = basename($source);
    $code = file_get_contents($source);
    $destinations = ['app/' . $filename, 'app/pages/' . $filename, 'cli/' . $filename];
    $hasCanonical = false;
    $pointsToCanonical = false;
    foreach ($destinations as $rel) {
        if (!is_file($root . '/' . $rel)) continue;
        $hasCanonical = true;
        if (is_string($code) && str_contains($code, '/' . $rel)) $pointsToCanonical = true;
    }
    $check(is_string($code) && strlen($code) <= 512,
        'root PHP is not a thin bridge: ' . $filename);
    $check($hasCanonical && $pointsToCanonical, 'unresolved root PHP: ' . $filename);
}
$ajax = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/public/ajax', FilesystemIterator::SKIP_DOTS));
$count = 0;
foreach ($ajax as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    ++$count;
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root . '/public/ajax') + 1));
    $controller = $root . '/app/ajax/' . $relative;
    $source = file_get_contents($file->getPathname());
    $check(is_file($controller) && !is_link($controller),
        'missing/private AJAX target: ' . $relative);
    $check(is_string($source) && str_contains($source, '/app/ajax/' . $relative)
        && !str_contains($source, "require " . '$intranetRoot' . " . '/ajax/"),
        'public gateway points to legacy AJAX: ' . $relative);
}
$check($count === 87, 'unexpected public AJAX count: ' . $count);
foreach (['comprovarSessio.php', 'missatgesError.php'] as $name) {
    $check(is_file($root . '/app/inc/' . $name), 'missing private inc canonical: ' . $name);
}
if ($fail !== []) {
    fwrite(STDERR, "NO_GO_PRIVATE_TREE\n" . implode("\n", $fail) . "\n");
    exit(2);
}
echo "PASS structural private tree: " . count($rootPhp) . " root PHP bridges, " . $count . " direct public AJAX gateways\n";
echo "NOT VERIFIED: runtime login, Apache, DB, asset parity and private DEV manifest pins\n";
