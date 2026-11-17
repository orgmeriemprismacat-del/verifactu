<?php

declare(strict_types=1);

/**
 * Offline contract and synthetic evidence test; no AEAT, secrets or MySQL.
 * A native MySQL 8 recovery crash/commit test is still required before DEV GO.
 */
$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$service = file_get_contents($root . '/src/Service/AeatBatch20RecoveryService.php');
$runner = file_get_contents($root . '/scripts/run-aeat-batch20.php');
$worker = file_get_contents($root . '/src/Aeat/BatchSerialWorker.php');
$verifier = file_get_contents($root . '/src/Aeat/EvidenceVerifier.php');
$recorder = file_get_contents($root . '/src/Service/PostPaymentCronResultRecorder.php');
$manifest = json_decode(file_get_contents($root . '/config/pay-domain-deployment.json'), true);
$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAILED: ' . $label);
    }
    ++$checks;
};

$assert(is_string($service) && is_string($runner) && is_string($worker)
    && is_string($verifier) && is_string($recorder) && is_array($manifest),
    'all recovery sources present');
$assert(str_contains($runner, "getenv('SIF_AEAT_BATCH20_RECOVERY_ENABLED') === '1'")
    && strpos($runner, "if (getenv('SIF_AEAT_BATCH20_RECOVERY_ENABLED')") <
       strpos($runner, "\$stage = 'TRANSPORT'"),
    'explicit manual mode exits before transport creation');
$assert(!preg_match('/->send\s*\(|curl_exec\s*\(/', $service)
    && str_contains($service, 'BATCH20_RECOVERED_NO_RESEND')
    && !str_contains($service, "SET STATUS = 'PENDING'"),
    'recovery never transmits or resets to PENDING');
$assert(str_contains($service, 'GET_LOCK(?, 0)')
    && str_contains($worker, "GET_LOCK(?, 0)")
    && str_contains($service, "'prisma-aeat-'")
    && str_contains($service, "new TransactionRunner("),
    'shared emitter lock and atomic SQL transaction');
$assert(str_contains($service, 'AeatLatestSubmissionAttemptGuard::assertLatest')
    && str_contains($service, 'AeatReconciliationRecordGuard::assertBound')
    && str_contains($service, 'new BatchTwentyPolicy()')
    && str_contains($service, 'new BatchXmlCodec()')
    && str_contains($service, 'new BatchResponseParser()'),
    'full group and immutable operation verification');
$assert(str_contains($service, "readVerifiedPair(")
    && str_contains($service, "expectedResponseSha256")
    && str_contains($service, "expectedCsv")
    && str_contains($service, 'anchorEvidenceResponse')
    && str_contains($service, 'completeUncertainFromEvidence')
    && str_contains($service, 'reconcileReview(')
    && str_contains($service, 'AEAT_BATCH_TERMINAL_COMMIT_REQUIRES_REVIEW'),
    'manual response hash and CSV with safe terminal reconciliation');
$assert(str_contains($worker, "'error_stage'")
    && str_contains($worker, "'database_error'")
    && str_contains($recorder, "'error_stage'")
    && str_contains($recorder, "'reconciled'"),
    'private redacted diagnostics and recovery counters');
$assert(in_array('src/Service/AeatBatch20RecoveryService.php',
    $manifest['sifFiles'] ?? [], true), 'release manifest includes recovery service');

// Synthetic evidence bundle: the original verifier must return the added
// batch metadata without changing its cryptographic file checks.
$dir = sys_get_temp_dir() . '/sif-batch20-recovery-' . bin2hex(random_bytes(8));
$id = '20261117T194301Z-' . bin2hex(random_bytes(12));
if (!mkdir($dir, 0700) || !mkdir($dir . '/' . $id, 0700)) {
    throw new RuntimeException('Cannot create private synthetic evidence fixture.');
}
try {
    $request = '<request>synthetic</request>';
    $response = '<response>synthetic</response>';
    $write = static function (string $file, string $contents) use ($dir, $id): void {
        if (file_put_contents($dir . '/' . $id . '/' . $file, $contents) === false) {
            throw new RuntimeException('Synthetic evidence fixture write failed.');
        }
    };
    $write('request.xml', $request);
    $write('request.json', json_encode([
        'request_sha256' => hash('sha256', $request),
        'batch_size' => 1, 'batch_index' => 0, 'fiscal_order' => 9,
        'record_hash' => str_repeat('A', 64),
        'submission_attempt_uuid' => '00000000-0000-4000-8000-000000000001',
    ], JSON_THROW_ON_ERROR));
    $write('response.xml', $response);
    $write('response.json', json_encode([
        'response_sha256' => hash('sha256', $response),
        'http_status' => 200,
    ], JSON_THROW_ON_ERROR));
    $pair = (new \Prisma\Sif\Aeat\EvidenceVerifier())->readVerifiedPair($dir, $id);
    $assert($pair['batch_size'] === 1 && $pair['batch_index'] === 0
        && $pair['fiscal_order'] === 9
        && $pair['record_hash'] === str_repeat('A', 64),
        'batch index, size, fiscal order and record fingerprint projected');
    $assert($pair['response_sha256'] === hash('sha256', $response)
        && $pair['response_http_status'] === 200,
        'original evidence response hash and HTTP preserved');
    $write('response.xml', '<response>tampered</response>');
    $result = (new \Prisma\Sif\Aeat\EvidenceVerifier())->verify($dir, $id);
    $assert($result['integrity_ok'] === false
        && $result['state'] === 'INVALID',
        'mutated response remains invalid, never an accepted proof');
} finally {
    foreach (['request.xml', 'request.json', 'response.xml', 'response.json'] as $file) {
        @unlink($dir . '/' . $id . '/' . $file);
    }
    @rmdir($dir . '/' . $id);
    @rmdir($dir);
}
echo "AEAT batch20 manual recovery static/evidence: {$checks} PASS / 0 FAIL (offline)\n";
