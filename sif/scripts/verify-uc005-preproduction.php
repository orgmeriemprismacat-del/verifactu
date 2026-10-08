<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalCorrectionSourceGuard;
use Prisma\Sif\Service\RectificationDecisionFingerprint;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$args = array_slice($argv, 1);

$originalUuid = option($args, '--original-uuid=');
$rectificationUuid = option($args, '--rectification-uuid=');
$decisionEventUuid = option($args, '--decision-event-uuid=');

$result = [
    'ok' => false,
    'scope' => 'uc-005-preproduction-evidence',
    'environment' => $environment,
    'verified_at' => (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))
        ->format(DATE_ATOM),
    'checks' => [],
];

if (!in_array($environment, ['test', 'preproduction'], true)) {
    $result['checks']['environment_is_test_or_preproduction'] = false;
    finish($result);
}
$result['checks']['environment_is_test_or_preproduction'] = true;

foreach ([
    'original_uuid_provided' => $originalUuid,
    'rectification_uuid_provided' => $rectificationUuid,
    'decision_event_uuid_provided' => $decisionEventUuid,
] as $check => $uuid) {
    $result['checks'][$check] = isUuid($uuid);
}

if (in_array(false, $result['checks'], true)) {
    $result['usage'] = 'php sif/scripts/verify-uc005-preproduction.php '
        . '--original-uuid=UUID --rectification-uuid=UUID --decision-event-uuid=UUID';
    finish($result);
}

$preflight = runJsonScript(
    [PHP_BINARY, $baseDir . '/scripts/preflight-rectification.php'],
    $baseDir
);
$result['preflight'] = [
    'exit_code' => $preflight['exit_code'],
    'ok' => ($preflight['json']['ok'] ?? false) === true,
    'failed' => array_values((array) ($preflight['json']['failed'] ?? [])),
];
$result['checks']['preflight_exit_zero'] = $preflight['exit_code'] === 0;
$result['checks']['preflight_ok'] = ($preflight['json']['ok'] ?? false) === true;

