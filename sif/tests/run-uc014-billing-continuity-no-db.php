<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CourseInstallmentBillingContinuityGuard as Guard;
use Prisma\Sif\Exception\SifException;

$previous = [
    'country' => 'ES', 'nif' => '12345678Z',
    'name' => 'Destinatari Original', 'address' => 'Carrer Major 1',
    'cp' => '08001', 'city' => 'Barcelona', 'province' => 'Barcelona',
    'email' => 'prior@example.test',
];
$tests = 0;
$pass = static function (string $label, callable $test) use (&$tests): void {
    $test();
    ++$tests;
    echo 'PASS ' . $label . PHP_EOL;
};
$deny = static function (string $label, array $current, ?array $original = null) use (&$tests, $previous): void {
    try {
        Guard::assertSameBilling($original ?? $previous, $current);
    } catch (SifException $e) {
        if ($e->getCode() !== 409 || $e->getMessage() !== Guard::REVIEW_REASON) {
            throw $e;
        }
        ++$tests;
        echo 'PASS ' . $label . PHP_EOL;
        return;
    }
    throw new RuntimeException('Billing change was not denied: ' . $label);
};

$pass('later fraction with same fiscal billing', static fn () => Guard::assertSameBilling($previous, $previous));
$changedEmail = $previous;
$changedEmail['email'] = 'new-notification@example.test';
$pass('notification email may change separately from fiscal recipient', static fn () => Guard::assertSameBilling($previous, $changedEmail));
$spaces = $previous;
$spaces['address'] = 'Carrer   Major   1';
$pass('harmless repeated spaces do not change the recipient', static fn () => Guard::assertSameBilling($previous, $spaces));
foreach (['nif' => '87654321X', 'name' => 'Destinatari Nou',
    'address' => 'Carrer Fals 17', 'cp' => '08002',
    'city' => 'Girona', 'province' => 'Girona', 'country' => 'FR'
] as $key => $value) {
    $updated = $previous;
    $updated[$key] = $value;
    if ($key === 'country') {
        $updated['id_type'] = 'NIF';
    }
    $deny('change in fiscal field: ' . $key, $updated);
}
$missing = $previous;
unset($missing['name']);
$deny('missing prior fiscal field is REVIEW', $missing);

$foreign = ['country'=>'FR', 'id_type'=>'03', 'id_country'=>'FR',
    'nif'=>'pass-123', 'name'=>'Personne Fiscal', 'address'=>'Rue Test 2',
    'cp'=>'75001', 'city'=>'Paris', 'province'=>'Paris', 'email'=>'a@example.test'];
$pass('foreign identifier same type and issuer', static fn () => Guard::assertSameBilling($foreign, $foreign));
$foreignChanged = $foreign; $foreignChanged['id_country'] = 'DE';
$deny('foreign document issuer changed', $foreignChanged, $foreign);

echo "{$tests} billing continuity pure tests PASS" . PHP_EOL;
