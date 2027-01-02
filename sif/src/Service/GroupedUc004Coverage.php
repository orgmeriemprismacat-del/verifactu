<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** One fiscal course line, individual immutable UC004 origin capacities. */
final class GroupedUc004Coverage
{
    public const SCHEMA = 'UC004_GROUPED_COURSE_V1';
    private const PREFIX = 'INTRANET|FACTURA_ABANS_COBRAR|SEL:';

    public static function normalizeAdditionalDetail(mixed $detail): string
    {
        if (!is_string($detail) || strlen($detail)>500 || preg_match('//u',$detail)!==1
            || preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u',$detail)===1
            || ($detail!=='' && preg_match('/\A[\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD',$detail)!==1))
            throw SifException::validation('Invalid UC004 additional detail');
        return trim($detail);
    }

    /** Validate the accepted payload at issuance and again on every economic read.
     * Each relation records its own amount in the immutable fiscal record and UC069 snapshot.
     * No additional fiscal lines and no second mutable monetary ledger.
     */
    public static function validate(array $p): ?array
    {
        $ctx=$p['uc004_context']??[];
        if (($ctx['line_schema']??null)===Uc004MultilineModel::SCHEMA) return Uc004MultilineModel::validate($p);
        if (isset($ctx['multiline'])||isset($ctx['multiline_ownership'])) throw SifException::conflict('UC004 multiline requires versioned ownership');
        if (($ctx['line_schema']??null)!==self::SCHEMA) {
            foreach (($p['relations']??[]) as $r) {
                if (is_array($r)&&array_key_exists('uc004_amount',$r)) throw SifException::conflict('Grouped amount requires grouped contract');
            }
            return null;
        }
        $lines=$p['lines']??null;$rels=$p['relations']??null;$ids=$ctx['inscription_ids']??null;
        $key=$p['idempotency_key']??null;
        if (($p['uc004_invoice_before_payment']??null)!==1 || ($p['emesa_abans_cobrament']??null)!==1
            || ($p['source_channel']??null)!=='INTRANET'||($p['series']??null)!=='A'||($p['type']??null)!=='F1'
            || !is_string($key)||!str_starts_with($key,self::PREFIX)||isset($p['payment'])
            || !is_array($lines)||!array_is_list($lines)||count($lines)!==1
            || !is_array($rels)||!array_is_list($rels)||count($rels)<1||count($rels)>200
            || !is_array($ids)||!array_is_list($ids)||count($ids)!==count($rels))
            throw SifException::conflict('Invalid grouped UC004 fiscal scope');
        $l=$lines[0];$map=[];$sum=0;
        foreach($rels as $r){
            $id=$r['source_id']??null;
            if(($r['source_type']??null)!=='INSCRIPCIO'||($r['relation_type']??null)!=='ORIGIN'
                ||!is_int($id)||$id<1||isset($map[$id]))
                throw SifException::conflict('Invalid grouped UC004 origin');
            $amount=self::cents($r['uc004_amount']??null);
            if($amount<=0||$sum>999999999999-$amount)throw SifException::conflict('Invalid grouped UC004 amount');
            $sum+=$amount;$map[$id]=['amount'=>$r['uc004_amount'],'idpag'=>$r['idpag']??null];
        }
        ksort($map,SORT_NUMERIC);
        if(array_keys($map)!==$ids)throw SifException::conflict('Grouped UC004 member set changed');
        $original=isset($ctx['original_course_pricing'])?Uc004OriginalPricing::summary($ctx['original_course_pricing'],array_map(static fn($r)=>self::cents($r['amount']),$map)):['gross'=>$sum,'discount'=>0];
        $detail=$ctx['participant_detail']??null;$extra=self::normalizeAdditionalDetail($ctx['additional_detail']??null);
        if(!is_string($detail)||!str_starts_with($detail,'Realitzat per: ')||!str_ends_with($detail,'.')
            ||!is_string($l['concept']??null)||$l['concept']!==($ctx['course_concept']??$ctx['course_title']??null)
            ||strlen($l['concept'])>720||preg_match_all('/./us',$l['concept'])>180
            ||($l['detail']??null)!==$detail.($extra===''?'':"\n".$extra)
            ||strlen($l['detail'])>64000||preg_match('//u',$l['detail'])!==1
            ||preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u',$l['detail'])===1
            ||($l['quantity']??null)!=='1.00'||($l['iva_regim']??null)!=='EXEMPT'
            ||($l['exemption_reason']??null)!=='E1'
            ||self::cents($l['discount_amount']??null)!==$original['discount']||self::cents($l['iva_import']??null)!==0
            ||self::cents($p['totals']['discount']??null)!==$original['discount']||self::cents($p['totals']['iva_import']??null)!==0)
            throw SifException::conflict('Invalid grouped course fiscal line');
        foreach(['unit_price','base','import_base','taxable_base','total'] as $field)
            if(self::cents($l[$field]??null)!==(in_array($field,['unit_price','base','import_base'],true)?$original['gross']:$sum))throw SifException::conflict('Grouped line and member capacity disagree');
        foreach(['total','import_base','taxable_base'] as $field)
            if(self::cents($p['totals'][$field]??null)!==($field==='import_base'?$original['gross']:$sum))throw SifException::conflict('Grouped header and member capacity disagree');
        if(count($map)===1){
            if(($l['source_type']??null)!=='INSCRIPCIO'||($l['source_id']??null)!==$ids[0])
                throw SifException::conflict('Single member UC004 anchor changed');
        }elseif(($l['source_type']??null)!=='CURS'||isset($l['source_id'])){
            throw SifException::conflict('Shared UC004 line must not impersonate a member');
        }
        return $map;
    }

