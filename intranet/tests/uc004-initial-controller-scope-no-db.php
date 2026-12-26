<?php
declare(strict_types=1);
// Native subprocess fixture: execute actual UC004 GET controller in isolation.
// No real configuration, credentials, database, HTTP or mutations.
$source = dirname(__DIR__) . '/app/ajax/mostrarMain.php';
$view = dirname(__DIR__) . '/app/Uc004InvoiceBeforePaymentPageView.php';
$dir = sys_get_temp_dir() . '/uc004-scope-' . bin2hex(random_bytes(8));
mkdir($dir . '/app/ajax', 0700, true);
mkdir($dir . '/app/inc', 0700, true);
copy($source, $dir . '/app/ajax/mostrarMain.php');
file_put_contents($dir . '/app/SifInvoiceBeforePaymentAccess.php', <<<'PHP'
<?php
final class SifInvoiceBeforePaymentAccess {
    public static function devEnabled(): bool { return true; }
    public static function devUser(): void {}
}
PHP);
file_put_contents($dir . '/app/LegacyInvoiceMutationAuthorization.php', <<<'PHP'
<?php
final class LegacyInvoiceMutationAuthorization {
    public static function assertSameOrigin(): void {}
}
PHP);
file_put_contents($dir . '/app/inc/comprovarSessio.php', <<<'PHP'
<?php
// Mirrors the real bootstrap's include-scope collision.
$root = dirname(__DIR__);
session_start();
$configOk = true;
PHP);
file_put_contents($dir . '/app/inc/missatgesError.php', <<<'PHP'
<?php
function missatgeError(int $status): void { echo '<div>HOOK_STATUS_' . $status . '</div>'; }
PHP);
file_put_contents($dir . '/request.php', <<<'PHP'
<?php
$_GET = ['url'=>'/alumnes/genera-factura-abans-pagar/'];
$_SERVER['REQUEST_METHOD'] = 'GET';
register_shutdown_function(static function (): void {
    fwrite(STDERR, 'FIXTURE_HTTP=' . (http_response_code() ?: 200) . PHP_EOL);
});
require __DIR__ . '/app/ajax/mostrarMain.php';
PHP);
function scenario(string $dir): array {
    $proc = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1',
        '-d', 'session.save_path=' . $dir, $dir . '/request.php'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('fixture spawn failed');
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0) throw new RuntimeException('fixture process failed');
    return [$out, $err];
}
function checkCase(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    echo 'PASS ' . $label . PHP_EOL;
}
try {
    $target = $dir . '/app/Uc004InvoiceBeforePaymentPageView.php';
    copy($view, $target);
    [$out,$err] = scenario($dir);
    checkCase(str_contains($out, "id='genera-factura-pas-1'") && str_contains($err,'FIXTURE_HTTP=200'),
        'session overwrites root; actual view still renders');
    unlink($target);
    [$out,$err] = scenario($dir);
    checkCase(str_contains($out,'HOOK_STATUS_503') && str_contains($err,'FIXTURE_HTTP=503')
        && str_contains($err,'stage=RENDER_INCLUDE') && str_contains($err,'reason=UC004_VIEW_FILE_UNAVAILABLE')
        && preg_match('/Referència: ([a-f0-9]{16})/', $out, $m) === 1 && str_contains($err,'ref=' . $m[1]),
        'missing view uses correct error hook and correlated safe reason');
    file_put_contents($target, '<?php // wrong deployment');
    [$out,$err] = scenario($dir);
    checkCase(str_contains($out,'HOOK_STATUS_503') && str_contains($err,'stage=RENDER_CLASS')
        && str_contains($err,'reason=UC004_VIEW_CLASS_UNAVAILABLE'), 'missing class distinguished');
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {
        if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
    }
    rmdir($dir);
}
