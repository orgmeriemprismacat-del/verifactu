<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialCourseInvoiceCoverageRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;

/**
 * The dedicated canonical UC023 MANUAL first-F1 writer.
 *
 * This is passed ONLY to ManualFirstFractionAtomicHandoff::execute as its
 * canonicalIssuer. The handoff owns BEGIN / COMMIT, authenticated actor,
 * signed external evidence, audit and postconditions. This service reuses
 * existing canonical fiscal/monetary repositories; it never issues a second
 * Redsys-style CHARGE or calls nested TransactionRunner/issueInvoice().
 */
final class ManualFirstFractionCanonicalIssuer
{
    public function asCallback(ManualWorkspaceUc023Guard|ManualWorkspaceLaterInstallmentGuard|null $workspaceGuard=null): Closure
    {
        return fn(PDO $db,array $payload,array $prepared):array=>
            $this->issueInTransaction($db,$payload,$prepared,$workspaceGuard);
    }

    public function issueInTransaction(PDO $db, array $payload, array $prepared,ManualWorkspaceUc023Guard|ManualWorkspaceLaterInstallmentGuard|null $workspaceGuard=null): array
    {
        if (!$db->inTransaction()
            || getenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED') !== '1'
            || (!in_array(getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)&&!(ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)))) {
            throw SifException::unavailable('UC023 canonical MANUAL issuer is disabled or has no owned transaction');
        }
        if (($prepared['status'] ?? null) !== 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED'
            || ($prepared['requires_atomic_issuer'] ?? null) !== true
            || ($prepared['invoice_payload'] ?? null) !== $payload
            || ($payload['type'] ?? null) !== 'F1'
            || ($payload['series'] ?? null) !== 'A'
            || ($payload['source_channel'] ?? null) !== 'INTRANET'
            || ($payload['totals']['iva_regim'] ?? null) !== 'EXEMPT'
            || ($payload['totals']['exemption_reason'] ?? null) !== 'E1'
            || ($payload['course_receipt_existing_allocations'] ?? null) !== []
            || !is_array($payload['relations'] ?? null) || count($payload['relations']) !== 1
            || ($payload['relations'][0]['source_type'] ?? null) !== 'INSCRIPCIO'
            || !is_array($payload['payment'] ?? null)
            || ($payload['payment']['source_channel'] ?? null) !== 'INTRANET'
            || !in_array($payload['payment']['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || ($payload['payment']['movement_type'] ?? null) !== 'CHARGE'
            || ($payload['payment']['allocation_type'] ?? null) !== 'INSTALLMENT_PAYMENT'
            || ($payload['payment']['amount'] ?? null) !== ($payload['totals']['total'] ?? null)
            || ($payload['payment']['idempotency_key'] ?? null)
                !== 'PAYMENT|' . ($payload['idempotency_key'] ?? '')
            || !is_string($prepared['evidence_id'] ?? null)
            || !is_string($prepared['evidence_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $prepared['evidence_sha256']) !== 1
            || array_key_exists('ds_order', $payload['payment'])
            || !is_string($payload['payment']['reference'] ?? null)
            || trim($payload['payment']['reference']) === '') {
            throw SifException::conflict('UC023 issuer requires an exact externally attested first manual F1');
        }

        $inscription = self::positiveId($payload['relations'][0]['source_id'] ?? null);
        $idpag = self::positiveId($payload['payment']['idpag'] ?? null);
        $operationId = $payload['uuid_operation'] ?? null;
        if ($inscription === null || $idpag === null
            || !is_string($operationId) || $operationId === '') {
            throw SifException::conflict('UC023 fiscal origin and payment identity are incomplete');
        }

        // Direct in-process callers must not bypass the handoff's database
        // environment separation either. This SELECT DATABASE() check is
        // read-only and runs before any fiscal graph/CHARGE mutation.
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertStillSafeTarget(
            $db, (string) getenv('SIF_ENV')
        );

        // Never trust the callback's "prepared" array alone: a direct
        // in-process caller cannot bypass the external attestation even if
        // feature flags are enabled. Reverify the durable HMAC-backed source
        // under a row lock on THIS transaction before any new fiscal record.
        $provenance = $prepared['evidence_provenance'] ?? null;
        if ($provenance === 'HUMAN_BANK_REVIEW_CONFIRMED') {
            // This is a locked, separately AUDITED operator observation.
            // It is NOT a bank/provider signature, and is enabled only by
            // the dedicated human-review settlement flag and SIF privileges.
            $external = (new ManualFirstFractionHumanReviewedEvidenceReader(
                $operationId
            ))->readLocked($db, $inscription, $payload['payment']['reference']);
            if (($external['bank_provider_signed'] ?? null) !== false) {
                throw SifException::conflict('UC023 human review must not claim a provider signature');
            }
        } elseif (in_array($provenance, ['BANK_RECONCILIATION', 'ACCOUNTING_RECEIPT_VERIFIED'], true)) {
            $external = ManualFirstFractionSignedEvidenceSource::fromEnvironment(
                (new ManualFirstFractionLockedEvidenceReader())->asLoader(),
                $operationId
            )->loadLocked($db, $inscription, $payload['payment']['reference']);
        } else {
            throw SifException::conflict('UC023 evidence provenance is not an approved source');
        }
        if (($external['provenance'] ?? null) !== $provenance) {
            throw SifException::conflict('UC023 issuer evidence provenance changed within transaction');
        }
        if ($external['evidence_id'] !== strtolower($prepared['evidence_id'])
            || $external['evidence_sha256'] !== $prepared['evidence_sha256']
            || $external['idpag'] !== $idpag
            || $external['amount'] !== $payload['payment']['amount']
            || $external['movement_date'] !== $payload['payment']['movement_date']
            || $external['method'] !== $payload['payment']['method']
            || ($external['bank'] ?? null) !== ($payload['payment']['bank'] ?? null)) {
            throw SifException::conflict('UC023 issuer cannot bypass locked independent payment evidence');
        }
        // The fiscal day cannot be substituted between the approved handoff
        // and the canonical writer. Recalculate it from the locked independent
        // bank/accounting receipt before fiscal numbering and chain mutation.
        if (($prepared['fiscal_classification'] ?? null) === 'ADVANCE') {
            if (($payload['operation_date'] ?? null)
                !== InvoiceOperationDate::fromVerifiedManualAdvance($external['movement_date'])) {
                throw SifException::conflict('UC023 advance operation date differs from locked receipt');
            }
        } elseif (($prepared['fiscal_classification'] ?? null) === 'POST_SERVICE') {
            if (isset($payload['operation_date'])) {
                throw SifException::conflict('UC023 post-service receipt cannot set an unproved service date');
            }
        } else {
            throw SifException::conflict('UC023 missing frozen manual fiscal classification');
        }

        $uuids = new UuidGenerator();
        $invoices = new InvoiceRepository($uuids, new HashCalculator());
        $payments = new PaymentRepository($uuids, new PaymentStatusCalculator());
        $operations = new CommercialOperationRepository();
        $coverage = new CommercialCourseInvoiceCoverageRepository($operations);
        $locks = new EnrollmentPaymentFlowLockRepository();

        // This is the same enrollment-flow lock used by ordinary invoice/
        // Redsys issuance. It is acquired BEFORE any fiscal numbering.
        $locks->lockInscription($db, $inscription);
        SensitiveDiscountPaymentFence::assertOpen($db,$inscription);
        $operation = $operations->findByUuid($db, $operationId, true);
        if (!is_array($operation)
            || ($operation['UUID_FACTURA'] ?? null) !== null
                && ($operation['UUID_FACTURA'] ?? null) !== '') {
            throw SifException::conflict('UC023 commercial operation is absent or already invoiced');
        }
        // Bind the fiscal timing to the locked commercial TAX snapshot, not
        // merely to an in-process "prepared" claim or an operator's date.
        $originalOperation=$operation;
        $operation=$workspaceGuard?->effectiveFrozenOperation($operation)??$operation;
        $frozenTax = json_decode((string) ($operation['TAX_SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($frozenTax)
            || !in_array($frozenTax['fiscal_classification'] ?? null, ['ADVANCE', 'POST_SERVICE'], true)
            || ($frozenTax['fiscal_classification'] ?? null) !== ($prepared['fiscal_classification'] ?? null)
            || ($frozenTax['fiscal_timing'] ?? null) !== 'ON_RECEIPT') {
            throw SifException::conflict('UC023 fiscal timing differs from locked SIF commercial operation');
        }
        $frozenPrice=json_decode((string)($operation['PRICE_SNAPSHOT_JSON']??''),true);
        $later=$workspaceGuard instanceof ManualWorkspaceLaterInstallmentGuard;
        if($later){
            if(($frozenPrice['schema']??null)!==Uc023LaterCommercialSnapshotProducer::SCHEMA
                ||($prepared['later_installment']??null)!==true||$provenance!=='HUMAN_BANK_REVIEW_CONFIRMED')
                throw SifException::conflict('UC023 later issuer requires original command guard');
            $workspaceGuard->assertPayload($db,$payload);
        }elseif(($frozenPrice['schema']??null)===Uc023LaterCommercialSnapshotProducer::SCHEMA
            ||($prepared['later_installment']??null)===true){
            throw SifException::conflict('UC023 later event cannot use first issuer path');
        }
        if(($frozenPrice['schema']??null)===Uc023ManualCommercialSnapshotProducer::SCHEMA){
            if($workspaceGuard===null||($frozenTax['schema']??null)!==Uc023ManualCommercialSnapshotProducer::TAX_POLICY
                ||$provenance!=='HUMAN_BANK_REVIEW_CONFIRMED')
                throw SifException::conflict('UC023 new commercial snapshot needs the original reviewed workspace command');
            $workspaceGuard->assertFrozenOperation($originalOperation);
            // Bind persisted source to the same original command and review;
            // other UC023 native callers cannot consume a manually staged row.
            $audit=$db->prepare("SELECT e.CHANGESET_JSON FROM sif_audit_event e
                JOIN manual_bank_human_review r ON r.COMMAND_ID=e.RESOURCE_ID
                WHERE r.UUID_REVIEW=? AND r.UUID_OPERATION=? AND e.RESOURCE_TYPE='UC023_WORKSPACE_COMMAND'
                    AND e.ACTION='DISPATCH' AND e.RESULT='REQUESTED' AND e.REASON_CODE='UC023_WORKSPACE_DISPATCH'
                    AND BINARY e.ACTOR_ID=BINARY r.ACTOR_ID AND e.SOURCE_ENVIRONMENT='DEVELOPMENT'
                    AND e.SOURCE_CHANNEL='INTRANET' LIMIT 2 FOR UPDATE");
            if(!$audit||!$audit->execute([$external['evidence_id'],$operationId]))
                throw SifException::unavailable('UC023 original source dispatch unavailable');
            $rows=$audit->fetchAll(PDO::FETCH_ASSOC);
            $dispatch=count($rows)===1?json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR):null;
            if(is_array($dispatch)&&($dispatch['historical_base_sha256']??null)!==null)
                Uc023ManualCommercialSnapshotProducer::restoreHistorical($originalOperation,$dispatch);
            if(!is_array($dispatch)||($dispatch['commercial_snapshot_sha256']??null)!==
                Uc023ManualCommercialSnapshotProducer::immutableDigest($operation)
                ||($dispatch['receipt_reference_hash']??null)!==hash('sha256',$external['reference'])
                ||($dispatch['uuid_operation']??null)!==$operationId)
                throw SifException::conflict('UC023 original command and immutable commercial snapshot differ');
        }
        Uc023ManualCommercialSnapshotProducer::assertReceiptTiming($frozenTax,$external['movement_date']);
        $resolved = (new CourseCommercialReceiptScope())->resolve(
            $operation, $inscription, $idpag, (string) $payload['payment']['amount']
        );
        // Confirm the gross, approved discounts and fractional net directly
        // against the locked commercial source, not the caller's frozen flag.
        (new ManualFirstFractionCommercialAmountGuard())->assertMatches(
            $operation, $resolved, $payload, $later?($frozenPrice['paid_before']??null):'0.00'
        );
        $receiver = trim((string) ($payload['billing']['nif'] ?? ''));
        if ($resolved['source_type'] !== 'CURS'
            || $resolved['source_id'] !== (string) $inscription
            || $receiver === '') {
            throw SifException::conflict('UC023 issuer commercial source or fiscal receiver changed');
        }

        // Fail closed on any pre-existing invoice or coverage record (even a
        // partial historical invoice). No automatic historical backfill.
        $prior = $db->prepare('SELECT UUID_FACTURA FROM fact_rels
            WHERE SOURCE_TYPE = ? AND SOURCE_ID = ? LIMIT 2 FOR UPDATE');
        $prior->execute(['INSCRIPCIO', $inscription]);
        $priorRows=$prior->fetchAll(PDO::FETCH_ASSOC);
        if (!$later && $priorRows !== []) {
            throw SifException::conflict('UC023 original enrollment already has fiscal coverage');
        }
        $priorCoverage = $db->prepare('SELECT UUID_FACTURA FROM commercial_course_invoice_coverage
            WHERE SOURCE_TYPE = ? AND SOURCE_ID = ? LIMIT 2 FOR UPDATE');
        $priorCoverage->execute(['CURS', (string) $inscription]);
        $priorCoverageRows=$priorCoverage->fetchAll(PDO::FETCH_ASSOC);
        if ((!$later && $priorCoverageRows !== [])
            || $invoices->findByIdempotencyKey($db, $payload['idempotency_key'], true) !== null
            || $payments->findByIdempotencyKey($db, $payload['payment']['idempotency_key'], true) !== null
            || $payments->findByExternalReceipt(
                $db, ['reference' => $payload['payment']['reference']], true
            ) !== null) {
            throw SifException::conflict('UC023 first manual invoice/payment already exists; reconcile instead');
        }

        $payload = (new InvoicePayloadValidator())->validate($payload);
        // Both fiscal F1 graph and money are created with canonical repositories
        // inside the handoff's one open transaction; no separate connection.
        $payload['year'] = (new FiscalYearResolver())->resolveNewInvoiceYear($payload['year'] ?? null);
        $seq = (new FiscalSequenceRepository())->next($db, $payload['series'], (int) $payload['year']);
        $chain = $invoices->lockChainState($db);
        $invoice = $invoices->createInvoiceGraph($db, $payload, $seq, $chain, false);

        $coverage->claim($db, [
            'uuid_operation' => $operationId,
            'source_type' => 'CURS',
            'source_id' => (string) $inscription,
            'amount' => $payload['totals']['total'],
            'billing_nif' => $receiver,
            'issue_key' => $payload['idempotency_key'],
        ], $invoice['uuid_factura']);
        $operations->linkFirstInvoiceIfAbsent($db, $operationId, $invoice['uuid_factura']);

        $payment = $payload['payment'];
        $paymentPayload = (new PaymentPayloadValidator())->validate([
            'idempotency_key' => $payment['idempotency_key'],
            'movement_type' => 'CHARGE',
            'method' => $payment['method'],
            'source_channel' => 'INTRANET',
            'amount' => $payment['amount'],
            'movement_date' => $payment['movement_date'],
            'reference' => $payment['reference'],
            'bank' => $payment['bank'] ?? null,
            'idpag' => $idpag,
            'inscription_id' => $inscription,
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => $payment['amount'],
                'allocation_type' => 'INSTALLMENT_PAYMENT',
            ]],
        ]);
        $paymentResult = $payments->createPayment($db, $paymentPayload);
        $lot = (new InstallmentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository($uuids)
        ))->allocate($db, $paymentPayload, $paymentResult);
        if (($lot['idempotency_reused'] ?? false) === true) {
            throw SifException::conflict('UC023 new fiscal F1 cannot silently reuse an old fund allocation');
        }

        // Enqueue the canonical document job in the same transaction. No
        // inline PDF rendering, SMTP or AEAT network side effects.
        $generator = trim((string) (getenv('SIF_DOCUMENT_GENERATOR_VERSION') ?: 'uc004-fiscal-pdf-v1'));
        (new DocumentJobRepository($uuids))->ensurePending(
            $db, $invoice['uuid_factura'], 'PDF', $generator,
            'INVOICE-PDF:' . hash('sha256', strtolower($invoice['uuid_factura']))
        );

        $result = [
            'ok' => true,
            'idempotency_reused' => false,
            'uuid_factura' => $invoice['uuid_factura'],
            'num_visible' => $invoice['num_visible'],
            'uuid_payment' => $paymentResult['uuid_payment'],
            'evidence_id' => strtolower($prepared['evidence_id']),
            'evidence_sha256' => $prepared['evidence_sha256'],
            'evidence_provenance' => $provenance,
            'bank_provider_signed' => false,
        ];
        // A fiscal graph with no issuance audit is not an operable F1.
        // Reuse the canonical operational and SIF audit repositories before
        // returning to the handoff's separate PAYMENT evidence postcondition.
        (new ManualFirstFractionCanonicalInvoiceAudit())->append($db, $payload, $result);
        return $result;
    }

    private static function positiveId(mixed $v): ?int
    {
        if (!is_int($v) && !is_string($v)) {
            return null;
        }
        $raw = (string) $v;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || (string) (int) $raw !== $raw) {
            return null;
        }
        return (int) $raw;
    }
}
