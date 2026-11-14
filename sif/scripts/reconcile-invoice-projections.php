<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalInvoiceMetadata;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\StrictMoneyCents;

/**
 * Deliberate one-invoice-at-a-time projection repair. No fiscal payload,
 * hash, AEAT state, invoice identity, receipt, or PDF is ever rewritten.
 *
 * Default: read-only preview.
 * Apply: DEVELOPMENT only, explicit invoice allowlist AND two independent
 * operator acknowledgements. Never run this as a scheduled worker.
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

$options = array_slice($argv, 1);
$invoiceNumbers = [];
$apply = false;
$ack = false;
foreach ($options as $option) {
    if (str_starts_with($option, '--invoice=')) {
        $value = substr($option, strlen('--invoice='));
        if (preg_match('/^[AR][0-9]{4}\\/[0-9]{1,10}$/D', $value) !== 1) {
            fwrite(STDERR, "Invalid --invoice number\n");
            exit(2);
        }
        $invoiceNumbers[$value] = true;
    } elseif ($option === '--apply') {
        $apply = true;
    } elseif ($option === '--ack-projection-only') {
        $ack = true;
    } else {
        fwrite(STDERR, "Unknown option: {$option}\n");
        exit(2);
    }
}
if ($invoiceNumbers === [] || count($invoiceNumbers) > 30) {
    fwrite(STDERR, "Provide 1-30 explicit --invoice=A2026/000123 options. Preview is the default.\n");
    exit(2);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? '')));
if ($apply && (
    $environment !== 'development'
    || !$ack
    || getenv('SIF_PROJECTION_REPAIR_DEV_APPROVED') !== '1'
)) {
    fwrite(STDERR, "Write blocked: development only; --ack-projection-only and SIF_PROJECTION_REPAIR_DEV_APPROVED=1 required.\n");
    exit(2);
}

$db = ConnectionFactory::make($config);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// SIF_ENV alone is not proof of a physical database destination. A DEV
// runtime can be accidentally pointed at PRE/PROD by a wrong private DSN.
// Never execute even one projection UPDATE outside the actual sif_dev schema.
$physicalDatabase = (string) $db->query('SELECT DATABASE()')->fetchColumn();
if ($apply && ($physicalDatabase !== 'sif_dev' || $db->inTransaction())) {
    fwrite(STDERR, "Write blocked: physical database must be sif_dev with no active transaction.\n");
    exit(2);
}
$report = [];
$failed = false;

foreach (array_keys($invoiceNumbers) as $number) {
    try {
        if ($apply) {
            $db->beginTransaction();
        }
        $lock = $apply ? ' FOR UPDATE' : '';
        $stmt = $db->prepare('SELECT * FROM factura WHERE NUM_VISIBLE = ?' . $lock);
        $stmt->execute([$number]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($invoice) || strtoupper((string) $invoice['SOURCE_CHANNEL']) === 'MIGRACIO'
            || strtoupper((string) $invoice['ESTAT_AEAT']) === 'NO_VERIFACTU') {
            throw new RuntimeException('Invoice absent or not a native immutable SIF ALTA');
        }

        $stmt = $db->prepare(
            'SELECT * FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = \'ALTA\'
             ORDER BY FISCAL_ORDER ASC, ID ASC LIMIT 1' . $lock
        );
        $stmt->execute([$invoice['UUID_FACTURA']]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($record)) {
            throw new RuntimeException('Missing original ALTA registration');
        }

        $payload = json_decode((string) $record['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload)
            || ($payload['uuid_factura'] ?? null) !== (string) $invoice['UUID_FACTURA']
            || ($payload['num_visible'] ?? null) !== (string) $invoice['NUM_VISIBLE']
            || ($payload['fiscal_snapshot']['invoice']['number'] ?? null) !== (string) $invoice['NUM_VISIBLE']
            || ($payload['aeat']['record']['IDFactura']['NumSerieFactura'] ?? null) !== (string) $invoice['NUM_VISIBLE']
        ) {
            throw new RuntimeException('Frozen invoice identity does not match the persisted invoice');
        }
        $calculated = (new HashCalculator())->calculate(
            $payload, $record['HASH_FACT_ANT'] === null ? null : (string) $record['HASH_FACT_ANT']
        );
        if (!hash_equals(strtolower((string) $record['HASH_FACT']), strtolower($calculated))) {
            throw new RuntimeException('Original fiscal hash cannot be reproduced; no repair');
        }

        $metadata = FiscalInvoiceMetadata::fromFrozenRecord($payload);
        $invoiceFields = [
            'EMISSOR_NIF' => $metadata['issuer_nif'],
            'EMISSOR_NOM' => $metadata['issuer_name'],
            'DESCRIPCIO_OPERACIO' => $metadata['description'],
            'SIF_CODE' => $metadata['sif_code'],
            'SIF_VERSION' => $metadata['sif_version'],
            'PRODUCTOR_NIF' => $metadata['producer_nif'],
            'GENERATED_TIMEZONE' => $metadata['generated_timezone'],
        ];
        $recordFields = [
            'SIF_CODE' => $metadata['sif_code'],
            'SIF_VERSION' => $metadata['sif_version'],
            'PRODUCTOR_NIF' => $metadata['producer_nif'],
            'GENERATED_TIMEZONE' => $metadata['generated_timezone'],
        ];
        foreach ([[$invoice, $invoiceFields], [$record, $recordFields]] as [$row, $fields]) {
            foreach ($fields as $column => $expected) {
                if ($row[$column] !== null && (string) $row[$column] !== $expected) {
                    throw new RuntimeException("Existing {$column} conflicts with sealed snapshot");
                }
            }
        }

        // Confirmed CHARGE and REFUND are the only CASH movements; a CREDIT
        // COMPENSATION cannot itself supply DATA_PAGAMENT.
        $cash = $db->prepare(
            "SELECT COALESCE(SUM(CASE
                       WHEN pt.TIPUS_MOVIMENT = 'CHARGE' THEN pa.IMPORT_ASSIGNAT
                       WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT
                       ELSE 0 END), 0) AS NET_CASH,
                    MAX(CASE WHEN pt.TIPUS_MOVIMENT = 'CHARGE'
                        THEN pt.DATA_MOVIMENT END) AS LAST_CHARGE_AT
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'"
        );
        $cash->execute([$invoice['UUID_FACTURA']]);
        $cashRow = $cash->fetch(PDO::FETCH_ASSOC);
        $netCash = StrictMoneyCents::parse(ExactSqlDecimal::normalize($cashRow['NET_CASH'] ?? '0.00'));
        $total = StrictMoneyCents::parse((string) $invoice['TOTAL']);
        $fullyCashPaid = in_array($invoice['ESTAT_COBRAMENT'], ['PAID', 'OVERPAID'], true)
            && $total > 0 && $netCash >= $total;
        $paymentDate = $fullyCashPaid ? ($cashRow['LAST_CHARGE_AT'] ?? null) : null;

        $invoiceFields['DATA_PAGAMENT'] = $paymentDate;
        $pendingInvoice = [];
        foreach ($invoiceFields as $column => $expected) {
            if ($invoice[$column] === null && $expected !== null) {
                $pendingInvoice[$column] = $expected;
            }
        }
        $pendingRecord = [];
        foreach ($recordFields as $column => $expected) {
            if ($record[$column] === null) {
                $pendingRecord[$column] = $expected;
            }
        }
        if ($apply) {
            // Prepared column names come exclusively from the fixed allowlist
            // above, never from user arguments. Locks cover both source rows.
            if ($pendingInvoice !== []) {
                $updates = [];
                $values = [];
                foreach ($pendingInvoice as $column => $value) {
                    $updates[] = "{$column} = ?";
                    $values[] = $value;
                }
                $values[] = $invoice['UUID_FACTURA'];
                $db->prepare('UPDATE factura SET ' . implode(', ', $updates) .
                    ' WHERE UUID_FACTURA = ?')->execute($values);
            }
            if ($pendingRecord !== []) {
                $updates = [];
                $values = [];
                foreach ($pendingRecord as $column => $value) {
                    $updates[] = "{$column} = ?";
                    $values[] = $value;
                }
                $values[] = $record['ID'];
                $db->prepare('UPDATE factura_registres SET ' . implode(', ', $updates) .
                    ' WHERE ID = ?')->execute($values);
            }

            $verify = $db->prepare('SELECT HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON
                FROM factura_registres WHERE ID = ?');
            $verify->execute([$record['ID']]);
            $after = $verify->fetch(PDO::FETCH_ASSOC);
            if (!is_array($after)
                || $after['HASH_FACT'] !== $record['HASH_FACT']
                || $after['HASH_FACT_ANT'] !== $record['HASH_FACT_ANT']
                || $after['PAYLOAD_JSON'] !== $record['PAYLOAD_JSON']) {
                throw new RuntimeException('Fiscal ALTA payload/hash changed; rollback');
            }
            $db->commit();
        }

        $report[] = [
            'invoice' => $number, 'fiscal_record_id' => $record['ID'],
            'payment_status' => $invoice['ESTAT_COBRAMENT'],
            'net_cash' => $cashRow['NET_CASH'] ?? '0.00',
            'invoice_projection_columns' => array_keys($pendingInvoice),
            'record_projection_columns' => array_keys($pendingRecord),
            'operation' => $apply ? 'APPLIED_IN_DEV' : 'DRY_RUN',
        ];
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $failed = true;
        $report[] = ['invoice' => $number, 'status' => 'SKIPPED_CONFLICT',
            'error' => $error->getMessage()];
    }
}
echo json_encode(['ok' => !$failed, 'environment' => $environment,
    'apply' => $apply, 'immutable_fiscal_payload_unchanged' => true,
    'results' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
exit($failed ? 1 : 0);
