<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/CourseChangeReasonProjector.php';

$base = [
    'status' => 'COMPLETED',
    'uuid_event' => '550e8400-e29b-41d4-a716-446655440000',
    'source_enrollment_id' => 21,
    'target_enrollment_id' => 57,
    'reason' => 'Canvi sol·licitat per l’alumne',
    'actor_id' => 'secretaria',
    'correlation_id' => 'UC071:550e8400-e29b-41d4-a716-446655440000',
];
$assertions = 0;
$expectedFailure = static function (array $changes) use ($base, &$assertions): void {
    try {
        CourseChangeReasonProjector::normalize(array_replace($base, $changes));
        throw new RuntimeException('Expected validation to fail');
    } catch (DomainException $e) {
        $assertions++;
    }
};
$row = CourseChangeReasonProjector::normalize($base);
if ($row['uuid'] !== $base['uuid_event'] || $row['source'] !== 21 || $row['target'] !== 57
    || $row['reason_code'] !== null) {
    throw new RuntimeException('Unexpected normalized SIF event');
}
$assertions++;
$row = CourseChangeReasonProjector::normalize(array_replace($base, [
    'uuid_event' => strtoupper($base['uuid_event']), 'reason_code' => 'ADMIN_REQUEST',
]));
if ($row['uuid'] !== $base['uuid_event'] || $row['reason_code'] !== 'ADMIN_REQUEST') {
    throw new RuntimeException('Uppercase UUID or optional reason code normalization failed');
}
$assertions++;
$expectedFailure(['status' => 'FISCAL_PENDING']);
$expectedFailure(['status' => 'ACADEMIC_PENDING']);
$expectedFailure(['uuid_event' => 'invalid']);
$expectedFailure(['source_enrollment_id' => 0]);
$expectedFailure(['target_enrollment_id' => 21]);
$expectedFailure(['target_enrollment_id' => null]);
$expectedFailure(['reason' => '  ']);
$expectedFailure(['reason' => str_repeat('A', 501)]);
$expectedFailure(['actor_id' => '']);
$expectedFailure(['actor_id' => str_repeat('A', 101)]);
$expectedFailure(['correlation_id' => '']);
$expectedFailure(['correlation_id' => str_repeat('A', 121)]);
$expectedFailure(['reason_code' => str_repeat('A', 61)]);
echo "PASS: {$assertions} non-DB UC-071 projection contract checks\n";
