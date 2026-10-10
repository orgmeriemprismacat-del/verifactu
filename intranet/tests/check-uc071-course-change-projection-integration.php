<?php
declare(strict_types=1);
/** Static-only coverage of the staged UC-071 integration. No DB or network. */
$root = dirname(__DIR__);
$staged = file_get_contents($root . '/ajax/alumnes/realitzarCanviCurs_CanviCurs.php');
$projector = file_get_contents($root . '/CourseChangeReasonProjector.php');
$old = file_get_contents(dirname($root) . '/codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php');
$sif = file_get_contents(dirname($root) . '/sif/src/Service/CourseChangeCommandService.php');
$economic = file_get_contents(dirname($root) . '/sif/src/Service/CourseChangeEconomicExecutionService.php');
$schemaGate = file_get_contents($root . '/database/diagnostics/2026_10_11_intra_dev_course_change_schema_state_gate_readonly.sql');
if (!is_string($staged) || !is_string($projector) || !is_string($old) || !is_string($sif)
    || !is_string($economic) || !is_string($schemaGate)) {
    throw new RuntimeException('UC071 required source files not available');
}
// Pin the reviewed legacy baseline. If it changes, re-audit the overlay.
$baseBlob = sha1('blob ' . strlen($old) . chr(0) . $old);
if ($baseBlob !== '9230ed71caee0e2a307fa32394cc0c250dede2c6') {
    throw new RuntimeException('Legacy UC071 baseline changed: rebase the staged endpoint');
}
$required = [
    "if (\$status === 'COMPLETED')",
    "if (\$economicCourseStatus === 'COMPLETED')",
    "strtoupper((string) (\$completed['status'] ?? '')) !== 'COMPLETED'",
    "SIF_COURSE_CHANGE_ORCHESTRATOR_ENABLED",
    "LegacyInvoiceMutationAuthorization::assertCanEdit",
    "csrf_alumnes_lifecycle",
    "POST_COMPLETION_INTRA_REASON_FAILURE",
];
foreach ($required as $token) {
    if (!str_contains($staged, $token)) {
        throw new RuntimeException('UC071 staged endpoint missing: ' . $token);
    }
}
if (substr_count($staged, 'projectLegacyCourseChangeReasonAfterSifComplete(') !== 4) {
    // One declaration plus three calls.
    throw new RuntimeException('UC071 stage must project on all three completed paths');
}
if (!str_contains($projector, 'ON DUPLICATE KEY UPDATE ID = LAST_INSERT_ID(ID)')
    || !str_contains($projector, 'FOR UPDATE')
    || !str_contains($projector, 'SIF_UUID_EVENT')) {
    throw new RuntimeException('UC071 idempotency and conflict check missing');
}
if (!str_contains($staged, "['administrative_reason_context'] ?? null")
    || !str_contains($staged, "['initiator_actor_id'] ?? ''")
    || !str_contains($staged, "hash_equals(\$canonicalReason, trim(\$reason))")
    || !str_contains($staged, "'actor_id' => \$initiatorActorId")) {
    throw new RuntimeException('UC071 staged endpoint does not use original SIF reason/actor');
}
if (!str_contains($sif, "\$result['administrative_reason_context']")
    || !str_contains($sif, "'initiator_actor_id' => (string) \$row['ACTOR_ID']")
    || !str_contains($sif, "'reason' => (string) \$row['REASON']")
    || !str_contains($sif, 'bool $includePrivateReason = false')
    || substr_count($sif, 'this->statusResult($uuid, true, true)') < 2
    || substr_count($sif, 'this->statusResult($uuid, false, true)') < 2) {
    throw new RuntimeException('SIF private write-response administrative context contract missing');
}
if (!str_contains($economic, "'administrative_reason_context' => [")
    || !str_contains($economic, "'source_enrollment_id' => (int) \$event['SOURCE_ENROLLMENT_ID']")) {
    throw new RuntimeException('SIF economic COMPLETED idempotent replay lacks canonical reason/actor');
}
if (!str_contains($schemaGate, 'STOP_PARTIAL_OR_UNRECOGNIZED_SCHEMA')
    || !str_contains($schemaGate, 'CANDIDATE_GREENFIELD_RUN_NAMED_POSTFLIGHT')
    || !str_contains($schemaGate, 'information_schema')
    || preg_match('/^\\s*(?:ALTER|DROP|TRUNCATE|INSERT|UPDATE|DELETE|REPLACE|CREATE)\\s+/im', $schemaGate)) {
    throw new RuntimeException('intra_dev schema diagnostic must be read-only and fail closed');
}
if (str_contains($old, 'POST_COMPLETION_INTRA_REASON_FAILURE')
    || str_contains($old, "require_once ('../../CourseChangeReasonProjector.php');")) {
    throw new RuntimeException('Comparison copy unexpectedly contains the staged integration');
}
echo "PASS: UC071 staged endpoint has three post-COMPLETED projection paths; comparison source preserved\n";
