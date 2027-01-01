<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Aeat\FiscalInvoiceMetadata;
use Prisma\Sif\Aeat\RegistrationSnapshot;
use Prisma\Sif\Domain\FiscalInvoiceNumber;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupInvoiceDiscountLineSplitter;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\SharedInstallmentFiscalLinkPolicy;

final class InvoiceRepository
{
    private const REGISTER_CONTROL_GENERATOR_VERSION = 'invoice-repository-v2-aeat-central-mapper';
    public function __construct(
        private UuidGenerator $uuidGenerator,
        private HashCalculator $hashCalculator,
        private ?OperationLineInvoiceLinkRepository $operationLineLinks = null,
        private ?FiscalSnapshotFactory $fiscalSnapshots = null,
        private ?RegistrationSnapshot $registrationSnapshots = null
    ) {
        $this->operationLineLinks ??= new OperationLineInvoiceLinkRepository();
        $this->fiscalSnapshots ??= new FiscalSnapshotFactory();
        $this->registrationSnapshots ??= new RegistrationSnapshot();
    }

    public function findByIdempotencyKey(\PDO $db, string $key, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM factura WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function statusProjection(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT f.ESTAT_FACTURA, f.ESTAT_COBRAMENT, f.ESTAT_AEAT,
                    (SELECT fr.FISCAL_ORDER
                     FROM factura_registres fr
                     WHERE fr.UUID_FACTURA = f.UUID_FACTURA
                     ORDER BY fr.FISCAL_ORDER DESC
                     LIMIT 1) AS FISCAL_ORDER,
                    (SELECT fq.STATUS
                     FROM fiscal_queue fq
                     WHERE fq.UUID_FACTURA = f.UUID_FACTURA
                     ORDER BY fq.ID DESC
                     LIMIT 1) AS FISCAL_QUEUE_STATUS,
                    (SELECT j.STATUS
                     FROM document_job j
                     WHERE j.UUID_FACTURA = f.UUID_FACTURA
                       AND j.DOCUMENT_TYPE = \'PDF\'
                     ORDER BY j.CREATED_AT DESC, j.ID DESC
                     LIMIT 1) AS PDF_JOB_STATUS,
                    (SELECT fd.ESTAT
                     FROM factura_documents fd
                     WHERE fd.UUID_FACTURA = f.UUID_FACTURA
                       AND fd.TIPUS = \'PDF\' AND fd.ESTAT = \'READY\'
                     ORDER BY fd.CREATED_AT DESC, fd.ID DESC
                     LIMIT 1) AS PDF_DOCUMENT_STATUS,
                    (SELECT fd.ESTAT
                     FROM factura_documents fd
                     WHERE fd.UUID_FACTURA = f.UUID_FACTURA
                     ORDER BY fd.CREATED_AT DESC, fd.ID DESC
                     LIMIT 1) AS DOCUMENT_STATUS,
                    (SELECT fd.TIPUS
                     FROM factura_documents fd
                     WHERE fd.UUID_FACTURA = f.UUID_FACTURA
                     ORDER BY fd.CREATED_AT DESC, fd.ID DESC
                     LIMIT 1) AS DOCUMENT_TYPE
             FROM factura f
             WHERE f.UUID_FACTURA = ?
             LIMIT 1'
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new \RuntimeException('Invoice status projection could not be loaded.');
        }

        return [
            'invoice_status' => (string) $row['ESTAT_FACTURA'],
            'payment_status' => (string) $row['ESTAT_COBRAMENT'],
            'aeat_status' => (string) $row['ESTAT_AEAT'],
            'fiscal_order' => $row['FISCAL_ORDER'] === null ? null : (int) $row['FISCAL_ORDER'],
            'fiscal_queue_status' => $row['FISCAL_QUEUE_STATUS'] === null
                ? null
                : (string) $row['FISCAL_QUEUE_STATUS'],
            'document_status' => $row['DOCUMENT_STATUS'] === null ? null : (string) $row['DOCUMENT_STATUS'],
            'document_type' => $row['DOCUMENT_TYPE'] === null ? null : (string) $row['DOCUMENT_TYPE'],
            'pdf_status' => $row['PDF_JOB_STATUS'] === null
                ? ($row['PDF_DOCUMENT_STATUS'] === 'READY' ? 'READY' : 'NOT_ENQUEUED')
                : (string) $row['PDF_JOB_STATUS'],
        ];
    }

