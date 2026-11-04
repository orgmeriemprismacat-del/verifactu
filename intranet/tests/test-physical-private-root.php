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
foreach (['inc', 'templates', 'config', 'database', 'app'] as $name) {
    $check(!file_exists($public . '/' . $name), 'private tree exposed under public/: ' . $name);
}
foreach (['css', 'js', 'img'] as $name) {
    $check(!file_exists($root . '/' . $name), 'duplicated root asset tree: ' . $name);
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
$check($count === 83, 'unexpected public AJAX count: ' . $count);
foreach (['comprovarSessio.php', 'missatgesError.php'] as $name) {
    $check(is_file($root . '/app/inc/' . $name), 'missing private inc canonical: ' . $name);
}
if ($fail !== []) {
    fwrite(STDERR, "NO_GO_PRIVATE_TREE\n" . implode("\n", $fail) . "\n");
    exit(2);
}
echo "PASS structural private tree: " . count($rootPhp) . " root PHP bridges, " . $count . " direct public AJAX gateways\n";
echo "NOT VERIFIED: runtime login, Apache, DB, asset parity and private DEV manifest pins\n";
