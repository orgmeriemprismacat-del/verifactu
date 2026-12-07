<?php

declare(strict_types=1);

/** Role policy with user/menu doubles; does not load the real session/DB bootstrap. */
require dirname(__DIR__) . '/Uc075CancellationConfig.php';
require dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';
require dirname(__DIR__) . '/SifAuthenticatedActor.php';
require dirname(__DIR__) . '/Uc075CancellationAccess.php';
final class LegacyInvoiceReadAuthorization
{
    public static bool $read = true;
    public static function assertCanView(mixed $user, string $page): void
    {
        if (!self::$read || $page !== '/alumnes/factura/') throw new RuntimeException('read denied', 403);
    }
}
final class Uc075UserDouble
{
    public bool $edit = true;
    public array $roles = [];
    public function replaceRols(string $roles): void { $this->roles = explode(',', $roles); }
    public function getUsuari(): string { return 'server-owned-actor'; }
    public function getRols(): array { return $this->roles; }
    public function tePermisVisualitzacio(string $roles): bool { return $this->edit && $roles === 'MENU_EDIT'; }
}
final class Uc075IntranetDouble
{
    public string $roles = 'APPROVER';
    public function consultaRolsUsuari(): string { return $this->roles; }
    public function consultaRolsEdiicio(string $page): string { return $page === '/alumnes/factura/' ? 'MENU_EDIT' : ''; }
}
$config = ['enabled' => true, 'reason_codes' => ['SYNTHETIC'], 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR']];
$passed = 0;
$check = static function (bool $value, string $label) use (&$passed): void {
    if (!$value) throw new RuntimeException('FAIL ' . $label); ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $run, int $code, string $label) use ($check): void {
    try { $run(); } catch (RuntimeException $e) { $check($e->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$user = new Uc075UserDouble(); $intranet = new Uc075IntranetDouble();
$actor = Uc075CancellationAccess::resolve($user, $intranet, $config);
$check($actor['actor_id'] === 'server-owned-actor' && $actor['can_approve'] && !$actor['can_execute'], 'server identity and explicit approver scope');
$intranet->roles = 'EXECUTOR';
$actor = Uc075CancellationAccess::resolve($user, $intranet, $config);
$check(!$actor['can_approve'] && $actor['can_execute'], 'executor is not implicitly approver');
$intranet->roles = 'OTHER';
$reject(fn () => Uc075CancellationAccess::resolve($user, $intranet, $config), 403, 'unconfigured role denied despite edit');
$intranet->roles = 'APPROVER'; $user->edit = false;
$reject(fn () => Uc075CancellationAccess::resolve($user, $intranet, $config), 403, 'fiscal role does not bypass invoice menu edit');
$user->edit = true; LegacyInvoiceReadAuthorization::$read = false;
$reject(fn () => Uc075CancellationAccess::resolve($user, $intranet, $config), 403, 'fiscal role does not bypass invoice read');
LegacyInvoiceReadAuthorization::$read = true;
$config['reason_codes'] = [];
$reject(fn () => Uc075CancellationAccess::resolve($user, $intranet, $config), 503, 'empty fiscal cause configuration fails closed');
echo "UC-075 access: {$passed} PASS / 0 FAIL (menu/user doubles)\n";
