<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/inc/Uc091GroupTierQuotePolicy.php';

$passed = 0; $failed = [];
$test = static function (string $name, callable $body) use (&$passed, &$failed): void {
    try { $body(); ++$passed; } catch (Throwable $e) { $failed[] = $name . ': ' . $e->getMessage(); }
};
$assert = static function (bool $condition): void { if (!$condition) throw new RuntimeException('Assertion failed'); };
$reject = static function (callable $body): void {
    try { $body(); } catch (DomainException|InvalidArgumentException $e) {return;}
    throw new RuntimeException('Expected a fail-closed quote rejection');
};
$quote = static function (mixed $max, int $members=3, string $price='90.00'): array {
    return Uc091GroupTierQuotePolicy::resolve(12, $members, '120.00', '2026-01-01', null, [[
        'ID_PREU' => 12, 'NUM_ALUMN_MIN' => 3, 'NUM_ALUMN_MAX' => $max,
        'PREU' => $price, 'DATAI' => '2026-01-01', 'DATAF' => null
    ]], '2026-10-24 18:00:00');
};
foreach ([null, '', 0, '0'] as $i => $max) {
    $test('legacy-open-upper-' . $i, static function () use ($quote, $max, $assert): void {
        $result=$quote($max,999);
        $assert($result['pricing']['tier_max'] === null);
        $assert($result['group_total'] === '89910.00');
    });
}
$test('bounded-tier-in-range', static function () use ($quote, $assert):void {
    $assert($quote(4,4)['group_total'] === '360.00');
});
$test('bounded-tier-out-of-range', static fn() => $reject(static fn() => $quote(4,5)));
$test('positive-max-below-min', static fn() => $reject(static fn() => $quote(2,3)));
$test('negative-max', static fn() => $reject(static fn() => $quote('-1',3)));
$test('subcent-price', static fn() => $reject(static fn() => $quote(0,3,'90.001')));
$test('more-than-base', static fn() => $reject(static fn() => $quote(0,3,'120.01')));
$test('less-than-three-not-in-tier', static fn() => $reject(static fn() => $quote(0,2)));
$test('large-group-bound-rejected', static fn() => $reject(static fn() => $quote(0,2001)));
$test('no-ambiguous-overlap-zero-null', static function () use ($reject):void {
    $rows=[];foreach ([0,null] as $max) $rows[]=['ID_PREU'=>12,'NUM_ALUMN_MIN'=>3,
        'NUM_ALUMN_MAX'=>$max,'PREU'=>'90.00','DATAI'=>'2026-01-01','DATAF'=>null];
    $reject(static fn() => Uc091GroupTierQuotePolicy::resolve(12,3,'120.00','2026-01-01',null,$rows,'2026-10-24 18:00:00'));
});
echo json_encode(['scope'=>'UC091_LEGACY_GROUP_OPEN_END','passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,'mysql'=>'NOT_EXECUTED'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
