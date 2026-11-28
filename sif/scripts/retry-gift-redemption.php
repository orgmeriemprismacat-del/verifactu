<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\GiftEnrollmentStager;
use Prisma\Sif\Service\GiftRedemptionNotificationBundleService;
use Prisma\Sif\Service\GiftRedemptionOrchestrator;
use Prisma\Sif\Service\GiftRedemptionService;
use Prisma\Sif\Service\GiftRedemptionTrustedContextResolver;
use Prisma\Sif\Service\LegacyGiftUsageReconciler;

if (PHP_SAPI !== 'cli') {
    exit(2);
}

$enrollmentId = null;
$apply = false;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--enrollment-id=') && $enrollmentId === null) {
        $enrollmentId = substr($argument, strlen('--enrollment-id='));
    } elseif ($argument === '--apply' && !$apply) {
        $apply = true;
    } else {
        fwrite(STDERR, "Unknown or duplicate argument.\n");
        exit(2);
    }
}
if (!is_string($enrollmentId) || !preg_match('/^[1-9][0-9]{0,9}$/D', $enrollmentId)
    || (int) $enrollmentId > 2147483647
) {
    fwrite(STDERR, "Usage: php retry-gift-redemption.php --enrollment-id=<ID_INSC> [--apply]\n");
    exit(2);
}
$enrollmentId = (int) $enrollmentId;

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $sifDb = ConnectionFactory::make($config);
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $statement = $legacyDb->prepare(
        'SELECT ID, pag_observacions, A_PAGAR, OBSERVACIONS, `INSC CURS` AS INSC_CURS
         FROM inscripcions WHERE ID = ?'
    );
    if (!$statement || !$statement->execute([$enrollmentId])) {
        throw SifException::unavailable('Gift enrollment lookup unavailable');
    }
    $enrollment = $statement->fetch(\PDO::FETCH_ASSOC);
    if (!is_array($enrollment) || !LegacyGiftUsageReconciler::isGiftEnrollment($enrollment)
        || !is_numeric($enrollment['A_PAGAR'] ?? null) || (float) $enrollment['A_PAGAR'] !== 0.0
    ) {
        throw SifException::conflict('No unequivocal gift enrollment');
    }
    $giftCode = trim((string) ($enrollment['pag_observacions'] ?? ''));
    if ($giftCode === '' || strlen($giftCode) > 200) {
        throw SifException::conflict('No recoverable gift code');
    }
    $q = $legacyDb->prepare('SELECT ID, USAT FROM regal WHERE CODI = ? LIMIT 2');
    if (!$q || !$q->execute([$giftCode])) {
        throw SifException::unavailable('Gift lookup unavailable');
    }
    $gifts = $q->fetchAll(\PDO::FETCH_ASSOC);
    if (count($gifts) !== 1) {
        throw SifException::conflict('Ambiguous gift identity');
    }
    $gift = $gifts[0];
    $usedBy = (int) ($gift['USAT'] ?? 0);
    $giftId = (int) $gift['ID'];
    $q = $legacyDb->prepare('SELECT ID FROM inscripcions WHERE pag_observacions = ? LIMIT 2');
    if (!$q || !$q->execute([$giftCode])) {
        throw SifException::unavailable('Gift enrollment candidates unavailable');
    }
    $candidates = $q->fetchAll(\PDO::FETCH_COLUMN);
    if (count($candidates) !== 1 || (int) $candidates[0] !== $enrollmentId
        || ($usedBy !== 0 && $usedBy !== $enrollmentId)
    ) {
        throw SifException::conflict('Ambiguous gift enrollment');
    }
    $entitlements = new CommercialEntitlementRepository(new UuidGenerator());
    $entitlement = $entitlements->findByCodeHash($sifDb, hash('sha256', $giftCode), false);
    if (!is_array($entitlement) || ($entitlement['ENTITLEMENT_TYPE'] ?? null) !== 'GIFT') {
        throw SifException::conflict('Gift entitlement unavailable');
    }
    $snapshot = json_decode((string) ($entitlement['RULE_SNAPSHOT_JSON'] ?? ''), true);
    if (!is_array($snapshot) || (int) ($snapshot['legacy_gift_id'] ?? 0) !== $giftId) {
        throw SifException::conflict('Gift purchase identity mismatch');
    }
    $status = strtoupper((string) ($entitlement['STATUS'] ?? ''));
    $pending = ($enrollment['OBSERVACIONS'] ?? null) === LegacyGiftUsageReconciler::PENDING_MARKER;
    if ($status === 'CONSUMED') {
        $q = $sifDb->prepare(
            "SELECT SOURCE_TYPE, SOURCE_ID, STATUS FROM commercial_operation WHERE UUID_OPERATION = ?"
        );
        if (!$q || !$q->execute([(string) ($entitlement['CONSUMED_UUID_OPERATION'] ?? '')])) {
            throw SifException::unavailable('Consumed destination unavailable');
        }
        $destination = $q->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($destination) || $destination['SOURCE_TYPE'] !== 'INSCRIPCIO'
            || (string) $destination['SOURCE_ID'] !== (string) $enrollmentId
            || $destination['STATUS'] !== 'COMPLETED'
        ) {
            throw SifException::conflict('Consumed destination mismatch');
        }
        $state = $usedBy === $enrollmentId && !$pending
            ? 'CONSUMED_AND_LINKED' : 'CONSUMED_RECONCILIATION_REQUIRED';
    } elseif (in_array($status, ['ISSUED', 'ACTIVE', 'RESERVED'], true)
        && !$entitlements->isExpired($entitlement) && $usedBy === 0
    ) {
        $state = $pending ? 'PENDING_UNCONSUMED' : 'LEGACY_CANDIDATE_REVIEW';
    } else {
        $state = 'REVIEW';
    }
    if (!$apply) {
        echo json_encode([
            'ok' => true, 'read_only' => true, 'enrollment_id' => $enrollmentId,
            'gift_id' => $giftId, 'state' => $state,
            'entitlement_status' => $status,
            'note' => 'Inspection is not authorization to consume or proof of email delivery.',
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    if ($state === 'REVIEW' || $state === 'LEGACY_CANDIDATE_REVIEW') {
        throw SifException::conflict('Manual review required before recovery');
    }

    $orchestrator = new GiftRedemptionOrchestrator(
        new GiftRedemptionTrustedContextResolver($entitlements),
        new GiftEnrollmentStager(new UuidGenerator(), $entitlements),
        new GiftRedemptionService(
            $entitlements, new EnrollmentFundMovementRepository(new UuidGenerator())
        ),
        new LegacyGiftUsageReconciler()
    );
    $result = $orchestrator->execute(
        $sifDb, $legacyDb, $enrollmentId, $giftCode, 'WEB',
        'UC018-RECOVERY-INSC-' . $enrollmentId, 'gift-redemption-recovery-cli'
    );
    if (($result['redemption']['status'] ?? null) !== 'CONSUMED'
        || (string) ($result['redemption']['enrollment_id'] ?? '') !== (string) $enrollmentId
        || ($result['legacy_reconciliation']['status'] ?? null) !== 'RECONCILED'
        || (string) ($result['legacy_reconciliation']['enrollment_id'] ?? '') !== (string) $enrollmentId
        || (string) ($result['legacy_reconciliation']['gift_id'] ?? '') !== (string) $giftId
    ) {
        throw SifException::conflict('Recovery acknowledgement mismatch');
    }
    // Same durable bundle as the signed browser handoff; no direct SMTP.
    $bundle = (new GiftRedemptionNotificationBundleService(
        new NotificationOutboxRepository(new UuidGenerator())
    ))->enqueue($sifDb, $legacyDb, $enrollmentId, $result);
    echo json_encode([
        'ok' => true, 'read_only' => false, 'enrollment_id' => $enrollmentId,
        'gift_id' => $giftId, 'state' => 'CONSUMED_AND_LINKED',
        'notification_count' => count($bundle['notifications'] ?? []),
        'smtp_confirmed' => false,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    // Never print exception messages, credentials, codes or participant data.
    fwrite(STDERR, json_encode([
        'ok' => false, 'enrollment_id' => $enrollmentId,
        'state' => 'REVIEW', 'error_class' => get_class($exception),
    ], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
}
