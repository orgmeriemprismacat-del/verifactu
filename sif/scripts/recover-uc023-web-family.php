<?php

declare(strict_types=1);

/**
 * UC-023 private recovery. Inspect-only by default; never retries a charge.
 * --apply reprojects confirmed SIF to WEB, then resumes UC-047/UC-058
 * from each ORIGINAL UUID_PAYMENT under their independent opt-in flags.
 * A missing journal/notice leaves PENDING_OR_REVIEW, not another payment.
 * No public HTTP entrypoint, scheduler, migration, or flag activation.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$arguments = array_slice($argv, 1);
$list = ($arguments[0] ?? '') === '--list';
$apply = count($arguments) === 2 && ($arguments[1] ?? '') === '--apply';
$after = null;
if ($list && count($arguments) === 2 && str_starts_with($arguments[1], '--after=')) {
    $after = substr($arguments[1], 8);
}
$validId = static fn (mixed $id): bool => is_string($id)
    && preg_match('/^[1-9][0-9]{0,17}$/D', $id) === 1
    && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
if ($list
    ? (count($arguments) > 2 || (count($arguments) === 2 && !$validId($after)))
    : ((count($arguments) < 1 || count($arguments) > 2 || !$validId($arguments[0]))
        || (count($arguments) === 2 && !$apply))) {
    fwrite(STDERR, "Usage: php sif/scripts/recover-uc023-web-family.php ID_INSC [--apply] | --list [--after=ID_INSC]\n");
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CourseInstallmentFamilyWebProjection;
use Prisma\Sif\Service\Uc023FamilyPostcommitRecovery;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = strtolower(trim((string) ($config['env'] ?? getenv('SIF_ENV') ?: '')));
    if (!in_array($env, ['development', 'test', 'preproduction'], true)) {
        throw new RuntimeException('UC023_RECOVERY_ENVIRONMENT_UNQUALIFIED');
    }
    $sif = ConnectionFactory::make($config);
    if ($list) {
        // Durable discovery of candidate enrollments; cursor is strictly
        // numeric and excludes SIF data or personally identifying details.
        $cursor = $after === null ? 0 : (int) $after;
        $stmt = $sif->prepare("SELECT DISTINCT fr.SOURCE_ID AS ID_INSC
            FROM fact_rels fr JOIN payment_allocation a ON a.UUID_FACTURA = fr.UUID_FACTURA
            JOIN payment_transaction p ON p.UUID_PAYMENT = a.UUID_PAYMENT
            WHERE fr.SOURCE_TYPE = 'INSCRIPCIO' AND fr.RELATION_TYPE = 'ORIGIN'
              AND fr.SOURCE_ID > ? AND a.TIPUS_ASSIGNACIO = 'INSTALLMENT_PAYMENT'
              AND p.ESTAT = 'CONFIRMED' AND p.TIPUS_MOVIMENT = 'CHARGE'
            ORDER BY fr.SOURCE_ID LIMIT 101");
        $stmt->execute([$cursor]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $more = count($rows) > 100;
        $rows = array_slice($rows, 0, 100);
        echo json_encode([
            'ok' => true, 'status' => 'INSPECT_ONLY', 'inscription_ids' => $rows,
            'has_more' => $more, 'next_after' => $more ? $rows[99]['ID_INSC'] : null,
            'projection_verified' => false, 'retry_payment' => false,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }

    $idInsc = (int) $arguments[0];
    // The inspection is always read-only. A successful SELECT does not prove
    // the F1 family is valid: only the guarded projector can reconcile that.
    $query = $sif->prepare("SELECT COUNT(DISTINCT a.UUID_PAYMENT) FROM fact_rels fr
        JOIN payment_allocation a ON a.UUID_FACTURA = fr.UUID_FACTURA
        JOIN payment_transaction p ON p.UUID_PAYMENT = a.UUID_PAYMENT
        WHERE fr.SOURCE_TYPE = 'INSCRIPCIO' AND fr.RELATION_TYPE = 'ORIGIN'
          AND fr.SOURCE_ID = ? AND a.TIPUS_ASSIGNACIO = 'INSTALLMENT_PAYMENT'
          AND p.ESTAT = 'CONFIRMED' AND p.TIPUS_MOVIMENT = 'CHARGE'");
    $query->execute([$idInsc]);
    $candidateCount = (int) $query->fetchColumn();
    if ($candidateCount < 1) {
        throw new RuntimeException('UC023_CONFIRMED_INSTALLMENT_NOT_FOUND');
    }
    if (!$apply) {
        echo json_encode([
            'ok' => true, 'status' => 'INSPECT_ONLY', 'inscription_id' => $idInsc,
            'confirmed_receipt_count' => $candidateCount,
            'projection_verified' => false, 'retry_payment' => false,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    if (getenv('SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED') !== '1') {
        throw new RuntimeException('UC023_PROJECTION_NOT_AUTHORIZED');
    }
    $writer = Uc002WebPaymentProjectionRuntime::writerConfig($config);
    $web = ConnectionFactory::makeLegacy($writer);
    $result = (new CourseInstallmentFamilyWebProjection())->sync($sif, $web, $idInsc);
    if (($result['ok'] ?? null) !== true
        || ($result['inscription_id'] ?? null) !== $idInsc) {
        throw new RuntimeException('UC023_WEB_PROJECTION_ACK_NOT_VERIFIED');
    }
    // The WEB COMMIT is already complete. Optional UC-047/UC-058 recovery
    // is separate and can only read the original confirmed SIF receipt IDs.
    // Its PENDING result must never turn this into a repeatable CHARGE/F1.
    $postcommit = (new Uc023FamilyPostcommitRecovery())
        ->resume($sif, $config, $idInsc, $result);
    $response = array_replace($result, [
        'status' => 'PROJECTED',
        'family_payment_status' => $result['status'] ?? null,
        'projection_verified' => true,
        'postcommit_status' => $postcommit['postcommit_status'],
        'postcommit_receipt_count' => $postcommit['receipt_count'],
        'postcommit_verified_summary_count' => $postcommit['verified_summary_count'],
        'postcommit_queued_or_reused_count' => $postcommit['queued_or_reused_count'],
        'postcommit_receipts' => $postcommit['receipts'],
        'postcommit_code' => $postcommit['code'] ?? null,
        'smtp_attempted' => false,
        'retry_payment' => false,
    ]);
    echo json_encode($response,
        JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable) {
    // Avoid leaking personal data, bank source, PDO errors or credentials.
    echo json_encode([
        'ok' => false, 'status' => 'PENDING_OR_REVIEW',
        'code' => 'UC023_FAMILY_WEB_PROJECTION_NOT_VERIFIED',
        'retry_payment' => false,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
