<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal;

/** One bank proof, disjoint frozen commercial families, one physical CHARGE.
 * Each family is planned by its existing native PACK/GRUP fiscal owner.
 * No combined IDPAG or synthetic bank notification is ever generated. */
final class ManualExternalTpvCrossFamilyReceipt
{
    public const MODE='CROSS_FAMILY';
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Cross-family receipt requires the complete independently verified partition');}
    public static function requested(array $p):bool{return ($p['billing']['mode']??null)===self::MODE;}
    public static function validate(array $p):void
    {
        if(!self::requested($p))return;
        $b=$p['billing'];$families=$b['families']??null;
        self::need(count($b)===2&&is_array($families)&&array_is_list($families)&&count($families)>=2&&count($families)<=20&&count($p['split'])>=2);
        $seen=[];$primary=false;
        foreach($families as $f){
            self::need(is_array($f)&&count($f)===2&&in_array($f['kind']??null,['PACK','GRUP'],true)&&is_int($f['idpag']??null)&&$f['idpag']>0&&!isset($seen[$f['idpag']]));
            $seen[$f['idpag']]=true;
            if($f['kind']===$p['kind']&&$f['idpag']===$p['idpag'])$primary=true;
        }
        self::need($p['operation_reference']===self::reference($families)&&$primary&&isset($p['split']['M:'.$p['anchor']])&&array_sum($p['split'])===ManualLinkedSettlementPolicy::cents($p['amount']));
    }
    public static function reference(array $families):string
    {
        $keys=[];foreach($families as $f){self::need(is_array($f)&&in_array($f['kind']??null,['PACK','GRUP'],true)&&is_int($f['idpag']??null)&&$f['idpag']>0);$keys[]=$f['kind'].':'.$f['idpag'];}
        sort($keys,SORT_STRING);$ref=implode('|',$keys);self::need(count($keys)>=2&&strlen($ref)<=80);return $ref;
    }
    public static function allowsInvoice(PDO $db,array $p,array $payload):bool
    {
        if(!self::requested($p))return false;
        foreach($p['billing']['families'] as $f)if($f['kind']===$payload['source_type']&&self::operation($db,$f)===$payload['uuid_operation'])return true;
        return false;
    }
    private static function operation(PDO $db,array $f):string
    {return ManualExternalTpvMultifiscalReceipt::discoverOperation($db,$f['kind'],$f['idpag']);}
    /** Exact distribution against the entire authoritative WEB roster, not
     * a list of independently editable fiscal invoice totals. */
    public static function splitFamilies(array $rosters,array $split,string $amount):array
    {
        $seen=[];$parts=[];
        foreach($rosters as $pag=>$ids){
            self::need(is_int($pag)&&$pag>0&&is_array($ids)&&$ids!==[]);
            foreach($ids as $id){self::need(is_int($id)&&$id>0&&!isset($seen[$id]));$seen[$id]=$pag;}
        }
        foreach($split as $key=>$n){
            self::need(is_string($key)&&preg_match('/^M:([1-9][0-9]*)$/D',$key,$m)===1&&isset($seen[(int)$m[1]])&&is_int($n)&&$n>0);
            $parts[$seen[(int)$m[1]]][$key]=$n;
        }
        self::need(count($parts)===count($rosters)&&array_sum(array_map('array_sum',$parts))===ManualLinkedSettlementPolicy::cents($amount));
        ksort($parts,SORT_NUMERIC);foreach($parts as &$v)ksort($v,SORT_STRING);unset($v);return $parts;
    }
    private static function snapshots(PDO $web,array $p):array
    {
        $out=[];foreach($p['billing']['families'] as $f){
            $s=$f['kind']==='PACK'?(new \Prisma\Sif\Repository\LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$f['idpag']):
                (new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository())->loadCommercialByIdpag($web,$f['idpag']);
            $out[$f['idpag']]=['family'=>$f,'snapshot'=>$s];
        }ksort($out,SORT_NUMERIC);return $out;
    }
    public static function run(PDO $db,PDO $web,array $config,array $actor,array $p,ManualExternalTpvFirstIssue $owner,bool $apply,?string $fingerprint):array
    {
        self::validate($p);$snapshots=self::snapshots($web,$p);$rosters=[];$editions=[];$items=[];
        foreach($snapshots as $pag=>$s){
            foreach($s['snapshot']['items'] as $item){$i=$item['inscription'];$id=(int)$i['ID'];
                self::need($id>0&&!isset($items[$id])&&(int)$i['IDPAG']===$pag);
                $items[$id]=$item;$rosters[$pag][]=$id;$editions[]=$i['ANY'].':'.$i['MES'].':'.$i['CURS'];}
            sort($rosters[$pag],SORT_NUMERIC);
        }
        $members=array_keys($items);sort($members,SORT_NUMERIC);self::need(count($members)<=256&&in_array($p['anchor'],$rosters[$p['idpag']]??[],true));
        $split=self::splitFamilies($rosters,$p['split'],$p['amount']);
        return CourseCancellationIngressFence::withEditions($db,$editions,static function()use($db,$web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshots,$rosters,$members,$items,$split):array{
            return TransitionalProjectionIngress::runOrdinaryScope($db,$web,$members,static function(callable $checkpoint)use($db,$web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshots,$rosters,$members,$items,$split):array{
                $checkpoint();CourseCancellationIngressFence::assertMixedSharedRoster($db,$web,$rosters,$items);self::need(self::snapshots($web,$p)===$snapshots);
                return (new TransactionRunner($db))->run(static function(PDO $tx)use($web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshots,$rosters,$members,$items,$split,$checkpoint):array{
                    SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$members);
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$members);
                    foreach($members as $id){TransitionalProjectionIngress::assertNoForeignOwner($tx,$id);
                        self::need(InvoicePaymentLinkService::rows($tx,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[(string)$id])===[]);}
                    $owner->assertUnclaimed($tx);$prepared=[];$previews=[];
                    foreach($snapshots as $pag=>$s){
                        $f=$s['family'];$local=$p;$local['kind']=$f['kind'];$local['idpag']=$pag;$local['split']=$split[$pag];
                        $local['amount']=ManualLinkedSettlementPolicy::money(array_sum($local['split']));
                        $local['billing']=['mode'=>'MULTIFISCAL','uuid_operation'=>self::operation($tx,$f)];
                        $primary=$pag===$p['idpag'];if(!$primary)$local['anchor']=(int)substr(array_key_first($local['split']),2);
                        $a=ManualExternalTpvMultifiscalReceipt::preparePartition($tx,$config,$actor,$local,$s['snapshot'],array_intersect_key($items,array_fill_keys($rosters[$pag],true)),$rosters[$pag],true,$primary);
                        // V7 native journals have separate payment event owners;
                        // until joint owner supports them do not allocate to them.
                        foreach(array_keys($a['planned']['paid_before']) as $uuid)self::need(Uc004MultilineEconomicJournal::discover($tx,$uuid)===null);
                        foreach($a['previews'] as $v)$previews[]=$v+['kind'=>$f['kind'],'idpag'=>$pag];$prepared[$pag]=$a;
                    }
                    $hash=(new PayloadIdempotencyValidator())->calculateHash([$p,$snapshots,$prepared]);
                    if(!$apply)return ['status'=>'ELIGIBLE','execution_available'=>$owner->enabled(),'fingerprint'=>$hash,'kind'=>'MIXED_SHARED','total'=>$p['amount'],'members'=>$p['split'],'partitions'=>$previews];
                    self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));$owner->assertOwner($tx);
                    $parts=[];$alloc=[];$recipients=[];$new=[];$anchor=null;
                    foreach($prepared as $pag=>$a){
                        $x=ManualExternalTpvMultifiscalReceipt::materializePartition($tx,$config,$owner,$a);
                        self::need(array_intersect_key($recipients,$x['recipients'])===[]);
                        $recipients+=$x['recipients'];$alloc=array_merge($alloc,$x['alloc']);$new=array_merge($new,$x['newIds']);
                        $parts[]=$x['plan'];if($pag===$p['idpag'])$anchor=$x['anchorInvoice'];
                    }
                    self::need(is_string($anchor)&&($recipients[$anchor]??null)===$p['recipient_nif']);
                    $plan=['scope'=>['kind'=>'MIXED_SHARED','uuid_factura'=>$anchor,'members'=>array_map(static fn($id)=>['id_insc'=>$id],$members)],
                        'allocations'=>$alloc,'idpag'=>null,'native'=>null,'targets'=>null,'payer'=>['type'=>$p['payer_type'],'ref'=>'DOC-SHA256:'.$p['payer_hash']],
                        'multifiscal_recipients'=>$recipients,'new_invoices'=>$new,'families'=>$parts];
                    self::assertPlan($plan,$p['amount'],$p['split']);
                    $svc=new PaymentService(new TransactionRunner($tx),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
                    $payment=ManualExternalTpvInvoiceReceipt::firstReceipt($tx,$owner,$anchor,$plan,static fn(array $command)=>$svc->registerPaymentInTransaction($tx,$command,
                        static function(PDO $t,array $cmd,array $saved)use($parts,$p):void{
                            foreach($parts as $part){$n=$part['native'];(new SharedReceiptFundPersistenceService())->persist($t,$saved['uuid_payment'],$p['ds_order'],$n['route'],$n['coverage'],$n['attributions'],$n['payer'],null,$part['scope']['uuid_operation']);}
                            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($t,$saved['uuid_payment']);
                        }));
                    self::need(self::snapshots($web,$p)===$snapshots);CourseCancellationIngressFence::assertMixedSharedRoster($tx,$web,$rosters,$items);$checkpoint();
                    return ['uuid_payment'=>$payment['uuid_payment'],'invoices'=>$new];
                });
            });
        });
    }
    /** Custody verification on every read: disjoint documents, exact cents,
     * and no family claiming money that was allocated to another. */
    public static function assertPlan(array $plan,string $amount,array $split):void
    {
        self::need(($plan['scope']['kind']??null)==='MIXED_SHARED'&&($plan['idpag']??null)===null&&count($plan['families'])>=2);
        $global=[];$local=[];$seen=[];$members=[];$actualSplit=[];$recipientMap=[];$operations=[];
        foreach($plan['allocations'] as $a){self::need(!isset($global[$a['uuid_factura']]));$global[$a['uuid_factura']]=ManualLinkedSettlementPolicy::cents($a['amount']);}
        foreach($plan['families'] as $f){$s=$f['scope'];$pag=$s['shared_idpag'];self::need(!isset($seen[$pag])&&in_array($s['kind'],['PACK','GRUP'],true));$seen[$pag]=true;
            $op=$s['uuid_operation'];self::need(!isset($operations[$op]));$operations[$op]=true;$familyMembers=[];
            foreach($s['members'] as $m){$id=$m['id_insc'];self::need(!isset($members[$id]));$members[$id]=true;$familyMembers[$id]=true;}
            self::need(array_intersect_key($recipientMap,$f['multifiscal_recipients'])===[]);$recipientMap+=$f['multifiscal_recipients'];
            $attrib=[];
            foreach($f['native']['attributions'] as $a){$id=$a['id_insc'];$uuid=$a['uuid_factura'];$n=ManualLinkedSettlementPolicy::cents($a['amount']);self::need(isset($familyMembers[$id])&&$n>0);
                $k='M:'.$id;$actualSplit[$k]=($actualSplit[$k]??0)+$n;$attrib[$uuid]=($attrib[$uuid]??0)+$n;}
            ksort($attrib);$familyAmounts=[];
            $sum=0;foreach($f['allocations'] as $a){$uuid=$a['uuid_factura'];$n=ManualLinkedSettlementPolicy::cents($a['amount']);self::need($n>0&&!isset($local[$uuid])&&($global[$uuid]??null)===$n);$local[$uuid]=$n;$familyAmounts[$uuid]=$n;$sum+=$n;}
            ksort($familyAmounts);self::need($attrib===$familyAmounts&&$sum===ManualLinkedSettlementPolicy::cents($f['native']['route']['receipt_amount']));
        }
        ksort($global);ksort($local);ksort($actualSplit);ksort($split);ksort($recipientMap);$globalRecipients=$plan['multifiscal_recipients'];ksort($globalRecipients);
        $globalMembers=array_column($plan['scope']['members'],'id_insc');sort($globalMembers,SORT_NUMERIC);$localMembers=array_keys($members);sort($localMembers,SORT_NUMERIC);
        self::need($global===$local&&$actualSplit===$split&&$recipientMap===$globalRecipients&&$globalMembers===$localMembers&&array_sum($global)===ManualLinkedSettlementPolicy::cents($amount));
    }
}
