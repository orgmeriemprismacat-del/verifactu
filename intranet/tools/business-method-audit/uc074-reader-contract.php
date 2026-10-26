<?php
declare(strict_types=1);

// Offline diagnostic only: reject HTTP before loading any SIF dependency.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Exercise the real, pure UC-007 decision projector with fixed synthetic audit
 * shapes corresponding to the two main UC-074 producers and the #1313 producer.
 * This does NOT execute an approval, its verifier, a transaction or a DB query.
 * In particular, #1313's real unavailable-source fence remains a 409 boundary.
 *
 * This is an explicit audit diagnostic, not a green regression/CI suite. Exit 1
 * reports contract gaps against the approved common-reader workflow; exit 2
 * reports an unusable probe or stale main producer fixtures. If a producer is
 * corrected, review/update these fixed fixture shapes and source pins first.
 */

$root = dirname(__DIR__, 3);
require_once $root . '/sif/src/autoload.php';

use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\RectificationDecisionFingerprint;

$main = '0c7449ca7bbe28617bc52069cd2c8d7279f95809';
$noEffectRef = '7039d528ede10dc7e7fee99a364fef8d7d8ed7d2';
$producerPins = [
    'sif/src/Service/FiscalCorrectionClassifier.php' => '361a5c17df62575ea628edc23cb969613bdddd01',
    'sif/src/Service/FiscalCorrectionApprovalService.php' => 'ee7db3960aa13a9d6b327916dec8d085099967af',
];

