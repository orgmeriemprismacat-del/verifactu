<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;

/**
 * UC-002/023: one SIF-owned entry to the EXISTING first-F1+CHARGE writer.
 *
 * UUID_REVIEW is a lookup key, NOT proof of money. The canonical handoff
 * independently reloads and locks the immutable human-review facts, invoice
 * coverage and fiscal approval before any issuance or monetary INSERT.
 * This class does not write a second invoice/payment and owns no transaction.
 */
final class Uc023FirstManualSettlementDispatcher
{
    public function execute(
        PDO $sif, array $authenticatedActor, string $uuidReview, array $config = [],
        ?ManualWorkspaceUc023Guard $workspaceGuard = null, bool $deferPostcommit=false
    ): array
    {
        $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        if ((!in_array($environment, ['development', 'test', 'preproduction'], true)&&!ManualLinkedRuntime::active(null,true))
            || getenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED') !== '1'
            || getenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED') !== '1'
            || getenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED') !== '1') {
            throw SifException::unavailable('UC023 first-manual fiscal settlement is disabled');
        }
        if (!self::uuid($uuidReview)) {
            throw SifException::validation('Invalid UC023 human-review identity');
        }
        $actor = $this->authenticatedFiscalActor($authenticatedActor);
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($sif, $environment);

        // Read-only discovery before the atomic handoff. A row's mere
        // existence cannot convert an unchecked transfer into a confirmed
        // bank receipt: the gateway revalidates evidence/audit FOR UPDATE.
        $review = $this->one($sif,
            'SELECT UUID_REVIEW, UUID_OPERATION, ID_INSC, IDPAG, BANK_NAME,
                    BANK_REFERENCE, AMOUNT, MOVEMENT_DATE, REVIEW_KIND, ACTOR_ID
               FROM manual_bank_human_review
              WHERE UUID_REVIEW = ? LIMIT 2', [strtolower($uuidReview)]);
        if (($review['UUID_REVIEW'] ?? null) !== strtolower($uuidReview)
            || !self::uuid($review['UUID_OPERATION'] ?? null)
            || !in_array($review['BANK_NAME'] ?? null, ['BBVA','CAIXA'], true)
            || ($review['REVIEW_KIND'] ?? null) !== 'OPERATOR_BANK_VIEWED'
            || ($workspaceGuard !== null && ($review['ACTOR_ID'] ?? null) !== $actor['actor_id'])
            || !is_string($review['BANK_REFERENCE'] ?? null)
            || $review['BANK_REFERENCE'] === ''
            || trim($review['BANK_REFERENCE']) !== $review['BANK_REFERENCE']) {
            throw SifException::conflict('UC023 review source is absent or ambiguous');
        }
        $idInsc = self::positive($review['ID_INSC'] ?? null);
        $idpag = self::positive($review['IDPAG'] ?? null);
        $amount = self::money($review['AMOUNT'] ?? null);
        $date = (string) ($review['MOVEMENT_DATE'] ?? '');
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date,
            new \DateTimeZone('Europe/Madrid'));
        if (!$day instanceof \DateTimeImmutable || $day->format('Y-m-d') !== $date) {
            throw SifException::conflict('UC023 bank movement date is invalid');
        }
        $operationUuid = strtolower($review['UUID_OPERATION']);
        $operation = (new CommercialOperationRepository())->findByUuid($sif, $operationUuid);
        if (!is_array($operation) || ($operation['SOURCE_TYPE'] ?? null) !== 'CURS_PAYMENT'
            || ($operation['CURRENCY'] ?? null) !== 'EUR') {
            throw SifException::conflict('UC023 review does not belong to an immutable EUR course payment');
        }
        // One operation from its canonical enrollment and receipt amount.
        // This reader rejects existing/rectified/unbackfilled invoice history.
        $observed = (new Uc023CommercialScopeReadModel())->inspect(
            $sif, $operationUuid, $amount
        );
        if (($observed['inscription_id'] ?? null) !== $idInsc
            || ($observed['idpag'] ?? null) !== $idpag
            || ($observed['invoice_already_issued'] ?? null) !== false
            || ($observed['payment_authorized'] ?? null) !== false) {
            throw SifException::conflict('UC023 review is not a first uncovered installment');
        }

        $approval = $this->one($sif,
            'SELECT UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_AMOUNT,
                    SNAPSHOT_JSON, SNAPSHOT_HASH, STATUS
               FROM uc023_fiscal_approval
              WHERE UUID_OPERATION = ? LIMIT 2', [$operationUuid]);
        if (!is_array($approval)
            || ($approval['STATUS'] ?? null) !== 'APPROVED'
            || ($approval['UUID_OPERATION'] ?? null) !== $operationUuid
            || (string) ($approval['ID_INSC'] ?? '') !== (string) $idInsc
            || (string) ($approval['IDPAG'] ?? '') !== (string) $idpag
            || self::money($approval['RECEIPT_AMOUNT'] ?? null) !== $amount
            || !is_string($approval['SNAPSHOT_JSON'] ?? null)) {
            throw SifException::conflict('UC023 has no matching persisted fiscal recipient approval');
        }
        try {
            $fiscal = json_decode($approval['SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC023 approved fiscal snapshot is corrupt');
        }
        if (!is_array($fiscal) || !is_string($approval['SNAPSHOT_HASH'] ?? null)
            || !hash_equals($approval['SNAPSHOT_HASH'],
                Uc023FrozenFiscalApprovalRepository::digest($fiscal))) {
            throw SifException::conflict('UC023 durable approved fiscal hash has changed');
        }
        Uc023FrozenFiscalApprovalRepository::validateFiscalPayload($fiscal);
        if (($fiscal['uuid_operation'] ?? null) !== $operationUuid
            || ($fiscal['inscription_id'] ?? null) !== $idInsc
            || ($fiscal['idpag'] ?? null) !== $idpag
            || ($fiscal['receipt_amount'] ?? null) !== $amount
            || ($workspaceGuard !== null && ($fiscal['created_by'] ?? null) !== $actor['actor_id'])) {
            throw SifException::conflict('UC023 fiscal approval belongs to different funds');
        }

        // The canonical fiscal actor/source determines tax/discount rules.
        // No legal or commercial amount is inferred from a browser checkbox.
        $operation=$workspaceGuard?->effectiveFrozenOperation($operation)??$operation;
        $scope = self::scopeFromFrozenOperation($operation, $fiscal, $idInsc, $idpag, $amount);
        $receipt = [
            'status'=>'CONFIRMED', // candidate only: verified again under lock by the gateway
            'source_channel'=>'INTRANET',
            'method'=>'TRANSFERENCIA',
            'reference'=>$review['BANK_REFERENCE'],
            'movement_date'=>$date,
            'bank'=>$review['BANK_NAME'],
            'amount'=>$amount,
        ];

        // SINGLE canonical issuer. Owns BEGIN/COMMIT, SIF enrollment lock,
        // trusted bank evidence, fiscal approval, F1, CHARGE, allocation,
        // AEAT/PDF outbox and full pre-COMMIT integrity postconditions.
        // An ambiguous COMMIT is NOT a safe retry, ever.
        $issued = (new ManualFirstFractionApprovedSettlement())->executeHumanReviewed(
            $sif, $scope, $receipt, $fiscal, $actor, $workspaceGuard
        );
        if (($issued['ok'] ?? null) !== true || ($issued['idempotency_reused'] ?? null) !== false
            || !self::uuid($issued['uuid_factura'] ?? null)
            || !self::uuid($issued['uuid_payment'] ?? null)
            || ($issued['audit_evidence_verified'] ?? null) !== true) {
            throw SifException::conflict('UC023 atomic settlement returned no verified fiscal/payment identity');
        }
        // The canonical fiscal+CHARGE transaction HAS committed. Reuse
        // exactly the same non-monetary continuation as supervised recovery.
        return [
            'ok'=>true, 'status'=>'SIF_ATOMIC_FIRST_MANUAL_SETTLEMENT_COMMITTED',
            'uuid_operation'=>$operationUuid,
            'uuid_factura'=>$issued['uuid_factura'],
            'uuid_payment'=>$issued['uuid_payment'],
            'idempotency_reused'=>false,
            'fiscal_postcondition_verified'=>true,
        ]+($deferPostcommit?[]:$this->continueCommittedReceipt($sif,$config,$issued['uuid_payment'],$issued['uuid_factura'],$idInsc));
    }

    /** Idempotent continuation ONLY. A same-payment lock avoids concurrent
     * postcommit recovery and the original ACK racing. A failed stage never
     * authorizes reexecution of the fiscal+CHARGE settlement. */
    public function continueCommittedReceipt(PDO $sif,array $config,string $payment,string $invoice,int $idInsc):array
    {
        $pending=['web_projection_status'=>'PENDING_OR_REVIEW','web_summary_status'=>'PENDING_OR_REVIEW',
            'web_summary_code'=>null,'notification_status'=>'PENDING','notification_code'=>null,
            'notification_queued'=>false,'notification_uuid'=>null,'notification_outbox_status'=>null,
            'notification_idempotency_reused'=>null,'smtp_attempted'=>false,'retry_payment'=>false,
            'safe_to_repeat_settlement'=>false];
        if($sif->inTransaction()||!self::uuid($payment)||!self::uuid($invoice)||$idInsc<1
            ||(!in_array(getenv('SIF_ENV'),['development','test','preproduction'],true)&&!ManualLinkedRuntime::active(null,true)))return $pending;
        $lock='sif:uc023:postcommit:'.$payment;
        $owned=false;
        try{
            (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($sif,(string)getenv('SIF_ENV'),true);
            $q=$sif->prepare('SELECT GET_LOCK(?,0)');
            if(!$q||!$q->execute([$lock])||(int)$q->fetchColumn()!==1)return $pending;
            $owned=true;
            // Bind the continuation to the durable original receipt, not
            // merely a caller-supplied payment UUID or a sibling invoice.
            $proof=$this->one($sif,"SELECT a.UUID_FACTURA,p.UUID_PAYMENT,m.ID_INSC_DESTI
                FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
                JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA
                JOIN enrollment_fund_movement m ON m.UUID_PAYMENT=p.UUID_PAYMENT AND m.UUID_FACTURA=f.UUID_FACTURA
                JOIN sif_audit_event e ON e.RESOURCE_TYPE='PAYMENT' AND e.RESOURCE_ID=p.UUID_PAYMENT
                   AND e.ACTION='CREATE' AND e.RESULT='SUCCEEDED' AND e.REASON_CODE IN ('UC023_FIRST_MANUAL_F1','UC023_LATER_MANUAL_F1')
                WHERE p.UUID_PAYMENT=? AND f.UUID_FACTURA=? AND m.ID_INSC_DESTI=?
                  AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' AND p.METODE='TRANSFERENCIA'
                  AND f.TIPUS_FACTURA='F1' AND f.ESTAT_FACTURA='ISSUED'
                  AND a.TIPUS_ASSIGNACIO='INSTALLMENT_PAYMENT' AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
                  AND p.IMPORT=f.TOTAL AND a.IMPORT_ASSIGNAT=p.IMPORT AND m.IMPORT=p.IMPORT
                  AND JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.uuid_payment'))=p.UUID_PAYMENT
                  AND JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.uuid_factura'))=f.UUID_FACTURA
                  AND JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.inscription_id'))=CAST(m.ID_INSC_DESTI AS CHAR)
                  AND (SELECT COUNT(*) FROM payment_allocation WHERE UUID_PAYMENT=p.UUID_PAYMENT)=1
                  AND (SELECT COUNT(*) FROM enrollment_fund_movement WHERE UUID_PAYMENT=p.UUID_PAYMENT AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION')=1
                LIMIT 2",[$payment,$invoice,$idInsc]);
            if(!is_array($proof)||($proof['UUID_PAYMENT']??null)!==$payment||($proof['UUID_FACTURA']??null)!==$invoice
                ||(string)($proof['ID_INSC_DESTI']??'')!==(string)$idInsc)return $pending;
            $issued=['uuid_payment'=>$payment,'uuid_factura'=>$invoice];
            $projection = ['status'=>'PENDING', 'retry_payment'=>false];
            try {
                $projection = (new Uc023WebPaymentProjectionRuntime())->afterCommit(
                    $sif,$config,
                    ['uuid_factura'=>$issued['uuid_factura'],
                     'payment_payload'=>['inscription_id'=>$idInsc]],
                    ['ok'=>true,'uuid_factura'=>$issued['uuid_factura'],
                     'uuid_payment'=>$issued['uuid_payment'],
                     'idempotency_reused'=>false]
                );
            } catch (\Throwable) {
                $projection=['status'=>'PENDING','retry_payment'=>false,
                    'code'=>'UC023_WEB_POSTCOMMIT_REQUIRES_REVIEW'];
            }
            // Postcommit consumers are OPTIONAL and must be isolated from the
            // already acknowledged F1+CHARGE. Even constructor/autoload failures
            // cannot convert an issued receipt into a repeatable payment request.
            $summary = [
                'status'=>'PENDING', 'uuid_payment'=>$issued['uuid_payment'],
                'retry_payment'=>false, 'invoice_issued'=>false,
                'payment_created'=>false,
                'code'=>'UC047_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW',
            ];
            try {
                $summary = (new Uc047PostcommitInvoiceSummaryRuntime())->afterCommit(
                    $sif,$config,$issued['uuid_payment'],$projection
                );
            } catch (\Throwable) {
                // Never retry the original transaction or expose an exception from
                // a failed optional WEB writer as a failed fiscal settlement.
            }
            // A receipt notice should not claim all accounting projections are
            // complete when the versioned UC-047 summary still needs recovery.
            // The SIF CHARGE is never retried, even on a failed summary.
            $noticeProjection = ($summary['status'] ?? null) === 'VERIFIED'
                ? $projection : ['status'=>'PENDING','retry_payment'=>false];
            $notice = [
                'status'=>'PENDING', 'uuid_payment'=>$issued['uuid_payment'],
                'notification_queued'=>false, 'smtp_attempted'=>false,
                'retry_payment'=>false,
                'code'=>'UC058_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW',
            ];
            try {
                $notice = (new Uc023PostcommitManualNoticeRuntime())->afterCommit(
                    $sif,$config,$issued['uuid_payment'],$noticeProjection,$summary,
                    [
                        'uuid_payment'=>$issued['uuid_payment'],
                        'uuid_factura'=>$issued['uuid_factura'],
                        'inscription_id'=>$idInsc,
                    ]
                );
            } catch (\Throwable) {
                // A missing notification dependency, WEB failure or uncertain
                // enqueue is for outbox inspection/recovery, never a second F1.
            }
            return [
                'web_projection_status'=>($projection['status'] ?? null)==='PROJECTED'
                    ? 'PROJECTED':'PENDING_OR_REVIEW',
                'web_summary_status'=>($summary['status'] ?? null)==='VERIFIED'
                    ? 'VERIFIED':'PENDING_OR_REVIEW',
                // Bounded internal reason codes, never raw Throwable/SQL/SMTP.
                'web_summary_code'=>self::safePostcommitCode($summary, [
                    'UC047_MANUAL_SUMMARY_PENDING_OR_REVIEW',
                    'UC047_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW',
                ]),
                'notification_status'=>$notice['status'],
                'notification_code'=>self::safePostcommitCode($notice, [
                    'UC058_UC047_SUMMARY_NOT_VERIFIED',
                    'UC058_UC023_RECEIPT_IDENTITY_NOT_VERIFIED',
                    'UC023_MANUAL_RECEIPT_NOTICE_PENDING_OR_REVIEW',
                    'UC058_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW',
                ]),
                'notification_queued'=>$notice['notification_queued'],
                // Private, typed trace of the ORIGINAL outbox row. In a replay
                // this can describe SENT/SENDING but MUST NOT trigger SMTP.
                'notification_uuid'=>$notice['notification_queued'] === true
                    ? ($notice['uuid_notification'] ?? null) : null,
                'notification_outbox_status'=>$notice['notification_queued'] === true
                    ? ($notice['outbox_status'] ?? null) : null,
                'notification_idempotency_reused'=>$notice['notification_queued'] === true
                    ? ($notice['idempotency_reused'] ?? null) : null,
                'smtp_attempted'=>false,
                'retry_payment'=>false,
                'safe_to_repeat_settlement'=>false,
            ];
        }catch(\Throwable){return $pending;}
        finally{
            if($owned){
                try{$q=$sif->prepare('SELECT RELEASE_LOCK(?)');if($q)$q->execute([$lock]);}
                catch(\Throwable){/* request connection must be discarded; no monetary retry */}
            }
        }
    }

    /**
     * Only stable internal postcommit codes may leave the dispatcher. Never
     * surface exception text, SQL details, bank references or SMTP addresses.
     */
    private static function safePostcommitCode(array $stage, array $allowed): ?string
    {
        $code = $stage['code'] ?? null;
        return is_string($code) && in_array($code, $allowed, true) ? $code : null;
    }

    public static function scopeFromFrozenOperation(
        array $op, array $fiscal, int $idInsc, int $idpag, string $amount
    ): array {
        if (($op['SOURCE_TYPE'] ?? null) !== 'CURS_PAYMENT'
            || ($op['CURRENCY'] ?? null) !== 'EUR'
            || ($op['UUID_OPERATION'] ?? null) !== ($fiscal['uuid_operation'] ?? null)) {
            throw SifException::conflict('UC023 settlement commercial operation source invalid');
        }
        try {
            $price = json_decode((string) ($op['PRICE_SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
            $tax = json_decode((string) ($op['TAX_SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC023 commercial/tax source is corrupt');
        }
        if (!is_array($price) || !is_array($tax)
            || ($price['source'] ?? null) !== 'legacy_pending_balance'
            || ($price['paid_before'] ?? null) !== '0.00'
            || !in_array($tax['fiscal_classification'] ?? null,
                ['ADVANCE','POST_SERVICE'], true)
            || ($tax['fiscal_timing'] ?? null) !== 'ON_RECEIPT'
            || ($tax['iva_regim'] ?? null) !== 'EXEMPT'
            || ($tax['exemption_reason'] ?? null) !== 'E1'
            || ($tax['legal_basis'] ?? null) !== 'LIVA_20_UNO_9') {
            throw SifException::conflict('UC023 first-F1 timing or E1 classification was not frozen in SIF');
        }
        $gross = self::money($price['contract_gross'] ?? null);
        $discount = self::money($price['contract_discount'] ?? null, true);
        $net = self::money($price['contract_total'] ?? null);
        $components = $price['discount_components'] ?? [];
        if (!is_array($components) || !array_is_list($components)
            || ($discount === '0.00') !== ($components === [])) {
            throw SifException::conflict('UC023 approved discount components are incomplete');
        }
        $declared = $fiscal['billing']['nif'] ?? null;
        if (!is_string($declared) || $declared === '') {
            throw SifException::conflict('UC023 missing approved fiscal recipient');
        }
        $scope = (new CourseCommercialReceiptScope())->resolve($op,$idInsc,$idpag,$amount);
        if (($scope['contract_total'] ?? null) !== $net
            || (string) ($fiscal['inscription_id'] ?? '') !== (string) $idInsc
            || (string) ($fiscal['idpag'] ?? '') !== (string) $idpag
            || ($fiscal['receipt_amount'] ?? null) !== $amount) {
            throw SifException::conflict('UC023 fiscal approval and commercial obligation differ');
        }
        return [
            'uuid_operation'=>$op['UUID_OPERATION'],
            'inscription_id'=>$idInsc,'idpag'=>$idpag,
            'billing_nif'=>$declared,
            'contract_gross'=>$gross,'contract_discount'=>$discount,
            'contract_total'=>$net,'discount_components'=>$components,
            'paid_before'=>'0.00','fiscal_timing'=>'ON_RECEIPT',
            'fiscal_classification'=>$tax['fiscal_classification'],
        ];
    }

    private function one(PDO $db, string $sql, array $params): ?array
    {
        $query=$db->prepare($sql);
        if (!$query || !$query->execute($params)) {
            throw SifException::unavailable('UC023 cannot read settlement sources');
        }
        $rows=$query->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1) {
            throw SifException::conflict('UC023 settlement source is ambiguous');
        }
        return $rows[0] ?? null;
    }
    private function authenticatedFiscalActor(array $authenticated): array
    {
        $id=$authenticated['actor_id']??null;
        $roles=$authenticated['roles']??null;
        $req=$authenticated['request_id']??null;
        if (!is_string($id) || trim($id)!==$id || $id===''
            || !is_array($roles) || !array_is_list($roles) || $roles===[]
            || !is_string($req) || !self::uuid($req)) {
            throw SifException::forbidden('UC023 fiscal actor is not a signed original request');
        }
        $issue=explode(',', (string) (getenv('SIF_INVOICE_ISSUE_WRITE_ROLES')?:''));
        $installment=explode(',', (string) (getenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES')?:''));
        $allowed=array_intersect(
            array_map(static fn(string $x):string=>strtoupper(trim($x)),$issue),
            array_map(static fn(string $x):string=>strtoupper(trim($x)),$installment),
            $roles
        );
        $role=array_values(array_filter($allowed,static fn(string $x):bool=>$x!==''))[0]??null;
        if (!is_string($role)) throw SifException::forbidden('UC023 fiscal issuer role not authorized');
        $actor=[
            'authenticated_internal'=>true,
            'actor_id'=>$id,'actor_role'=>$role,
            'roles'=>$roles,'request_id'=>$req
        ];
        (new ManualFirstFractionEvidenceAuditRecorder())
            ->requireAuthorizedActor($actor,(string) getenv('SIF_ENV'));
        return $actor;
    }
    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match(
            '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di',$v
        )===1;
    }
    private static function positive(mixed $v): int
    {
        if ((!is_string($v) && !is_int($v))
            || preg_match('/^[1-9][0-9]*$/D',(string)$v)!==1
            || strlen((string)$v)>strlen((string)PHP_INT_MAX)
            || (strlen((string)$v)===strlen((string)PHP_INT_MAX)
                && strcmp((string)$v,(string)PHP_INT_MAX)>0)) {
            throw SifException::conflict('UC023 invalid enrollment/IDPAG');
        }
        return (int)$v;
    }
    private static function money(mixed $v, bool $allowZero=false): string
    {
        if (!is_string($v)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',$v)!==1) {
            throw SifException::conflict('UC023 requires exact frozen cents');
        }
        [$whole,$fraction]=array_pad(explode('.',$v,2),2,'');
        $cents=(int)$whole*100+(int)str_pad($fraction,2,'0',STR_PAD_RIGHT);
        if ($cents===0 && !$allowZero) throw SifException::conflict('UC023 amount must be positive');
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}

