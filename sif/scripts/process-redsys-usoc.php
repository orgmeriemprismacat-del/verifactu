<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysUsocInvoiceService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process Redsys USOC invoices with SIF_ENV=production.\n");
    exit(1);
}

[$dsOrder, $usocAmount, $inscriptionId] = parseRedsysUsocArgs(array_slice($argv, 1));
if ($dsOrder === '' || $usocAmount === null || $inscriptionId === null) {
    usage('process');
}

try {
    $sifDb = ConnectionFactory::make($config);
    if(\Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested())
        throw new RuntimeException('Use the canonical Redsys queue and recover the original order');
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $notifications = new RedsysNotificationRepository();
    $invoiceService = new InvoiceService(
        new TransactionRunner($sifDb),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );
    $service = new RedsysUsocInvoiceService(
        $notifications,
        new LegacyUsocSnapshotRepository(),
        new LegacyUsocInvoicePayloadBuilder(),
        new RedsysInvoicePayloadBuilder($notifications),
        $invoiceService,
        novicePostcommit: \Prisma\Sif\Service\NovicePromotionUsocPostcommit::fromConfig($config)
    );

    $result = (new \Prisma\Sif\Service\PaymentProcessPhaseAudit())->run(
        $sifDb, $config, $dsOrder, 'redsys-usoc-cli',
        static function (\PDO $sifDb) use ($service, $legacyDb, $dsOrder, $usocAmount, $inscriptionId): array {
        $result = $service->issueStudentFromValidatedNotification($sifDb, $legacyDb, $dsOrder, $usocAmount, $inscriptionId);
        $result['entity_invoice_pending'] = $result['entity_invoice_pending'] ?? [
            'source_type' => 'USOC_ENTITAT',
            'requires_explicit_billing' => true,
            'entity_amount' => $usocAmount,
        ];
        $result['legacy_sync_executed'] = false;
        return $result;
    });
    unset($result['legacy_sync']);

    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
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
            $usocAmount = amount(substr($arg, strlen('--usoc-amount=')));
            continue;
        }

        if (str_starts_with($arg, '--entity-amount=')) {
            $usocAmount = amount(substr($arg, strlen('--entity-amount=')));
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

function amount(mixed $value): string
{
    $message = 'Invalid USOC entity amount';
    if (!is_string($value) && !is_int($value)) {
        throw SifException::validation($message);
    }
    try {
        $cents = \Prisma\Sif\Domain\DecimalAmount::cents($value);
    } catch (\InvalidArgumentException) {
        throw SifException::validation($message);
    }
    if ($cents <= 0) {
        throw SifException::validation($message);
    }
    return \Prisma\Sif\Domain\DecimalAmount::format($cents);
}

function usage(string $script): void
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-redsys-usoc.php DS_ORDER --usoc-amount=AMOUNT --id-insc=ID_INSC\n"
    );
    exit(1);
}
