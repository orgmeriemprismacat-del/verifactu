<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GiftHistoricalNotificationRecoveryService as Recovery;

// Exercise the actual pure policy method without constructing PDO repositories.
$reflection = new ReflectionClass(Recovery::class);
$service = $reflection->newInstanceWithoutConstructor();
$build = $reflection->getMethod('replacementMessage');
$checks = 0;
$check = static function (bool $valid, string $label) use (&$checks): void {
    if (!$valid) {
        throw new RuntimeException('UC018 recovery policy failed: ' . $label);
    }
    ++$checks;
};
$deny = static function (array $row, string $label) use ($build, $service, $check): void {
    try {
        $build->invoke($service, $row);
    } catch (SifException $exception) {
        $check($exception->getCode() === 409, $label);
        return;
    }
    throw new RuntimeException('UC018 recovery policy accepted: ' . $label);
};
$cases = [
    'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY' => ['inscripcions@prisma.cat', 'inscripcions@formacio.prisma.cat'],
    'GIFT_REDEEM_SECRETARY_CONFIRMATION' => ['inscripcions@prisma.cat', 'inscripcions@formacio.prisma.cat'],
    'GIFT_REDEEM_RESGUARD_PRIMARY' => ['resguard.secretaria@prisma.cat', 'resguard.secretaria@formacio.prisma.cat'],
    'GIFT_REDEEM_RESGUARD_SECONDARY' => ['resguard.secretaria@prisma.cat', 'resguard.secretaria@formacio.prisma.cat'],
];
foreach ($cases as $code => [$old, $current]) {
    $payload = [
        'enrollment_id' => 2147483647,
        'uuid_operation' => '11111111-1111-4111-8111-111111111111',
        'uuid_entitlement' => '22222222-2222-4222-8222-222222222222',
        'bundle_version' => '2',
        'message_code' => $code,
    ];
    $scope = sprintf('ENT:%s|INSC:%d|MSG:%s', $payload['uuid_entitlement'], $payload['enrollment_id'], $code);
    $row = [
        'TEMPLATE_CODE' => $code,
        'TEMPLATE_VERSION' => '1',
        'RECIPIENT_TYPE' => 'EMAIL',
        'RECIPIENT_HASH' => hash('sha256', $old),
        'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
        'IDEMPOTENCY_KEY' => 'GIFT_MAIL|' . $scope . '|V1',
        'CORRELATION_ID' => 'UC018-MAIL|' . $scope,
        'UUID_FACTURA' => null,
        'UUID_PAYMENT' => null,
    ];
    $result = $build->invoke($service, $row);
    $check(Recovery::addresses($code) === [$old, $current], 'approved address map');
    $check($result['recipient_hash'] === hash('sha256', $current), 'current hash');
    $check($result['idempotency_key'] === $row['IDEMPOTENCY_KEY'] . '|RCPT2', 'stable replacement key');
    $check(strlen($result['idempotency_key']) <= 140 && strlen($result['correlation_id']) <= 120, 'schema lengths');
    $check($result['payload'] === $payload && $result['template_version'] === '1', 'preserve payload and template');
    $check($build->invoke($service, $row) === $result, 'determinism');
    foreach ([
        'RECIPIENT_HASH' => hash('sha256', $current),
        'TEMPLATE_VERSION' => '2',
        'RECIPIENT_TYPE' => 'SMS',
        'UUID_PAYMENT' => $payload['uuid_operation'],
        'UUID_FACTURA' => $payload['uuid_operation'],
        'IDEMPOTENCY_KEY' => $row['IDEMPOTENCY_KEY'] . '|RCPT2',
        'CORRELATION_ID' => 'other-correlation',
    ] as $field => $value) {
        $deny(array_replace($row, [$field => $value]), 'reject changed ' . $field);
    }
    foreach ([
        'enrollment_id' => '2147483647',
        'uuid_operation' => 'invalid',
        'uuid_entitlement' => 'invalid',
        'bundle_version' => '1',
        'message_code' => 'OTHER',
        'extra' => 'not-authorized',
    ] as $field => $value) {
        $deny(array_replace($row, ['PAYLOAD_JSON' => json_encode(array_replace($payload, [$field => $value]), JSON_THROW_ON_ERROR)]), 'reject changed payload ' . $field);
    }
}
foreach (['GIFT_REDEEM_STUDENT_CONFIRMATION', 'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL', 'GIFT_PAYMENT_CONFIRMED', 'GIFT_RESERVATION_INTERNAL_CONFIRMATION'] as $code) {
    $check(Recovery::addresses($code) === null, 'exclude other message types');
}
echo "$checks PASS / 0 FAIL\n";
