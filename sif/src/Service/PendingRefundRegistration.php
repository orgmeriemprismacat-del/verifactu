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

    /** Compose UC028's real baseline provider on the server owner's locked
     * WEB session. The owner must independently enforce the all-channel
     * fence across UC028 COMMIT and FAC044 settlement/PREPARE, and release
     * its read-only WEB transaction before using fresh sessions for recover.
     * This method neither creates credentials nor claims that fence exists.
     */
    public static function handleWithFencedBaseline(PDO $sif,PDO $web,array $config,
        array $identity,array $cmd,\Closure $allChannelFence): array
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true
            || ($cmd['action']??null)!=='confirm_registration'
            || $sif===$web || $sif->inTransaction() || !$web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || !in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Authorized DEV SIF and locked WEB sessions required');
        }
        $bridge=new self($sif,$config,new RefundRegistrationProjectionBaseline($web,$allChannelFence));
        $result=$bridge->handle($identity,$cmd);
        if ($sif->inTransaction() || !$web->inTransaction()) {
            throw new \RuntimeException('Review original refund outcome; owner sessions changed');
        }
        return $result;
    }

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
        $primary=null;
        try {
            return $this->process($identity,$cmd);
        } catch (\Throwable $e) {
            $primary=$e;
            throw $e;
        } finally {
            self::finish($this->db,$key,$primary);
        }
    }

    private static function begin(PDO $db): void
    {
        if ($db->inTransaction() || $db->beginTransaction()!==true || !$db->inTransaction()) {
            throw new \RuntimeException('FAC044 transaction start uncertain');
        }
    }

    private static function commit(PDO $db): void
    {
        if (!$db->inTransaction() || $db->commit()!==true || $db->inTransaction()) {
            throw new \RuntimeException('FAC044 commit uncertain; reconcile original receipt');
        }
    }

    private static function rollback(PDO $db): void
    {
        if (!$db->inTransaction() || $db->rollBack()!==true || $db->inTransaction()) {
            throw new \RuntimeException('FAC044 rollback uncertain');
        }
    }

    /** Always attempt both cleanup steps, even if rollback fails. Preserve
     * the primary exception when cleanup becomes uncertain; discard session.
     */
    private static function finish(PDO $db,string $key,?\Throwable $primary): void
    {
        $cleanup=null;
        try {
            if ($db->inTransaction()) self::rollback($db);
        } catch (\Throwable $e) {
            $cleanup=$e;
        }
        try {
            if ((string)RefundRegistrationSql::column($db,'SELECT RELEASE_LOCK(?)',[$key])!=='1') {
                throw new \RuntimeException('FAC044 lock release uncertain');
            }
        } catch (\Throwable $e) {
            $cleanup??=$e;
        }
        if ($cleanup!==null) {
            throw new \RuntimeException('FAC044 cleanup uncertain; discard session and reconcile original receipt',0,$primary??$cleanup);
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
        self::begin($this->db);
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
                    self::rollback($this->db);
                    return ['link_required'=>true];
                }
                if ($linked['case_id']!==$cmd['case_id']) throw new \DomainException();
                $linkedResult=$cases->matchReceipt($actor,$cmd['name'],$cmd,$this->config,true,$identity);
                $operation=$linkedResult['projection_operation'];
                self::commit($this->db);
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
            self::rollback($this->db);
            return ['link_required'=>true];
        }
        $preview=$cmd['action']==='preview_registration';
        if ($preview) {
            // UC028 owns the evidence lookup and revalidates the ACL and reserved lots.
            self::commit($this->db);
            $result=$workflow->run($identity,self::previewRequest($cmd));
            if (($result['state']??null)!=='PREVIEWED' || isset($result['lock_release_state'])) {
                throw new \DomainException();
            }
            $cmd['registration']=$result['case_id'];
            $cmd['preview_hash']=$result['preview_hash'];
            self::begin($this->db);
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
        self::commit($this->db);
        if ($preview) {
            return ['registration'=>$cmd['registration'],'preview_hash'=>$cmd['preview_hash'],
                'remaining'=>(int)$row['reserved_cents']-$cmd['cents'],'beneficiary'=>$proof['beneficiary']['name']];
        }
        $result=$workflow->run($identity,['action'=>'confirm_refund','case_id'=>$cmd['registration'],
            'preview_hash'=>$cmd['preview_hash']]);
        if (($result['state']??null)!=='COMPLETED' || $result['case_id']!==$cmd['registration']
            || ($result['notification']['state']??null)!==RefundRegistrationNotificationService::INTERNAL_HANDOFF
            || isset($result['lock_release_state'])) throw new \DomainException();
        self::begin($this->db);
        $operation=$cases->reconcile($cmd['case_id'],$cmd['registration'],$actor,$cmd['name'],$this->config,true,$identity);
        if ($operation===null) throw new \LogicException('Missing prepared refund projection');
        self::commit($this->db);
        return ['registered'=>true,'projection_operation'=>$operation];
    }
}
