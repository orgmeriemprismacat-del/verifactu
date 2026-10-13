<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\GroupParticipantSupplementalInvoiceService;
use Prisma\Sif\Service\GroupParticipantRemovalCanonicalBridge;
use Prisma\Sif\Exception\SifException;

$service = (new ReflectionClass(GroupParticipantSupplementalInvoiceService::class))->newInstanceWithoutConstructor();
$money = new ReflectionMethod($service, 'money');
$cents = new ReflectionMethod($service, 'cents');
$bridge = new GroupParticipantRemovalCanonicalBridge();
$format = new ReflectionMethod($bridge, 'amount');
$checks = 0;
foreach (['0'=>'0.00', '1.2'=>'1.20', '9999999999.99'=>'9999999999.99', '-1.20'=>'-1.20'] as $input=>$expected) {
    $actual = $money->invoke($service, (string) $input);
    if ($actual !== $expected) throw new RuntimeException('Exact monetary normalization failed');
    $checks++;
}
foreach (['1.005', '1e2', 'NaN', '1,20', '', '10000000000.00', 1.005, null] as $input) {
    try {
        $money->invoke($service, $input);
        throw new RuntimeException('Invalid monetary input was accepted');
    } catch (SifException $e) {
        if ($e->getCode() !== 422) throw $e;
        $checks++;
    }
}
if ($cents->invoke($service, '9999999999.99') !== 999999999999) throw new RuntimeException('Cents lost precision');
$checks++;
if ($format->invoke($bridge, 999999999999) !== '9999999999.99') throw new RuntimeException('Bridge amount lost precision');
$checks++;
echo "PASS: {$checks} UC016 monetary checks; no DB\n";
