<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;

final class CoursePaymentCommercialStager
{
    private CommercialOperationRepository $operations;
    private CommercialOperationPartyRepository $parties;
    private CommercialOperationLineRepository $lines;

    public function __construct(
        private UuidGenerator $uuids,
        ?CommercialOperationRepository $operations = null,
        ?CommercialOperationPartyRepository $parties = null,
        ?CommercialOperationLineRepository $lines = null
    ) {
        $this->operations = $operations ?? new CommercialOperationRepository();
        $this->parties = $parties ?? new CommercialOperationPartyRepository();
        $this->lines = $lines ?? new CommercialOperationLineRepository();
    }

    public function stage(
        \PDO $db,
        array $context,
        int $idpag,
        string $requestedAmount,
        string $paidBefore,
        string $contractTotal,
        bool $fractional,
        string $createdBy
    ): array {
        $inscription = $this->requiredArray($context, 'inscription');
        $course = $this->requiredArray($context, 'course');

        if ($idpag <= 0) {
            throw SifException::validation('Course payment IDPAG must be positive');
        }
        // LegacyCourseSnapshotRepository and specialized checkout paths
        // freeze the payer source ID. Require exact ownership when supplied,
        // but preserve old trusted contexts without this optional field.
        foreach (['IDPAG', 'idpag'] as $field) {
            if (!array_key_exists($field, $inscription)) {
                continue;
            }
            $inscriptionIdpag = $this->positiveInt(
                $inscription[$field], 'inscription.' . $field
            );
            if ($inscriptionIdpag !== $idpag) {
                throw SifException::conflict('Frozen course inscription IDPAG differs from payment owner');
            }
        }

        $inscriptionId = $this->positiveInt($inscription['ID'] ?? null, 'inscription.ID');
        if (array_key_exists('id', $inscription)) {
            $alternateId = $this->positiveInt($inscription['id'], 'inscription.id');
            if ($alternateId !== $inscriptionId) {
                throw SifException::conflict('Frozen course inscription has conflicting source ID aliases');
            }
        }
        $courseCode = $this->requiredString($inscription, 'CURS', 'inscription.CURS');
        $year = $this->positiveInt($inscription['ANY'] ?? null, 'inscription.ANY');
        $month = $this->requiredString($inscription, 'MES', 'inscription.MES');
        $courseTitle = $this->requiredString($course, 'NOM_CURS', 'course.NOM_CURS');
        $requestedAmount = $this->money($requestedAmount, 'requested amount');
        $paidBefore = $this->money($paidBefore, 'paid before');
        $contractTotal = $this->money($contractTotal, 'contract total');

        // A trusted CURS producer freezes A_PAGAR as the enrollment's NET
        // contractual price. Do not stage another total if the field exists;
        // older trusted commercial contexts without it remain supported.
        if (array_key_exists('A_PAGAR', $inscription)) {
            // RedsysCoursePaymentIntentService already accepts a legacy
            // comma separator for A_PAGAR; mirror it here in the direct
            // staging boundary without accepting floats or sub-cent values.
            $legacyPrice = $inscription['A_PAGAR'];
            if (!is_string($legacyPrice) && !is_int($legacyPrice)) {
                throw SifException::validation('Invalid inscription.A_PAGAR: exact decimal expected');
            }
            $enrollmentTotal = $this->money(
                str_replace(',', '.', trim((string) $legacyPrice)),
                'inscription.A_PAGAR'
            );
            if ($enrollmentTotal !== $contractTotal) {
                throw SifException::conflict('Course enrollment price differs from frozen contract');
            }
        }

        // This writer is callable independently of the PAY entrypoint. Never
        // persist a frozen commercial operation that already exceeds its
        // authoritative contract, even when a later intent guard exists.
        $this->assertFrozenReceiptWithinContract($requestedAmount, $paidBefore, $contractTotal);

        // FOR UPDATE without a caller transaction cannot protect the
        // idempotent commercial operation, its party and its line as one
        // atomic unit. The CURS/USOC checkout already opens this transaction
        // before stage(); never leave a half-created frozen event for a
        // future independent caller to mistake for a complete checkout.
        if (!$db->inTransaction()) {
            throw SifException::conflict('Course commercial staging requires a transaction');
        }

        if((in_array(getenv('SIF_ENV'),['development','dev'],true) || (getenv('SIF_ENV')==='production' && ManualLinkedRuntime::fenceEnabled()))){
            (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,$inscriptionId);
            Uc023HistoricalCommercialReconciliation::assertCheckoutUnreserved($db,$inscriptionId);
        }

        $paidBeforeCents = $this->moneyToCents($paidBefore);
        $eventKey = 'ID_INSC:' . $inscriptionId
            . '|IDPAG:' . $idpag
            . '|PAID_BEFORE:' . $paidBeforeCents;
        $idempotencyKey = 'UC014|CURS_PAYMENT|' . $eventKey;
        $sourceId = $eventKey;
        $edition = $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT);
        $priceSnapshot = $this->json([
            'source' => 'legacy_pending_balance',
            'contract_total' => $contractTotal,
            'paid_before' => $paidBefore,
            'requested_amount' => $requestedAmount,
            'fractional' => $fractional,
        ]);
        $taxSnapshot = $this->json([
            'regime' => 'EXEMPT',
            'rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
        ]);

