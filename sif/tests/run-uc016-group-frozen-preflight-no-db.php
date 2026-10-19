<?php

declare(strict_types=1);

/**
 * UC-016: invoke production GRUP private pre-staging receipt guard by
 * Reflection. No PDO, network, Redsys, SMTP, schema or mutable state.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysGroupInvoiceService;

$reflect = new ReflectionClass(RedsysGroupInvoiceService::class);
$service = $reflect->newInstanceWithoutConstructor();
$method = $reflect->getMethod('assertFrozenReceiptBeforeStaging');

$notification = [
    'DS_ORDER' => '000100000001',
    'STATUS' => 'VALIDATED',
    'SIGNATURE_VALID' => 1,
    'RESPONSE_CODE' => '0000',
    'CURRENCY_CODE' => '978',
    'IDPAG' => '77',
    'IMPORT' => '80.01',
];
$snapshot = ['payment' => ['idpag' => 77, 'amount' => '80.01']];
$passed = 0;
$assert = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('UC016_PRESTAGE_FAIL: ' . $label);
    }
    ++$passed;
};
$accept = static function (array $n, array $s, string $label)
    use ($method, $service, $assert): void {
    $assert($method->invoke($service, $n, $s) === null, $label);
};
$reject = static function (array $n, array $s, int $status, string $label)
    use ($method, $service, $assert): void {
    try {
        $method->invoke($service, $n, $s);
    } catch (SifException $error) {
        $assert($error->getCode() === $status, $label);
        return;
    }
    throw new RuntimeException('UC016_PRESTAGE_UNSAFE: ' . $label);
};

$accept($notification, $snapshot, 'matched validated frozen GRUP receipt');
$accept(array_replace($notification, ['IDPAG' => 77]), $snapshot, 'native integer callback IDPAG');
$accept(array_replace($notification, ['CURRENCY_CODE' => null]), $snapshot, 'historical missing optional currency');
$accept($notification, ['payment' => ['idpag' => '77', 'amount' => '80.01']],
    'canonical frozen string IDPAG');

foreach ([
    ['STATUS', 'RECEIVED'], ['SIGNATURE_VALID', 0],
    ['RESPONSE_CODE', '100'], ['RESPONSE_CODE', '0099X'],
    ['RESPONSE_CODE', ''], ['CURRENCY_CODE', '840'],
    ['IMPORT', '80.00'], ['IMPORT', '80.02'],
    ['IDPAG', '78'],
] as [$field, $value]) {
    $n = $notification;
    $n[$field] = $value;
    $reject($n, $snapshot, 409, 'reject contradictory callback ' . $field . '/' . (string) $value);
}

foreach ([
    ['payment' => ['idpag' => 78, 'amount' => '80.01']],
    ['payment' => ['idpag' => 77, 'amount' => '80.00']],
    ['payment' => ['idpag' => 77, 'amount' => '80.010']],
    ['payment' => ['idpag' => 77, 'amount' => '08.01']],
    ['payment' => ['idpag' => 77, 'amount' => 80.01]],
    ['payment' => ['idpag' => 77]],
    [],
] as $i => $bad) {
    $reject($notification, $bad, 409, 'reject contradictory frozen snapshot #' . $i);
}
foreach ([
    ['IDPAG', '077'], ['IDPAG', 77.0], ['IDPAG', true],
    ['IMPORT', '80.005'], ['IMPORT', 80.01],
] as [$field, $value]) {
    $n = $notification;
    $n[$field] = $value;
    $reject($n, $snapshot, 422, 'reject malformed callback ' . $field);
}
foreach (['077', true, 77.0, null] as $value) {
    $reject($notification, ['payment' => ['idpag' => $value, 'amount' => '80.01']],
        422, 'reject nonliteral frozen IDPAG');
}

$source = file_get_contents(dirname(__DIR__) . '/src/Service/RedsysGroupInvoiceService.php');
$assert(is_string($source), 'can read canonical invoice handler');
$first = substr($source, strpos($source, 'public function issueFromIntentSnapshot('));
$second = substr($source, strpos($source, 'public function issueFromValidatedNotification('));
foreach (['frozen' => $first, 'legacy' => $second] as $label => $section) {
    $a = strpos($section, '$this->assertFrozenReceiptBeforeStaging(');
    $b = strpos($section, '$this->legacyPayloads->build(');
    $assert($a !== false && $b !== false && $a < $b,
        'signed receipt scope checked before ' . $label . ' staging');
}

echo 'UC016 GRUP frozen receipt pre-stage guard: ' . $passed
    . ' PASS / 0 FAIL, no DB/network' . PHP_EOL;
