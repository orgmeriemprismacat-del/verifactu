<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;

/** Exclusive later-F1 guard. The original signed command is durable before
 * the handoff; the new commercial graph, fiscal approval, bank review and
 * actual settlement are written together in the handoff's transaction. */
final class ManualWorkspaceLaterInstallmentGuard
{
    private ?array $prepared=null;
    private ?PDO $owner=null;
    private ?array $review=null;

    public function __construct(private readonly PDO $web,private readonly PDO $intra,
        private readonly array $config,private readonly array $actor,private readonly array $command) {}

    /** Always take FLOW before reading current economic history. */
    public function observeLocked(PDO $db):array
    {
        if(!ManualWorkspaceLaterInstallmentCommand::enabled($this->config)||!$db->inTransaction())
            throw SifException::unavailable('UC023 later transaction disabled');
        $id=$this->command['anchor'];
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        SensitiveDiscountPaymentFence::assertOpen($db,$id);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
        $p=(new ManualWorkspaceLaterInstallmentPreview())->prepare($db,$this->web,$this->intra,$this->config,
            $this->actor,$id,$this->command['collection'],$this->command['billing'],$this->command['uuid_operation']);
        if(!hash_equals($this->command['fingerprint'],$p['fingerprint'])
            ||!hash_equals($this->command['fiscal_fingerprint'],Uc023FrozenFiscalApprovalRepository::digest($p['fiscal'])))
            throw SifException::conflict('UC023 later preview has changed');
        $this->assertPendingSet($db,$p);

        return $p;
    }

    public function assertPendingSet(PDO $db,array $p,bool $excludeCandidate=false):void
    {
        $expected=$p['proposal']['pending_tpv_transfer_set'];
        if($expected===[]){
            Uc023ManualCommercialSnapshotProducer::assertNoIntent($db,$this->command['anchor'],$p['proposal']['scope']['idpag'],true);
            return;
        }
        $actual=Uc023PendingTpvTransfer::observeLater($db,$p['observation']['scope'],$p['coverage'],
            $p['proposal']['operation'],$p['context'],true,$excludeCandidate);
        if($actual!==$expected)throw SifException::conflict('UC023 later pending order set changed');
    }

    /** Called only by the transaction owner after BEGIN and before evidence. */
    public function beforeIssue(PDO $db,array $scope,array $receipt):void
    {
        $p=$this->observeLocked($db);
        if($scope!==$p['proposal']['scope']||$receipt!==ManualWorkspaceLaterInstallmentCommand::receipt($this->command['collection']))
            throw SifException::conflict('UC023 later handoff source changed');
        $journal=ManualWorkspaceLaterInstallmentCommand::journal($db,$this->actor,$this->command['command_id'],true);
        if($journal===null||$journal['AFTER_HASH']!==$this->command['fingerprint']
            ||($journal['intent']['uuid_operation']??null)!==$scope['uuid_operation']
            ||($journal['intent']['commercial_snapshot_sha256']??null)!==$p['proposal']['snapshot_sha256']
            ||($journal['intent']['fiscal_fingerprint']??null)!==$this->command['fiscal_fingerprint']
            ||!ManualWorkspaceInvoiceMail::sameSelection($journal['intent']['delivery']??null,ManualWorkspaceInvoiceMail::confirmSelection($p['preview'],$this->command['delivery'])))
            throw SifException::conflict('UC023 later command not durably reserved');
        $this->owner=$db;$this->prepared=$p;
        $staged=(new CoursePaymentCommercialStager(new UuidGenerator()))->stageManualLater($db,$this,$this->actor['actor_id']);
        if(($staged['uuid_operation']??null)!==$scope['uuid_operation']||($staged['operation_created']??null)!==true)
            throw SifException::conflict('UC023 later commercial graph not staged');
        $this->recordFiscalApproval($db,$p['fiscal']);
        $c=$this->command['collection'];
        $this->review=(new ManualBankHumanReviewActionGateway())->recordLaterInTransaction($db,$this->actor,[
            'action'=>'record_human_bank_review','payment_origin'=>$c['bank'],'payment_reference'=>$c['reference'],
            'amount'=>$c['amount'],'movement_date'=>$c['date'],'bank_review_confirmed'=>true,
            'uuid_operation'=>$scope['uuid_operation'],'inscription_id'=>$scope['inscription_id'],
            'idpag'=>$scope['idpag'],'command_id'=>$this->command['command_id']],$this);
        if(($this->review['idempotency_reused']??null)!==false)
            throw SifException::conflict('UC023 later review not newly recorded');
    }

    public function preparedForStaging(PDO $db):array
    {
        if($db!==$this->owner||!$db->inTransaction()||$this->prepared===null)
            throw SifException::conflict('UC023 later guard has no owned preparation');
        return $this->prepared;
    }

    public function assertStaged(PDO $db,mixed $uuid):void
    {
        $p=$this->preparedForStaging($db);
        if($uuid!==$p['proposal']['operation']['UUID_OPERATION'])
            throw SifException::conflict('UC023 later staged identity differs');
        $row=(new CommercialOperationRepository())->findByUuid($db,$uuid,true);
        $this->assertFrozenOperation($row??[]);
    }

    public function assertFrozenOperation(array $row):void
    {
        if($this->prepared===null||$this->owner===null||!$this->owner->inTransaction()
            ||Uc023ManualCommercialSnapshotProducer::immutableDigest($row)!==$this->prepared['proposal']['snapshot_sha256']
            ||($row['STATUS']??null)!=='READY_FOR_PAYMENT')
            throw SifException::conflict('UC023 later immutable commercial source changed');
        foreach(['UUID_FACTURA','UUID_PAYMENT','UUID_INTENT'] as $field)
            if(!in_array($row[$field]??null,[null,''],true))throw SifException::conflict('UC023 later operation already consumed');
    }

