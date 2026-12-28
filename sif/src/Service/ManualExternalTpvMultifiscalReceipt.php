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
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SharedRecipientScopeRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;

/** Historic external TPV only. An authenticated original fiscal line binding
 * is required for every participating enrollment. A cardholder is not a
 * fiscal recipient. Never use this terminal for a new WEB checkout. */
final class ManualExternalTpvMultifiscalReceipt
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('External multifiscal receipt requires exact original fiscal partitions');}
    private static function hash(array $data):string{return (new PayloadIdempotencyValidator())->calculateHash($data);}
    public static function requested(array $p):bool{return ($p['billing']['mode']??null)==='MULTIFISCAL';}
    public static function validate(array $p):void
    {
        if(!self::requested($p))return;
        self::need(in_array($p['kind'],['PACK','GRUP'],true)&&count($p['billing'])===2
            &&is_string($p['billing']['uuid_operation']??null)
            &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$p['billing']['uuid_operation'])===1
            &&count($p['split'])>=2);
    }
    /** The independent reviewed receipt split must match native numeric
     * enrollment priority across the entire obligation, not just one recipient. */
    public static function partition(array $lines,array $split,string $amount,bool $requireMultipleRecipients=true):array
    {
        $byId=[];foreach($lines as $l){
            $id=$l['id_insc']??null;
            self::need(is_int($id)&&$id>0&&!isset($byId[$id])&&is_string($l['recipient_key']??null)
                &&preg_match('/^NIF:[A-Z0-9]{9}$/D',$l['recipient_key'])===1);
            self::need(ManualLinkedSettlementPolicy::cents($l['pending_amount'])<=ManualLinkedSettlementPolicy::cents($l['net_amount']));
            $byId[$id]=$l;
        }
        ksort($byId,SORT_NUMERIC);$remaining=ManualLinkedSettlementPolicy::cents($amount);
        $expected=[];$out=[];
        foreach($byId as $id=>$l){
            $n=min($remaining,ManualLinkedSettlementPolicy::cents($l['pending_amount']));
            if($n===0)continue;
            $expected['M:'.$id]=$n;$remaining-=$n;
            $out[$l['recipient_key']][]=['line'=>$l,'amount'=>ManualLinkedSettlementPolicy::money($n)];
        }
        ksort($expected,SORT_STRING);ksort($split,SORT_STRING);ksort($out,SORT_STRING);
        self::need($remaining===0&&$expected===$split&&(!$requireMultipleRecipients||count($out)>=2));
        return $out;
    }

    /** A receipt pays existing unpaid fiscal line coverage first for each
     * enrollment, then materializes only the remaining, unbilled share.
     * Each original link is reconciled to the complete commercial snapshot.
     * No previous allocation may move to another invoice or recipient. */
    public static function coveragePlan(array $lines,array $invoices,array $split,string $amount,bool $requireMultipleRecipients=true):array
    {
        $parts=self::partition($lines,$split,$amount,$requireMultipleRecipients);
        $byId=[];$available=[];$seen=[];$previous=[];
        foreach($lines as $l)$byId[$l['id_insc']]=$l;
        foreach($invoices as $inv){
            $uuid=$inv['uuid_factura']??null;
            self::need(is_string($uuid)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)===1&&!isset($previous[$uuid]));
            $total=0;$paid=0;
            foreach($inv['links'] as $link){
                $id=$link['id_insc']??null;$l=$byId[$id]??null;$line=$link['invoice_line_id']??null;
                self::need(is_array($l)&&$l['uuid_line']===$link['uuid_line']&&$l['recipient_key']===$inv['recipient_key']
                    &&is_int($line)&&$line>0&&!isset($seen[$uuid.'/'.$id]));
                $seen[$uuid.'/'.$id]=true;
                $net=ManualLinkedSettlementPolicy::cents($link['linked_amount']);$used=ManualLinkedSettlementPolicy::cents($link['paid_before']);
                self::need($net>=0&&$used<=$net);
                $total+=$net;$paid+=$used;
                $available[$id][]=['uuid_factura'=>$uuid,'invoice_line_id'=>$line,'id_insc'=>$id,'recipient'=>$inv['recipient_key'],'total'=>$net,'paid'=>$used];
            }
            self::need($total===ManualLinkedSettlementPolicy::cents($inv['covered_amount'])&&$paid===ManualLinkedSettlementPolicy::cents($inv['allocated_before']));
            $previous[$uuid]=$inv['allocated_before'];
        }
        foreach($byId as $id=>$l){
            $net=ManualLinkedSettlementPolicy::cents($l['net_amount']);$covered=ManualLinkedSettlementPolicy::cents($l['covered_before']);
            $paid=ManualLinkedSettlementPolicy::cents($l['paid_before']);$pending=ManualLinkedSettlementPolicy::cents($l['pending_amount']);
            self::need($covered<=$net&&$paid<=$covered&&$pending===$net-$paid
                &&array_sum(array_column($available[$id]??[],'total'))===$covered&&array_sum(array_column($available[$id]??[],'paid'))===$paid);
            if(isset($available[$id]))usort($available[$id],static fn($a,$b)=>($a['invoice_line_id']<=>$b['invoice_line_id'])?:strcmp($a['uuid_factura'],$b['uuid_factura']));
        }
        $old=[];$new=[];
        foreach($parts as $key=>$items)foreach($items as $item){
            $l=$item['line'];$remaining=ManualLinkedSettlementPolicy::cents($item['amount']);
            foreach($available[$l['id_insc']]??[] as $r){
                $take=min($remaining,$r['total']-$r['paid']);
                if($take<=0)continue;
                $old[]=['uuid_factura'=>$r['uuid_factura'],'invoice_line_id'=>$r['invoice_line_id'],'id_insc'=>$r['id_insc'],
                    'recipient'=>$key,'amount'=>ManualLinkedSettlementPolicy::money($take)];
                $remaining-=$take;
            }
            if($remaining>0){
                self::need($remaining<=ManualLinkedSettlementPolicy::cents($l['net_amount'])-ManualLinkedSettlementPolicy::cents($l['covered_before']));
                $new[$key][]=['line'=>$l,'amount'=>ManualLinkedSettlementPolicy::money($remaining)];
            }
        }
        return ['existing'=>$old,'new'=>$new,'paid_before'=>$previous,'partitions'=>$parts];
    }

    /** An editable UI hint cannot choose a commercial identity. Resolve
     * only an unambiguous original operation; run() rechecks it under FLOW. */
    public static function discoverOperation(PDO $db,string $kind,int $idpag):string
    {
        self::need(in_array($kind,['PACK','GRUP'],true)&&$idpag>0);
        $source='IDPAG:'.$idpag;
        $rows=InvoicePaymentLinkService::rows($db,"SELECT UUID_OPERATION,SOURCE_ID FROM commercial_operation
            WHERE SOURCE_TYPE=? AND SOURCE_ID ".($kind==='PACK'?'LIKE ?':'= ?')."
            AND CLASSIFICATION='BILLABLE' AND STATUS NOT IN ('CANCELLED','VOID','REJECTED','REVIEW','EXPIRED','WITHDRAWN') LIMIT 2",
            [$kind==='PACK'?'PACK_PAYMENT':'GRUP_INVOICE',$kind==='PACK'?$source.'|PACK:%':$source]);
        self::need(count($rows)===1);
        $r=$rows[0];self::need($kind==='GRUP'?$r['SOURCE_ID']===$source:preg_match('/^'.preg_quote($source,'/').'\|PACK:[1-9][0-9]*$/D',$r['SOURCE_ID'])===1);
        return $r['UUID_OPERATION'];
    }

    private static function snapshot(PDO $web,array $p):array
    {
        return $p['kind']==='PACK'?(new \Prisma\Sif\Repository\LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$p['idpag']):
            (new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository())->loadCommercialByIdpag($web,$p['idpag']);
    }

    /** Preview only reads. Apply locks entire original family, confirms the
     * same preview, and calls the existing invoice/payment owners in one TX. */
    public static function run(PDO $db,PDO $web,array $config,array $actor,array $p,ManualExternalTpvFirstIssue $owner,bool $apply,?string $fingerprint):array
    {
        self::validate($p);$snapshot=self::snapshot($web,$p);$ids=[];
        foreach($snapshot['items'] as $i){$id=(int)$i['inscription']['ID'];self::need($id>0&&!isset($ids[$id]));$ids[$id]=$i;}
        self::need(isset($ids[$p['anchor']]));
        return CourseCancellationIngressFence::withIdpag($db,$web,$p['idpag'],function()use($db,$web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshot,$ids):array{
            return (new TransactionRunner($db))->run(function(PDO $tx)use($web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshot,$ids):array{
                $members=array_keys($ids);sort($members,SORT_NUMERIC);
                SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$members);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$members);
                foreach($members as $id){
                    TransitionalProjectionIngress::assertNoForeignOwner($tx,$id);
                    // UC088 binding can survive an authenticated decline or
                    // retirement. The complete native lockScope below verifies
                    // those intents, so don't blindly reject all retired orders.
                    self::need(InvoicePaymentLinkService::rows($tx,"SELECT UUID_INTENT FROM redsys_payment_intent
                        WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[(string)$id])===[]);

                }
                $owner->assertUnclaimed($tx);
                $prepared=self::preparePartition($tx,$config,$actor,$p,$snapshot,$ids,$members,false,true);
                extract($prepared,EXTR_SKIP);
                $hash=self::hash([$p,$scope['scope_sha256'],$snapshot,$planned,$payloads,$previews]);
                if(!$apply)return ['status'=>'ELIGIBLE','execution_available'=>$owner->enabled(),'fingerprint'=>$hash,'kind'=>$p['kind'],'total'=>$p['amount'],'members'=>$p['split'],'partitions'=>$previews];
                self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));
                $owner->assertOwner($tx);
                $materialized=self::materializePartition($tx,$config,$owner,$prepared);
                extract($materialized,EXTR_SKIP);
                $pv=new PaymentPayloadValidator();$paymentRepo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());$pr=$paymentRepo;
                $payment=ManualExternalTpvInvoiceReceipt::firstReceipt($tx,$owner,$anchorInvoice,$plan,
                    static function(array $command)use($tx,$pv,$pr,$p,$route,$coverage,$attributions,$payer,$operation):array{
                        $service=new PaymentService(new TransactionRunner($tx),$pv,$pr);
                        $persist=static function(PDO $connection,array $payload,array $saved)use($p,$route,$coverage,$attributions,$payer,$operation):void{
                            (new SharedReceiptFundPersistenceService())->persist($connection,$saved['uuid_payment'],$p['ds_order'],$route,$coverage,$attributions,$payer,null,$operation);
                        };
                        foreach($command['allocations'] as $a)if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($tx,$a['uuid_factura'])!==null)
                            return Uc004MultilinePaymentOwner::registerSharedCharge($tx,$service,$command,$attributions,$p['kind'],$operation,$persist);
                        return $service->registerPaymentInTransaction($tx,$command,$persist);
                    });
                self::need(self::snapshot($web,$p)===$snapshot);
                return ['uuid_payment'=>$payment['uuid_payment'],'invoices'=>$invoices];
            });
        },$snapshot['items']);
    }
    /** Same native scope, optionally part of an exact larger physical receipt. */
    public static function preparePartition(PDO $tx,array $config,array $actor,array $p,array $snapshot,array $ids,array $members,bool $cross,bool $primaryFamily):array
    {
                $operation=$p['billing']['uuid_operation'];
                $scope=(new SharedRecipientScopeRepository())->lockScope($tx,$operation,$p['idpag']);
                self::need($scope['source_type']===$p['kind']);
                $actual=array_column($scope['lines'],'id_insc');sort($actual,SORT_NUMERIC);
                self::need($actual===$members);
                $raw=[];foreach($scope['raw_lines'] as $line)$raw[$line['UUID_LINE']]=$line;
                if($p['kind']==='PACK')self::need($scope['source_id']==='IDPAG:'.$p['idpag'].'|PACK:'.(int)$snapshot['pack']['ID_PACK']);
                foreach($scope['lines'] as $l){
                    $w=$ids[$l['id_insc']]['inscription'];$origin=$raw[$l['uuid_line']]??null;
                    self::need(is_array($origin)&&$origin['PRODUCT_CODE']===(string)$w['CURS']
                        &&$origin['PRODUCT_EDITION']===(string)$w['ANY'].'/'.str_pad((string)$w['MES'],2,'0',STR_PAD_LEFT));

                    self::need(ManualLinkedSettlementPolicy::cents((string)$w['A_PAGAR'])===ManualLinkedSettlementPolicy::cents($l['net_amount'])
                        &&ManualLinkedSettlementPolicy::cents((string)$w['PAGAMENT'])===ManualLinkedSettlementPolicy::cents($l['paid_before']));
                }
                $planned=self::coveragePlan($scope['lines'],$scope['invoice_coverage'],$p['split'],$p['amount'],!$cross);
                $parts=$planned['partitions'];
                // Anchor is only the first recipient for legacy custody's
                // single UUID/NIF fields; the complete map is recorded in PLAN_JSON.
                $primary='NIF:'.$p['recipient_nif'];
                if($cross&&!$primaryFamily){foreach($parts as $key=>$items)if(in_array($p['anchor'],array_column(array_column($items,'line'),'id_insc'),true))$primary=$key;}
                self::need(isset($parts[$primary])&&in_array($p['anchor'],array_map(static fn($v)=>$v['line']['id_insc'],$parts[$primary]),true));
                $parts=[$primary=>$parts[$primary]]+$parts;
                $newParts=$planned['new'];if(isset($newParts[$primary]))$newParts=[$primary=>$newParts[$primary]]+$newParts;

                $parties=[];foreach($scope['parties'] as $party)if($party['PARTY_ROLE']==='BILLING_RECIPIENT')$parties[$party['PARTY_KEY']]=$party;
                $bindings=[];foreach($scope['bindings'] as $b)$bindings[$b['UUID_LINE']]=$b;
                $payloads=[];$previews=[];$day=InvoiceOperationDate::fromVerifiedManualAdvance($p['movement_date']);
                foreach($newParts as $key=>$rows){
                    $billing=null;$timing=[];$lines=[];$covered=[];$byLine=[];$sum=0;
                    foreach($rows as $item){
                        $l=$item['line'];$u=$l['uuid_line'];$b=$bindings[$u]??null;$party=$parties[$b['PARTY_KEY']??'']??null;
                        self::need(is_array($party)&&$party['NIF_CIF']===substr($key,4));
                        $f=json_decode($party['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                        self::need(($f['source']??null)==='UC088_AUTHENTICATED_CHECKOUT'&&($f['recipient_key']??null)===$key&&is_array($f['billing']??null));
                        self::need(FiscalRecipientIdentificationBoundary::toAeatIdentifier($f['billing'])===['NIF'=>substr($key,4)]);
                        self::need($billing===null||$billing===$f['billing']);$billing=$f['billing'];
                        $l['ordinal']=count($lines)+1;$lines[]=$l;$covered[$u]=$l['covered_before'];$byLine[$u]=$item['amount'];
                        $sum+=ManualLinkedSettlementPolicy::cents($item['amount']);
                        $start=InvoiceOperationDate::fromVerifiedManualAdvance($ids[$l['id_insc']]['course']['DATAI']);
                        $timing[Uc023ManualCommercialSnapshotProducer::classification($start,$day)]=true;
                    }
                    self::need(count($timing)===1);
                    $total=ManualLinkedSettlementPolicy::money($sum);
                    $built=(new SharedInstallmentFiscalLineBuilder())->build($lines,$covered,$byLine,$total,$key);
                    $source=$p['kind']==='GRUP'?$p['idpag']:(int)($snapshot['pack']['ID_PACK']??0);self::need($source>0);
                    $rel=[['source_type'=>$p['kind'],'source_id'=>$source,'idpag'=>$p['idpag'],'visible_alumne'=>$p['kind']==='PACK'?1:0]];
                    foreach($built['net_line_links'] as $link)$rel[]=['source_type'=>'INSCRIPCIO','source_id'=>$link['id_insc'],'idpag'=>$p['idpag'],'visible_alumne'=>$p['kind']==='PACK'?1:0];
                    $payload=['idempotency_key'=>'INTRANET|EXTERNAL_MULTIFISCAL|'.hash('sha256',ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']).'|'.($cross?$operation.'|':'').$key),
                        'series'=>'A','type'=>'F1','source_channel'=>'INTRANET','source_type'=>$p['kind'],'created_by'=>$actor['actor_id'],'actor_type'=>'HUMAN',
                        'uuid_operation'=>$operation,'billing'=>$billing,'totals'=>$built['totals'],'lines'=>$built['lines'],
                        'shared_net_line_links'=>$built['net_line_links'],'relations'=>$rel];
                    if(isset($timing['ADVANCE']))$payload['operation_date']=$day;
                    $payload['actor_role']=(new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor)['invoice_before_payment_write_role'];
                    $payload=(new InvoicePayloadValidator())->validate($payload);
                    (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
                    $draft=ManualWorkspaceInvoiceMail::draftPreviews($payload['billing'],$payload['lines'],$total,'Factura',ManualWorkspaceInvoiceMail::EXTERNAL_TPV_TEMPLATE);
                    self::need(isset($draft[$p['delivery']]));
                    $payloads[$key]=$payload;
                    $previews[]=['action'=>'ISSUE','recipient'=>$key,'total'=>$total,'billing'=>$payload['billing'],'lines'=>$payload['lines'],'mail_to'=>$draft[$p['delivery']]['to'],'mail_template_version'=>ManualWorkspaceInvoiceMail::EXTERNAL_TPV_TEMPLATE,'mail_preview'=>$draft[$p['delivery']]];
                }
                // Existing documents are previewed from the immutable ALTA,
                // never reconstructed or emailed as a newly issued invoice.
                $oldRecipients=[];$oldAmounts=[];
                foreach($planned['existing'] as $r){
                    $uuid=$r['uuid_factura'];$oldRecipients[$uuid]=$r['recipient'];
                    $oldAmounts[$uuid]=($oldAmounts[$uuid]??0)+ManualLinkedSettlementPolicy::cents($r['amount']);
                }
                foreach($oldRecipients as $uuid=>$key){
                    $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$uuid);
                    self::need(FiscalRecipientIdentificationBoundary::toAeatIdentifier($doc['payload']['billing'])===['NIF'=>substr($key,4)]);
                    $previews[]=['action'=>'SETTLE_EXISTING','uuid_factura'=>$uuid,'recipient'=>$key,'total'=>ManualLinkedSettlementPolicy::money($oldAmounts[$uuid]),
                        'billing'=>$doc['payload']['billing'],'lines'=>[],'mail_to'=>null,'fiscal_hash'=>$doc['record']['hash']];
                }
                return compact('p','scope','operation','members','planned','primary','newParts','payloads','previews','oldRecipients','oldAmounts','cross');
    }

    public static function materializePartition(PDO $tx,array $config,ManualExternalTpvFirstIssue $owner,array $prepared):array
    {
        extract($prepared,EXTR_SKIP);
                $u=new UuidGenerator();$pr=new PaymentRepository($u,new PaymentStatusCalculator());$pv=new PaymentPayloadValidator();
                $issuer=new InvoiceService(new TransactionRunner($tx),new InvoicePayloadValidator(),new FiscalSequenceRepository(),new InvoiceRepository($u,new HashCalculator()),$pv,$pr);
                $invoices=[];$recipients=[];$amounts=$oldAmounts;$paid=$planned['paid_before'];$newIds=[];$newByMember=[];
                foreach($oldRecipients as $uuid=>$key)$recipients[$uuid]=substr($key,4);
                foreach($payloads as $key=>$payload){
                    $f=$issuer->issueExternalMultifiscalPartition($tx,$config,$owner,$payload);
                    $uuid=$f['uuid_factura'];$invoices[]=$f;$recipients[$uuid]=substr($key,4);$newIds[]=$uuid;
                    $amounts[$uuid]=ManualLinkedSettlementPolicy::cents($payload['totals']['total']);$paid[$uuid]='0.00';
                    foreach($newParts[$key] as $r)$newByMember[$r['line']['id_insc']]=['uuid_factura'=>$uuid,'amount'=>$r['amount']];
                }
                $anchorInvoice=null;foreach($planned['existing'] as $r)if($r['id_insc']===$p['anchor']&&$r['recipient']===$primary){$anchorInvoice=$r['uuid_factura'];break;}
                $anchorInvoice??=$newByMember[$p['anchor']]['uuid_factura']??null;
                self::need(is_string($anchorInvoice)&&($recipients[$anchorInvoice]??null)===substr($primary,4));
                ksort($amounts,SORT_STRING);$amounts=[$anchorInvoice=>$amounts[$anchorInvoice]]+$amounts;
                $alloc=[];foreach($amounts as $uuid=>$cents)$alloc[]=['uuid_factura'=>$uuid,'amount'=>ManualLinkedSettlementPolicy::money($cents),'allocation_type'=>'INVOICE_PAYMENT'];
                // Read ALL prior fiscal rows, including fully paid invoices:
                // commercial priority uses their actual prior fund balances.
                $targets=[];foreach($paid as $uuid=>$previous)$targets[]=['uuid_factura'=>$uuid,'amount'=>ManualLinkedSettlementPolicy::money($amounts[$uuid]??0)];
                $coverage=(new SharedReceiptFundCoverageRepository())->lockForSettlement($tx,$operation,$targets,$paid,$cross)['rows'];
                $expected=[];foreach($planned['existing'] as $r)$expected[$r['uuid_factura'].'/'.$r['invoice_line_id'].'/'.$r['id_insc']]=$r['amount'];
                $payer=['type'=>$p['payer_type'],'ref'=>'DOC-SHA256:'.$p['payer_hash']];$attributions=[];$actualSplit=[];
                foreach($coverage as $r){
                    $id=$r['id_insc'];$k=$r['uuid_factura'].'/'.$r['invoice_line_id'].'/'.$id;
                    $n=$expected[$k]??null;
                    if(($newByMember[$id]['uuid_factura']??null)===$r['uuid_factura']){
                        self::need($n===null&&$r['paid_before']==='0.00'&&$r['total']===$newByMember[$id]['amount']);
                        $n=$newByMember[$id]['amount'];unset($newByMember[$id]);
                    }
                    if($n===null)continue;
                    unset($expected[$k]);
                    $actualSplit['M:'.$id]=($actualSplit['M:'.$id]??0)+ManualLinkedSettlementPolicy::cents($n);
                    $attributions[]=['uuid_factura'=>$r['uuid_factura'],'invoice_line_id'=>$r['invoice_line_id'],'id_insc'=>$id,'amount'=>$n,
                        'owner_type'=>$payer['type'],'owner_ref'=>$payer['ref'],'ownership_basis'=>'DIRECT','evidence_ref'=>'EXTERNAL_TPV|SHA256:'.self::hash($p)];
                }
                $split=$p['split'];ksort($split,SORT_STRING);ksort($actualSplit,SORT_STRING);self::need($split===$actualSplit&&$expected===[]&&$newByMember===[]);
                $route=['source_type'=>$p['kind'],'idpag'=>$p['idpag'],'receipt_reference'=>$p['ds_order'],'receipt_amount'=>$p['amount'],
                    'fiscal_recipient_key'=>'EXTERNAL_MULTIFISCAL','invoice_allocations'=>array_map(static fn($a)=>array_diff_key($a,['allocation_type'=>true]),$alloc),
                    'new_invoice_amount'=>null,'fiscal_action'=>'ISSUE_EXTERNAL_MULTIFISCAL_PARTITIONS'];
                (new SharedReceiptDistributionCoordinator())->verifyDistribution($route,$coverage,$attributions,$payer);
                (new SharedOrderedReceiptAttributionGuard())->assertConsistent($coverage,$attributions,$p['amount']);
                (new SharedOrderedReceiptCommercialGuard())->assertConsistent($scope['lines'],$coverage,$attributions,$p['amount']);
                $plan=['scope'=>['kind'=>$p['kind'],'uuid_factura'=>$anchorInvoice,'uuid_operation'=>$operation,'shared_idpag'=>$p['idpag'],
                    'members'=>array_map(static fn($id)=>['id_insc'=>$id],$members)],'allocations'=>$alloc,'idpag'=>$p['idpag'],
                    'native'=>['route'=>$route,'coverage'=>$coverage,'attributions'=>$attributions,'payer'=>$payer],'targets'=>null,'payer'=>$payer,
                    'multifiscal_recipients'=>$recipients,'new_invoices'=>$newIds];
                return compact('plan','anchorInvoice','invoices','alloc','newIds','recipients','route','coverage','attributions','payer','operation');
    }

}