    /** Only called once a shared course line is detected; failure must not
     * degrade to assigning the full invoice total to a single enrollment.
     * Lock all relevant records if the invoking receipt owns a transaction.
     */
    public static function readAll(PDO $db,string $uuid,bool $locked,bool $historical=false,bool $allowSingle=false):array
    {
        if($locked&&!$db->inTransaction())throw SifException::conflict('Grouped coverage requires owning transaction');
        if(Journal::discover($db,$uuid)!==null){
            $a=Journal::snapshot($db,$uuid);
            return Uc004MultilineMemberAccount::members($a,$historical);
        }
        $suffix=$locked?' FOR UPDATE':'';
        $f=self::rows($db,'SELECT IDEMPOTENCY_KEY,IDEMPOTENCY_PAYLOAD_HASH,ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,EMESA_ABANS_COBRAMENT,TOTAL
            FROM factura WHERE UUID_FACTURA=?'.$suffix,[$uuid],1)[0]??null;
        if(!$f||!str_starts_with((string)$f['IDEMPOTENCY_KEY'],self::PREFIX)||!in_array($f['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
            ||$f['TIPUS_FACTURA']!=='F1'||$f['TIPUS_SERIE']!=='A'||(string)$f['EMESA_ABANS_COBRAMENT']!=='1')
            throw SifException::conflict('Invalid grouped UC004 invoice');
        $profile=self::rows($db,"SELECT SNAPSHOT_HASH,BILLING_SNAPSHOT_JSON,VERSION_NO FROM billing_profile_history
            WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=?".$suffix,[$uuid],1)[0]??null;
        if(!$profile||(int)$profile['VERSION_NO']!==1)throw SifException::conflict('Missing grouped UC069 acceptance');
        $p=json_decode((string)$profile['BILLING_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $hash=$profile['SNAPSHOT_HASH'];
        if(!is_array($p)||!is_string($hash)||!hash_equals($hash,(new PayloadIdempotencyValidator())->calculateHash($p))
            ||!hash_equals($hash,(string)$f['IDEMPOTENCY_PAYLOAD_HASH'])||($p['idempotency_key']??null)!==$f['IDEMPOTENCY_KEY']
            ||self::cents($f['TOTAL'])!==self::cents($p['totals']['total']??null))
            throw SifException::conflict('Grouped acceptance differs from invoice');
        Uc004MultilineModel::assertIssueSupported($p);
        $map=self::validate($p);
        if($map===null||(!$allowSingle&&count($map)<2))throw SifException::conflict('No grouped UC004 member proof');
        if(count(self::rows($db,"SELECT AFTER_HASH FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
            AND ACTION='CONFIRM_FISCAL_SNAPSHOT' AND RESULT='SUCCEEDED' AND AFTER_HASH=?".$suffix,[$uuid,$hash],1))!==1
            ||count(self::rows($db,"SELECT UUID_FACTURA FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA'".$suffix,[$uuid],1))!==1
            ||self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 1'.$suffix,[$uuid],1)!==[])
            throw SifException::conflict('Grouped fiscal evidence requires reconciliation');
        $line=self::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,CONCEPTE,DETALL,TOTAL FROM factura_linia WHERE UUID_FACTURA=?'.$suffix,[$uuid],1)[0]??null;
        $approved=$p['lines'][0];
        if(!$line||(int)$line['ID']<=0||(int)$line['ORDRE']!==1||$line['SOURCE_TYPE']!==$approved['source_type']
            ||(string)($line['SOURCE_ID']??'')!==(string)($approved['source_id']??'')
            ||$line['CONCEPTE']!==$approved['concept']||$line['DETALL']!==$approved['detail']
            ||self::cents($line['TOTAL'])!==self::cents($approved['total']))
            throw SifException::conflict('Grouped persisted line differs from acceptance');
        $claims=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage WHERE UUID_FACTURA=?'.$suffix,[$uuid],200);
        $rels=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,ID_FACTURA_LINIA FROM fact_rels WHERE UUID_FACTURA=?'.$suffix,[$uuid],200);
        $members=self::bind($map,$claims,$rels,$line,$f['IDEMPOTENCY_KEY']);
        if($historical)return $members;
        $state=self::correctionState($db,$uuid,$members,$locked);
        if($state['history']===[]){
            if($f['ESTAT_FACTURA']!=='ISSUED')throw SifException::conflict('Grouped original is not collectible');
            return $members;
        }
        $effective=$uuid;
        foreach($state['history'] as $rectifying=>$proof){
            if($proof['schema']!=='UC004_MEMBER_CORRECTION_V1')
                throw SifException::conflict('Legacy rectified original is not collectible');
            self::assertConfirmation($db,$rectifying,$proof,$locked);
            if($proof['mode']==='SUBSTITUCIO')$effective=$rectifying;
        }
        if(($effective!==$uuid||$state['terminal'])!==($f['ESTAT_FACTURA']==='RECTIFIED'))
            throw SifException::conflict('Grouped fiscal status and correction chain disagree');
        return self::netMembers($members,$state['balances'],$effective);
    }

    /** The original UUID/line continues to identify monetary origin; a
     * substitution supplies the effective fiscal document, not another debt. */
    public static function netMembers(array $members,array $balances,string $document):array
    {
        if(array_diff_key($members,$balances)||array_diff_key($balances,$members))
            throw SifException::conflict('Grouped coverage topology changed');
        foreach($members as $id=>&$member){
            $original=self::cents($member['TOTAL']);$net=self::cents($balances[$id]);
            if($net>$original)throw SifException::conflict('Grouped fiscal capacity increased');
            $member['ORIGINAL_TOTAL']=$member['TOTAL'];
            $member['TOTAL']=$balances[$id];
            $member['FISCAL_DOCUMENT']=$document;
        }
        unset($member);
        return $members;
    }

    public static function effectiveDocument(PDO $db,string $uuid,bool $locked):string
    {
        if(!self::isShared($db,$uuid,$locked))return $uuid;
        $members=self::readAll($db,$uuid,$locked);
        return reset($members)['FISCAL_DOCUMENT']??$uuid;
    }

    private static function assertConfirmation(PDO $db,string $rectifying,array $proof,bool $locked):void
    {
        $rows=self::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA'
            AND RESOURCE_ID=? AND ACTION='RECTIFICATION_CONFIRM' AND RESULT='SUCCEEDED'".($locked?' FOR UPDATE':''),[$rectifying],2);
        if(count($rows)!==1)throw SifException::conflict('Grouped correction confirmation unavailable');
        $audit=json_decode((string)$rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        if(!self::sameCorrection($audit['grouped_uc004_correction']??null,$proof)
            ||!is_string($audit['classification']['correction_fingerprint']??null))
            throw SifException::conflict('Grouped correction confirmation differs from fiscal record');
    }

    /** An overpaid member never offsets the pending balance of another. */
    public static function balances(array $members,array $paid):array
    {
        $pending=$excess=0;$perMember=[];
        if(array_diff_key($members,$paid)||array_diff_key($paid,$members))
            throw SifException::conflict('Grouped receipt scope changed');
        foreach($members as $id=>$row){
            $cap=self::cents($row['TOTAL']);
            if(!is_int($paid[$id])||$paid[$id]<0||$paid[$id]>self::cents($row['ORIGINAL_TOTAL']??$row['TOTAL']))
                throw SifException::conflict('Grouped funding exceeds original member scope');
            $perMember[$id]=max(0,$cap-$paid[$id]);
            $pending+=$perMember[$id];$excess+=max(0,$paid[$id]-$cap);
        }
        return ['pending'=>$pending,'excess'=>$excess,'members'=>$perMember];
    }

    /** Corrected families admit only explicit ordinary receipt attribution.
     * The owner must create the exact lots in the payment transaction. */
    public static function assertCorrectedCharge(array $payload,string $uuid,array $members,array $paid,int $requested):void
    {
        if(($payload['movement_type']??null)!=='CHARGE'||count($payload['allocations']??[])!==1)
            throw SifException::conflict('Corrected grouped collection needs an ordinary single-family charge');
        $pending=self::balances($members,$paid)['members'];$plan=[];
        $allocation=$payload['allocations'][0];
        if(($payload['source_channel']??null)==='REDSYS'&&($payload['method']??null)==='REDSYS'
            &&($allocation['allocation_type']??null)==='INSTALLMENT_PAYMENT'){
            $id=$payload['inscription_id']??null;
            if(!is_int($id)||!isset($members[$id])||(string)($payload['idpag']??'')!==(string)$members[$id]['IDPAG'])
                throw SifException::conflict('Corrected Redsys charge has no member identity');
            $plan[$id]=$requested;
        }elseif(($allocation['allocation_type']??null)==='INVOICE_PAYMENT'&&
            ((($payload['source_channel']??null)==='INTRANET'&&in_array($payload['method']??null,['MANUAL','TRANSFERENCIA'],true))
            ||(($payload['source_channel']??null)==='REDSYS'&&($payload['method']??null)==='REDSYS'
                &&($payload['idpag']??null)===null&&InvoicePaymentReservationGuard::isSettlingInvoice($uuid,$payload['ds_order']??null)))){
            foreach($payload['enrollment_allocations']??[] as $part){
                $id=$part['inscription_id']??null;
                if(!is_int($id)||isset($plan[$id])||($part['uuid_factura']??null)!==$uuid)
                    throw SifException::conflict('Corrected grouped charge has an invalid member allocation');
                $plan[$id]=self::cents($part['amount']??null);
            }
            if(isset($payload['idpag'])&&(int)$payload['idpag']>0){
                if(count($plan)!==1||(string)($members[array_key_first($plan)]['IDPAG']??'')!==(string)$payload['idpag'])
                    throw SifException::conflict('Corrected grouped charge IDPAG mismatch');
            }
        }
        if($plan===[]||array_sum($plan)!==$requested)throw SifException::conflict('Corrected grouped charge lacks exact member attribution');
        foreach($plan as $id=>$value)if($value<=0||$value>($pending[$id]??0))
            throw SifException::conflict('Corrected grouped charge exceeds pending member balance');
    }

    /** Called after the real receipt lots or correction have been committed
     * to the current transaction, never from a bare fiscal amount. */
    public static function refreshEconomicProjection(PDO $db,string $uuid):void
    {
        if(!self::isShared($db,$uuid,true))return;
        if(Journal::discover($db,$uuid)!==null){
            Uc004MultilinePaymentOwner::refreshStatus($db,$uuid,Journal::snapshot($db,$uuid)['state']);
            return;
        }
        $original=self::readAll($db,$uuid,true,true);
        $state=self::correctionState($db,$uuid,$original,true);
        if($state['history']===[])return;
        $members=self::netMembers($original,$state['balances'],$uuid);
        $paid=self::paidByMember($db,$uuid,$members,true);
        $bal=self::balances($members,$paid);$net=array_sum($paid);
        $status=$bal['pending']>0?($net>0?'PARTIAL':'PENDING'):($bal['excess']>0?'OVERPAID':($net>0?'PAID':'PENDING'));
        // Preserve the established refund status vocabulary; pending and excess
        // are independently derived per member and never inferred from this label.
        $refund=$db->prepare("SELECT COUNT(*) FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? AND p.TIPUS_MOVIMENT='REFUND' AND p.ESTAT='CONFIRMED'");
        $refund->execute([$uuid]);
        if((int)$refund->fetchColumn()>0)$status=$net===0?'REFUNDED':'PARTIALLY_REFUNDED';
        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT=? WHERE UUID_FACTURA=?')->execute([$status,$uuid]);
    }

    /** Only the exact shared course shape enters this path, never PACK/GRUP.
     * An invalid proof for that shape is not a legacy fallback.
     */
    public static function isCandidateKey(mixed $key):bool
    { return is_string($key)&&str_starts_with($key,self::PREFIX); }

    public static function isShared(PDO $db,string $uuid,bool $locked):bool
    {
        if(Journal::discover($db,$uuid)!==null)return true;
        $rows=self::rows($db,"SELECT l.SOURCE_TYPE,l.SOURCE_ID,f.IDEMPOTENCY_KEY FROM factura_linia l JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA WHERE l.UUID_FACTURA=? AND LEFT(f.IDEMPOTENCY_KEY,?)=?"
            .($locked?' FOR UPDATE':''),[$uuid,strlen(self::PREFIX),self::PREFIX],500);
        foreach($rows as $row)if($row['SOURCE_TYPE']==='CURS'&&$row['SOURCE_ID']===null){
            if(count($rows)!==1||!str_starts_with((string)$row['IDEMPOTENCY_KEY'],self::PREFIX))
                throw SifException::conflict('Grouped fiscal line shape changed');
            return true;
        }
        return false;
    }

    /** Reconcile every confirmed invoice allocation against its attributed
     * member lots, including independently registered refund exits. Historical
     * ownership remains readable after rectification, not collectible.
     */
    public static function paidByMember(PDO $db,string $uuid,array $members,bool $locked,?RedsysOrdinaryInvoiceReceiptAssignment $original=null):array
    {
        $suffix=$locked?' FOR UPDATE':'';
        if($locked&&!$db->inTransaction())throw SifException::conflict('Grouped balance requires transaction');
        if(Journal::discover($db,$uuid)!==null){
            if($original!==null)throw SifException::conflict('UC004 mixed receipt reconciliation requires native owner');
            $a=Journal::snapshot($db,$uuid);
            return Uc004MultilineMemberAccount::paid($a,$members);
        }
        $alloc=self::rows($db,"SELECT a.ID AS ALLOCATION_ID,a.UUID_PAYMENT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,p.TIPUS_MOVIMENT,p.ESTAT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? ORDER BY a.ID".$suffix,[$uuid],10000);
        if($locked)self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE",[$uuid],20000);
        $reversed=self::rows($db,"SELECT r.UUID_MOVEMENT FROM enrollment_fund_movement r JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=r.REVERSES_UUID_MOVEMENT WHERE m.UUID_FACTURA=? AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION','REFUND_EXIT') AND r.MOVEMENT_TYPE='REVERSAL' LIMIT 1".$suffix,[$uuid],1);
        if($reversed!==[])throw SifException::conflict('Grouped reversed funds require lifecycle reconciliation');
        $source=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($db);
        $lots=self::rows($db,"SELECT UUID_MOVEMENT,UUID_PAYMENT,ID_FACTURA_LINIA,ID_INSC_DESTI,ID_INSC_ORIGEN,
            MOVEMENT_TYPE,IMPORT,CURRENCY FROM ".$source." WHERE UUID_FACTURA=? AND MOVEMENT_TYPE IN
            ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION','REFUND_EXIT') ORDER BY ID",[$uuid],20000);
        if($original!==null){
            $excluded=$original->uuid($db);
            $alloc=array_values(array_filter($alloc,static fn($a)=>$a['UUID_PAYMENT']!==$excluded));
            $lots=array_values(array_filter($lots,static fn($l)=>$l['UUID_PAYMENT']!==$excluded));
        }
        $paid=self::reconcilePaid($members,RedsysOrdinaryInvoiceReceiptAssignment::canonicalAllocations($db,$uuid,$alloc,$locked),$lots);
        $credits=UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled()?self::rows($db,"SELECT * FROM enrollment_fund_movement WHERE UUID_FACTURA=? AND MOVEMENT_TYPE='CREDIT_CREATE' ORDER BY ID".$suffix,[$uuid],20000):[];
        if($credits!==[]){
            if($original!==null)throw SifException::conflict('Grouped receipt recovery overlaps historical credit debit');
            foreach(Uc004NonNativeCompensationLedger::historicalCreditDebits($db,$uuid,$members,$credits) as $debit){
                $id=$debit['member'];$paid[$id]-=$debit['cents'];
                if($paid[$id]<0)throw SifException::conflict('Grouped credit debit exceeds received amount');
            }
        }
        $transfers=HistoricalInvoiceTransferReconciliation::forMembers($db,array_keys($members));
        if($transfers!==[]){
            if(!$locked||$original!==null)throw SifException::conflict('Grouped transfer requires exact locked fiscal history');
            $anchors=[$uuid=>array_map(static fn($m)=>(int)$m['ID'],$members)];
            foreach(HistoricalInvoiceTransferReconciliation::deltas($transfers,$anchors)[$uuid]??[] as $id=>$delta)
                $paid[$id]+=$delta;
            foreach($paid as $id=>$amount)if($amount<0||$amount>self::cents($members[$id]['ORIGINAL_TOTAL']??$members[$id]['TOTAL']))
                throw SifException::conflict('Grouped transfer exceeds member fiscal capacity');
        }
        return $paid;
    }

    public static function reconcilePaid(array $members,array $alloc,array $lots):array
    {
        $expected=[];$actual=[];$seen=[];$paid=array_fill_keys(array_keys($members),0);
        foreach($alloc as $a){
            $p=$a['UUID_PAYMENT'];$type=$a['TIPUS_MOVIMENT'];
            if(!is_string($p)||$p===''||$a['ESTAT']!=='CONFIRMED'
                ||!in_array($type,['CHARGE','COMPENSATION','REFUND'],true)
                ||isset($expected[$p]))throw SifException::conflict('Unresolved grouped receipt');
            $expected[$p]=[self::cents($a['IMPORT_ASSIGNAT']),$type];
        }
        foreach($lots as $l){
            $p=$l['UUID_PAYMENT'];$key=$l['UUID_MOVEMENT'];
            if(!isset($expected[$p])||!is_string($key)||$key===''||isset($seen[$key]))
                throw SifException::conflict('Orphan grouped fund movement');
            $seen[$key]=true;$type=$expected[$p][1];
            $kind=['CHARGE'=>'EXTERNAL_ALLOCATION','COMPENSATION'=>'COMPENSATION_ALLOCATION','REFUND'=>'REFUND_EXIT'][$type];
            $id=(int)($l[$type==='REFUND'?'ID_INSC_ORIGEN':'ID_INSC_DESTI']??0);
            $amount=self::cents($l['IMPORT']);
            if(!isset($members[$id])||$l['MOVEMENT_TYPE']!==$kind||($l['CURRENCY']??null)!=='EUR'||$amount<=0
                ||($type!=='REFUND'&&(int)$l['ID_FACTURA_LINIA']!==(int)$members[$id]['ID'])
                ||($type==='REFUND'&&$l['ID_FACTURA_LINIA']!==null&&(int)$l['ID_FACTURA_LINIA']!==(int)$members[$id]['ID']))
                throw SifException::conflict('Grouped receipt does not identify its member');
            $actual[$p]=($actual[$p]??0)+$amount;
            $paid[$id]+=($type==='REFUND'?-$amount:$amount);
        }
        foreach($expected as $p=>$e)if(($actual[$p]??0)!==$e[0]||$e[0]<=0)
            throw SifException::conflict('Grouped receipts and attributed lots disagree');
        foreach($paid as $id=>$v)if($v<0||$v>self::cents($members[$id]['ORIGINAL_TOTAL']??$members[$id]['TOTAL']))
            throw SifException::conflict('Grouped member balance exceeds frozen capacity');
        return $paid;
    }

    /** Calculate explicit member fiscal effects without modifying money or the original. */
    public static function sameCorrection(mixed $left,mixed $right):bool
    {
        if(!is_array($left)||!is_array($right))return false;
        $hashes=new PayloadIdempotencyValidator();
        return hash_equals($hashes->calculateHash($left),$hashes->calculateHash($right));
    }

    public static function correctionPlan(string $uuid,array $before,array $requested,array $payload):array
    {
        if(!array_is_list($requested)||$requested===[]||count($requested)>count($before))
            throw SifException::conflict('Grouped correction requires explicit members');
        $after=$before;$seen=[];
        foreach($requested as $row){
            $id=$row['id_insc']??null;
            if(!is_int($id)||!isset($before[$id])||isset($seen[$id])||!is_array($row)
                ||count($row)!==2||!array_key_exists('final_amount',$row))
                throw SifException::conflict('Invalid grouped correction member');
            if(self::cents($row['final_amount'])>self::cents($before[$id]))
                throw SifException::conflict('Grouped correction cannot increase member capacity');
            $seen[$id]=true;$after[$id]=$row['final_amount'];
        }
        $old=array_sum(array_map([self::class,'cents'],$before));
        $new=array_sum(array_map([self::class,'cents'],$after));
        $mode=$payload['rectification']['mode']??null;
        $t=$payload['totals']??[];$lines=$payload['lines']??[];
        $expected=$mode==='DIFERENCIES'?'-'.self::money($old-$new):self::money($new);
        if(!in_array($mode,['DIFERENCIES','SUBSTITUCIO'],true)||($mode==='DIFERENCIES'&&$new===$old)||($mode==='SUBSTITUCIO'&&$new===0)
            ||($t['total']??null)!==$expected||($t['taxable_base']??$expected)!==$expected||($t['import_base']??$expected)!==$expected||($t['iva_regim']??null)!=='EXEMPT'
            ||($t['iva_import']??null)!=='0.00'||($t['exemption_reason']??null)!=='E1'
            ||count($lines)!==1||($lines[0]['total']??null)!==$expected
            ||($lines[0]['iva_regim']??null)!=='EXEMPT'||($lines[0]['exemption_reason']??null)!=='E1'
            ||($lines[0]['iva_import']??null)!=='0.00')
            throw SifException::conflict('Grouped correction fiscal amount does not match member effect');
        return ['schema'=>'UC004_MEMBER_CORRECTION_V1','original'=>$uuid,'mode'=>$mode,'before'=>$before,'after'=>$after];
    }

    /** A substitution of a previously reduced family replaces the signed
     * aggregate of its original and all prior difference ALTA records.
     * The economic anchor and the primary factura_rectificacio link stay F1. */
    public static function substitutionBase(array $documents,array $before):array
    {
        if(!array_is_list($documents)||count($documents)<2||count($documents)>500)
            throw SifException::conflict('Invalid grouped substitution base');
        $seen=[];$identities=[];$base=0;$issuer=null;
        foreach($documents as $i=>$doc){
            $uuid=$doc['uuid']??null;$identity=$doc['identity']??null;$value=$doc['base']??null;
            if(!is_string($uuid)||$uuid===''||isset($seen[$uuid])||!is_array($identity)
                ||!is_string($identity['issuer_nif']??null)||$identity['issuer_nif']===''
                ||!is_string($identity['number']??null)||$identity['number']===''
                ||!is_string($identity['issue_date']??null)||$identity['issue_date']===''
                ||!is_string($value)||($i===0?str_starts_with($value,'-'):!str_starts_with($value,'-')))
                throw SifException::conflict('Invalid grouped substitution document');
            $issuer??=$identity['issuer_nif'];
            if($issuer!==$identity['issuer_nif']||isset($identities[$identity['number'].'|'.$identity['issue_date']]))
                throw SifException::conflict('Duplicate or foreign substitution identity');
            $cents=self::cents($i===0?$value:substr($value,1));
            if($cents===0)throw SifException::conflict('Zero value in substitution base');
            $base+=($i===0?$cents:-$cents);
            $seen[$uuid]=true;$identities[$identity['number'].'|'.$identity['issue_date']]=true;
        }
        if($base<=0||$base!==array_sum(array_map([self::class,'cents'],$before)))
            throw SifException::conflict('Substituted base differs from prior member balances');
        return ['documents'=>$documents,'original_amounts'=>['taxable_base'=>self::money($base),'iva_import'=>'0.00']];
    }

    private static function substitutionDocument(PDO $db,string $uuid,string $expected,bool $locked,?array $originalIdentity):array
    {
        $rows=self::rows($db,"SELECT f.NUM_VISIBLE,f.DATA_EMISSIO,f.TOTAL,f.ESTAT_FACTURA,f.TIPUS_FACTURA,f.ESTAT_AEAT AS INVOICE_AEAT,a.ESTAT_AEAT AS RECORD_AEAT,
            a.PAYLOAD_JSON FROM factura f JOIN factura_registres a ON a.UUID_FACTURA=f.UUID_FACTURA AND a.TIPUS_REGISTRE='ALTA'
            WHERE f.UUID_FACTURA=?".($locked?' FOR UPDATE':''),[$uuid],1);
        $row=$rows[0]??null;
        if(!$row||$row['TOTAL']!==$expected||!in_array($row['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
            ||$row['INVOICE_AEAT']!==$row['RECORD_AEAT']||in_array($row['RECORD_AEAT'],['REJECTED','NO_VERIFACTU'],true))
            throw SifException::conflict('Missing substitution ALTA document');
        $record=json_decode((string)$row['PAYLOAD_JSON'],true,64,JSON_THROW_ON_ERROR);
        $aeat=$record['aeat']['record']??[];
        $identity=$aeat['IDFactura']??[];
        $details=$aeat['Desglose']['DetalleDesglose']??[];
        $detail=$details[0]??[];
        if(($record['uuid_factura']??null)!==$uuid||($record['aeat']['type']??null)!=='RegistroAlta'
            ||($aeat['TipoFactura']??null)!==$row['TIPUS_FACTURA']
            ||($identity['NumSerieFactura']??null)!==$row['NUM_VISIBLE']
            ||($identity['FechaExpedicionFactura']??null)!==(new \DateTimeImmutable((string)$row['DATA_EMISSIO']))->format('d-m-Y')
            ||($aeat['ImporteTotal']??null)!==$expected||count($details)!==1
            ||($detail['OperacionExenta']??null)!=='E1'||($detail['BaseImponibleOimporteNoSujeto']??null)!==$expected
            ||($aeat['CuotaTotal']??null)!=='0.00'||isset($detail['CuotaRecargoEquivalencia']))
            throw SifException::conflict('Substitution requires matching immutable exempt AEAT amounts');
        if($originalIdentity===null){
            if($row['TIPUS_FACTURA']!=='F1')throw SifException::conflict('Expected original F1');
        }elseif(($aeat['TipoRectificativa']??null)!=='I'||$row['ESTAT_FACTURA']!=='ISSUED'
            ||!self::sameCorrection($aeat['FacturasRectificadas']['IDFacturaRectificada']??null,[$originalIdentity]))
            throw SifException::conflict('Prior difference does not rectify the original alone');
        return ['uuid'=>$uuid,'identity'=>['issuer_nif'=>$identity['IDEmisorFactura']??null,'number'=>$identity['NumSerieFactura'],
            'issue_date'=>$identity['FechaExpedicionFactura']],'base'=>$expected];
    }

    private static function resolveSubstitutionBase(PDO $db,string $uuid,array $members,array $history,array $before,bool $locked):array
    {
        $sum=array_sum(array_map(static fn($r)=>self::cents($r['TOTAL']),$members));
        $original=self::substitutionDocument($db,$uuid,self::money($sum),$locked,null);
        $identity=['IDEmisorFactura'=>$original['identity']['issuer_nif'],'NumSerieFactura'=>$original['identity']['number'],
            'FechaExpedicionFactura'=>$original['identity']['issue_date']];
        $documents=[$original];
        foreach($history as $id=>$proof){
            if(($proof['schema']??null)!=='UC004_MEMBER_CORRECTION_V1'||($proof['mode']??null)!=='DIFERENCIES')
                throw SifException::conflict('Only confirmed member differences may enter substitution base');
            self::assertConfirmation($db,$id,$proof,$locked);
            $delta=array_sum(array_map([self::class,'cents'],$proof['before']))-array_sum(array_map([self::class,'cents'],$proof['after']));
            $documents[]=self::substitutionDocument($db,$id,'-'.self::money($delta),$locked,$identity);
        }
        return self::substitutionBase($documents,$before);
    }

    private static function withSubstitutionBase(array $payload,array $base):array
    {
        $payload['rectification']['invoices']=array_column($base['documents'],'identity');
        $payload['rectification']['original_amounts']=$base['original_amounts'];
        return $payload;
    }

    /** Read ALTA-linked corrections in issuance order. Legacy full differences
     * are terminal; S is terminal and may replace a verified F1 + I base. */
    public static function correctionState(PDO $db,string $uuid,array $members,bool $locked,?string $replayKey=null):array
    {
        if(Journal::discover($db,$uuid)!==null)
            return Uc004MultilineMemberAccount::corrections($db,Journal::snapshot($db,$uuid),$replayKey);
        $balances=[];foreach($members as $id=>$row)$balances[$id]=$row['TOTAL'];
        $history=[];$terminal=false;$replay=null;$replayHistory=[];
        $suffix=$locked?' FOR UPDATE':'';
        $rows=self::rows($db,"SELECT r.UUID_FACTURA_RECTIFICATIVA,r.MODE_RECTIFICACIO,f.IDEMPOTENCY_KEY,
            f.TOTAL,f.ESTAT_FACTURA,f.TIPUS_SERIE,a.PAYLOAD_JSON
            FROM factura_rectificacio r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA
            JOIN factura_registres a ON a.UUID_FACTURA=f.UUID_FACTURA AND a.TIPUS_REGISTRE='ALTA'
            WHERE r.UUID_FACTURA_RECTIFICADA=? ORDER BY a.FISCAL_ORDER".$suffix,[$uuid],500);
        $links=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=?'.$suffix,[$uuid],500);
        if(count($links)!==count($rows))throw SifException::conflict('Incomplete grouped correction fiscal record');
        foreach($rows as $row){
            if($terminal||$row['TIPUS_SERIE']!=='R'||$row['ESTAT_FACTURA']!=='ISSUED'||isset($history[$row['UUID_FACTURA_RECTIFICATIVA']]))
                throw SifException::conflict('Invalid grouped correction chain');
            $record=json_decode((string)$row['PAYLOAD_JSON'],true,64,JSON_THROW_ON_ERROR);
            $payload=['rectification'=>['mode'=>$row['MODE_RECTIFICACIO']],'totals'=>$record['totals']??[],'lines'=>$record['lines']??[]];
            if(($record['uuid_factura']??null)!==$row['UUID_FACTURA_RECTIFICATIVA']||($record['totals']['total']??null)!==$row['TOTAL'])
                throw SifException::conflict('Grouped correction record mismatch');
            $proof=$record['grouped_uc004_correction']??null;
            if($proof===null){
                if($history!==[])throw SifException::conflict('Unscoped grouped correction after another correction');
                self::assertWholeRectification($members,$payload);
                $proof=['schema'=>'LEGACY_FULL','original'=>$uuid,'mode'=>'DIFERENCIES','before'=>$balances,'after'=>array_fill_keys(array_keys($balances),'0.00')];
            }else{
                $requested=[];
                foreach(($proof['after']??[]) as $id=>$amount)$requested[]=['id_insc'=>$id,'final_amount'=>$amount];
                $expected=self::correctionPlan($uuid,$balances,$requested,$payload);
                if(($proof['mode']??null)==='SUBSTITUCIO'&&$history!==[]){
                    $base=self::resolveSubstitutionBase($db,$uuid,$members,$history,$balances,$locked);
                    $expected['substitution_base']=$base;
                    $frozen=$record['fiscal_snapshot']['invoice']['rectification']??[];
                    $mapped=$record['aeat']['record']??[];
                    $identities=array_map(static fn($d)=>['IDEmisorFactura'=>$d['identity']['issuer_nif'],'NumSerieFactura'=>$d['identity']['number'],
                        'FechaExpedicionFactura'=>$d['identity']['issue_date']],$base['documents']);
                    if(!self::sameCorrection($frozen['invoices']??null,array_column($base['documents'],'identity'))
                        ||!self::sameCorrection($frozen['original_amounts']??null,$base['original_amounts'])
                        ||($mapped['TipoRectificativa']??null)!=='S'
                        ||!self::sameCorrection($mapped['FacturasRectificadas']['IDFacturaRectificada']??null,$identities)
                        ||!self::sameCorrection($mapped['ImporteRectificacion']??null,['BaseRectificada'=>$base['original_amounts']['taxable_base'],'CuotaRectificada'=>'0.00']))
                        throw SifException::conflict('Substitution fiscal record differs from signed family base');
                }
                if(!self::sameCorrection($expected,$proof))
                    throw SifException::conflict('Grouped correction proof differs from fiscal chain');
            }
            if($row['IDEMPOTENCY_KEY']===$replayKey){$replay=$proof;$replayHistory=$history;}
            $history[$row['UUID_FACTURA_RECTIFICATIVA']]=$proof;
            $balances=$proof['after'];
            $terminal=$proof['mode']==='SUBSTITUCIO'||array_sum(array_map([self::class,'cents'],$balances))===0;
        }
        return ['balances'=>$balances,'history'=>$history,'terminal'=>$terminal,'replay'=>$replay,'replay_history'=>$replayHistory];
    }

    public static function prepareRectification(PDO $db,string $uuid,array $payload,array $input,bool $locked):array
    {
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)!==null)
            return Uc004MultilineRectificationOwner::prepare($db,$uuid,$payload,$input,$locked);
        if(isset($input[Uc004MultilineRectificationOwner::FIELD]))throw SifException::conflict('UC004 target correction needs multiline origin');
        if(!self::isShared($db,$uuid,$locked)){
            if(isset($input['grouped_uc004_members']))throw SifException::conflict('Member correction requires grouped UC004');
            return $payload;
        }
        if(($payload['rectification']['original_invoice_uuid']??null)!==$uuid)
            throw SifException::conflict('Grouped correction original mismatch');
        $members=self::readAll($db,$uuid,$locked,true);
        $state=self::correctionState($db,$uuid,$members,$locked,$payload['idempotency_key']??null);
        $replay=$state['replay'];
        if(!array_key_exists('grouped_uc004_members',$input)){
            self::assertWholeRectification($members,$payload);
            if($state['history']!==[]&&($replay['schema']??null)!=='LEGACY_FULL')
                throw SifException::conflict('Grouped original already has a fiscal correction');
            return $payload;
        }
        if(!is_array($input['grouped_uc004_members'])||!str_starts_with($payload['idempotency_key']??'','RECTIFICATIVA|REF:'))
            throw SifException::conflict('Scoped grouped correction needs a unique reference');
        if($replay===null&&$state['terminal'])
            throw SifException::conflict('Grouped correction would overlap a terminal base');
        $history=$replay!==null?$state['replay_history']:$state['history'];
        $before=$replay['before']??$state['balances'];
        $substitution=($payload['rectification']['mode']??null)==='SUBSTITUCIO'&&$history!==[];
        $base=$substitution?self::resolveSubstitutionBase($db,$uuid,$members,$history,$before,$locked):null;
        if($substitution&&!str_starts_with((string)($input['reference']??''),'UC004-MEMBER:')
            &&!isset($payload['grouped_uc004_correction']['substitution_base']))
            throw SifException::conflict('Substitution after differences requires a family-bound proposal');
        if(str_starts_with((string)($input['reference']??''),'UC004-MEMBER:')){
            $request=$input['grouped_uc004_members'];
            usort($request,static fn($a,$b)=>$a['id_insc']<=>$b['id_insc']);
            $reference=self::proposalReference($uuid,$before,$request,$payload['rectification']['mode'],$payload['type'],$history);
            if(!hash_equals($reference,$input['reference']))throw SifException::conflict('Grouped proposal balance changed');
        }
        $proof=self::correctionPlan($uuid,$before,$input['grouped_uc004_members'],$payload);
        if($base!==null){$proof['substitution_base']=$base;$payload=self::withSubstitutionBase($payload,$base);}
        if($replay!==null&&!self::sameCorrection($replay,$proof))throw SifException::conflict('Grouped correction replay changed');
        $payload['grouped_uc004_correction']=$proof;
        return $payload;
    }

    public static function proposalReference(string $uuid,array $before,array $scope,string $mode,string $type,array $history):string
    {
        $input=['uuid'=>$uuid,'before'=>$before,'scope'=>$scope,'mode'=>$mode,'invoice_type'=>$type];
        if($mode==='SUBSTITUCIO'&&$history!==[])$input['prior_differences']=$history;
        return 'UC004-MEMBER:'.(new RectificationDecisionFingerprint())->calculate($input);
    }

    public static function assertRectification(PDO $db,string $uuid,array $payload,bool $locked):void
    {
        $input=[];
        if(isset($payload[Uc004MultilineRectificationOwner::PROOF])){
            $input[Uc004MultilineRectificationOwner::FIELD]=array_map([self::class,'money'],$payload[Uc004MultilineRectificationOwner::PROOF]['final_bases']);
        }
        if(isset($payload['grouped_uc004_correction'])){
            foreach($payload['grouped_uc004_correction']['after'] as $id=>$value)
                $input['grouped_uc004_members'][]=['id_insc'=>$id,'final_amount'=>$value];
        }
        if(self::prepareRectification($db,$uuid,$payload,$input,$locked)!==$payload)
            throw SifException::conflict('Grouped fiscal correction changed');
    }

    /** A classification of the same original/type is insufficient: require
     * the scoped correction confirmed by UC005, not another member's approval. */
    public static function assertApprovedMemberCorrection(PDO $db,string $original,string $rectifying,int $id,array $event):void
    {
        if(Journal::discover($db,$original)!==null){
            Uc004MultilineMemberAccount::assertApproved($db,Journal::snapshot($db,$original),$rectifying,$id,$event);
            return;
        }
        $members=self::readAll($db,$original,true,true);
        $state=self::correctionState($db,$original,$members,true);
        $proof=$state['history'][$rectifying]??null;
        if(!$proof||!isset($proof['before'][$id])||self::cents($proof['before'][$id])<=self::cents($proof['after'][$id]))
            throw SifException::conflict('Grouped rectification does not reduce this member');
        // Legacy whole reversals have no scoped approval; leave them to review.
        $approval=json_decode((string)($event['CHANGESET_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $fingerprint=$approval['correction_fingerprint']??null;
        $input=$approval['correction']??null;
        if($proof['schema']!=='UC004_MEMBER_CORRECTION_V1'||!is_array($input)||!is_string($fingerprint)
            ||!hash_equals($fingerprint,(new RectificationDecisionFingerprint())->calculate($input))
            ||!is_array($input['grouped_uc004_members']??null))
            throw SifException::conflict('Grouped rectification lacks scope-bound classification');
        $rows=self::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
            AND ACTION='RECTIFICATION_CONFIRM' AND RESULT='SUCCEEDED' FOR UPDATE",[$rectifying],2);
        if(count($rows)!==1)throw SifException::conflict('Grouped correction confirmation evidence missing');
        $confirmed=json_decode((string)$rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        if(($confirmed['classification']['correction_fingerprint']??null)!==$fingerprint
            ||($confirmed['classification']['source_fingerprint']??null)!==($approval['source_fingerprint']??null)
            ||!self::sameCorrection($confirmed['grouped_uc004_correction']??null,$proof))
            throw SifException::conflict('Grouped correction confirmation differs from approved scope');
    }

    /** Cumulative approved member reductions; only the last member-changing
     * document can authorize a cancellation against this current balance. */
    public static function cancellationEffect(PDO $db,string $original,int $id,string $latest):array
    {
        $members=self::readAll($db,$original,true,true);
        $state=self::correctionState($db,$original,$members,true);
        if(!isset($members[$id]))throw SifException::conflict('Grouped cancellation member missing');
        $effects=[];$total=0;
        foreach($state['history'] as $uuid=>$proof){
            $effect=self::cents($proof['before'][$id])-self::cents($proof['after'][$id]);
            if($effect===0)continue;
            if($proof['schema']==='UC004_MULTILINE_MEMBER_EFFECT_V1')Uc004MultilineMemberAccount::assertConfirmed($db,$uuid,$proof['native']);
            else {
                if($proof['schema']!=='UC004_MEMBER_CORRECTION_V1')throw SifException::conflict('Legacy member correction requires review');
                self::assertConfirmation($db,$uuid,$proof,true);
            }
            $effects[$uuid]=$effect;$total+=$effect;
        }
        if(array_key_last($effects)!==$latest||$total!==self::cents($members[$id]['TOTAL'])-self::cents($state['balances'][$id]))
            throw SifException::conflict('Cancellation must bind the latest member fiscal correction');
        return ['effects'=>$effects,'reduction'=>$total,'net'=>$state['balances'][$id]];
    }

    public static function closesOriginal(array $payload):bool
    {
        if(isset($payload[Uc004MultilineRectificationOwner::PROOF])){
            $p=$payload[Uc004MultilineRectificationOwner::PROOF];
            // Difference leaves the original open; substitution closes it.
            return $p['mode']==='SUBSTITUCIO'||($p['remaining_total']??null)===0;
        }
        $proof=$payload['grouped_uc004_correction']??null;
        return $proof===null||$proof['mode']==='SUBSTITUCIO'||array_sum(array_map([self::class,'cents'],$proof['after']))===0;
    }

    /** Single-member manual collection is deliberately narrower than
     * receipt-wide collection. Do not assign a member's bank receipt by FIFO
     * across other persons, or silently reuse unrelated money.
     */
    public static function assertMemberCollection(PDO $db,string $uuid,int $id,int $idpag,int $net,int $paid,bool $locked):array
    {
        if(Journal::discover($db,$uuid)!==null){
            $a=Journal::snapshot($db,$uuid);
            Uc004MultilineMemberAccount::assertMember($db,$a,$id,$idpag,$net,$paid);
            return Uc004MultilineMemberAccount::members($a,false)[$id];
        }
        $members=self::readAll($db,$uuid,$locked);
        $balance=self::paidByMember($db,$uuid,$members,$locked);
        if(!isset($members[$id])||(string)$members[$id]['IDPAG']!==(string)$idpag
            ||self::cents($members[$id]['TOTAL'])!==$net||$balance[$id]!==$paid)
            throw SifException::conflict('Grouped member commercial and fiscal balances differ');
        $suffix=$locked?' FOR UPDATE':'';
        $other=self::rows($db,"SELECT p.UUID_PAYMENT FROM payment_transaction p WHERE p.IDPAG=?
            AND (p.ESTAT<>'CONFIRMED' OR p.TIPUS_MOVIMENT<>'CHARGE' OR NOT EXISTS
                (SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=?))
            LIMIT 1".$suffix,[$idpag,$uuid],1);
        $foreign=self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE
            (ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?) AND
            (MOVEMENT_TYPE<>'EXTERNAL_ALLOCATION' OR UUID_FACTURA IS NULL OR UUID_FACTURA<>?)
            LIMIT 1".$suffix,[$id,$id,$uuid],1);
        if($other!==[]||$foreign!==[])throw SifException::conflict('Grouped member money needs lifecycle reconciliation');
        return $members[$id];
    }

    public static function money(int $cents):string
    { return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT); }

    /** Full negative difference has unambiguous membership. Other fiscal
     * corrections must not infer the affected participant from an amount.
     */
    public static function assertWholeRectification(array $members,array $payload):void
    {
        $sum=0;foreach($members as $m)$sum+=self::cents($m['TOTAL']);
        $t=$payload['totals']??[];$lines=$payload['lines']??[];
        if(($payload['rectification']['mode']??null)!=='DIFERENCIES'
            ||($t['total']??null)!=='-'.self::money($sum)
            ||($t['iva_regim']??null)!=='EXEMPT'||($t['iva_import']??null)!=='0.00'
            ||($t['exemption_reason']??null)!=='E1'||count($lines)!==1
            ||($lines[0]['total']??null)!==$t['total'])
            throw SifException::conflict('Grouped UC004 rectification needs explicit member attribution; only whole negative difference is unambiguous');
    }

    public static function bind(array $map,array $claims,array $rels,array $line,string $key):array
    {
        $seen=[];$bound=[];
        foreach($claims as $c){
            $id=(int)($c['SOURCE_ID']??0);
            if(!isset($map[$id])||isset($seen[$id])||(string)$id!==(string)$c['SOURCE_ID']
                ||$c['SOURCE_TYPE']!=='INSCRIPCIO'||$c['IDEMPOTENCY_KEY']!==$key)
                throw SifException::conflict('Invalid grouped coverage claim');
            $seen[$id]=true;
        }
        foreach($rels as $r){
            $id=(int)($r['SOURCE_ID']??0);
            if(!isset($seen[$id])||isset($bound[$id])||(string)$id!==(string)$r['SOURCE_ID']
                ||$r['SOURCE_TYPE']!=='INSCRIPCIO'||$r['RELATION_TYPE']!=='ORIGIN'
                ||(string)$r['ID_FACTURA_LINIA']!==(string)$line['ID']
                ||(string)($r['IDPAG']??'')!==(string)($map[$id]['idpag']??''))
                throw SifException::conflict('Invalid grouped fiscal line relation');
            $bound[$id]=array_replace($line,['TOTAL'=>$map[$id]['amount'],'IDPAG'=>$map[$id]['idpag'],'SHARED_UC004'=>count($map)>1]);
        }
        ksort($bound,SORT_NUMERIC);
        if(array_keys($bound)!==array_keys($map)||count($seen)!==count($map))throw SifException::conflict('Incomplete grouped coverage');
        return $bound;
    }

    public static function belongsToMember(array $movement,int $id):bool
    {
        $field=($movement['MOVEMENT_TYPE']??null)==='REFUND_EXIT'?'ID_INSC_ORIGEN':'ID_INSC_DESTI';
        return (string)($movement[$field]??'')===(string)$id;
    }

    private static function cents(mixed $v):int
    {
        if(!is_string($v)||preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$v)!==1)
            throw SifException::conflict('Invalid grouped exact monetary amount');
        return (int)str_replace('.','',$v);
    }

    private static function rows(PDO $db,string $sql,array $args,int $limit):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Grouped evidence unavailable');
        try{$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)>$limit||$q->errorCode()!=='00000')throw SifException::conflict('Grouped evidence ambiguous');
            return $rows;
        }finally{$q->closeCursor();}
    }
}