        $operation = $this->operations->findByIdempotencyKey($db, $idempotencyKey, true);
        $created = false;

        if ($operation === null) {
            CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits(
                $db,
                $this->requiredString($inscription, 'DNI', 'inscription.DNI')
            );
            $uuidOperation = $this->uuids->generate();
            try {
                $this->operations->insert($db, [
                    'uuid_operation' => $uuidOperation,
                    'idempotency_key' => $idempotencyKey,
                    'operation_type' => 'COURSE_PAYMENT',
                    'source_channel' => 'WEB',
                    'source_type' => 'CURS_PAYMENT',
                    'source_id' => $sourceId,
                    'product_type' => 'CURS',
                    'product_code' => $courseCode,
                    'product_edition' => $edition,
                    'classification' => 'BILLABLE',
                    'classification_reason' => $fractional
                        ? 'INSTALLMENT_PAYMENT_DUE'
                        : 'COURSE_PAYMENT_DUE',
                    'status' => 'READY_FOR_PAYMENT',
                    'currency' => 'EUR',
                    'gross_amount' => $requestedAmount,
                    'discount_amount' => '0.00',
                    'net_amount' => $requestedAmount,
                    'price_snapshot_json' => $priceSnapshot,
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => $taxSnapshot,
                    'expires_at' => null,
                    'created_by' => $createdBy,
                ]);
                $operation = $this->operations->findByUuid($db, $uuidOperation, true);
                $created = true;
            } catch (\PDOException $exception) {
                // SQLSTATE 23000 also includes foreign-key and CHECK failures.
                // Only a MySQL duplicate-key collision may be recovered as an
                // idempotent retry; all other integrity errors must propagate.
                if (!$this->isDuplicateKeyViolation($exception)) {
                    throw $exception;
                }
                $operation = $this->operations->findByIdempotencyKey($db, $idempotencyKey, true);
                if ($operation === null) {
                    throw $exception;
                }
            }
        }

        if ($operation === null) {
            throw new \RuntimeException('Course commercial operation could not be staged');
        }

        $this->assertOperationMatches(
            $operation,
            $sourceId,
            $courseCode,
            $edition,
            $requestedAmount,
            $priceSnapshot,
            $taxSnapshot,
            $fractional
        );

