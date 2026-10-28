<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/autoload.php';
require_once __DIR__ . '/../../src/Domain/DecimalAmount.php';
require_once __DIR__ . '/../../src/Exception/SifException.php';
require_once __DIR__ . '/../../src/Service/CreditBalancePayloadBuilder.php';
require_once __DIR__ . '/../../src/Service/CreditBalanceService.php';

use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;

$passes = 0;
$check = static function (bool $truth, string $message) use (&$passes): void {
    if (!$truth) throw new RuntimeException('UC090 exact-credit FAIL: ' . $message);
    ++$passes;
};
$reject = static function (callable $call, string $message) use ($check): void {
    try {
        $call();
    } catch (Throwable) {
        $check(true, $message);
        return;
    }
    throw new RuntimeException('UC090 exact-credit expected rejection: ' . $message);
};
$builder = new CreditBalancePayloadBuilder();
$payload = static fn(mixed $money): array => $builder->forCreditBalance([
    'holder_type' => 'PERSON',
    'holder_name' => 'Test recipient',
    'source_type' => 'UC090',
    'amount' => $money,
]);
foreach ([
    ['0.01','0.01'], ['0.29','0.29'], ['1.00','1.00'],
    ['0.30','0.30'], ['13.20','13.20'], ['10000000.01','10000000.01'],
    [1,'1.00'], ['21','21.00'], ['21.2','21.20'], ['01.25','1.25'],
] as [$in, $want]) {
    $actual = $payload($in);
    $check($actual['amount'] === $want, 'exact normalized amount for ' . (string)$in);
}
foreach ([0,'0','0.00','-0.01','-100', '1.009','1.005', '1e2', 0.29, 1.0, INF, [], new stdClass()] as $invalid) {
    $reject(static fn()=> $payload($invalid), 'reject invalid/rounded amount');
}
$service = (new ReflectionClass(CreditBalanceService::class))->newInstanceWithoutConstructor();
$cents = new ReflectionMethod(CreditBalanceService::class, 'cents');
$amount = new ReflectionMethod(CreditBalanceService::class, 'amount');
$replay = new ReflectionMethod(CreditBalanceService::class, 'existingCreditResult');
$check($cents->invoke($service, '0.29') === 29, 'cents 29');
$check($cents->invoke($service, '20.99') === 2099, 'cents 2099');
$check($cents->invoke($service, '10000000.01') === 1000000001, 'large exact cents');
$check($amount->invoke($service, 29) === '0.29', 'format 29');
$check($amount->invoke($service, 2099) === '20.99', 'format 2099');
$check($amount->invoke($service, 1000000001) === '10000000.01', 'format large exact cents');
$reject(static fn()=> $cents->invoke($service, '0.009'), 'no 3-place conversion for balance');
$existing = ['UUID_CREDIT'=>'77777777-7777-4777-8777-777777777777',
    'IMPORT_DISPONIBLE'=>'10000000.01','ESTAT'=>'ACTIVE'];
$r = $replay->invoke($service, $existing, true);
$check($r['import_disponible'] === '10000000.01', 'idempotent replay amount preserved');
$check($r['idempotency_reused'] === true, 'replay indicator retained');
$check($r['uuid_credit'] === $existing['UUID_CREDIT'], 'replay credit remains same');
$existing['IMPORT_DISPONIBLE'] = '1.009';
$reject(static fn()=> $replay->invoke($service, $existing, true), 'invalid replay precision rejected');

echo "{$passes} PASS / 0 FAIL\n";
