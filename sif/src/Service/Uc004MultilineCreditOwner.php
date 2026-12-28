<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** The UC029 approval owns the credit exit; the UC086 approval owns the
 * application. Neither an invoice recipient nor a generic payment is authority. */
final class Uc004MultilineCreditOwner
{
    private static ?array $creating=null;

    public static function locked(PDO $db,string $uuid):?array
    {
        $targets=Journal::discover($db,$uuid);
        if($targets===null)return null;
        if(!$db->inTransaction()||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
            throw SifException::conflict('UC004 credit requires the transitional owner');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,Uc004MultilinePaymentOwner::memberIds($targets));
        $a=(new Journal())->account($db,$uuid);
        if($a['targets']!==$targets)throw SifException::conflict('UC004 credit topology changed');
        return $a;
    }

    public static function lockApplicationScope(PDO $db,string $destination,string $credit):void
    {
        $targets=Journal::discover($db,$destination);
        $c=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA_ORIGEN FROM credit_balance WHERE UUID_CREDIT=?',[$credit]);
        $source=isset($c[0]['UUID_FACTURA_ORIGEN'])?Journal::discover($db,$c[0]['UUID_FACTURA_ORIGEN']):null;
        if($targets===null&&$source===null)return;
        if(!$db->inTransaction()||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
            throw SifException::conflict('UC004 compensation transitional scope unavailable');
        $ids=array_merge(Uc004MultilinePaymentOwner::memberIds($targets??[]),Uc004MultilinePaymentOwner::memberIds($source??[]));
        if($targets===null){
            foreach(InvoicePaymentLinkService::rows($db,"SELECT SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO'",[$destination]) as $line)
                if(ctype_digit((string)$line['SOURCE_ID'])&&(int)$line['SOURCE_ID']>0)$ids[]=(int)$line['SOURCE_ID'];
        }
        $ids=array_unique($ids);
        sort($ids,SORT_NUMERIC);SensitiveDiscountPaymentFence::lockAndAssertIds($db,array_values($ids));
    }

    /** Preview and confirmation use the identical locked source and selection.
     * Reserve only residual native lots, not the aggregate paid amount. */
    public static function source(PDO $db,array $input,array $a):array
    {
        $id=$input['source_enrollment_id'];$target='M:'.$id;$uuid=$a['uuid'];
        $amount=Uc004MultilineEconomicPlan::cents($input['amount']);
        $history=Uc004MultilineMemberAccount::corrections($db,$a)['history'];
        $correction=$history[$input['uuid_factura_rectificativa']]??null;
        $before=$correction['before'][$id]??null;$after=$correction['after'][$id]??null;
        if($before===null||$after===null||!isset($a['targets'][$target]))
            throw SifException::conflict('UC004 credit requires an approved member correction');
        $released=Uc004MultilineEconomicPlan::cents($before)-Uc004MultilineEconomicPlan::cents($after);
        $already=0;
        foreach($a['events'] as $event)if($event['kind']==='CREDIT_CREATE'&&($event['rectification_uuid']??null)===$input['uuid_factura_rectificativa'])
            foreach($event['refunds'] as $slice)if($slice['target']===$target)$already+=$slice['amount'];
        $available=min($a['state']['excess'][$target],max(0,$released-$already));
        if($amount<=0||$amount>$available)throw SifException::conflict('UC004 credit exceeds corrected member excess');
        Uc004MultilineWebProjection::assertSharedAcknowledged($db,$a);
        Uc004MultilineWebProjection::assertNativeFunds($db,$a,$id);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        $rows=InvoicePaymentLinkService::rows($db,"SELECT * FROM enrollment_fund_movement WHERE UUID_FACTURA=? AND ID_INSC_DESTI=?
            AND MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION') ORDER BY ID FOR UPDATE",[$uuid,$id]);
        $sources=[];$parts=[];$physical=[];$left=$amount;
        foreach($rows as $m){
            $lot=$m['UUID_MOVEMENT'];$pay=$m['UUID_PAYMENT'];
            if(!isset($a['state']['roots'][$pay][$target])||(int)$m['ID_FACTURA_LINIA']!==$a['course_line_id']
                ||$m['CURRENCY']!=='EUR'||InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? FOR UPDATE',[$lot])!==[])
                throw SifException::conflict('UC004 credit source lot differs');
            $used=0;
            foreach(InvoicePaymentLinkService::rows($db,"SELECT p.IMPORT FROM enrollment_fund_movement_provenance p
                JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
                WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES' AND NOT EXISTS
                (SELECT 1 FROM enrollment_fund_movement r WHERE r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT AND r.MOVEMENT_TYPE='REVERSAL') FOR UPDATE",[$lot]) as $edge)
                $used+=Uc004MultilineEconomicPlan::cents($edge['IMPORT']);
            $remaining=Uc004MultilineEconomicPlan::cents($m['IMPORT'])-$used;
            if($remaining<0)throw SifException::conflict('UC004 credit source overdrawn');
            if($remaining===0||$left===0)continue;
            if(LateDiscountFamilyReservedLotFence::isReserved($db,$lot))continue;
            $held=0;
            foreach(InvoicePaymentLinkService::rows($db,'SELECT reserved_cents FROM pending_refund_lot WHERE lot_uuid=? AND reserved_cents>0 FOR UPDATE',[$lot]) as $r)
                $held+=(int)$r['reserved_cents'];
            if($held>$remaining)throw SifException::conflict('UC004 reserved lot exceeds remaining funds');
            $remaining-=$held;if($remaining===0)continue;
            // Do not infer the original payer of compensation from the fiscal recipient.
            if($m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'){
                $graph=RefundRegistrationMonetaryLineage::inspectHistoricalAllocation($db,$m);
                foreach($graph['payments'] as $p)if($p['TIPUS_MOVIMENT']==='CHARGE')$physical[$p['UUID_PAYMENT']]=true;
            }else $physical[$pay]=true;
            $n=min($left,$remaining);$parts[$lot]=$n;$left-=$n;
            $sources[]=['UUID_MOVEMENT'=>$lot,'UUID_PAYMENT'=>$pay,'IMPORT'=>GroupedUc004Coverage::money($n)];
        }
        if($left!==0)throw SifException::conflict('UC004 no unreserved monetary lots for credit');
        ksort($parts,SORT_STRING);ksort($physical,SORT_STRING);
        $invoice=InvoicePaymentLinkService::one($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        return ['invoice'=>$invoice,'native_account_hash'=>$a['hash'],'native_events'=>$a['events'],'native_parts'=>$parts,
            'sources'=>$sources,'physical_payment_uuids'=>array_keys($physical),'available'=>GroupedUc004Coverage::money($available),
            'effective_due'=>GroupedUc004Coverage::money($a['state']['balances'][$target]['total']),
            'net_paid'=>GroupedUc004Coverage::money($a['state']['paid'][$target])];
    }

    public static function create(PDO $db,array $input,array $source,callable $persist):array
    {
        if(!isset($source['native_parts']))return $persist();
        if(self::$creating!==null)throw SifException::conflict('UC004 nested credit exit');
        $a=self::locked($db,$input['uuid_factura_origen']);
        if($a===null||self::source($db,$input,$a)!==$source)throw SifException::conflict('UC004 credit proposal changed');
        self::$creating=['db'=>$db,'root'=>$a['uuid'],'parts'=>$source['native_parts']];
        try{
            $result=$persist();
            $uuid=$result['uuid_credit'];$target='M:'.$input['source_enrollment_id'];$slices=[];
            foreach($source['sources'] as $lot)$slices[$lot['UUID_PAYMENT']]=($slices[$lot['UUID_PAYMENT']]??0)+Uc004MultilineEconomicPlan::cents($lot['IMPORT']);
            ksort($slices,SORT_STRING);$refunds=[];
            foreach($slices as $pay=>$cents)$refunds[]=['target'=>$target,'charge_uuid'=>$pay,'amount'=>$cents];
            $e=['kind'=>'CREDIT_CREATE','uuid'=>$uuid,'amount'=>Uc004MultilineEconomicPlan::cents($input['amount']),
                'rectification_uuid'=>$input['uuid_factura_rectificativa'],'refunds'=>$refunds];
            $state=(new Journal())->append($db,$a['uuid'],$e)['state'];
            Uc004MultilinePaymentOwner::refreshStatus($db,$a['uuid'],$state);
            return $result+['uc004_projection_required'=>true];
        }finally{self::$creating=null;}
    }

    public static function parts(PDO $db,array $payload):?array
    {
        $root=$payload['uuid_factura_origen']??null;
        if(!is_string($root)||Journal::discover($db,$root)===null)return null;
        if(self::$creating===null||self::$creating['db']!==$db||self::$creating['root']!==$root)
            throw SifException::conflict('UC004 credit creation requires the confirmed UC029 source');
        return self::$creating['parts'];
    }

    /** Reservation-only authority of a committed UC029 credit. The
     * independent UC028 owner still decides beneficiary and cash return. */
    public static function approvedCreditOwner(PDO $db,array $credit,array $physicalPayments):?string
    {
        return self::approvedCreditOwnership($db,$credit,$physicalPayments)['owner_key']??null;
    }

    public static function approvedCreditOwnership(PDO $db,array $credit,array $physicalPayments):?array
    {
        $key=$credit['IDEMPOTENCY_KEY']??'';
        if(!is_string($key)||!preg_match('/^UC029\|RIGHT\|([a-f0-9]{64})$/D',$key,$m))return null;
        $rows=InvoicePaymentLinkService::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='CREDIT_CREATION_CASE' AND RESOURCE_ID=? AND ACTION='CREDIT_CREATION_COMPLETED' AND RESULT='SUCCEEDED' FOR UPDATE",[$m[1]]);
        if(count($rows)!==1)return null;
        $case=json_decode($rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR)['case']??null;
        $input=$case['input']??[];$approval=$case['ownership_approval']??[];
        if(($case['case_id']??null)!==$m[1]||($case['state']??null)!=='COMPLETED'
            ||($case['result']['uuid_credit']??null)!==$credit['UUID_CREDIT']
            ||(!in_array($credit['HOLDER_TYPE']??null,['PERSON','ENTITY'],true))
            ||empty($credit['HOLDER_NIF_CIF'])
            ||($case['completed_by']??null)!==($case['actor_id']??null)||empty($case['completed_by'])
            ||($input['uuid_factura_origen']??null)!==$credit['UUID_FACTURA_ORIGEN']
            ||($input['uuid_factura_rectificativa']??null)!==$credit['UUID_FACTURA_RECTIFICATIVA']
            ||($input['holder_type']??null)!==$credit['HOLDER_TYPE']
            ||($input['holder_nif_cif']??null)!==$credit['HOLDER_NIF_CIF']
            ||($input['holder_name']??null)!==$credit['HOLDER_NOM_RAO']
            ||Uc004MultilineEconomicPlan::cents($input['amount']??null)!==Uc004MultilineEconomicPlan::cents($credit['IMPORT_ORIGINAL'])
            ||($input['ownership_confirmed']??null)!==true||($input['consent_confirmed']??null)!==true
            ||($approval['evidence_source']??null)!=='ACCOUNTING_APPROVED'||empty($approval['source_payment_uuids'])
            ||($approval['verified_by']??null)!==$case['actor_id']
            ||empty($input['ownership_evidence_ref'])||empty($input['consent_evidence_ref'])
            ||($approval['evidence_ref']??null)!==$input['ownership_evidence_ref']
            ||($approval['consent_ref']??null)!==$input['consent_evidence_ref'])return null;
        $approved=$approval['source_payment_uuids'];sort($approved,SORT_STRING);sort($physicalPayments,SORT_STRING);
        if($approved!==$physicalPayments)return null;
        $snapshot=$case;unset($snapshot['preview_hash'],$snapshot['result'],$snapshot['completed_by']);$snapshot['state']='PREVIEWED';
        // Same canonical hash as the UC029 case loader.
        if(!is_string($case['preview_hash']??null)||!hash_equals($case['preview_hash'],(new PayloadIdempotencyValidator())->calculateHash($snapshot)))return null;
        return ['owner_key'=>hash('sha256',$credit['HOLDER_TYPE'].'|'.$credit['HOLDER_NIF_CIF']),
            'basis'=>$input['ownership_basis']??null,'approval_hash'=>$case['preview_hash']];
    }

    /** Native credit -> an ordinary, exactly attributed F1. No generic
     * destination, commercial specialist or free fiscal line is inferred.
     * The owner checks the same immutable ledger in preview and confirmation. */
    public static function ordinaryDestination(PDO $db,array $credit,array $invoice,array $payload,bool $replay=false):?array
    {
        $origin=$credit['UUID_FACTURA_ORIGEN']??null;
        $uuid=$invoice['UUID_FACTURA'];
        if(!is_string($origin)||Journal::discover($db,$origin)===null||Journal::discover($db,$uuid)!==null)return null;
        $a=self::locked($db,$origin);
        $id=$payload['target_enrollment_id']??null;
        if(!is_int($id)||$id<1||empty($credit['HOLDER_NIF_CIF'])||!empty($payload['uuid_operation'])
            ||($invoice['TIPUS_FACTURA']??null)!=='F1'||($invoice['TIPUS_SERIE']??null)!=='A'
            ||($invoice['ESTAT_FACTURA']??null)!=='ISSUED')
            throw SifException::conflict('UC004 compensation requires an ordinary issued member invoice');
        $lines=InvoicePaymentLinkService::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
        if(count($lines)!==1||$lines[0]['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$lines[0]['SOURCE_ID']!==(string)$id
            ||Uc004MultilineEconomicPlan::cents($lines[0]['TOTAL'])!==Uc004MultilineEconomicPlan::cents($invoice['TOTAL']))
            throw SifException::conflict('UC004 ordinary destination has ambiguous fiscal coverage');
        $line=(int)$lines[0]['ID'];
        if(InvoicePaymentLinkService::rows($db,'SELECT UUID_LINE FROM operation_line_invoice_link WHERE FACTURA_LINE_ID=? FOR UPDATE',[$line])!==[])
            throw SifException::conflict('UC004 destination requires its commercial specialist');
        foreach(InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]) as $r)
            if(!in_array($r['SOURCE_TYPE'],['INSCRIPCIO','CURS','COURSE'],true)
                ||($r['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$r['SOURCE_ID']!==(string)$id))
                throw SifException::conflict('UC004 ordinary destination has foreign relation');
        foreach(InvoicePaymentLinkService::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
            WHERE f.UUID_FACTURA<>? AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
            AND (EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            OR EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?))",[$uuid,$id,$id]) as $other)
            throw SifException::conflict('UC004 ordinary destination has overlapping fiscal roots');
        // Validate every incoming lot against the complete confirmed receipt
        // ledger. An unattributed, foreign or already adjusted fund is REVIEW.
        $expected=[];$actual=[];
        foreach(InvoicePaymentLinkService::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT AS RECEIPT_AMOUNT,a.IMPORT_ASSIGNAT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? FOR UPDATE",[$uuid]) as $r){
            $pay=$r['UUID_PAYMENT'];$n=Uc004MultilineEconomicPlan::cents($r['IMPORT_ASSIGNAT']);
            if(isset($expected[$pay])||$r['ESTAT']!=='CONFIRMED'||!in_array($r['TIPUS_MOVIMENT'],['CHARGE','COMPENSATION'],true)
                ||$n<=0||$n!==Uc004MultilineEconomicPlan::cents($r['RECEIPT_AMOUNT']))
                throw SifException::conflict('UC004 ordinary destination receipt requires reconciliation');
            $expected[$pay]=[$r['TIPUS_MOVIMENT'],$n];
        }
        foreach(InvoicePaymentLinkService::rows($db,'SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? OR UUID_FACTURA=? FOR UPDATE',[$id,$id,$uuid]) as $m){
            $pay=$m['UUID_PAYMENT'];$kind=match($m['MOVEMENT_TYPE']){'EXTERNAL_ALLOCATION'=>'CHARGE','COMPENSATION_ALLOCATION'=>'COMPENSATION',default=>null};
            if($kind===null||$m['UUID_FACTURA']!==$uuid||(int)$m['ID_FACTURA_LINIA']!==$line||(int)$m['ID_INSC_DESTI']!==$id
                ||$m['CURRENCY']!=='EUR'||isset($actual[$pay]))
                throw SifException::conflict('UC004 ordinary destination has foreign or adjusted funds');
            $actual[$pay]=[$kind,Uc004MultilineEconomicPlan::cents($m['IMPORT'])];
            if($kind==='COMPENSATION')RefundRegistrationMonetaryLineage::inspectHistoricalAllocation($db,$m);
            else (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$pay);
        }
        ksort($expected);ksort($actual);
        if($expected!==$actual)throw SifException::conflict('UC004 ordinary destination lacks exact fund attribution');
        $proof=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$credit);
        $owner=self::approvedCreditOwner($db,$credit,$proof['original_receipts']);
        if($owner===null)throw SifException::conflict('UC004 native credit holder approval unavailable');
        if(!$replay){
            Uc004MultilineWebProjection::assertSharedAcknowledged($db,$a);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        }
        return ['enrollment'=>$id,'line'=>$line,'owner'=>$owner,'receipts'=>$proof['original_receipts'],
            'source_hash'=>$a['hash'],'source_events'=>$a['events'],'destination_receipts'=>$expected];
    }

    /** A single enrollment-scoped application in existing UC086. No
     * promotional credit, free-line reassignment or automatic wallet spend. */
    public static function application(PDO $db,array $a,array $credit,array $payload):array
    {
        $id=$payload['target_enrollment_id']??null;$target='M:'.$id;
        if(!is_int($id)||!isset($a['targets'][$target])||empty($credit['HOLDER_NIF_CIF']))
            throw SifException::conflict('UC004 compensation requires a specific member and verified holder');
        $amount=Uc004MultilineEconomicPlan::cents($payload['amount']);
        Uc004MultilineWebProjection::assertSharedAcknowledged($db,$a);
        Uc004MultilineWebProjection::assertNativeFunds($db,$a,$id);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$credit);
        return Uc004MultilineEconomicPlan::charge($a['targets'],$a['state']['balances'],$a['state']['paid'],$amount,[$target=>$amount]);
    }
}