try {
    $db = ConnectionFactory::make($config);
    $result['checks']['sif_database_connectivity'] = true;

    $original = invoice($db, $originalUuid);
    $rectification = invoice($db, $rectificationUuid);

    $result['checks']['original_exists'] = is_array($original);
    $result['checks']['rectification_exists'] = is_array($rectification);

    if (!is_array($original) || !is_array($rectification)) {
        finish($result);
    }

    $result['invoice_evidence'] = [
        'original_uuid' => strtolower($originalUuid),
        'original_status' => (string) $original['ESTAT_FACTURA'],
        'original_aeat_status' => (string) $original['ESTAT_AEAT'],
        'rectification_uuid' => strtolower($rectificationUuid),
        'rectification_type' => (string) $rectification['TIPUS_FACTURA'],
        'rectification_series' => (string) $rectification['TIPUS_SERIE'],
        'rectification_aeat_status' => (string) $rectification['ESTAT_AEAT'],
    ];

    $result['checks']['original_is_rectified'] =
        strtoupper((string) $original['ESTAT_FACTURA']) === 'RECTIFIED';
    $result['checks']['original_aeat_send_state_accepted'] = in_array(
        strtoupper((string) $original['ESTAT_AEAT']),
        ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'],
        true
    );
    $result['checks']['rectification_is_r_series'] =
        strtoupper((string) $rectification['TIPUS_SERIE']) === 'R';
    $result['checks']['rectification_type_is_r1_r5'] = in_array(
        strtoupper((string) $rectification['TIPUS_FACTURA']),
        ['R1', 'R2', 'R3', 'R4', 'R5'],
        true
    );

    $issuedAt = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        (string) $rectification['DATA_EMISSIO'],
        new DateTimeZone('Europe/Madrid')
    );
    $result['checks']['rectification_year_matches_issue_date'] =
        $issuedAt instanceof DateTimeImmutable
        && (int) $rectification['ANY_FACT'] === (int) $issuedAt->format('Y')
        && str_starts_with(
            strtoupper((string) $rectification['NUM_VISIBLE']),
            'R' . $issuedAt->format('Y') . '/'
        );

    $link = one($db,
        'SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA,
                MOTIU, MODE_RECTIFICACIO
         FROM factura_rectificacio
         WHERE UUID_FACTURA_RECTIFICATIVA = ?
           AND UUID_FACTURA_RECTIFICADA = ?
         LIMIT 1',
        [$rectificationUuid, $originalUuid]
    );
    $result['checks']['rectification_link_exact'] = is_array($link);
    $result['checks']['rectification_mode_valid'] = is_array($link)
        && in_array(
            strtoupper((string) ($link['MODE_RECTIFICACIO'] ?? '')),
            ['DIFERENCIES', 'SUBSTITUCIO'],
            true
        );

    $decision = one($db,
        "SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                REASON_CODE, CHANGESET_JSON, ACTOR_TYPE, ACTOR_ROLE
         FROM sif_audit_event
         WHERE UUID_EVENT = ?
         LIMIT 1",
        [$decisionEventUuid]
    );
    $decisionChangeset = decodeJson($decision['CHANGESET_JSON'] ?? null);
    $classification = is_array($decisionChangeset)
        ? ($decisionChangeset['classification'] ?? null)
        : null;
    $correctionFingerprint = is_array($decisionChangeset)
        ? strtolower(trim((string) ($decisionChangeset['correction_fingerprint'] ?? '')))
        : '';

    $result['checks']['uc074_decision_exists'] = is_array($decision);
    $result['checks']['uc074_decision_approved'] = is_array($decision)
        && strtoupper((string) $decision['ACTION']) === 'FISCAL_CORRECTION_CLASSIFIED'
        && strtoupper((string) $decision['RESULT']) === 'SUCCEEDED'
        && strtoupper((string) $decision['RESOURCE_TYPE']) === 'FACTURA'
        && hash_equals(strtolower($originalUuid), strtolower((string) $decision['RESOURCE_ID']));
    $result['checks']['uc074_actor_is_human'] = is_array($decision)
        && strtoupper((string) ($decision['ACTOR_TYPE'] ?? '')) === 'HUMAN'
        && trim((string) ($decision['ACTOR_ROLE'] ?? '')) !== '';

    $configuredUc074Roles = array_values(array_unique(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['fiscal_correction']['write_roles'] ?? [])
    ))));
    $result['checks']['uc074_actor_role_authorized'] =
        is_array($decision)
        && in_array(
            strtoupper(trim((string) ($decision['ACTOR_ROLE'] ?? ''))),
            $configuredUc074Roles,
            true
        );

    $classificationOperational = one($db,
        "SELECT UUID_OPERATIONAL_EVENT, FISCAL_IMPACT, ECONOMIC_IMPACT,
                STATUS, REASON_CODE, UUID_FACTURA, CORRELATION_ID
         FROM operational_event
         WHERE OPERATION_TYPE = 'FISCAL_CORRECTION_CLASSIFICATION'
           AND UUID_FACTURA = ?
           AND STATUS IN ('APPROVED', 'REUSED')
         ORDER BY ID DESC
         LIMIT 1",
        [$originalUuid]
    );
    $result['checks']['uc074_operational_trace_exists'] =
        is_array($classificationOperational)
        && strtoupper((string) ($classificationOperational['FISCAL_IMPACT'] ?? ''))
            === 'RECTIFICATION'
        && strtoupper((string) ($classificationOperational['ECONOMIC_IMPACT'] ?? ''))
            === 'NONE'
        && strtoupper((string) ($classificationOperational['REASON_CODE'] ?? ''))
            === strtoupper((string) ($decision['REASON_CODE'] ?? ''));

    $result['checks']['uc074_classification_executable'] = is_array($classification)
        && strtoupper((string) ($classification['decision'] ?? '')) === 'RECTIFICATION'
        && strtoupper((string) ($classification['source_uc'] ?? '')) === 'UC-74'
        && in_array(
            strtoupper((string) ($classification['invoice_type'] ?? '')),
            ['R1', 'R2', 'R3', 'R4', 'R5'],
            true
        )
        && in_array(
            strtoupper((string) ($classification['rectification_mode'] ?? '')),
            ['DIFERENCIES', 'SUBSTITUCIO'],
            true
        )
        && trim((string) ($classification['policy_version'] ?? '')) !== '';
    $result['checks']['uc074_correction_fingerprint_valid'] =
        preg_match('/^[a-f0-9]{64}$/D', $correctionFingerprint) === 1;

    $sourceFingerprint = is_array($decisionChangeset)
        ? strtolower(trim((string) ($decisionChangeset['source_fingerprint'] ?? '')))
        : '';
    $originalSourceFiscalRecord = one($db,
        'SELECT *
         FROM factura_registres
         WHERE UUID_FACTURA = ?
         ORDER BY FISCAL_ORDER DESC
         LIMIT 1',
        [$originalUuid]
    );
    $result['checks']['uc074_source_fingerprint_valid'] =
        preg_match('/^[a-f0-9]{64}$/D', $sourceFingerprint) === 1;

    $sourceStateUsable = false;
    if (is_array($originalSourceFiscalRecord)) {
        try {
            (new FiscalCorrectionSourceGuard())->assertUsable(
                $original,
                $originalSourceFiscalRecord
            );
            $sourceStateUsable = true;
        } catch (Throwable) {
            $sourceStateUsable = false;
        }
    }
    $result['checks']['uc074_source_state_usable'] = $sourceStateUsable;

    $recomputedSourceFingerprint = is_array($originalSourceFiscalRecord)
        ? (new FiscalCorrectionSourceFingerprint())->calculate(
            $original,
            $originalSourceFiscalRecord
        )
        : '';
    $result['checks']['uc074_source_fingerprint_recomputed'] =
        preg_match('/^[a-f0-9]{64}$/D', $sourceFingerprint) === 1
        && preg_match('/^[a-f0-9]{64}$/D', $recomputedSourceFingerprint) === 1
        && hash_equals($sourceFingerprint, $recomputedSourceFingerprint);

    $storedCorrection = is_array($decisionChangeset)
        ? ($decisionChangeset['correction'] ?? null)
        : null;
    $recomputedCorrectionFingerprint = is_array($storedCorrection)
        ? (new RectificationDecisionFingerprint())->calculate($storedCorrection)
        : '';
    $result['checks']['uc074_correction_fingerprint_recomputed'] =
        preg_match('/^[a-f0-9]{64}$/D', $correctionFingerprint) === 1
        && hash_equals($correctionFingerprint, $recomputedCorrectionFingerprint);
    $configuredPolicyVersion = trim((string) (
        $config['fiscal_correction']['policy_version'] ?? ''
    ));
    $result['checks']['uc074_policy_matches_runtime'] =
        is_array($classification)
        && $configuredPolicyVersion !== ''
        && hash_equals(
            $configuredPolicyVersion,
            trim((string) ($classification['policy_version'] ?? ''))
        );
    $result['checks']['uc074_matches_rectification_type'] =
        is_array($classification)
        && strtoupper((string) ($classification['invoice_type'] ?? ''))
            === strtoupper((string) $rectification['TIPUS_FACTURA']);
    $result['checks']['uc074_matches_rectification_mode'] =
        is_array($classification)
        && is_array($link)
        && strtoupper((string) ($classification['rectification_mode'] ?? ''))
            === strtoupper((string) $link['MODE_RECTIFICACIO']);

    $confirm = one($db,
        "SELECT UUID_EVENT, RESULT, RESOURCE_ID, CHANGESET_JSON
         FROM sif_audit_event
         WHERE ACTION = 'RECTIFICATION_CONFIRM'
           AND RESULT IN ('SUCCEEDED', 'REUSED')
           AND RESOURCE_ID = ?
         ORDER BY ID DESC
         LIMIT 1",
        [$rectificationUuid]
    );
    $confirmChangeset = decodeJson($confirm['CHANGESET_JSON'] ?? null);
    $confirmClassification = is_array($confirmChangeset)
        ? ($confirmChangeset['classification'] ?? null)
        : null;
    $confirmedDecisionUuid = is_array($confirmClassification)
        ? strtolower(trim((string) ($confirmClassification['decision_event_uuid'] ?? '')))
        : '';

    $result['checks']['uc005_confirm_audit_exists'] = is_array($confirm);
    $result['checks']['uc005_confirm_uses_same_uc074_decision'] =
        isUuid($confirmedDecisionUuid)
        && hash_equals(strtolower($decisionEventUuid), $confirmedDecisionUuid);

    $result['checks']['uc005_confirm_classification_matches_uc074'] =
        is_array($confirmClassification)
        && is_array($classification)
        && strtoupper((string) ($confirmClassification['invoice_type'] ?? ''))
            === strtoupper((string) ($classification['invoice_type'] ?? ''))
        && strtoupper((string) ($confirmClassification['rectification_mode'] ?? ''))
            === strtoupper((string) ($classification['rectification_mode'] ?? ''))
        && trim((string) ($confirmClassification['policy_version'] ?? ''))
            === trim((string) ($classification['policy_version'] ?? ''))
        && strtoupper((string) ($confirmClassification['reason_code'] ?? ''))
            === strtoupper((string) ($classification['reason_code'] ?? ''));

    $fiscalRecord = one($db,
        "SELECT ID, FISCAL_ORDER, TIPUS_REGISTRE, HASH_FACT, PAYLOAD_JSON, ESTAT_AEAT
         FROM factura_registres
         WHERE UUID_FACTURA = ?
           AND TIPUS_REGISTRE = 'ALTA'
         ORDER BY FISCAL_ORDER DESC
         LIMIT 1",
        [$rectificationUuid]
    );
    $fiscalPayload = decodeJson($fiscalRecord['PAYLOAD_JSON'] ?? null);
    $aeat = is_array($fiscalPayload) ? ($fiscalPayload['aeat'] ?? null) : null;
    $aeatRecord = is_array($aeat) ? ($aeat['record'] ?? null) : null;
    $rectifiedIdentities = is_array($aeatRecord)
        ? ($aeatRecord['FacturasRectificadas']['IDFacturaRectificada'] ?? [])
        : [];
    $firstRectifiedIdentity = is_array($rectifiedIdentities)
        ? ($rectifiedIdentities[0] ?? null)
        : null;

    $result['checks']['rectification_fiscal_record_exists'] = is_array($fiscalRecord);
    $result['checks']['rectification_fiscal_hash_valid'] = is_array($fiscalRecord)
        && preg_match('/^[a-f0-9]{64}$/Di', (string) ($fiscalRecord['HASH_FACT'] ?? '')) === 1;
    $result['checks']['rectification_aeat_snapshot_valid'] =
        is_array($aeat)
        && ($aeat['type'] ?? null) === 'RegistroAlta'
        && is_array($aeatRecord)
        && strtoupper((string) ($aeatRecord['TipoFactura'] ?? ''))
            === strtoupper((string) $rectification['TIPUS_FACTURA'])
        && in_array(
            strtoupper((string) ($aeatRecord['TipoRectificativa'] ?? '')),
            ['I', 'S'],
            true
        );
    $result['checks']['rectification_aeat_references_original'] =
        is_array($firstRectifiedIdentity)
        && trim((string) ($firstRectifiedIdentity['NumSerieFactura'] ?? ''))
            === trim((string) $original['NUM_VISIBLE']);

    $expectedAeatMethod = is_array($classification)
        && strtoupper((string) ($classification['rectification_mode'] ?? '')) === 'SUBSTITUCIO'
        ? 'S'
        : 'I';
    $result['checks']['rectification_aeat_method_matches_uc074'] =
        is_array($aeatRecord)
        && strtoupper((string) ($aeatRecord['TipoRectificativa'] ?? ''))
            === $expectedAeatMethod;

    $originalFiscalRecord = one($db,
        "SELECT PAYLOAD_JSON, ESTAT_AEAT
         FROM factura_registres
         WHERE UUID_FACTURA = ?
           AND TIPUS_REGISTRE = 'ALTA'
         ORDER BY FISCAL_ORDER DESC
         LIMIT 1",
        [$originalUuid]
    );
    $result['checks']['original_aeat_invoice_record_consistent'] =
        is_array($originalFiscalRecord)
        && strtoupper((string) ($originalFiscalRecord['ESTAT_AEAT'] ?? ''))
            === strtoupper((string) $original['ESTAT_AEAT'])
        && in_array(
            strtoupper((string) ($originalFiscalRecord['ESTAT_AEAT'] ?? '')),
            ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'],
            true
        );

    $originalFiscalPayload = decodeJson($originalFiscalRecord['PAYLOAD_JSON'] ?? null);
    $originalIdentity = is_array($originalFiscalPayload)
        ? ($originalFiscalPayload['aeat']['record']['IDFactura'] ?? null)
        : null;
    $result['checks']['rectification_aeat_original_identity_exact'] =
        is_array($originalIdentity)
        && is_array($firstRectifiedIdentity)
        && trim((string) ($originalIdentity['IDEmisorFactura'] ?? ''))
            === trim((string) ($firstRectifiedIdentity['IDEmisorFactura'] ?? ''))
        && trim((string) ($originalIdentity['NumSerieFactura'] ?? ''))
            === trim((string) ($firstRectifiedIdentity['NumSerieFactura'] ?? ''))
        && trim((string) ($originalIdentity['FechaExpedicionFactura'] ?? ''))
            === trim((string) ($firstRectifiedIdentity['FechaExpedicionFactura'] ?? ''));

    $queue = one($db,
        'SELECT ID, STATUS, ATTEMPTS, SENT_AT
         FROM fiscal_queue
         WHERE UUID_FACTURA = ?
         ORDER BY ID DESC
         LIMIT 1',
        [$rectificationUuid]
    );
    $result['checks']['rectification_aeat_queue_sent'] =
        is_array($queue)
        && strtoupper((string) $queue['STATUS']) === 'SENT'
        && trim((string) ($queue['SENT_AT'] ?? '')) !== '';
    $result['checks']['rectification_aeat_accepted'] =
        strtoupper((string) $rectification['ESTAT_AEAT']) === 'ACCEPTED'
        && is_array($fiscalRecord)
        && strtoupper((string) $fiscalRecord['ESTAT_AEAT']) === 'ACCEPTED';

    $attempt = null;
    if (is_array($fiscalRecord)) {
        $attempt = one($db,
            'SELECT UUID_ATTEMPT, STATUS, RESPONSE_CSV, EVIDENCE_ID,
                    EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, FINISHED_AT
             FROM aeat_submission_attempt
             WHERE FACTURA_REGISTRE_ID = ?
             ORDER BY ATTEMPT_NO DESC
             LIMIT 1',
            [(int) $fiscalRecord['ID']]
        );
    }
    $result['checks']['aeat_attempt_accepted_with_evidence'] =
        is_array($attempt)
        && strtoupper((string) $attempt['STATUS']) === 'ACCEPTED'
        && trim((string) ($attempt['RESPONSE_CSV'] ?? '')) !== ''
        && preg_match(
            '/^\\d{8}T\\d{6}Z-[a-f0-9]{24}$/D',
            trim((string) ($attempt['EVIDENCE_ID'] ?? ''))
        ) === 1
        && preg_match(
            '/^[a-f0-9]{64}$/D',
            strtolower(trim((string) ($attempt['EVIDENCE_RESPONSE_SHA256'] ?? '')))
        ) === 1
        && (int) ($attempt['EVIDENCE_HTTP_STATUS'] ?? 0) === 200
        && trim((string) ($attempt['FINISHED_AT'] ?? '')) !== '';

    $documentEvidence = [];
    foreach (['PDF', 'XML', 'QR'] as $type) {
        $job = one($db,
            'SELECT ID, UUID_JOB, STATUS, FACTURA_DOCUMENT_ID, STORAGE_KEY,
                    OUTPUT_HASH, FINISHED_AT
             FROM document_job
             WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = ?
             ORDER BY ID DESC
             LIMIT 1',
            [$rectificationUuid, $type]
        );

        $document = is_array($job) && (int) ($job['FACTURA_DOCUMENT_ID'] ?? 0) > 0
            ? one($db,
                'SELECT ID, TIPUS, PATH_FITXER, HASH_FITXER, ESTAT
                 FROM factura_documents
                 WHERE ID = ? AND UUID_FACTURA = ?
                 LIMIT 1',
                [(int) $job['FACTURA_DOCUMENT_ID'], $rectificationUuid]
            )
            : null;

        $prefix = strtolower($type);
        $result['checks'][$prefix . '_job_completed'] =
            is_array($job)
            && strtoupper((string) $job['STATUS']) === 'COMPLETED'
            && trim((string) ($job['FINISHED_AT'] ?? '')) !== '';
        $result['checks'][$prefix . '_document_ready'] =
            is_array($document)
            && strtoupper((string) $document['TIPUS']) === $type
            && strtoupper((string) $document['ESTAT']) === 'READY';
        $result['checks'][$prefix . '_document_hash_consistent'] =
            is_array($job)
            && is_array($document)
            && preg_match(
                '/^[a-f0-9]{64}$/D',
                strtolower(trim((string) ($job['OUTPUT_HASH'] ?? '')))
            ) === 1
            && hash_equals(
                strtolower((string) $job['OUTPUT_HASH']),
                strtolower((string) $document['HASH_FITXER'])
            )
            && hash_equals(
                (string) $job['STORAGE_KEY'],
                (string) $document['PATH_FITXER']
            );

        $storedFile = is_array($job)
            ? verifyStoredDocument(
                (string) ($config['documents']['root'] ?? ''),
                (string) ($job['STORAGE_KEY'] ?? ''),
                (string) ($job['OUTPUT_HASH'] ?? ''),
                $type,
                $rectificationUuid
            )
            : ['ok' => false, 'size' => 0];
        $result['checks'][$prefix . '_storage_file_verified'] =
            ($storedFile['ok'] ?? false) === true;

        $documentEvidence[$type] = [
            'job_status' => is_array($job) ? (string) $job['STATUS'] : null,
            'document_status' => is_array($document) ? (string) $document['ESTAT'] : null,
            'hash' => is_array($job) ? (string) $job['OUTPUT_HASH'] : null,
            'stored_size' => (int) ($storedFile['size'] ?? 0),
        ];
    }
    $result['document_evidence'] = $documentEvidence;

    $openIncidents = scalar($db,
        "SELECT COUNT(*)
         FROM errors_verifactu
         WHERE UUID_FACTURA = ? AND ESTAT = 'OPEN'",
        [$rectificationUuid]
    );
    $result['checks']['no_open_rectification_incidents'] =
        $openIncidents !== null && (int) $openIncidents === 0;

    $result['aeat_evidence'] = [
        'queue_status' => is_array($queue) ? (string) $queue['STATUS'] : null,
        'original_invoice_aeat_status' => (string) $original['ESTAT_AEAT'],
        'original_record_aeat_status' => is_array($originalFiscalRecord)
            ? (string) ($originalFiscalRecord['ESTAT_AEAT'] ?? '')
            : null,
        'invoice_aeat_status' => (string) $rectification['ESTAT_AEAT'],
        'record_aeat_status' => is_array($fiscalRecord)
            ? (string) $fiscalRecord['ESTAT_AEAT']
            : null,
        'attempt_status' => is_array($attempt) ? (string) $attempt['STATUS'] : null,
        'response_csv_present' => is_array($attempt)
            && trim((string) ($attempt['RESPONSE_CSV'] ?? '')) !== '',
        'evidence_id' => is_array($attempt) ? (string) ($attempt['EVIDENCE_ID'] ?? '') : null,
        'evidence_response_sha256' => is_array($attempt)
            ? (string) ($attempt['EVIDENCE_RESPONSE_SHA256'] ?? '')
            : null,
    ];
} catch (Throwable $exception) {
    $result['checks']['verification_query_completed'] = false;
    $result['errors'] = ['verification' => safeError($exception)];
}

