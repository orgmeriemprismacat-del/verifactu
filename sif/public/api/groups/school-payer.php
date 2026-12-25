<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\GroupSchoolAdministrativeDecision;
use Prisma\Sif\Service\GroupSchoolPayerTakeoverCommitService;
use Prisma\Sif\Service\GroupSchoolTakeoverPreviewService;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\SharedReceiptRuntimePolicy;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
try {
    if (getenv('SIF_GROUP_SCHOOL_ADMIN_ENABLED') !== '1'
        || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)) {
        throw SifException::unavailable('School payer administration is disabled');
    }
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '' || strlen($raw) > 8192) {
        throw SifException::validation('Invalid school administration request');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
    $internal = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''), (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST',
        (string) (getenv('SIF_INTERNAL_GROUP_SCHOOL_ADMIN_SIGNED_PATH')
            ?: '/api/groups/school-payer.php'));
    $allowed = array_filter(array_map(
        static fn ($role): string => strtoupper(trim((string) $role)),
        (array) (($config['payment_link_revocation'] ?? [])['write_roles'] ?? [])
    ));
    $roles = array_map('strtoupper', (array) ($actor['roles'] ?? []));
    if ($allowed === [] || array_intersect($allowed, $roles) === []
        || in_array('PAYMENT_CHANNEL', $roles, true)) {
        throw SifException::forbidden('Authenticated finance authority required');
    }
    $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !is_string($data['uuid_operation'] ?? null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $data['uuid_operation']) !== 1
        || !is_int($data['idpag'] ?? null) || $data['idpag'] < 1
        || !in_array($data['action'] ?? null, ['preview', 'commit', 'history'], true)) {
        throw SifException::validation('Invalid original group administration scope');
    }
    $keys = ['action', 'uuid_operation', 'idpag'];
    if ($data['action'] !== 'history') {
        $keys[] = 'decision';
    }
    if ($data['action'] === 'commit') {
        $keys[] = 'expected_snapshot_sha256';
    }
    if (array_diff(array_keys($data), $keys) !== [] || array_diff($keys, array_keys($data)) !== []) {
        throw SifException::validation('Unexpected school administration fields');
    }
    if ($data['action'] === 'history') {
        $stmt = $db->prepare(
            'SELECT SCHOOL_PARTY_REF, AUTHORIZATION_REF, AUTHORIZED_ACTOR,
                    EVIDENCE_SHA256, DECISION_VERSION, FISCAL_RECIPIENT_MODE,
                    ORIGINAL_SNAPSHOT_SHA256, ASSUMED_OUTSTANDING,
                    HISTORIC_CONFIRMED_CHARGES, PARTICIPANTS_JSON,
                    ADMINISTRATIVE_DECISION_JSON, STATUS, COMMITTED_AT
             FROM group_school_payer_assumption WHERE UUID_OPERATION = ? AND IDPAG = ?'
        );
        $stmt->execute([$data['uuid_operation'], $data['idpag']]);
        $saved = $stmt->fetch(PDO::FETCH_ASSOC);
        $result = [
            'uuid_operation' => $data['uuid_operation'], 'idpag' => $data['idpag'],
            'read_only' => true, 'history' => $saved === false ? [] : [$saved],
            'amounts_are_original_snapshot' => true,
            'can_start_redsys' => false, 'can_issue_new_school_invoice' => false,
        ];
    } else {
        if (!is_array($data['decision'])) {
            throw SifException::validation('Recorded school decision is required');
        }
        $decision = (new GroupSchoolAdministrativeDecision())->fromRequest(
            $data['decision'], (string) $actor['actor_id']
        );
        if ($data['action']==='preview') {
            $result=(new GroupSchoolTakeoverPreviewService())->inspect($db,$data['uuid_operation'],$data['idpag'],$decision);
        } else {
            $commit=static fn():array=>(new GroupSchoolPayerTakeoverCommitService())->commit(
                $db,$data['uuid_operation'],$data['idpag'],$decision,
                is_string($data['expected_snapshot_sha256'])?$data['expected_snapshot_sha256']:'');
            if (getenv('SIF_ENV')==='development' && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
                $web=ConnectionFactory::makeLegacy($config);
                $result=\Prisma\Sif\Service\CourseCancellationIngressFence::withIdpag($db,$web,$data['idpag'],$commit);
            } else $result=$commit();
        }
    }
    JsonResponse::send(['ok' => true, 'result' => $result]);
} catch (Throwable $error) {
    if ($error instanceof JsonException) {
        JsonResponse::send(['ok' => false, 'error' => 'Invalid JSON request'], 422);
    } elseif ($error instanceof SifException) {
        JsonResponse::fromThrowable($error);
    } else {
        JsonResponse::send(['ok' => false, 'error' => 'School payer administration unavailable'], 503);
    }
}
