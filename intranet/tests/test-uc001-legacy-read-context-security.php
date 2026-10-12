<?php
declare(strict_types=1);

// Isolated context fixtures, not validation of the absent legacy Intranet UI.
$root = sys_get_temp_dir() . '/uc001-legacy-context-' . bin2hex(random_bytes(8));
$cwd = getcwd();
mkdir($root . '/inc', 0700, true);
copy(dirname(__DIR__) . '/LegacyInvoiceReadContext.php', $root . '/LegacyInvoiceReadContext.php');
file_put_contents($root . '/Intranet.php', '<?php class Intranet {}');
file_put_contents($root . '/LegacyInvoiceReadAuthorization.php', '<?php class LegacyInvoiceReadAuthorization {
    public static function assertCanView($u, $p): void {} }');
file_put_contents($root . '/inc/comprovarSessio.php', '<?php
    echo "PRIVATE BOOTSTRAP OUTPUT";
    if ($GLOBALS["scenario"] === "throws") throw new RuntimeException("PRIVATE ERROR");
    $configOk = $GLOBALS["scenario"] !== "rejected";');
class Text {}
class Usuari {}
class UnexpectedSessionClass { public function __wakeup(): void { $GLOBALS['hook_executed'] = true; } }
require $root . '/Intranet.php';
require $root . '/LegacyInvoiceReadContext.php';
$passed = 0; $failed = [];
function contextCase(string $name, string $scenario, mixed $user, mixed $intranet, ?int $expected): void {
    global $passed, $failed;
    $GLOBALS['scenario'] = $scenario;
    $GLOBALS['hook_executed'] = false;
    $_SESSION = ['usuari' => $user, 'intranet' => $intranet];
    $level = ob_get_level(); ob_start();
    try { LegacyInvoiceReadContext::open(); $code = null; }
    catch (Throwable $error) { $code = $error->getCode(); }
    $output = ob_get_clean();
    if ($expected === $code && $output === '' && ob_get_level() === $level && !$GLOBALS['hook_executed']) $passed++;
    else $failed[] = $name;
}
try {
    $u = serialize(new Usuari()); $i = serialize(new Intranet());
    contextCase('typed session accepted', 'ok', $u, $i, null);
    contextCase('rejected bootstrap', 'rejected', $u, $i, 401);
    contextCase('exception buffer cleanup', 'throws', $u, $i, 503);
    contextCase('unexpected user has no hooks', 'ok', serialize(new UnexpectedSessionClass()), $i, 401);
    contextCase('unexpected intranet has no hooks', 'ok', $u, serialize(new UnexpectedSessionClass()), 401);
    contextCase('oversized user', 'ok', str_repeat('x', 65537), $i, 401);
    contextCase('oversized intranet', 'ok', $u, str_repeat('x', 4194305), 401);
    contextCase('nonstring session', 'ok', [], $i, 401);
    contextCase('bad serialized session', 'ok', 'invalid', $i, 401);
    unlink($root . '/Intranet.php');
    contextCase('absent UI dependency blocked', 'ok', $u, $i, 503);
} finally {
    chdir($cwd);
    foreach (glob($root . '/inc/*') as $file) unlink($file);
    rmdir($root . '/inc');
    foreach (glob($root . '/*') as $file) unlink($file);
    rmdir($root);
}
echo json_encode(['checks_passed' => $passed, 'failed' => $failed, 'environment' => 'LOCAL_CONTEXT_FIXTURES',
    'date_utc' => gmdate('c'), 'limits' => 'Does not validate real legacy Intranet object graph or browser UI'], JSON_PRETTY_PRINT) . "\n";
exit($failed === [] ? 0 : 1);