    public function effectiveFrozenOperation(array $row):array
    {
        $this->assertFrozenOperation($row);
        return $row;
    }

    public function coverage(PDO $db,array $scope,array $receipt):array
    {
        $p=$this->preparedForStaging($db);
        if($scope!==$p['proposal']['scope']||$receipt!==ManualWorkspaceLaterInstallmentCommand::receipt($this->command['collection'])
            ||$this->review===null)
            throw SifException::conflict('UC023 later coverage is not bound to a reviewed receipt');
        $this->assertStaged($db,$scope['uuid_operation']);
        return $p['coverage'];
    }

    public function assertPayload(PDO $db,array $payload):void
    {
        $p=$this->preparedForStaging($db);$scope=$p['proposal']['scope'];
        $this->coverage($db,$scope,ManualWorkspaceLaterInstallmentCommand::receipt($this->command['collection']));
        if(($payload['uuid_operation']??null)!==$scope['uuid_operation']
            ||($payload['idempotency_key']??null)!==$p['proposal']['draft']['idempotency_key']
            ||($payload['billing']??null)!==$p['fiscal']['billing'])
            throw SifException::conflict('UC023 later writer not bound to confirmed candidate');
    }

    public function beforeCommit(PDO $db):void
    {
        $p=$this->preparedForStaging($db);$scope=$p['proposal']['scope'];
        $this->assertPendingSet($db,$p,true);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$scope['inscription_id']);
        // WEB hasn't been projected yet. Recheck the original enrollment and
        // recipient rather than demanding the new charge already be in WEB.
        $fresh=(new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($this->web,$scope['idpag']);
        if(ManualWorkspaceLaterInstallmentPreview::webIdentity($fresh)!==ManualWorkspaceLaterInstallmentPreview::webIdentity($p['context']))
            throw SifException::conflict('UC023 later WEB source changed before commit');
        $billing=Uc023FiscalApprovalProposal::resolveBilling($this->intra,$fresh['inscription'],
            ManualWorkspaceUc023Command::billingRequest($this->command['billing']),array_key_exists('email',$p['fiscal']['billing']));
        if($billing!==$p['fiscal']['billing'])throw SifException::conflict('UC023 later receiver changed before commit');
        // The atomic postcondition verifies the newly inserted F1+CHARGE.
        // Confirm that total coverage is now exactly previous paid + new net.
        $q=$db->prepare("SELECT UUID_FACTURA,COVERED_AMOUNT FROM commercial_course_invoice_coverage
            WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? ORDER BY UUID_FACTURA FOR UPDATE");
        if(!$q||!$q->execute([(string)$scope['inscription_id']]))throw SifException::unavailable('UC023 later coverage unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);$prior=array_column($p['coverage'],'covered_amount','uuid_factura');$new=0;
        foreach($rows as $row){
            if(isset($prior[$row['UUID_FACTURA']])){
                if($prior[$row['UUID_FACTURA']]!==$row['COVERED_AMOUNT'])throw SifException::conflict('UC023 earlier coverage changed');
                unset($prior[$row['UUID_FACTURA']]);
            }elseif($row['COVERED_AMOUNT']===$this->command['collection']['amount'])$new++;
            else throw SifException::conflict('UC023 unexpected later coverage');
        }
        if($prior!==[]||$new!==1)throw SifException::conflict('UC023 later coverage not conserved');
    }

    private function recordFiscalApproval(PDO $db,array $fiscal):void
    {
        $this->assertStaged($db,$fiscal['uuid_operation']);
        $role=$this->actor['actor_role'];$cmd=$this->command['command_id'];
        $digest=Uc023FrozenFiscalApprovalRepository::digest($fiscal);
        if(!hash_equals($this->command['fiscal_fingerprint'],$digest))
            throw SifException::conflict('UC023 later fiscal approval differs');
        $q=$db->prepare('INSERT INTO uc023_fiscal_approval (
            UUID_OPERATION,ID_INSC,IDPAG,RECEIPT_AMOUNT,STATUS,SNAPSHOT_JSON,SNAPSHOT_HASH,ACTOR_ID,ACTOR_ROLE,
            APPROVAL_SOURCE,REQUEST_ID,APPROVED_AT) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(6))');
        if(!$q||!$q->execute([$fiscal['uuid_operation'],$fiscal['inscription_id'],$fiscal['idpag'],$fiscal['receipt_amount'],
            'APPROVED',json_encode($fiscal,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION),
            $digest,$this->actor['actor_id'],$role,'SIF_VERIFIED_INTRANET_FISCAL',$cmd]))
            throw SifException::unavailable('UC023 later fiscal approval unavailable');
        (new SifAuditEventRepository())->append($db,[
            'request_id'=>$cmd,'correlation_id'=>$cmd,'action'=>'CONFIRM_UC023_FISCAL_RECEIVER','result'=>'SUCCEEDED',
            'resource_type'=>'UC023_FISCAL_APPROVAL','resource_id'=>$fiscal['uuid_operation'],
            'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN',
            'actor_id'=>$this->actor['actor_id'],'actor_role'=>$role,'reason_code'=>'UC023_FISCAL_RECIPIENT_CONFIRMED',
            'after_hash'=>$digest,'changeset'=>['operation_uuid'=>$fiscal['uuid_operation'],
                'inscription_id'=>$fiscal['inscription_id'],'idpag'=>$fiscal['idpag'],'fingerprint'=>$digest,
                'recipient_nif_sha256'=>hash('sha256',$fiscal['billing']['nif']),'confirmation_kind'=>'AUTHORIZED_INTRANET_OPERATOR']]);
    }
}
