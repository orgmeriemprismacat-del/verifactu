<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** FAC044 adapter only. UC028 owns its journal, idempotency, payment transaction and source verification. */
final class PendingRefundRegistration
{
    /** The server orchestrator supplies the existing UC028 baseline provider only
     * with an independently owned WEB transaction and all-channel fence.
     * HTTP does not construct an unverified provider or open WEB credentials here.
     */
    public function __construct(private PDO $db,private array $config,
        private ?RefundRegistrationBaselineProvider $projectionBaseline=null) {}

    public function handle(array $identity,array $cmd): array
    {
        if ($this->db->inTransaction() || !class_exists(RefundRegistrationPendingReservation::class)
            || !method_exists(RefundRegistrationNotificationService::class,'internalOnly')
            || ($this->config['refund_registration']['transitional_only']??false)!==true
            || !in_array($cmd['action'],['preview_registration','confirm_registration'],true)
            || isset($cmd['evidence_id']) || isset($cmd['reason'])
            || !preg_match('/^[a-f0-9]{64}$/D',$cmd['digest']??'')
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$cmd['case_id'])
            || trim($cmd['name'])==='') throw new \DomainException();
        $key='fac044:'.$cmd['case_id'];
        if ((string)RefundRegistrationSql::column($this->db,'SELECT GET_LOCK(?, 5)',[$key])!=='1') {
            throw new \DomainException();
        }
        try {
            return $this->process($identity,$cmd);
        } finally {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ((string)RefundRegistrationSql::column($this->db,'SELECT RELEASE_LOCK(?)',[$key])!=='1') {
                throw new \RuntimeException('Review required');
            }
        }
    }

    /** Existing V5 response shape. Internal PREPARE identities never cross HTTP. */
    public static function receiptResponse(array $result): array
    {
        return array_intersect_key($result,array_flip([
            'registered','link_required','registration','preview_hash','remaining','beneficiary',
        ]));
    }

    /** Only the case and server-computed digest cross the UC028 preview boundary. */
    public static function previewRequest(array $cmd): array
    {
        return RefundRegistrationRequest::normalize(['action'=>'preview_pending_refund',
            'pending_case_id'=>$cmd['case_id'],'source_sha256'=>$cmd['digest']]);
    }

    /** Match the original UC028 approval, not a browser-supplied payment identity. */
    public static function assertCompletedConfirmation(array $case,array $cmd,string $actor): void
    {
        if (($case['state']??null)!=='COMPLETED'
            || ($case['case_id']??null)!==($cmd['registration']??null)
            || ($case['actor_id']??null)!==$actor
            || ($case['input']['decision_ref']??null)!=='FAC044:'.$cmd['case_id']
            || ($case['input']['reason_code']??null)!=='FAC044_VERIFIED_RETURN'
            || !is_string($case['preview_hash']??null) || !is_string($cmd['preview_hash']??null)
            || !hash_equals($case['preview_hash'],$cmd['preview_hash'])
            || !is_int($case['reservation_proof']['version']??null)
            || $case['reservation_proof']['version']!==($cmd['version']??null)) {
            throw new \DomainException('Original confirmation required');
        }
    }

    private function process(array $identity,array $cmd): array
    {
        $cases=new PendingRefundCases($this->db);
        $actor=$identity['actor_id'];
        $decision='FAC044:'.$cmd['case_id'];
        $workflow=new RefundRegistrationWorkflow($this->db,$this->config,null,null,$this->projectionBaseline);
        $this->db->beginTransaction();
        $row=$cases->receiptContext($actor,$cmd,false);
        // Only a previously confirmed proposal may bypass the open-state check.
        // Never submit a second UC028 confirmation on the recovery path.
        if ($cmd['action']==='confirm_registration') {
            foreach (['registration','preview_hash'] as $field) {
                if (!is_string($cmd[$field]??null) || !preg_match('/^[a-f0-9]{64}$/D',$cmd[$field]))
                    throw new \DomainException();
            }
            $journal=new RefundRegistrationJournal();
            $completed=$journal->load($this->db,$cmd['registration']);
            if (($completed['state']??null)==='COMPLETED') {
                self::assertCompletedConfirmation($completed,$cmd,$actor);
                if (!hash_equals($completed['evidence_hash'],$journal->hash($completed['evidence'])))
                    throw new \DomainException();
                PendingRefundCases::verifyReceiptFields($completed['evidence'],$cmd);
                $linked=RefundRegistrationSql::one($this->db,'SELECT case_id FROM pending_refund_settlement
                    WHERE registration_id=? FOR UPDATE',[$cmd['registration']]);
                if ($linked===null) {
                    $this->db->rollBack();
                    return ['link_required'=>true];
                }
                if ($linked['case_id']!==$cmd['case_id']) throw new \DomainException();
                $linkedResult=$cases->matchReceipt($actor,$cmd['name'],$cmd,$this->config,true,$identity);
                $operation=$linkedResult['projection_operation'];
                $this->db->commit();
                return ['registered'=>true,'projection_operation'=>$operation];
            }
        }
        PendingRefundCases::assertOpenReceiptContext($row,$cmd);
        // If a previous commit lost its response, use the existing link-only path first.
        $open=RefundRegistrationSql::one($this->db,"SELECT a.RESOURCE_ID FROM sif_audit_event a
            WHERE a.RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.input.decision_ref'))=?
            AND NOT EXISTS (SELECT 1 FROM pending_refund_settlement s
                WHERE s.registration_id=a.RESOURCE_ID AND s.case_id=?) LIMIT 1",[$decision,$cmd['case_id']]);
        if ($open!==null) {
            $this->db->rollBack();
            return ['link_required'=>true];
        }
        $preview=$cmd['action']==='preview_registration';
        if ($preview) {
            // UC028 owns the evidence lookup and revalidates the ACL and reserved lots.
            $this->db->commit();
            $result=$workflow->run($identity,self::previewRequest($cmd));
            if (($result['state']??null)!=='PREVIEWED' || isset($result['lock_release_state'])) {
                throw new \DomainException();
            }
            $cmd['registration']=$result['case_id'];
            $cmd['preview_hash']=$result['preview_hash'];
            $this->db->beginTransaction();
            $row=$cases->receiptContext($actor,$cmd);
        }
        foreach (['registration','preview_hash'] as $field) {
            if (!preg_match('/^[a-f0-9]{64}$/D',$cmd[$field]??'')) throw new \DomainException();
        }
        $journal=new RefundRegistrationJournal();
        $proposal=$journal->load($this->db,$cmd['registration']);
        if (($proposal['state']??null)!=='PREVIEWED' || $proposal['actor_id']!==$actor
            || ($proposal['input']['decision_ref']??null)!==$decision
            || ($proposal['input']['reason_code']??null)!=='FAC044_VERIFIED_RETURN'
            || $proposal['expires_at']<time()
            || !hash_equals($proposal['preview_hash'],$cmd['preview_hash'])) throw new \DomainException();
        $proof=(new RefundRegistrationEvidenceSource($this->config))->load($proposal['input']['evidence_id']);
        if (!hash_equals($proposal['evidence_hash'],$journal->hash($proof))) throw new \DomainException();
        PendingRefundCases::verifyReceiptFields($proof,$cmd);
        $this->db->commit();
        if ($preview) {
            return ['registration'=>$cmd['registration'],'preview_hash'=>$cmd['preview_hash'],
                'remaining'=>(int)$row['reserved_cents']-$cmd['cents'],'beneficiary'=>$proof['beneficiary']['name']];
        }
        $result=$workflow->run($identity,['action'=>'confirm_refund','case_id'=>$cmd['registration'],
            'preview_hash'=>$cmd['preview_hash']]);
        if (($result['state']??null)!=='COMPLETED' || $result['case_id']!==$cmd['registration']
            || ($result['notification']['state']??null)!==RefundRegistrationNotificationService::INTERNAL_HANDOFF
            || isset($result['lock_release_state'])) throw new \DomainException();
        $this->db->beginTransaction();
        $operation=$cases->reconcile($cmd['case_id'],$cmd['registration'],$actor,$cmd['name'],$this->config,true,$identity);
        if ($operation===null) throw new \LogicException('Missing prepared refund projection');
        $this->db->commit();
        return ['registered'=>true,'projection_operation'=>$operation];
    }
}
