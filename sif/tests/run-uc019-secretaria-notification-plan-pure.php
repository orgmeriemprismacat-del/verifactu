<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocSecretaryNotificationPlan;

$plan = new UsocSecretaryNotificationPlan();
$pass = 0;
$eq = static function (mixed $want, mixed $got, string $label) use (&$pass): void {
    if ($want !== $got) throw new RuntimeException('FAIL: ' . $label);
    ++$pass;
};
$reject = static function (callable $callback, string $label) use (&$pass): void {
    try {
        $callback();
    } catch (SifException $exception) {
        if (!in_array($exception->getCode(), [409, 422], true)) throw $exception;
        ++$pass;
        return;
    }
    throw new RuntimeException('FAIL: ' . $label);
};
$request = '123e4567-e89b-42d3-a456-426614174000';
$student = $plan->build(
    101, 202, 'AFFILIATE_DISCOUNT', 1, 'STUDENT@example.com', $request
);
$funded = $plan->build(
    101, 202, 'ENTITY_FINANCING', 1, 'student@example.com', $request
);
$denied = $plan->build(
    101, 202, 'ENTITY_FINANCING', 2, 'student@example.com', $request,
    ['original_model' => 'ENTITY_FINANCING', 'request_id' => $request, 'entity_amount' => '0.00']
);
$eq('USOC_VALIDATION_APPROVED_ALUMNE', $student['template_code'], 'template approval');
$eq('USOC_VALIDATION_REJECTED_ALUMNE', $denied['template_code'], 'template rejection');
$eq('ALUMNE', $student['recipient_type'], 'recipient type');
$eq('v1', $student['template_version'], 'version');
$eq('PENDING_SECURE_HANDOFF', $funded['payload']['payment_link_status'], 'no direct payment URL');
$eq('PENDING_SECURE_HANDOFF', $denied['payload']['payment_link_status'], 'denied offers full student payment');
$eq($student['idempotency_key'], $funded['idempotency_key'], 'one enrollment one notification');
$eq($student['idempotency_key'], $denied['idempotency_key'], 'contradictory decision cannot send');
$eq($student['recipient_hash'], $funded['recipient_hash'], 'recipient canonical hash');
$eq(hash('sha256', 'student@example.com'), $student['recipient_hash'], 'email hash');
$eq('WEB_INSCRIPTION_EMAIL_HASH', $student['payload']['recipient_resolution'], 'server recipient');
$eq(false, $student['payload']['contains_secret_or_code'], 'no secret');
$eq(false, array_key_exists('email', $student['payload']), 'no email in payload');
$eq(false, array_key_exists('payment_url', $student['payload']), 'no raw URL in payload');
$eq($request, $student['payload']['request_id'], 'journal binding');
$eq(1, $funded['payload']['desired_valid_desc'], 'funded uses same membership decision');
foreach (['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'] as $model) {
    foreach ([1, 2] as $decision) {
        $offer = $decision === 2 ? ['original_model' => $model, 'request_id' => $request, 'entity_amount' => '0.00'] : null;
        $both = $plan->buildAll(101, 202, $model, $decision, 'student@example.com', $request, $offer);
        $eq(['ALUMNE', 'SECRETARIA'], array_keys($both), 'both original recipients');
        $eq($plan->build(101, 202, $model, $decision, 'student@example.com', $request, $offer), $both['ALUMNE'], 'historical student job unchanged');
        $eq($both['ALUMNE']['idempotency_key'] . '|RECIPIENT:SECRETARIA', $both['SECRETARIA']['idempotency_key'], 'independent receipt deduplication');
        $eq('SECRETARIA', $both['SECRETARIA']['recipient_type'], 'secretary delivery role');
        $eq(hash('sha256', UsocSecretaryNotificationPlan::SECRETARY_RECIPIENT), $both['SECRETARIA']['recipient_hash'], 'original secretary receipt address');
        $eq($both['ALUMNE']['recipient_hash'], $both['SECRETARIA']['payload']['student_recipient_hash'], 'receipt PAY access remains student-bound');
        $eq(false, isset($both['SECRETARIA']['payload']['email']), 'receipt contains no plaintext address');
    }
}
foreach ([
    [0, 202, 'AFFILIATE_DISCOUNT', 1, 'student@example.com', $request],
    [101, 0, 'ENTITY_FINANCING', 1, 'student@example.com', $request],
    [101, 202, 'WRONG', 1, 'student@example.com', $request],
    [101, 202, 'ENTITY_FINANCING', 0, 'student@example.com', $request],
    [101, 202, 'ENTITY_FINANCING', 3, 'student@example.com', $request],
    [101, 202, 'ENTITY_FINANCING', 1, 'invalid', $request],
    [101, 202, 'ENTITY_FINANCING', 1, "student@example.com\r\nBcc:evil@example.net", $request],
    [101, 202, 'ENTITY_FINANCING', 1, 'student@example.com', 'not-uuid'],
] as $args) {
    $reject(static fn () => $plan->build(...$args), 'invalid notification rejected');
}
echo "UC019 secretary notice plan: {$pass} PASS / 0 FAIL\n";
