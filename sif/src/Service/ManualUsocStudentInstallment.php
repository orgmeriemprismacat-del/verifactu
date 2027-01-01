<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{LegacyUsocSnapshotRepository,InvoiceDocumentSnapshotRepository,SharedInstallmentCommercialCoverageRepository,UsocFinancingCaseRepository};

/** UC019A student receipts: one continuous, exclusive ledger shared by
 * manual transfer and original signed Redsys installments. */
final class ManualUsocStudentInstallment
{
    private const PREFIX='INTRANET|USOC_STUDENT_PART|';
    public static function isKey(mixed $key):bool
    { return is_string($key)&&(str_starts_with($key,self::PREFIX)||str_starts_with($key,'REDSYS|USOC_STUDENT_PART|')); }

    public static function issueKey(int $idpag,int $before,string $reference):string
    { return self::PREFIX.hash('sha256',json_encode([$idpag,$before,$reference],JSON_THROW_ON_ERROR)); }

    public static function cardEnabled():bool
    {return ManualLinkedRuntime::devWriteEnabled('SPECIALIST');}

    /** New immutable owner after verified retirement, never rewrite amount/channel. */
    public static function nextAttempt(array $ledger):int
    {return isset($ledger['pending_card'])?$ledger['pending_card']['attempt']:(isset($ledger['retired_card'])?$ledger['retired_card']['attempt']+1:0);}

    public static function fractionSource(int $id,int $idpag,int $before,int $attempt=0):string
    {if($id<1||$idpag<1||$before<0||$before>=1000||$attempt<0||$attempt>1000)self::conflict();
        return 'ID_INSC:'.$id.'|IDPAG:'.$idpag.'|FRACTION:'.$before.($attempt>0?'|RETRY:'.$attempt:'');}

    public static function cardKey(int $idpag,int $before,string $order):string
    {return 'REDSYS|USOC_STUDENT_PART|'.hash('sha256',json_encode([$idpag,$before,$order],JSON_THROW_ON_ERROR));}

    public static function familyExists(PDO $db,int $id,int $idpag):bool
    {return self::rows($db,"SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_TYPE='USOC_ALUMNE' AND SOURCE_ID LIKE ? LIMIT 1",['ID_INSC:'.$id.'|IDPAG:%|FRACTION:%'])!==[];}

