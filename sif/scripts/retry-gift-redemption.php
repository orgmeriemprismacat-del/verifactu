<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\GiftRedemptionNotificationBundleService;
use Prisma\Sif\Service\GiftEnrollmentStager;
use Prisma\Sif\Service\GiftRedemptionOrchestrator;
use Prisma\Sif\Service\GiftRedemptionService;
use Prisma\Sif\Service\GiftRedemptionTrustedContextResolver;
use Prisma\Sif\Service\LegacyGiftUsageReconciler;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script is CLI-only.\n");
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
        fwrite(STDERR, "Unknown or duplicate argument\n");
        exit(2);
    }
}

if (!is_string($enrollmentId) || preg_match('/^[1-9][0-9]{0,9}$/D', $enrollmentId) !== 1
    || (int) $enrollmentId > 2147483647) {
    fwrite(STDERR, "Usage: php retry-gift-redemption.php --enrollment-id=<ID_INSC> [--apply]\n");
    exit(2);
}

$config = require dirname(__DIR__) . '/config/sif.php';
if ($apply && (!in_array($config['env'] ?? null, ['development', 'test', 'preproduction'], true)
    || ($config['env'] ?? null) !== getenv('SIF_ENV')
    || getenv('SIF_GIFT_REDEMPTION_RECOVERY_CLI_ENABLED') !== '1')) {
    fwrite(STDERR, "Recovery apply disabled in this environment\n");
    exit(2);
}
try {
    $sifDb = ConnectionFactory::make($config);
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $enrollmentId = (int) $enrollmentId;

    $statement = $legacyDb->prepare(
        'SELECT pag_observacions FROM inscripcions WHERE ID = ?'
    );
    $statement->execute([$enrollmentId]);
    $giftCode = trim((string) $statement->fetchColumn());
    if ($giftCode === '' || strlen($giftCode) > 200) {
        throw SifException::conflict('Committed gift enrollment has no recoverable gift code');
    }

    $entitlements = new CommercialEntitlementRepository(new UuidGenerator());
    $resolver = new GiftRedemptionTrustedContextResolver($entitlements);
    $trusted = $resolver->resolve($sifDb, $legacyDb, $enrollmentId, $giftCode);
    if (!$apply) {
        fwrite(STDOUT, json_encode([
            'ok' => true, 'read_only' => true, 'enrollment_id' => $enrollmentId,
            'entitlement_status' => $trusted['entitlement']['status'],
            'status' => 'RECOVERY_REQUIRES_CONFIRMATION',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        exit(0);
    }
    $orchestrator = new GiftRedemptionOrchestrator(
        $resolver,
        new GiftEnrollmentStager(new UuidGenerator(), $entitlements),
        new GiftRedemptionService(
            $entitlements,
            new EnrollmentFundMovementRepository(new UuidGenerator())
        ),
        new LegacyGiftUsageReconciler()
    );

    $result = $orchestrator->execute(
        $sifDb,
        $legacyDb,
        $enrollmentId,
        $giftCode,
        'WEB',
        'UC018-RECOVERY-INSC-' . $enrollmentId,
        'gift-redemption-recovery-cli'
    );

    if (($result['redemption']['status'] ?? null) !== 'CONSUMED'
        || (string) ($result['redemption']['enrollment_id'] ?? '') !== (string) $enrollmentId
        || ($result['legacy_reconciliation']['status'] ?? null) !== 'RECONCILED'
        || (string) ($result['legacy_reconciliation']['enrollment_id'] ?? '') !== (string) $enrollmentId) {
        throw SifException::conflict('Recovery acknowledgement unavailable');
    }
    $bundle = (new GiftRedemptionNotificationBundleService(new NotificationOutboxRepository(new UuidGenerator())))
        ->enqueue($sifDb, $legacyDb, $enrollmentId, $result);
    if (($bundle['count'] ?? null) !== 6) {
        throw SifException::conflict('Recovery notification acknowledgement unavailable');
    }

    fwrite(
        STDOUT,
        json_encode(
            [
                'ok' => true,
                'enrollment_id' => $enrollmentId,
                'status' => 'RECONCILED',
                'uuid_operation' => $result['stage']['uuid_operation'],
                'uuid_entitlement' => $result['stage']['uuid_entitlement'],
                'notification_count' => 6,
                'mail_sent' => false,
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        ) . PHP_EOL
    );
    exit(0);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        json_encode(
            [
                'ok' => false,
                'enrollment_id' => $enrollmentId,
                'error_class' => get_class($exception),
                'status' => 'GIFT_REDEMPTION_RECOVERY_UNAVAILABLE',
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        ) . PHP_EOL
    );
    exit(1);
}
