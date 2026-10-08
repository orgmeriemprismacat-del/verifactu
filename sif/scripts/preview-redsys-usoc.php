<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to preview Redsys USOC invoices with SIF_ENV=production.\n");
    exit(1);
}

[$dsOrder, $expectedUsocAmount, $expectedInscriptionId] = parseRedsysUsocArgs(array_slice($argv, 1));
if ($dsOrder === '') {
    usage('preview');
}

try {
    $sifDb = ConnectionFactory::make($config);
    $notifications = new RedsysNotificationRepository();
    validatedNotification($notifications, $sifDb, $dsOrder);

    $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
    if (!is_array($intent)
        || strtoupper(trim((string) ($intent['SOURCE_TYPE'] ?? ''))) !== 'USOC_ALUMNE'
    ) {
        throw SifException::validation('USOC_ALUMNE Redsys intent not found');
    }
    $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
    if (!is_array($snapshot)) {
        throw SifException::validation('Invalid USOC_ALUMNE Redsys intent snapshot');
    }

    $snapshotEntityAmount = amount(
        $snapshot['usoc']['entity_amount'] ?? null,
        'Invalid USOC entity amount in frozen snapshot'
    );
    $snapshotInscriptionId = (int) ($snapshot['inscription']['ID'] ?? 0);
    if ($snapshotInscriptionId <= 0) {
        throw SifException::validation('Invalid USOC inscription ID in frozen snapshot');
    }
    if ($expectedUsocAmount !== null && $expectedUsocAmount !== $snapshotEntityAmount) {
        throw SifException::conflict('USOC entity amount does not match frozen intent snapshot');
    }
    if ($expectedInscriptionId !== null && $expectedInscriptionId !== $snapshotInscriptionId) {
        throw SifException::conflict('USOC inscription does not match frozen intent snapshot');
    }
    $idpag = (int) ($intent['IDPAG'] ?? 0);
    if ($idpag <= 0) {
        throw SifException::validation('Invalid USOC IDPAG in Redsys intent');
    }
    $basePayload = (new LegacyUsocInvoicePayloadBuilder())->buildStudentPayload($snapshot);
    $payload = (new RedsysInvoicePayloadBuilder($notifications))
        ->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);

    echo json_encode([
        'ok' => true,
        'dry_run' => true,
        'ds_order' => $dsOrder,
        'usoc_amount' => $snapshotEntityAmount,
        'entity_invoice_pending' => [
            'source_type' => 'USOC_ENTITAT',
            'requires_explicit_billing' => true,
            'entity_amount' => $snapshotEntityAmount,
            'student_invoice_uuid' => null,
            'idpag' => $idpag,
            'id_insc' => $snapshotInscriptionId,
        ],
        'payload' => $payload,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'dry_run' => true,
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function parseRedsysUsocArgs(array $args): array
{
    $dsOrder = '';
    $usocAmount = null;
    $inscriptionId = null;

    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (str_starts_with($arg, '--usoc-amount=')) {
            $usocAmount = amount(substr($arg, strlen('--usoc-amount=')), 'Invalid USOC entity amount');
            continue;
        }

        if (str_starts_with($arg, '--entity-amount=')) {
            $usocAmount = amount(substr($arg, strlen('--entity-amount=')), 'Invalid USOC entity amount');
            continue;
        }

        if (str_starts_with($arg, '--id-insc=')) {
            $value = substr($arg, strlen('--id-insc='));
            if (!is_numeric($value) || (int) $value <= 0) {
                throw SifException::validation('Invalid USOC inscription ID');
            }
            $inscriptionId = (int) $value;
            continue;
        }

        if (!str_starts_with($arg, '--') && $dsOrder === '') {
            $dsOrder = trim($arg);
        }
    }

    return [$dsOrder, $usocAmount, $inscriptionId];
}

function validatedNotification(RedsysNotificationRepository $notifications, \PDO $sifDb, string $dsOrder): array
{
    $notification = $notifications->findByDsOrder($sifDb, $dsOrder);
    if ($notification === null) {
        throw SifException::validation('Redsys notification not found');
    }

    if ((string) $notification['STATUS'] !== 'VALIDATED') {
        throw SifException::conflict('Redsys notification is not validated');
    }

    return $notification;
}

function amount(mixed $value, string $message): string
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        throw SifException::validation($message);
    }

    $amount = (float) $value;
    if ($amount <= 0.0) {
        throw SifException::validation($message);
    }

    return number_format($amount, 2, '.', '');
}

function usage(string $script): void
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-redsys-usoc.php DS_ORDER [--usoc-amount=AMOUNT] [--id-insc=ID_INSC]\n"
    );
    exit(1);
}
