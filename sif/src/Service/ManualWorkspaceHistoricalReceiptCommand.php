<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository as LotScopes;

/** Recover an original CHARGE's missing INVOICE_PAYMENT rows using existing
 * immutable fiscal pointers or a unique verified pending fiscal line.
 * This is not a new receipt, new fiscal issue, or free-credit allocation. */
final class ManualWorkspaceHistoricalReceiptCommand
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;
    public const RESOURCE='MANUAL_HISTORICAL_RECEIPT_ALLOCATION';
    public const SCOPE_RESOURCE='MANUAL_HISTORICAL_CONSUMPTION_SCOPE';

    public static function enabled(array $config):bool
    {
        return ((self::TERMINAL_RELEASED&&($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::writeEnabled('HISTORICAL_RECEIPT',$config))
            &&(ManualLinkedRuntime::writeEnabled('HISTORICAL_RECEIPT',$config)||getenv('SIF_MANUAL_LINKED_COLLECTION_DEV_ENABLED')==='1')
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }
    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
    private static function authorize(PDO $db,array $config,array $actor):void
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed)))throw SifException::forbidden('Historical receipt reconciliation role required');
    }
    private static function rows(PDO $db,string $sql,array $args,int $limit=500):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Historical receipt evidence unavailable');
        $r=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($r)||count($r)>$limit)throw SifException::conflict('Historical receipt scope exceeds limit');
        return $r;
    }

    /** Existing allocation rows remain immutable; only positive deltas are appended. */
    public static function plan(string $amount,array $allocated,array $lots,bool $allowExtension=false,bool $allowComplete=false):array
    {
        $total=ManualLinkedSettlementPolicy::cents($amount);
        $before=[];$fund=[];$seen=[];$types=[];
        foreach($allocated as $a){
            $f=$a['UUID_FACTURA']??null;$n=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']??null);
            if(!self::uuid($f)||($types[$f]??$a['TIPUS_ASSIGNACIO']??null)!==($a['TIPUS_ASSIGNACIO']??null)||$n<=0||!in_array($a['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true))
                throw SifException::conflict('Historical existing allocation is ambiguous');
            $before[$f]=($before[$f]??0)+$n;$types[$f]=$a['TIPUS_ASSIGNACIO'];
        }
        foreach($lots as $lot){
            $f=$lot['UUID_FACTURA']??null;$line=(int)($lot['ID_FACTURA_LINIA']??0);$id=(int)($lot['ID_INSC_DESTI']??0);
            $n=ManualLinkedSettlementPolicy::cents($lot['IMPORT']??null);
            $key=$f.'|'.$line.'|'.$id.'|'.($lot['UUID_MOVEMENT']??'');
            if(!self::uuid($f)||$line<=0||$id<=0||$n<=0||isset($seen[$key])
                ||($lot['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'||($lot['ID_INSC_ORIGEN']??null)!==null
                ||($lot['UUID_CREDIT']??null)!==null||($lot['REVERSES_UUID_MOVEMENT']??null)!==null
                ||($lot['CURRENCY']??null)!=='EUR')
                throw SifException::conflict('Historical lot does not prove a direct fiscal assignment');
            $seen[$key]=true;$fund[$f]=($fund[$f]??0)+$n;
        }
        if($total<=0||array_sum($fund)!==$total||array_sum($before)>$total||(!$allowComplete&&array_sum($before)===$total))
            throw SifException::conflict('Historical charge must be fully attributed and not yet fully assigned');
        foreach($before as $f=>$n)if(($fund[$f]??0)<$n||(!$allowExtension&&($fund[$f]??0)!==$n))
            throw SifException::conflict('Historical allocation differs from original lot; amendment required');
        ksort($before,SORT_STRING);ksort($fund,SORT_STRING);
        $pack=static function(array $map)use($types):array{
            $result=[];foreach($map as $f=>$n)$result[]=['uuid_factura'=>$f,'amount_cents'=>$n,'allocation_type'=>$types[$f]??'INVOICE_PAYMENT'];return $result;
        };
        $delta=[];foreach($fund as $f=>$n)if($n>($before[$f]??0))$delta[$f]=$n-($before[$f]??0);
        return ['before'=>$pack($before),'after'=>$pack($fund),'append'=>$pack($delta)];
    }

    /** A sibling receipt participates only as evidence. Its existing
     * allocations must equal its original immutable fiscal lots exactly. */
    public static function fullyAssignedSibling(string $amount,array $allocated,array $lots):array
    {
        $complete=self::plan($amount,[],$lots)['after'];
        if(self::allocations($allocated)!==$complete)
            throw SifException::conflict('Sibling historical receipt is not fully reconciled');
        return ['before'=>$complete,'after'=>$complete,'append'=>[]];
    }

    /** Missing assignments in another receipt do not defeat a complete,
     * immutable target plan. They count towards the same fiscal/economic
     * caps, but are never written by the target command. */
    public static function siblingEvidence(string $amount,array $allocated,array $lots):array
    {
        $complete=self::plan($amount,[],$lots)['after'];
        if(self::allocations($allocated)===$complete)
            return ['before'=>$complete,'after'=>$complete,'append'=>[]];
        return self::plan($amount,$allocated,$lots);
    }

    private function prepare(PDO $db,PDO $web,int $anchor,string $reference,?array $lockedIds=null):array
    {
        if($web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web'))
            throw SifException::unavailable('Historical reconciliation requires DEV WEB');
        $mixed=ManualMixedHistoricalReceiptAssignment::prepare($db,$web,$anchor,$reference,$lockedIds);
        if($mixed!==null){
            $suffix=$lockedIds===null?'':' FOR UPDATE';
            if(self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION='ASSIGN_ORIGINAL' AND RESULT='SUCCEEDED' LIMIT 1".$suffix,
                [($mixed['scope_only']??false)?self::SCOPE_RESOURCE:self::RESOURCE,$mixed['uuid_payment']],1)!==[])throw SifException::conflict('Original mixed receipt already reconciled');
            if(ManualMixedHistoricalReceiptAssignment::prepare($db,$web,$anchor,$reference,$lockedIds)!==$mixed)
                throw SifException::conflict('Mixed original receipt changed during preparation');
            return $mixed;
        }
        $collection=ManualLinkedSettlementPolicy::request(['mode'=>'EXISTING','reference'=>$reference]);
        $ev=ManualHistoricalReceiptFamily::read($db,$web,$anchor,$collection,$lockedIds,false,true);
        $scope=$ev['scope'];$p=$ev['payment'];$uuid=$p['UUID_PAYMENT'];$lots=$ev['lots'];
        if($p['TIPUS_MOVIMENT']==='COMPENSATION'){
            $recovery=$ev['compensation_allocation_plan']??null;
            $comp=HistoricalCompensationFiscalAttribution::candidates($db,$ev,$recovery===null?null:$uuid);
            if(($comp===[]&&$recovery===null)||$ev['tpv_handoff']!==null)throw SifException::conflict('No missing historical compensation attribution');
            $allocated=self::allocations($ev['allocations'][$uuid]??[]);
            $total=0;foreach($allocated as $v){
                if($v['allocation_type']!=='CREDIT_COMPENSATION')throw SifException::conflict('Unexpected historical compensation allocation');
                $total+=$v['amount_cents'];
            }
            if($total!==ManualLinkedSettlementPolicy::cents($p['IMPORT']))throw SifException::conflict('Incomplete native compensation allocation');
            $plan=$recovery??['before'=>$allocated,'after'=>$allocated,'append'=>[]];
            if($recovery!==null&&($allocated!==$plan['after']||$plan['append']===[]))throw SifException::conflict('Original compensation recovery differs');
            $suffix=$lockedIds===null?'':' FOR UPDATE';
            if(self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION='ASSIGN_ORIGINAL' AND RESULT='SUCCEEDED' LIMIT 1".$suffix,
                [self::SCOPE_RESOURCE,$uuid],1)!==[])throw SifException::conflict('Historical compensation already reconciled');
            if(ManualHistoricalReceiptFamily::read($db,$web,$anchor,$collection,$lockedIds,false,true)!==$ev)
                throw SifException::conflict('Historical compensation changed during preparation');
            return ['scope'=>$scope,'uuid_payment'=>$uuid,'payment_hash'=>$p['PAYLOAD_HASH'],'amount'=>$p['IMPORT'],
                'plan'=>$plan,'bindings'=>[],'fingerprint'=>(new PayloadIdempotencyValidator())->calculateHash([$ev,$comp,$plan]),
                'web_paid'=>$ev['web_rows'],'consumption_graph_sha256'=>(new PayloadIdempotencyValidator())->calculateHash($ev['consumption_graph']),
                'tpv_handoff'=>null,'scope_only'=>true,'compensation_bindings'=>$comp]+($recovery===null?[]:['compensation_allocation_recovery'=>true]);
        }

        $bindings=ManualHistoricalReceiptFamily::assignExisting($uuid,$ev['family'],$ev['lines']);
        $lots=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::project($lots,$bindings);
        $scopes=LotScopes::pendingConsumptionScopes($db,$ev['consumption_graph'],$uuid,$scope['member_ids']);
        $allocated=$ev['allocations'][$uuid]??[];
        $scopeOnly=$scopes!==[]&&$bindings===[]
            &&array_sum(array_map(static fn($v)=>ManualLinkedSettlementPolicy::cents($v['IMPORT_ASSIGNAT']),$allocated))
                ===ManualLinkedSettlementPolicy::cents($p['IMPORT']);
        $plan=$scopeOnly?self::plan($p['IMPORT'],$allocated,$lots,false,true):self::plan($p['IMPORT'],$allocated,$lots,true);
        if($scopeOnly&&$ev['tpv_handoff']!==null)throw SifException::conflict('Consumption-only reconciliation cannot acknowledge a TPV intent');
        $identities=[];foreach($plan['after'] as $a)$identities[]=$ev['invoices'][$a['uuid_factura']]['recipient'];
        foreach($identities as $identity)if(!$scopeOnly&&$identity!==$identities[0])
            throw SifException::conflict('Historical receipt crosses fiscal recipients');
        if($ev['tpv_handoff']!==null&&$identities[0]!==$ev['tpv_handoff']['recipient_identity'])
            throw SifException::conflict('Original TPV invoice recipient differs');
        $suffix=$lockedIds===null?'':' FOR UPDATE';
        if(self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION='ASSIGN_ORIGINAL' AND RESULT='SUCCEEDED' LIMIT 1".$suffix,
            [$scopeOnly?self::SCOPE_RESOURCE:self::RESOURCE,$uuid],1)!==[])throw SifException::conflict('Historical receipt already reconciled');
        if(ManualHistoricalReceiptFamily::read($db,$web,$anchor,$collection,$lockedIds,false,true)!==$ev)
            throw SifException::conflict('Historical receipt changed during preparation');
        $hashInput=[$ev,$bindings,$plan];if($scopes!==[])$hashInput[]=$scopes;
        $fingerprint=(new PayloadIdempotencyValidator())->calculateHash($hashInput);
        return ['scope'=>$scope,'uuid_payment'=>$uuid,'payment_hash'=>$p['PAYLOAD_HASH'],'amount'=>$p['IMPORT'],
            'plan'=>$plan,'bindings'=>$bindings,'fingerprint'=>$fingerprint,'web_paid'=>$ev['web_rows'],'consumption_graph_sha256'=>$ev['consumption_graph']===null?null:(new PayloadIdempotencyValidator())->calculateHash($ev['consumption_graph']),'tpv_handoff'=>$ev['tpv_handoff']]
            +($scopes===[]?[]:['consumption_scopes'=>$scopes,'scope_only'=>$scopeOnly]);
    }

    public function preview(PDO $db,PDO $web,array $config,array $actor,int $anchor,string $reference):array
    {
        self::authorize($db,$config,$actor);
        if($web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web'))throw SifException::unavailable('Historical reconciliation requires DEV WEB');
        // A split/row enlargement requires a new fiscal-slice ownership model.
        // Expose an exact proposal, not a fictional writable assignment.
        if(ManualMixedHistoricalReceiptAssignment::candidate($db,$anchor,$reference)===null){
        $ev=ManualHistoricalReceiptFamily::read($db,$web,$anchor,['mode'=>'EXISTING','reference'=>$reference],null,false,true);
        $uuid=$ev['payment']['UUID_PAYMENT'];
        if($ev['payment']['TIPUS_MOVIMENT']!=='COMPENSATION'){
        $route=ManualHistoricalReceiptFamily::route($uuid,$ev['family'],$ev['lines']);
        $sliceReady=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::installed($db);
        if(($route['requires_split']&&!$sliceReady)||$route['uncovered']!==[]){
            if(ManualHistoricalReceiptFamily::read($db,$web,$anchor,['mode'=>'EXISTING','reference'=>$reference],null,false,true)!==$ev)
                throw SifException::conflict('Original historical proposal changed');
            $uncovered=0;foreach($route['uncovered'] as $lot)$uncovered+=ManualLinkedSettlementPolicy::cents($lot['amount']);
            $reason=$route['requires_split']&&!$sliceReady?'FISCAL_SLICE_REQUIRED':
                ($route['prior_complete']?'UNCOVERED_FISCAL_AMOUNT':'PRIOR_FISCAL_PENDING');
            return ['ok'=>true,'status'=>'HISTORICAL_RECEIPT_ROUTING_REVIEW','scope'=>$ev['scope'],'amount'=>$ev['payment']['IMPORT'],
                'reason'=>$reason,'existing_amount'=>ManualLinkedSettlementPolicy::money(array_sum($route['prior_delta'])),
                'uncovered_amount'=>ManualLinkedSettlementPolicy::money($uncovered),
                'creates_payment'=>false,'creates_invoice'=>false,'execution_available'=>false];
        }
        }
        }
        $p=$this->prepare($db,$web,$anchor,$reference);
        $preview=['ok'=>true,'status'=>'HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','scope'=>$p['scope'],'uuid_payment'=>$p['uuid_payment'],
            'amount'=>$p['amount'],'allocations'=>$p['plan']['append'],'fingerprint'=>$p['fingerprint'],
            'creates_payment'=>false,'creates_invoice'=>false,'tpv_handoff'=>$p['tpv_handoff']!==null,'execution_available'=>self::enabled($config)&&($p['tpv_handoff']===null||ManualHistoricalTpvHandoff::enabled($config))&&($p['bindings']===[]||\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::source($db)==='enrollment_fund_movement_fiscal')];
        if(!empty($p['consumption_scopes'])){
            $preview['consumption_scope_count']=count($p['consumption_scopes']);
            if(!LotScopes::consumptionScopeInstalled($db)||getenv('SIF_ENV')!=='development')$preview['execution_available']=false;
        }
        if(!empty($p['compensation_allocation_recovery'])){
            $preview['compensation_allocation_recovery']=true;
            if(getenv('SIF_ENV')!=='development')$preview['execution_available']=false;
        }
        if(!empty($p['compensation_bindings'])){
            $preview['compensation_binding_count']=count($p['compensation_bindings']);
            $preview['compensation_attributions']=array_map(static fn($b)=>['id_insc'=>$b['id_insc'],
                'uuid_factura'=>$b['uuid_factura'],'invoice_line_id'=>$b['invoice_line_id'],
                'amount'=>ManualLinkedSettlementPolicy::money($b['amount_cents'])],$p['compensation_bindings']);
            if(!HistoricalCompensationFiscalAttribution::installed($db)||getenv('SIF_ENV')!=='development')$preview['execution_available']=false;
        }
        if($p['scope']['kind']==='MIXED_ORDINARY'){
            $preview['mixed_receipt']=['full_allocations'=>$p['plan']['after'],'binding_count'=>count($p['bindings'])];
            $movements=array_column($p['bindings'],'uuid_movement');
            if(count(array_unique($movements))!==count($movements)&&!\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::installed($db))
                $preview['execution_available']=false;
        }
        if($preview['execution_available']){
            $id=(new UuidGenerator())->generate();$preview['command_id']=$id;
            $preview['candidate']=['action'=>'CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT','command_id'=>$id,'anchor'=>$anchor,
                'reference'=>$reference,'fingerprint'=>$p['fingerprint']];
        }
        return $preview;
    }

    public function execute(PDO $db,PDO $web,array $config,array $actor,array $command):array
    {
        if(!self::enabled($config))throw SifException::unavailable('Historical assignment terminal not released');
        self::authorize($db,$config,$actor);
        if(array_keys($command)!==['action','command_id','anchor','reference','fingerprint','confirmed']
            ||$command['action']!=='CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT'||!self::uuid($command['command_id'])
            ||!is_int($command['anchor'])||!is_string($command['reference'])||!is_string($command['fingerprint'])||$command['confirmed']!==true)
            throw SifException::validation('Invalid original historical assignment command');
        $id=$command['command_id'];$p=$this->prepare($db,$web,$command['anchor'],$command['reference']);
        if(!hash_equals($p['fingerprint'],$command['fingerprint']))throw SifException::conflict('Historical receipt preview changed');
        if(!empty($p['consumption_scopes'])&&(!LotScopes::consumptionScopeInstalled($db)||getenv('SIF_ENV')!=='development'))
            throw SifException::unavailable('Historical consumption reconciliation migration required in DEV');
        if(!empty($p['compensation_bindings'])&&(!HistoricalCompensationFiscalAttribution::installed($db)||getenv('SIF_ENV')!=='development'))
            throw SifException::unavailable('Historical compensation reconciliation migration required in DEV');
        if(!empty($p['compensation_allocation_recovery'])&&getenv('SIF_ENV')!=='development')throw SifException::unavailable('Historical compensation recovery requires DEV');
        $resource=($p['scope_only']??false)?self::SCOPE_RESOURCE:self::RESOURCE;
        if($p['tpv_handoff']!==null&&!ManualHistoricalTpvHandoff::enabled($config))throw SifException::unavailable('Manual historical TPV handoff disabled');
        $perform=function(?callable $checkpoint=null)use($db,$web,$config,$actor,$id,$p,$command,$resource):void{
            $runner=new TransactionRunner($db);
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw SifException::unavailable('Historical receipt isolation unavailable');
            $runner->run(function(PDO $tx)use($web,$actor,$id,$p,$command,$checkpoint,$resource):void{
                $ids=$p['scope']['member_ids'];SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
                if($this->prepare($tx,$web,$command['anchor'],$command['reference'],$ids)!==$p)
                    throw SifException::conflict('Original historical dispatch changed');
                $old=self::rows($tx,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
                    AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND (RESOURCE_ID=? OR REQUEST_ID=?) LIMIT 2 FOR UPDATE",
                    [$resource,$p['uuid_payment'],$id],1);
                if($old!==[])throw SifException::conflict('Original historical command exists; recover by status');
                (new SifAuditEventRepository())->append($tx,['request_id'=>$id,'correlation_id'=>$id,'action'=>'DISPATCH',
                    'result'=>'REQUESTED','resource_type'=>$resource,'resource_id'=>$p['uuid_payment'],'source_environment'=>ManualLinkedRuntime::auditEnvironment(),
                    'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'reason_code'=>'HISTORICAL_FISCAL_ASSIGNMENT',
                    'after_hash'=>$p['fingerprint'],'changeset'=>['payment_hash'=>$p['payment_hash'],'scope'=>$p['scope'],'plan'=>$p['plan'],'bindings'=>$p['bindings'],'consumption_graph_sha256'=>$p['consumption_graph_sha256'],'tpv_handoff'=>$p['tpv_handoff']]+(empty($p['consumption_scopes'])?[]:['consumption_scopes'=>$p['consumption_scopes'],'scope_only'=>$p['scope_only']])+(empty($p['compensation_bindings'])?[]:['compensation_bindings'=>$p['compensation_bindings'],'scope_only'=>true])+(empty($p['compensation_allocation_recovery'])?[]:['compensation_allocation_recovery'=>true,'scope_only'=>true])]);
                if($checkpoint!==null)$checkpoint();
            });
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw SifException::unavailable('Historical terminal isolation unavailable');
            $runner->run(function(PDO $tx)use($web,$config,$actor,$id,$p,$command,$checkpoint,$resource):void{
                $ids=$p['scope']['member_ids'];SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$ids);
                foreach($ids as $member)TransitionalProjectionIngress::assertNoForeignOwner($tx,$member);
                $dispatch=self::rows($tx,"SELECT AFTER_HASH FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
                    AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ? AND ACTION='DISPATCH' AND RESULT='REQUESTED'
                    AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2 FOR UPDATE",
                    [$resource,$p['uuid_payment'],$id,$actor['actor_id']],1);
                if(count($dispatch)!==1||$dispatch[0]['AFTER_HASH']!==$p['fingerprint'])
                    throw SifException::conflict('Historical original dispatch unavailable');
                $fresh=$this->prepare($tx,$web,$command['anchor'],$command['reference'],$ids);
                if($fresh!==$p)throw SifException::conflict('Historical receipt changed under FLOW');
                $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
                if($p['bindings']!==[])(new \Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository())->appendExisting($tx,$config,$id,$p['uuid_payment'],$p['bindings']);
                if(!empty($p['compensation_allocation_recovery'])){
                    $repo->appendHistoricalCompensationAllocations($tx,$config,$p['uuid_payment'],$p['payment_hash'],$p['plan']);
                    // Re-observe the native persisted graph, not the forecast.
                    $verified=ManualHistoricalReceiptFamily::read($tx,$web,$command['anchor'],['mode'=>'EXISTING','reference'=>$command['reference']],$ids,false,true);
                    if(isset($verified['compensation_allocation_plan'])||$verified['scope']!==$p['scope']
                        ||$verified['web_rows']!==$p['web_paid']||$verified['payment']['PAYLOAD_HASH']!==$p['payment_hash']
                        ||self::allocations($verified['allocations'][$p['uuid_payment']]??[])!==$p['plan']['after'])
                        throw SifException::conflict('Persisted historical compensation proof changed');
                }
                elseif($p['plan']['append']!==[])$repo->appendHistoricalFiscalAllocations($tx,$config,$p['uuid_payment'],$p['payment_hash'],$p['plan']);
                elseif((!($p['scope_only']??false))&&($p['scope']['kind']!=='MIXED_ORDINARY'||$p['bindings']===[]))throw SifException::conflict('Original assignment has no fiscal delta');
                if(!empty($p['compensation_bindings'])){
                    $ev=ManualHistoricalReceiptFamily::read($tx,$web,$command['anchor'],['mode'=>'EXISTING','reference'=>$command['reference']],$ids,false,true);
                    HistoricalCompensationFiscalAttribution::append($tx,$id,$ev,$p['compensation_bindings']);
                }elseif(empty($p['compensation_allocation_recovery'])) (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$p['uuid_payment']);
                LotScopes::appendConsumptionScopes($tx,$id,$p['consumption_scopes']??[]);
                if($p['tpv_handoff']!==null){
                    $freshWeb=ManualHistoricalFiscalEvidence::rows($web,"SELECT ID,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA FROM inscripcions WHERE IDPAG=?".($p['scope']['kind']==='CURS'?" AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN ('C','X') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),'') NOT IN ('','0'))":'')." ORDER BY ID LIMIT 501",[$p['scope']['idpag']]);
                    if($freshWeb!==$p['web_paid'])throw SifException::conflict('Original TPV WEB attribution changed');
                    ManualHistoricalTpvHandoff::complete($tx,$config,$p['tpv_handoff'],$p['plan']['after'],null,null,$id,$actor);
                }
                (new SifAuditEventRepository())->append($tx,['request_id'=>$id,'correlation_id'=>$id,'action'=>'ASSIGN_ORIGINAL',
                    'result'=>'SUCCEEDED','resource_type'=>$resource,'resource_id'=>$p['uuid_payment'],'source_environment'=>ManualLinkedRuntime::auditEnvironment(),
                    'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'reason_code'=>'HISTORICAL_FISCAL_ASSIGNMENT',
                    'after_hash'=>$p['fingerprint'],'changeset'=>['payment_hash'=>$p['payment_hash'],'scope'=>$p['scope'],'plan'=>$p['plan'],'bindings'=>$p['bindings'],'consumption_graph_sha256'=>$p['consumption_graph_sha256'],'tpv_handoff'=>$p['tpv_handoff']]+(empty($p['consumption_scopes'])?[]:['consumption_scopes'=>$p['consumption_scopes'],'scope_only'=>$p['scope_only']])+(empty($p['compensation_bindings'])?[]:['compensation_bindings'=>$p['compensation_bindings'],'scope_only'=>true])+(empty($p['compensation_allocation_recovery'])?[]:['compensation_allocation_recovery'=>true,'scope_only'=>true])]);
                if($checkpoint!==null)$checkpoint();
            });
        };
        if($p['scope']['kind']==='MIXED_ORDINARY'){
            CourseCancellationIngressFence::withMixedOrdinaryMembers($db,$web,$p['scope'],function(callable $checkpoint)use($perform):array{
                $perform($checkpoint);return [];
            });
        }else{
            ManualHistoricalTpvHandoff::withOrder($db,$p['tpv_handoff'],fn()=>CourseCancellationIngressFence::withIdpag($db,$web,$p['scope']['idpag'],$perform,null,$p['scope']['kind']==='CURS'?$p['scope']['member_ids'][0]:null));
        }
        return $this->status($db,$config,$actor,$id);
    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        self::authorize($db,$config,$actor);
        $rows=self::rows($db,"SELECT REQUEST_ID FROM sif_audit_event WHERE RESOURCE_TYPE IN (?,?)
            AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
            AND REASON_CODE<>'MANUAL_HISTORICAL_FISCAL'
            AND SOURCE_CHANNEL='INTRANET' AND BINARY ACTOR_ID=BINARY ? ORDER BY ID DESC LIMIT 20",
            [self::RESOURCE,self::SCOPE_RESOURCE,$actor['actor_id']],20);
        return array_map(fn($row)=>$this->status($db,$config,$actor,$row['REQUEST_ID']),$rows);
    }

    public function status(PDO $db,array $config,array $actor,string $id):array
    {
        self::authorize($db,$config,$actor);
        if(!self::uuid($id))throw SifException::validation('Historical command ID invalid');
        $unknown=['ok'=>true,'command_id'=>$id,'status'=>'HISTORICAL_RECEIPT_OUTCOME_UNCERTAIN','can_repeat'=>false];
        $events=self::rows($db,"SELECT a.RESOURCE_TYPE,a.RESOURCE_ID,a.CHANGESET_JSON FROM sif_audit_event a JOIN sif_audit_event d
            ON d.RESOURCE_TYPE=a.RESOURCE_TYPE AND d.RESOURCE_ID=a.RESOURCE_ID AND d.REQUEST_ID=a.REQUEST_ID
            AND d.AFTER_HASH=a.AFTER_HASH AND BINARY d.ACTOR_ID=BINARY a.ACTOR_ID AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED'
            AND d.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND d.SOURCE_CHANNEL='INTRANET'
            WHERE a.RESOURCE_TYPE IN (?,?) AND a.ACTION='ASSIGN_ORIGINAL' AND a.RESULT='SUCCEEDED' AND a.REQUEST_ID=? AND BINARY a.ACTOR_ID=BINARY ?
            AND a.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND a.SOURCE_CHANNEL='INTRANET' LIMIT 2",[self::RESOURCE,self::SCOPE_RESOURCE,$id,$actor['actor_id']],1);
        if(count($events)!==1)return $unknown;
        $event=$events[0];$j=json_decode($event['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $payment=self::rows($db,'SELECT UUID_PAYMENT,IMPORT,PAYLOAD_HASH,TIPUS_MOVIMENT FROM payment_transaction WHERE UUID_PAYMENT=?',[$event['RESOURCE_ID']],1)[0]??null;
        if(!$payment||$payment['PAYLOAD_HASH']!==($j['payment_hash']??null))return $unknown;
        $a=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA',[$payment['UUID_PAYMENT']]);
        foreach($j['bindings']??[] as $b){
            $link=self::rows($db,"SELECT l.UUID_FACTURA,l.ID_FACTURA_LINIA,m.UUID_PAYMENT,m.ID_INSC_DESTI,l.IMPORT,m.UUID_FACTURA AS ORIGINAL_F,m.ID_FACTURA_LINIA AS ORIGINAL_L
                FROM ".\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::bindingSource($db)." l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT
                WHERE l.COMMAND_ID=? AND l.UUID_MOVEMENT=? AND l.ID_FACTURA_LINIA=?",[$id,$b['uuid_movement'],$b['invoice_line_id']],1)[0]??null;
            if(!$link||$link['UUID_FACTURA']!==$b['uuid_factura']||(int)$link['ID_FACTURA_LINIA']!==$b['invoice_line_id']
                ||$link['UUID_PAYMENT']!==$payment['UUID_PAYMENT']||(int)$link['ID_INSC_DESTI']!==$b['id_insc']
                ||$link['IMPORT']!==$b['amount']||$link['ORIGINAL_F']!==null||$link['ORIGINAL_L']!==null)return $unknown;
        }
        if(!LotScopes::committedConsumptionScopes($db,$id,$j['consumption_scopes']??[]))return $unknown;
        if(!HistoricalCompensationFiscalAttribution::committed($db,$id,$j['compensation_bindings']??[]))return $unknown;
        if($event['RESOURCE_TYPE']===self::SCOPE_RESOURCE&&(($j['scope_only']??false)!==true||(empty($j['consumption_scopes'])&&empty($j['compensation_bindings'])&&empty($j['compensation_allocation_recovery']))))return $unknown;
        $actual=self::allocations($a);
        if(!self::sameAllocations($actual,$j['plan']['after']??null))return $unknown;
        if(!empty($j['compensation_allocation_recovery'])){
            if($payment['TIPUS_MOVIMENT']!=='COMPENSATION'||empty($j['plan']['append']))return $unknown;
            $sum=0;foreach($actual as $v){if($v['allocation_type']!=='CREDIT_COMPENSATION')return $unknown;$sum+=$v['amount_cents'];}
            if($sum!==ManualLinkedSettlementPolicy::cents($payment['IMPORT']))return $unknown;
        }
        if(isset($j['tpv_handoff'])&&!ManualHistoricalTpvHandoff::committed($db,$j['tpv_handoff'],$id,$actor,$actual))return $unknown;
        return array_replace($unknown,['status'=>'HISTORICAL_RECEIPT_COMMITTED','uuid_payment'=>$payment['UUID_PAYMENT'],
            'amount'=>$payment['IMPORT'],'allocations'=>$actual,'tpv_reconciled'=>isset($j['tpv_handoff']),'creates_invoice'=>false,'creates_payment'=>false]+(empty($j['consumption_scopes'])?[]:['consumption_scope_count'=>count($j['consumption_scopes'])])+(empty($j['compensation_bindings'])?[]:['compensation_binding_count'=>count($j['compensation_bindings'])])+(empty($j['compensation_allocation_recovery'])?[]:['compensation_allocation_recovery'=>true]));
    }

    public static function allocations(array $rows):array
    {
        $map=[];foreach($rows as $a){
            $f=$a['UUID_FACTURA'];$type=$a['TIPUS_ASSIGNACIO'];$key=$f.'|'.$type;
            if(!isset($map[$key]))$map[$key]=['uuid_factura'=>$f,'amount_cents'=>0,'allocation_type'=>$type];
            $map[$key]['amount_cents']+=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);
        }
        $out=array_values($map);
        usort($out,static fn($a,$b)=>strcmp($a['uuid_factura'],$b['uuid_factura'])?:($a['amount_cents']<=>$b['amount_cents'])?:strcmp($a['allocation_type'],$b['allocation_type']));
        return $out;
    }

    /** Only the already hash-verified SAME idempotency key may replay the
     * original stored allocation set; the new current state must match
     * exactly the append-only reconciliation journal. */
    public static function sameAllocations(array $expected,mixed $actual):bool
    {
        if(!is_array($actual)||!array_is_list($actual)||count($actual)!==count($expected))return false;
        $hash=new PayloadIdempotencyValidator();
        return hash_equals($hash->calculateHash($expected),$hash->calculateHash($actual));
    }

    public static function permitsOriginalReplay(PDO $db,array $payment,array $expected,array $actual):bool
    {
        if((getenv('SIF_ENV')!=='development'&&!ManualLinkedRuntime::active())||!$db->inTransaction()||!self::uuid($payment['UUID_PAYMENT']??null))return false;
        $j=self::rows($db,"SELECT a.CHANGESET_JSON FROM sif_audit_event a JOIN sif_audit_event d
            ON d.RESOURCE_TYPE=a.RESOURCE_TYPE AND d.RESOURCE_ID=a.RESOURCE_ID AND d.REQUEST_ID=a.REQUEST_ID
            AND d.AFTER_HASH=a.AFTER_HASH AND BINARY d.ACTOR_ID=BINARY a.ACTOR_ID AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED'
            AND d.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND d.SOURCE_CHANNEL='INTRANET'
            WHERE a.RESOURCE_TYPE=? AND a.RESOURCE_ID=? AND a.ACTION='ASSIGN_ORIGINAL' AND a.RESULT='SUCCEEDED'
            AND a.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND a.SOURCE_CHANNEL='INTRANET' LIMIT 2 FOR UPDATE",[($payment['TIPUS_MOVIMENT']??null)==='COMPENSATION'?self::SCOPE_RESOURCE:self::RESOURCE,$payment['UUID_PAYMENT']],1);
        if(count($j)!==1)return false;
        $event=json_decode($j[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($payment['TIPUS_MOVIMENT']??null)==='COMPENSATION'&&($event['compensation_allocation_recovery']??false)!==true)return false;
        $actualRows=[];foreach($actual as $a)$actualRows[]=['UUID_FACTURA'=>$a['uuid_factura'],
            'IMPORT_ASSIGNAT'=>ManualLinkedSettlementPolicy::money($a['amount_cents']),'TIPUS_ASSIGNACIO'=>$a['allocation_type']];
        $actual=self::allocations($actualRows);
        return ($event['payment_hash']??null)===$payment['PAYLOAD_HASH']
            &&self::sameAllocations($expected,$event['plan']['before']??null)&&self::sameAllocations($actual,$event['plan']['after']??null);
    }
}
