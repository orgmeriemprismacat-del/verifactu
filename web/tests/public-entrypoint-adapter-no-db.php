<?php
declare(strict_types=1);

/**
 * Pure PHP 8.2+ WEB-DEV DocRoot migration contract. Synthetic filesystem
 * only: no real WEB DB, HMAC, payments, SMTP, FTP or Apache changes.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
$root = dirname(__DIR__);
$template = $root . '/public/_web-entrypoint.php';
$fixture = sys_get_temp_dir() . '/prisma-web-docroot-' . bin2hex(random_bytes(8));
function testDirectory(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Could not create fixture directory');
    }
}
function testRemove(string $root): void
{
    if (!is_dir($root)) return;
    foreach (new DirectoryIterator($root) as $item) {
        if ($item->isDot()) continue;
        $item->isDir() ? testRemove($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($root);
}
function testRun(string $public, string $script, array $expect): void
{
    $code = '$_SERVER["DOCUMENT_ROOT"] = ' . var_export($public, true) . ';'
        . '$_SERVER["SCRIPT_FILENAME"] = ' . var_export($script, true) . ';'
        . 'require ' . var_export($script, true) . ';';
    $pipes = [];
    $process = proc_open([PHP_BINARY, '-r', $code],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes, $public, []);
    if (!is_resource($process)) throw new RuntimeException('Fixture process unavailable');
    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    $error = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $expectedLog = $expect['error_log'] ?? null;
    if ($status !== 0 || $output !== $expect['output']
        || ($expectedLog === null && $error !== '')
        || ($expectedLog !== null && !str_contains($error, $expectedLog))) {
        throw new RuntimeException('Adapter regression: unexpected output/exit');
    }
}
try {
    foreach (['public/ajax', 'app/ajax', 'app/inc'] as $dir) {
        testDirectory($fixture . '/' . $dir);
    }
    $public = $fixture . '/public';
    $app = $fixture . '/app';
    foreach (['index.php', 'pagina_curs.php', 'ajax/enviarInscripcio.php',
        'ajax/uc116-submeter-justificant.php', 'forbidden.php', 'ajax/missing.php'] as $file) {
        $target = $public . '/' . $file;
        testDirectory(dirname($target));
        if (!copy($template, $target)) throw new RuntimeException('Cannot copy adapter');
    }
    file_put_contents($app . '/inc/Test.php', '<?php const WEB_LAYOUT_TEST = "OK";');
    file_put_contents($app . '/inc/More.php', '<?php echo WEB_LAYOUT_TEST;');
    file_put_contents($app . '/index.php',
        '<?php require_once __DIR__ . "/inc/Test.php"; include "./inc/More.php";');
    file_put_contents($app . '/pagina_curs.php',
        '<?php require_once __DIR__ . "/inc/Test.php"; require "inc/More.php";');
    file_put_contents($app . '/ajax/enviarInscripcio.php',
        '<?php require_once dirname(__DIR__) . "/inc/Test.php"; include "../inc/More.php";');
    file_put_contents($app . '/Number.php', '<?php echo WEB_LAYOUT_TEST;');
    file_put_contents($app . '/ajax/uc116-submeter-justificant.php',
        '<?php require_once dirname(__DIR__) . "/inc/Test.php"; include "Number.php";');
    foreach (['index.php', 'pagina_curs.php',
        'ajax/enviarInscripcio.php', 'ajax/uc116-submeter-justificant.php'] as $file) {
        testRun($public, $public . '/' . $file, ['output' => 'OK']);
    }
    testRun($public, $public . '/forbidden.php', ['output' => 'Not found']);
    testRun($public, $public . '/ajax/missing.php',
        ['output' => 'Service unavailable',
         'error_log' => 'WEB_DEV_PRIVATE_ENTRYPOINT_UNAVAILABLE']);
    echo "WEB-DEV private app/public adapter: 6 fixture cases PASS (no DB/network)\n";
} finally {
    testRemove($fixture);
}
