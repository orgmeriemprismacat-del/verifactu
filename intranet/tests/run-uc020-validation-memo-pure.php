<?php

declare(strict_types=1);
require dirname(__DIR__) . '/DiscountValidationRequestMemo.php';

$memo = DiscountValidationRequestMemo::record('req-1', 'actor-1', 7, 0, 'confirmed', true);
$decision = ['tracked' => true, 'request_id' => 'req-1', 'id_insc' => 7,
    'desired_valid_desc' => 2, 'state' => 'COMMITTED', 'should_apply_legacy' => false];
$plain = DiscountValidationRequestMemo::record('req-1', 'actor-1', 7, 0, 'confirmed', false);
$cases = [
    'reclassified USOC denial still uses durable SIF decision' => [$memo, 'req-1', 'actor-1', 7, 0, $decision, true],
    'different actor blocked' => [$memo, 'req-1', 'actor-2', 7, 0, $decision, false],
    'different enrollment blocked' => [$memo, 'req-1', 'actor-1', 8, 0, $decision, false],
    'different decision blocked' => [$memo, 'req-1', 'actor-1', 7, 1, $decision, false],
    'different request key blocked' => [$memo, 'req-2', 'actor-1', 7, 0, $decision, false],
    'old string memo blocked' => ['old message', 'req-1', 'actor-1', 7, 0, $decision, false],
    'old actorless tuple blocked' => [['idInsc' => 7, 'verificat' => 0, 'message' => 'old'], 'req-1', 'actor-1', 7, 0, $decision, false],
    'pending SIF decision blocked' => [$memo, 'req-1', 'actor-1', 7, 0, array_replace($decision, ['state' => 'REQUESTED']), false],
    'lost SIF tracking blocked' => [$memo, 'req-1', 'actor-1', 7, 0, ['tracked' => false], false],
    'wrong SIF request blocked' => [$memo, 'req-1', 'actor-1', 7, 0, array_replace($decision, ['request_id' => 'req-2']), false],
    'wrong SIF enrollment blocked' => [$memo, 'req-1', 'actor-1', 7, 0, array_replace($decision, ['id_insc' => 8]), false],
    'wrong SIF decision blocked' => [$memo, 'req-1', 'actor-1', 7, 0, array_replace($decision, ['desired_valid_desc' => 1]), false],
    'legacy mutation permission blocks replay' => [$memo, 'req-1', 'actor-1', 7, 0, array_replace($decision, ['should_apply_legacy' => true]), false],
    'untracked discount retains actor binding' => [$plain, 'req-1', 'actor-1', 7, 0, ['tracked' => false], true],
    'untracked memo cannot become SIF tracked silently' => [$plain, 'req-1', 'actor-1', 7, 0, $decision, false],
    'empty actor blocked' => [$memo, 'req-1', '', 7, 0, $decision, false],
    'review required blocked' => [$memo, 'req-1', 'actor-1', 7, 0, array_replace($decision, ['state' => 'REVIEW_REQUIRED']), false],
];
$passed = 0;
foreach ($cases as $name => [$cached, $request, $actor, $id, $verified, $sif, $allowed]) {
    try {
        $message = DiscountValidationRequestMemo::replayMessage($cached, $request, $actor, $id, $verified, $sif);
        $ok = $allowed && $message === 'confirmed';
    } catch (RuntimeException $error) { $ok = !$allowed && $error->getCode() === 409; }
    echo $ok ? '[PASS] ' : '[FAIL] ', $name, PHP_EOL;
    $passed += (int) $ok;
}
echo "UC020 validation memo: {$passed}/", count($cases), " passed; no DB/SMTP", PHP_EOL;
exit($passed === count($cases) ? 0 : 1);
