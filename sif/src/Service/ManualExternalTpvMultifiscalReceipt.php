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
    public static function partition(array $lines,array $split,string $amount):array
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
        self::need($remaining===0&&$expected===$split&&count($out)>=2);
        return $out;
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
                $operation=$p['billing']['uuid_operation'];
                $scope=(new SharedRecipientScopeRepository())->lockScope($tx,$operation,$p['idpag']);
                self::need($scope['source_type']===$p['kind']&&$scope['paid_before']==='0.00'&&$scope['payments']===[]&&$scope['invoice_coverage']===[]);
                $actual=array_column($scope['lines'],'id_insc');sort($actual,SORT_NUMERIC);
                self::need($actual===$members);
                $raw=[];foreach($scope['raw_lines'] as $line)$raw[$line['UUID_LINE']]=$line;
                if($p['kind']==='PACK')self::need($scope['source_id']==='IDPAG:'.$p['idpag'].'|PACK:'.(int)$snapshot['pack']['ID_PACK']);
                foreach($scope['lines'] as $l){
                    $w=$ids[$l['id_insc']]['inscription'];$origin=$raw[$l['uuid_line']]??null;
                    self::need(is_array($origin)&&$origin['PRODUCT_CODE']===(string)$w['CURS']
                        &&$origin['PRODUCT_EDITION']===(string)$w['ANY'].'/'.str_pad((string)$w['MES'],2,'0',STR_PAD_LEFT));

                    self::need(ManualLinkedSettlementPolicy::cents((string)$w['A_PAGAR'])===ManualLinkedSettlementPolicy::cents($l['net_amount'])
                        &&ManualLinkedSettlementPolicy::cents((string)$w['PAGAMENT'])===0);
                }
                $parts=self::partition($scope['lines'],$p['split'],$p['amount']);
                // Anchor is only the first recipient for legacy custody's
                // single UUID/NIF fields; the complete map is recorded in PLAN_JSON.
                $primary='NIF:'.$p['recipient_nif'];
                self::need(isset($parts[$primary])&&in_array($p['anchor'],array_map(static fn($v)=>$v['line']['id_insc'],$parts[$primary]),true));
                $parts=[$primary=>$parts[$primary]]+$parts;

                $parties=[];foreach($scope['parties'] as $party)if($party['PARTY_ROLE']==='BILLING_RECIPIENT')$parties[$party['PARTY_KEY']]=$party;
                $bindings=[];foreach($scope['bindings'] as $b)$bindings[$b['UUID_LINE']]=$b;
                $payloads=[];$previews=[];$day=InvoiceOperationDate::fromVerifiedManualAdvance($p['movement_date']);
                foreach($parts as $key=>$rows){
                    $billing=null;$timing=[];$lines=[];$covered=[];$byLine=[];$sum=0;
                    foreach($rows as $item){
                        $l=$item['line'];$u=$l['uuid_line'];$b=$bindings[$u]??null;$party=$parties[$b['PARTY_KEY']??'']??null;
                        self::need(is_array($party)&&$party['NIF_CIF']===substr($key,4));
                        $f=json_decode($party['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                        self::need(($f['source']??null)==='UC088_AUTHENTICATED_CHECKOUT'&&($f['recipient_key']??null)===$key&&is_array($f['billing']??null));
                        self::need(FiscalRecipientIdentificationBoundary::toAeatIdentifier($f['billing'])===['NIF'=>substr($key,4)]);
                        self::need($billing===null||$billing===$f['billing']);$billing=$f['billing'];
                        $l['ordinal']=count($lines)+1;$lines[]=$l;$covered[$u]='0.00';$byLine[$u]=$item['amount'];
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
                    $payload=['idempotency_key'=>'INTRANET|EXTERNAL_MULTIFISCAL|'.hash('sha256',ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']).'|'.$key),
                        'series'=>'A','type'=>'F1','source_channel'=>'INTRANET','source_type'=>$p['kind'],'created_by'=>$actor['actor_id'],'actor_type'=>'HUMAN',
                        'uuid_operation'=>$operation,'billing'=>$billing,'totals'=>$built['totals'],'lines'=>$built['lines'],
                        'shared_net_line_links'=>$built['net_line_links'],'relations'=>$rel];
                    if(isset($timing['ADVANCE']))$payload['operation_date']=$day;
                    $payload['actor_role']=(new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor)['invoice_before_payment_write_role'];
                    $payload=(new InvoicePayloadValidator())->validate($payload);
                    (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
                    $draft=ManualWorkspaceInvoiceMail::draftPreviews($payload['billing'],$payload['lines'],$total,'Factura','v6');
                    self::need(isset($draft[$p['delivery']]));
                    $payloads[$key]=$payload;
                    $previews[]=['recipient'=>$key,'total'=>$total,'billing'=>$payload['billing'],'lines'=>$payload['lines'],'mail_to'=>$draft[$p['delivery']]['to']];
                }
                $hash=self::hash([$p,$scope['scope_sha256'],$snapshot,$payloads,$previews]);
                if(!$apply)return ['status'=>'ELIGIBLE','execution_available'=>$owner->enabled(),'fingerprint'=>$hash,'kind'=>$p['kind'],'total'=>$p['amount'],'members'=>$p['split'],'partitions'=>$previews];
                self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));
                $owner->assertOwner($tx);
                $u=new UuidGenerator();$pr=new PaymentRepository($u,new PaymentStatusCalculator());$pv=new PaymentPayloadValidator();
                $issuer=new InvoiceService(new TransactionRunner($tx),new InvoicePayloadValidator(),new FiscalSequenceRepository(),new InvoiceRepository($u,new HashCalculator()),$pv,$pr);
                $invoices=[];$recipients=[];$alloc=[];$paid=[];
                foreach($payloads as $key=>$payload){
                    $f=$issuer->issueExternalMultifiscalPartition($tx,$config,$owner,$payload);
                    $uuid=$f['uuid_factura'];$invoices[]=$f;$recipients[$uuid]=substr($key,4);
                    $alloc[]=['uuid_factura'=>$uuid,'amount'=>$payload['totals']['total'],'allocation_type'=>'INVOICE_PAYMENT'];$paid[$uuid]='0.00';
                }
                $coverage=(new SharedReceiptFundCoverageRepository())->lockForSettlement($tx,$operation,$alloc,$paid)['rows'];
                $payer=['type'=>$p['payer_type'],'ref'=>'DOC-SHA256:'.$p['payer_hash']];$attributions=[];$actualSplit=[];
                foreach($coverage as $r){
                    $k='M:'.$r['id_insc'];self::need(!isset($actualSplit[$k])&&$r['paid_before']==='0.00');
                    $actualSplit[$k]=ManualLinkedSettlementPolicy::cents($r['total']);
                    $attributions[]=['uuid_factura'=>$r['uuid_factura'],'invoice_line_id'=>$r['invoice_line_id'],'id_insc'=>$r['id_insc'],'amount'=>$r['total'],
                        'owner_type'=>$payer['type'],'owner_ref'=>$payer['ref'],'ownership_basis'=>'DIRECT','evidence_ref'=>'EXTERNAL_TPV|SHA256:'.self::hash($p)];
                }
                $split=$p['split'];ksort($split,SORT_STRING);ksort($actualSplit,SORT_STRING);self::need($split===$actualSplit);
                $route=['source_type'=>$p['kind'],'idpag'=>$p['idpag'],'receipt_reference'=>$p['ds_order'],'receipt_amount'=>$p['amount'],
                    'fiscal_recipient_key'=>'EXTERNAL_MULTIFISCAL','invoice_allocations'=>array_map(static fn($a)=>array_diff_key($a,['allocation_type'=>true]),$alloc),
                    'new_invoice_amount'=>null,'fiscal_action'=>'ISSUE_EXTERNAL_MULTIFISCAL_PARTITIONS'];
                (new SharedReceiptDistributionCoordinator())->verifyDistribution($route,$coverage,$attributions,$payer);
                // partition() already checks complete commercial priority; the
                // persisted exact line shares are rechecked against its split.
                (new SharedOrderedReceiptAttributionGuard())->assertConsistent($coverage,$attributions,$p['amount']);
                $plan=['scope'=>['kind'=>$p['kind'],'uuid_factura'=>$invoices[0]['uuid_factura'],'uuid_operation'=>$operation,'shared_idpag'=>$p['idpag'],
                    'members'=>array_map(static fn($id)=>['id_insc'=>$id],$members)],'allocations'=>$alloc,'idpag'=>$p['idpag'],
                    'native'=>['route'=>$route,'coverage'=>$coverage,'attributions'=>$attributions,'payer'=>$payer],'targets'=>null,'payer'=>$payer,'multifiscal_recipients'=>$recipients];
                $payment=ManualExternalTpvInvoiceReceipt::firstReceipt($tx,$owner,$invoices[0]['uuid_factura'],$plan,
                    static function(array $command)use($tx,$pv,$pr,$p,$route,$coverage,$attributions,$payer,$operation):array{
                        return (new PaymentService(new TransactionRunner($tx),$pv,$pr))->registerPaymentInTransaction($tx,$command,
                            static function(PDO $connection,array $payload,array $saved)use($p,$route,$coverage,$attributions,$payer,$operation):void{
                                (new SharedReceiptFundPersistenceService())->persist($connection,$saved['uuid_payment'],$p['ds_order'],$route,$coverage,$attributions,$payer,null,$operation);
                            });
                    });
                self::need(self::snapshot($web,$p)===$snapshot);
                return ['uuid_payment'=>$payment['uuid_payment'],'invoices'=>$invoices];
            });
        },$snapshot['items']);
    }
}
