<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\{PaymentRepository,InvoiceDocumentSnapshotRepository,SifAuditEventRepository,Uc004MultilineEconomicJournal,HistoricalFundFiscalLinkRepository};

/** Repair a materialized fiscal allocation vector, not the physical CHARGE
 * or any fund lot. Original evidence must already identify every destination.
 * Audit the complete old projection before replacing any active rows. */
final class ManualComplexMigratedAllocationCorrection
{
    private const RESOURCE='MIGRATED_ALLOCATION_VECTOR_CORRECTION';
    private static function need(bool $ok):void{if(!$ok)throw SifException::conflict('Original historical allocation vector requires independently verified reconciliation');}
    private static function rows(PDO $db,string $sql,array $args):array{return ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);}
    private static function cents(mixed $v):int{return ManualLinkedSettlementPolicy::cents($v);}
    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}
    private static function find(PDO $db,string $order,bool $lock):array
    {
        $args=ctype_digit($order)?ManualIndependentHistoricalAuthorization::aliases($order):[strtoupper($order)];
        $expr=ctype_digit($order)?'DS_ORDER IN ('.implode(',',array_fill(0,count($args),'?')).')':'UPPER(DS_ORDER)=?';
        $r=self::rows($db,'SELECT * FROM payment_transaction WHERE '.$expr.' LIMIT 2'.($lock?' FOR UPDATE':''),$args);
        self::need(count($r)===1&&$r[0]['SOURCE_CHANNEL']==='MIGRACIO'&&$r[0]['METODE']==='REDSYS'&&$r[0]['TIPUS_MOVIMENT']==='CHARGE'
            &&$r[0]['ESTAT']==='CONFIRMED'&&preg_match('/^[a-f0-9]{64}$/D',(string)$r[0]['PAYLOAD_HASH'])===1);
        return $r[0];
    }
    public static function candidate(PDO $db,string $order):bool
    {
        $p=self::find($db,$order,false);$u=$p['UUID_PAYMENT'];
        $prior=self::rows($db,'SELECT ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? LIMIT 1',[self::RESOURCE,$u]);
        $a=self::rows($db,'SELECT ID,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 2',[$u]);
        $l=self::rows($db,'SELECT UUID_MOVEMENT,IMPORT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 2',[$u]);
        return $prior!==[]||$p['IDPAG']===null||count($a)!==1||count($l)!==1||$a[0]['IMPORT_ASSIGNAT']!==$p['IMPORT']||$l[0]['IMPORT']!==$p['IMPORT'];
    }
    /** The vector is derived exclusively from original fiscal pointers. The
     * operator cannot choose a destination or rewrite economic ownership. */
    public static function vector(array $payment,array $allocations,array $lots,int $anchor):array
    {
        $u=$payment['UUID_PAYMENT']??null;$total=self::cents($payment['IMPORT']??null);
        self::need(is_string($u)&&$total>0&&($payment['SOURCE_CHANNEL']??null)==='MIGRACIO'&&($payment['METODE']??null)==='REDSYS'
            &&($payment['ESTAT']??null)==='CONFIRMED'&&($payment['TIPUS_MOVIMENT']??null)==='CHARGE'&&$allocations!==[]&&$lots!==[]);
        $before=[];$after=[];$members=[];$lineTotals=[];$seen=[];$rowIds=[];
        foreach($allocations as $a){$f=$a['UUID_FACTURA']??null;$n=self::cents($a['IMPORT_ASSIGNAT']??null);$id=(int)($a['ID']??0);
            self::need(HistoricalFundFiscalLinkRepository::uuid($f)&&$n>0&&$id>0&&!isset($rowIds[$id])&&($a['UUID_PAYMENT']??null)===$u&&($a['TIPUS_ASSIGNACIO']??null)==='INVOICE_PAYMENT');
            $rowIds[$id]=true;$before[$f]=($before[$f]??0)+$n;
        }
        foreach($lots as $l){$f=$l['UUID_FACTURA']??null;$id=(int)($l['ID_INSC_DESTI']??0);$line=(int)($l['ID_FACTURA_LINIA']??0);$n=self::cents($l['IMPORT']??null);$lot=$l['UUID_MOVEMENT']??null;
            self::need(HistoricalFundFiscalLinkRepository::uuid($f)&&HistoricalFundFiscalLinkRepository::uuid($lot)&&!isset($seen[$lot])&&$line>0&&$id>0&&$n>0
                &&($l['UUID_PAYMENT']??null)===$u&&($l['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION'&&($l['CURRENCY']??null)==='EUR'
                &&($l['ID_INSC_ORIGEN']??null)===null&&($l['UUID_CREDIT']??null)===null&&($l['REVERSES_UUID_MOVEMENT']??null)===null&&($l['UUID_OPERATION']??null)===null);
            $seen[$lot]=true;$members[$id]=($members[$id]??0)+$n;$after[$f]=($after[$f]??0)+$n;$lineTotals[$line]=($lineTotals[$line]??0)+$n;
        }
        ksort($before);ksort($after);ksort($members,SORT_NUMERIC);ksort($lineTotals,SORT_NUMERIC);
        self::need(isset($members[$anchor])&&array_sum($after)===$total&&array_sum($before)<=$total);
        return compact('before','after','members','lineTotals');
    }
    private static function web(PDO $web,array $ids):array
    {
        $r=[];foreach($ids as $id){$w=self::rows($web,'SELECT ID,IDPAG,TIPUS_INSC,DNI,TIPUS_DESC,USOC_PAYMENT_MODEL,CAST(PAGAMENT AS CHAR) AS PAID,CAST(A_PAGAR AS CHAR) AS NET,FACTURA_RELACIONADA,`ANY`,MES,CURS,DATA_BAIXA,`INSC CURS` AS STATE FROM inscripcions WHERE ID=?',[$id]);
            self::need(count($w)===1&&$w[0]['TIPUS_INSC']==='I'&&(int)$w[0]['IDPAG']>0&&(int)$w[0]['TIPUS_DESC']!==4&&trim((string)$w[0]['USOC_PAYMENT_MODEL'])===''
                &&in_array((string)$w[0]['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)&&in_array((string)$w[0]['STATE'],['0','1','M'],true));
            $f=self::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2',[(int)$w[0]['IDPAG']]);self::need(count($f)===1&&(int)$f[0]['ID']===$id);$r[$id]=$w[0];
        }return $r;
    }
    private static function lots(PDO $db,string $u,bool $lock):array
    {return self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 501'.($lock?' FOR UPDATE':''),[$u]);}
    private static function rowsForPayment(PDO $db,string $u):array
    {return self::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 501 FOR UPDATE',[$u]);}
    public static function assertPreservedLeg(string $invoice,array $vector,array $rows):void
    {
        $n=$vector['after'][$invoice]??0;
        self::need($n>0&&($vector['before'][$invoice]??0)===$n&&count($rows)===1
            &&($rows[0]['UUID_FACTURA']??null)===$invoice&&self::cents($rows[0]['IMPORT_ASSIGNAT']??null)===$n);
    }
    private static function status(array $header,int $n,array $p):array
    {
        $calc=new PaymentStatusCalculator();$state=$calc->calculate($header['TOTAL'],ManualLinkedSettlementPolicy::money($n),'0.00');
        return [$state,$state==='PAID'?$p['DATA_MOVIMENT']:null];
    }
    public static function run(PDO $db,PDO $web,array $cfg,array $actor,int $anchor,string $order,bool $apply,?string $fingerprint):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);ManualLinkedCollectionCommand::authorize($db,$cfg,$actor,false);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));$allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($cfg['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed)))throw SifException::forbidden('Historical receipt reconciliation role required');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');TransitionalBusinessRuntime::assertDatabase($web,'web');
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()||($apply&&!ManualWorkspaceHistoricalReceiptCommand::enabled($cfg)))throw SifException::unavailable('Historical vector correction disabled');
        $alias=ManualExternalTpvReceipt::acquireAliasLock($db,$order);
        try{$lock=RedsysOrderCriticalSection::acquire($db,$order);try{
            $p=self::find($db,$order,false);$u=$p['UUID_PAYMENT'];$lots=self::lots($db,$u,false);
            $ids=array_values(array_unique(array_map('intval',array_column($lots,'ID_INSC_DESTI'))));sort($ids,SORT_NUMERIC);self::need($ids!==[]&&count($ids)<=200&&in_array($anchor,$ids,true));
            $w=self::web($web,$ids);$pags=array_map('intval',array_column($w,'IDPAG'));
            self::need(count($pags)===count(array_unique($pags))&&($p['IDPAG']===null||(count($pags)===1&&(int)$p['IDPAG']===$pags[0])));
            $execute=static function(?callable $checkpoint=null)use($db,$web,$cfg,$actor,$anchor,$order,$apply,$fingerprint,$p,$u,$lots,$ids,$w,$pags):array{
                return (new TransactionRunner($db))->run(static function(PDO $tx)use($web,$cfg,$actor,$anchor,$order,$apply,$fingerprint,$p,$u,$lots,$ids,$w,$pags,$checkpoint):array{
                    SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);(new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$ids);
                    foreach($ids as $id){TransitionalProjectionIngress::assertNoForeignOwner($tx,$id);Uc023ManualCommercialSnapshotProducer::assertNoIntent($tx,$id,(int)$w[$id]['IDPAG'],true);}
                    self::need(self::find($tx,$order,true)===$p&&self::lots($tx,$u,true)===$lots&&self::web($web,$ids)===$w);
                    $a=self::rowsForPayment($tx,$u);$v=self::vector($p,$a,$lots,$anchor);
                    $prior=self::rows($tx,"SELECT ACTOR_ID,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION='CORRECT_VECTOR' AND RESULT='SUCCEEDED' LIMIT 2 FOR UPDATE",[self::RESOURCE,$u]);
                    if($prior!==[]){self::need(count($prior)===1&&$prior[0]['ACTOR_ID']===$actor['actor_id']);$j=json_decode($prior[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
                        self::need($j['payment_hash']===$p['PAYLOAD_HASH']&&self::hash($j['after_rows'])===self::hash($a)&&$j['lots_hash']===self::hash($lots)&&(!$apply||is_string($fingerprint)&&hash_equals($j['fingerprint'],$fingerprint)));
                        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$u);return ['ok'=>true,'status'=>'CORRECTION_COMMITTED','uuid_payment'=>$u,'invoices'=>$j['invoices']];}
                    self::need($v['before']!==$v['after']); // additive-only recovery has its own owner
                    $incompatible=false;foreach($v['before'] as $f=>$n)if($n>($v['after'][$f]??0))$incompatible=true;self::need($incompatible);
                    $claim=self::rows($tx,"SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_TYPE='DS_ORDER' AND RECEIPT_VALUE=? FOR UPDATE",[$p['DS_ORDER']]);self::need($claim===[['UUID_PAYMENT'=>$u]]);
                    $found=(new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()))->findByExternalReceipt($tx,array_filter(['ds_order'=>$p['DS_ORDER'],'provider_ref'=>$p['PROVIDER_REF'],'reference'=>$p['REFERENCIA_BANCARIA']],static fn($x)=>is_string($x)&&$x!==''),true);
                    self::need($found!==null&&$found['UUID_PAYMENT']===$u);ManualExternalTpvReceipt::assertNoLateBankEvidence($tx,$p['DS_ORDER']);ManualExternalTpvReceipt::assertNotReserved($tx,$p['DS_ORDER'],is_string($p['REFERENCIA_BANCARIA'])&&$p['REFERENCIA_BANCARIA']!==''?$p['REFERENCIA_BANCARIA']:null);
                    // A receipt can contain both consumed and untouched legs.
                    // Preserve the entire original allocation row, its fiscal
                    // status and every descendant of a consumed member. Only
                    // independently unused legs may be repaired.
                    $protected=[];$history=[];
                    foreach($ids as $id){$all=self::rows($tx,'SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? ORDER BY ID FOR UPDATE',[$id,$id]);
                        self::need($all!==[]);$history['member:'.$id]=$all;
                        if(array_unique(array_column($all,'UUID_PAYMENT'))!==[$u])$protected[$id]=true;
                    }
                    foreach($lots as $lot){$m=$lot['UUID_MOVEMENT'];$id=(int)$lot['ID_INSC_DESTI'];
                        $edges=self::rows($tx,'SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? OR UUID_SOURCE_MOVEMENT=? ORDER BY ID FOR UPDATE',[$m,$m]);
                        $reverse=self::rows($tx,'SELECT * FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? ORDER BY ID FOR UPDATE',[$m]);
                        $history['edges:'.$m]=$edges;$history['reverse:'.$m]=$reverse;
                        if($edges!==[]||$reverse!==[])$protected[$id]=true;
                        self::need(!LateDiscountFamilyReservedLotFence::isReserved($tx,$m));
                        $meta=$tx->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pending_refund_lot'");self::need($meta!==false);
                        if((int)$meta->fetchColumn()===1)self::need(self::rows($tx,'SELECT case_id FROM pending_refund_lot WHERE lot_uuid=? AND reserved_cents>0 LIMIT 1 FOR UPDATE',[$m])===[]);}
                    foreach($ids as $id)if(!isset($protected[$id]))self::need(self::cents($w[$id]['PAID'])===$v['members'][$id]&&self::cents($w[$id]['NET'])>=$v['members'][$id]);
                    $preserved=[];
                    $docs=array_values(array_unique(array_merge(array_keys($v['before']),array_keys($v['after']))));sort($docs);$headers=[];$frozen=[];$relations=[];
                    foreach($docs as $f){InvoicePaymentReservationGuard::assertAvailable($tx,$f);self::need(Uc004MultilineEconomicJournal::discover($tx,$f)===null);
                        $h=InvoicePaymentLinkService::one($tx,'SELECT UUID_FACTURA,TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA,BILLING_NIF_CIF,DATA_PAGAMENT,ESTAT_COBRAMENT,SOURCE_CHANNEL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$f]);
                        self::need($h!==null&&$h['TIPUS_FACTURA']==='F1'&&$h['TIPUS_SERIE']==='A'&&in_array($h['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)&&$h['SOURCE_CHANNEL']==='MIGRACIO'&&self::cents($h['TOTAL'])>=max($v['before'][$f]??0,$v['after'][$f]??0));
                        $rel=self::rows($tx,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,FACTURA_RELACIONADA,DS_ORDER FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$f]);
                        $members=array_values(array_filter($rel,static fn($r)=>$r['SOURCE_TYPE']==='INSCRIPCIO'));self::need(count($members)===1);$id=(int)$members[0]['SOURCE_ID'];self::need(isset($w[$id])&&(int)$members[0]['IDPAG']===(int)$w[$id]['IDPAG']);
                        foreach($rel as $rr)self::need(($rr['IDPAG']===null||(int)$rr['IDPAG']===(int)$w[$id]['IDPAG'])&&($rr['DS_ORDER']===null||$rr['DS_ORDER']===''||isset($v['after'][$f])&&$rr['DS_ORDER']===$p['DS_ORDER']));
                        $doc=(new InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$f);self::need(FiscalRecipientIdentificationBoundary::toAeatIdentifier($doc['payload']['billing'])===['NIF'=>$w[$id]['DNI']]&&$h['BILLING_NIF_CIF']===$w[$id]['DNI']);
                        if(isset($v['after'][$f])&&(int)$w[$id]['FACTURA_RELACIONADA']>0)self::need(in_array((string)$w[$id]['FACTURA_RELACIONADA'],array_map('strval',array_column($rel,'FACTURA_RELACIONADA')),true));
                        $rect=self::rows($tx,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$f,$f]);
                        $credits=self::rows($tx,'SELECT * FROM credit_balance WHERE UUID_FACTURA_ORIGEN=? OR UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$f,$f]);
                        $commercial=self::rows($tx,'SELECT * FROM commercial_operation WHERE UUID_FACTURA=? OR UUID_PAYMENT=? FOR UPDATE',[$f,$u]);
                        $all=self::rows($tx,'SELECT * FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$f]);
                        $own=array_values(array_filter($a,static fn($r)=>$r['UUID_FACTURA']===$f));
                        $history['fiscal:'.$f]=[$rect,$credits,$commercial,$all];
                        if(isset($protected[$id])||$rect!==[]||$credits!==[]||$commercial!==[]||$all!==$own){
                            // Never reinterpret a spent or encumbered slice.
                            self::assertPreservedLeg($f,$v,$own);$preserved[$f]=true;
                        }else{
                            self::need($h['ESTAT_FACTURA']==='ISSUED'&&[$h['ESTAT_COBRAMENT'],$h['DATA_PAGAMENT']]===self::status($h,$v['before'][$f]??0,$p));
                        }
                        $headers[$f]=$h;$frozen[$f]=$doc['record']['hash'];$relations[$f]=$id;
                    }
                    foreach($lots as $lot){$line=(int)$lot['ID_FACTURA_LINIA'];$f=$lot['UUID_FACTURA'];$id=(int)$lot['ID_INSC_DESTI'];$l=InvoicePaymentLinkService::one($tx,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE ID=? FOR UPDATE',[$line]);self::need($l!==null&&$relations[$f]===$id&&$l['UUID_FACTURA']===$f&&$l['SOURCE_TYPE']==='INSCRIPCIO'&&(int)$l['SOURCE_ID']===$id&&self::cents($l['TOTAL'])>=$v['lineTotals'][$line]);}
                    $hash=self::hash([$p,$a,$lots,$w,$headers,$frozen,$v,$history,$preserved]);$view=[];foreach($docs as $f)$view[]=['uuid_factura'=>$f,'before'=>ManualLinkedSettlementPolicy::money($v['before'][$f]??0),'amount'=>ManualLinkedSettlementPolicy::money($v['after'][$f]??0),'preserved'=>isset($preserved[$f])];
                    if(!$apply)return ['ok'=>true,'status'=>'CORRECTION_PREVIEW','execution_available'=>ManualWorkspaceHistoricalReceiptCommand::enabled($cfg),'fingerprint'=>$hash,'uuid_payment'=>$u,'amount'=>$p['IMPORT'],'allocations'=>$view];
                    self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));$id=(new UuidGenerator())->generate();$audit=new SifAuditEventRepository();$base=['request_id'=>$id,'correlation_id'=>$id,'action'=>'CORRECT_VECTOR','resource_type'=>self::RESOURCE,'resource_id'=>$u,'source_environment'=>'DEV','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'reason_code'=>'MIGRATED_VECTOR_DIFFERS_FROM_ORIGINAL_LOTS'];
                    $audit->append($tx,$base+['result'=>'REQUESTED','before_snapshot'=>$a,'changeset'=>['fingerprint'=>$hash,'payment_hash'=>$p['PAYLOAD_HASH'],'original_lots'=>$lots,'prior_headers'=>$headers,'fiscal_hashes'=>$frozen,'plan'=>$v,'protected_invoices'=>array_keys($preserved),'history_sha256'=>self::hash($history),'before_rows'=>$a]]);
                    // Reuse row IDs where possible. Any redundant projection row
                    // is archived above before removal; cash and lots are untouched.
                    $keep=[];$spare=[];foreach($a as $r){$f=$r['UUID_FACTURA'];if(isset($v['after'][$f])&&!isset($keep[$f]))$keep[$f]=$r;else $spare[]=$r;}
                    foreach($v['after'] as $f=>$n){$row=$keep[$f]??array_shift($spare);$money=ManualLinkedSettlementPolicy::money($n);
                        if($row===null)InvoicePaymentLinkService::execute($tx,"INSERT INTO payment_allocation (UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO) VALUES (?,?,?,'INVOICE_PAYMENT')",[$u,$f,$money],1);
                        elseif($row['UUID_FACTURA']!==$f||$row['IMPORT_ASSIGNAT']!==$money)InvoicePaymentLinkService::execute($tx,'UPDATE payment_allocation SET UUID_FACTURA=?,IMPORT_ASSIGNAT=? WHERE ID=? AND UUID_PAYMENT=?',[$f,$money,$row['ID'],$u],1);}
                    foreach($spare as $row)InvoicePaymentLinkService::execute($tx,'DELETE FROM payment_allocation WHERE ID=? AND UUID_PAYMENT=?',[$row['ID'],$u],1);
                    foreach($headers as $f=>$h){if(isset($preserved[$f]))continue;[$state,$date]=self::status($h,$v['after'][$f]??0,$p);if([$state,$date]!==[$h['ESTAT_COBRAMENT'],$h['DATA_PAGAMENT']])InvoicePaymentLinkService::execute($tx,'UPDATE factura SET ESTAT_COBRAMENT=?,DATA_PAGAMENT=? WHERE UUID_FACTURA=?',[$state,$date,$f],1);}
                    $after=self::rowsForPayment($tx,$u);$again=self::vector($p,$after,$lots,$anchor);self::need($again['before']===$v['after']&&self::find($tx,$order,true)===$p&&self::lots($tx,$u,true)===$lots&&self::web($web,$ids)===$w);
                    (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$u);
                    $audit->append($tx,$base+['result'=>'SUCCEEDED','after_snapshot'=>$after,'changeset'=>['fingerprint'=>$hash,'payment_hash'=>$p['PAYLOAD_HASH'],'lots_hash'=>self::hash($lots),'before_rows'=>$a,'after_rows'=>$after,'invoices'=>$docs]]);
                    if($checkpoint!==null)$checkpoint();return ['ok'=>true,'status'=>'CORRECTION_COMMITTED','uuid_payment'=>$u,'invoices'=>$docs];
                });
            };
            if(count($ids)===1)return CourseCancellationIngressFence::withIdpag($db,$web,$pags[0],$execute);
            $editions=array_map(static fn($r)=>$r['ANY'].':'.$r['MES'].':'.$r['CURS'],array_values($w));
            return CourseCancellationIngressFence::withMixedOrdinaryMembers($db,$web,['kind'=>'MIXED_ORDINARY','member_ids'=>$ids,'idpags'=>$pags,'editions'=>$editions],$execute);
        }finally{RedsysOrderCriticalSection::release($db,$lock);}}finally{RedsysOrderCriticalSection::release($db,$alias);}
    }
}
