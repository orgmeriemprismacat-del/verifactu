<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** One signed, one-shot later receipt. Recover the original command, never
 * guess whether a lost fiscal COMMIT succeeded. Release remains source OFF. */
final class ManualWorkspaceLaterInstallmentCommand
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;

    public static function enabled(array $config):bool
    {
        return (self::TERMINAL_RELEASED||ManualLinkedRuntime::writeEnabled('LATER',$config))&&ManualWorkspaceUc023Command::enabled($config)
            &&getenv('SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED')==='1'
            &&getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED')==='1';
    }

    public static function receipt(array $c):array
    {
        $c=ManualLinkedSettlementPolicy::request($c);
        if($c['mode']!=='TRANSFER')throw SifException::validation('UC023 later receipt requires transfer');
        return ['status'=>'CONFIRMED','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA',
            'reference'=>$c['reference'],'movement_date'=>$c['date'],'bank'=>$c['bank'],'amount'=>$c['amount']];
    }

    public static function validate(array $c):void
    {
        if(array_keys($c)!==['action','command_id','anchor','collection','billing','fingerprint','fiscal_fingerprint','uuid_operation','confirmed','delivery']
            ||$c['action']!=='CONFIRM_WORKSPACE_LATER_MANUAL'||$c['confirmed']!==true
            ||!is_int($c['anchor'])||$c['anchor']<1||!is_array($c['collection'])||!is_array($c['billing']))
            throw SifException::validation('UC023 exact later command required');
        foreach(['command_id','uuid_operation'] as $k)
            if(!is_string($c[$k])||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$c[$k]))
                throw SifException::validation('UC023 invalid later identity');
        foreach(['fingerprint','fiscal_fingerprint'] as $k)
            if(!is_string($c[$k])||!preg_match('/^[a-f0-9]{64}$/D',$c[$k]))
                throw SifException::validation('UC023 invalid later fingerprint');
        if(!is_array($c['delivery']))throw SifException::validation('Later mail choice required');
        self::receipt($c['collection']);
        ManualWorkspaceUc023Command::billingRequest($c['billing']);
    }

    public function execute(PDO $db,PDO $web,PDO $intra,array $config,array $actor,array $command):array
    {
        self::validate($command);
        ManualWorkspaceUc023Command::authorize($db,$config,$actor,true);
        if(!ManualLinkedRuntime::fenceEnabled())return Uc023PendingTpvTransfer::withOrders($db,$command['anchor'],
            fn()=>$this->executeUnderLease($db,$web,$intra,$config,$actor,$command,false));
        $result=Uc023PendingTpvTransfer::withOrders($db,$command['anchor'],fn()=>
            CourseCancellationIngressFence::withAnchor($db,$web,$command['anchor'],fn()=>$this->executeUnderLease($db,$web,$intra,$config,$actor,$command,true),true));
        return $result+(new Uc023FirstManualSettlementDispatcher())->continueCommittedReceipt($db,$config,$result['uuid_payment'],$result['uuid_factura'],$command['anchor']);
    }
    private function executeUnderLease(PDO $db,PDO $web,PDO $intra,array $config,array $actor,array $command,bool $deferPostcommit):array
    {
        if(!self::enabled($config))throw SifException::unavailable('UC023 later terminal disabled');
        ManualWorkspaceUc023Command::authorize($db,$config,$actor,true);
        self::validate($command);
        ManualBankHumanReviewActionGateway::accountCode($command['collection']['bank']);
        // Select a single role authorized for ALL actions, never invent a role.
        $actor['actor_role']=ManualWorkspaceUc023Command::executionRole($actor);
        $actor['authenticated_internal']=true;
        (new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,(string)getenv('SIF_ENV'));
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($db,(string)getenv('SIF_ENV'));
        $guard=new ManualWorkspaceLaterInstallmentGuard($web,$intra,$config,$actor,$command);
        // Commit the original dispatch before any staging / money. The
        // subsequent transaction either writes ALL graphs or none of them.
        $p=$this->reserve($db,$actor,$command,$guard);
        $scope=$p['proposal']['scope'];
        $receipt=self::receipt($command['collection']);
        $issued=(new ManualFirstFractionApprovedSettlement())->executeHumanReviewed($db,$scope,$receipt,$p['fiscal'],$actor,$guard);
        if(($issued['ok']??null)!==true||($issued['audit_evidence_verified']??null)!==true)
            throw SifException::conflict('UC023 later settlement not verified');
        ManualWorkspaceInvoiceMail::continueCommitted($db,$config,$actor,'UC023',$command['command_id'],$issued['uuid_factura']);
        return ['ok'=>true,'status'=>'SIF_ATOMIC_LATER_MANUAL_SETTLEMENT_COMMITTED',
            'uuid_operation'=>$scope['uuid_operation'],'uuid_factura'=>$issued['uuid_factura'],
            'uuid_payment'=>$issued['uuid_payment'],'idempotency_reused'=>false,'fiscal_postcondition_verified'=>true]
            +($deferPostcommit?[]:(new Uc023FirstManualSettlementDispatcher())->continueCommittedReceipt(
                $db,$config,$issued['uuid_payment'],$issued['uuid_factura'],$scope['inscription_id']));
    }

    private function reserve(PDO $db,array $actor,array $c,ManualWorkspaceLaterInstallmentGuard $guard):array
    {
        if($db->inTransaction()||$db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false||!$db->beginTransaction())
            throw SifException::unavailable('UC023 later dispatch cannot begin');
        $commitAttempted=false;
        try{
            $p=$guard->observeLocked($db);
            $delivery=ManualWorkspaceInvoiceMail::confirmSelection($p['preview'],$c['delivery']);
            $scope=$p['proposal']['scope'];$uuid=$scope['uuid_operation'];
            $prior=self::rows($db,"SELECT RESOURCE_ID,CHANGESET_JSON FROM sif_audit_event
                WHERE RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND ACTION='DISPATCH' AND RESULT='REQUESTED'
                AND (RESOURCE_ID=? OR JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_operation'))=?
                OR JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.inscription_id'))=?
                OR JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.receipt_reference_hash'))=?) LIMIT 502 FOR UPDATE",
                [$c['command_id'],$uuid,(string)$c['anchor'],hash('sha256',$c['collection']['reference'])]);
            $covered=array_column($p['coverage'],'uuid_factura');
            foreach($prior as $row){
                $j=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
                if($row['RESOURCE_ID']===$c['command_id']||($j['uuid_operation']??null)===$uuid
                    ||($j['receipt_reference_hash']??null)===hash('sha256',$c['collection']['reference']))
                    throw SifException::conflict('UC023 later command or receipt already reserved');
                $op=(new \Prisma\Sif\Repository\CommercialOperationRepository())->findByUuid($db,$j['uuid_operation']??'',true);
                if(!is_array($op)||!in_array($op['UUID_FACTURA']??null,$covered,true))
                    throw SifException::conflict('UC023 earlier unresolved command must be recovered');
            }
            if(count($prior)>500)throw SifException::conflict('UC023 history requires reconciliation');
            (new SifAuditEventRepository())->append($db,[
                'request_id'=>$c['command_id'],'correlation_id'=>$c['command_id'],'action'=>'DISPATCH','result'=>'REQUESTED',
                'resource_type'=>'UC023_WORKSPACE_COMMAND','resource_id'=>$c['command_id'],
                'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN',
                'actor_id'=>$actor['actor_id'],'actor_role'=>$actor['actor_role'],'reason_code'=>'UC023_WORKSPACE_DISPATCH',
                'after_hash'=>$c['fingerprint'],'changeset'=>[
                    'kind'=>'LATER','uuid_operation'=>$uuid,'inscription_id'=>$scope['inscription_id'],'idpag'=>$scope['idpag'],
                    'amount'=>$c['collection']['amount'],'paid_before'=>$scope['paid_before'],
                    'receipt_reference_hash'=>hash('sha256',$c['collection']['reference']),
                    'fiscal_fingerprint'=>$c['fiscal_fingerprint'],'commercial_snapshot_sha256'=>$p['proposal']['snapshot_sha256'],
                    'pending_tpv_transfer_set'=>$p['proposal']['pending_tpv_transfer_set'],'delivery'=>$delivery,
                ]]);
            $commitAttempted=true;
            if(!$db->commit())throw SifException::unavailable('UC023 later dispatch ACK uncertain');
            return $p;
        }catch(\Throwable $e){
            try{if($db->inTransaction())$db->rollBack();}catch(\Throwable){throw SifException::unavailable('UC023 later dispatch outcome uncertain');}
            if($commitAttempted)throw SifException::unavailable('UC023 later dispatch outcome uncertain');
            throw $e;
        }
    }

    public static function journal(PDO $db,array $actor,string $id,bool $locked=false):?array
    {
        $r=self::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
            AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND REASON_CODE='UC023_WORKSPACE_DISPATCH'
            AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2".($locked?' FOR UPDATE':''),[$id,$id,$actor['actor_id']]);
        if(count($r)!==1)return null;
        $intent=json_decode($r[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        return ($intent['kind']??null)==='LATER'?$r[0]+['intent'=>$intent]:null;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('UC023 later journal unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
