<?php
declare(strict_types=1);
/** User/menu doubles; real authorization/CSRF/origin helpers, no application bootstrap. */
require dirname(__DIR__) . '/Uc076SubsanationConfig.php';
require dirname(__DIR__) . '/Uc076SubsanationAccess.php';
require dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';
require dirname(__DIR__) . '/SifAuthenticatedActor.php';
require dirname(__DIR__) . '/IntranetMutationCsrf.php';
final class LegacyInvoiceReadAuthorization
{
    public static bool $allowed = true;
    public static function assertCanView(mixed $user, string $page): void
    { if (!self::$allowed || $page !== '/alumnes/factura/') throw new RuntimeException('read denied', 403); }
}
final class Uc076UserDouble
{
    public array $roles = []; public bool $edit = true;
    public function replaceRols(string $roles): void { $this->roles = explode(',', $roles); }
    public function getUsuari(): string { return 'synthetic-server-actor'; }
    public function getRols(): array { return $this->roles; }
    public function tePermisVisualitzacio(string $roles): bool { return $this->edit && $roles === 'MENU_EDIT'; }
}
final class Uc076MenuDouble
{
    public string $roles = 'APPROVER';
    public function consultaRolsUsuari(): string { return $this->roles; }
    public function consultaRolsEdiicio(string $page): string { return $page === '/alumnes/factura/' ? 'MENU_EDIT' : ''; }
}
$messages = [];
$check = static function (bool $ok, string $label) use (&$messages): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label); $messages[] = $label;
};
$reject = static function (callable $run, int $code, string $label) use ($check): void {
    try { $run(); } catch (Throwable $e) { $check((int) $e->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'], 'reason_codes' => ['TEST']];
$user = new Uc076UserDouble(); $menu = new Uc076MenuDouble();
$user->roles = ['APPROVER']; $menu->roles = 'EXECUTOR';
$actor = Uc076SubsanationAccess::resolve($user, $menu, $config);
$check($actor['actor_id'] === 'synthetic-server-actor' && $actor['can_approve'] && !$actor['can_execute'], 'validated bootstrap identity and roles cannot be replaced by a stale legacy profile');
$user->roles = ['EXECUTOR']; $actor = Uc076SubsanationAccess::resolve($user, $menu, $config);
$check(!$actor['can_approve'] && $actor['can_execute'], 'executor scope remains distinct');
$user->roles = ['OTHER'];
$reject(fn () => Uc076SubsanationAccess::resolve($user, $menu, $config), 403, 'menu edit cannot grant fiscal scope');
$user->roles = ['APPROVER']; $user->edit = false;
$reject(fn () => Uc076SubsanationAccess::resolve($user, $menu, $config), 403, 'fiscal scope cannot bypass edit permission');
$user->edit = true; LegacyInvoiceReadAuthorization::$allowed = false;
$reject(fn () => Uc076SubsanationAccess::resolve($user, $menu, $config), 403, 'fiscal scope cannot bypass read permission');
LegacyInvoiceReadAuthorization::$allowed = true;
$reject(fn () => Uc076SubsanationAccess::resolve($user, new stdClass(), $config), 503, 'missing invoice permission lookup fails closed');
foreach (['approval_roles', 'execution_roles', 'reason_codes'] as $key) {
    $bad = $config; $bad[$key] = [];
    $reject(fn () => Uc076SubsanationConfig::assertReady($bad), 503, 'empty ' . $key . ' fails closed');
    $bad[$key] = [false];
    $reject(fn () => Uc076SubsanationConfig::assertReady($bad), 503, 'malformed ' . $key . ' fails closed');
}
$reject(fn () => Uc076SubsanationConfig::assertReady(['enabled' => false]), 503, 'OFF gate fails before identity');
$oldOrigin = getenv('INTRANET_ALLOWED_ORIGINS'); putenv('INTRANET_ALLOWED_ORIGINS=https://intranet.synthetic.test');
$server = ['REQUEST_METHOD' => 'POST', 'HTTP_ORIGIN' => 'https://intranet.synthetic.test', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
$_SERVER = $server; LegacyInvoiceMutationAuthorization::assertSameOrigin(); $check(true, 'explicit configured same origin accepted');
$_SERVER['HTTP_ORIGIN'] = 'https://foreign.synthetic.test';
$reject(fn () => LegacyInvoiceMutationAuthorization::assertSameOrigin(), 403, 'foreign origin rejected');
unset($_SERVER['HTTP_ORIGIN']);
$reject(fn () => LegacyInvoiceMutationAuthorization::assertSameOrigin(), 403, 'XHR header alone cannot establish origin');
$oldOrigin === false ? putenv('INTRANET_ALLOWED_ORIGINS') : putenv('INTRANET_ALLOWED_ORIGINS=' . $oldOrigin);
session_start();
try {
    $token = IntranetMutationCsrf::token('uc076_subsanation');
    $server['HTTP_X_CSRF_TOKEN'] = $token;
    IntranetMutationCsrf::assertValid('uc076_subsanation', $server); $check(true, 'session purpose CSRF accepted');
    $reject(fn () => IntranetMutationCsrf::assertValid('uc075_cancellation', $server), 403, 'UC075 token scope cannot authorize UC076');
    $server['HTTP_X_CSRF_TOKEN'] = str_repeat('0', 64);
    $reject(fn () => IntranetMutationCsrf::assertValid('uc076_subsanation', $server), 403, 'forged CSRF rejected');
} finally { session_destroy(); }
foreach ($messages as $message) echo '[PASS] ' . $message . PHP_EOL;
echo 'UC076 authorization: ' . count($messages) . " PASS / 0 FAIL; synthetic users, no HTTP/DB\n";
