<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\ManualGiftInvoicePayloadBuilder;
use Prisma\Sif\Service\ManualGiftInvoiceService;
use Prisma\Sif\Service\PaymentPayloadValidator;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

if (($config['env'] ?? 'local') === 'production') {
    fwrite(STDERR, "Refusing to process manual gift invoices with SIF_ENV=production.\n");
    exit(1);
}

[$selector, $input] = parseManualGiftArgs(array_slice($argv, 1));
$syncLegacy = in_array('--sync-legacy', array_slice($argv, 1), true);
if ($selector === null) {
    usage('process');
}

try {
    // Read an explicit operator recipient declaration from private stdin, not argv.
    if (in_array('--billing-confirmation-stdin', array_slice($argv, 1), true)) {
        $raw = stream_get_contents(STDIN, 16385);
        if (!is_string($raw) || strlen($raw) > 16384) {
            throw SifException::validation('Invalid manual gift fiscal confirmation input');
        }
        try {
            $input['manual_billing_confirmation'] = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw SifException::validation('Invalid manual gift fiscal confirmation JSON');
        }
        unset($raw);
    }
    $sifDb = ConnectionFactory::make($config);
    \Prisma\Sif\Service\PaymentCliReportAudit::start($sifDb, $config, 'process-manual-gift', 'CREATE');
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $invoiceService = new InvoiceService(
        new TransactionRunner($sifDb),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
        paymentAuditGateway: new \Prisma\Sif\Service\PaymentActionGateway($sifDb, new TransactionRunner($sifDb),
            new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator())),
        paymentAuditContext: array_replace(
            (new \Prisma\Sif\Service\PaymentAuditContextFactory())->forCli($config, 'process-manual-gift', 'CREATE', 'UC086_INVOICE_WITH_PAYMENT'),
            ['changeset' => ['scope' => 'INVOICE_WITH_PAYMENT', 'execution_boundary' => 'ATOMIC']]
        )
    );
    $service = new ManualGiftInvoiceService(
        new LegacyGiftSnapshotRepository(),
        new ManualGiftInvoicePayloadBuilder(),
        $invoiceService,
        $sifDb
    );

    if (($selector['type'] ?? '') === 'id') {
        $result = $service->issueByGiftIdFromManualPayment(
            $legacyDb,
            (int) ($selector['value'] ?? 0),
            $input
        );
    } else {
        $result = $service->issueByGiftCodeFromManualPayment(
            $legacyDb,
            (string) ($selector['value'] ?? ''),
            $input
        );
    }

    $result['legacy_sync_executed'] = false;
    $legacySync = $result['legacy_sync'] ?? null;
    // The fiscal result is already committed. This opt-in may update WEB
    // summaries only via UC-047's durable SIF journal; never issue/charge
    // a second time to recover a projection.
    if ($syncLegacy) {
        if (($result['ok'] ?? null) !== true || !is_array($legacySync)
            || !is_array($legacySync['relations'] ?? null)
            || $legacySync['relations'] === []
            || !is_string($result['uuid_factura'] ?? null)
            || trim($result['uuid_factura']) === ''
            || !is_string($result['num_visible'] ?? null)
            || trim($result['num_visible']) === ''
            || $sifDb->inTransaction() || $legacyDb->inTransaction()) {
            throw SifException::conflict('UC-047 REGAL requires committed SIF invoice and source relations');
        }
        $result['legacy_summary_projection'] = (new LegacySyncService(new LegacySyncRepository()))->syncAfterSifSuccess(
            Uc047LegacyWebWriterConnection::open($config, $legacyDb),
            $legacySync['relations'],
            (string) $result['uuid_factura'],
            (string) $result['num_visible'],
            (string) ($legacySync['estat_cobrament'] ?? 'PENDING'),
            $sifDb,
            isset($result['uuid_payment']) ? (string) $result['uuid_payment'] : null
        );
        if (($result['legacy_summary_projection']['status'] ?? null) !== 'VERIFIED'
            || !is_string($result['legacy_summary_projection']['projection_key'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $result['legacy_summary_projection']['projection_key']) !== 1) {
            throw SifException::conflict('UC-047 REGAL summary has no verified durable checkpoint');
        }
        $result['legacy_sync_executed'] = true;
    }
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

function parseManualGiftArgs(array $args): array
{
    $selector = null;
    $positionals = [];

    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (str_starts_with($arg, '--gift-id=')) {
            $selector = ['type' => 'id', 'value' => substr($arg, strlen('--gift-id='))];
            continue;
        }

        if (str_starts_with($arg, '--gift-code=')) {
            $selector = ['type' => 'code', 'value' => substr($arg, strlen('--gift-code='))];
            continue;
        }

        if (!str_starts_with($arg, '--')) {
            $positionals[] = $arg;
        }
    }

    $input = [
        'amount' => amount($positionals[0] ?? null),
        'movement_date' => movementDate($positionals[1] ?? null),
    ];

    foreach ([
        'reference' => ['--reference=', '--referencia=', '--referencia-bancaria='],
        'bank' => ['--bank=', '--banc='],
        'notes' => ['--notes=', '--obs=', '--observations='],
        'created_by' => ['--created-by=', '--user=', '--usuari='],
    ] as $key => $prefixes) {
        $value = optionValue($args, $prefixes);
        if ($value !== null) {
            $input[$key] = $value;
        }
    }

    return [$selector, $input];
}

function amount(mixed $value): string
{
    if ($value === null || $value === '') {
        usage('process');
    }

    if (!is_numeric($value)) {
        throw SifException::validation('Invalid payment amount');
    }

    $amount = (float) $value;
    if ($amount <= 0.0) {
        throw SifException::validation('Invalid payment amount');
    }

    return number_format($amount, 2, '.', '');
}

function movementDate(mixed $value): string
{
    if ($value === null || trim((string) $value) === '') {
        usage('process');
    }

    return trim((string) $value);
}

function optionValue(array $args, array $prefixes): ?string
{
    foreach ($args as $arg) {
        foreach ($prefixes as $prefix) {
            if (str_starts_with((string) $arg, $prefix)) {
                $value = trim(substr((string) $arg, strlen($prefix)));

                return $value === '' ? null : $value;
            }
        }
    }

    return null;
}

function usage(string $script): void
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-manual-gift.php (--gift-id=ID|--gift-code=CODI) AMOUNT MOVEMENT_DATE [--reference=REF] [--bank=BANK] [--notes=TEXT] [--created-by=USER] [--billing-confirmation-stdin] [--sync-legacy]\n"
    );
    exit(1);
}
