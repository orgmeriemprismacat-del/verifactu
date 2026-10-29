<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountLineDeltaPreview.php';

use Prisma\Sif\Service\LateDiscountLineDeltaPreview;

$subject = new LateDiscountLineDeltaPreview();
$passes = 0;
$check = static function (bool $ok, string $label) use (&$passes): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    ++$passes;
};
$reject = static function (array $lines, string $label) use ($subject, $check): void {
    try { $subject->preview($lines); }
    catch (InvalidArgumentException) { $check(true, $label); return; }
    $check(false, $label);
};
$line = static fn (string $id, int $insc, string $base, string $old, string $new): array => [
    'line_ref' => $id, 'id_insc' => $insc, 'base' => $base,
    'discount_before' => $old, 'discount_after' => $new,
];
$single = [$line('L-1', 41, '100.00', '10.00', '30.00')];
$original = serialize($single);
$p = $subject->preview($single);
$check($p['candidate_reduction_cents'] === 2000, 'exact line reduction');
$check($p['lines'][0]['net_before_cents'] === 9000 && $p['lines'][0]['net_after_cents'] === 7000, 'net snapshots');
$check($p['state'] === 'REVIEW_REQUIRED' && $p['money_action'] === 'NOT_AUTHORIZED'
    && $p['fiscal_action'] === 'UNCLASSIFIED', 'no fiscal/refund automation');
$check(serialize($single) === $original, 'no input mutation');
$two = $subject->preview([
    $line('PACK:C1', 41, '100.00', '0.00', '25.00'),
    $line('PACK:C2', 42, '70.00', '5.00', '15.00'),
]);
$check($two['candidate_reduction_cents'] === 3500 && count($two['lines']) === 2, 'pack individual component deltas');
$check($two['lines'][1]['id_insc'] === 42 && $two['lines'][1]['candidate_reduction_cents'] === 1000, 'participant attribution');
$noChange = $subject->preview([$line('L-1', 41, '0.00', '0.00', '0.00')]);
$check($noChange['state'] === 'NO_CHANGE' && $noChange['candidate_reduction_cents'] === 0, 'no-change zero');
$check($subject->preview([$line('L-1', 41, '999999999.99', '0.00', '1.00')])['candidate_reduction_cents'] === 100, 'bounded high precision');
$reject([], 'empty lines');
$reject(array_fill(0, 201, $single[0]), 'line cap');
$reject([$single[0], $single[0]], 'duplicate source line');
$reject([$line('L-1', 0, '100.00', '0.00', '1.00')], 'no enrollment');
$reject([$line('L-1', 41, '100.00', '20.00', '10.00')], 'increasing price');
$reject([$line('L-1', 41, '100.00', '0.00', '100.01')], 'exceeds base');
$reject([$line('L-1', 41, '100.00', '101.00', '101.00')], 'invalid frozen baseline');
$reject([$line('L-1', 41, '-5.00', '0.00', '0.00')], 'negative amount');
$reject([$line('L-1', 41, '100.0', '0.00', '5.00')], 'fractional precision');
$reject([$line('L-1', 41, '01.00', '0.00', '1.00')], 'ambiguous format');
$reject([$line('L-1', 41, '1000000000.00', '0.00', '1.00')], 'overflow bound');
$reject([['line_ref'=>'L-1','id_insc'=>41,'base'=>100.0,'discount_before'=>'0.00','discount_after'=>'5.00']], 'float amount');
$reject([$line('GROUP', 41, '100.00', '0.00', '5.00'), $line('GROUP', 42, '100.00', '0.00', '5.00')], 'group aggregate cannot duplicate key');
echo "UC090 pure candidate delta: {$passes} PASS / 0 FAIL\n";
