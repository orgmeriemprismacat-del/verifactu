<?php

declare(strict_types=1);

// UC-116: read-only, CLI-only, privacy-minimized lifecycle triage.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\DiscountEvidenceIntegrityInspector;
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;

$limit = 200;
$verifyBytes = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--verify-bytes' && !$verifyBytes) {
        $verifyBytes = true;
    } elseif (preg_match('/^--limit=([0-9]{1,3})$/D', $arg, $match)) {
        $candidate = (int) $match[1];
        if ($candidate < 1 || $candidate > 500) {
            fwrite(STDERR, "Usage: php sif/scripts/inspect-discount-evidence.php [--limit=1..500] [--verify-bytes]\n");
            exit(64);
        }
        $limit = $candidate;
    } else {
        fwrite(STDERR, "Usage: php sif/scripts/inspect-discount-evidence.php [--limit=1..500] [--verify-bytes]\n");
        exit(64);
    }
}

try {
    // No implicit production inspection and no output of PII or case identifiers.
    $environment = (string) (getenv('SIF_ENV') ?: '');
    if (!in_array($environment, ['local', 'development', 'test', 'preproduction'], true)) {
        throw new RuntimeException('UC116 diagnostic environment is not explicitly allowed.');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $policy = require dirname(__DIR__) . '/config/discount-evidence.php';
    $inspector = new DiscountEvidenceIntegrityInspector($policy['discount_types'], $policy['retention_code']);
    $verify = null;
    if ($verifyBytes) {
        $storage = new DiscountEvidencePrivateStorage(
            $policy['private_root'], $policy['document_root'], $policy['max_bytes'], $policy['mime_types']
        );
        $verify = static fn (string $ref, string $hash, int $size): array => $storage->verifyPrivate($ref, $hash, $size);
    }

    $db = ConnectionFactory::make($config);
    // MySQL session setting applies to the immediately following transaction.
    $db->exec('SET TRANSACTION READ ONLY');
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT UUID_VALIDATION, UUID_OPERATION, SUBJECT_PARTY_KEY, DISCOUNT_TYPE,
            STATUS, VALIDATED_AT, VALIDATED_BY FROM discount_validation
            WHERE DISCOUNT_TYPE IN ('5','6','7','8') ORDER BY UUID_VALIDATION LIMIT ?");
        $stmt->bindValue(1, $limit + 1, PDO::PARAM_INT);
        $stmt->execute();
        $cases = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $more = count($cases) > $limit;
        $cases = array_slice($cases, 0, $limit);

        $proofsStmt = $db->prepare('SELECT UUID_EVIDENCE, UUID_VALIDATION, EVIDENCE_TYPE, STORAGE_REF,
            CONTENT_HASH, MIME_TYPE, SIZE_BYTES, ACCESS_CLASSIFICATION, PURPOSE_CODE, RETENTION_POLICY_CODE,
            STORAGE_STATUS, STORED_AT, DELETE_AFTER, DELETED_AT, DELETION_PROOF_HASH
            FROM discount_evidence WHERE UUID_VALIDATION=? ORDER BY UUID_EVIDENCE');
        $workStmt = $db->prepare('SELECT REQUEST_ID, UUID_VALIDATION, UUID_EVIDENCE,
            WORK_KIND, STATUS, PAYLOAD_HASH, COMPLETED_AT
            FROM discount_evidence_work WHERE UUID_VALIDATION=? ORDER BY REQUEST_ID');
        $holdStmt = $db->prepare('SELECT h.UUID_EVIDENCE, h.RELEASED_AT FROM discount_evidence_hold h
            JOIN discount_evidence e ON e.UUID_EVIDENCE=h.UUID_EVIDENCE
            WHERE e.UUID_VALIDATION=?');

        $blockers = [];
        $followUp = [];
        $readyCount = 0;
        $verifiedCount = 0;
        foreach ($cases as $case) {
            $id = $case['UUID_VALIDATION'];
            $proofsStmt->execute([$id]);
            $workStmt->execute([$id]);
            $holdStmt->execute([$id]);
            $result = $inspector->inspect(
                $case,
                $proofsStmt->fetchAll(PDO::FETCH_ASSOC),
                $workStmt->fetchAll(PDO::FETCH_ASSOC),
                $holdStmt->fetchAll(PDO::FETCH_ASSOC),
                $verify
            );
            $readyCount += $result['ready_seen'];
            $verifiedCount += $result['bytes_verified'];
            foreach ($result['blockers'] as $code) $blockers[$code] = ($blockers[$code] ?? 0) + 1;
            foreach ($result['follow_up'] as $code) $followUp[$code] = ($followUp[$code] ?? 0) + 1;
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    ksort($blockers, SORT_STRING);
    ksort($followUp, SORT_STRING);
    echo json_encode([
        'uc' => 'UC-116',
        'mode' => 'READ_ONLY',
        'cases_scanned' => count($cases),
        'more_cases_not_scanned' => $more,
        'ready_rows_seen' => $readyCount,
        'private_bytes_verified' => $verifiedCount,
        'byte_check_executed' => $verifyBytes,
        'blockers' => (object) $blockers,
        'follow_up' => (object) $followUp,
        'no_mutation_performed' => true,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit($blockers ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, "UC116 read-only inspection unavailable; no data exported.\n");
    exit(2);
}