try {
    $sources = [];
    $stale = [];
    foreach (array_merge(array_keys($producerPins), [
        'sif/src/Service/InvoiceQueryService.php',
        'sif/src/Service/RectificationDecisionFingerprint.php',
    ]) as $path) {
        $bytes = file_get_contents($root . '/' . $path);
        if (!is_string($bytes)) throw new RuntimeException('Probe source unavailable');
        $blob = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
        $sources[] = ['path' => $path, 'git_blob_sha1' => $blob,
            'sha256' => hash('sha256', $bytes)];
        if (isset($producerPins[$path]) && $producerPins[$path] !== $blob) $stale[] = $path;
    }

    $report = [
        'schema_version' => 1,
        'evidence_kind' => 'OFFLINE_READER_CONTRACT_PROBE',
        'main_source_baseline' => $main,
        'synthetic_events' => true,
        'real_method_executed' => 'InvoiceQueryService::correctionDecisionProjection',
        'invoice_query_constructor_executed' => false,
        'pure_fingerprint_helper_constructed' => true,
        'not_executed' => ['approval producers', 'business source verifier', 'database',
            'transactions or locks', 'HTTP/HMAC', 'permissions or hosting'],
        'source_identity' => $sources,
        'no_effect_fixture_provenance' => [
            'ref' => $noEffectRef,
            'path' => 'sif/src/Service/FiscalNoEffectApprovalService.php',
            'git_blob_sha1' => '2f2eab15d24eae0dd5b7c181a57f39a62887f3db',
            'executed' => false,
            'note' => 'Fixed successful-producer shape only; real #1313 source verifier is unavailable.',
        ],
    ];
    if ($stale !== []) {
        $report['probe_status'] = 'STALE_FIXTURE';
        $report['changed_producer_sources'] = $stale;
        $report['instruction'] = 'Review the fixed fixture shapes and source pins before using this diagnostic.';
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        exit(2);
    }

    $reflection = new ReflectionClass(InvoiceQueryService::class);
    // The private projector does not read constructor-injected DB/repositories.
    $reader = $reflection->newInstanceWithoutConstructor();
    $projector = $reflection->getMethod('correctionDecisionProjection');
    $project = static fn (array $event): mixed => $projector->invoke($reader, $event);

    $classification = ['decision' => 'RECTIFICATION', 'source_uc' => 'UC-74',
        'reason_code' => 'SYNTHETIC_PRICE_CORRECTION', 'policy_version' => 'synthetic-probe-policy',
        'invoice_type' => 'R1', 'rectification_mode' => 'DIFERENCIES'];
    $correction = ['amount' => '-12.34', 'reason' => 'SYNTHETIC_PRICE_CORRECTION',
        'mode' => 'DIFERENCIES', 'concept' => 'Synthetic audited correction'];
    $fingerprint = (new RectificationDecisionFingerprint())->calculate($correction);
    $event = static fn (array $changeset): array => [
        'UUID_EVENT' => '11111111-1111-4111-8111-111111111111',
        'RESULT' => 'SUCCEEDED', 'REASON_CODE' => $changeset['classification']['reason_code'],
        'CHANGESET_JSON' => json_encode($changeset, JSON_THROW_ON_ERROR),
        'OCCURRED_AT' => '2026-10-26 00:00:00', 'RECORDED_AT' => '2026-10-26 00:00:00',
    ];

    // FiscalCorrectionClassifier main: stores the correction snapshot as well
    // as fingerprints and the human-approval marker (lines 224-235 at baseline).
    $dedicated = $project($event([
        'classification' => $classification,
        'correction_fingerprint' => $fingerprint,
        'source_fingerprint' => str_repeat('a', 64),
        'correction' => $correction,
        'approval' => ['mode' => 'HUMAN_AUTHORIZED', 'validated_executable_for_uc005' => true],
    ]));
    $controlPass = is_array($dedicated)
        && ($dedicated['ready_for_uc005_ui'] ?? null) === true
        && ($dedicated['correction_fingerprint_valid'] ?? null) === true
        && ($dedicated['correction'] ?? null) === $correction;

    // FiscalCorrectionApprovalService main (lines 149-157): persists evidence
    // and fingerprints, but omits the correction snapshot needed by this reader.
    $alternate = $project($event([
        'classification' => $classification,
        'correction_fingerprint' => $fingerprint,
        'source_fingerprint' => str_repeat('a', 64),
        'approval_evidence' => ['legal_basis' => 'Synthetic legal basis for this offline shape',
            'business_facts' => 'Synthetic business facts for this offline shape'],
    ]));
    $alternatePass = is_array($alternate) && ($alternate['ready_for_uc005_ui'] ?? null) === true;

    // FiscalNoEffectApprovalService #1313 (lines 140-146): no correction
    // fingerprint or snapshot is appropriate to this non-rectification outcome.
    $noEffectClassification = ['decision' => 'NO_FISCAL_EFFECT', 'source_uc' => 'UC-74',
        'reason_code' => 'SYNTHETIC_NO_FISCAL_CHANGE', 'policy_version' => 'synthetic-probe-policy',
        'source_operation_type' => 'SYNTHETIC_OPERATION', 'source_operation_id' => 'synthetic-operation-1'];
    $noEffect = $project($event([
        'classification' => $noEffectClassification,
        'source_fingerprint' => str_repeat('a', 64),
        'business_source_fingerprint' => str_repeat('b', 64),
        'approval_evidence' => ['legal_basis' => 'Synthetic legal basis for this offline shape',
            'business_facts' => 'Synthetic business facts for this offline shape',
            'no_fiscal_change_confirmed' => true],
    ]));
    $noEffectPass = is_array($noEffect)
        && ($noEffect['classification']['decision'] ?? null) === 'NO_FISCAL_EFFECT';

    $report['control'] = [
        'case' => 'main dedicated producer shape with correction snapshot',
        'status' => $controlPass ? 'PASS' : 'FAIL',
        'observed' => $dedicated,
    ];
    $report['contract_checks'] = [
        ['case' => 'main alternate approval snapshot remains consumable by the reader',
            'status' => $alternatePass ? 'PASS' : 'FAIL',
            'expected' => 'Approved rectification snapshot readable with a validated correction fingerprint.',
            'observed' => $alternate,
            'gap' => $alternatePass ? null : 'Alternate producer omits changeset.correction; reader cannot validate its correction fingerprint.'],
        ['case' => '#1313 no-effect approval remains visible as its own decision type',
            'status' => $noEffectPass ? 'PASS' : 'FAIL',
            'expected' => 'NO_FISCAL_EFFECT exposed as an approval without requiring a rectification fingerprint.',
            'observed' => $noEffect,
            'gap' => $noEffectPass ? null : 'Reader requires correction_fingerprint for all decisions and hides this no-effect shape.'],
    ];
    $failures = (int) !$alternatePass + (int) !$noEffectPass;
    $report['summary'] = ['control_pass' => (int) $controlPass,
        'contract_pass' => 2 - $failures, 'contract_fail' => $failures,
        'producer_execution' => 'NO EXECUTAT', 'environment_verification' => 'NO EXECUTAT'];
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    exit($controlPass && $failures === 0 ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Offline UC-074 reader probe unavailable: ' . $error->getMessage() . "\n");
    exit(2);
}
