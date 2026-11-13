<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc029CourseCreditHandoff;

$fixture = [
    'command_id' => '123e4567-e89b-42d3-a456-426614174000',
    'id_insc' => 200001,
    'idpag' => 610018,
    'uuid_factura' => '123e4567-e89b-42d3-a456-426614174001',
    'uuid_credit' => '123e4567-e89b-42d3-a456-426614174002',
    'uuid_payment' => '123e4567-e89b-42d3-a456-426614174003',
    'amount' => '20.00',
    'pending' => '70.00',
];
$passed = 0;
$ok = static function (bool $good, string $label) use (&$passed): void {
    if (!$good) throw new RuntimeException('FAIL ' . $label);
    $passed++;
};
$reject = static function (array $args, string $label) use ($ok): void {
    try {
        Uc029CourseCreditHandoff::normalize($args);
    } catch (SifException $e) {
        $ok(true, $label);
        return;
    }
    throw new RuntimeException('FAIL expected rejection: ' . $label);
};

$r = Uc029CourseCreditHandoff::normalize($fixture);
$ok($r['amount']==='20.00', 'credit amount exact');
$ok($r['pending']==='70.00', 'pending exact');
$ok($r['id_insc']===200001, 'enrollment frozen');
$ok($r['idpag']===610018, 'IDPAG frozen');
$ok($r['command_id']===$fixture['command_id'], 'recovery UUID exact');
$zero = Uc029CourseCreditHandoff::normalize(array_replace($fixture, ['pending'=>'0']));
$ok($zero['pending']==='0.00', 'full credit has no Redsys order');
$reject(array_replace($fixture,['idpag'=>0]), 'zero IDPAG');
$reject(array_replace($fixture,['idpag'=>'0610018']), 'IDPAG leading zero');
$reject(array_replace($fixture,['idpag'=>610018.0]), 'IDPAG float');
$reject(array_replace($fixture,['amount'=>'0']), 'zero compensation');
$reject(array_replace($fixture,['amount'=>'-1.00']), 'negative compensation');
$reject(array_replace($fixture,['amount'=>'2e1']), 'exponential amount');
$reject(array_replace($fixture,['amount'=>'20.001']), 'too many decimals');
$reject(array_replace($fixture,['pending'=>'-0.01']), 'negative pending');
$reject(array_replace($fixture,['command_id'=>'invalid']), 'command invalid');
$reject(array_replace($fixture,['uuid_factura'=>'00000000-0000-0000-0000-000000000000']), 'UUID variant invalid');
$reject(array_replace($fixture,['uuid_payment'=>'']), 'payment missing');
echo "UC029 durable fiscal/Web handoff: {$passed}/{$passed} PASS\n";