    public static function fingerprint(array $plan):string
    {unset($plan['pending_card'],$plan['retired_card']);return hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR));}

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('USOC installment evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    private static function one(PDO $db,string $sql,array $args):?array
    {
        $r=self::rows($db,$sql,$args);
        if(count($r)>1)throw SifException::conflict('Ambiguous USOC student evidence');
        return $r[0]??null;
    }
    private static function conflict():never
    {throw SifException::conflict('USOC student installment ledger requires reconciliation');}
    private static function cents(mixed $v):int
    {return DecimalAmount::cents($v);}
    /** Pure cent conservation, including out-of-order or duplicated intervals. */
    public static function plan(array $fractions,int $cap):array
    {
        if($cap!==1000||count($fractions)>$cap)self::conflict();
        usort($fractions,static fn($a,$b)=>$a['before']<=>$b['before']);
        $paid=0;$invoices=[];$payments=[];$lots=[];$recipient=null;$quote=null;$date=null;
        foreach($fractions as $f){
            if($f['before']!==$paid||!is_int($f['amount'])||$f['amount']<=0||$paid+$f['amount']>$cap
                ||in_array($f['invoice'],$invoices,true)||in_array($f['payment'],$payments,true)||in_array($f['lot'],$lots,true)
                ||($recipient!==null&&$recipient!==$f['recipient'])||($quote!==null&&$quote!==$f['quote']))self::conflict();
            $paid+=$f['amount'];$invoices[]=$f['invoice'];$payments[]=$f['payment'];$lots[]=$f['lot'];
            $recipient=$f['recipient'];$quote=$f['quote'];$date=max($date??$f['date'],$f['date']);
        }
        return ['paid'=>DecimalAmount::format($paid),'pending'=>DecimalAmount::format($cap-$paid),'invoices'=>$invoices,
            'payments'=>$payments,'lots'=>$lots,'recipient'=>$recipient,'quote'=>$quote,'date'=>$date];
    }

    /** Read actual immutable commercial, fiscal and monetary identities. */
    public static function ledger(PDO $db,int $id,int $idpag,string $cap,bool $lock=false,bool $allowEntity=false,?string $currentOrder=null):array
    {
        return self::readLedger($db,$id,$idpag,$cap,$lock,$allowEntity,$currentOrder,false);
    }

    /** Read-only UC028 origin proof; not an authority to open another checkout.
     * Original intervals and every signed TPV receipt remain mandatory.
     * Existing completed direct UC028 refunds are context, not new money. */
    public static function refundOrigins(PDO $db,int $id,int $idpag):array
    {
        if(!$db->inTransaction())self::conflict();
        return self::readLedger($db,$id,$idpag,'10.00',true,true,null,true);
    }

    private static function readLedger(PDO $db,int $id,int $idpag,string $cap,bool $lock,bool $allowEntity,?string $currentOrder,bool $refundRead):array
    {
        if($id<1||$idpag<1||($lock&&!$db->inTransaction()))self::conflict();
        $suffix=$lock?' FOR UPDATE':'';
        $base='ID_INSC:'.$id.'|IDPAG:'.$idpag;
        $ops=self::rows($db,"SELECT * FROM commercial_operation WHERE SOURCE_TYPE='USOC_ALUMNE' AND (SOURCE_ID=? OR SOURCE_ID LIKE ?) ORDER BY SOURCE_ID LIMIT 1001".$suffix,[$base,$base.'|FRACTION:%']);
        $fractions=[];$acceptedIntents=[];$pendingCard=null;$cardPrefixes=[];$intervalAttempts=[];$edition=null;$refunds=[];$refunded=0;
        foreach($ops as $op){
            if(!preg_match('/^'.preg_quote($base,'/').'\|FRACTION:(0|[1-9][0-9]{0,3})(?:\|RETRY:([1-9][0-9]{0,3}))?$/D',$op['SOURCE_ID'],$m)
                ||$op['OPERATION_TYPE']!=='USOC_STUDENT_INVOICE'||!in_array($op['SOURCE_CHANNEL'],['INTRANET','REDSYS'],true))self::conflict();
            $before=(int)$m[1];$attempt=(int)($m[2]??0);$amount=self::cents($op['NET_AMOUNT']);
            if(isset($intervalAttempts[$before][$attempt])||$amount<=0||$before+$amount>self::cents($cap))self::conflict();
            if($op['IDEMPOTENCY_KEY']!=='UC019A|USOC_STUDENT_INSTALLMENT|'.$op['SOURCE_ID']
                ||$op['GROSS_AMOUNT']!==$op['NET_AMOUNT']||self::cents($op['DISCOUNT_AMOUNT'])!==0||$op['CURRENCY']!=='EUR')self::conflict();
            $price=json_decode($op['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $quote=$price['approved_contract']??null;
            if(($price['student_installment_before']??null)!==$before||!is_array($quote)
                ||($quote['student_amount']??null)!==$cap||($price['net_amount']??null)!==$op['NET_AMOUNT']
                ||($price['id_insc']??null)!==$id||($price['idpag']??null)!==$idpag)self::conflict();
            ksort($quote,SORT_STRING);
            if($refundRead){
                $e=$price['course_edition']??null;$course=$price['course_code']??null;
                if(!is_string($e)||!preg_match('~^[0-9]{4}/(?:0[1-9]|1[0-2])$~D',$e)
                    ||!is_string($course)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$course)
                    ||($price['leg']??null)!=='USOC_ALUMNE')self::conflict();
                $currentEdition=str_replace('/',':',$e).':'.$course;
                if($edition!==null&&$edition!==$currentEdition)self::conflict();
                $edition=$currentEdition;
            }
            $card=$op['SOURCE_CHANNEL']==='REDSYS';
            $intent=null;$order=null;$marker=null;$cardSnapshot=null;
            if($card){
                // The commercial interval survives a bank decline or an externally
                // verified expiry. No old order can count as a collected receipt.
                $retired=self::retiredAttempts($db,$op,$id,$idpag,$before,$amount,$quote,$lock);
                foreach($retired as $old){
                    $acceptedIntents[]=$old['uuid_intent'];
                    $cardPrefixes[]=[$before,$old['ledger_hash']];
                }
                if($op['STATUS']==='READY_FOR_PAYMENT'){
                    if($retired===[]||$op['UUID_INTENT']!==null
                        ||$op['UUID_FACTURA']!==null||$op['UUID_PAYMENT']!==null)self::conflict();
                    $intervalAttempts[$before][$attempt]=$retired[0]+['retired'=>true,'attempt'=>$attempt];
                    continue;
                }
                $intent=self::one($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=?'.$suffix,[$op['UUID_INTENT']]);
                $order=$intent['DS_ORDER']??null;
                if(!$intent||!is_string($order)||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)
                    ||(int)$intent['IDPAG']!==$idpag||$intent['SOURCE_TYPE']!=='USOC_ALUMNE'||(string)$intent['SOURCE_ID']!==(string)$id
                    ||$intent['CURRENCY']!=='EUR'||self::cents($intent['EXPECTED_AMOUNT'])!==$amount
                    ||in_array($intent['STATUS'],['CANCELLED','REVIEW'],true))self::conflict();
                $cardSnapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                (new UsocIntentSnapshotValidator())->validateFrozenForEmission($cardSnapshot);
                $marker=$cardSnapshot['student_installment']??null;
                $frozenQuote=array_intersect_key($cardSnapshot['usoc'],$quote);ksort($frozenQuote,SORT_STRING);
                if(!$marker||$marker['before_cents']!==$before||self::cents($cardSnapshot['payment']['amount'])!==$amount
                    ||($cardSnapshot['operation']['uuid']??null)!==$op['UUID_OPERATION']||$frozenQuote!==$quote)self::conflict();
                $acceptedIntents[]=$intent['UUID_INTENT'];
                $cardPrefixes[]=[$before,$marker['ledger_hash']];
                if($retired!==[]&&$retired[0]['recipient']!==SharedInstallmentCommercialCoverageRepository::billingIdentity($cardSnapshot['confirmed_billing']))self::conflict();
                if($op['STATUS']==='INTENT_CREATED'&&$op['UUID_FACTURA']===null&&$op['UUID_PAYMENT']===null){
                    if($currentOrder!==$order||$pendingCard!==null||$intent['STATUS']!=='PENDING')self::conflict();
                    $pendingCard=['order'=>$order,'before'=>$before,'amount'=>$amount,'uuid_intent'=>$intent['UUID_INTENT'],
                        'uuid_operation'=>$op['UUID_OPERATION'],'recipient'=>SharedInstallmentCommercialCoverageRepository::billingIdentity($cardSnapshot['confirmed_billing']),
                        'quote'=>$quote,'ledger_hash'=>$marker['ledger_hash'],'attempt'=>$attempt];
                    $intervalAttempts[$before][$attempt]=$pendingCard+['retired'=>false];
                    continue;
                }
            }elseif($op['UUID_INTENT']!==null)self::conflict();
            if($op['STATUS']!=='INVOICED'||!is_string($op['UUID_FACTURA'])||!is_string($op['UUID_PAYMENT']))self::conflict();
            $uuid=$op['UUID_FACTURA'];$payment=$op['UUID_PAYMENT'];
            $f=self::one($db,'SELECT IDEMPOTENCY_KEY,TOTAL,ESTAT_FACTURA,ESTAT_COBRAMENT,TIPUS_FACTURA,TIPUS_SERIE,SOURCE_CHANNEL FROM factura WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            if(!$f||!self::isKey($f['IDEMPOTENCY_KEY'])||$f['SOURCE_CHANNEL']!==$op['SOURCE_CHANNEL']||!in_array($f['ESTAT_FACTURA'],$refundRead?['ISSUED','RECTIFIED']:['ISSUED'],true)
                ||!in_array($f['ESTAT_COBRAMENT'],$refundRead?['PAID','PARTIALLY_REFUNDED','REFUNDED']:['PAID'],true)||$f['TIPUS_FACTURA']!=='F1'||$f['TIPUS_SERIE']!=='A'||self::cents($f['TOTAL'])!==$amount
                ||(!$refundRead&&self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1'.$suffix,[$uuid])))self::conflict();
            $r=self::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            $line=self::one($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            if(!$r||$r['SOURCE_TYPE']!=='INSCRIPCIO'||(int)$r['SOURCE_ID']!==$id||(int)$r['IDPAG']!==$idpag||$r['RELATION_TYPE']!=='ORIGIN'||(int)$r['VISIBLE_ALUMNE']!==1
                ||!$line||$line['SOURCE_TYPE']!=='INSCRIPCIO'||(int)$line['SOURCE_ID']!==$id||self::cents($line['TOTAL'])!==$amount)self::conflict();
            $p=self::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?'.$suffix,[$payment]);
            $a=self::one($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?'.$suffix,[$payment]);
            $all=self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            $external=($p['SOURCE_CHANNEL']??null)==='RECONCILIATION';
            if($external){
                if($card||$before!==0)self::conflict();
                $proof=ManualExternalTpvInvoiceReceipt::verified($db,$payment);
                $first=$proof['plan']['first_issue']??[];
                if(($first['kind']??null)!=='USOC_STUDENT'||($first['anchor']??null)!==$id||($first['idpag']??null)!==$idpag
                    ||($proof['plan']['scope']['uuid_operation']??null)!==$op['UUID_OPERATION']
                    ||$proof['row']['UUID_FACTURA']!==$uuid||$proof['proof']['amount']!==$p['IMPORT']
                    ||$f['IDEMPOTENCY_KEY']!=='INTRANET|USOC_STUDENT_PART|EXTERNAL_TPV|'.hash('sha256','USOC_STUDENT:'.$id.'|'.$p['DS_ORDER']))self::conflict();
            }
            if(!$p||$p['TIPUS_MOVIMENT']!=='CHARGE'||$p['ESTAT']!=='CONFIRMED'||(!$external&&$p['SOURCE_CHANNEL']!==$op['SOURCE_CHANNEL'])
                ||(!$external&&($card?($p['METODE']!=='REDSYS'||$p['DS_ORDER']!==$order||$p['IDEMPOTENCY_KEY']!=='PAYMENT|REDSYS|ORDER:'.$order
                    ||$f['IDEMPOTENCY_KEY']!==self::cardKey($idpag,$before,$order)):
                    ($p['IDEMPOTENCY_KEY']!=='USOC_STUDENT_TRANSFER|'.hash('sha256',$f['IDEMPOTENCY_KEY'])
                    ||$p['METODE']!=='TRANSFERENCIA'||!in_array($p['BANK_NAME'],['BBVA','CAIXA'],true)
                    ||!is_string($p['REFERENCIA_BANCARIA'])||$f['IDEMPOTENCY_KEY']!==self::issueKey($idpag,$before,$p['REFERENCIA_BANCARIA']))))
                ||(int)$p['IDPAG']!==$idpag||self::cents($p['IMPORT'])!==$amount||!$a||$a['UUID_FACTURA']!==$uuid
                ||self::cents($a['IMPORT_ASSIGNAT'])!==$amount||$a['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT'||(!$refundRead&&array_column($all,'UUID_PAYMENT')!==[$payment]))self::conflict();
            if($card){
                $note=self::one($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=?'.$suffix,[$order]);
                $proof=self::one($db,'SELECT STATUS,IMPORT,PAYLOAD_HASH,RESPONSE_CODE FROM redsys_signed_callback_evidence WHERE DS_ORDER=?'.$suffix,[$order]);
                if(!$note||$note['DS_ORDER']!==$order||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1
                    ||(int)$note['IDPAG']!==$idpag||self::cents($note['IMPORT'])!==$amount
                    ||(string)$note['TERMINAL']!==(string)$intent['TERMINAL']||(string)$note['CURRENCY_CODE']!=='978'
                    ||!$proof||$proof['STATUS']!=='CAPTURED'||self::cents($proof['IMPORT'])!==$amount
                    ||!ctype_digit((string)$proof['RESPONSE_CODE'])||(int)$proof['RESPONSE_CODE']>99
                    ||(string)$proof['RESPONSE_CODE']!==(string)$note['RESPONSE_CODE']
                    ||!is_string($proof['PAYLOAD_HASH'])||!hash_equals($proof['PAYLOAD_HASH'],(string)$note['PAYLOAD_HASH'])
                    ||self::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent_revocation WHERE UUID_INTENT=?'.$suffix,[$intent['UUID_INTENT']]))self::conflict();
                $date=(new ConfirmedRedsysReceiptDate())->fromNotification($note);
                if($date===null||substr($p['DATA_MOVIMENT'],0,19)!==$date)self::conflict();
                if($currentOrder!==$order){
                    $job=self::one($db,'SELECT STATUS,UUID_FACTURA,UUID_PAYMENT,NOTIFICATION_ID FROM redsys_callback_queue WHERE UUID_INTENT=?'.$suffix,[$intent['UUID_INTENT']]);
                    if(!$job||$job['STATUS']!=='PROCESSED'||$job['UUID_FACTURA']!==$uuid||$job['UUID_PAYMENT']!==$payment
                        ||(string)$job['NOTIFICATION_ID']!==(string)$note['ID'])self::conflict();
                }
            }
            $lot=self::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=?'.$suffix,[$payment]);
            if(!$lot||$lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$lot['UUID_CREDIT']!==null||$lot['ID_INSC_ORIGEN']!==null
                ||$lot['UUID_FACTURA']!==$uuid||(int)$lot['ID_FACTURA_LINIA']!==(int)$line['ID']||(int)$lot['ID_INSC_DESTI']!==$id
                ||self::cents($lot['IMPORT'])!==$amount||$lot['CURRENCY']!=='EUR'||$lot['UUID_OPERATION']!==$op['UUID_OPERATION']
                ||$lot['REVERSES_UUID_MOVEMENT']!==null
                ||(!$refundRead&&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1'.$suffix,[$lot['UUID_MOVEMENT'],$lot['UUID_MOVEMENT']]))
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1'.$suffix,[$lot['UUID_MOVEMENT']]))self::conflict();
            if($refundRead){
                // The native UC028 journal proves the whole multi-invoice
                // receipt. Do not recurse into the WEB projection handoff.
                $context=self::refundContext($db,$lot,$uuid,$payment,$id,$all);
                $refunded+=$context['spent'];
                if($f['ESTAT_COBRAMENT']!==($context['spent']===0?'PAID':($context['spent']===$amount?'REFUNDED':'PARTIALLY_REFUNDED')))self::conflict();
                foreach($context['exits'] as $exit=>$refund){
                    if(isset($refunds[$exit]))self::conflict();
                    $refunds[$exit]=$refund;
                }
            }
            $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
            $fp=$frozen['payload'];$fr=$fp['relations']??[];$fl=$fp['lines']??[];
            if(count($fr)!==1||count($fl)!==1||($fr[0]['source_type']??null)!=='INSCRIPCIO'
                ||(int)($fr[0]['source_id']??0)!==$id||(int)($fr[0]['idpag']??0)!==$idpag||(int)($fr[0]['visible_alumne']??0)!==1
                ||($fr[0]['relation_type']??'ORIGIN')!=='ORIGIN'||($fl[0]['source_type']??null)!=='INSCRIPCIO'
                ||(int)($fl[0]['source_id']??0)!==$id||self::cents($fl[0]['total']??null)!==$amount
                ||self::cents($fp['totals']['total']??null)!==$amount)self::conflict();
            $recipient=SharedInstallmentCommercialCoverageRepository::billingIdentity($fp['billing']);
            if($card&&$recipient!==SharedInstallmentCommercialCoverageRepository::billingIdentity($cardSnapshot['confirmed_billing']))self::conflict();
            $intervalAttempts[$before][$attempt]=['retired'=>false,'recipient'=>$recipient,'quote'=>$quote];
            $fractions[]=['before'=>$before,'amount'=>$amount,'invoice'=>$uuid,'payment'=>$payment,'lot'=>$lot['UUID_MOVEMENT'],
                'recipient'=>$recipient,'quote'=>$quote,'date'=>$p['DATA_MOVIMENT']];
        }
        $plan=self::plan($fractions,self::cents($cap));
        foreach($cardPrefixes as [$before,$hash]){
            $prefix=array_values(array_filter($fractions,static fn($f)=>$f['before']<$before));
            $prior=self::plan($prefix,self::cents($cap));
            if(self::cents($prior['paid'])!==$before||!hash_equals(self::fingerprint($prior),$hash))self::conflict();
        }
        foreach($intervalAttempts as $before=>$attempts){
            ksort($attempts,SORT_NUMERIC);
            if(array_keys($attempts)!==range(0,count($attempts)-1))self::conflict();
            $latest=end($attempts);
            foreach(array_slice($attempts,0,-1) as $old){
                if(!$old['retired']||$old['recipient']!==$latest['recipient']||$old['quote']!==$latest['quote'])self::conflict();
            }
            if($latest['retired']){
                if(isset($plan['retired_card'])||$pendingCard!==null||$before!==self::cents($plan['paid'])
                    ||$latest['amount']>self::cents($plan['pending'])
                    ||($plan['recipient']!==null&&$plan['recipient']!==$latest['recipient'])
                    ||($plan['quote']!==null&&$plan['quote']!==$latest['quote']))self::conflict();
                $plan['retired_card']=$latest;
            }
        }
        if($pendingCard!==null){
            if($pendingCard['before']!==self::cents($plan['paid'])||$pendingCard['amount']>self::cents($plan['pending'])
                ||($plan['recipient']!==null&&$plan['recipient']!==$pendingCard['recipient'])
                ||($plan['quote']!==null&&$plan['quote']!==$pendingCard['quote']))self::conflict();
            $plan['pending_card']=$pendingCard;
        }
        sort($acceptedIntents,SORT_STRING);
        $ids=static function(array $rows,string $key):array{$v=array_column($rows,$key);sort($v,SORT_STRING);return $v;};
        $payments=$plan['payments'];sort($payments,SORT_STRING);$lots=$plan['lots'];sort($lots,SORT_STRING);
        if($refundRead){
            $lots=array_merge($lots,array_keys($refunds));sort($lots,SORT_STRING);
            $relatedPayments=self::rows($db,'SELECT UUID_PAYMENT,TIPUS_MOVIMENT FROM payment_transaction WHERE IDPAG=?'.$suffix,[$idpag]);
            foreach($relatedPayments as $p)if($p['TIPUS_MOVIMENT']!=='CHARGE'&&($p['TIPUS_MOVIMENT']!=='REFUND'||!in_array($p['UUID_PAYMENT'],$refunds,true)))self::conflict();
            $relatedPayments=array_values(array_filter($relatedPayments,static fn($p)=>$p['TIPUS_MOVIMENT']==='CHARGE'));
        }else $relatedPayments=self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=?'.$suffix,[$idpag]);
        if($ids($relatedPayments,'UUID_PAYMENT')!==$payments
            ||$ids(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?'.$suffix,[$id,$id]),'UUID_MOVEMENT')!==$lots
            ||$ids(self::rows($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?)".$suffix,[$idpag,(string)$id]),'UUID_INTENT')!==$acceptedIntents)self::conflict();
        if((new \Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository())->findClaims($db,[['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>$idpag,'relation_type'=>'ORIGIN']],$lock)!==[])self::conflict();
        $related=self::rows($db,"SELECT UUID_FACTURA,RELATION_TYPE,SOURCE_TYPE,SOURCE_ID,IDPAG,VISIBLE_ALUMNE FROM fact_rels WHERE IDPAG=? OR (SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?)".$suffix,[$idpag,$id]);
        $student=[];$entity=[];
        foreach($related as $r){
            if($allowEntity&&$r['RELATION_TYPE']==='USOC_ENTITY'&&$r['SOURCE_TYPE']==='INSCRIPCIO'&&(int)$r['SOURCE_ID']===$id&&(int)$r['IDPAG']===$idpag&&(int)$r['VISIBLE_ALUMNE']===0){$entity[]=$r['UUID_FACTURA'];continue;}
            $student[]=$r['UUID_FACTURA'];
        }
        $expected=$plan['invoices'];sort($student,SORT_STRING);sort($expected,SORT_STRING);
        if($student!==$expected||count($entity)>1)self::conflict();
        if($entity!==[]){
            $header=self::one($db,'SELECT TOTAL,ESTAT_FACTURA,TIPUS_FACTURA,IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?'.$suffix,[$entity[0]]);
            if(!$header||!in_array($header['ESTAT_FACTURA'],$refundRead?['ISSUED','RECTIFIED']:['ISSUED'],true)||$header['TIPUS_FACTURA']!=='F1'
                ||$header['IDEMPOTENCY_KEY']!=='INTRANET|USOC_ENTITAT|ID_INSC:'.$id.'|FACT_ALUMNE:'.($plan['invoices'][0]??'')
                ||$header['TOTAL']!==($plan['quote']['entity_amount']??null))self::conflict();
        }
        if($refundRead){
            if($edition===null||$plan['invoices']===[]||isset($plan['pending_card']))self::conflict();
            $plan['edition']=$edition;$plan['entity_invoice']=$entity[0]??null;$plan['refunded_cents']=$refunded;
        }
        return $plan;
    }

    /** Only direct exits with a completed native UC028 source plan. The
     * source resolver proves exact available amounts again before writing. */
    private static function refundContext(PDO $db,array $lot,string $invoice,string $charge,int $id,array $allocations):array
    {
        $edges=self::rows($db,'SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? FOR UPDATE',[$lot['UUID_MOVEMENT'],$lot['UUID_MOVEMENT']]);
        $exits=[];$spent=0;$expected=[];
        foreach($edges as $edge){
            if($edge['UUID_SOURCE_MOVEMENT']!==$lot['UUID_MOVEMENT']||$edge['RELATION_TYPE']!=='CONSUMES'||isset($exits[$edge['UUID_MOVEMENT']]))self::conflict();
            $m=self::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$edge['UUID_MOVEMENT']]);
            if(!$m||$m['MOVEMENT_TYPE']!=='REFUND_EXIT'||$m['UUID_FACTURA']!==$invoice||(int)$m['ID_INSC_ORIGEN']!==$id
                ||$m['ID_INSC_DESTI']!==null||$m['UUID_CREDIT']!==null||$m['REVERSES_UUID_MOVEMENT']!==null
                ||self::cents($edge['IMPORT'])!==self::cents($m['IMPORT'])||self::cents($m['IMPORT'])<1
                ||!RefundRegistrationMonetaryLineage::assertCompletedRefund($db,$m['UUID_MOVEMENT']))self::conflict();
            $exits[$m['UUID_MOVEMENT']]=$m['UUID_PAYMENT'];$spent+=self::cents($m['IMPORT']);
            $expected[$m['UUID_PAYMENT']]=($expected[$m['UUID_PAYMENT']]??0)+self::cents($m['IMPORT']);
        }
        if($spent>self::cents($lot['IMPORT']))self::conflict();
        $actual=[];$original=0;
        foreach($allocations as $a){
            if($a['UUID_PAYMENT']===$charge){$original++;continue;}
            if(!isset($expected[$a['UUID_PAYMENT']]))self::conflict();
            $r=self::one($db,'SELECT IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? AND UUID_FACTURA=? FOR UPDATE',[$a['UUID_PAYMENT'],$invoice]);
            if(!$r||$r['TIPUS_ASSIGNACIO']!=='INVOICE_REFUND'||isset($actual[$a['UUID_PAYMENT']]))self::conflict();
            $actual[$a['UUID_PAYMENT']]=self::cents($r['IMPORT_ASSIGNAT']);
        }
        ksort($expected);ksort($actual);
        if($original!==1||$expected!==$actual)self::conflict();
        return ['exits'=>$exits,'spent'=>$spent];
    }

    /**
     * Revalidate every historical order against the original immutable
     * commercial interval and the native signed/externally verified bank
     * journal. A plain CANCELLED status, expiry or missing callback is not
     * bank clearance. Preview reads are advisory; mutations repeat under lock.
     */
    private static function retiredAttempts(PDO $db,array $op,int $id,int $idpag,int $before,int $amount,array $quote,bool $lock):array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $proofs=self::rows($db,'SELECT * FROM redsys_verified_intent_retirement WHERE UUID_OPERATION=? ORDER BY UUID_INTENT LIMIT 1001'.$suffix,[$op['UUID_OPERATION']]);
        if(count($proofs)>1000)self::conflict();
        $local=RedsysLocalCheckoutRetry::operationHistory($db,$op['UUID_OPERATION'],'USOC_ALUMNE',$id,$idpag,$lock);
        if($proofs===[]&&$local===[])return [];
        $guard=new RedsysPaymentIntentService(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new \Prisma\Sif\Domain\UuidGenerator());
        if($proofs!==[])$guard->assertVerifiedIndividualRetirementStillUnpaid($db,$op,$idpag,$id,'USOC_ALUMNE',$lock);
        foreach($local as $old)$proofs[]=['SOURCE_TYPE'=>'USOC_ALUMNE','UUID_INTENT'=>$old['UUID_INTENT']];
        $result=[];
        foreach($proofs as $proof){
            if($proof['SOURCE_TYPE']!=='USOC_ALUMNE')self::conflict();
            $i=self::one($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=?'.$suffix,[$proof['UUID_INTENT']]);
            if(!$i||$i['CURRENCY']!=='EUR'||self::cents($i['EXPECTED_AMOUNT'])!==$amount
                ||self::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent_revocation WHERE UUID_INTENT=?'.$suffix,[$i['UUID_INTENT']]))self::conflict();
            $snapshot=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            (new UsocIntentSnapshotValidator())->validate($snapshot,$idpag,(string)$id,$i['EXPECTED_AMOUNT']);
            $marker=$snapshot['student_installment']??null;
            $frozenQuote=array_intersect_key($snapshot['usoc'],$quote);ksort($frozenQuote,SORT_STRING);
            if(!$marker||$marker['before_cents']!==$before||($snapshot['operation']['uuid']??null)!==$op['UUID_OPERATION']
                ||$frozenQuote!==$quote)self::conflict();
            $recipient=SharedInstallmentCommercialCoverageRepository::billingIdentity($snapshot['confirmed_billing']);
            if($result!==[]&&$result[0]['recipient']!==$recipient)self::conflict();
            $result[]=['order'=>$i['DS_ORDER'],'before'=>$before,'amount'=>$amount,'uuid_intent'=>$i['UUID_INTENT'],
                'uuid_operation'=>$op['UUID_OPERATION'],'recipient'=>$recipient,'quote'=>$quote,'ledger_hash'=>$marker['ledger_hash']];
        }
        return $result;
    }

    /** Exact pending interval must exist before a partial order is retired. */
    public static function assertRetirableCard(PDO $db,array $intent,array $snapshot,array $operation):void
    {
        if(($intent['SOURCE_TYPE']??null)!=='USOC_ALUMNE')return;
        if(!array_key_exists('student_installment',$snapshot)){
            if(str_contains((string)($operation['SOURCE_ID']??''),'|FRACTION:'))self::conflict();
            return;
        }
        if(!$db->inTransaction()||self::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent_revocation WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]))self::conflict();
        $id=(int)$intent['SOURCE_ID'];$idpag=(int)$intent['IDPAG'];
        (new UsocIntentSnapshotValidator())->validate($snapshot,$idpag,(string)$id,$intent['EXPECTED_AMOUNT']);
        $ledger=self::ledger($db,$id,$idpag,$snapshot['usoc']['student_amount'],true,false,$intent['DS_ORDER']);
        if(($ledger['pending_card']['uuid_intent']??null)!==$intent['UUID_INTENT']
            ||($ledger['pending_card']['uuid_operation']??null)!==$operation['UUID_OPERATION'])self::conflict();
    }

    public static function assertComplete(PDO $db,string $first,int $id,int $idpag,string $cap):void
    {
        $ledger=self::ledger($db,$id,$idpag,$cap,$db->inTransaction(),true);
        if($ledger['paid']!==$cap||($ledger['invoices'][0]??null)!==$first)self::conflict();
    }

    public static function observe(PDO $db,PDO $web,int $id,bool $lock=false,?string $currentOrder=null):array
    {
        $row=self::one($web,"SELECT IDPAG,ENTITAT,DATA_BAIXA FROM inscripcions WHERE ID=? LIMIT 2",[$id]);
        if(!$row||strtoupper(trim($row['ENTITAT']??''))!=='USOC'||!in_array($row['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true))self::conflict();
        $idpag=(int)$row['IDPAG'];
        $snapshot=(new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,$idpag,$id);
        $cap=$snapshot['usoc']['student_amount'];
        $ledger=self::ledger($db,$id,$idpag,$cap,$lock,false,$currentOrder);
        if($ledger['pending']==='0.00'||self::cents($snapshot['inscription']['PAGAMENT']??'0.00')!==self::cents($ledger['paid'])
            ||!empty($snapshot['inscription']['FACTURA_RELACIONADA'])
            ||self::rows($db,'SELECT UUID_CASE FROM usoc_financing_case WHERE ID_INSC=? OR IDPAG=? LIMIT 1'.($lock?' FOR UPDATE':''),[$id,$idpag]))self::conflict();
        foreach(array_filter([$ledger['quote'],$ledger['retired_card']['quote']??null,$ledger['pending_card']['quote']??null]) as $expectedQuote){
            $quote=array_intersect_key($snapshot['usoc'],$expectedQuote);ksort($quote,SORT_STRING);
            if($quote!==$expectedQuote)self::conflict();
        }
        return ['snapshot'=>$snapshot,'ledger'=>$ledger];
    }

    /** Monotonic WEB projection of the proven student-only ledger. This is
     * postcommit recovery, not another fiscal issue or movement. */
    public static function project(PDO $db,PDO $web,int $id,int $idpag,string $cap,string $invoice,string $receipt,?string $currentOrder=null):array
    {
        return TransitionalProjectionIngress::runOrdinary($db,$web,$id,static function(\Closure $checkpoint)use($db,$web,$id,$idpag,$cap,$invoice,$receipt,$currentOrder):array{
            $q=$web->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'");
            $q->execute();if($q->fetchColumn()!=='InnoDB')self::conflict();
            $name='uc013-academic-source:'.$id;
            $q=$web->prepare('SELECT GET_LOCK(?,5)');$q->execute([$name]);
            if((int)$q->fetchColumn()!==1)self::conflict();
            try{
                if(!$web->beginTransaction())self::conflict();
                $row=self::one($web,"SELECT IDPAG,A_PAGAR,PAGAMENT,DNI,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,ENTITAT,DATA_BAIXA,`INSC CURS` AS STATE FROM inscripcions WHERE ID=? FOR UPDATE",[$id]);
                $ledger=self::ledger($db,$id,$idpag,$cap,false,true,$currentOrder);
                $index=array_search($invoice,$ledger['invoices'],true);
                if(!$row||(int)$row['IDPAG']!==$idpag||$row['USOC_PAYMENT_MODEL']!=='ENTITY_FINANCING'||(int)$row['TIPUS_DESC']!==4||(int)$row['VALID_DESC']!==1
                    ||strtoupper(trim($row['ENTITAT']??''))!=='USOC'||!in_array($row['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true)
                    ||!in_array($row['STATE'],['0','1','M'],true)||self::cents($row['A_PAGAR'])!==self::cents($cap)
                    ||$ledger['recipient']['recipient_key']!=='NIF:'.strtoupper((string)preg_replace('/[\s.\-]/u','',trim($row['DNI'])))
                    ||$index===false||$ledger['payments'][$index]!==$receipt||self::cents($row['PAGAMENT']??'0.00')>self::cents($ledger['paid']))self::conflict();
                $snapshot=(new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,$idpag,$id);
                $quote=array_intersect_key($snapshot['usoc'],$ledger['quote']);ksort($quote,SORT_STRING);
                if($quote!==$ledger['quote'])self::conflict();
                $q=$web->prepare("UPDATE inscripcions SET PAGAMENT=?,`DATA PAG`=? WHERE ID=? AND IDPAG=?");
                if(!$q->execute([$ledger['paid'],$ledger['date'],$id,$idpag]))self::conflict();
                $checkpoint();
                if(!$web->commit())throw new \RuntimeException('USOC WEB commit uncertain');
                $checkpoint();
                return $ledger;
            }finally{
                if($web->inTransaction())$web->rollBack();
                $q=$web->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);
            }
        });
    }

    public static function prepare(PDO $db,PDO $web,int $id,array $billing,array $transfer,string $actor,?ManualExternalTpvFirstIssue $external=null):array
    {
        $e=self::observe($db,$web,$id);
        $recipient=SharedInstallmentCommercialCoverageRepository::billingIdentity($billing);
        if(($e['ledger']['recipient']!==null&&$e['ledger']['recipient']!==$recipient)
            ||(isset($e['ledger']['retired_card'])&&$e['ledger']['retired_card']['recipient']!==$recipient))self::conflict();
        $payload=(new LegacyUsocInvoicePayloadBuilder())->buildManualStudentInstallment($e['snapshot'],$billing,$transfer,self::cents($e['ledger']['paid']),$actor,$external);
        return $e+['payload'=>$payload];
    }
}



