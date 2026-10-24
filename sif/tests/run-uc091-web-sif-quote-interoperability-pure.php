<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {http_response_code(404); exit;}

// Real classes from both canonical channel folders, no SQL or network.
$root = dirname(__DIR__, 2);
require_once $root . '/web/inc/Uc091GroupTierQuotePolicy.php';
require_once $root . '/web/inc/Uc091GroupTierQuoteSeal.php';
require_once __DIR__ . '/../src/Service/Uc091FrozenGroupQuoteContract.php';

use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract;

$tiers = [['ID_PREU' => 33, 'NUM_ALUMN_MIN' => 3,
    'NUM_ALUMN_MAX' => 4, 'PREU' => '100.00',
    'DATAI' => '2026-01-01', 'DATAF' => null]];
$quote = Uc091GroupTierQuotePolicy::resolve(
    33, 3, '120.00', '2026-01-01', null, $tiers, '2026-10-24 15:00:00'
);
$quote['edition'] = ['course_code' => 'G01', 'year' => 2026, 'month' => '10', 'id_preu' => 33];
$quote['group_payload_sha256'] = str_repeat('f',64);
    $quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
$sealed = Uc091GroupTierQuoteSeal::seal($quote, [101,102,103]);
$items = array_map(static fn(int $id): array => [
    'inscription' => [
        'ID' => $id, 'IDPAG' => 77, 'ANY' => 2026,
        'MES' => '10', 'CURS' => 'G01',
        'IMPORT_BASE' => '120.00', 'DESC_IMPORT' => '20.00', 'TOTAL' => '100.00'
    ],
    'course' => ['ID_PREU' => 33]
], [101,102,103]);
$checks = 0;
$errors = [];
$test = static function (string $name, callable $body) use (&$checks, &$errors): void {
    try {$body(); ++$checks;} catch (Throwable $e) {$errors[] = $name . ': ' . $e->getMessage();}
};
$deny = static function (callable $body): void {
    try {$body();} catch (DomainException $e) {return;}
    throw new RuntimeException('Expected SIF rejection');
};
$verify = static fn(array $q, array $i, string $amount, string $paid, string $source)
    => Uc091FrozenGroupQuoteContract::verify($q, $i, 77, $amount, $paid, $source);

$test('accept-web-seal-in-sif', static function () use ($verify,$sealed,$items): void {
    $result = $verify($sealed,$items,'300.00','0.00','IDPAG:77|PAID_BEFORE:0');
    if ($result['quote_sha256'] !== $sealed['snapshot_sha256']) throw new RuntimeException('Digest changed');
});
$test('fraction-preserves-full-commercial-price', static function () use ($verify,$sealed,$items): void {
    $result = $verify($sealed,$items,'75.00','0.00','IDPAG:77|PAID_BEFORE:0');
    if ($result['commercial_total'] !== '300.00' || $result['requested_amount'] !== '75.00')
        throw new RuntimeException('Fraction changed commercial value');
});
$test('next-payment-source-id', static function () use ($verify,$sealed,$items): void {
    $result = $verify($sealed,$items,'100.00','75.00','IDPAG:77|PAID_BEFORE:7500');
    if ($result['pending_before'] !== '225.00') throw new RuntimeException('Wrong outstanding amount');
});
$test('reject-tampered-sealed-receiver', static function () use ($verify,$sealed,$items,$deny): void {
    $q = $sealed;
    $q['edition']['course_code'] = 'OTHER';
    $deny(static fn() => $verify($q,$items,'75.00','0.00','IDPAG:77|PAID_BEFORE:0'));
});
$test('reject-changed-member', static function () use ($verify,$sealed,$items,$deny): void {
    $i = $items; $i[2]['inscription']['ID'] = 104;
    $deny(static fn() => $verify($sealed,$i,'75.00','0.00','IDPAG:77|PAID_BEFORE:0'));
});
$test('reject-tariff-drift-after-seal', static function () use ($verify,$sealed,$items,$deny): void {
    $q = $sealed; $q['pricing']['unit_group_amount'] = '95.00';
    $deny(static fn() => $verify($q,$items,'75.00','0.00','IDPAG:77|PAID_BEFORE:0'));
});
$test('reject-stale-installment-event', static function () use ($verify,$sealed,$items,$deny): void {
    $deny(static fn() => $verify($sealed,$items,'100.00','75.00','IDPAG:77|PAID_BEFORE:0'));
});
$test('reject-inscription-without-original-price', static function () use ($verify,$sealed,$items,$deny): void {
    $i = $items; unset($i[0]['inscription']['IMPORT_BASE']);
    $i[0]['inscription']['A_PAGAR'] = '100.00';
    $deny(static fn() => $verify($sealed,$i,'75.00','0.00','IDPAG:77|PAID_BEFORE:0'));
});
echo json_encode(['scope'=>'UC091_WEB_SIF_INTEROPERABILITY_PURE',
    'passed'=>$checks,'failed'=>count($errors),'errors'=>$errors,
    'sql'=>'NOT_EXECUTED','redsys'=>'NOT_EXECUTED'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),PHP_EOL;
exit($errors === [] ? 0 : 1);