        if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== ''
            || trim((string) ($operation['UUID_PAYMENT'] ?? '')) !== '') {
            // A bank receipt can exist while invoice issuance is in REVIEW.
            // In that interval, a blank invoice pointer is NOT evidence of
            // an unpaid attempt and must never authorize another checkout.
            throw SifException::conflict(
                'Course payment event already has a fiscal invoice or confirmed payment; reconcile before retry'
            );
        }

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        $partyKey = $this->participantPartyKey($inscription);
        $this->ensureParticipant(
            $db,
            $uuidOperation,
            $partyKey,
            $inscription,
            $courseCode,
            $edition,
            $requestedAmount,
            $inscriptionId
        );
        $uuidLine = $this->ensureLine(
            $db,
            $uuidOperation,
            $partyKey,
            $courseCode,
            $edition,
            $courseTitle,
            $requestedAmount,
            $priceSnapshot
        );

        return [
            'uuid_operation' => $uuidOperation,
            'uuid_operation_line' => $uuidLine,
            'uuid_intent' => $this->nullableString($operation['UUID_INTENT'] ?? null),
            'operation_created' => $created,
            'idempotency_key' => $idempotencyKey,
            'source_id' => $sourceId,
        ];
    }

    /**
     * UC023 materializes the typed server preview using the SAME commercial
     * repository, participant and product-line graph as UC014. Never update a
     * prior operation/snapshot and never call attachIntent for manual money.
     * Caller holds the workspace FLOW/guard and dispatch journal transaction.
     */
    public function stageManualFirst(\PDO $db,Uc023ManualCommercialSnapshotProducer $proposal,string $actor):array
    {
        if(!$db->inTransaction()||getenv('SIF_ENV')!=='development'
            ||getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED')!=='1'
            ||!ManualWorkspaceUc023Command::TERMINAL_RELEASED
            ||!$proposal->needsInsert()||trim($actor)===''||strlen($actor)>120)
            throw SifException::unavailable('UC023 manual commercial staging is disabled');
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertStillSafeTarget($db,'development');
        $verifiedPending=$proposal->pendingSet()!==[];
        if($verifiedPending)$proposal->assertPendingSet($db);
        return $this->stageManualGraph($db,$proposal->operation(),$proposal->context(),$actor,'uc023-manual-first-v1',$verifiedPending);
    }

    /** Only the locked, authorized later command supplies an observed graph. */
    public function stageManualLater(\PDO $db,ManualWorkspaceLaterInstallmentGuard $guard,string $actor):array
    {
        if(!ManualWorkspaceLaterInstallmentCommand::TERMINAL_RELEASED||!$db->inTransaction())
            throw SifException::unavailable('UC023 later staging is disabled');
        $prepared=$guard->preparedForStaging($db);
        $verifiedPending=$prepared['proposal']['pending_tpv_transfer_set']!==[];
        $guard->assertPendingSet($db,$prepared);
        return $this->stageManualGraph($db,$prepared['proposal']['operation'],$prepared['context'],$actor,'uc023-manual-later-v1',$verifiedPending);
    }

    /** Materialize the separately attested existing receipt, not a payment intent. */
    public function stageHistorical(\PDO $db,\PDO $web,array $config,array $scope,array $payment,string $uuid,string $actor):array
    {
        if(!ManualWorkspaceHistoricalFiscalCommand::enabled($config)||!$db->inTransaction())
            throw SifException::unavailable('Historical course commercial staging disabled');
        $p=Uc023ManualCommercialSnapshotProducer::observeHistorical($db,$web,$scope,$payment,$uuid);
        if($p['original_operation']!==null)return ['uuid_operation'=>$p['operation']['UUID_OPERATION'],'uuid_operation_line'=>$p['original_line'],'operation_created'=>false];
        return $this->stageManualGraph($db,$p['operation'],$p['context'],$actor,'uc023-historical-fiscal-v1');
    }

    /** Server-rebuilt historical later proposal, inside the locked family terminal. */
    public function stageHistoricalLater(\PDO $db,array $config,array $source,array $payment,string $actor,array $verifiedFamily):array
    {
        if(!ManualWorkspaceHistoricalFiscalCommand::enabled($config)||!$db->inTransaction())
            throw SifException::unavailable('Historical later course commercial staging disabled');
        $price=json_decode($source['operation']['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($price['schema']??null)!==Uc023LaterCommercialSnapshotProducer::SCHEMA
            ||($price['historical_payment_uuid']??null)!==$payment['UUID_PAYMENT']
            ||($price['historical_original_amount']??null)!==$payment['IMPORT']
            ||($price['requested_amount']??null)!==$verifiedFamily['new_amount'])
            throw SifException::conflict('Historical later commercial proposal changed');
        $id=(int)$source['context']['inscription']['ID'];$idpag=(int)$source['context']['inscription']['IDPAG'];
        $q=$db->prepare("SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) ORDER BY UUID_INTENT LIMIT 501 FOR UPDATE");
        if(!$q->execute([$idpag,(string)$id])||$q->fetchAll(\PDO::FETCH_ASSOC)!==$verifiedFamily['intents']
            ||$verifiedFamily['payment']!==$payment)throw SifException::conflict('Historical TPV family changed before staging');
        return $this->stageManualGraph($db,$source['operation'],$source['context'],$actor,'uc023-historical-later-v1',true);
    }

    private function stageManualGraph(\PDO $db,array $op,array $context,string $actor,string $version,bool $verifiedHistoricalFamily=false):array
    {
        $i=$context['inscription'];
        $id=(int)$i['ID'];$idpag=(int)$i['IDPAG'];
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
        if(!$verifiedHistoricalFamily)Uc023ManualCommercialSnapshotProducer::assertNoIntent($db,$id,$idpag,true);
        if($this->operations->findByIdempotencyKey($db,$op['IDEMPOTENCY_KEY'],true)!==null
            ||$this->operations->findByUuid($db,$op['UUID_OPERATION'],true)!==null)
            throw SifException::conflict('UC023 operation already staged; recover original command');
        CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits($db,$this->requiredString($i,'DNI','inscription.DNI'));
        $this->operations->insert($db,[
            'uuid_operation'=>$op['UUID_OPERATION'],'idempotency_key'=>$op['IDEMPOTENCY_KEY'],
            'operation_type'=>$op['OPERATION_TYPE'],'source_channel'=>$op['SOURCE_CHANNEL'],
            'source_type'=>$op['SOURCE_TYPE'],'source_id'=>$op['SOURCE_ID'],'product_type'=>$op['PRODUCT_TYPE'],
            'product_code'=>$op['PRODUCT_CODE'],'product_edition'=>$op['PRODUCT_EDITION'],
            'classification'=>$op['CLASSIFICATION'],'classification_reason'=>$op['CLASSIFICATION_REASON'],
            'status'=>$op['STATUS'],'currency'=>$op['CURRENCY'],'gross_amount'=>$op['GROSS_AMOUNT'],
            'discount_amount'=>$op['DISCOUNT_AMOUNT'],'net_amount'=>$op['NET_AMOUNT'],
            'price_snapshot_json'=>$op['PRICE_SNAPSHOT_JSON'],'tax_snapshot_json'=>$op['TAX_SNAPSHOT_JSON'],
            'capacity_snapshot_json'=>null,'expires_at'=>null,'created_by'=>$actor
        ]);
        $party=$this->participantPartyKey($i);
        $this->ensureParticipant($db,$op['UUID_OPERATION'],$party,$i,$op['PRODUCT_CODE'],$op['PRODUCT_EDITION'],$op['NET_AMOUNT'],$id);
        $line=$this->ensureLine($db,$op['UUID_OPERATION'],$party,$op['PRODUCT_CODE'],$op['PRODUCT_EDITION'],
            trim($context['course']['NOM_CURS']),$op['NET_AMOUNT'],$op['PRICE_SNAPSHOT_JSON'],$version);
        return ['uuid_operation'=>$op['UUID_OPERATION'],'uuid_operation_line'=>$line,'operation_created'=>true];
    }

    /** Reuse exact legacy graph checks without ever repairing an old graph. */
    public function assertHistoricalManualGraph(\PDO $db,array $op,array $context):string
    {
        if(!$db->inTransaction())throw SifException::conflict('UC023 historical graph requires locked read');
        $i=$context['inscription'];$party=$this->participantPartyKey($i);
        $uuid=$op['UUID_OPERATION'];
        $q=$db->prepare('SELECT UUID_LINE FROM commercial_operation_line WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE');
        if(!$q||!$q->execute([$uuid])||count($q->fetchAll(\PDO::FETCH_ASSOC))!==1)
            throw SifException::conflict('UC023 historical product graph is ambiguous');
        $this->ensureParticipant($db,$uuid,$party,$i,$op['PRODUCT_CODE'],$op['PRODUCT_EDITION'],$op['NET_AMOUNT'],(int)$i['ID'],false);
        return $this->ensureLine($db,$uuid,$party,$op['PRODUCT_CODE'],$op['PRODUCT_EDITION'],trim($context['course']['NOM_CURS']),
            $op['NET_AMOUNT'],$op['PRICE_SNAPSHOT_JSON'],'legacy-pending-balance-v1',false);
    }

    public function attachIntent(
        \PDO $db,
        string $uuidOperation,
        string $uuidIntent
    ): void {
        // Link and status are a single commercial transition. Without the
        // caller's transaction one update could commit while the other fails.
        if (!$db->inTransaction()) {
            throw SifException::conflict('Course commercial intent linkage requires a transaction');
        }
        $operation = $this->operations->findByUuid($db, $uuidOperation, true);
        if ($operation === null
            || (string) ($operation['SOURCE_TYPE'] ?? '') !== 'CURS_PAYMENT'
            || (string) ($operation['SOURCE_CHANNEL'] ?? '') !== 'WEB'
            || !in_array((string) ($operation['STATUS'] ?? ''), [
                'READY_FOR_PAYMENT', 'INTENT_CREATED',
            ], true)
            || trim((string) ($operation['UUID_FACTURA'] ?? '')) !== ''
            || trim((string) ($operation['UUID_PAYMENT'] ?? '')) !== ''
        ) {
            throw SifException::conflict('Course intent cannot link to an ineligible commercial operation');
        }
        if((in_array(getenv('SIF_ENV'),['development','dev'],true) || (getenv('SIF_ENV')==='production' && ManualLinkedRuntime::fenceEnabled()))){
            if(!preg_match('/^ID_INSC:([1-9][0-9]*)\|IDPAG:[1-9][0-9]*\|PAID_BEFORE:[0-9]+$/D',(string)$operation['SOURCE_ID'],$source))
                throw SifException::conflict('CURS intent source invalid');
            Uc023HistoricalCommercialReconciliation::assertCheckoutUnreserved($db,(int)$source[1]);
        }
        // A verified retirement clears both status and link atomically. A
        // partial/inconsistent legacy transition cannot resurrect an order.
        $this->assertIntentStateCoherent($operation);
        $this->operations->linkIntent($db, $uuidOperation, $uuidIntent);
        $this->operations->updateStatus($db, $uuidOperation, 'INTENT_CREATED');
    }

    private function ensureParticipant(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        array $inscription,
        string $courseCode,
        string $edition,
        string $amount,
        int $inscriptionId,
        bool $allowInsert = true
    ): void {
        $name = trim(
            $this->requiredString($inscription, 'NOM', 'inscription.NOM')
            . ' '
            . trim((string) ($inscription['COGNOMS'] ?? ''))
        );
        $nif = $this->requiredString($inscription, 'DNI', 'inscription.DNI');
        $email = trim((string) ($inscription['CORREU'] ?? ''));

        $partySnapshot = CommercialParticipantDocumentEvidence::freeze([
            'source' => 'legacy_inscription',
            'source_id' => $inscriptionId,
        ], $inscription, $inscriptionId);

        // A changed legacy key must not create another participant on this
        // single-enrollment operation. Read the one role under the existing lock.
        $existing = $this->parties->findByOperationAndRole(
            $db,
            $uuidOperation,
            'PARTICIPANT',
            true
        );
        if ($existing !== null) {
            CommercialParticipantDocumentEvidence::assertMatches($existing['SNAPSHOT_JSON'] ?? null, $partySnapshot);
            if ((string) $existing['PARTY_KEY'] !== $partyKey
                || (string) $existing['NIF_CIF'] !== $nif
                || (string) $existing['NOM_RAO'] !== $name
                || ($existing['EMAIL'] ?? null) !== ($email === '' ? null : $email)
                || (string) $existing['PRODUCT_CODE'] !== $courseCode
                || (string) $existing['PRODUCT_EDITION'] !== $edition
                || !$this->moneyEquals($existing['LINE_AMOUNT'] ?? null, $amount)
            ) {
                throw SifException::conflict(
                    'Course commercial participant conflicts with the authoritative snapshot'
                );
            }
            return;
        }

        if(!$allowInsert)throw SifException::conflict('UC023 historical participant is missing');
        $this->parties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => 'PARTICIPANT',
            'legacy_person_id' => null,
            'nif_cif' => $nif,
            'nom_rao' => $name,
            'email' => $email === '' ? null : $email,
            'product_code' => $courseCode,
            'product_edition' => $edition,
            'line_amount' => $amount,
            'snapshot_json' => $this->json($partySnapshot),
        ]);
    }

    private function ensureLine(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        string $courseCode,
        string $edition,
        string $courseTitle,
        string $amount,
        string $priceSnapshot,
        string $priceRuleVersion = 'legacy-pending-balance-v1',
        bool $allowInsert = true
    ): string {
        $existing = $this->lines->findByOperationAndOrder($db, $uuidOperation, 1, true);
        if ($existing !== null) {
            if ((string) ($existing['STATUS'] ?? '') !== 'READY_FOR_PAYMENT'
                || (string) ($existing['LINE_TYPE'] ?? '') !== 'PRODUCT'
                || ($existing['PARENT_UUID_LINE'] ?? null) !== null
                || (string) $existing['PRODUCT_TYPE'] !== 'CURS'
                || (string) $existing['PRODUCT_CODE'] !== $courseCode
                || (string) $existing['PRODUCT_EDITION'] !== $edition
                || (string) $existing['PARTICIPANT_PARTY_KEY'] !== $partyKey
                || (string) ($existing['DESCRIPTION'] ?? '') !== $courseTitle
                || !$this->moneyEquals($existing['QUANTITY'] ?? null, '1.00')
                || !$this->moneyEquals($existing['UNIT_PRICE'] ?? null, $amount)
                || !$this->moneyEquals($existing['GROSS_AMOUNT'] ?? null, $amount)
                || !$this->moneyEquals($existing['DISCOUNT_AMOUNT'] ?? null, '0.00')
                || !$this->moneyEquals($existing['NET_AMOUNT'] ?? null, $amount)
                || (string) ($existing['TAX_REGIME'] ?? '') !== 'EXEMPT'
                || !$this->moneyEquals($existing['TAX_RATE'] ?? null, '0.00')
                || !$this->moneyEquals($existing['TAX_AMOUNT'] ?? null, '0.00')
                || (string) ($existing['EXEMPTION_OR_NON_SUBJECT_REASON'] ?? '') !== 'E1'
                || $this->canonicalJson((string) ($existing['SNAPSHOT_JSON'] ?? ''))
                    !== $this->canonicalJson($priceSnapshot)
                || (string) $existing['PRICE_RULE_VERSION'] !== $priceRuleVersion
            ) {
                throw SifException::conflict(
                    'Course commercial line conflicts with the authoritative snapshot'
                );
            }

            return (string) $existing['UUID_LINE'];
        }

        if(!$allowInsert)throw SifException::conflict('UC023 historical product line is missing');
        $uuidLine = $this->uuids->generate();
        $this->lines->insert($db, [
            'uuid_line' => $uuidLine,
            'uuid_operation' => $uuidOperation,
            'parent_uuid_line' => null,
            'line_type' => 'PRODUCT',
            'order' => 1,
            'product_type' => 'CURS',
            'product_code' => $courseCode,
            'product_edition' => $edition,
            'participant_party_key' => $partyKey,
            'description' => $courseTitle,
            'quantity' => '1.00',
            'unit_price' => $amount,
            'gross_amount' => $amount,
            'discount_amount' => '0.00',
            'net_amount' => $amount,
            'tax_regime' => 'EXEMPT',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
            'price_rule_version' => $priceRuleVersion,
            'snapshot_json' => $priceSnapshot,
            'status' => 'READY_FOR_PAYMENT',
        ]);

        return $uuidLine;
    }

    private function assertOperationMatches(
        array $operation,
        string $sourceId,
        string $courseCode,
        string $edition,
        string $amount,
        string $priceSnapshot,
        string $taxSnapshot,
        bool $fractional
    ): void {
        // A verified retirement returns the commercial operation to
        // READY_FOR_PAYMENT. Any other terminal/review state must not become
        // a new bank checkout merely because the intent pointer is empty.
        if (!in_array((string) ($operation['STATUS'] ?? ''), [
            'READY_FOR_PAYMENT', 'INTENT_CREATED',
        ], true)
            || (string) ($operation['OPERATION_TYPE'] ?? '') !== 'COURSE_PAYMENT'
            || (string) ($operation['SOURCE_CHANNEL'] ?? '') !== 'WEB'
            || (string) ($operation['CLASSIFICATION'] ?? '') !== 'BILLABLE'
            || (string) ($operation['CLASSIFICATION_REASON'] ?? '')
                !== ($fractional ? 'INSTALLMENT_PAYMENT_DUE' : 'COURSE_PAYMENT_DUE')
            || (string) ($operation['SOURCE_TYPE'] ?? '') !== 'CURS_PAYMENT'
            || (string) ($operation['SOURCE_ID'] ?? '') !== $sourceId
            || (string) ($operation['PRODUCT_TYPE'] ?? '') !== 'CURS'
            || (string) ($operation['PRODUCT_CODE'] ?? '') !== $courseCode
            || (string) ($operation['PRODUCT_EDITION'] ?? '') !== $edition
            || (string) ($operation['CURRENCY'] ?? '') !== 'EUR'
            || !$this->moneyEquals($operation['NET_AMOUNT'] ?? null, $amount)
            || !$this->moneyEquals($operation['GROSS_AMOUNT'] ?? null, $amount)
            || !$this->moneyEquals($operation['DISCOUNT_AMOUNT'] ?? null, '0.00')
            || $this->canonicalJson((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''))
                !== $this->canonicalJson($priceSnapshot)
            || $this->canonicalJson((string) ($operation['TAX_SNAPSHOT_JSON'] ?? ''))
                !== $this->canonicalJson($taxSnapshot)
        ) {
            throw SifException::conflict(
                'Course payment commercial operation conflicts with the authoritative pending state'
            );
        }
        $this->assertIntentStateCoherent($operation);
    }

    /**
     * An existing bank attempt has a durable intent pointer. Only a verified
     * retirement may clear it, atomically returning READY_FOR_PAYMENT.
     * Do not create/relink another DS_ORDER from a half-transitioned row.
     */
    private function assertIntentStateCoherent(array $operation): void
    {
        $status = (string) ($operation['STATUS'] ?? '');
        $linked = $this->nullableString($operation['UUID_INTENT'] ?? null);
        if (($status === 'INTENT_CREATED' && $linked === null)
            || ($status === 'READY_FOR_PAYMENT' && $linked !== null)) {
            throw SifException::conflict(
                'Course commercial operation has an inconsistent Redsys intent link; reconciliation required'
            );
        }
    }

    private function participantPartyKey(array $inscription): string
    {
        $dni = strtoupper((string) preg_replace(
            '/[\s.\-]+/u',
            '',
            trim($this->requiredString($inscription, 'DNI', 'inscription.DNI'))
        ));

        return 'legacy-dni-sha256:' . hash('sha256', $dni);
    }

    private function requiredArray(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            throw SifException::validation('Missing course commercial ' . $key);
        }

        return $value;
    }

    private function requiredString(array $data, string $key, string $label): string
    {
        $value = trim((string) ($data[$key] ?? ''));
        if ($value === '') {
            throw SifException::validation('Missing ' . $label);
        }

        return $value;
    }

    private function positiveInt(mixed $value, string $label): int
    {
        // PHP silently saturates out-of-range decimal strings to PHP_INT_MAX.
        // Two different source IDs could then compare equal and authorize an
        // unrelated frozen payment. Normalize exact decimal digits *before*
        // the integer conversion; preserve historical leading-zero strings.
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid ' . $label);
        }
        $normalized = trim((string) $value);
        if ($normalized === '' || !ctype_digit($normalized)) {
            throw SifException::validation('Invalid ' . $label);
        }
        $digits = ltrim($normalized, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === ''
            || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $digits;
    }

    private function money(mixed $value, string $label): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid ' . $label . ': exact decimal expected');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation('Invalid ' . $label . ': exact cents required');
        }
        if ($cents < 0) {
            throw SifException::validation('Invalid ' . $label);
        }
        return DecimalAmount::format($cents);
    }

    /**
     * Guard the exact frozen EUR amounts before any SELECT/INSERT/side effect.
     * Subtraction avoids integer overflow and keeps the zero-paid case valid.
     */
    private function assertFrozenReceiptWithinContract(
        string $requestedAmount,
        string $paidBefore,
        string $contractTotal
    ): void {
        try {
            $requestedCents = $this->moneyToCents($requestedAmount);
            $paidBeforeCents = $this->moneyToCents($paidBefore);
            $contractCents = $this->moneyToCents($contractTotal);
        } catch (\InvalidArgumentException $error) {
            throw SifException::validation('Invalid frozen course monetary terms');
        }
        if ($paidBeforeCents < 0) {
            throw SifException::validation('Course paid-before amount cannot be negative');
        }
        if ($requestedCents <= 0 || $contractCents <= 0
            || $paidBeforeCents > $contractCents
            || $requestedCents > $contractCents - $paidBeforeCents) {
            throw SifException::conflict('Course receipt exceeds frozen commercial balance');
        }
    }

    private function moneyToCents(string $value): int
    {
        return DecimalAmount::cents($value);
    }

    /** Recover only MySQL ER_DUP_ENTRY; never swallow other integrity errors. */
    private function isDuplicateKeyViolation(\PDOException $exception): bool
    {
        $details = $exception->errorInfo;
        return is_array($details)
            && (string) ($details[0] ?? '') === '23000'
            && (int) ($details[1] ?? 0) === 1062;
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        if ((!is_string($left) && !is_int($left))
            || (!is_string($right) && !is_int($right))) {
            return false;
        }
        try {
            return DecimalAmount::cents($left) === DecimalAmount::cents($right);
        } catch (\InvalidArgumentException $exception) {
            return false;
        }
    }

    private function json(array $value): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    private function canonicalJson(string $json): string
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $json;
        }

        ksort($decoded);
        return json_encode(
            $decoded,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}