finish($result);

function invoice(PDO $db, string $uuid): ?array
{
    return one($db,
        'SELECT *
         FROM factura
         WHERE UUID_FACTURA = ?
         LIMIT 1',
        [$uuid]
    );
}

function scalar(PDO $db, string $sql, array $params): mixed
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

function one(PDO $db, string $sql, array $params): ?array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function decodeJson(mixed $value): ?array
{
    if (!is_string($value) || trim($value) === '') {
        return null;
    }

    try {
        $decoded = json_decode($value, true, 128, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return null;
    }

    return is_array($decoded) ? $decoded : null;
}

function option(array $args, string $prefix): string
{
    foreach ($args as $arg) {
        if (str_starts_with((string) $arg, $prefix)) {
            return strtolower(trim(substr((string) $arg, strlen($prefix))));
        }
    }

    return '';
}

function isUuid(string $value): bool
{
    return preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
        strtolower(trim($value))
    ) === 1;
}

function runJsonScript(array $command, string $cwd): array
{
    $pipes = [];
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $cwd,
        getenv(),
        ['bypass_shell' => true]
    );

    if (!is_resource($process)) {
        return [
            'exit_code' => 127,
            'json' => ['ok' => false, 'failed' => ['could_not_start']],
        ];
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    $json = json_decode(trim((string) $stdout), true);
    if (!is_array($json)) {
        $json = [
            'ok' => false,
            'failed' => ['invalid_json_output'],
            'stderr_present' => trim((string) $stderr) !== '',
        ];
    }

    return ['exit_code' => $exitCode, 'json' => $json];
}


