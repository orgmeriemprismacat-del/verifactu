<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Staged orchestration of the already implemented UC023 canonical owners.
 * Terminal HTTP is scoped by ManualLinkedRuntime; no direct legacy release.
 * A fiscal approval and review are durable preparatory facts, not money.
 * Once any stage has been dispatched only the original command is recoverable.
 */
final class ManualWorkspaceUc023Command
{
    // No implicit legacy terminal release. The signed workspace uses ManualLinkedRuntime admission.
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;
    private const FLAGS=['SIF_MANUAL_LINKED_UC023_DEV_ENABLED',
        'SIF_UC023_FISCAL_APPROVAL_PREVIEW_ENABLED','SIF_UC023_FISCAL_APPROVAL_WRITE_ENABLED',
        'SIF_UC023_HUMAN_BANK_REVIEW_ENABLED','SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED',
        'SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED'];

    public static function enabled(array $config):bool
    {
        if((($config['env']??null)!=='development'&&!ManualLinkedRuntime::writeEnabled('UC023',$config)&&!ManualLinkedRuntime::writeEnabled('LATER',$config))||!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled())return false;
        foreach(self::FLAGS as $flag)if(!(ManualLinkedRuntime::suffix()!==null&&$flag==='SIF_MANUAL_LINKED_UC023_DEV_ENABLED')&&getenv($flag)!=='1')return false;
        return true;
    }

    /** The same terminal gates govern the availability bit; DEV previews
     * additionally give an allowlisted diagnosis, not an authorization. */
    public static function executionReadiness(array $config,string $bank,bool $later,bool $snapshotNeeded):array
    {
        $scope=$later?'LATER':'UC023';
        $allowed=$later?ManualWorkspaceLaterInstallmentCommand::enabled($config)
            :((self::TERMINAL_RELEASED||ManualLinkedRuntime::writeEnabled('UC023',$config))&&self::enabled($config));
        $bankReady=ManualBankHumanReviewActionGateway::accountReady($bank);
        $snapshotReady=!$snapshotNeeded||getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED')==='1';
        $available=$allowed&&$bankReady&&$snapshotReady;
        $blockers=[];
        if(!$available&&getenv('SIF_ENV')==='development'){
            if(!$allowed){
                $blockers=ManualLinkedRuntime::uc023DevBlockers($scope,$config);
                if(!$blockers)$blockers[]='PAY_UC023_EXECUTION_UNAVAILABLE';
            }
            if(!$bankReady)$blockers[]='PAY_BANK_ACCOUNT_NOT_READY';
            if(!$snapshotReady)$blockers[]='PAY_SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED';
        }
        return ['execution_available'=>$available,'execution_blockers'=>array_values(array_unique($blockers))];
    }

    private const ROLE_SETTINGS=['SIF_INVOICE_ISSUE_WRITE_ROLES','SIF_INSTALLMENT_PAYMENT_WRITE_ROLES',
        'SIF_UC023_FISCAL_APPROVAL_ROLES','SIF_UC023_HUMAN_BANK_REVIEW_WRITE_ROLES'];

    /** Canonical consumers keep their original role lists outside the
     * authenticated DEV workspace. A preview-only config never grants a write. */
    public static function roles(array $actor,array $settings,?array $previewConfig=null):array
    {
        $roles=$actor['roles']??null;
        if(!is_array($roles)||!array_is_list($roles))return [];
        $verified=ManualLinkedRuntime::uc023DevRoles($actor);
        if($verified!==null)return $verified;
        if($previewConfig!==null&&getenv('SIF_ENV')==='development'
            &&($previewConfig['env']??null)==='development'
            &&isset($previewConfig['manual_workspace_acl_roles']))
            return array_values(array_intersect($roles,$previewConfig['manual_workspace_acl_roles']));
        foreach($settings as $setting){
            $allowed=array_filter(array_map(static fn($v)=>strtoupper(trim($v)),explode(',',(string)getenv($setting))),
                static fn($v)=>$v!=='');
            $roles=array_values(array_intersect($roles,$allowed));
        }
        return $roles;
    }

