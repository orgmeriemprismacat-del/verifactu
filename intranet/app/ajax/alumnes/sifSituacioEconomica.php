<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$root = dirname(__DIR__, 3);
require_once $root . '/app/DevStudentAjaxReadContext.php';
$stage = 'BOUNDARY';
try {
    if (getenv('SIF_UC042_ECONOMIC_UI_ENABLED') !== '1') throw new RuntimeException('FEATURE_NOT_READY', 503);
    [, $actor, $roles] = DevStudentAjaxReadContext::open('SIF_STUDENT_ECONOMIC_READ_ENABLED', 'sifSituacioEconomica.php');
    $stage = 'INPUT';
    $payload = DevStudentAjaxReadContext::jsonBody();
    if (array_diff(array_keys($payload), ['id_insc','correlation_id']) !== []) {
        throw new RuntimeException('UNEXPECTED_FIELDS', 422);
    }
    $id = DevStudentAjaxReadContext::id($payload['id_insc'] ?? null);
    $correlation = $payload['correlation_id'] ?? null;
    $correlationLength = is_string($correlation) ? preg_match_all('/./us', $correlation) : false;
    if ($correlation !== null && ($correlationLength === false || $correlationLength > 120)) {
        throw new RuntimeException('INVALID_CORRELATION', 422);
    }
    $stage = 'SIF_TRANSPORT';
    require_once $root . '/app/SifInternalApiClient.php';
    DevStudentAjaxReadContext::upstream(
        SifInternalApiClient::forStudentConsultation()->viewStudentEconomics($actor, $roles, $id, $correlation, fromStudentConsultation: true),
        'UC042'
    );
} catch (Throwable $error) {
    DevStudentAjaxReadContext::error($error, 'UC042', $stage);
}