function verifyStoredDocument(
    string $root,
    string $storageKey,
    string $expectedHash,
    string $type,
    string $uuidFactura
): array {
    $resolvedRoot = realpath(trim($root));
    $storageKey = trim(str_replace('\\', '/', $storageKey), '/');
    $expectedHash = strtolower(trim($expectedHash));
    $expectedPrefix = 'factures/' . strtolower($uuidFactura) . '/';

    if ($resolvedRoot === false
        || $storageKey === ''
        || !str_starts_with(strtolower($storageKey), $expectedPrefix)
        || str_contains($storageKey, '..')
        || preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1
    ) {
        return ['ok' => false, 'size' => 0];
    }

    $target = $resolvedRoot . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);
    $resolvedTarget = realpath($target);
    $rootPrefix = rtrim($resolvedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if ($resolvedTarget === false
        || !str_starts_with($resolvedTarget, $rootPrefix)
        || !is_file($resolvedTarget)
        || !is_readable($resolvedTarget)
    ) {
        return ['ok' => false, 'size' => 0];
    }

    $bytes = file_get_contents($resolvedTarget);
    if (!is_string($bytes) || $bytes === '' || !hash_equals($expectedHash, hash('sha256', $bytes))) {
        return ['ok' => false, 'size' => 0];
    }

    $contentValid = match (strtoupper($type)) {
        'PDF' => str_starts_with($bytes, '%PDF-'),
        'XML' => validXmlDocument($bytes),
        'QR' => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
        default => false,
    };

    return [
        'ok' => $contentValid,
        'size' => strlen($bytes),
    ];
}

function validXmlDocument(string $xml): bool
{
    if (strlen($xml) > 8 * 1024 * 1024
        || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml) === 1
    ) {
        return false;
    }

    $previous = libxml_use_internal_errors(true);
    try {
        $document = new DOMDocument();

        return $document->loadXML($xml, LIBXML_NONET)
            && $document->documentElement instanceof DOMElement
            && $document->documentElement->localName === 'Envelope';
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

function safeError(Throwable $exception): string
{
    $message = preg_replace('/\s+/', ' ', trim($exception->getMessage()));
    if (!is_string($message) || $message === '') {
        $message = 'Verification failed';
    }

    return mb_substr(get_class($exception) . ': ' . $message, 0, 500, 'UTF-8');
}

function finish(array $result): never
{
    $checks = (array) ($result['checks'] ?? []);
    $failed = array_keys(array_filter(
        $checks,
        static fn ($ok): bool => $ok !== true
    ));

    $result['ok'] = $failed === [];
    if ($failed !== []) {
        $result['failed'] = $failed;
    }

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit($result['ok'] ? 0 : 1);
}