    public function lockChainState(\PDO $db): array
    {
        $row = $db->query('SELECT * FROM fiscal_chain_state WHERE ID = 1 FOR UPDATE')->fetch(\PDO::FETCH_ASSOC);

        if ($row !== false) {
            return $row;
        }

        $db->exec('INSERT INTO fiscal_chain_state (ID, LAST_FISCAL_ORDER, LAST_HASH) VALUES (1, 0, NULL)');

        return [
            'LAST_FISCAL_ORDER' => 0,
            'LAST_HASH' => null,
        ];
    }

    public function createInvoiceGraph(\PDO $db, array $payload, int $seq, array $chainState, bool $courseInstallment = false,
        ?\Prisma\Sif\Service\Uc004MultilineInitialIssue $initialOwner = null): array
    {
        // The V7 capability is minted by the initial owner under the real
        // cross-channel lease. Never authorize V7 from a payload alone.
        if ($initialOwner !== null) {
            if ($courseInstallment || ($payload['uc004_context']['line_schema'] ?? null) !== \Prisma\Sif\Service\Uc004MultilineModel::SCHEMA)
                throw SifException::conflict('UC004 fiscal graph owner does not match the issue route');
            $initialOwner->authorizeGraphWrite($db, $payload);
        } else {
            \Prisma\Sif\Service\Uc004MultilineModel::assertIssueSupported($payload);
        }
        $enrollmentOrigins=array_filter($payload['relations']??[],static fn($r)=>is_array($r)
            &&strtoupper((string)($r['source_type']??''))==='INSCRIPCIO'
            &&strtoupper((string)($r['relation_type']??'ORIGIN'))==='ORIGIN');
        if($enrollmentOrigins!==[])\Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertRelations($db,$enrollmentOrigins);
        $original=$payload['rectification']['original_invoice_uuid']??null;
        if(is_string($original))\Prisma\Sif\Service\InvoicePaymentReservationGuard::assertAvailable($db,$original);
        $uuid = $this->uuidGenerator->generate();
        $year = (int) ($payload['year'] ?? date('Y'));
        $numVisible = FiscalInvoiceNumber::format((string) $payload['series'], $year, $seq);
        $fiscalOrder = (int) $chainState['LAST_FISCAL_ORDER'] + 1;
        $previousHash = $chainState['LAST_HASH'] ?? null;

        $issuedAt = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        // If this transaction spans midnight on 31 December, the year chosen
        // before the sequence lock must not disagree with the actual issue date.
        // Throwing here rolls back both the reserved sequence and fiscal graph.
        if ((int) $issuedAt->format('Y') !== $year) {
            throw SifException::validation(
                'Fiscal year changed during issuance; retry with the new issue year'
            );
        }
        $fiscalSnapshot = $this->fiscalSnapshots->freeze($payload, $numVisible, $issuedAt);
        $recordPayload = $this->recordPayload(
            $payload,
            $uuid,
            $numVisible,
            $fiscalOrder,
            $fiscalSnapshot
        );
        $recordPayload['aeat'] = $this->registrationSnapshots->invoice(
            $db,
            $chainState,
            $fiscalSnapshot,
            $issuedAt
        );
        // Freeze the PDF presentation at issuance, not at asynchronous render time.
        // Missing marker retains the historical QR-on contract and existing hashes.
        if (!\Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled()) {
            $recordPayload['fiscal_qr_enabled'] = false;
        }
        // Distinct immutable issuance provenance for transitional PDF delivery.
        // This is not a classification of the backlog or an AEAT release authorization.
        if (!\Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()) {
            $recordPayload['aeat_send_enabled_at_issue'] = false;
        }
        $hash = $this->hashCalculator->calculate($recordPayload, $previousHash);
        $jsonPayload = $this->encodePayload($recordPayload);
        $metadata = FiscalInvoiceMetadata::fromFrozenRecord($recordPayload);

        $this->insertInvoice($db, $payload, $uuid, $year, $seq, $numVisible, $issuedAt, $fiscalSnapshot, $metadata);
        $lineIdsBySource = $this->insertLines($db, $payload, $uuid, $courseInstallment);
        $fiscalRecordId = $this->insertFiscalRecord(
            $db,
            $uuid,
            $fiscalOrder,
            $hash,
            $previousHash,
            $jsonPayload,
            $metadata
        );
        $this->insertFiscalRecordControl($db, $fiscalRecordId, $chainState, $payload);
        $this->updateChainState($db, $fiscalOrder, $hash);
        $this->insertFiscalQueue($db, $uuid, $payload['idempotency_key'], $jsonPayload);
        $this->insertRelations($db, $payload, $uuid, $lineIdsBySource);
        // Same SIF transaction as invoice, lines and fiscal_queue. WEB is
        // deliberately NOT contacted during issuance: a WEB outage must never
        // cause a second invoice. Explicit deployment switch requires the
        // additive outbox migration to be present before activation.
        if (getenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED') === '1') {
            (new \Prisma\Sif\Service\WebInvoiceRelationOutbox())->enqueue($db, $uuid);
        }
        if (getenv('SIF_LEGACY_INVOICE_COMPAT_ENABLED') === '1'
            && \Prisma\Sif\Service\TransitionalInvoiceCompatCron::enabled()) {
            (new \Prisma\Sif\Service\WebInvoiceRelationOutbox(true))->enqueue($db, $uuid);
        }

        return [
            'uuid_factura' => $uuid,
            'num_visible' => $numVisible,
            'fiscal_order' => $fiscalOrder,
            'fiscal_record_id' => $fiscalRecordId,
            'hash' => $hash,
        ];
    }

