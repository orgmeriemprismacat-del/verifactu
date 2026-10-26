<?php

declare(strict_types=1);

/**
 * UC-015 / F-01 — real private SIF PACK staging validators, without a DB.
 * Reflection instantiates only the service code; no constructor, PDO, Redsys,
 * fiscal invoice, mailing, HTTP or SIF credentials are used.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;

$reflection = new ReflectionClass(RedsysPackPaymentIntentService::class);
$service = $reflection->newInstanceWithoutConstructor();
$idMethod = $reflection->getMethod('positiveInt');
$moneyMethod = $reflection->getMethod('positiveMoney');
$pass = 0;
$check = static function (bool $condition, string $name) use (&$pass): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    ++$pass;
};
$reject = static function (ReflectionMethod $method, mixed $value, string $name)
    use ($service, $check): void {
    try {
        $method->invoke($service, $value, 'PACK boundary');
    } catch (SifException $error) {
        $check($error->getCode() === 422, 'reject ' . $name);
        return;
    }
    throw new RuntimeException('Invalid PACK input accepted: ' . $name);
};

foreach ([
    [940, 940], ['940', 940], ['000940', 940],
    [' 940 ', 940], [21, 21], ['21', 21],
    ['00021', 21], ['1', 1], [PHP_INT_MAX, PHP_INT_MAX],
    [(string) PHP_INT_MAX, PHP_INT_MAX],
] as [$raw, $wanted]) {
    $check($idMethod->invoke($service, $raw, 'PACK IDPAG') === $wanted,
        'historical scalar ID ' . var_export($raw, true));
}
foreach ([
    null, true, false, [], ['940'], 940.0, 9.4e2, 1.1,
    '940junk', '940.0', '9.4e2', '-940', '+940', '0', 0,
    '00000', '', 'x', '9223372036854775808',
    '999999999999999999999999999999999999',
] as $i => $bad) {
    $reject($idMethod, $bad, 'invalid ID #' . $i);
}
foreach ([
    ['0.01', '0.01'], ['1000.00', '1000.00'],
    ['0,01', '0.01'], ['  21.50  ', '21.50'],
    ['000001.5', '1.50'], ['9999999999.99', '9999999999.99'],
    ['1', '1.00'],
] as [$raw, $wanted]) {
    $check($moneyMethod->invoke($service, $raw, 'PACK expected amount') === $wanted,
        'exact DECIMAL text ' . $raw);
}
foreach ([
    1.0, 1999.98, 80, true, false, [], ['80.00'], null,
    new stdClass(), '0', '0.00', '-1.00', '1e2', '0.001',
    '1.2.3', '10000000000.00', '1 0.00', ''
] as $i => $bad) {
    $reject($moneyMethod, $bad, 'invalid amount #' . $i);
}

// This is the REAL private preflight invoked by create() before commercial
// operation staging or a Redsys intent. The fake commercial snapshot contains
// only normal PackPaymentGate fields and never requires a DB.
$recipientGuard = $reflection->getMethod('assertNoUntrustedFiscalRecipients');
$cleanSnapshot = [
    'pack' => ['ID_PACK' => 21],
    'billing' => ['name' => 'Learner', 'nif' => '12345678Z'],
    'items' => [
        ['ordinal' => 1, 'inscription' => ['ID' => 701], 'course' => ['NOM_CURS' => 'A']],
        ['ordinal' => 2, 'inscription' => ['ID' => 702], 'course' => ['NOM_CURS' => 'B']],
    ],
    'payment' => ['idpag' => 940, 'amount' => '10.00'],
];
$check($recipientGuard->invoke($service, $cleanSnapshot) === null,
    'normal commercial PACK snapshot is not incorrectly blocked');
$denyRecipient = static function (array $snapshot, string $label)
    use ($recipientGuard, $service, $check): void {
    try {
        $recipientGuard->invoke($service, $snapshot);
    } catch (SifException $error) {
        $check($error->getCode() === 409, 'reject untrusted receiver ' . $label);
        return;
    }
    throw new RuntimeException('Untrusted fiscal recipient admitted: ' . $label);
};
foreach ([
    'confirmed_pack_recipients',
    'confirmed_recipients', 'fiscal_recipients',
    'billing_by_inscription', 'recipient_by_inscription',
    'recipient_map', 'recipient_partitions',
    'billing_recipients', 'recipients',
] as $field) {
    $invalid = $cleanSnapshot;
    $invalid[$field] = null; // Presence alone is forbidden, even if null.
    $denyRecipient($invalid, 'top.' . $field);
}
foreach ([
    'billing', 'billing_recipient', 'fiscal_recipient',
    'recipient', 'recipient_key', 'recipient_map',
    'recipient_partitions', 'billing_recipients',
    'fiscal_recipients', 'billing_by_inscription',
    'recipient_by_inscription',
] as $field) {
    foreach (['item', 'inscription'] as $level) {
        $invalid = $cleanSnapshot;
        if ($level === 'item') {
            $invalid['items'][1][$field] = ['nif' => 'B12345678'];
        } else {
            $invalid['items'][1]['inscription'][$field] = ['nif' => 'B12345678'];
        }
        $denyRecipient($invalid, $level . '.' . $field);
    }
}
echo "UC015 SIF PACK typed staging inputs: {$pass} PASS / 0 FAIL (no DB)\n";
