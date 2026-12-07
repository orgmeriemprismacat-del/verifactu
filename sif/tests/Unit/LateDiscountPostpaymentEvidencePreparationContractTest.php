<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountPostpaymentEvidencePreparationService.php';

use Prisma\Sif\Service\LateDiscountPostpaymentEvidencePreparationService;

$passes = 0;
$assert = static function (bool $condition, string $label) use (&$passes): void {
    if (!$condition) throw new RuntimeException('UC090 preparation contract: ' . $label);
    ++$passes;
};
$rejected = static function (callable $execute, string $label) use ($assert): void {
    try { $execute(); } catch (DomainException|LogicException $error) { $assert(true,$label); return; }
    throw new RuntimeException('UC090 expected rejection: '.$label);
};
$utc = new ReflectionMethod(LateDiscountPostpaymentEvidencePreparationService::class, 'utc');
$time = $utc->invoke(null, '2026-10-26 13:00:00');
$assert($time->format('Y-m-d H:i:s') === '2026-10-26 13:00:00', 'canonical UTC');
$assert($time->getTimezone()->getName() === 'UTC', 'UTC timezone');
$rejected(static fn()=> $utc->invoke(null, '2026-02-31 13:00:00'), 'calendar invalid');
$rejected(static fn()=> $utc->invoke(null, '2026-10-26T13:00:00'), 'ISO ambiguous time rejected');
$rejected(static fn()=> $utc->invoke(null, '2026-10-26 13:00:00+02:00'), 'offset must not be guessed');
$rule = ['max_retroactive_days' => 30];
$gate = new ReflectionMethod(LateDiscountPostpaymentEvidencePreparationService::class, 'afterPaymentWithinRule');
$charge = $utc->invoke(null, '2026-10-01 12:00:00');
$approved = $utc->invoke(null, '2026-10-15 12:00:00');
$gate->invoke(null,$approved,$charge,$rule);
$assert(true,'retroactive valid date');
$rejected(static fn()=> $gate->invoke(null,$charge,$charge,$rule), 'not after original CHARGE');
$late = $utc->invoke(null, '2026-11-01 12:00:00');
$rejected(static fn()=> $gate->invoke(null,$late,$charge,$rule), 'over 30 days not authorized');
$rejected(static fn()=> $gate->invoke(null,$approved,$charge,['max_retroactive_days'=>0]), 'no permissive zero policy');
$rejected(static fn()=> $gate->invoke(null,$approved,$charge,['max_retroactive_days'=>null]), 'no missing retroactivity');
$rejected(static fn()=> $gate->invoke(null,$approved,$charge,['max_retroactive_days'=>'30']), 'integer policy required');
$rejected(static fn()=> $gate->invoke(null,$approved,$charge,['max_retroactive_days'=>5000]), 'bounded retroactive window');
$now = new DateTimeImmutable('+3 days',new DateTimeZone('UTC'));
$rejected(static fn()=> $gate->invoke(null,$now,$charge,['max_retroactive_days'=>3650]), 'future approval blocked');
$assert($passes===13,'all date and rule invariants');
echo "$passes PASS / 0 FAIL\n";
