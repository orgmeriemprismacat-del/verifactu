<?php

declare(strict_types=1);

$source = dirname(__FILE__) . '/SifInvoiceReadContext.php';
$fixture = sys_get_temp_dir() . '/uc007-read-context-' . bin2hex(random_bytes(5));
mkdir($fixture, 0700, true);
mkdir($fixture . '/inc', 0700, true);
copy($source, $fixture . '/SifInvoiceReadContext.php');
file_put_contents($fixture . '/LegacyInvoiceReadAuthorization.php', <<<'AUTH'
<?php
final class LegacyInvoiceReadAuthorization {
    public static function assertCanView($user, string $page): void {
        if ($page !== '/alumnes/factura/' || !in_array('STAFF', $user->getRols(), true)) {
            throw new RuntimeException('Denied', 403);
        }
    }
}
AUTH
);
file_put_contents($fixture . '/SifAuthenticatedActor.php', <<<'ACTOR'
<?php
final class SifAuthenticatedActor {
    public static function fromUser($user): array {
        $roles = $user->getRols();
        if ($roles === []) throw new RuntimeException('No roles', 401);
        return [$user->getUsuari()->get(), $roles];
    }
}
ACTOR
);
class Text { public function __construct(private string $s) {} public function get(): string { return $this->s; } }
class Usuari {
    public function __construct(private string $actor, private array $roles) {}
    public function getUsuari(): Text { return new Text($this->actor); }
    public function getRols(): array { return $this->roles; }
    public function replaceRols(array $roles): void { $this->roles = $roles; }
}
$bootstrap = <<<'BOOTSTRAP'
<?php
if ($GLOBALS['uc007Scenario'] === 'throws') {
    echo 'DO NOT LEAK';
    throw new RuntimeException('Simulated backend exception');
}
if ($GLOBALS['uc007Scenario'] === 'rejected') {
    echo 'DO NOT LEAK';
    $configOk = false;
    return;
}
if ($GLOBALS['uc007Scenario'] === 'invalid') {
    $_SESSION['usuari'] = 'invalid user';
    $configOk = true;
    return;
}
$raw = $_SESSION['usuari'] ?? '';
$user = is_string($raw) ? @unserialize($raw, ['allowed_classes' => ['Usuari', 'Text']]) : $raw;
if (!$user instanceof Usuari) {
    $configOk = false;
    return;
}
$user->replaceRols($GLOBALS['uc007Scenario'] === 'no_grants' ? [] : ['STAFF']);
$_SESSION['usuari'] = serialize($user);
$configOk = true;
echo 'DO NOT LEAK';
BOOTSTRAP;
file_put_contents($fixture . '/inc/comprovarSessio.php', $bootstrap);
require $fixture . '/SifInvoiceReadContext.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$passed = 0; $failed = [];
function case007(string $label, string $scenario, ?int $expectCode, ?array $expectedResult = null): void {
    global $passed, $failed;
    $GLOBALS['uc007Scenario'] = $scenario;
    $_SESSION['usuari'] = serialize(new Usuari('staff-007', ['ADMIN']));
    $before = ob_get_level();
    ob_start();
    try {
        $actual = SifInvoiceReadContext::authenticate();
        $code = null;
    } catch (Throwable $error) {
        $actual = null;
        $code = $error->getCode();
    } finally {
        $emitted = ob_get_clean();
    }
    if ($code === $expectCode && ($expectCode !== null || $actual === $expectedResult) && $emitted === '' && ob_get_level() === $before) ++$passed;
    else $failed[] = $label . ' (code=' . var_export($code, true) . ', output=' . var_export($emitted, true) . ')';
}
try {
    case007('revoked ADMIN and approved STAFF', 'ok', null, ['staff-007', ['STAFF']]);
    case007('repeat authentication uses newly refreshed roles', 'ok', null, ['staff-007', ['STAFF']]);
    case007('backend rejection is 401', 'rejected', 401);
    case007('bad serialized user is 401', 'invalid', 401);
    case007('backend exception is 503', 'throws', 503);
    case007('empty grant denied', 'no_grants', 403);
    try { SifInvoiceReadContext::authenticate('/admin/'); $failed[] = 'wrong route allowed'; }
    catch (Throwable $e) { if ($e->getCode() === 403) ++$passed; else $failed[] = 'wrong route code'; }
    rename($fixture . '/inc/comprovarSessio.php', $fixture . '/inc/comprovarSessio.disabled');
    try { SifInvoiceReadContext::authenticate(); $failed[] = 'missing bootstrap allowed'; }
    catch (Throwable $e) { if ($e->getCode() === 503) ++$passed; else $failed[] = 'missing bootstrap code'; }
} finally {
    foreach (glob($fixture . '/inc/*') as $item) unlink($item);
    rmdir($fixture . '/inc');
    foreach (glob($fixture . '/*') as $item) unlink($item);
    rmdir($fixture);
}
foreach ($failed as $line) fwrite(STDERR, "FAIL: $line\n");
echo "UC-007 read context: $passed passed, " . count($failed) . " failed\n";
exit($failed === [] ? 0 : 1);
