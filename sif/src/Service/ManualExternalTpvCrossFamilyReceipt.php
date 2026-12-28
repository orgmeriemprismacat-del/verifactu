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
            self::need(is_array($f)&&count($f)===2&&in_array($f['kind']??null,['PACK','GRUP','CURS','USOC_STUDENT','USOC_ENTITY','REGAL'],true)&&is_int($f['idpag']??null)&&$f['idpag']>0&&!isset($seen[($f['kind']==='REGAL'?'G:':'P:').$f['idpag']]));
            $seen[($f['kind']==='REGAL'?'G:':'P:').$f['idpag']]=true;
            if($f['kind']===$p['kind']&&$f['idpag']===$p['idpag'])$primary=true;
        }
        self::need(in_array($p['kind'],['PACK','GRUP'],true)&&$p['operation_reference']===self::reference($families)&&$primary&&isset($p['split']['M:'.$p['anchor']])&&array_sum($p['split'])===ManualLinkedSettlementPolicy::cents($p['amount']));
    }
    public static function reference(array $families):string
    {
        $keys=[];foreach($families as $f){self::need(is_array($f)&&in_array($f['kind']??null,['PACK','GRUP','CURS','USOC_STUDENT','USOC_ENTITY','REGAL'],true)&&is_int($f['idpag']??null)&&$f['idpag']>0);$keys[]=$f['kind'].':'.$f['idpag'];}
        sort($keys,SORT_STRING);$ref=implode('|',$keys);self::need(count($keys)>=2&&strlen($ref)<=80);return $ref;
    }
    public static function allowsInvoice(PDO $db,array $p,array $payload):bool
    {
        if(!self::requested($p))return false;
        foreach($p['billing']['families'] as $f)if(in_array($f['kind'],['PACK','GRUP'],true)&&$f['kind']===$payload['source_type']&&self::operation($db,$f)===$payload['uuid_operation'])return true;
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
            if($f['kind']==='REGAL')continue;
            if(in_array($f['kind'],['CURS','USOC_STUDENT','USOC_ENTITY'],true)){
                $rows=InvoicePaymentLinkService::rows($web,'SELECT ID,IDPAG,`ANY`,MES,CURS,TIPUS_INSC,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,DATA_BAIXA,A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions WHERE IDPAG=? LIMIT 2',[$f['idpag']]);
                self::need(count($rows)===1);$r=$rows[0];self::need(in_array($r['TIPUS_INSC'],[null,'','I'],true)&&in_array($r['INSC CURS'],['0','1','M'],true)&&in_array($r['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true));
                $isUsoc=$r['USOC_PAYMENT_MODEL']===UsocCheckoutModelPolicy::ENTITY_FINANCING;
                self::need(in_array($f['kind'],['USOC_STUDENT','USOC_ENTITY'],true)?($isUsoc&&(int)$r['TIPUS_DESC']===4&&(string)$r['VALID_DESC']==='1'):(!$isUsoc&&((int)$r['TIPUS_DESC']!==4||($r['USOC_PAYMENT_MODEL']===UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT&&(string)$r['VALID_DESC']==='1'))));
                $s=['items'=>[['inscription'=>$r]]];
            }else $s=$f['kind']==='PACK'?(new \Prisma\Sif\Repository\LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$f['idpag']):
                (new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository())->loadCommercialByIdpag($web,$f['idpag']);
            $out[$f['idpag']]=['family'=>$f,'snapshot'=>$s];
        }ksort($out,SORT_NUMERIC);return $out;
    }
    /** A CURS or funded USOC quota in a joint receipt must already be a
     * verified native V7 member; neither an amount nor a WEB reference
     * authorizes a new specialist invoice. */
    private static function nativeMember(PDO $db,PDO $web,array $local,array $snapshot,array $allMembers):array
    {
        $r=$snapshot['items'][0]['inscription'];$id=(int)$r['ID'];$key='M:'.$id;
        self::need(array_keys($local['split'])===[$key]);
        $rows=InvoicePaymentLinkService::rows($db,"SELECT DISTINCT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? ORDER BY UUID_FACTURA FOR UPDATE",[(string)$id]);
        $roots=[];foreach($rows as $row){$uuid=$row['UUID_FACTURA'];$targets=Uc004MultilineEconomicJournal::discover($db,$uuid);
            if($targets!==null&&isset($targets[$key]))$roots[$uuid]=$targets;}
        self::need(count($roots)===1);$uuid=array_key_first($roots);
        $a=(new Uc004MultilineEconomicJournal())->account($db,$uuid);
        self::need(array_diff(Uc004MultilinePaymentOwner::memberIds($a['targets']),$allMembers)===[]&&Uc004MultilineCommercialBinding::partitionFamily($db,$a)===null
            &&!isset(Uc004MultilineCommercialBinding::memberFamilies($db,$a)[$id])&&Uc004MultilineInvoiceLinkScope::document($a)===$uuid);
        Uc004MultilineWebProjection::assertSharedAcknowledged($db,$a);
        Uc004MultilineMemberAccount::assertMember($db,$a,$id,$local['idpag'],ManualLinkedSettlementPolicy::cents((string)$r['A_PAGAR']),ManualLinkedSettlementPolicy::cents((string)$r['PAGAMENT']));
        if($local['kind']==='USOC_STUDENT')Uc004MultilineUsocQuota::verify($db,$web,$a,$id,false);else Uc004MultilineUsocQuota::assertOrdinary($db,$a,$id);
        $split=Uc004MultilineEconomicPlan::charge($a['targets'],$a['state']['balances'],$a['state']['paid'],$local['split'][$key],$local['split']);
        InvoicePaymentReservationGuard::assertAvailable($db,$uuid);
        $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
        $nif=$doc['payload']['billing']['nif']??null;
        self::need(is_string($nif)&&FiscalRecipientIdentificationBoundary::toAeatIdentifier($doc['payload']['billing'])===['NIF'=>$nif]);
        $header=InvoicePaymentLinkService::one($db,'SELECT ESTAT_FACTURA,TIPUS_FACTURA,BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        self::need($header!==null&&$header['ESTAT_FACTURA']==='ISSUED'&&$header['TIPUS_FACTURA']==='F1'&&$header['BILLING_NIF_CIF']===$nif);
        return ['plan'=>['scope'=>['kind'=>$local['kind'],'uuid_factura'=>$uuid,'shared_idpag'=>$local['idpag'],'members'=>[['id_insc'=>$id]]],
            'allocations'=>[['uuid_factura'=>$uuid,'amount'=>$local['amount'],'allocation_type'=>'INVOICE_PAYMENT']],
            'multifiscal_recipients'=>[$uuid=>$nif],'new_invoices'=>[],
            'native_direct'=>['root'=>$uuid,'line'=>$a['course_line_id'],'split'=>$split,'snapshot_hash'=>$a['hash']]],
            'previews'=>[['action'=>'SETTLE_EXISTING','uuid_factura'=>$uuid,'recipient'=>'NIF:'.$nif,'total'=>$local['amount'],'billing'=>$doc['payload']['billing'],'lines'=>[],'mail_to'=>null,'fiscal_hash'=>$doc['record']['hash']]],
            'account'=>$a];
    }

    /** One proof explicitly distributes entity money without manufacturing
     * an enrollment lot. A gift ID is not a WEB IDPAG. */
    public static function separateEntityShares(array $families,array $split):array
    {
        $entities=[];foreach($families as $f){
            $prefix=match($f['kind']){'REGAL'=>'G:','USOC_ENTITY'=>'U:',default=>null};
            if($prefix===null)continue;$key=$prefix.$f['idpag'];$n=$split[$key]??null;
            self::need(is_int($n)&&$n>0&&!isset($entities[$key]));$entities[$key]=$n;unset($split[$key]);
        }
        foreach($split as $k=>$n)self::need(str_starts_with($k,'M:'));
        return [$split,$entities];
    }
    private static function giftLocks(PDO $db,array $ids,callable $run):array
    {
        if($ids===[])return $run();
        $id=array_shift($ids);return GiftInvoiceLinkScope::locked($db,$id,static fn()=>self::giftLocks($db,$ids,$run));
    }
    private static function entity(PDO $db,PDO $web,ManualExternalTpvFirstIssue $owner,array $f,int $cents,?array $snapshot):array
    {
        $gift=$f['kind']==='REGAL';$id=$gift?$f['idpag']:(int)$snapshot['items'][0]['inscription']['ID'];
        if($gift){
            $rows=InvoicePaymentLinkService::rows($db,"SELECT DISTINCT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? ORDER BY UUID_FACTURA FOR UPDATE",[(string)$id]);
            self::need(count($rows)===1);$uuid=$rows[0]['UUID_FACTURA'];
            $scope=ManualExternalTpvInvoiceReceipt::jointScope($db,$owner,static fn()=>GiftInvoiceLinkScope::readLocked($db,$web,$uuid,$id));
        }else{
            $case=InvoicePaymentLinkService::one($db,'SELECT * FROM usoc_financing_case WHERE ID_INSC=? AND IDPAG=? FOR UPDATE',[$id,$f['idpag']]);
            self::need($case!==null&&is_string($case['UUID_ENTITY_INVOICE']??null)&&$case['UUID_ENTITY_INVOICE']!=='');$uuid=$case['UUID_ENTITY_INVOICE'];
            $scope=UsocEntityInvoiceLinkScope::readLocked($db,$web,$uuid,$case);
        }
        self::need($scope['pending_cents']>=$cents&&$cents>0&&Uc004MultilineEconomicJournal::discover($db,$uuid)===null);
        InvoicePaymentReservationGuard::assertAvailable($db,$uuid);
        $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
        $nif=$doc['payload']['billing']['nif']??null;$header=InvoicePaymentLinkService::one($db,'SELECT ESTAT_FACTURA,TIPUS_FACTURA,BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        self::need(is_string($nif)&&FiscalRecipientIdentificationBoundary::toAeatIdentifier($doc['payload']['billing'])===['NIF'=>$nif]
            &&$header!==null&&$header['ESTAT_FACTURA']==='ISSUED'&&$header['TIPUS_FACTURA']==='F1'&&$header['BILLING_NIF_CIF']===$nif);
        $key=($gift?'G:':'U:').$f['idpag'];$scope['shared_idpag']=$f['idpag'];
        $amount=ManualLinkedSettlementPolicy::money($cents);
        return ['plan'=>['scope'=>$scope,'allocations'=>[['uuid_factura'=>$uuid,'amount'=>$amount,'allocation_type'=>'INVOICE_PAYMENT']],
            'multifiscal_recipients'=>[$uuid=>$nif],'new_invoices'=>[],'entity_direct'=>['root'=>$uuid,'key'=>$key,'cents'=>$cents]],
            'previews'=>[['action'=>'SETTLE_EXISTING','uuid_factura'=>$uuid,'recipient'=>'NIF:'.$nif,'total'=>$amount,'billing'=>$doc['payload']['billing'],'lines'=>[],'mail_to'=>null,'fiscal_hash'=>$doc['record']['hash']]]];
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
        [$memberSplit,$entitySplit]=self::separateEntityShares($p['billing']['families'],$p['split']);
        $entityIds=[];$giftIds=[];foreach($p['billing']['families'] as $f){if($f['kind']==='USOC_ENTITY')$entityIds[$f['idpag']]=true;elseif($f['kind']==='REGAL')$giftIds[]=$f['idpag'];}
        sort($giftIds,SORT_NUMERIC);$split=self::splitFamilies(array_diff_key($rosters,$entityIds),$memberSplit,ManualLinkedSettlementPolicy::money(ManualLinkedSettlementPolicy::cents($p['amount'])-array_sum($entitySplit)));
        return self::giftLocks($db,$giftIds,static fn()=>CourseCancellationIngressFence::withEditions($db,$editions,static function()use($db,$web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshots,$rosters,$members,$items,$split,$entitySplit,$giftIds):array{
            return TransitionalProjectionIngress::runOrdinaryScope($db,$web,$members,static function(callable $checkpoint)use($db,$web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshots,$rosters,$members,$items,$split,$entitySplit,$giftIds):array{
                $checkpoint();CourseCancellationIngressFence::assertMixedSharedRoster($db,$web,$rosters,$items);self::need(self::snapshots($web,$p)===$snapshots);
                return (new TransactionRunner($db))->run(static function(PDO $tx)use($web,$config,$actor,$p,$owner,$apply,$fingerprint,$snapshots,$rosters,$members,$items,$split,$entitySplit,$giftIds,$checkpoint):array{
                    SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$members);
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$members);
                    foreach($members as $id){TransitionalProjectionIngress::assertNoForeignOwner($tx,$id);
                        self::need(InvoicePaymentLinkService::rows($tx,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[(string)$id])===[]);}
                    $owner->assertUnclaimed($tx);$prepared=[];$previews=[];
                    foreach($snapshots as $pag=>$s){
                        $f=$s['family'];
                        if($f['kind']==='USOC_ENTITY'){
                            $a=self::entity($tx,$web,$owner,$f,$entitySplit['U:'.$pag],$s['snapshot']);
                            foreach($a['previews'] as $v)$previews[]=$v+['kind'=>$f['kind'],'idpag'=>$pag];$prepared[$pag]=$a;continue;
                        }
                        $local=$p;$local['kind']=$f['kind'];$local['idpag']=$pag;$local['split']=$split[$pag];
                        $local['amount']=ManualLinkedSettlementPolicy::money(array_sum($local['split']));
                        $primary=$pag===$p['idpag'];if(!$primary)$local['anchor']=(int)substr(array_key_first($local['split']),2);
                        if(in_array($f['kind'],['CURS','USOC_STUDENT'],true))$a=self::nativeMember($tx,$web,$local,$s['snapshot'],$members);
                        else{
                            $local['billing']=['mode'=>'MULTIFISCAL','uuid_operation'=>self::operation($tx,$f)];
                            $a=ManualExternalTpvMultifiscalReceipt::preparePartition($tx,$config,$actor,$local,$s['snapshot'],array_intersect_key($items,array_fill_keys($rosters[$pag],true)),$rosters[$pag],true,$primary);
                            foreach(array_keys($a['planned']['paid_before']) as $uuid){
                                $targets=Uc004MultilineEconomicJournal::discover($tx,$uuid);
                                if($targets===null)continue;
                                self::need(array_diff(Uc004MultilinePaymentOwner::memberIds($targets),$members)===[]);
                                $account=(new Uc004MultilineEconomicJournal())->account($tx,$uuid);
                                self::need(Uc004MultilineCommercialBinding::partitionFamily($tx,$account)===null&&Uc004MultilineInvoiceLinkScope::document($account)===$uuid);
                                Uc004MultilineWebProjection::assertSharedAcknowledged($tx,$account);
                            }
                        }
                        foreach($a['previews'] as $v)$previews[]=$v+['kind'=>$f['kind'],'idpag'=>$pag];$prepared[$pag]=$a;
                    }
                    foreach($giftIds as $gift){$a=self::entity($tx,$web,$owner,['kind'=>'REGAL','idpag'=>$gift],$entitySplit['G:'.$gift],null);
                        foreach($a['previews'] as $v)$previews[]=$v+['kind'=>'REGAL','gift_id'=>$gift];$prepared['G:'.$gift]=$a;}
                    $hash=(new PayloadIdempotencyValidator())->calculateHash([$p,$snapshots,$prepared]);
                    if(!$apply)return ['status'=>'ELIGIBLE','execution_available'=>$owner->enabled(),'fingerprint'=>$hash,'kind'=>'MIXED_SHARED','total'=>$p['amount'],'members'=>$p['split'],'partitions'=>$previews];
                    self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));$owner->assertOwner($tx);
                    $parts=[];$alloc=[];$recipients=[];$new=[];$anchor=null;
                    foreach($prepared as $pag=>$a){
                        if(isset($a['plan']['native_direct'])||isset($a['plan']['entity_direct'])){$x=['plan'=>$a['plan'],'recipients'=>$a['plan']['multifiscal_recipients'],'alloc'=>$a['plan']['allocations'],'newIds'=>[],'anchorInvoice'=>$a['plan']['scope']['uuid_factura']];}
                        else $x=ManualExternalTpvMultifiscalReceipt::materializePartition($tx,$config,$owner,$a);
                        foreach($x['recipients'] as $uuid=>$nif){if(isset($recipients[$uuid]))self::need($recipients[$uuid]===$nif&&Uc004MultilineEconomicJournal::discover($tx,$uuid)!==null);$recipients[$uuid]=$nif;}
                        $alloc=array_merge($alloc,$x['alloc']);$new=array_merge($new,$x['newIds']);
                        $parts[]=$x['plan'];if($pag===$p['idpag'])$anchor=$x['anchorInvoice'];
                    }
                    self::need(is_string($anchor)&&($recipients[$anchor]??null)===$p['recipient_nif']);
                    $plan=['scope'=>['kind'=>'MIXED_SHARED','uuid_factura'=>$anchor,'members'=>array_map(static fn($id)=>['id_insc'=>$id],$members)],
                        'allocations'=>self::aggregateAllocations($alloc),'idpag'=>null,'native'=>null,'targets'=>null,'payer'=>['type'=>$p['payer_type'],'ref'=>'DOC-SHA256:'.$p['payer_hash']],
                        'multifiscal_recipients'=>$recipients,'new_invoices'=>$new,'families'=>$parts];
                    self::assertPlan($plan,$p['amount'],$p['split']);
                    $svc=new PaymentService(new TransactionRunner($tx),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
                    $payment=ManualExternalTpvInvoiceReceipt::firstReceipt($tx,$owner,$anchor,$plan,static fn(array $command)=>Uc004MultilinePaymentOwner::registerJointExternalCharge($tx,$svc,$command,$parts,
                        static function(PDO $t,array $cmd,array $saved)use($parts,$p):void{
                            foreach($parts as $part){if(isset($part['native_direct'])||isset($part['entity_direct']))continue;$n=$part['native'];(new SharedReceiptFundPersistenceService())->persist($t,$saved['uuid_payment'],$p['ds_order'],$n['route'],$n['coverage'],$n['attributions'],$n['payer'],null,$part['scope']['uuid_operation']);}
                        }),static function(PDO $t,string $payment)use($parts,$web,$actor,$p):void{
                            foreach($parts as $part){
                                if(!isset($part['entity_direct']))continue;$scope=$part['scope'];
                                if($scope['kind']===GiftInvoiceLinkScope::KIND)GiftInvoiceLinkScope::completeExternal($t,$web,$scope,$payment,$p['ds_order'],$actor['actor_id']);
                                elseif($scope['kind']===UsocEntityInvoiceLinkScope::KIND){
                                    $m=$scope['members'][0];$case=(new UsocCaseReconciler(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator())))->reconcile($t,$m['id_insc'],$m['idpag']);
                                    self::need(($case['UUID_CASE']??null)===$scope['case_uuid']&&in_array($case['STATUS']??null,['ENTITY_PARTIAL','FINANCING_RECONCILED'],true));
                                }
                            }
                        });
                    self::need(self::snapshots($web,$p)===$snapshots);CourseCancellationIngressFence::assertMixedSharedRoster($tx,$web,$rosters,$items);$checkpoint();
                    return ['uuid_payment'=>$payment['uuid_payment'],'invoices'=>$new];
                });
            });
        }));
    }
    public static function aggregateAllocations(array $alloc):array
    {
        $totals=[];foreach($alloc as $a){$u=$a['uuid_factura']??null;$n=ManualLinkedSettlementPolicy::cents($a['amount']??null);
            self::need(is_string($u)&&$n>0&&($a['allocation_type']??null)==='INVOICE_PAYMENT');$totals[$u]=($totals[$u]??0)+$n;}
        ksort($totals,SORT_STRING);$out=[];foreach($totals as $u=>$n)$out[]=['uuid_factura'=>$u,'amount'=>ManualLinkedSettlementPolicy::money($n),'allocation_type'=>'INVOICE_PAYMENT'];return $out;
    }

    /** Custody verification on every read: disjoint documents, exact cents,
     * and no family claiming money that was allocated to another. */
    public static function assertPlan(array $plan,string $amount,array $split):void
    {
        self::need(($plan['scope']['kind']??null)==='MIXED_SHARED'&&($plan['idpag']??null)===null&&count($plan['families'])>=2);
        $global=[];$local=[];$seen=[];$members=[];$actualSplit=[];$recipientMap=[];$operations=[];
        foreach($plan['allocations'] as $a){self::need(!isset($global[$a['uuid_factura']]));$global[$a['uuid_factura']]=ManualLinkedSettlementPolicy::cents($a['amount']);}
        foreach($plan['families'] as $f){$s=$f['scope'];$pag=$s['shared_idpag'];$familyKey=($s['kind']===GiftInvoiceLinkScope::KIND?'G:':'P:').$pag;self::need(!isset($seen[$familyKey])&&in_array($s['kind'],['PACK','GRUP','CURS','USOC_STUDENT',UsocEntityInvoiceLinkScope::KIND,GiftInvoiceLinkScope::KIND],true));$seen[$familyKey]=true;
            $op=$s['uuid_operation']??($s['kind'].':'.$pag);self::need(!isset($operations[$op]));$operations[$op]=true;$familyMembers=[];
            foreach($s['members'] as $m){$id=$m['id_insc'];self::need(!isset($members[$id]));$members[$id]=true;$familyMembers[$id]=true;}
            foreach($f['multifiscal_recipients'] as $u=>$nif){if(isset($recipientMap[$u]))self::need($recipientMap[$u]===$nif);$recipientMap[$u]=$nif;}
            $attrib=[];
            if(isset($f['entity_direct'])){
                $d=$f['entity_direct'];$gift=$s['kind']===GiftInvoiceLinkScope::KIND;self::need(($gift||$s['kind']===UsocEntityInvoiceLinkScope::KIND)&&count($familyMembers)===($gift?0:1)&&$d['key']===($gift?'G:':'U:').$pag&&$d['root']===$s['uuid_factura']&&is_int($d['cents'])&&$d['cents']>0&&!isset($actualSplit[$d['key']]));
                $actualSplit[$d['key']]=$d['cents'];$attrib[$d['root']]=$d['cents'];
            }elseif(isset($f['native_direct'])){
                $d=$f['native_direct'];self::need(in_array($s['kind'],['CURS','USOC_STUDENT'],true)&&count($familyMembers)===1&&count($d['split'])===1);
                foreach($d['split'] as $k=>$n){$id=(int)substr($k,2);self::need($k==='M:'.$id&&isset($familyMembers[$id])&&is_int($n)&&$n>0&&!isset($actualSplit[$k]));$actualSplit[$k]=$n;$attrib[$d['root']]=$n;}
            }else{
                self::need(in_array($s['kind'],['PACK','GRUP'],true));
                foreach($f['native']['attributions'] as $a){$id=$a['id_insc'];$uuid=$a['uuid_factura'];$n=ManualLinkedSettlementPolicy::cents($a['amount']);self::need(isset($familyMembers[$id])&&$n>0);
                    $k='M:'.$id;$actualSplit[$k]=($actualSplit[$k]??0)+$n;$attrib[$uuid]=($attrib[$uuid]??0)+$n;}
            }
            ksort($attrib);$familyAmounts=[];
            $sum=0;foreach($f['allocations'] as $a){$uuid=$a['uuid_factura'];$n=ManualLinkedSettlementPolicy::cents($a['amount']);self::need($n>0&&!isset($familyAmounts[$uuid])&&isset($global[$uuid]));$local[$uuid]=($local[$uuid]??0)+$n;$familyAmounts[$uuid]=$n;$sum+=$n;}
            ksort($familyAmounts);self::need($attrib===$familyAmounts&&(!isset($f['native'])||$sum===ManualLinkedSettlementPolicy::cents($f['native']['route']['receipt_amount'])));
        }
        ksort($global);ksort($local);ksort($actualSplit);ksort($split);ksort($recipientMap);$globalRecipients=$plan['multifiscal_recipients'];ksort($globalRecipients);
        $globalMembers=array_column($plan['scope']['members'],'id_insc');sort($globalMembers,SORT_NUMERIC);$localMembers=array_keys($members);sort($localMembers,SORT_NUMERIC);
        self::need($global===$local&&$actualSplit===$split&&$recipientMap===$globalRecipients&&$globalMembers===$localMembers&&array_sum($global)===ManualLinkedSettlementPolicy::cents($amount));
    }
}
