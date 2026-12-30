<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Diagnostic only. No repair, migration, fiscal approval, or bank instruction.
 * Never interprets WEB.PAGAMENT or a matching aggregate as payment evidence.
 * Only one explicit DEV IDPAG; no PII, bank references or raw payloads returned. */
final class HistoricalFractionDiagnostic
{
    private const LIMIT = 200;
    public const BUILD = 'HIST-FRAC-DEV-20261230-R2';

    public static function idpag(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value) !== 1)
            throw SifException::validation('Invalid diagnostic IDPAG');
        return (int)$value;
    }

    /** @return array<string,mixed> */
    public static function read(PDO $sif, PDO $web, int $idpag): array
    {
        self::idpag($idpag);
        if (getenv('SIF_ENV') !== 'development' || !$sif->inTransaction() || !$web->inTransaction()
            || self::database($sif) !== 'sif_dev' || self::database($web) !== 'web_dev')
            throw SifException::forbidden('Diagnostic confined to DEV read transactions');

        $rows = self::rows($web, "SELECT ID,TIPUS_INSC,`INSC CURS` AS ENROLLMENT_STATE,
            A_PAGAR,PAGAMENT,FRACCIONAT,FACTURA_RELACIONADA FROM inscripcions
            WHERE IDPAG=? ORDER BY ID LIMIT 201", [$idpag]);
        $ids = []; $members = []; $webPaid = 0; $webTotal = 0;
        foreach ($rows as $row) {
            $id = self::idpag($row['ID']);
            if (isset($ids[$id])) throw SifException::conflict('Duplicate diagnostic member');
            $ids[$id] = $id;
            $total = self::cents($row['A_PAGAR']);
            $paid = self::cents($row['PAGAMENT']);
            $webTotal += $total; $webPaid += $paid;
            $members[] = ['id_insc'=>$id, 'kind'=> match ((string)$row['TIPUS_INSC']) {
                '', 'I', 'R'=>'CURS', 'P'=>'PACK', 'G'=>'GRUP', default=>'OTHER'
            }, 'state'=>in_array((string)$row['ENROLLMENT_STATE'], ['0','1','M','C','B','X'], true)
                ? (string)$row['ENROLLMENT_STATE'] : 'OTHER',
                'contract_cents'=>$total,'web_paid_cents'=>$paid,
                'fraction_marker'=>(string)($row['FRACCIONAT']??'')==='1',
                'web_invoice_reference_present'=>!in_array(trim((string)$row['FACTURA_RELACIONADA']),['','0'],true)];
        }
        $report=['build'=>self::BUILD,'idpag'=>$idpag,'members'=>$members,'web_contract_cents'=>$webTotal,
            'web_paid_cents'=>$webPaid,'status'=>'REVIEW_REQUIRED','read_only'=>true];
        if ($ids===[]) return $report+['reasons'=>['WEB_IDPAG_NOT_FOUND']];
        $ids=array_values($ids);
        $marks=implode(',',array_fill(0,count($ids),'?'));
        // Discover payments by exact IDPAG, member lots OR canonical invoice
        // origin. Some invoice-collection payments have NULL IDPAG.
        $payments=self::rows($sif,"SELECT p.UUID_PAYMENT,p.IDPAG,p.IMPORT,p.ESTAT,p.TIPUS_MOVIMENT,
            p.METODE,p.SOURCE_CHANNEL,p.DS_ORDER,p.REFERENCIA_BANCARIA
            FROM payment_transaction p WHERE p.IDPAG=?
            OR EXISTS (SELECT 1 FROM enrollment_fund_movement m WHERE m.UUID_PAYMENT=p.UUID_PAYMENT
                AND (m.ID_INSC_DESTI IN ($marks) OR m.ID_INSC_ORIGEN IN ($marks)))
            OR EXISTS (SELECT 1 FROM payment_allocation a JOIN fact_rels r ON r.UUID_FACTURA=a.UUID_FACTURA
                WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND r.SOURCE_TYPE='INSCRIPCIO'
                    AND r.RELATION_TYPE='ORIGIN' AND r.SOURCE_ID IN ($marks))
            ORDER BY p.UUID_PAYMENT LIMIT 201", [$idpag,...$ids,...$ids,...array_map('strval',$ids)]);
        $paymentRows=[]; $allOrders=[]; $reasons=[]; $confirmedExactIdpag=0; $directConfirmed=0;
        $directByMember=array_fill_keys($ids,0);$confirmedOrders=[];
        foreach($payments as $p) {
            $uuid=$p['UUID_PAYMENT'];$order=$p['DS_ORDER'];
            $amount=self::cents($p['IMPORT']);
            $isCharge=$p['ESTAT']==='CONFIRMED' && $p['TIPUS_MOVIMENT']==='CHARGE';
            if($isCharge&&(string)$p['IDPAG']===(string)$idpag)$confirmedExactIdpag+=$amount;
            $alloc=self::rows($sif,'SELECT a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,f.UUID_FACTURA,f.ESTAT_FACTURA,
                f.ESTAT_COBRAMENT,f.EMESA_ABANS_COBRAMENT FROM payment_allocation a JOIN factura f
                ON f.UUID_FACTURA=a.UUID_FACTURA WHERE a.UUID_PAYMENT=? ORDER BY a.ID LIMIT 201',[$uuid]);
            $lots=self::rows($sif,'SELECT ID_INSC_DESTI,ID_INSC_ORIGEN,MOVEMENT_TYPE,IMPORT,CURRENCY
                FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 201',[$uuid]);
            $allocated=0;$memberDirect=0;$otherMovements=0;$documents=[];
            foreach($alloc as $a){
                if(in_array($a['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true))
                    $allocated+=self::cents($a['IMPORT_ASSIGNAT']);
                $documents[self::fingerprint($a['UUID_FACTURA'])]=[
                    'status'=>self::label($a['ESTAT_FACTURA']),
                    'collection_status'=>self::label($a['ESTAT_COBRAMENT']),
                    'before_payment'=>(string)$a['EMESA_ABANS_COBRAMENT']==='1'];
            }
            foreach($lots as $lot){
                if($lot['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION' && $lot['CURRENCY']==='EUR'
                    && $lot['ID_INSC_ORIGEN']===null && in_array((int)$lot['ID_INSC_DESTI'],$ids,true)) {
                    $portion=self::cents($lot['IMPORT']);
                    if($portion<=0) $reasons['NONPOSITIVE_DIRECT_FUND_MOVEMENT']=true;
                    $memberDirect+=$portion;
                    if($isCharge)$directByMember[(int)$lot['ID_INSC_DESTI']]+=$portion;
                } else ++$otherMovements;
            }
            if($isCharge)$directConfirmed+=$memberDirect;
            if($isCharge&&$allocated!==$amount)$reasons['CONFIRMED_CHARGE_ALLOCATION_DIFFERS']=true;
            if($isCharge&&$memberDirect!==$amount)$reasons['CONFIRMED_CHARGE_MEMBER_FUNDS_DIFFER']=true;
            if($otherMovements>0||!$isCharge)$reasons['SPECIALIST_MOVEMENT_OR_UNCONFIRMED_RECEIPT']=true;
            if(is_string($order)&&$order!==''){
                $allOrders[$order]=$order;
                if($isCharge && $p['METODE']==='REDSYS')$confirmedOrders[$order][]=$amount;
            }
            $paymentRows[]=['receipt_fingerprint'=>self::fingerprint($uuid),'amount_cents'=>$amount,
                'kind'=>self::label($p['TIPUS_MOVIMENT']),'status'=>self::label($p['ESTAT']),
                'source'=>self::label($p['SOURCE_CHANNEL']),'method'=>self::label($p['METODE']),
                'idpag_matches'=>(string)$p['IDPAG']===(string)$idpag,
                'order_fingerprint'=>is_string($order)&&$order!==''?self::fingerprint($order):null,
                'bank_reference_present'=>trim((string)$p['REFERENCIA_BANCARIA'])!=='',
                'allocated_cents'=>$allocated,'direct_member_funds_cents'=>$memberDirect,
                'other_movements'=>$otherMovements,'documents'=>$documents];
        }
        $related=self::rows($sif,"SELECT DISTINCT f.UUID_FACTURA,f.TOTAL,f.ESTAT_FACTURA,f.ESTAT_COBRAMENT,
            f.EMESA_ABANS_COBRAMENT FROM fact_rels r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
            WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.RELATION_TYPE='ORIGIN' AND r.SOURCE_ID IN ($marks)
            ORDER BY f.UUID_FACTURA LIMIT 201",array_map('strval',$ids));
        $related=array_map(static fn(array $f):array=>['invoice_fingerprint'=>self::fingerprint($f['UUID_FACTURA']),
            'total_cents'=>self::cents($f['TOTAL']),'status'=>self::label($f['ESTAT_FACTURA']),
            'collection_status'=>self::label($f['ESTAT_COBRAMENT']),
            'before_payment'=>(string)$f['EMESA_ABANS_COBRAMENT']==='1'],$related);

        // A notification can exist without a matching payment intent or
        // assigned CHARGE; surface its state but never treat it as confirmed.
        $idpagNotes=self::rows($sif,'SELECT DS_ORDER,STATUS,SIGNATURE_VALID,IMPORT,RESPONSE_CODE FROM redsys_notifications WHERE IDPAG=? LIMIT 201',[$idpag]);
        $noteReport=[];
        foreach($idpagNotes as $n){
            $order=$n['DS_ORDER'];
            if(!is_string($order)||$order==='')throw SifException::conflict('Invalid bank notification order');
            $allOrders[$order]=$order;
            $noteReport[]=['order_fingerprint'=>self::fingerprint($order),'state'=>self::label($n['STATUS']),
                'signature_valid'=>(string)$n['SIGNATURE_VALID']==='1','amount_cents'=>self::cents($n['IMPORT']),
                'approved_response'=>self::approvedResponse($n['RESPONSE_CODE'])];
            self::inspectBankEvidence($order,$n,true,$confirmedOrders,$reasons);
        }
        if(count($allOrders)>self::LIMIT)throw SifException::unavailable('Diagnostic order limit exceeded');

        $sql="SELECT UUID_INTENT,DS_ORDER,SOURCE_TYPE,STATUS,EXPECTED_AMOUNT FROM redsys_payment_intent
            WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID IN ($marks))";
        $params=[$idpag,...array_map('strval',$ids)];
        if($allOrders!==[]){
            $sql.=' OR DS_ORDER IN ('.implode(',',array_fill(0,count($allOrders),'?')).')';
            $params=[...$params,...array_values($allOrders)];
        }
        $intents=self::rows($sif,$sql.' ORDER BY UUID_INTENT LIMIT 201',$params);
        $bank=[];$intentOrders=[];
        foreach($intents as $i) {
            $order=$i['DS_ORDER'];
            $intentOrders[$order]=true;
            // Include the independently committed signed journal, not just
            // redsys_notifications. A missing notification is not nonpayment.
            $notes=self::rows($sif,'SELECT STATUS,SIGNATURE_VALID,IMPORT,RESPONSE_CODE FROM redsys_notifications WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 201',[$order,$order]);
            $signed=self::rows($sif,'SELECT STATUS,IMPORT,RESPONSE_CODE FROM redsys_signed_callback_evidence WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 201',[$order,$order]);
            $queue=self::rows($sif,'SELECT STATUS FROM redsys_callback_queue WHERE UUID_INTENT=? LIMIT 201',[$i['UUID_INTENT']]);
            foreach($notes as $n)self::inspectBankEvidence($order,$n,true,$confirmedOrders,$reasons);
            foreach($signed as $e)self::inspectBankEvidence($order,$e,false,$confirmedOrders,$reasons);
            if(in_array($i['STATUS'],['PENDING','REVIEW'],true) && !isset($confirmedOrders[$order]))
                $reasons['BANK_INTENT_UNRESOLVED']=true;
            foreach($queue as $q)if($q['STATUS']!=='PROCESSED' && $q['STATUS']!=='CANCELLED')
                $reasons['BANK_QUEUE_NOT_PROCESSED']=true;
            $bank[]=['order_fingerprint'=>self::fingerprint($order),'source'=>self::label($i['SOURCE_TYPE']),
                'intent_status'=>self::label($i['STATUS']), 'amount_cents'=>self::cents($i['EXPECTED_AMOUNT']),
                'notification_states'=>array_map(static fn($n)=>['state'=>self::label($n['STATUS']),
                    'signature_valid'=>(string)$n['SIGNATURE_VALID']==='1',
                    'approved_response'=>self::approvedResponse($n['RESPONSE_CODE'])],$notes),
                'signed_journal_states'=>array_map(static fn($r)=>self::label($r['STATUS']),$signed),
                'signed_journal'=>array_map(static fn($r)=>['state'=>self::label($r['STATUS']),
                    'approved_response'=>self::approvedResponse($r['RESPONSE_CODE']), 'amount_cents'=>self::cents($r['IMPORT'])],$signed),
                'queue_states'=>array_map(static fn($r)=>self::label($r['STATUS']),$queue)];
        }
        $unmatchedOrders=[];
        foreach($allOrders as $order){
            if(isset($intentOrders[$order]))continue;
            $signed=self::rows($sif,'SELECT STATUS,IMPORT,RESPONSE_CODE FROM redsys_signed_callback_evidence WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 201',[$order,$order]);
            foreach($signed as $e)self::inspectBankEvidence($order,$e,false,$confirmedOrders,$reasons);
            $unmatchedOrders[]=['order_fingerprint'=>self::fingerprint($order),
                'signed_journal_states'=>array_map(static fn($r)=>self::label($r['STATUS']),$signed),
                'signed_journal'=>array_map(static fn($r)=>['state'=>self::label($r['STATUS']),
                    'approved_response'=>self::approvedResponse($r['RESPONSE_CODE']), 'amount_cents'=>self::cents($r['IMPORT'])],$signed)];
        }
        if($payments===[]&&array_filter($noteReport,static fn($n)=>$n['signature_valid']&&$n['approved_response']===true)!==[])
            $reasons['BANK_NOTIFICATION_WITHOUT_VISIBLE_RECEIPT']=true;
        if($webPaid>0&&$payments===[])$reasons['WEB_PAID_WITHOUT_VISIBLE_SIF_RECEIPT']=true;
        if($webPaid!==$directConfirmed)$reasons['WEB_PAID_DIFFERS_FROM_DIRECT_CONFIRMED_FUNDS']=true;
        // A shared family can balance globally while the same money is assigned
        // to the wrong enrollment. Compare the complete WEB family member by
        // member; matching sums are not authorisation to move or collect funds.
        foreach($report['members'] as &$member){
            $member['direct_confirmed_funds_cents']=$directByMember[$member['id_insc']];
            $member['paid_matches_direct_funds']=$member['web_paid_cents']===$member['direct_confirmed_funds_cents'];
            if(!$member['paid_matches_direct_funds'])$reasons['WEB_MEMBER_PAID_DIFFERS_FROM_DIRECT_FUNDS']=true;
            if($member['web_paid_cents']<0||$member['contract_cents']<0||$member['web_paid_cents']>$member['contract_cents'])
                $reasons['WEB_MEMBER_AMOUNTS_OUT_OF_RANGE']=true;
        }
        unset($member);
        if($webPaid>0&&$related===[])$reasons['WEB_PAID_WITHOUT_VISIBLE_FISCAL_ORIGIN']=true;
        // A report is NOT an eligibility decision, even if aggregates match.
        $report['status']=$reasons===[]?'NO_AGGREGATE_DISCREPANCY_NOT_CHECKOUT_APPROVAL':'REVIEW_REQUIRED';
        return $report+['confirmed_exact_idpag_charge_cents'=>$confirmedExactIdpag,
            'direct_confirmed_member_funds_cents'=>$directConfirmed,'receipts'=>$paymentRows,
            'fiscal_origins'=>$related,'bank_intents'=>$bank,'notifications_by_idpag'=>$noteReport,
            'orders_without_matched_intent'=>$unmatchedOrders,'reasons'=>array_keys($reasons)];
    }

    /** The signed journal also contains denials. Never equate CAPTURED with an
     * authorised transaction. An approved response without the exact confirmed
     * REDSYS CHARGE is a review reason, not a CHARGE or approval to recover it. */
    private static function approvedResponse(mixed $code): ?bool
    {
        if ((!is_string($code)&&!is_int($code)) || !preg_match('/^[0-9]{1,4}$/D',(string)$code)) return null;
        return (int)$code<=99;
    }

    private static function inspectBankEvidence(string $order,array $row,bool $notification,
        array $confirmedOrders,array &$reasons):void
    {
        if($notification && (string)$row['SIGNATURE_VALID']!=='1'){
            $reasons['BANK_NOTIFICATION_SIGNATURE_NOT_VALID']=true;return;
        }
        if(!$notification && $row['STATUS']==='REVIEW_REQUIRED')
            $reasons['SIGNED_BANK_EVIDENCE_REVIEW_REQUIRED']=true;
        $approved=self::approvedResponse($row['RESPONSE_CODE']);
        if($approved===null){$reasons['BANK_RESPONSE_CODE_UNUSABLE']=true;return;}
        if(!$approved) return;
        $amount=self::cents($row['IMPORT']);
        if($amount<=0 || ($confirmedOrders[$order]??[])!==[$amount])
            $reasons['APPROVED_BANK_EVIDENCE_WITHOUT_EXACT_CONFIRMED_CHARGE']=true;
    }

    private static function database(PDO $db): string
    {
        $q=$db->query('SELECT DATABASE()');
        if(!$q)throw SifException::unavailable('Diagnostic database unavailable');
        $value=$q->fetchColumn();
        if(!is_string($value))throw SifException::unavailable('Diagnostic database unavailable');
        return $value;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||$q->execute($args)!==true)throw SifException::unavailable('Diagnostic query unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $state=$q->errorCode();$q->closeCursor();
        if(!is_array($rows)||!in_array($state,['00000','02000'],true)||count($rows)>self::LIMIT)
            throw SifException::unavailable('Diagnostic row limit or query failure');
        return $rows;
    }

    private static function cents(mixed $v):int
    {
        if((!is_string($v)&&!is_int($v))||!preg_match('/^-?[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',(string)$v))
            throw SifException::conflict('Unusable diagnostic amount');
        $negative=str_starts_with((string)$v,'-');
        [$whole,$part]=array_pad(explode('.',ltrim((string)$v,'-'),2),2,'');
        return ($negative?-1:1)*((int)$whole*100+(int)str_pad($part,2,'0'));
    }

    private static function fingerprint(string $v):string{return substr(hash('sha256',$v),0,12);}
    private static function label(mixed $v):string{
        return is_string($v)&&preg_match('/^[A-Z0-9_]{1,50}$/D',$v)?$v:'OTHER';
    }
}
