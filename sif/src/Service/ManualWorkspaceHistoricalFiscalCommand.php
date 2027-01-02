<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository as SharedCoverage;

/** First F1 for an independently registered and attributed historical receipt.
 * Fiscal graph, original-lot links, allocation, PDF job and completion are
 * atomic. A separately committed actor-bound dispatch prevents duplicate F1
 * even after a lost connection. No WEB money projection is performed. */
final class ManualWorkspaceHistoricalFiscalCommand
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;
    public const RESOURCE='MANUAL_HISTORICAL_FISCAL_COMMAND';

    public static function enabled(array $config):bool
    {
        return ((self::TERMINAL_RELEASED&&($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::writeEnabled('HISTORICAL_FISCAL',$config))
            &&(ManualLinkedRuntime::writeEnabled('HISTORICAL_FISCAL',$config)||getenv('SIF_MANUAL_HISTORICAL_FISCAL_DEV_ENABLED')==='1')
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }

    private static function authorize(PDO $db,array $config,array $actor):array
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $actor=(new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor);
        (new InternalInvoiceIssueScopeResolver((array)($config['invoice_issue']['write_roles']??[])))->resolve($actor);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed)))throw SifException::forbidden('Historical fiscal reconciliation role required');
        return $actor;
    }

    private static function operationUuid(string $payment):string
    {
        // Deterministic identity for one new historical course operation, not
        // a second payment identity. Persisted conflicts are always rejected.
        $h=hash('sha256','HISTORICAL_FISCAL_COURSE|'.$payment);
        return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);
    }

    private static function compareShares(array $lots,array $shares):void
    {
        $expected=[];foreach($lots as $lot)$expected[$lot['id_insc']]=($expected[$lot['id_insc']]??0)+ManualLinkedSettlementPolicy::cents($lot['amount']);
        $actual=[];foreach($shares as $share)$actual[$share['enrollment_id']]=ManualLinkedSettlementPolicy::cents($share['net']);
        ksort($expected);ksort($actual);
        if($expected!==$actual)throw SifException::conflict('Original historical distribution differs from canonical fiscal order');
    }

    private function prepare(PDO $db,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $collection,array $billing,?array $lockedIds=null):array
    {
        $actor=self::authorize($db,$config,$actor);
        if($web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web')||$intra->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('intranet'))
            throw SifException::unavailable('Historical fiscal source must be DEV');
        $ev=ManualHistoricalFiscalEvidence::observe($db,$web,$anchor,$collection,$lockedIds);
        $scope=$ev['scope'];$payment=$ev['payment'];$shared=$scope['kind']!=='CURS';
        $fiscalScope=$scope;$fiscalScope['paid']=$shared?$ev['route']['collection_before']:$ev['fiscal_before'];
        $handoff=$ev['tpv_handoff'];$tpvSnapshot=null;
        if($handoff!==null){
            foreach($ev['intents'] as $intent)if($intent['UUID_INTENT']===$handoff['uuid_intent'])
                $tpvSnapshot=json_decode($intent['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            if(!is_array($tpvSnapshot))throw SifException::conflict('Original TPV frozen commercial snapshot missing');
        }
        if($shared){
            $draft=(new ManualWorkspaceSharedFiscalDraft())->prepare($db,$web,$intra,$config,$actor,$anchor,$collection,$billing,$lockedIds,$ev);
            self::compareShares($ev['plan'],$draft['shares']);
            if(($draft['preview']['recipient_compatible']??null)!==true)throw SifException::conflict('Original historical shared fiscal recipient differs');
            $payload=$draft['payload'];$source=$draft;
            if($handoff!==null&&($draft['frozen']===null||$draft['frozen']['fiscal']['uuid_operation']!==$handoff['uuid_operation']
                ||SharedCoverage::billingIdentity($payload['billing'])!==$handoff['recipient_identity']))
                throw SifException::conflict('Original TPV shared commercial recipient or owner changed');
            // Classification is based on the original receipt day and the
            // actual covered editions, never the day the operator clicks.
            $day=InvoiceOperationDate::fromVerifiedManualAdvance($payment['DATA_MOVIMENT']);
            $covered=array_column($draft['shares'],'enrollment_id');
            $timings=[];
            foreach($draft['snapshot']['items'] as $item)if(in_array((int)$item['inscription']['ID'],$covered,true)){
                $start=InvoiceOperationDate::fromVerifiedManualAdvance($item['course']['DATAI']);
                $timings[Uc023ManualCommercialSnapshotProducer::classification($start,$day)]=true;
            }
            if(count($timings)!==1)throw SifException::conflict('Historical shared receipt spans incompatible fiscal timing');
            if(isset($timings['ADVANCE'])){
                if($handoff!==null&&$handoff['signed_receipt_date']===null)throw SifException::conflict('Original TPV advance lacks signed date');
                $payload['operation_date']=$handoff===null?$day:InvoiceOperationDate::fromConfirmedAdvance($handoff['signed_receipt_date']);
            }
        }elseif($handoff!==null){
            $choice=ManualWorkspaceUc023Command::billingRequest($billing);
            $op=ManualHistoricalFiscalEvidence::rows($db,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=?'.($lockedIds!==null?' FOR UPDATE':''),[$handoff['uuid_operation']],1)[0]??null;
            if(!$op)throw SifException::conflict('Original TPV course owner unavailable');
            ManualHistoricalTpvHandoff::assertOperation($handoff,$op);
            $ctx=(new \Prisma\Sif\Repository\LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($web,$scope['idpag']);
            // The native frozen order defines the price, edition and discount
            // allocation. Native prior F1s need not pretend to be UC023 manual
            // approvals. Existing fiscal graph and recipient are checked above.
            foreach(['CURS','ANY','MES'] as $field)if((string)($ctx['inscription'][$field]??'')!==(string)($tpvSnapshot['inscription'][$field]??''))
                throw SifException::conflict('Original TPV edition differs from the current enrollment');
            $recipient=Uc023FiscalApprovalProposal::resolveBilling($intra,$ctx['inscription'],$choice,true);
            $payload=ManualHistoricalTpvHandoff::coursePayload($handoff,$tpvSnapshot,$ev,$recipient);
            if($ev['fiscal_before']==='0.00'){
                $source=Uc023ManualCommercialSnapshotProducer::observeHistorical($db,$web,$scope,$payment,$op['UUID_OPERATION'],$handoff);
                $full=$tpvSnapshot;$full['payment']['amount']=$scope['net'];$full['payment']['paid_before']='0.00';
                $fullPayload=(new LegacyCourseInvoicePayloadBuilder())->build($full);
                $gross=ManualLinkedSettlementPolicy::cents($fullPayload['totals']['import_base']);
                $net=ManualLinkedSettlementPolicy::cents($scope['net']);
                $discount=ManualLinkedSettlementPolicy::cents($source['price']['discount']);
                if($gross!==$net+$discount)throw SifException::conflict('Original TPV frozen contract discount differs');
            }else{
                $ordered=$ev['invoices'];uasort($ordered,static fn($a,$b)=>$a['issue_order']<=>$b['issue_order']);
                $prior='0.00';
                foreach($ordered as $f=>$invoice){
                    if($invoice['recipient']!==$handoff['recipient_identity'])throw SifException::conflict('Original TPV prior fiscal recipient differs');
                    $slice=$tpvSnapshot;$slice['payment']['amount']=ManualLinkedSettlementPolicy::money($invoice['net_cents']);$slice['payment']['paid_before']=$prior;
                    $expected=(new LegacyCourseInvoicePayloadBuilder())->build($slice)['totals'];
                    $frozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$f)['payload']['totals'];
                    foreach(['total','import_base','discount','taxable_base','iva_regim','exemption_reason'] as $key)if(($frozen[$key]??null)!==($expected[$key]??null))
                        throw SifException::conflict('Original TPV prior fiscal amounts differ from frozen contract');
                    $prior=ManualLinkedSettlementPolicy::money(ManualLinkedSettlementPolicy::cents($prior)+$invoice['net_cents']);
                }
                if($prior!==$ev['fiscal_before'])throw SifException::conflict('Original TPV prior fiscal coverage differs');
                $source=['operation'=>$op,'context'=>$ctx,'original_operation'=>$op,'original_line'=>$tpvSnapshot['operation']['line_uuid']??null];
            }
            if(!Links::uuid($source['original_line']??null))throw SifException::conflict('Original TPV course line missing');
            $payload['uuid_operation']=$op['UUID_OPERATION'];
        }else{
            $choice=ManualWorkspaceUc023Command::billingRequest($billing);
            $amount=$ev['new_amount'];$opUuid=self::operationUuid($payment['UUID_PAYMENT']);
            if($ev['fiscal_before']!=='0.00'){
                $original=ManualWorkspaceLaterInstallmentPreview::originalContract($db,$web,$intra,$scope,$ev['coverage_after_existing'],$billing);
                $source=Uc023LaterCommercialSnapshotProducer::buildHistorical($original,$fiscalScope,$payment,$opUuid,$amount);
                $recipient=$source['billing'];$contract=$source;
            }else{
                $source=Uc023ManualCommercialSnapshotProducer::observeHistorical($db,$web,$scope,$payment,$opUuid);
                $recipient=Uc023FiscalApprovalProposal::resolveBilling($intra,$source['context']['inscription'],$choice,true);
                $contract=$source;$contractNet=$scope['net'];$price=$source['price'];
                if($amount!==$contractNet){
                    $math=new CourseInstallmentDiscountAllocator();
                    $delta=$math->prorateCents(ManualLinkedSettlementPolicy::cents($price['discount']),ManualLinkedSettlementPolicy::cents($amount),ManualLinkedSettlementPolicy::cents($contractNet));
                    $discount=ManualLinkedSettlementPolicy::money($delta);
                    $components=$price['components']===[]?[]:(new CourseInstallmentDiscountComponentsAllocator())->allocate($price['components'],$contractNet,'0.00',$amount,$discount,$price['discount']);
                    $contract['price']=array_replace($price,['gross'=>ManualLinkedSettlementPolicy::money(ManualLinkedSettlementPolicy::cents($amount)+$delta),
                        'discount'=>$discount,'components'=>$components]);
                }
            }
            $contract['source_sha256']=Uc023ManualCommercialSnapshotProducer::immutableDigest($source['operation']);
            $forInvoice=$scope;$forInvoice['net']=$amount;
            $payload=ManualWorkspaceUc004Command::buildInput($forInvoice,$contract,$recipient,$choice,$actor['actor_id']);
            unset($payload['uc004_context']);
            if($ev['fiscal_before']!=='0.00')foreach($payload['lines'] as &$line)
                if(($line['source_type']??null)==='INSCRIPCIO'){$line['concept']=$source['fiscal']['product']['concept'];$line['detail']=$source['fiscal']['product']['detail'];}
            unset($line);
            $payload['uuid_operation']=$source['operation']['UUID_OPERATION'];
            $tax=json_decode($source['operation']['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            if($tax['fiscal_classification']==='ADVANCE')
                $payload['operation_date']=InvoiceOperationDate::fromVerifiedManualAdvance($payment['DATA_MOVIMENT']);
        }
        $payload['idempotency_key']='INTRANET|HISTORICAL_FISCAL|'.$payment['UUID_PAYMENT'];
        $payload['source_channel']='INTRANET';$payload['created_by']=$actor['actor_id'];
        if(isset($payload['payment'])||$payload['totals']['total']!==$ev['new_amount'])
            throw SifException::conflict('Historical fiscal amount must equal original CHARGE');
        $payload=(new InvoicePayloadValidator())->validate($payload);
        if(isset($ev['external_tpv'])&&($payload['billing']['nif']??null)!==$ev['external_tpv']['recipient_nif'])
            throw SifException::conflict('Authorized external TPV fiscal recipient differs');
        if($handoff!==null&&SharedCoverage::billingIdentity($payload['billing'])!==$handoff['recipient_identity'])
            throw SifException::conflict('Original TPV fiscal recipient differs');
        foreach(array_unique(array_merge(array_column($ev['existing_allocations'],'UUID_FACTURA'),array_keys($ev['route']['prior_delta']))) as $f)if($ev['invoices'][$f]['recipient']!==SharedCoverage::billingIdentity($payload['billing']))
            throw SifException::conflict('Historical residual cannot change fiscal recipient of original receipt');
        if(ManualHistoricalFiscalEvidence::observe($db,$web,$anchor,$collection,$lockedIds)!==$ev)
            throw SifException::conflict('Historical receipt changed during fiscal preparation');
        $preview=['ok'=>true,'status'=>'HISTORICAL_FISCAL_PREVIEW','scope'=>$scope,'simulation'=>true,
            'creates_invoice'=>false,'creates_payment'=>false,'tpv_handoff'=>$handoff!==null,'execution_available'=>self::enabled($config)&&($handoff===null||ManualHistoricalTpvHandoff::enabled($config)),
            'billing'=>$payload['billing'],'lines'=>$payload['lines'],'total'=>$ev['new_amount'],'totals'=>$payload['totals'],
            'historical_routing'=>['original_amount'=>$payment['IMPORT'],'already_assigned_amount'=>ManualLinkedSettlementPolicy::money(array_sum($ev['family']['allocated'][$payment['UUID_PAYMENT']]??[])),'existing_amount'=>ManualLinkedSettlementPolicy::money(array_sum($ev['route']['prior_delta'])),'new_amount'=>$ev['new_amount']],
            'fingerprint'=>(new PayloadIdempotencyValidator())->calculateHash([$ev,$payload,$source])];
        return ['preview'=>$preview,'payload'=>$payload,'evidence'=>$ev,'source'=>$source,'fiscal_scope'=>$fiscalScope];
    }

    public function preview(PDO $db,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $collection,array $billing):array
    {
        $p=$this->prepare($db,$web,$intra,$config,$actor,$anchor,$collection,$billing)['preview'];
        if($p['execution_available']){
            Links::assertInstalled($db);
            $id=(new UuidGenerator())->generate();$p['command_id']=$id;
            $p['candidate']=['action'=>'CONFIRM_HISTORICAL_FISCAL','command_id'=>$id,'anchor'=>$anchor,'collection'=>$collection,
                'billing'=>$billing,'fingerprint'=>$p['fingerprint']];
        }
        return $p;
    }

    public function execute(PDO $db,PDO $web,PDO $intra,array $config,array $actor,array $c):array
    {
        if(!self::enabled($config))throw SifException::unavailable('Historical fiscal terminal not released');
        $actor=self::authorize($db,$config,$actor);Links::assertInstalled($db);
        if(array_keys($c)!==['action','command_id','anchor','collection','billing','fingerprint','confirmed','delivery']
            ||$c['action']!=='CONFIRM_HISTORICAL_FISCAL'||!Links::uuid($c['command_id'])||!is_int($c['anchor'])
            ||!is_array($c['collection'])||!is_array($c['billing'])||$c['confirmed']!==true
            ||!is_string($c['fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$c['fingerprint']))
            throw SifException::validation('Invalid original historical fiscal command');
        $id=$c['command_id'];$hash=$c['fingerprint'];
        $initial=$this->prepare($db,$web,$intra,$config,$actor,$c['anchor'],$c['collection'],$c['billing']);
        if(!hash_equals($hash,$initial['preview']['fingerprint']))throw SifException::conflict('Historical fiscal preview changed');
        $delivery=ManualWorkspaceInvoiceMail::confirmSelection($initial['preview'],$c['delivery']);
        $ev=$initial['evidence'];$scope=$ev['scope'];$ids=$scope['member_ids'];$payment=$ev['payment'];$uuid=$payment['UUID_PAYMENT'];
        $journal=['scope'=>$scope,'fiscal_scope'=>$initial['fiscal_scope'],'payment_uuid'=>$uuid,'payment_hash'=>$payment['PAYLOAD_HASH'],
            'amount'=>$payment['IMPORT'],'new_amount'=>$ev['new_amount'],'original_lots'=>$ev['plan'],'idempotency_key'=>$initial['payload']['idempotency_key'],'delivery'=>$delivery,'prior_allocations'=>$ev['existing_allocations'],'existing_bindings'=>$ev['route']['existing'],'prior_delta'=>$ev['route']['prior_delta'],
            'recipient_identity'=>SharedCoverage::billingIdentity($initial['payload']['billing']),'tpv_handoff'=>$ev['tpv_handoff']];
        if($ev['tpv_handoff']!==null&&!ManualHistoricalTpvHandoff::enabled($config))throw SifException::unavailable('Manual historical TPV handoff disabled');
        if($scope['kind']==='CURS'){
            $op=$initial['source']['operation'];
            $journal['uuid_operation']=$op['UUID_OPERATION'];
            $journal['commercial_snapshot_sha256']=Uc023ManualCommercialSnapshotProducer::immutableDigest($op);
            if(isset($initial['source']['historical_addendum'])){
                $journal['historical_addendum']=$initial['source']['historical_addendum'];
                $journal['historical_base_sha256']=$journal['historical_addendum']['base_sha256'];
            }
            $journal['course_fiscal_sha256']=Uc023FrozenFiscalApprovalRepository::digest(
                self::courseFiscalSnapshot($initial['payload'],array_replace($scope,['paid'=>$ev['new_amount']]),$op['UUID_OPERATION'],$actor['actor_id']));
        }
        $events=new SifAuditEventRepository();
        $audit=static fn(string $action,string $result,array $data,string $resource=self::RESOURCE,string $resourceId=""):array=>[
            'request_id'=>$id,'correlation_id'=>$id,'action'=>$action,'result'=>$result,'resource_type'=>$resource,
            'resource_id'=>$resourceId!==""?$resourceId:$id,'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN',
            'actor_id'=>$actor['actor_id'],'actor_role'=>$actor['invoice_before_payment_write_role'],
            'reason_code'=>'MANUAL_HISTORICAL_FISCAL','after_hash'=>$hash,'changeset'=>$data];
        $read=function(PDO $tx)use($ids,$web,$intra,$config,$actor,$c,$hash,$delivery):array{
            SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$ids);
            foreach($ids as $member)TransitionalProjectionIngress::assertNoForeignOwner($tx,$member);
            $p=$this->prepare($tx,$web,$intra,$config,$actor,$c['anchor'],$c['collection'],$c['billing'],$ids);
            if(!hash_equals($hash,$p['preview']['fingerprint'])||ManualWorkspaceInvoiceMail::confirmSelection($p['preview'],$c['delivery'])!==$delivery)
                throw SifException::conflict('Historical fiscal approval changed under lock');
            return $p;
        };
        $issued=ManualHistoricalTpvHandoff::withOrder($db,$ev['tpv_handoff']??($ev['external_tpv']['prior_intent']??null),fn()=>CourseCancellationIngressFence::withIdpag($db,$web,$scope['idpag'],function()use($db,$web,$config,$actor,$id,$uuid,$hash,$scope,$journal,$events,$audit,$read):array{
            $runner=new TransactionRunner($db);
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)throw SifException::unavailable('Historical fiscal dispatch isolation unavailable');
            $runner->run(function(PDO $tx)use($id,$uuid,$journal,$events,$audit,$read):void{
                $read($tx);
                $old=ManualHistoricalFiscalEvidence::rows($tx,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
                    AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND (RESOURCE_ID=? OR JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.payment_uuid'))=?) LIMIT 2 FOR UPDATE",
                    [self::RESOURCE,$id,$uuid],1);
                if($old!==[])throw SifException::conflict('Original historical fiscal dispatch exists; use status');
                $events->append($tx,$audit('DISPATCH','REQUESTED',$journal));
            });
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)throw SifException::unavailable('Historical fiscal terminal isolation unavailable');
            return $runner->run(function(PDO $tx)use($web,$config,$actor,$id,$uuid,$hash,$scope,$journal,$events,$audit,$read):array{
                $p=$read($tx);$ev=$p['evidence'];$payload=$p['payload'];$source=$p['source'];$fs=$p['fiscal_scope'];
                $dispatch=self::dispatch($tx,$actor,$id,true);
                if(!$dispatch||$dispatch['AFTER_HASH']!==$hash||json_decode($dispatch['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)!=$journal)
                    throw SifException::conflict('Historical fiscal durable dispatch missing');
                $uuids=new UuidGenerator();$shared=$scope['kind']!=='CURS';
                if($shared){
                    $snapshot=$source['fiscal_snapshot'];$native=$source['source_payload'];
                    if($source['frozen']!==null){
                        $op=$source['frozen']['fiscal']['uuid_operation'];
                    }elseif($scope['kind']==='PACK'){
                        $snapshot['billing']=$native['billing'];
                        $op=(new PackPaymentCommercialStager($uuids))->stage($tx,$snapshot,$scope['idpag'],$scope['net'],$actor['actor_id'])['uuid_operation'];
                    }else{
                        $native['created_by']=$actor['actor_id'];
                        $op=(new GroupInvoiceCommercialStager($uuids))->stageAndEnrich($tx,$snapshot,$native,$scope['idpag'],true,'INTRANET')['uuid_operation'];
                    }
                    $locked=(new SharedCoverage())->lockForNewInvoice($tx,$op,$scope['idpag']);
                    if(!SharedCoverage::canSelect($journal['recipient_identity'],$source['original_identity'],$locked))
                        throw SifException::conflict('Historical recipient requires original fiscal scope');
                    if($locked['recipient_identity']!==$journal['recipient_identity'])
                        $events->append($tx,$audit('BIND_RECIPIENT','SUCCEEDED',['uuid_operation'=>$op,'scope'=>$fs,'identity'=>$journal['recipient_identity']]));
                    $commercial=$source['full_draft'];
                }else{
                    $stager=new CoursePaymentCommercialStager($uuids);
                    if($ev['tpv_handoff']!==null){
                        $frozenOp=ManualHistoricalFiscalEvidence::rows($tx,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$ev['tpv_handoff']['uuid_operation']],1)[0]??null;
                        if(!$frozenOp)throw SifException::conflict('Original TPV course graph unavailable');
                        ManualHistoricalTpvHandoff::assertOperation($ev['tpv_handoff'],$frozenOp);
                        $line=ManualHistoricalFiscalEvidence::rows($tx,'SELECT UUID_LINE FROM commercial_operation_line WHERE UUID_OPERATION=? AND UUID_LINE=? FOR UPDATE',[$frozenOp['UUID_OPERATION'],$source['original_line']],1);
                        if(count($line)!==1)throw SifException::conflict('Original TPV course line changed');
                        $staged=['uuid_operation'=>$frozenOp['UUID_OPERATION'],'uuid_operation_line'=>$source['original_line']];
                    }else $staged=$fs['paid']==='0.00'?$stager->stageHistorical($tx,$web,$config,$scope,$ev['payment'],$source['operation']['UUID_OPERATION'],$actor['actor_id']):
                        $stager->stageHistoricalLater($tx,$config,$source,$ev['payment'],$actor['actor_id'],$ev);
                    $op=$staged['uuid_operation'];
                    $products=0;
                    foreach($payload['lines'] as &$line){
                        if(($line['source_type']??null)==='INSCRIPCIO'&&(int)$line['source_id']===$scope['member_ids'][0]){
                            $line['uuid_operation_line']=$staged['uuid_operation_line'];$products++;
                        }
                    }
                    unset($line);
                    if($products!==1)throw SifException::conflict('Historical course product line must be unique');
                    $commercial=['uuid_payment'=>$uuid,'tpv_handoff'=>$ev['tpv_handoff']];
                }
                $payload['uuid_operation']=$op;$payload['actor_type']='HUMAN';
                $payload['actor_role']=$actor['invoice_before_payment_write_role'];$payload['request_id']=$id;
                $payments=new PaymentRepository($uuids,new PaymentStatusCalculator());
                $issuer=new InvoiceService(new TransactionRunner($tx),new InvoicePayloadValidator(),new FiscalSequenceRepository(),
                    new InvoiceRepository($uuids,new HashCalculator()),new PaymentPayloadValidator(),$payments);
                $completePlan=null;
                $settle=function(PDO $owner,array $invoice)use($config,$id,$uuid,$ev,$shared,$payments,$events,$audit,&$completePlan):array{
                    $links=(new Links())->append($owner,$config,$id,$uuid,$invoice['uuid_factura'],$ev['plan'],$shared,$ev['route']['existing']);
                    $new=array_map(static fn(array $l):array=>$l+['uuid_factura'=>$invoice['uuid_factura']],$links);
                    $effective=Links::project(array_values(array_filter($ev['lots'],static fn($l)=>$l['UUID_PAYMENT']===$uuid)),array_merge($ev['route']['existing'],$new));
                    $plan=ManualWorkspaceHistoricalReceiptCommand::plan($ev['payment']['IMPORT'],$ev['existing_allocations'],$effective,true);
                    $completePlan=$plan['after'];
                    $record=['payment_hash'=>$ev['payment']['PAYLOAD_HASH'],'scope'=>$ev['scope'],'plan'=>$plan,'bindings'=>$ev['route']['existing'],'tpv_handoff'=>$ev['tpv_handoff']];
                    // Preserve exact replay semantics of the original immutable payment.
                    $resource=ManualWorkspaceHistoricalReceiptCommand::RESOURCE;
                    $events->append($owner,$audit('DISPATCH','REQUESTED',$record,$resource,$uuid));
                    $payments->appendHistoricalFiscalAllocations($owner,$config,$uuid,$ev['payment']['PAYLOAD_HASH'],$plan,$id);
                    (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($owner,$uuid);
                    $events->append($owner,$audit('ASSIGN_ORIGINAL','SUCCEEDED',$record,$resource,$uuid));
                    return $invoice+['uuid_payment'=>$uuid];
                };
                $result=$issuer->issueHistoricalReceiptInTransaction($tx,$config,$payload,$fs,$commercial,$settle);
                if(!$shared){
                    $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$result['uuid_factura']);
                    $snapshot=self::courseFiscalSnapshot($frozen['payload'],array_replace($scope,['paid'=>$ev['new_amount']]),$op,$actor['actor_id']);
                    if(!hash_equals($journal['course_fiscal_sha256'],Uc023FrozenFiscalApprovalRepository::digest($snapshot)))
                        throw SifException::conflict('Issued historical course fiscal snapshot differs from approval');
                }
                $done=['scope'=>$scope,'uuid_factura'=>$result['uuid_factura'],'uuid_payment'=>$uuid,'uuid_operation'=>$op];
                if($shared){
                    $members=[];foreach($source['snapshot']['items'] as $item)$members[(int)$item['inscription']['ID']]=$item['inscription'];
                    $done['member_evidence']=\Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader::manualPackMembers($members);
                }
                // WEB monetary state never changes in this command.
                $fresh=ManualHistoricalFiscalEvidence::rows($web,"SELECT ID,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA FROM inscripcions
                    WHERE IDPAG=?".($scope['kind']==='CURS'?" AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN ('C','X') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),'') NOT IN ('','0'))":'')." ORDER BY ID LIMIT 501",[$scope['idpag']]);
                if($fresh!==$ev['web_rows'])throw SifException::conflict('Original WEB payment changed before commit');
                if($ev['tpv_handoff']!==null){
                    $classification=isset($payload['operation_date'])?'ADVANCE':
                        ($ev['fiscal_before']==='0.00'&&$ev['new_amount']===$scope['net']?'FULL_PAYMENT_INVOICE':'INSTALLMENT_INVOICE');
                    if($completePlan===null)throw SifException::conflict('Original TPV fiscal allocation was not materialised');
                    $done['tpv_result']=ManualHistoricalTpvHandoff::complete($tx,$config,$ev['tpv_handoff'],$completePlan,$result['uuid_factura'],$classification,$id,$actor);
                }
                $events->append($tx,$audit('COMPLETE','SUCCEEDED',$done));
                if(isset($ev['external_tpv']['prior_intent']))
                    ManualExternalTpvReceipt::completeIdleCallback($tx,$config,$actor+['request_id'=>$id],$scope,$ev['external_tpv']);
                return $result;
            });
        },$scope['kind']==='CURS'?null:$initial['source']['snapshot']['items'],$scope['kind']==='CURS'?$scope['member_ids'][0]:null));
        ManualWorkspaceInvoiceMail::continueCommitted($db,$config,$actor,'HISTORICAL_FISCAL',$id,$issued['uuid_factura']);
        return $this->status($db,$config,$actor,$id);
    }


    /** Rebuild the course approval from the exact central invoice payload.
     * The journal stores only a digest, not a second copy of recipient PII. */
    public static function courseFiscalSnapshot(array $payload,array $scope,string $op,string $actor):array
    {
        if(($scope['kind']??null)!=='CURS'||count($scope['member_ids']??[])!==1
            ||!Links::uuid($op)||($payload['type']??null)!=='F1')
            throw SifException::conflict('Historical course fiscal scope invalid');
        $id=$scope['member_ids'][0];$products=[];
        foreach($payload['lines']??[] as $l)if(($l['source_type']??null)==='INSCRIPCIO'&&(int)$l['source_id']===$id)$products[]=$l;
        if(count($products)!==1||($payload['totals']['total']??null)!==$scope['paid'])
            throw SifException::conflict('Historical course fiscal amount/product invalid');
        $p=$products[0];$t=$payload['totals'];
        $snapshot=['origin'=>'SIF_FROZEN_APPROVED','approval_source'=>'SIF_VERIFIED_INTRANET_FISCAL',
            'uuid_operation'=>$op,'inscription_id'=>$id,'idpag'=>$scope['idpag'],'receipt_amount'=>$scope['paid'],
            'created_by'=>$actor,'billing'=>$payload['billing'],'product'=>['concept'=>$p['concept'],'detail'=>$p['detail']],
            'tax'=>['iva_regim'=>$t['iva_regim'],'exemption_reason'=>$t['exemption_reason'],
                'iva_pct'=>$t['iva_pct'],'iva_import'=>$t['iva_import'],'legal_basis'=>'LIVA_20_UNO_9']];
        Uc023FrozenFiscalApprovalRepository::validateFiscalPayload($snapshot);
        return $snapshot;
    }

    public static function verifiedCourseOperation(PDO $db,array $op,string $command,string $actor,string $payment,?array $handoff=null):array
    {
        if(!$db->inTransaction())throw SifException::conflict('Historical course source requires locked dispatch');
        $d=self::dispatch($db,['actor_id'=>$actor],$command,true);
        if(!$d)throw SifException::conflict('Historical course dispatch missing');
        $j=json_decode($d['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($j['uuid_operation']??null)!==$op['UUID_OPERATION']||($j['payment_uuid']??null)!==$payment||($j['tpv_handoff']??null)!=$handoff)
            throw SifException::conflict('Historical course dispatch identity changed');
        if(isset($j['historical_addendum']))$op=Uc023ManualCommercialSnapshotProducer::restoreHistorical($op,$j);
        if(($j['commercial_snapshot_sha256']??null)!==Uc023ManualCommercialSnapshotProducer::immutableDigest($op))
            throw SifException::conflict('Historical course dispatch commercial digest changed');
        return $op;
    }

    /** Legacy reused graphs have no historical marker in the immutable row.
     * Discover only a completed canonical journal, never infer from WEB. */
    public static function hasHistoricalCourseJournal(PDO $db,string $invoice,string $payment):bool
    {
        return ManualHistoricalFiscalEvidence::rows($db,"SELECT c.RESOURCE_ID FROM sif_audit_event c JOIN sif_audit_event d
            ON c.RESOURCE_TYPE=d.RESOURCE_TYPE AND c.RESOURCE_ID=d.RESOURCE_ID AND c.REQUEST_ID=d.REQUEST_ID
            AND c.AFTER_HASH=d.AFTER_HASH AND BINARY c.ACTOR_ID=BINARY d.ACTOR_ID
            WHERE c.RESOURCE_TYPE=? AND c.ACTION='COMPLETE' AND c.RESULT='SUCCEEDED'
            AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED' AND c.SOURCE_CHANNEL='INTRANET' AND d.SOURCE_CHANNEL='INTRANET'
            AND c.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND d.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
            AND JSON_UNQUOTE(JSON_EXTRACT(c.CHANGESET_JSON,'$.uuid_factura'))=?
            AND JSON_UNQUOTE(JSON_EXTRACT(d.CHANGESET_JSON,'$.payment_uuid'))=? LIMIT 2",
            [self::RESOURCE,$invoice,$payment],1)!==[];
    }

    /** Read-only bridge to later CURS installments. Accept the historical
     * first invoice only through its own committed fiscal journal, original
     * receipt and exact sidecar. Do not impersonate a new payment CREATE. */
    public static function firstCourseFiscal(PDO $db,array $op,int $id,int $idpag,string $invoice,string $payment,string $amount,?array &$effectiveOperation=null):array
    {
        Links::assertInstalled($db);
        if(($op['UUID_FACTURA']??null)!==$invoice||!Links::uuid($op['UUID_OPERATION']??null))
            throw SifException::conflict('Historical first course commercial identity changed');
        $suffix=$db->inTransaction()?' FOR UPDATE':'';
        $events=ManualHistoricalFiscalEvidence::rows($db,"SELECT d.RESOURCE_ID,d.ACTOR_ID,d.CHANGESET_JSON AS DISPATCH_JSON,
            c.CHANGESET_JSON AS COMPLETE_JSON FROM sif_audit_event d JOIN sif_audit_event c
              ON c.RESOURCE_TYPE=d.RESOURCE_TYPE AND c.RESOURCE_ID=d.RESOURCE_ID AND c.REQUEST_ID=d.REQUEST_ID
             AND c.AFTER_HASH=d.AFTER_HASH AND BINARY c.ACTOR_ID=BINARY d.ACTOR_ID
             AND c.ACTION='COMPLETE' AND c.RESULT='SUCCEEDED'
             AND c.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND c.SOURCE_CHANNEL='INTRANET'
            WHERE d.RESOURCE_TYPE=? AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED'
              AND d.SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND d.SOURCE_CHANNEL='INTRANET'
              AND d.RESOURCE_ID=d.REQUEST_ID AND d.REASON_CODE='MANUAL_HISTORICAL_FISCAL'
              AND JSON_UNQUOTE(JSON_EXTRACT(c.CHANGESET_JSON,'$.uuid_factura'))=?
              AND JSON_UNQUOTE(JSON_EXTRACT(d.CHANGESET_JSON,'$.payment_uuid'))=? LIMIT 2".$suffix,
            [self::RESOURCE,$invoice,$payment],1);
        $event=$events[0]??null;
        if(!$event)throw SifException::conflict('Historical first course command not committed');
        $j=json_decode($event['DISPATCH_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(isset($j['historical_addendum']))$op=Uc023ManualCommercialSnapshotProducer::restoreHistorical($op,$j);
        $price=json_decode($op['PRICE_SNAPSHOT_JSON']??'null',true,32,JSON_THROW_ON_ERROR);
        if(($price['historical_payment_uuid']??null)!==$payment||($price['requested_amount']??null)!==$amount)
            throw SifException::conflict('Original historical receipt differs from commercial approval');
        $effectiveOperation=$op;
        $done=json_decode($event['COMPLETE_JSON'],true,32,JSON_THROW_ON_ERROR);
        $scope=$j['scope']??[];
        if(($scope['kind']??null)!=='CURS'||($scope['member_ids']??null)!==[$id]
            ||($scope['idpag']??null)!==$idpag||ManualLinkedSettlementPolicy::cents($scope['paid']??null)<ManualLinkedSettlementPolicy::cents($amount)
            ||($scope['net']??null)!==$price['contract_total']||($j['amount']??null)!==$amount
            ||($done['scope']??null)!=$scope||($done['uuid_operation']??null)!==$op['UUID_OPERATION']
            ||($j['uuid_operation']??null)!==$op['UUID_OPERATION']||($done['uuid_payment']??null)!==$payment
            ||($j['commercial_snapshot_sha256']??null)!==Uc023ManualCommercialSnapshotProducer::immutableDigest($op))
            throw SifException::conflict('Historical first course durable scope changed');
        $lots=ManualHistoricalFiscalEvidence::rows($db,"SELECT m.UUID_MOVEMENT,m.ID_INSC_DESTI,m.IMPORT,p.PAYLOAD_HASH,p.IMPORT AS ORIGINAL_RECEIPT
            FROM historical_fund_fiscal_link l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT
            JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            JOIN factura_linia f ON f.ID=l.ID_FACTURA_LINIA AND f.UUID_FACTURA=l.UUID_FACTURA
            JOIN (SELECT UUID_PAYMENT,UUID_FACTURA,SUM(IMPORT_ASSIGNAT) AS ASSIGNED_AMOUNT
                  FROM payment_allocation WHERE TIPUS_ASSIGNACIO='INVOICE_PAYMENT'
                  GROUP BY UUID_PAYMENT,UUID_FACTURA) a ON a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=l.UUID_FACTURA
            JOIN operation_line_invoice_link il ON il.FACTURA_LINE_ID=f.ID
            JOIN commercial_operation_line cl ON cl.UUID_LINE=il.UUID_LINE
            WHERE l.COMMAND_ID=? AND l.UUID_FACTURA=? AND m.UUID_PAYMENT=? AND m.ID_INSC_DESTI=?
              AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND m.UUID_FACTURA IS NULL AND m.ID_FACTURA_LINIA IS NULL
              AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' AND p.IDPAG=?
              AND a.ASSIGNED_AMOUNT=p.IMPORT
              AND f.SOURCE_TYPE='INSCRIPCIO' AND f.SOURCE_ID=CAST(m.ID_INSC_DESTI AS CHAR)
              AND cl.UUID_OPERATION=? AND il.LINKED_AMOUNT=p.IMPORT ORDER BY m.UUID_MOVEMENT LIMIT 501".$suffix,
            [$event['RESOURCE_ID'],$invoice,$payment,$id,$idpag,$op['UUID_OPERATION']]);
        self::assertOriginalCourseLots($lots,$j,$id,$amount);

        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        if($f['invoice']['invoice_status']!=='ISSUED'||$f['invoice']['type']!=='F1')
            throw SifException::conflict('Historical first invoice is no longer issued');
        $snapshot=self::courseFiscalSnapshot($f['payload'],array_replace($scope,['paid'=>$amount]),$op['UUID_OPERATION'],$event['ACTOR_ID']);
        if(($j['course_fiscal_sha256']??null)!==Uc023FrozenFiscalApprovalRepository::digest($snapshot)
            ||($snapshot['billing']['nif']??null)!==($op['BILLING_NIF_CIF']??null))
            throw SifException::conflict('Historical first course recipient approval changed');
        return $snapshot;
    }

    /** Prove that the original first-course receipt is fully linked to
     * the fiscal line, even when WEB materialized multiple economic lots. */
    public static function assertOriginalCourseLots(array $rows,array $journal,int $id,string $amount):void
    {
        $actual=[];$seen=[];$cents=0;
        foreach($rows as $lot){
            $u=$lot['UUID_MOVEMENT']??null;
            $n=ManualLinkedSettlementPolicy::cents($lot['IMPORT']??null);
            if(!Links::uuid($u)||isset($seen[$u])||$n<=0||(int)$lot['ID_INSC_DESTI']!==$id
                ||$lot['ORIGINAL_RECEIPT']!==$amount||$lot['PAYLOAD_HASH']!==($journal['payment_hash']??null))
                throw SifException::conflict('Historical first course original lot changed');
            $seen[$u]=true;$cents+=$n;
            $actual[]=['uuid_movement'=>$u,'id_insc'=>$id,'amount'=>$lot['IMPORT']];
        }
        usort($actual,static fn($a,$b)=>strcmp($a['uuid_movement'],$b['uuid_movement']));
        $expected=$journal['original_lots']??null;
        if(!is_array($expected))throw SifException::conflict('Historical first course journal lacks original lots');
        usort($expected,static fn($a,$b)=>strcmp($a['uuid_movement'],$b['uuid_movement']));
        if($cents!==ManualLinkedSettlementPolicy::cents($amount)
            ||!ManualWorkspaceHistoricalReceiptCommand::sameAllocations($actual,$expected))
            throw SifException::conflict('Historical first course original fiscal link not proven');
    }

    private static function dispatch(PDO $db,array $actor,string $id,bool $locked=false):?array
    {
        $r=ManualHistoricalFiscalEvidence::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
            AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ? AND ACTION='DISPATCH' AND RESULT='REQUESTED'
            AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2".($locked?' FOR UPDATE':''),[self::RESOURCE,$id,$id,$actor['actor_id']],1);
        return $r[0]??null;
    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        $actor=self::authorize($db,$config,$actor);
        $rows=ManualHistoricalFiscalEvidence::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
            AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET'
            AND BINARY ACTOR_ID=BINARY ? ORDER BY ID DESC LIMIT 20",[self::RESOURCE,$actor['actor_id']],20);
        return array_map(fn($r)=>$this->status($db,$config,$actor,$r['RESOURCE_ID']),$rows);
    }

    public function status(PDO $db,array $config,array $actor,string $id):array
    {
        $actor=self::authorize($db,$config,$actor);
        if(!Links::uuid($id))throw SifException::validation('Invalid historical fiscal command');
        $unknown=['ok'=>true,'command_id'=>$id,'status'=>'HISTORICAL_FISCAL_OUTCOME_UNCERTAIN','can_repeat'=>false];
        $d=self::dispatch($db,$actor,$id);
        if(!$d)return $unknown;
        $intent=json_decode($d['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $rows=ManualHistoricalFiscalEvidence::rows($db,"SELECT CHANGESET_JSON,AFTER_HASH FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
            AND ACTION='COMPLETE' AND RESULT='SUCCEEDED' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2",
            [self::RESOURCE,$id,$id,$actor['actor_id']],1);
        if(count($rows)!==1||$rows[0]['AFTER_HASH']!==$d['AFTER_HASH'])return $unknown;
        $done=json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($done['scope']??null)!==($intent['scope']??null)||($done['uuid_payment']??null)!==($intent['payment_uuid']??null)
            ||!Links::uuid($done['uuid_factura']??null))return $unknown;
        $f=ManualHistoricalFiscalEvidence::rows($db,"SELECT UUID_FACTURA,NUM_VISIBLE,TOTAL,ESTAT_COBRAMENT,BILLING_NOM_RAO,BILLING_NIF_CIF FROM factura
            WHERE UUID_FACTURA=? AND IDEMPOTENCY_KEY=? AND BINARY CREATED_BY=BINARY ? AND ESTAT_FACTURA='ISSUED' AND TIPUS_FACTURA='F1'
            AND EMESA_ABANS_COBRAMENT=0 AND EXISTS (SELECT 1 FROM factura_registres x WHERE x.UUID_FACTURA=factura.UUID_FACTURA AND x.TIPUS_REGISTRE='ALTA')",
            [$done['uuid_factura'],$intent['idempotency_key'],$actor['actor_id']],1)[0]??null;
        $receipt=ManualHistoricalFiscalEvidence::rows($db,'SELECT PAYLOAD_HASH,IMPORT FROM payment_transaction WHERE UUID_PAYMENT=?',[$done['uuid_payment']],1)[0]??null;
        if(!$f||!$receipt||$receipt['PAYLOAD_HASH']!==$intent['payment_hash']||$receipt['IMPORT']!==$intent['amount']||$f['TOTAL']!==($intent['new_amount']??$intent['amount'])
            ||SharedCoverage::billingIdentity(['name'=>$f['BILLING_NOM_RAO'],'nif'=>$f['BILLING_NIF_CIF']])!=$intent['recipient_identity'])return $unknown;
        Links::assertInstalled($db);
        $links=ManualHistoricalFiscalEvidence::rows($db,"SELECT l.UUID_MOVEMENT,l.UUID_FACTURA,l.ID_FACTURA_LINIA,
            m.UUID_PAYMENT,m.ID_INSC_DESTI,l.IMPORT,m.UUID_FACTURA AS ORIGINAL_FACTURA,m.ID_FACTURA_LINIA AS ORIGINAL_LINE,
            fl.SOURCE_ID,fl.SOURCE_TYPE,fl.UUID_FACTURA AS LINE_FACTURA
            FROM ".Links::bindingSource($db)." l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT
            JOIN factura_linia fl ON fl.ID=l.ID_FACTURA_LINIA WHERE l.COMMAND_ID=? AND l.UUID_FACTURA=? ORDER BY m.ID_INSC_DESTI,m.UUID_MOVEMENT LIMIT 501",[$id,$f['UUID_FACTURA']]);
        $actual=[];
        foreach($links as $l){
            if($l['UUID_FACTURA']!==$f['UUID_FACTURA']||$l['LINE_FACTURA']!==$f['UUID_FACTURA']||$l['UUID_PAYMENT']!==$done['uuid_payment']
                ||$l['ORIGINAL_FACTURA']!==null||$l['ORIGINAL_LINE']!==null||$l['SOURCE_TYPE']!=='INSCRIPCIO'
                ||(string)$l['SOURCE_ID']!==(string)$l['ID_INSC_DESTI'])return $unknown;
            $actual[]=['uuid_movement'=>$l['UUID_MOVEMENT'],'id_insc'=>(int)$l['ID_INSC_DESTI'],'amount'=>$l['IMPORT']];
        }
        if(!ManualWorkspaceHistoricalReceiptCommand::sameAllocations($actual,$intent['original_lots']??null))return $unknown;
        $alloc=(new ManualWorkspaceHistoricalReceiptCommand())->status($db,$config,$actor,$id);
        if($alloc['status']!=='HISTORICAL_RECEIPT_COMMITTED'||($alloc['uuid_payment']??null)!==$done['uuid_payment']
            ||count(array_filter($alloc['allocations'],static fn($a)=>$a['uuid_factura']===$f['UUID_FACTURA']&&$a['amount_cents']===ManualLinkedSettlementPolicy::cents($f['TOTAL'])))!==1)return $unknown;
        $document=['document_status'=>'PENDING_OR_REVIEW','pdf_document_id'=>null];
        try{$doc=ManualHistoricalFiscalEvidence::rows($db,"SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents
            WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1",[$f['UUID_FACTURA']],1)[0]??null;
            $document=ManualLinkedInvoiceResultReadModel::document($doc,$f['UUID_FACTURA']);}catch(\Throwable){}
        return array_replace($unknown,['status'=>'HISTORICAL_FISCAL_COMMITTED','uuid_factura'=>$f['UUID_FACTURA'],
            'num_visible'=>$f['NUM_VISIBLE'],'amount'=>$f['TOTAL'],'uuid_payment'=>$done['uuid_payment'],
            'tpv_reconciled'=>$alloc['tpv_reconciled']??false,'payment_registered'=>false,'payment_reused'=>true,'payment_status'=>$f['ESTAT_COBRAMENT']],$document);
    }
}