    public static function authorize(PDO $db,array $config,array $actor,bool $write):void
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $recovery=$write&&ManualLinkedRuntime::active('RECOVERY',true);
        if(!self::roles($actor,self::ROLE_SETTINGS,(!$write||$recovery)?$config:null))
            throw SifException::forbidden('UC023 requires fiscal and bank review permissions');
        if($write&&!$recovery&&((!self::TERMINAL_RELEASED&&!ManualLinkedRuntime::active('UC023',true)
            &&!ManualLinkedRuntime::active('LATER',true))||!self::enabled($config)))
            throw SifException::unavailable('UC023 workspace execution disabled');
    }

    public static function executionRole(array $actor):string
    {
        $role=self::roles($actor,self::ROLE_SETTINGS)[0]??null;
        if(!is_string($role)||$role==='')throw SifException::forbidden('UC023 fiscal/bank operator role unavailable');
        return $role;
    }

    /** Normalize only a typed billing choice; never accept fiscal amount,
     * operation timing, recipient metadata beyond the canonical proposal. */
    public static function fiscalRequest(array $scope,array $collection,array $billing):array
    {
        return ['id_insc'=>$scope['member_ids'][0],'idpag'=>$scope['idpag'],
            'amount'=>$collection['amount'],'workspace_verified_contact'=>true]+self::billingRequest($billing);
    }

    /** Exact recipient choice, reusable when there is no payment at all. */
    public static function billingRequest(array $billing): array
    {
        $mode=$billing['mode']??null;
        $keys=match($mode){
            'ORIGINAL'=>['mode','province'],
            'SAVED_ENTITY'=>['mode','entity_id','province'],
            'CUSTOM'=>['mode','custom'],
            default=>throw SifException::validation('Unsupported linked fiscal receiver')
        };
        $actual=array_keys($billing);sort($actual);sort($keys);
        if($actual!==$keys)throw SifException::validation('Invalid linked receiver fields');
        return ['billing_mode'=>$mode]+match($mode){
            'ORIGINAL'=>['billing_province'=>$billing['province']],
            'SAVED_ENTITY'=>['billing_entity_id'=>$billing['entity_id'],'billing_province'=>$billing['province']],
            'CUSTOM'=>['billing_custom'=>$billing['custom']]
        };
    }

    public static function firstScope(array $observation,array $collection):array
    {
        $scope=$observation['scope']??[];$plan=$observation['plan']??[];
        $ids=$scope['member_ids']??null;
        if(($collection['mode']??null)!=='TRANSFER'||($observation['coverage_state']??null)!=='RECONCILED_OBSERVATION'
            ||($scope['kind']??null)!=='CURS'||!is_array($ids)||count($ids)!==1||!is_int($ids[0]??null)||$ids[0]<1
            ||!is_int($scope['idpag']??null)||$scope['idpag']<1||($scope['paid']??null)!=='0.00'
            ||($plan['owner']??null)!=='UC023'||($plan['action']??null)!=='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'
            ||($plan['receipt']??null)!==null||($plan['invoice_allocations']??null)!==[]
            ||($plan['collection_amount']??null)!==$collection['amount']||($plan['new_invoice_amount']??null)!==$collection['amount']
            ||ManualLinkedSettlementPolicy::cents($collection['amount'])>ManualLinkedSettlementPolicy::cents($scope['net']??null))
            throw SifException::conflict('UC023 only covers a first unbilled and uncollected ordinary course');
        return $scope;
    }

    /** One exact canonical preview from SIF sources, including proportional
     * discount lines. It is not a fiscal authorization or a real receipt. */
    public function preview(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,
        int $anchor,array $collection,array $billing):array
    {
        return $this->preparePreview($sif,$web,$intra,$config,$actor,$anchor,$collection,$billing)[0];
    }

    /** Private return also holds the typed proposal; never serialize it. */
    private function preparePreview(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,
        int $anchor,array $collection,array $billing,?string $proposedUuid=null):array
    {
        self::authorize($sif,$config,$actor,false);
        if(getenv('SIF_UC023_FISCAL_APPROVAL_PREVIEW_ENABLED')!=='1'
            ||$web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web')
            ||$intra->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('intranet'))
            throw SifException::unavailable('UC023 preview disabled or target unavailable');
        $collection=ManualLinkedSettlementPolicy::request($collection);
        $scope=self::firstScope((new ManualLinkedSettlementReader())->read($web,$sif,$anchor,$collection),$collection);
        $request=self::fiscalRequest($scope,$collection,$billing);
        $producer=Uc023ManualCommercialSnapshotProducer::observe($sif,$web,$scope,$collection,$proposedUuid);
        $proposal=Uc023FiscalApprovalProposal::fromServerSources($sif,$web,$intra,$request,$actor,$producer,$config);
        $snapshot=$proposal->snapshot();
        $op=$producer?->operation()??(new CommercialOperationRepository())->findByUuid($sif,$snapshot['uuid_operation']);
        if(!is_array($op)||!in_array($op['UUID_INTENT']??null,[null,''],true)
            ||!in_array($op['UUID_PAYMENT']??null,[null,''],true)||!in_array($op['UUID_FACTURA']??null,[null,''],true))
            throw SifException::conflict('UC023 commercial operation has an existing payment/TPV attempt');
        $frozen=Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation(
            $op,$snapshot,$scope['member_ids'][0],$scope['idpag'],$collection['amount']);
        if($frozen['contract_total']!==$scope['net'])
            throw SifException::conflict('UC023 frozen commercial price differs from WEB');
        // This is a draft only, generated via the same discount allocator
        // used by the evidence gate after confirmation.
        $draft=(new ManualFirstFractionFiscalDraftBuilder())->build($frozen,[
            'status'=>'CONFIRMED','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA',
            'reference'=>$collection['reference'],'movement_date'=>$collection['date'],
            'bank'=>$collection['bank'],'amount'=>$collection['amount']
        ]);
        $fingerprint=hash('sha256',json_encode([$scope,$collection,$request,$proposal->fingerprint(),$draft,$producer?->digest()],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $command=(new UuidGenerator())->generate();
        return [['ok'=>true,'status'=>'UC023_FISCAL_PREVIEW','simulation'=>true,'creates_invoice'=>false,
            'creates_payment'=>false,...self::executionReadiness($config,$collection['bank'],false,$producer!==null),
            'scope'=>$scope,'billing'=>$snapshot['billing'],
            'product'=>$snapshot['product'],'lines'=>ManualWorkspaceInvoiceMail::previewLines($draft['lines'],$snapshot['product']),'total'=>$draft['totals']['total'],'totals'=>ManualWorkspaceDraftPdf::courseTotals($draft,$snapshot['tax']??[]),
            'command_id'=>$command,'fingerprint'=>$fingerprint,
            'candidate'=>['action'=>'CONFIRM_WORKSPACE_FIRST_MANUAL','command_id'=>$command,'anchor'=>$anchor,
                'collection'=>$collection,'billing'=>$billing,'fingerprint'=>$fingerprint,
                'fiscal_fingerprint'=>$proposal->fingerprint(),'uuid_operation'=>$snapshot['uuid_operation']],
        ],$producer];
    }

    /** Terminal command, reachable only AFTER explicit release of the
     * original UC023 terminal endpoint; no parallel HTTP writer. */
    public function execute(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,array $command):array
    {
        if(!is_int($command['anchor']??null))throw SifException::validation('Missing manual anchor');
        self::authorize($sif,$config,$actor,true);
        // Acquire every pending order in stable order before FLOW.
        return Uc023PendingTpvTransfer::withOrders($sif,$command['anchor'],function()use($sif,$web,$intra,$config,$actor,$command):array{
            if(!ManualLinkedRuntime::fenceEnabled())return $this->executeUnderLease($sif,$web,$intra,$config,$actor,$command,false);
            $result=CourseCancellationIngressFence::withAnchor($sif,$web,$command['anchor'],
                fn()=>$this->executeUnderLease($sif,$web,$intra,$config,$actor,$command,true),true);
            if(($result['status']??null)==='UC023_COMMITTED')$result=array_replace($result,(new Uc023FirstManualSettlementDispatcher())->continueCommittedReceipt($sif,$config,$result['uuid_payment'],$result['uuid_factura'],$command['anchor']));
            return $result;
        });
    }
    private function executeUnderLease(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,array $command,bool $deferPostcommit):array
    {
        self::authorize($sif,$config,$actor,true);
        if(array_keys($command)!==['action','command_id','anchor','collection','billing','fingerprint','fiscal_fingerprint','uuid_operation','confirmed','delivery']
            ||$command['action']!=='CONFIRM_WORKSPACE_FIRST_MANUAL'||$command['confirmed']!==true
            ||!self::uuid4($command['command_id'])||!is_int($command['anchor'])
            ||!is_array($command['collection'])||!is_array($command['billing']))
            throw SifException::validation('UC023 exact confirmed workspace command required');
        $id=$command['command_id'];
        // Existing durable stage forbids a second execution even if its
        // original ACK was lost. Status is read-only and actor bound.
        $original=$this->status($sif,$config,$actor,$id);
        if(isset($original['preparation'])||($original['status']??null)!=='UC023_OUTCOME_UNCERTAIN'
            ||self::rows($sif,'SELECT REQUEST_ID FROM uc023_fiscal_approval WHERE REQUEST_ID=? LIMIT 2',[$id])!==[]
            ||self::rows($sif,'SELECT COMMAND_ID FROM manual_bank_human_review WHERE COMMAND_ID=? LIMIT 2',[$id])!==[])
            throw SifException::conflict('UC023 original command already prepared; recover instead');
        if(!is_string($command['uuid_operation']??null))throw SifException::validation('UC023 commercial identity missing');
        [$fresh,$producer]=$this->preparePreview($sif,$web,$intra,$config,$actor,$command['anchor'],
            $command['collection'],$command['billing'],$command['uuid_operation']);
        if($producer!==null&&getenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED')!=='1')
            throw SifException::unavailable('UC023 commercial snapshot writer disabled');
        foreach(['fingerprint','fiscal_fingerprint','uuid_operation'] as $key){
            $expected=$fresh['candidate'][$key];
            if(!is_string($command[$key])||!hash_equals($expected,$command[$key]))
                throw SifException::conflict('UC023 preview changed; no new settlement');
        }
        $command['delivery']=ManualWorkspaceInvoiceMail::confirmSelection($fresh,$command['delivery']);
        $scope=$fresh['scope'];$collection=$fresh['candidate']['collection'];
        $request=self::fiscalRequest($scope,$collection,$command['billing']);
        $guard=new ManualWorkspaceUc023Guard($web,$scope,$collection,$command['uuid_operation'],$producer);
        ManualBankHumanReviewActionGateway::accountCode($collection['bank']);
        $guard->assertWeb();
        // Record the one-shot dispatch durably BEFORE any preparatory write.
        // A crash before fiscal approval must remain discoverable across
        // sessions, not disappear from the list of original commands.
        $this->claimCommand($sif,$actor,$id,$scope,$collection,$command,$guard,$producer);
        $approval=(new Uc023FiscalApprovalRecorder())->confirm($sif,$web,$intra,
            $request+['confirmed_fiscal_snapshot'=>true],$actor,$command['fiscal_fingerprint'],$id,$producer);
        if(($approval['status']??null)!=='FISCAL_APPROVAL_RECORDED'||($approval['uuid_operation']??null)!==$command['uuid_operation']
            ||($approval['idempotency_reused']??null)!==false)
            throw SifException::conflict('UC023 fiscal confirmation not newly recorded; recover original command');
        $guard->assertWeb();
        $review=(new ManualBankHumanReviewActionGateway())->record($sif,$actor,[
            'action'=>'record_human_bank_review','payment_origin'=>$collection['bank'],
            'payment_reference'=>$collection['reference'],'amount'=>$collection['amount'],
            'movement_date'=>$collection['date'],'bank_review_confirmed'=>true,
            'uuid_operation'=>$command['uuid_operation'],'inscription_id'=>$scope['member_ids'][0],
            'idpag'=>$scope['idpag'],'command_id'=>$id
        ]);
        if(($review['ok']??null)!==true||($review['idempotency_reused']??null)!==false||!self::uuid($review['uuid_review']??null))
            throw SifException::conflict('UC023 bank review not newly recorded; recover original command');
        $ack=(new Uc023FirstManualSettlementDispatcher())->execute($sif,$actor,$review['uuid_review'],$config,$guard,$deferPostcommit);
        $result=$this->status($sif,$config,$actor,$id);
        if(!$deferPostcommit&&($result['status']??null)==='UC023_COMMITTED'&&($result['uuid_payment']??null)===($ack['uuid_payment']??null)
            &&($result['uuid_factura']??null)===($ack['uuid_factura']??null)){
            foreach(['web_projection_status','web_summary_status','notification_status','notification_queued'] as $key)
                $result[$key]=$ack[$key]??null;
        }
        if(($result['status']??null)==='UC023_COMMITTED')ManualWorkspaceInvoiceMail::continueCommitted($sif,$config,$actor,'UC023',$id,$result['uuid_factura']);
        return $result;
    }

    private function claimCommand(PDO $db,array $actor,string $id,array $scope,array $collection,
        array $command,ManualWorkspaceUc023Guard $guard,?Uc023ManualCommercialSnapshotProducer $producer):void
    {
        if($db->inTransaction()||!$db->beginTransaction())throw SifException::unavailable('UC023 dispatch journal unavailable');
        $commitAttempted=false;
        try{
            $guard->beforeIssue($db,['uuid_operation'=>$command['uuid_operation'],
                'inscription_id'=>$scope['member_ids'][0],'idpag'=>$scope['idpag'],'contract_total'=>$scope['net']],[
                'reference'=>$collection['reference'],'amount'=>$collection['amount'],
                'bank'=>$collection['bank'],'movement_date'=>$collection['date']],true);
            // Same FLOW lock serializes all proposed commands for this
            // enrollment; a different UUID must not bypass an unresolved one.
            $prior=self::rows($db,"SELECT UUID_EVENT FROM sif_audit_event
                WHERE RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND ACTION='DISPATCH' AND RESULT='REQUESTED'
                AND (RESOURCE_ID=? OR JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_operation'))=?
                  OR JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.inscription_id'))=?) LIMIT 2 FOR UPDATE",
                [$id,$command['uuid_operation'],(string)$scope['member_ids'][0]]);
            if($prior!==[])throw SifException::conflict('UC023 original dispatch already exists; reconcile instead');
            // SIF audit actor role must be selected from a signed allowed role.
            $role=self::executionRole($actor);
            if($producer?->needsInsert()===true){
                $staged=(new CoursePaymentCommercialStager(new UuidGenerator()))->stageManualFirst($db,$producer,$actor['actor_id']);
                if(($staged['uuid_operation']??null)!==$command['uuid_operation']||($staged['operation_created']??null)!==true)
                    throw SifException::conflict('UC023 original commercial snapshot not staged');
            }
            (new SifAuditEventRepository())->append($db,[
                'request_id'=>$id,'correlation_id'=>$id,'action'=>'DISPATCH','result'=>'REQUESTED',
                'resource_type'=>'UC023_WORKSPACE_COMMAND','resource_id'=>$id,
                'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN',
                'actor_id'=>$actor['actor_id'],'actor_role'=>$role,'reason_code'=>'UC023_WORKSPACE_DISPATCH',
                'after_hash'=>$command['fingerprint'],'changeset'=>[
                    'uuid_operation'=>$command['uuid_operation'],'inscription_id'=>$scope['member_ids'][0],
                    'idpag'=>$scope['idpag'],'amount'=>$collection['amount'],
                    'receipt_reference_hash'=>hash('sha256',$collection['reference']),
                    'fiscal_fingerprint'=>$command['fiscal_fingerprint'],
                    'commercial_snapshot_sha256'=>$producer?->digest(),
                    'historical_base_sha256'=>$producer?->historicalAddendum()['base_sha256']??null,
                    'historical_addendum'=>$producer?->historicalAddendum(),'pending_tpv_transfer_set'=>$producer?->pendingSet()??[],'delivery'=>$command['delivery']
                ]
            ]);
            $guard->beforeCommit($db);
            $commitAttempted=true;
            if(!$db->commit())throw SifException::unavailable('UC023 dispatch journal ACK uncertain');
        }catch(\Throwable $e){
            try{if($db->inTransaction())$db->rollBack();}catch(\Throwable){
                throw SifException::unavailable('UC023 dispatch journal outcome uncertain');
            }
            if($commitAttempted)throw SifException::unavailable('UC023 dispatch journal outcome uncertain');
            throw $e;
        }
    }

    /** No bank/fiscal write or SMTP, also usable when write flags are OFF.
     * The original command must match actor, approval, review and payment
     * evidence audit; do not infer success from an invoice pointer alone. */
    public function status(PDO $db,array $config,array $actor,string $id):array
    {
        self::authorize($db,$config,$actor,false);
        if(!self::uuid4($id))throw SifException::validation('Invalid UC023 original command');
        $base=['ok'=>true,'command_id'=>$id,'status'=>'UC023_OUTCOME_UNCERTAIN','can_repeat'=>false];
        $dispatch=self::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND RESOURCE_ID=? AND REQUEST_ID=?
                AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND REASON_CODE='UC023_WORKSPACE_DISPATCH'
                AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET'
                AND BINARY ACTOR_ID=BINARY ? LIMIT 2",[$id,$id,$actor['actor_id']]);
        if(count($dispatch)!==1)return $base;
        $intent=json_decode($dispatch[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($intent)||!self::uuid($intent['uuid_operation']??null)
            ||!is_string($dispatch[0]['AFTER_HASH']??null)||!preg_match('/^[a-f0-9]{64}$/D',$dispatch[0]['AFTER_HASH'])
            ||!is_int($intent['inscription_id']??null)||!is_int($intent['idpag']??null))return $base;
        $base['preparation']='DISPATCH_RECORDED';
        // Recovery validates the immutable commercial source independently
        // of current WEB or writer flags. Old journals have no source digest.
        if(($intent['commercial_snapshot_sha256']??null)!==null){
            $base['preparation']='DISPATCH_RECORDED';
            $op=(new CommercialOperationRepository())->findByUuid($db,$intent['uuid_operation']);
            if(!is_array($op)||!is_string($intent['commercial_snapshot_sha256']))return $base;
            try{
                if(($intent['historical_base_sha256']??null)!==null)$op=Uc023ManualCommercialSnapshotProducer::restoreHistorical($op,$intent);
                if(!hash_equals($intent['commercial_snapshot_sha256'],
                    Uc023ManualCommercialSnapshotProducer::immutableDigest($op)))return $base;
            }catch(SifException|\JsonException){return $base;}
        }
        $approvals=self::rows($db,'SELECT UUID_OPERATION,ID_INSC,IDPAG,RECEIPT_AMOUNT,SNAPSHOT_HASH,
            SNAPSHOT_JSON,STATUS,ACTOR_ID FROM uc023_fiscal_approval WHERE REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ? LIMIT 2',[$id,$actor['actor_id']]);
        if(count($approvals)!==1)return $base;
        $a=$approvals[0];$snapshot=json_decode($a['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($snapshot)||!hash_equals($a['SNAPSHOT_HASH'],Uc023FrozenFiscalApprovalRepository::digest($snapshot))
            ||($snapshot['uuid_operation']??null)!==$a['UUID_OPERATION']||($snapshot['created_by']??null)!==$actor['actor_id']
            ||(string)($snapshot['idpag']??'')!==(string)$a['IDPAG']||(string)($snapshot['inscription_id']??'')!==(string)$a['ID_INSC']
            ||($snapshot['receipt_amount']??null)!==$a['RECEIPT_AMOUNT']||$a['STATUS']!=='APPROVED'
            ||$intent['uuid_operation']!==$a['UUID_OPERATION']||(string)$intent['inscription_id']!==(string)$a['ID_INSC']
            ||(string)$intent['idpag']!==(string)$a['IDPAG']||($intent['amount']??null)!==$a['RECEIPT_AMOUNT']
            ||($intent['fiscal_fingerprint']??null)!==$a['SNAPSHOT_HASH'])return $base;
        $approvalAudit=self::rows($db,"SELECT AFTER_HASH FROM sif_audit_event
            WHERE REQUEST_ID=? AND RESOURCE_TYPE='UC023_FISCAL_APPROVAL' AND RESOURCE_ID=?
                AND ACTION='CONFIRM_UC023_FISCAL_RECEIVER' AND RESULT='SUCCEEDED'
                AND REASON_CODE='UC023_FISCAL_RECIPIENT_CONFIRMED' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
                AND SOURCE_CHANNEL='INTRANET' AND BINARY ACTOR_ID=BINARY ? LIMIT 2",[$id,$a['UUID_OPERATION'],$actor['actor_id']]);
        if(count($approvalAudit)!==1||($approvalAudit[0]['AFTER_HASH']??null)!==$a['SNAPSHOT_HASH'])return $base;
        $base['preparation']='FISCAL_APPROVAL_RECORDED';
        $reviews=self::rows($db,'SELECT UUID_REVIEW,UUID_OPERATION,ID_INSC,IDPAG,AMOUNT,BANK_REFERENCE,
            FACTS_SHA256,FACTS_JSON,REVIEW_KIND FROM manual_bank_human_review WHERE COMMAND_ID=? AND BINARY ACTOR_ID=BINARY ? LIMIT 2',[$id,$actor['actor_id']]);
        if(count($reviews)!==1)return $base;
        $r=$reviews[0];$facts=json_decode($r['FACTS_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($facts)||!hash_equals($r['FACTS_SHA256'],ManualHumanBankReceiptReviewPolicy::digestFacts($facts))
            ||$r['UUID_OPERATION']!==$a['UUID_OPERATION']||(string)$r['ID_INSC']!==(string)$a['ID_INSC']
            ||(string)$r['IDPAG']!==(string)$a['IDPAG']||$r['AMOUNT']!==$a['RECEIPT_AMOUNT']
            ||($facts['command_id']??null)!==$id||($facts['actor_id']??null)!==$actor['actor_id']
            ||$r['REVIEW_KIND']!=='OPERATOR_BANK_VIEWED'
            ||($intent['receipt_reference_hash']??null)!==hash('sha256',$r['BANK_REFERENCE']))return $base;
        $reviewAudit=self::rows($db,"SELECT AFTER_HASH FROM sif_audit_event
            WHERE REQUEST_ID=? AND RESOURCE_TYPE='MANUAL_BANK_REVIEW' AND RESOURCE_ID=?
                AND ACTION='VERIFY_MANUAL_BANK_RECEIPT' AND RESULT='SUCCEEDED'
                AND REASON_CODE='UC023_OPERATOR_BANK_REVIEW' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
                AND SOURCE_CHANNEL='INTRANET' AND BINARY ACTOR_ID=BINARY ? LIMIT 2",[$id,$r['UUID_REVIEW'],$actor['actor_id']]);
        if(count($reviewAudit)!==1||($reviewAudit[0]['AFTER_HASH']??null)!==$r['FACTS_SHA256'])return $base;
        $base['preparation']='BANK_REVIEW_RECORDED';
        $events=self::rows($db,"SELECT RESOURCE_ID,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='PAYMENT'
            AND ACTION='CREATE' AND RESULT='SUCCEEDED' AND REASON_CODE=?
            AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' AND BINARY ACTOR_ID=BINARY ?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.evidence_id'))=? LIMIT 2",
            [($intent['kind']??null)==='LATER'?'UC023_LATER_MANUAL_F1':'UC023_FIRST_MANUAL_F1',$actor['actor_id'],$r['UUID_REVIEW']]);
        if(count($events)!==1)return $base;
        $e=$events[0];$evidence=json_decode($e['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($evidence)||($evidence['evidence_sha256']??null)!==$r['FACTS_SHA256']
            ||($evidence['evidence_provenance']??null)!=='HUMAN_BANK_REVIEW_CONFIRMED'
            ||($evidence['bank_provider_signed']??null)!==false||($evidence['uuid_operation']??null)!==$a['UUID_OPERATION']
            ||(string)($evidence['inscription_id']??'')!==(string)$a['ID_INSC']
            ||($evidence['receipt_reference_hash']??null)!==hash('sha256',$r['BANK_REFERENCE'])
            ||($evidence['amount']??null)!==$a['RECEIPT_AMOUNT']||($evidence['uuid_payment']??null)!==$e['RESOURCE_ID']
            ||!self::uuid($evidence['uuid_factura']??null)||!self::uuid($e['RESOURCE_ID']))return $base;
        $f=$evidence['uuid_factura'];$p=$e['RESOURCE_ID'];$amount=$a['RECEIPT_AMOUNT'];
        $graph=self::rows($db,"SELECT f.NUM_VISIBLE,f.TOTAL,f.BILLING_NIF_CIF,f.TIPUS_FACTURA,f.ESTAT_FACTURA,f.ESTAT_COBRAMENT,
            p.IMPORT,p.ESTAT,p.TIPUS_MOVIMENT,p.METODE,p.IDPAG,p.REFERENCIA_BANCARIA,
            al.IMPORT_ASSIGNAT,al.TIPUS_ASSIGNACIO,m.IMPORT AS FUND_AMOUNT,m.MOVEMENT_TYPE,m.ID_INSC_DESTI,
            c.COVERED_AMOUNT,c.UUID_OPERATION
            FROM factura f JOIN payment_allocation al ON al.UUID_FACTURA=f.UUID_FACTURA
            JOIN payment_transaction p ON p.UUID_PAYMENT=al.UUID_PAYMENT
            JOIN enrollment_fund_movement m ON m.UUID_PAYMENT=p.UUID_PAYMENT AND m.UUID_FACTURA=f.UUID_FACTURA
            JOIN commercial_course_invoice_coverage c ON c.UUID_FACTURA=f.UUID_FACTURA
            JOIN commercial_operation o ON o.UUID_OPERATION=c.UUID_OPERATION AND o.UUID_FACTURA=f.UUID_FACTURA
            JOIN payment_external_receipt_claim b ON b.UUID_PAYMENT=p.UUID_PAYMENT AND b.RECEIPT_TYPE='BANK_REFERENCE'
                AND b.RECEIPT_VALUE=p.REFERENCIA_BANCARIA
            WHERE f.UUID_FACTURA=? AND p.UUID_PAYMENT=?
                AND (SELECT COUNT(*) FROM payment_allocation WHERE UUID_PAYMENT=p.UUID_PAYMENT)=1
                AND (SELECT COUNT(*) FROM enrollment_fund_movement WHERE UUID_PAYMENT=p.UUID_PAYMENT AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION')=1
                AND EXISTS (SELECT 1 FROM factura_registres WHERE UUID_FACTURA=f.UUID_FACTURA AND TIPUS_REGISTRE='ALTA')
                AND EXISTS (SELECT 1 FROM fact_rels WHERE UUID_FACTURA=f.UUID_FACTURA AND SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND RELATION_TYPE='ORIGIN')
            LIMIT 2",[$f,$p,$a['ID_INSC']]);
        $g=$graph[0]??[];
        if(count($graph)!==1||($g['TIPUS_FACTURA']??null)!=='F1'||($g['ESTAT_FACTURA']??null)!=='ISSUED'
            ||($g['ESTAT']??null)!=='CONFIRMED'||($g['TIPUS_MOVIMENT']??null)!=='CHARGE'||($g['METODE']??null)!=='TRANSFERENCIA'
            ||($g['REFERENCIA_BANCARIA']??null)!==$r['BANK_REFERENCE']||($g['TIPUS_ASSIGNACIO']??null)!=='INSTALLMENT_PAYMENT'
            ||($g['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'||(string)$g['ID_INSC_DESTI']!==(string)$a['ID_INSC']
            ||(string)$g['IDPAG']!==(string)$a['IDPAG']||$g['UUID_OPERATION']!==$a['UUID_OPERATION']
            ||$g['BILLING_NIF_CIF']!==($snapshot['billing']['nif']??null)||!is_string($g['NUM_VISIBLE'])||$g['NUM_VISIBLE']==='')return $base;
        foreach(['TOTAL','IMPORT','IMPORT_ASSIGNAT','FUND_AMOUNT','COVERED_AMOUNT'] as $field)
            if(ManualLinkedSettlementPolicy::cents($g[$field])!==ManualLinkedSettlementPolicy::cents($amount))return $base;
        return array_replace($base,['status'=>'UC023_COMMITTED','uuid_factura'=>$f,'uuid_payment'=>$p,
            'num_visible'=>$g['NUM_VISIBLE'],'amount'=>$amount,'payment_status'=>$g['ESTAT_COBRAMENT'],
            'web_projection_status'=>'PENDING_OR_REVIEW','notification_status'=>'PENDING_OR_REVIEW',
            'postcommit_recovery_available'=>self::postcommitRecoveryEnabled()],
            ManualLinkedInvoiceResultReadModel::read($db,$f,$p,'MANUAL_INSTALLMENT_RECEIPT'));
    }

    /** Recover ONLY postcommit stages of a verified original command. The
     * independent cutover gate never relaxes the hard-503 fiscal endpoint. */
    private static function postcommitRecoveryEnabled():bool
    {
        return (self::TERMINAL_RELEASED||ManualLinkedRuntime::writeEnabled('RECOVERY'))&&getenv('SIF_UC023_WORKSPACE_POSTCOMMIT_RECOVERY_ENABLED')==='1';
    }

    public function recoverPostcommit(PDO $db,array $config,array $actor,string $id):array
    {
        self::authorize($db,$config,$actor,false);
        if(!self::postcommitRecoveryEnabled()||$db->inTransaction())
            throw SifException::unavailable('UC023 supervised postcommit recovery disabled');
        $verified=$this->status($db,$config,$actor,$id);
        if(($verified['status']??null)!=='UC023_COMMITTED'||($verified['can_repeat']??null)!==false)
            throw SifException::conflict('UC023 original fiscal/payment commit is not verified');
        $dispatch=self::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND RESOURCE_ID=? AND REQUEST_ID=?
                AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND REASON_CODE='UC023_WORKSPACE_DISPATCH'
                AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET'
                AND BINARY ACTOR_ID=BINARY ? LIMIT 2",[$id,$id,$actor['actor_id']]);
        $intent=count($dispatch)===1?json_decode($dispatch[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR):null;
        $anchor=$intent['inscription_id']??null;
        if(!is_int($anchor)||$anchor<1)throw SifException::conflict('UC023 original enrollment cannot be recovered');
        $ack=(new Uc023FirstManualSettlementDispatcher())->continueCommittedReceipt(
            $db,$config,$verified['uuid_payment'],$verified['uuid_factura'],$anchor);
        $result=$this->status($db,$config,$actor,$id);
        if(($result['status']??null)==='UC023_COMMITTED'&&$result['uuid_payment']===$verified['uuid_payment']
            &&$result['uuid_factura']===$verified['uuid_factura']){
            foreach(['web_projection_status','web_summary_status','notification_status','notification_queued'] as $field)
                $result[$field]=$ack[$field]??null;
            $result['postcommit_recovery_attempted']=true;
        }
        // Never repeat settlement, even if postcommit ACK becomes uncertain.
        return $result;
    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        self::authorize($db,$config,$actor,false);
        $rows=self::rows($db,"SELECT RESOURCE_ID AS REQUEST_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND ACTION='DISPATCH' AND RESULT='REQUESTED'
            AND REASON_CODE='UC023_WORKSPACE_DISPATCH' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
            AND BINARY ACTOR_ID=BINARY ? ORDER BY ID DESC LIMIT 20",[$actor['actor_id']]);
        $commands=[];
        foreach($rows as $row)if(self::uuid4($row['REQUEST_ID']??null))
            $commands[]=$this->status($db,$config,$actor,$row['REQUEST_ID']);
        return $commands;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($args))throw SifException::unavailable('UC023 command evidence unavailable');
        try{return $s->fetchAll(PDO::FETCH_ASSOC);}finally{$s->closeCursor();}
    }
    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
    private static function uuid4(mixed $v):bool
    {return self::uuid($v)&&$v[14]==='4'&&str_contains('89ab',$v[19]);}
}
