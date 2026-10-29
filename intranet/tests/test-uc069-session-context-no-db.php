<?php

declare(strict_types=1);

/** Pure UC004 legacy session decoder test; no DB, HTTP or real credentials. */
final class Text
{
    public function __construct(private string $value) {}
    public function get(): string { return $this->value; }
}
class Usuari
{
    private Text $usuari;
    public function __construct(string $id) { $this->usuari = new Text($id); }
    public function getUsuari(): Text { return $this->usuari; }
}
class Intranet
{
    private Usuari $usuari;
    public function __construct(Usuari $user, public mixed $cache = null) { $this->usuari = $user; }
}
final class Date {}
final class Uc069UntrustedWakeup
{
    public static int $calls = 0;
    public function __wakeup(): void { self::$calls++; }
}
class Uc069OtherUser extends Usuari {}
class Uc069OtherIntranet extends Intranet {}

require dirname(__DIR__) . '/SifUc004SessionContext.php';

$passes = 0;
$check = static function (bool $ok, string $reason) use (&$passes): void {
    if (!$ok) throw new RuntimeException('UC069 session decoder: ' . $reason);
    $passes++;
    echo '[PASS] ' . $reason . PHP_EOL;
};
$deny = static function (array $session) use ($check): void {
    try {
        SifUc004SessionContext::decode($session);
        throw new RuntimeException('Unsafe session accepted');
    } catch (RuntimeException $error) {
        $check($error->getCode() === 401, 'Denied invalid session with 401');
    }
};

$user = new Usuari('operator-uc069');
$intra = new Intranet(new Usuari('operator-uc069'));
$serial = ['usuari' => serialize($user), 'intranet' => serialize($intra)];
$copy = $serial;
[$u, $i] = SifUc004SessionContext::decode($serial);
$check($u instanceof Usuari && $i instanceof Intranet, 'valid serialized legacy identity');
$check($serial === $copy, 'serialized Intranet bytes preserved by decoder');
[$u, $i] = SifUc004SessionContext::decode(['usuari' => $user, 'intranet' => $intra]);
$check($u === $user && $i === $intra, 'valid object session supported');
$deny(['usuari' => serialize(new Usuari('operator-uc069')), 'intranet' => serialize(new Intranet(new Usuari('another-operator')))]);
$deny(['usuari' => $user, 'intranet' => new Intranet(new Usuari('another-operator'))]);
$deny(['usuari' => false, 'intranet' => serialize($intra)]);
$deny(['usuari' => serialize($user), 'intranet' => 'false']);
$deny(['usuari' => serialize(new Uc069OtherUser('operator-uc069')), 'intranet' => serialize($intra)]);
$deny(['usuari' => serialize($user), 'intranet' => serialize(new Uc069OtherIntranet(new Usuari('operator-uc069')))]);
$deny(['usuari' => str_repeat('A', 2097153), 'intranet' => serialize($intra)]);
$deny(['usuari' => serialize($user), 'intranet' => serialize(new Intranet(new Usuari(''), null))]);
$withUntrusted = new Intranet(new Usuari('operator-uc069'), new Uc069UntrustedWakeup());
[$u, $i] = SifUc004SessionContext::decode(['usuari' => serialize($user), 'intranet' => serialize($withUntrusted)]);
$check($u instanceof Usuari && $i instanceof Intranet, 'unknown nested class does not block legacy identity');
$check(Uc069UntrustedWakeup::$calls === 0, 'no untrusted __wakeup was executed');
$nestedDate = new Intranet(new Usuari('operator-uc069'), new Date());
[$u, $i] = SifUc004SessionContext::decode(['usuari' => $user, 'intranet' => serialize($nestedDate)]);
$check($i->cache instanceof Date, 'legitimate Date utility remains supported');

$paths = [
    'ajax/alumnes/sifFacturaAbansPagar.php',
    'ajax/alumnes/sifFacturaAbansPagarToken.php',
    'ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    'ajax/alumnes/sifFacturaAbansPagarDocument.php',
    'ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
];
foreach ($paths as $path) {
    $source = file_get_contents(dirname(__DIR__) . '/' . $path);
    $check(is_string($source)
        && str_contains($source, 'SifUc004SessionContext::decode($_SESSION)')
        && !str_contains($source, 'unserialize(')
        && str_contains($source, "!is_string(\$_SESSION['intranet'] ?? null)")
        && str_contains($source, 'http_response_code(503);')
        && str_contains($source, 'return;')
        && !str_contains($source, 'SIF_UC004_INTRANET_HTTP_ENABLED')
        && strpos($source, 'return;') < strpos($source, 'require_once'),

        'all AJAX routes use shared safe session decoder: ' . $path);
}

echo "UC069 session decoder: {$passes} PASS / 0 FAIL (no DB/HTTP)\n";
