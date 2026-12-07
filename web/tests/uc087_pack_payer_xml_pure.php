<?php

declare(strict_types=1);

// UC-087 / UC-015: invoke the REAL PACK payer policy with no session, PDO,
// HMAC, payment intent, Redsys or external dependencies.
require dirname(__DIR__) . '/app/inc/PackBillingConfirmation.php';

$method = new ReflectionMethod(PackBillingConfirmation::class, 'normalizePayer');
$valid = [
    ['name' => 'Pagadora Prova', 'document' => '12345678Z'],
    ['name' => 'Société & Associats', 'document' => 'B12345678'],
    ['name' => 'Núria Acadèmica', 'document' => 'AB-1234567'],
];
$invalid = [
    ['name' => "Esco\u{FFFE}la", 'document' => '12345678Z'],
    ['name' => "Esco\u{FFFF}la", 'document' => '12345678Z'],
    ['name' => "Esco\u{200B}la", 'document' => '12345678Z'],
    ['name' => [], 'document' => '12345678Z'],
    ['name' => 'Escola', 'document' => []],
    ['name' => 'A', 'document' => '12345678Z'],
    ['name' => 'Escola', 'document' => 'AA!'],
    ['name' => "Esco\x00la", 'document' => 'B12345678'],
    ['name' => "Esco\xFFla", 'document' => 'B12345678'],
];
$passes = 0;
foreach ($valid as $case) {
    $actual = $method->invoke(null, $case);
    if (($actual['name'] ?? null) !== $case['name']
        || ($actual['document'] ?? null) !== $case['document']
        || ($actual['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED') {
        throw new RuntimeException('PACK altered an allowed declared payer');
    }
    ++$passes;
}
foreach ($invalid as $case) {
    try {
        $method->invoke(null, $case);
    } catch (RuntimeException $error) {
        if ($error->getMessage() === 'PACK_DECLARED_PAYER_INVALID') {
            ++$passes;
            continue;
        }
        throw $error;
    }
    throw new RuntimeException('PACK admitted an unsafe declared payer');
}
if ($passes !== 12) {
    throw new RuntimeException('PACK owner pure payer test count changed');
}
echo "UC087 PACK payer XML and Unicode no-DB: {$passes}/12 PASS\n";
