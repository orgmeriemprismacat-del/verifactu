<?php
declare(strict_types=1);
// UC-1764: pure UI masking. No DB, network, SMTP, payment or fiscal side effects.
require dirname(__DIR__) . '/src/Service/PaymentAccessEmailMask.php';
use Prisma\Sif\Service\PaymentAccessEmailMask;
$cases = [
    'meriem.abjil@exemple.cat' => 'mer****@exemple.cat',
    'ana+prova@exemple.cat' => 'ana****@exemple.cat',
    'abc@exemple.cat' => 'ab****@exemple.cat',
    'ab@exemple.cat' => 'a****@exemple.cat',
    'a@exemple.cat' => '****@exemple.cat',
];
foreach ($cases as $actual => $expected) {
    if (PaymentAccessEmailMask::forDisplay($actual) !== $expected) {
        throw new RuntimeException('Masking policy mismatch');
    }
}
foreach (['', 'invalid', '@example.cat', 'abc@', "x\r\n@example.cat"] as $invalid) {
    try { PaymentAccessEmailMask::forDisplay($invalid); }
    catch (InvalidArgumentException) { continue; }
    throw new RuntimeException('Invalid SMTP destination was not rejected');
}
echo "UC1764_MASKED_DESTINATION_OK\n";
