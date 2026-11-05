<?php
declare(strict_types=1);

/** Isolated CLI regression, no network/DB/credentials or hosting changes. */
if (PHP_SAPI !== 'cli') exit(2);
$script = getenv('INTRA_ASSET_AUDIT_SCRIPT') ?: dirname(__DIR__) . '/tools/audit-browser-assets.php';
$root = sys_get_temp_dir() . '/intra-browser-assets-' . bin2hex(random_bytes(8));
if (!mkdir($root . '/public/css', 0700, true) || !mkdir($root . '/public/js', 0700, true)) {
    throw new RuntimeException('Unable to create fixture');
}
$check = static function (bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
};
$run = static function () use ($root, $script): array {
    $pipes = [];
    $process = proc_open([PHP_BINARY, $script, '--root=' . $root], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('Fixture runner unavailable');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($process);
    $json = json_decode($stdout, true);
    $check = is_array($json) && $stderr === '';
    if (!$check) throw new RuntimeException('Invalid JSON or stderr from audit');
    return [$exit, $json];
};
try {
    file_put_contents($root . '/page.php', '<link href="/css/page.css?v=1"><script src="/js/app.js"></script>');
    file_put_contents($root . '/public/css/page.css', '@import url(variables.css);');
    file_put_contents($root . '/public/css/variables.css', ':root{--test:1}');
    file_put_contents($root . '/public/js/app.js', 'console.log("fixture");');
    [$exit, $out] = $run();
    $check($exit === 0 && $out['status'] === 'STATIC_REFERENCES_PRESENT_HTTP_PENDING'
        && $out['missing'] === [] && $out['safe_to_deploy'] === false, 'present assets pass statically only');

    unlink($root . '/public/js/app.js');
    [$exit, $out] = $run();
    $check($exit === 2 && in_array('/js/app.js', array_column($out['missing'], 'url'), true), 'missing JS blocks');
    file_put_contents($root . '/public/js/app.js', '/* fixture */');

    unlink($root . '/public/css/variables.css');
    [$exit, $out] = $run();
    $check($exit === 2 && in_array('/css/variables.css', array_column($out['missing'], 'url'), true), 'missing CSS import blocks');
    file_put_contents($root . '/public/css/variables.css', '/* fixture */');

    mkdir($root . '/js');
    [$exit, $out] = $run();
    $check($exit === 2 && in_array('LEGACY_ASSET_ROOT:js', $out['violations'], true), 'legacy root blocks');
    rmdir($root . '/js');

    file_put_contents($root . '/page.php', '<script src="/public/js/app.js"></script>');
    [$exit, $out] = $run();
    $check($exit === 2 && in_array('PUBLIC_SEGMENT_IN_BROWSER_URL:page.php', $out['violations'], true), 'wrong URL prefix blocks');

    file_put_contents($root . '/page.php', '<script src="/js/app.js"></script>');
    unlink($root . '/public/js/app.js');
    symlink($root . '/page.php', $root . '/public/js/app.js');
    [$exit, $out] = $run();
    $check($exit === 2 && in_array('/js/app.js', array_column($out['missing'], 'url'), true), 'asset symlink blocks');
    echo "BROWSER ASSET AUDIT: 6/6 PASS (offline, no deployment approval)\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($root);
}
