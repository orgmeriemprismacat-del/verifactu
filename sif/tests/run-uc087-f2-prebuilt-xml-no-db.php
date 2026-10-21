<?php
declare(strict_types=1);

/**
 * UC-087 F2 immutable edge, no database/network.
 * The PDO tripwire must never be entered for a malformed supplied F2 name.
 * No fiscal flags, migrations or actual records are used.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Aeat\RegistrationSnapshot;
use Prisma\Sif\Exception\SifException;

final class Uc087F2ForbiddenPdo extends PDO
{
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('FAIL: F2 guard reached prior-chain PDO');
    }
}

$checks = 0;
$pass = static function (bool $condition, string $reason) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL UC-087 F2: ' . $reason);
    }
    ++$checks;
};
$reject = static function (callable $run, string $label) use ($pass): void {
    try {
        $run();
    } catch (SifException $error) {
        $pass($error->getCode() === 422, $label . ' returned validation 422');
        return;
    }
    throw new RuntimeException('FAIL UC-087 F2 accepted: ' . $label);
};
$db = new Uc087F2ForbiddenPdo();
$register = new RegistrationSnapshot();
$date = new DateTimeImmutable('2026-10-21T00:00:00+02:00');
$chain = ['LAST_FISCAL_ORDER' => 1];
$invoice = [
    'type' => 'F2',
    'billing' => ['name' => 'Receptor sintètic', 'nif' => '12345678Z'],
];
$passNoPdo = static function (array $candidate) use ($reject, $db, $register, $date, $chain): void {
    $reject(
        static fn() => $register->invoice(
            $db, $chain, ['invoice' => $candidate], $date
        ),
        'reject before previous(PDO)'
    );
};

foreach ([
    'XML noncharacter FFFE' => "Nom \u{FFFE}",
    'XML vertical tab' => "Nom\x0Binvalid",
    'Unicode invisible ZWSP' => "Nom\u{200B}",
    'Unicode whitespace-only' => "\u{00A0}\u{2003}",
    'invalid UTF-8' => "Nom\xC3\x28",
    'empty name' => '',
    'name as array' => ['Nom'],
    'name as integer' => 1234,
    'name as null' => null,
    'ASCII 121 characters' => str_repeat('A', 121),
    'Unicode 121 characters' => str_repeat('É', 121),
] as $label => $badName) {
    $candidate = $invoice;
    $candidate['billing']['name'] = $badName;
    $reject(
        static fn() => FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration($candidate),
        $label . ' at frozen preflight'
    );
    $passNoPdo($candidate);
}
foreach ([
    'billing array forbidden' => ['type' => 'F2', 'billing' => ['name' => []]],
    'billing string forbidden' => ['type' => 'F2', 'billing' => 'nom'],
    'billing null forbidden' => ['type' => 'F2', 'billing' => null],
] as $label => $invalid) {
    $reject(
        static fn() => FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration($invalid),
        $label
    );
    $passNoPdo($invalid);
}
foreach ([
    'legitimate short name' => $invoice,
    'legitimate 120 Unicode name' => [
        'type' => 'F2',
        'billing' => ['name' => str_repeat('É', 120), 'nif' => '12345678Z'],
    ],
    'no recipient name' => ['type' => 'F2', 'billing' => []],
    'absent billing (historic direct guard)' => ['type' => 'F2'],
] as $label => $valid) {
    FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration($valid);
    $pass(true, $label . ' retains F2 no-postal compatibility');
}
echo "UC-087 F2 prebuilt XML before PDO: {$checks} PASS (no DB, no flags).\n";