    private function insertInvoice(\PDO $db, array $payload, string $uuid, int $year, int $seq, string $numVisible,
        \DateTimeImmutable $issuedAt, array $fiscalSnapshot, array $metadata): void
    {
        $stmt = $db->prepare(
            'INSERT INTO factura (
                UUID_FACTURA, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH, TIPUS_SERIE, ANY_FACT, NUM_SEQ, NUM_VISIBLE,
                TIPUS_FACTURA, DATA_EMISSIO, DATA_OPERACIO, EMESA_ABANS_COBRAMENT, E_FACT, ESTAT_COBRAMENT,
                ESTAT_FACTURA, ESTAT_AEAT, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_ADRECA,
                BILLING_CP, BILLING_POBLACIO, BILLING_PROVINCIA, BILLING_PAIS, BILLING_EMAIL,
                IMPORT_BASE, DESC_IMPORT, BASE_IMPOSABLE, IVA_REGIM, IVA_PCT, IVA_IMPORT,
                CAUSA_EXEMPCIO_NO_SUBJECTA, TOTAL, SOURCE_CHANNEL, CREATED_BY,
                EMISSOR_NIF, EMISSOR_NOM, DESCRIPCIO_OPERACIO, SIF_CODE, SIF_VERSION,
                PRODUCTOR_NIF, GENERATED_TIMEZONE
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'ISSUED\', \'PENDING\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $uuid,
            $payload['idempotency_key'],
            (new PayloadIdempotencyValidator())->calculateHash($payload),
            $payload['series'],
            $year,
            $seq,
            $numVisible,
            $payload['type'],
            $issuedAt->format('Y-m-d H:i:s'),
            ($fiscalSnapshot['invoice']['operation_date'] ?? null) === null
                ? null
                : $fiscalSnapshot['invoice']['operation_date'] . ' 00:00:00',
            !empty($payload['emesa_abans_cobrament']) ? 1 : 0,
            ($payload['uc004_invoice_before_payment'] ?? null) === 1
                ? InvoiceBeforePaymentPayloadBuilder::electronicFlag($payload) : 0,
            isset($payload['payment']) ? 'PAID' : 'PENDING',
            $payload['billing']['name'],
            $payload['billing']['nif'],
            $payload['billing']['address'] ?? null,
            $payload['billing']['cp'] ?? null,
            $payload['billing']['city'] ?? null,
            $payload['billing']['province'] ?? null,
            $payload['billing']['country'] ?? 'ES',
            $payload['billing']['email'] ?? null,
            $payload['totals']['import_base'],
            $payload['totals']['discount'] ?? '0.00',
            $payload['totals']['taxable_base'],
            $payload['totals']['iva_regim'],
            $payload['totals']['iva_pct'] ?? '0.00',
            $payload['totals']['iva_import'] ?? '0.00',
            $payload['totals']['exemption_reason'] ?? null,
            $payload['totals']['total'],
            $payload['source_channel'],
            $payload['created_by'] ?? null,
            $metadata['issuer_nif'],
            $metadata['issuer_name'],
            $metadata['description'],
            $metadata['sif_code'],
            $metadata['sif_version'],
            $metadata['producer_nif'],
            $metadata['generated_timezone'],
        ]);
    }

    private function insertLines(\PDO $db, array $payload, string $uuid, bool $courseInstallment): array
    {
        $stmt = $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, DETALL, QUANTITAT, PREU_UNITARI,
                IMPORT_BASE, DESC_ORIGEN, DESC_MODE, DESC_ID, DESC_CODI_PROMO,
                DESC_PCT, DESC_IMPORT, DESC_TEXT_VISIBLE, DESC_MOTIU_INTERN,
                BASE_IMPOSABLE, IVA_REGIM, IVA_PCT, IVA_IMPORT, CAUSA_EXEMPCIO_NO_SUBJECTA, TOTAL,
                SOURCE_TYPE, SOURCE_ID
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $lineIdsBySource = [];
        $groupedOrigins = isset($payload['uc004_context']['line_schema'])
            ? \Prisma\Sif\Service\GroupedUc004Coverage::validate($payload) : null;
        // Explicit NET manifest is opt-in for the new installment graph.
        // Never silently materialize every commercial line for its gross
        // positive fiscal total (or, worse, the whole invoice total).
        $sharedLinks = array_key_exists('shared_net_line_links', $payload)
            ? (new SharedInstallmentFiscalLinkPolicy())->validate($payload)
            : null;
        if ($sharedLinks !== null && !$courseInstallment) {
            throw SifException::conflict(
                'Shared partial fiscal links require an explicitly authorized installment issuer'
            );
        }

        // The legacy GRUP issuer uses one commercial line per enrollment.
        // With separate visible discounts the linked amount MUST be that
        // enrollment's NET, never its gross product row or the group's total.
        // Shared installments already carry their own locked NET manifest.
        $groupNetByIndex = null;
        if ($sharedLinks === null && ($payload['source_type'] ?? null) === 'GRUP') {
            foreach ($payload['lines'] as $candidate) {
                if (is_array($candidate)
                    && is_string($candidate['total'] ?? null)
                    && str_starts_with($candidate['total'], '-')) {
                    // The legacy/manual GRUP payload can legitimately carry
                    // its discount inside each enrollment row. Apply the new
                    // NET-link policy only to *separate negative fiscal rows*.
                    $groupNetByIndex = (new GroupInvoiceDiscountLineSplitter())
                        ->linkedNetByProductIndex($payload);
                    break;
                }
            }
        }

        foreach ($payload['lines'] as $index => $line) {
            $stmt->execute([
                $uuid, $index + 1, $line['concept'], $line['detail'] ?? null,
                $line['quantity'], $line['unit_price'], $line['import_base'] ?? $line['base'],
                $line['discount_origin'] ?? null, $line['discount_mode'] ?? null,
                $line['discount_id'] ?? null, $line['discount_code'] ?? null,
                $line['discount_pct'] ?? null, $line['discount_amount'] ?? '0.00',
                $line['discount_text'] ?? null, $line['discount_internal_reason'] ?? null,
                $line['taxable_base'] ?? $line['base'], $line['iva_regim'],
                $line['iva_pct'] ?? '0.00', $line['iva_import'] ?? '0.00',
                $line['exemption_reason'] ?? null, $line['total'],
                $line['source_type'] ?? null, $line['source_id'] ?? null,
            ]);

            $invoiceLineId = (int) $db->lastInsertId();
            $sourceKey = $this->sourceKey($line['source_type'] ?? null, $line['source_id'] ?? null);
            if ($sourceKey !== null) {
                $lineIdsBySource[$sourceKey][] = $invoiceLineId;
            }

            if ($groupedOrigins !== null && $index === 0) {
                foreach (array_keys($groupedOrigins) as $memberId) {
                    $lineIdsBySource['INSCRIPCIO|' . $memberId] = [$invoiceLineId];
                }
            }
            $uuidOperationLine = trim((string) ($line['uuid_operation_line'] ?? ''));
            if ($sharedLinks !== null) {
                if (isset($sharedLinks[$index])) {
                    $netAmount = $sharedLinks[$index]['net_amount'];
                    $this->assertOperationLineMaterialization(
                        $db, $payload, $line, $uuidOperationLine, true, $netAmount
                    );
                    $this->operationLineLinks->link(
                        $db, $uuidOperationLine, $invoiceLineId, $netAmount,
                        $this->commercialLineNetAmount($db, $uuidOperationLine)
                    );
                }
                // Discount rows cannot acquire a fiscal origin or an
                // operation link. The pure manifest policy enforces this.
                continue;
            }
            if ($uuidOperationLine !== '') {
                $explicitGroupNet = $groupNetByIndex[$index] ?? null;
                $this->assertOperationLineMaterialization(
                    $db,
                    $payload,
                    $line,
                    $uuidOperationLine,
                    $courseInstallment,
                    $explicitGroupNet
                );
                // Each GRUP course row links only its own NET after discount.
                // The existing one-product course discount rule is unchanged.
                $linkedAmount = $explicitGroupNet
                    ?? ($this->hasSeparatedDiscountRows($payload)
                        ? (string) $payload['totals']['total']
                        : (string) $line['total']);
                $this->operationLineLinks->link(
                    $db,
                    $uuidOperationLine,
                    $invoiceLineId,
                    $linkedAmount,
                    $this->commercialLineNetAmount($db, $uuidOperationLine)
                );
            }
        }

        return $lineIdsBySource;
    }

    private function assertOperationLineMaterialization(
        \PDO $db,
        array $payload,
        array $line,
        string $uuidOperationLine,
        bool $courseInstallment,
        ?string $explicitNetAmount = null
    ): void {
        $uuidOperation = strtolower(trim((string) ($payload['uuid_operation'] ?? '')));
        $uuidOperationLine = strtolower(trim($uuidOperationLine));
        if ($uuidOperation === '') {
            throw SifException::validation(
                'Commercial operation line requires commercial operation UUID'
            );
        }

        $stmt = $db->prepare(
            'SELECT UUID_OPERATION, NET_AMOUNT
             FROM commercial_operation_line
             WHERE UUID_LINE = ?
             FOR UPDATE'
        );
        $stmt->execute([$uuidOperationLine]);
        $commercialLine = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($commercialLine === false) {
            throw SifException::conflict('Commercial operation line does not exist');
        }

        if (strtolower((string) $commercialLine['UUID_OPERATION']) !== $uuidOperation) {
            throw SifException::conflict(
                'Commercial operation line belongs to a different commercial operation'
            );
        }

        $fiscalLineAmount = $explicitNetAmount ?? (
            $this->hasSeparatedDiscountRows($payload)
                ? ($payload['totals']['total'] ?? null)
                : ($line['total'] ?? null)
        );
        $current = $this->exactCents($fiscalLineAmount);
        $contract = $this->exactCents($commercialLine['NET_AMOUNT']);
        if ($current <= 0 || $contract <= 0 || $current > $contract
            || (!$courseInstallment && $current !== $contract)) {
            throw SifException::conflict(
                'Fiscal installment must be positive and within the commercial operation line net total'
            );
        }

        // Do not require one fiscal invoice to materialize the WHOLE
        // commercial obligation: 50 + 40 may materialize one 90 EUR
        // operation line. The cumulative cap is enforced when linking.
    }

    private function commercialLineNetAmount(\PDO $db, string $uuidOperationLine): string
    {
        $stmt = $db->prepare(
            'SELECT NET_AMOUNT FROM commercial_operation_line WHERE UUID_LINE = ? FOR UPDATE'
        );
        $stmt->execute([$uuidOperationLine]);
        $amount = $stmt->fetchColumn();
        if ($amount === false) {
            throw SifException::conflict('Missing commercial operation line for invoice coverage');
        }
        return (string) $amount;
    }

    /**
     * Exact signed DECIMAL parser. No float and no silent rounding of cents.
     */
    private function exactCents(mixed $amount, bool $allowNegative = false): int
    {
        if (!is_string($amount)) {
            throw SifException::validation('Expected exact fiscal DECIMAL string');
        }
        $raw = trim($amount);
        if (preg_match('/^(-?)(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid precision in fiscal amount');
        }
        if (!$allowNegative && str_starts_with($raw, '-')) {
            throw SifException::validation('Unexpected negative fiscal amount');
        }
        $negative = str_starts_with($raw, '-');
        $digits = $negative ? substr($raw, 1) : $raw;
        [$whole, $frac] = array_pad(explode('.', $digits, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($frac, 2, '0', STR_PAD_RIGHT);
        return $negative ? -$cents : $cents;
    }

    /**
     * Only an attributed positive product row plus unattributed discount
     * rows can share one commercial operation line. Reject other multi-line
     * layouts instead of masking an unrelated line with the invoice total.
     */
    private function hasSeparatedDiscountRows(array $payload): bool
    {
        $lines = $payload['lines'] ?? [];
        if (!is_array($lines) || count($lines) < 2) {
            return false;
        }
        $product = $lines[0] ?? null;
        if (!is_array($product) || trim((string) ($product['uuid_operation_line'] ?? '')) === ''
            || !is_numeric($product['total'] ?? null)
        ) {
            return false;
        }
        $net = $this->exactCents((string) $product['total']);
        $adjustments = 0;
        foreach (array_slice($lines, 1) as $line) {
            if (!is_array($line)
                || trim((string) ($line['uuid_operation_line'] ?? '')) !== ''
                || isset($line['source_id'])
                || isset($line['source_type'])
                || !is_string($line['total'] ?? null)
                || !is_string($line['discount_amount'] ?? null)
            ) {
                return false;
            }
            $negative = $this->exactCents($line['total'], true);
            $discount = $this->exactCents($line['discount_amount']);
            if ($negative >= 0 || $discount <= 0 || -$negative !== $discount) {
                return false;
            }
            $net += $negative;
            ++$adjustments;
        }
        return $adjustments > 0
            && $net === $this->exactCents((string) ($payload['totals']['total'] ?? ''));
    }

    private function insertFiscalRecord(
        \PDO $db,
        string $uuid,
        int $fiscalOrder,
        string $hash,
        ?string $previousHash,
        string $jsonPayload,
        array $metadata
    ): int {
        $db->prepare(
            'INSERT INTO factura_registres (
                UUID_FACTURA, FISCAL_ORDER, TIPUS_REGISTRE, HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON,
                GENERATED_TIMEZONE, SIF_CODE, SIF_VERSION, PRODUCTOR_NIF
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid, $fiscalOrder, 'ALTA', $hash, $previousHash, $jsonPayload,
            $metadata['generated_timezone'], $metadata['sif_code'],
            $metadata['sif_version'], $metadata['producer_nif'],
        ]);

        return (int) $db->lastInsertId();
    }

    private function insertFiscalRecordControl(
        \PDO $db,
        int $fiscalRecordId,
        array $chainState,
        array $payload
    ): void {
        $previousRecordId = null;
        $previousOrder = (int) ($chainState['LAST_FISCAL_ORDER'] ?? 0);
        if ($previousOrder > 0) {
            $stmt = $db->prepare(
                'SELECT ID FROM factura_registres WHERE FISCAL_ORDER = ? LIMIT 1'
            );
            $stmt->execute([$previousOrder]);
            $previous = $stmt->fetchColumn();
            if ($previous === false) {
                throw new \RuntimeException('Previous fiscal registration record could not be resolved.');
            }
            $previousRecordId = (int) $previous;
        }

        $correlationId = trim((string) ($payload['correlation_id'] ?? ''));
        if ($correlationId === '') {
            $correlationId = (string) $payload['idempotency_key'];
        }
        // The internal UC069 HMAC correlation is UTF-8 and at most 120
        // characters. Do not crash a fiscal transaction without mbstring.
        if (preg_match('//u', $correlationId) !== 1) {
            throw SifException::validation('Invalid fiscal registration correlation ID UTF-8');
        }
        if (function_exists('mb_substr')) {
            $correlationId = mb_substr($correlationId, 0, 120, 'UTF-8');
        } else {
            preg_match_all('/./us', $correlationId, $characters);
            $correlationId = implode('', array_slice($characters[0], 0, 120));
        }

        $db->prepare(
            'INSERT INTO factura_registre_control (
                FACTURA_REGISTRE_ID, PREVIOUS_REGISTRE_ID, RECORD_ACTION,
                CORRECTION_KIND, REJECTION_PREVIOUS, WITHOUT_PREVIOUS_RECORD,
                XML_HASH, GENERATOR_VERSION, CORRELATION_ID
            ) VALUES (?, ?, ?, NULL, 0, 0, NULL, ?, ?)'
        )->execute([
            $fiscalRecordId,
            $previousRecordId,
            'ALTA',
            self::REGISTER_CONTROL_GENERATOR_VERSION,
            $correlationId,
        ]);
    }

    private function updateChainState(\PDO $db, int $fiscalOrder, string $hash): void
    {
        $db->prepare('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER = ?, LAST_HASH = ? WHERE ID = 1')
            ->execute([$fiscalOrder, $hash]);
    }

    private function insertFiscalQueue(\PDO $db, string $uuid, string $idempotencyKey, string $jsonPayload): void
    {
        $db->prepare('INSERT INTO fiscal_queue (UUID_FACTURA, IDEMPOTENCY_KEY, PAYLOAD_JSON) VALUES (?, ?, ?)')
            ->execute([$uuid, 'AEAT|' . $idempotencyKey, $jsonPayload]);
    }

    private function insertRelations(
        \PDO $db,
        array $payload,
        string $uuid,
        array $lineIdsBySource = []
    ): void {
        $stmt = $db->prepare(
            'INSERT INTO fact_rels (
                UUID_FACTURA, FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID, ID_FACTURA_LINIA, RELATION_TYPE,
                IDPAG, DS_ORDER, VISIBLE_ALUMNE
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($payload['relations'] ?? [] as $rel) {
            $sourceKey = $this->sourceKey($rel['source_type'] ?? null, $rel['source_id'] ?? null);
            $lineCandidates = $sourceKey === null ? [] : ($lineIdsBySource[$sourceKey] ?? []);
            $lineId = count($lineCandidates) === 1 ? $lineCandidates[0] : null;

            $stmt->execute([
                $uuid, $rel['factura_relacionada'] ?? null, $rel['source_type'],
                $rel['source_id'] ?? null, $lineId, $rel['relation_type'] ?? 'ORIGIN',
                $rel['idpag'] ?? null, $rel['ds_order'] ?? null, $rel['visible_alumne'] ?? 1,
            ]);
        }
    }

    private function sourceKey(mixed $sourceType, mixed $sourceId): ?string
    {
        if ($sourceType === null || $sourceId === null || $sourceId === '') {
            return null;
        }

        $type = strtoupper(trim((string) $sourceType));
        if ($type === '') {
            return null;
        }

        return $type . '|' . trim((string) $sourceId);
    }

    private function recordPayload(
        array $payload,
        string $uuid,
        string $numVisible,
        int $fiscalOrder,
        array $fiscalSnapshot
    ): array {
        $presentation=\Prisma\Sif\Service\Uc004InvoicePresentation::freeze($payload);
        return [
            'uuid_factura' => $uuid,
            'num_visible' => $numVisible,
            'fiscal_order' => $fiscalOrder,
            'type' => $payload['type'],
            'billing' => $payload['billing'],
            'totals' => $payload['totals'],
            'lines' => $payload['lines'],
            'relations' => $payload['relations'] ?? [],
            'fiscal_snapshot' => $fiscalSnapshot,
            'fiscal_snapshot_sha256' => (new PayloadIdempotencyValidator())->calculateHash($fiscalSnapshot),
        ] + ($presentation!==null?['uc004_presentation'=>$presentation]:[]) + (isset($payload['specialist_line_correction'])?['specialist_line_correction'=>$payload['specialist_line_correction']]:[]) + (isset($payload['grouped_uc004_correction'])?['grouped_uc004_correction'=>$payload['grouped_uc004_correction']]:[]) + (isset($payload['uc004_multiline_economic_event'])?['uc004_multiline_economic_event'=>$payload['uc004_multiline_economic_event']]:[]);
    }

    private function encodePayload(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($json === false) {
            throw new \RuntimeException('Could not encode fiscal payload.');
        }

        return $json;
    }
}

