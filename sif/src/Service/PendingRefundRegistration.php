<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** FAC044 adapter only. UC028 owns its journal, idempotency, payment transaction and source verification. */
final class PendingRefundRegistration
{
    public function __construct(private PDO $db,private array $config) {}

    public function handle(array $identity,array $cmd): array
    {
        if ($this->db->inTransaction() || !class_exists(RefundRegistrationPendingReservation::class)
            || ($this->config['refund_registration']['transitional_only']??false)!==true
            || !in_array($cmd['action'],['preview_registration','confirm_registration'],true)
            || !preg_match('/^[a-f0-9]{64}$/D',$cmd['evidence_id'])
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

    private function process(array $identity,array $cmd): array
    {
        $cases=new PendingRefundCases($this->db);
        $actor=$identity['actor_id'];
        $decision='FAC044:'.$cmd['case_id'];
        $workflow=new RefundRegistrationWorkflow($this->db,$this->config);
        $this->db->beginTransaction();
        $row=$cases->receiptContext($actor,$cmd);
        // If a previous commit lost its response, use the existing link-only path first.
        $open=RefundRegistrationSql::one($this->db,"SELECT a.RESOURCE_ID FROM sif_audit_event a
            WHERE a.RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.input.decision_ref'))=?
            AND NOT EXISTS (SELECT 1 FROM pending_refund_settlement s
                WHERE s.registration_id=a.RESOURCE_ID AND s.case_id=?) LIMIT 1",[$decision,$cmd['case_id']]);
        if ($open!==null) throw new \DomainException();
        $proof=(new RefundRegistrationEvidenceSource($this->config))->load($cmd['evidence_id']);
        PendingRefundCases::verifyReceiptFields($proof,$cmd);
        $input=['evidence_id'=>$cmd['evidence_id'],'decision_ref'=>$decision,
            'reason_code'=>'FAC044','reason'=>$cmd['reason']];
        $preview=$cmd['action']==='preview_registration';
        if (!$preview) {
            $journal=new RefundRegistrationJournal();
            $proposal=$journal->load($this->db,$cmd['registration']);
            if (($proposal['state']??null)!=='PREVIEWED' || $proposal['actor_id']!==$actor
                || !hash_equals($proposal['preview_hash'],$cmd['preview_hash'])
                || !hash_equals($journal->hash($proposal['input']),$journal->hash($input))
                || !hash_equals($proposal['evidence_hash'],$journal->hash($proof))) throw new \DomainException();
        }
        // Never nest the UC028 transaction. It locks and verifies the reservation again.
        $this->db->commit();
        if ($preview) {
            $result=$workflow->run($identity,['action'=>'preview_refund']+$input);
            if (($result['state']??null)!=='PREVIEWED' || isset($result['lock_release_state'])) throw new \DomainException();
            return ['registration'=>$result['case_id'],'preview_hash'=>$result['preview_hash'],
                'remaining'=>(int)$row['reserved_cents']-$cmd['cents'],'beneficiary'=>$proof['beneficiary']['name']];
        }
        $result=$workflow->run($identity,['action'=>'confirm_refund','case_id'=>$cmd['registration'],
            'preview_hash'=>$cmd['preview_hash']]);
        if (($result['state']??null)!=='COMPLETED' || $result['case_id']!==$cmd['registration']
            || isset($result['lock_release_state'])) throw new \DomainException();
        $this->db->beginTransaction();
        $cases->reconcile($cmd['case_id'],$cmd['registration'],$actor,$cmd['name'],$this->config);
        $this->db->commit();
        return ['registered'=>true];
    }
}
