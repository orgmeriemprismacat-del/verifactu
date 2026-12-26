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
use Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Atomic shared purchase coverage: one F1 for the uncovered part and
 * optionally one confirmed bank CHARGE across existing and new fiscal lines.
 * This terminal remains unreleased in transitional mode. */
final class ManualWorkspaceSharedFiscalCommand
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;
    private const RESOURCE='MANUAL_SHARED_FISCAL_COMMAND';

    public static function enabled(array $config):bool
    {
        return ((self::TERMINAL_RELEASED&&($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::writeEnabled('SHARED_FISCAL',$config))
            &&getenv('SIF_MANUAL_SHARED_WORKSPACE_WRITE_ENABLED')==='1'
            &&getenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED')==='1'
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }

    private static function authorize(PDO $db,array $config,array $actor):array
    {
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        $actor=(new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor);
        if(!is_string($actor['actor_id']??null)||strlen($actor['actor_id'])>80)
            throw SifException::forbidden('Shared fiscal actor exceeds storage');
        return $actor;
    }

    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}

    /** Exact gross/discount/net amounts for EACH product; all must be
     * previously uncovered. One aggregate discount stays unattributed. */
    public static function bindFullCoverage(array $payload,array $scope,array $shares,array $frozen):array
    {
        if(!in_array($scope['kind']??null,['PACK','GRUP'],true)||($scope['paid']??null)!=='0.00'
            ||($frozen['fiscal']['issued_coverage']??null)!==[]||($frozen['fiscal']['paid_before']??null)!=='0.00'
            ||($frozen['fiscal']['contract_total']??null)!==$scope['net']
            ||($frozen['fiscal']['source_type']??null)!==$scope['kind']
            ||($frozen['fiscal']['uuid_operation']??null)!==$payload['uuid_operation']
            ||($frozen['recipient_key']??null)!=='NIF:'.($payload['billing']['nif']??''))
            throw SifException::conflict('Shared fiscal graph has prior or foreign coverage');
        $byId=[];foreach($frozen['lines']??[] as $l){
            $id=$l['id_insc']??null;
            if(!is_int($id)||isset($byId[$id])||($l['covered_before']??null)!=='0.00'
                ||($l['discount_materialized_before']??null)!=='0.00'
                ||($l['recipient_key']??null)!==$frozen['recipient_key']
                ||($l['tax_regime']??null)!=='EXEMPT'||($l['exemption_reason']??null)!=='E1'
                ||!self::uuid($l['uuid_line']??null))
                throw SifException::conflict('Shared commercial line cannot be newly covered');
            $byId[$id]=$l;
        }
        $expected=[];foreach($shares as $share){
            $id=$share['enrollment_id']??null;
            if(!is_int($id)||isset($expected[$id]))throw SifException::conflict('Repeated expected commercial share');
            $expected[$id]=$share;
        }
        $ids=array_keys($byId);sort($ids,SORT_NUMERIC);$shareIds=array_keys($expected);sort($shareIds,SORT_NUMERIC);
        if($ids!==$scope['member_ids']||$shareIds!==$ids)throw SifException::conflict('Incomplete shared fiscal family');
        $manifest=[];$seen=[];
        foreach($payload['lines'] as $index=>&$line){
            if(($line['source_type']??null)!=='INSCRIPCIO')continue;
            $id=$line['source_id']??null;$l=$byId[$id]??null;$share=$expected[$id]??null;
            if(!$l||!$share||isset($seen[$id])||$line['total']!==$l['gross_amount']
                ||$share['discount']!==$l['discount_amount']||$share['net']!==$l['net_amount'])
                throw SifException::conflict('Shared fiscal amount differs from original commercial share');
            $seen[$id]=true;$line['uuid_operation_line']=$l['uuid_line'];
            $manifest[]=['uuid_operation_line'=>$l['uuid_line'],'id_insc'=>$id,'net_amount'=>$l['net_amount'],'fiscal_line_index'=>$index];
        }
        unset($line);$seenIds=array_keys($seen);sort($seenIds,SORT_NUMERIC);
        if($seenIds!==$ids)throw SifException::conflict('Missing shared product line');
        $payload['shared_net_line_links']=$manifest;
        (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
        return $payload;
    }

    /** Rebuild approved fraction from immutable commercial rows. Never
     * accept a browser-supplied manifest or infer shares from gross. */
    public static function bindFraction(array $payload,array $scope,array $full,array $frozen):array
    {
        if(($frozen['fiscal']['uuid_operation']??null)!==$payload['uuid_operation']
            ||($frozen['recipient_key']??null)!=='NIF:'.($payload['billing']['nif']??''))
            throw SifException::conflict('Shared fraction recipient or operation changed');
        $draft=ManualWorkspaceSharedFiscalDraft::fraction($scope,$full,$payload['totals']['total'],$frozen);
        if($draft['lines']!==$payload['lines'])
            throw SifException::conflict('Shared fiscal fraction changed under lock');
        foreach($draft['totals'] as $k=>$v)if(($payload['totals'][$k]??null)!==$v)
            throw SifException::conflict('Shared fiscal fraction totals changed');
        foreach($draft['manifest'] as $link){
            if(!self::uuid($link['uuid_operation_line']))throw SifException::conflict('Invalid frozen shared UUID');
            $payload['lines'][$link['fiscal_line_index']]['uuid_operation_line']=$link['uuid_operation_line'];
        }
        $payload['shared_net_line_links']=$draft['manifest'];
        (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
        return $payload;
    }

    private static function dispatch(PDO $db,array $actor,string $id,bool $locked=false):array
    {
        $q=$db->prepare("SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
            AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ? AND ACTION='DISPATCH' AND RESULT='REQUESTED'
            AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2".($locked?' FOR UPDATE':''));
        $q->execute([self::RESOURCE,$id,$id,$actor['actor_id']]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function execute(PDO $db,PDO $web,PDO $intra,array $config,array $actor,array $command):array
    {
        if(!self::enabled($config))throw SifException::unavailable('Shared fiscal workspace not released');
        $actor=self::authorize($db,$config,$actor);
        if(array_keys($command)!==['action','command_id','anchor','collection','billing','fingerprint','delivery','payer_document','confirmed']
            ||$command['action']!=='CONFIRM_SHARED_WORKSPACE_FISCAL'||!self::uuid($command['command_id'])
            ||!is_int($command['anchor'])||$command['anchor']<1||!is_array($command['billing'])||!is_array($command['collection'])
            ||!is_string($command['fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$command['fingerprint'])||$command['confirmed']!==true)
            throw SifException::validation('Invalid original shared fiscal command');
        $collection=ManualLinkedSettlementPolicy::request($command['collection']);
        $bank=$collection['mode']==='TRANSFER';$payer=null;
        if($bank){
            $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
            $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
            if(!array_intersect($roles,array_filter($allowed))||!is_string($command['payer_document'])||strlen($command['payer_document'])>40)
                throw SifException::forbidden('Shared transfer requires reconciliation role and actual payer');
            $payer=SharedDeclaredPayerIdentityPolicy::classify($command['payer_document']);
        }elseif($collection!==['mode'=>'NONE']||$command['payer_document']!==null)
            throw SifException::validation('Shared preinvoice contains receipt data');
        $id=$command['command_id'];$anchor=$command['anchor'];$actor['request_id']=$id;
        $drafts=new ManualWorkspaceSharedFiscalDraft();
        $initial=$drafts->prepare($db,$web,$intra,$config,$actor,$anchor,$collection,$command['billing']);
        if(!hash_equals($command['fingerprint'],$initial['preview']['fingerprint']))
            throw SifException::conflict('Shared fiscal preview changed');
        if(($initial['preview']['recipient_compatible']??null)!==true)throw SifException::conflict('Issued shared recipient requires rectification');
        $delivery=ManualWorkspaceInvoiceMail::confirmSelection($initial['preview'],$command['delivery']);
        $scope=$initial['preview']['scope'];$ids=$scope['member_ids'];
        // CUR-010 root gate serializes cancellation of ANY original edition
        // with both the original dispatch and the economic/fiscal commit.
        $result=CourseCancellationIngressFence::withIdpag($db,$web,$scope['idpag'],
            function()use($db,$web,$intra,$config,$actor,$command,$collection,$bank,$payer,$id,$anchor,$drafts,$initial,$delivery,$scope,$ids):array{
            $rootKey='INTRANET|SHARED_WORKSPACE|'.$scope['kind'].'|'.$scope['idpag'];
            $key=$bank&&($initial['preview']['total']!==$scope['net']||$scope['paid']!=='0.00')
                ?$rootKey.'|RECEIPT:'.hash('sha256',$collection['reference']):$rootKey;
            $hash=$command['fingerprint'];
            $journal=['scope'=>$scope,'idempotency_key'=>$key,'mode'=>$collection['mode'],'delivery'=>$delivery,
                'collection_hash'=>(new PayloadIdempotencyValidator())->calculateHash($collection),'payer'=>$payer,
                'new_invoice_amount'=>$initial['preview']['total'],'collection_amount'=>$initial['preview']['collection_amount'],
                'prior_allocations'=>$initial['preview']['prior_allocations'],'recipient_identity'=>$initial['recipient_identity']];
            $events=new SifAuditEventRepository();
            $audit=static fn(string $action,string $result,array $changes)=>[
                'request_id'=>$id,'correlation_id'=>$id,'action'=>$action,'result'=>$result,'resource_type'=>self::RESOURCE,
                'resource_id'=>$id,'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN',
                'actor_id'=>$actor['actor_id'],'actor_role'=>$actor['invoice_before_payment_write_role'],
                'reason_code'=>'MANUAL_SHARED_FISCAL_WORKSPACE','after_hash'=>$hash,'changeset'=>$changes];
            $lock=function(PDO $tx)use($ids,$scope):void{
                SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$ids);
                foreach($ids as $member){
                    TransitionalProjectionIngress::assertNoForeignOwner($tx,$member);
                    // Old fully confirmed TPV receipts are admitted by the
                    // reconciled settlement observation; unresolved attempts are not.
                    $q=$tx->prepare("SELECT i.UUID_INTENT FROM redsys_payment_intent i WHERE (i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND i.SOURCE_ID=?) OR (i.IDPAG=? AND NOT EXISTS (
                        SELECT 1 FROM payment_transaction p WHERE BINARY p.DS_ORDER=BINARY i.DS_ORDER
                        AND p.IDPAG=i.IDPAG AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' AND p.METODE='REDSYS' AND i.SOURCE_TYPE=?) )
                        LIMIT 1 FOR UPDATE");
                    $q->execute([(string)$member,$scope['idpag'],$scope['kind']]);
                    if($q->fetchColumn()!==false)throw SifException::conflict('Unresolved shared TPV receipt');
                }
            };
            // Durable dispatch before any fiscal number. A lost ACK cannot be
            // replaced by a newly generated command for the same purchase.
            $runner=new TransactionRunner($db);
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw SifException::unavailable('Shared fiscal isolation missing');
            $runner->run(function(PDO $tx)use($lock,$drafts,$web,$intra,$config,$actor,$anchor,$collection,$command,$ids,$hash,$key,$id,$events,$audit,$journal):void{
                $lock($tx);
                $fresh=$drafts->prepare($tx,$web,$intra,$config,$actor,$anchor,$collection,$command['billing'],$ids);
                if(!hash_equals($hash,$fresh['preview']['fingerprint']))throw SifException::conflict('Shared dispatch changed');
                $q=$tx->prepare("SELECT a.RESOURCE_ID FROM sif_audit_event a WHERE a.RESOURCE_TYPE=? AND a.ACTION='DISPATCH' AND a.RESULT='REQUESTED'
                    AND (a.RESOURCE_ID=? OR JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.idempotency_key'))=?
                      OR (JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.scope.kind'))=?
                        AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.scope.idpag'))=?
                        AND NOT EXISTS (SELECT 1 FROM sif_audit_event d WHERE d.RESOURCE_TYPE=a.RESOURCE_TYPE
                          AND d.RESOURCE_ID=a.RESOURCE_ID AND d.REQUEST_ID=a.REQUEST_ID AND d.AFTER_HASH=a.AFTER_HASH
                          AND BINARY d.ACTOR_ID=BINARY a.ACTOR_ID AND d.ACTION='COMPLETE' AND d.RESULT='SUCCEEDED')))
                    LIMIT 2 FOR UPDATE");
                $q->execute([self::RESOURCE,$id,$key,$journal['scope']['kind'],(string)$journal['scope']['idpag']]);
                if($q->fetchColumn()!==false)throw SifException::conflict('Shared dispatch exists; use status');
                $events->append($tx,$audit('DISPATCH','REQUESTED',$journal));
            });
            $gateway=null;$attempt=null;
            if($bank){
                $paymentKey=ManualWorkspaceSharedCollection::PREFIX.$id;
                $context=(new PaymentAuditContextFactory())->build($config,$actor,['idempotency_key'=>$paymentKey,'correlation_id'=>$id],
                    'CREATE','INTRANET',ManualWorkspaceSharedCollection::REASON);
                $gateway=new PaymentActionGateway($db,$runner,new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator()));
                $attempt=$gateway->begin($context);
            }
            // begin() itself persists REQUESTED, so set isolation for the next
            // actual terminal transaction after that durable audit.
            if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                throw SifException::unavailable('Shared fiscal isolation missing for terminal');
            $terminal=function(PDO $tx)use($lock,$drafts,$web,$intra,$config,$actor,$anchor,$collection,$command,$ids,$hash,$key,$id,$events,$audit,$journal,$bank,$payer,$scope):array{
                $lock($tx);
                $rows=self::dispatch($tx,$actor,$id,true);
                if(count($rows)!==1||$rows[0]['AFTER_HASH']!==$hash||json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)!=$journal)
                    throw SifException::conflict('Shared original command lacks durable dispatch');
                $p=$drafts->prepare($tx,$web,$intra,$config,$actor,$anchor,$collection,$command['billing'],$ids);
                if(!hash_equals($hash,$p['preview']['fingerprint'])||ManualWorkspaceInvoiceMail::confirmSelection($p['preview'],$command['delivery'])!==$journal['delivery'])
                    throw SifException::conflict('Shared fiscal or mail preview changed');
                $native=$p['source_payload'];$snapshot=$p['fiscal_snapshot'];
                $uuids=new UuidGenerator();
                if($p['frozen']!==null){
                    $op=$p['frozen']['fiscal']['uuid_operation'];
                }elseif($scope['kind']==='PACK'){
                    $snapshot['billing']=$native['billing'];
                    $op=(new PackPaymentCommercialStager($uuids))->stage($tx,$snapshot,$scope['idpag'],$scope['net'],$actor['actor_id'])['uuid_operation'];
                }else{
                    $native['created_by']=$actor['actor_id'];
                    $op=(new GroupInvoiceCommercialStager($uuids))->stageAndEnrich($tx,$snapshot,$native,$scope['idpag'],true,'INTRANET')['uuid_operation'];
                }
                $locked=(new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($tx,$op,$scope['idpag']);
                if(!\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::canSelect($p['recipient_identity'],$p['original_identity'],$locked))
                    throw SifException::conflict('Shared recipient changed; rectification required');
                if($locked['recipient_identity']!==$p['recipient_identity']){
                    // Journaled in the same transaction as the first F1.
                    // Preserve historical commercial parties and receipt owner.
                    $events->append($tx,$audit('BIND_RECIPIENT','SUCCEEDED',[
                        'uuid_operation'=>$op,'scope'=>$scope,'identity'=>$p['recipient_identity']]));
                }
                $payload=$p['payload'];$payload['idempotency_key']=$key;$payload['uuid_operation']=$op;
                $payload['actor_type']='HUMAN';$payload['actor_role']=$actor['invoice_before_payment_write_role'];$payload['request_id']=$id;
                $confirmation=null;
                if(!$bank){
                    $payload['emesa_abans_cobrament']=1;$payload['uc004_invoice_before_payment']=1;
                    $payload['uc004_context']=['workspace_schema'=>'UC004_MANUAL_SHARED_V1','billing_mode'=>$command['billing']['mode'],
                        'billing_entity_id'=>$command['billing']['entity_id']??null,
                        'billing_country_source'=>'OPERATOR_DECLARED','billing_province_source'=>'OPERATOR_DECLARED','inscription_ids'=>$ids];
                    $confirmation=['actor_id'=>$actor['actor_id'],'actor_role'=>$actor['invoice_before_payment_write_role'],'request_id'=>$id];
                }
                $payments=new PaymentRepository($uuids,new PaymentStatusCalculator());
                $validator=new PaymentPayloadValidator();
                $issuer=new InvoiceService(new TransactionRunner($tx),new InvoicePayloadValidator(),new FiscalSequenceRepository(),
                    new InvoiceRepository($uuids,new HashCalculator()),$validator,$payments);
                $prior=$p['observation']['plan']['invoice_allocations'];
                $full=$payload['totals']['total']===$scope['net']&&$scope['paid']==='0.00'&&$prior===[];
                $settle=
                    function(PDO $owner,array $invoice)use($bank,$payer,$scope,$collection,$op,$actor,$payments,$validator,$prior):array{
                        if(!$bank)return $invoice;
                        $paymentService=new PaymentService(new TransactionRunner($owner),$validator,$payments);
                        $adapter=new ManualSharedIntranetReceiptAdapter(new BankReceiptPaymentService(new ManualPaymentInvoiceRepository(),$paymentService));
                        $r=$adapter->register($owner,['action'=>'ordered_shared','source_type'=>$scope['kind'],'uuid_operation'=>$op,
                            'idpag'=>$scope['idpag'],'external_receipt_type'=>'BANK_REFERENCE','external_receipt_id'=>$collection['reference'],
                            'amount'=>$collection['amount'],'movement_date'=>$collection['date'],'bank'=>$collection['bank'],
                            'invoice_uuids'=>[...array_column($prior,'uuid_factura'),$invoice['uuid_factura']],'recorded_payer'=>$payer],$actor);
                        if(($r['idempotency_reused']??null)!==false||!self::uuid($r['uuid_payment']??null))
                            throw SifException::conflict('Shared bank receipt is already registered');
                        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($owner,$r['uuid_payment']);
                        return $invoice+['uuid_payment'=>$r['uuid_payment']];
                    };
                $result=$full?$issuer->issueManualSharedFullInTransaction($tx,$config,$payload,$scope,$p['shares'],$confirmation,$settle)
                    :$issuer->issueManualSharedFractionInTransaction($tx,$config,$payload,$scope,$p['full_draft'],$settle);
                if($bank){
                    $receiptAudit=['command_id'=>$id,'scope'=>$scope,'uuid_operation'=>$op,'amount'=>$collection['amount'],
                        'bank'=>$collection['bank'],'date'=>$collection['date'],'reference_sha256'=>hash('sha256',$collection['reference']),
                        'payer'=>$payer,'allocations'=>[...$prior,['uuid_factura'=>$result['uuid_factura'],'amount'=>$payload['totals']['total']]]];
                    (new ManualWorkspaceSharedCollection())->verifyReceipt($tx,$result['uuid_payment'],$receiptAudit,true);
                    $result['payment_idempotency_key']=ManualWorkspaceSharedCollection::PREFIX.$id;
                    $result['payment_audit_changeset']=['manual_shared_workspace'=>$receiptAudit];
                }
                $members=[];foreach($p['snapshot']['items'] as $item)$members[(int)$item['inscription']['ID']]=$item['inscription'];
                $memberEvidence=\Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader::manualPackMembers($members);
                $events->append($tx,$audit('COMPLETE','SUCCEEDED',['uuid_factura'=>$result['uuid_factura'],
                    'uuid_payment'=>$result['uuid_payment']??null,'uuid_operation'=>$op,'scope'=>$scope,'member_evidence'=>$memberEvidence]));
                $fresh=$scope['kind']==='PACK'?(new \Prisma\Sif\Repository\LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$scope['idpag']):
                    (new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository())->loadCommercialByIdpag($web,$scope['idpag']);
                if($fresh!==$p['snapshot']||(new ManualInvoiceOriginalPricingReader())->readLockedShared($web,$tx,$anchor)!==$p['pricing'])
                    throw SifException::conflict('Shared WEB original quote changed before commit');
                return $result;
            };
            $result=$bank?$gateway->runStarted($attempt,$terminal):$runner->run($terminal);
            return $result;
            },$initial['snapshot']['items']);
        $link=null;
        if(!$bank&&InvoicePaymentLinkRuntime::enabled()){
            try{$link=(new InvoicePaymentLinkService())->publishAfterIssue($db,$web,$result['uuid_factura'],$actor['actor_id']);}
            catch(\Throwable $e){error_log('Shared invoice link postcommit '.get_class($e));$link=['state'=>'REVIEW_REQUIRED'];}
        }
        ManualWorkspaceInvoiceMail::continueCommitted($db,$config,$actor,'SHARED_FISCAL',$id,$result['uuid_factura']);
        $status=$this->status($db,$config,$actor,$id);
        if($link!==null)$status['invoice_payment_link']=$link;
        return $status;
    }

    public function recent(PDO $db,array $config,array $actor):array
    {
        $actor=self::authorize($db,$config,$actor);
        $q=$db->prepare("SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
            AND ACTION='DISPATCH' AND RESULT='REQUESTED' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
            AND SOURCE_CHANNEL='INTRANET' AND BINARY ACTOR_ID=BINARY ? ORDER BY ID DESC LIMIT 20");
        $q->execute([self::RESOURCE,$actor['actor_id']]);
        return array_map(fn($id)=>$this->status($db,$config,$actor,$id),$q->fetchAll(PDO::FETCH_COLUMN));
    }

    public function status(PDO $db,array $config,array $actor,string $id):array
    {
        $actor=self::authorize($db,$config,$actor);
        if(!self::uuid($id))throw SifException::validation('Invalid shared fiscal command ID');
        $unknown=['ok'=>true,'command_id'=>$id,'status'=>'SHARED_FISCAL_OUTCOME_UNCERTAIN','can_repeat'=>false];
        $dispatch=self::dispatch($db,$actor,$id);
        if(count($dispatch)!==1)return $unknown;
        $intent=json_decode($dispatch[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $q=$db->prepare("SELECT CHANGESET_JSON,AFTER_HASH FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND REQUEST_ID=?
            AND BINARY ACTOR_ID=BINARY ? AND ACTION='COMPLETE' AND RESULT='SUCCEEDED' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
            AND SOURCE_CHANNEL='INTRANET' LIMIT 2");
        $q->execute([self::RESOURCE,$id,$id,$actor['actor_id']]);$r=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($r)!==1||$r[0]['AFTER_HASH']!==$dispatch[0]['AFTER_HASH'])return $unknown;
        $done=json_decode($r[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($done['scope']??null)!==($intent['scope']??null)||!self::uuid($done['uuid_factura']??null))return $unknown;
        $f=$db->prepare("SELECT UUID_FACTURA,NUM_VISIBLE,TOTAL,ESTAT_COBRAMENT,EMESA_ABANS_COBRAMENT,BILLING_NOM_RAO,BILLING_NIF_CIF FROM factura
            WHERE UUID_FACTURA=? AND IDEMPOTENCY_KEY=? AND BINARY CREATED_BY=BINARY ? AND ESTAT_FACTURA='ISSUED' AND TIPUS_FACTURA='F1'
            AND EXISTS (SELECT 1 FROM factura_registres x WHERE x.UUID_FACTURA=factura.UUID_FACTURA AND x.TIPUS_REGISTRE='ALTA')");
        $f->execute([$done['uuid_factura'],$intent['idempotency_key'],$actor['actor_id']]);$invoice=$f->fetch(PDO::FETCH_ASSOC);
        $bank=($intent['mode']??null)==='TRANSFER';
        if(!is_array($invoice)||$invoice['TOTAL']!==($intent['new_invoice_amount']??$intent['scope']['net'])||(int)$invoice['EMESA_ABANS_COBRAMENT']!==($bank?0:1))return $unknown;
        // Older already committed commands have no separate identity field.
        // For new commands, recovery must attest the original chosen fiscal
        // receiver as well as the amount and payment. Never send a receipt
        // based on an ACK for a different fiscal identity.
        if(isset($intent['recipient_identity'])){
            try{
                $identity=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity([
                    'name'=>$invoice['BILLING_NOM_RAO'],'nif'=>$invoice['BILLING_NIF_CIF']]);
                if($identity!=$intent['recipient_identity'])return $unknown;
            }catch(SifException){return $unknown;}
        }
        if($bank){
            if(!self::uuid($done['uuid_payment']??null))return $unknown;
            $settlement=(new ManualWorkspaceSharedCollection())->status($db,$config,$actor,$id);
            if(($settlement['status']??null)!=='COLLECTION_COMMITTED'||($settlement['uuid_payment']??null)!==$done['uuid_payment']
                ||($settlement['amount']??null)!==($intent['collection_amount']??$invoice['TOTAL']))return $unknown;
            $actual=[];foreach($settlement['invoices'] as $row)$actual[$row['uuid_factura']]=$row['amount'];
            $expected=array_column($intent['prior_allocations']??[],'amount','uuid_factura');
            $expected[$invoice['UUID_FACTURA']]=$invoice['TOTAL'];ksort($expected);ksort($actual);
            if($actual!==$expected)return $unknown;
            $unknown['collection_amount']=$settlement['amount'];
            $unknown['invoices']=$settlement['invoices'];
            $unknown['web_projection_status']=$settlement['web_projection_status'];
            $unknown['postcommit_recovery_available']=$settlement['postcommit_recovery_available'];
        }elseif(($done['uuid_payment']??null)!==null)return $unknown;
        $document=['document_status'=>'PENDING_OR_REVIEW','pdf_document_id'=>null];
        try{$d=$db->prepare("SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1");
            $d->execute([$invoice['UUID_FACTURA']]);$document=ManualLinkedInvoiceResultReadModel::document($d->fetch(PDO::FETCH_ASSOC)?:null,$invoice['UUID_FACTURA']);}catch(\Throwable){}
        return array_replace($unknown,['status'=>'SHARED_FISCAL_COMMITTED','uuid_factura'=>$invoice['UUID_FACTURA'],'num_visible'=>$invoice['NUM_VISIBLE'],
            'amount'=>$invoice['TOTAL'],'uuid_payment'=>$done['uuid_payment'],'payment_registered'=>$bank,'payment_status'=>$invoice['ESTAT_COBRAMENT']],$document);
    }
}
