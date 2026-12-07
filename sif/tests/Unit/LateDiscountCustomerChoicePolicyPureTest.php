<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountCustomerChoicePolicy.php';

use Prisma\Sif\Service\LateDiscountCustomerChoicePolicy as Policy;

$policy = new Policy();
$pass = 0;
$check = static function (bool $value, string $name) use (&$pass): void {
    if (!$value) {
        throw new RuntimeException('FAIL ' . $name);
    }
    ++$pass;
};
$reject = static function (int $surplus, ?string $choice, bool $verified, string $label) use ($policy, $check): void {
    try {
        $policy->plan($surplus, $choice, $verified);
    } catch (InvalidArgumentException|DomainException) {
        $check(true, $label);
        return;
    }
    $check(false, $label);
};
$zero = $policy->plan(0, null, false);
$check($zero['status'] === 'NO_CONFIRMED_SURPLUS', 'no overpayment');
$check($zero['financial_effect_authorized'] === false, 'no money on zero');

$pending = $policy->plan(2000, null, false);
$check($pending['status'] === 'AWAITING_CUSTOMER_CHOICE', 'pending customer choice');
$check($pending['customer_choice'] === null, 'no default choice');
$check($pending['financial_effect_authorized'] === false, 'pending never executes');

$refund = $policy->plan(2000, Policy::REFUND, true);
$credit = $policy->plan(2000, Policy::CREDIT_BALANCE, true);
$check($refund['status'] === 'CHOICE_RECORDED_PENDING_SETTLEMENT', 'refund still pending settlement');
$check($refund['customer_choice'] === Policy::REFUND, 'refund exactly recorded');
$check($credit['customer_choice'] === Policy::CREDIT_BALANCE, 'credit exactly recorded');
$check($refund['financial_effect_authorized'] === false
    && $credit['financial_effect_authorized'] === false, 'choice itself not execution');
$check($credit['surplus_cents'] === 2000, 'exact cents preserved');

$reject(-1, null, false, 'negative surplus');
$reject(0, Policy::REFUND, true, 'choice without surplus');
$reject(0, null, true, 'orphan consent on zero');
$reject(2000, Policy::REFUND, false, 'unverified refund choice');
$reject(2000, Policy::CREDIT_BALANCE, false, 'unverified credit choice');
$reject(2000, 'AUTO_REFUND', true, 'no third route');
$reject(2000, 'refund', true, 'no implicit lower-case route');
$reject(2000, null, true, 'no choice yet consent flagged');
echo "UC090 payer choice pure policy: {$pass} PASS / 0 FAIL\n";
