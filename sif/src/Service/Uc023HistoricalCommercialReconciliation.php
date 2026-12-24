<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Append-only completion of the exact old UC014 receipt-net snapshot.
 * Neither an order retirement nor a commercial UPDATE is owned here. */
final class Uc023HistoricalCommercialReconciliation
{
    /** Strict original schema, equal receipt/net/edition, no ambiguous extension. */
    public static function supplement(array $old,array $candidate,array $proofs):array
    {
        $price=json_decode((string)($old['PRICE_SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $tax=json_decode((string)($old['TAX_SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $p=json_decode($candidate['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $expected=array_intersect_key($p,array_flip(['source','contract_total','paid_before','requested_amount','fractional']));
        $expectedTax=['regime'=>'EXEMPT','rate'=>'0.00','tax_amount'=>'0.00','exemption_reason'=>'E1'];
        if(!is_array($price)||!is_array($tax)||self::digest($price)!==self::digest($expected)
            ||self::digest($tax)!==self::digest($expectedTax)||($old['SOURCE_CHANNEL']??null)!=='WEB')
            throw SifException::conflict('UC023 historical snapshot is not the exact supported legacy schema');
        foreach($candidate as $k=>$v){
            if(in_array($k,['PRICE_SNAPSHOT_JSON','TAX_SNAPSHOT_JSON','SOURCE_CHANNEL'],true))continue;
            if(($old[$k]??null)!==$v)throw SifException::conflict('UC023 historical commercial identity differs');
        }
        // Keep canonical source channel and UUID. Only the effective view
        // of the two immutable JSON objects is enriched by the dispatch.
        $candidate['SOURCE_CHANNEL']='WEB';
        $p['historical_base_sha256']=Uc023ManualCommercialSnapshotProducer::immutableDigest($old);
        $p['retirement_proofs_sha256']=self::digest($proofs);
        $candidate['PRICE_SNAPSHOT_JSON']=json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        return $candidate;
    }

    /** Exactly the same set of retired orders as the canonical UC112
     * proof ledger. Includes late evidence checks, never retires an order. */
    public static function retirementProofs(PDO $db,array $op,int $id,int $idpag):array
    {
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('UC023 retirement observation unavailable');
        try{
            $intents=self::rows($db,"SELECT * FROM redsys_payment_intent WHERE IDPAG=?
                OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?)
                ORDER BY UUID_INTENT LIMIT 21 FOR UPDATE",[$idpag,(string)$id]);
            $proofs=self::rows($db,"SELECT * FROM redsys_verified_intent_retirement
                WHERE UUID_OPERATION=? OR IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?)
                ORDER BY UUID_INTENT LIMIT 21 FOR UPDATE",[$op['UUID_OPERATION'],$idpag,(string)$id]);
            $manifest=self::validateRetirementSet($op,$id,$idpag,$intents,$proofs);
            if($manifest!==[]){
                (new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()))
                    ->assertVerifiedIndividualRetirementStillUnpaid($db,$op,$idpag,$id,'CURS');
            }
            return $manifest;
        }finally{
            if($own&&$db->inTransaction()&&!$db->rollBack())
                throw SifException::unavailable('UC023 retirement observation rollback unavailable');
        }
    }

    public static function validateRetirementSet(array $op,int $id,int $idpag,array $intents,array $proofs):array
    {
        if(count($intents)>20||count($intents)!==count($proofs))
            throw SifException::conflict('UC023 unresolved or excessive TPV history');
        $byId=[];foreach($proofs as $p){
            $uuid=$p['UUID_INTENT']??null;
            if(!is_string($uuid)||isset($byId[$uuid]))throw SifException::conflict('UC023 ambiguous retirement');
            $byId[$uuid]=$p;
        }
        $price=json_decode($op['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $tax=json_decode($op['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $result=[];
        foreach($intents as $i){
            $uuid=$i['UUID_INTENT']??null;$p=is_string($uuid)?($byId[$uuid]??null):null;
            if(!is_array($p)||isset($result[$uuid])||($i['STATUS']??null)!=='CANCELLED'
                ||($i['SOURCE_TYPE']??null)!=='CURS'||($p['SOURCE_TYPE']??null)!=='CURS'
                ||(string)($i['SOURCE_ID']??'')!==(string)$id||(string)($p['SOURCE_ID']??'')!==(string)$id
                ||(string)($i['IDPAG']??'')!==(string)$idpag||(string)($p['IDPAG']??'')!==(string)$idpag
                ||($p['UUID_OPERATION']??null)!==$op['UUID_OPERATION']
                ||($p['DS_ORDER']??null)!==($i['DS_ORDER']??null)
                ||($i['CURRENCY']??null)!=='EUR'||($i['EXPECTED_AMOUNT']??null)!==$op['NET_AMOUNT']
                ||!is_string($i['SNAPSHOT_JSON']??null)
                ||($p['SNAPSHOT_SHA256']??null)!==hash('sha256',$i['SNAPSHOT_JSON']))
                throw SifException::conflict('UC023 TPV retirement identity differs');
            $f=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $payment=$f['payment']??[];$source=$f['inscription']??[];
            if(($f['operation']['uuid']??null)!==$op['UUID_OPERATION']
                ||(string)($source['ID']??'')!==(string)$id||(string)($payment['idpag']??'')!==(string)$idpag
                ||($payment['amount']??null)!==$op['NET_AMOUNT']||($payment['paid_before']??null)!=='0.00'
                ||($payment['before_payment_invoice_uuid']??null)!==null
                ||($payment['contract_total']??null)!==($price['contract_total']??null)
                ||($payment['fractional']??null)!==($price['fractional']??null)
                ||(string)($source['CURS']??'')!==$op['PRODUCT_CODE']
                ||(string)($source['ANY']??'').'/'.str_pad((string)($source['MES']??''),2,'0',STR_PAD_LEFT)!==$op['PRODUCT_EDITION']
                ||substr((string)($f['course']['DATAI']??''),0,10)!==($tax['course_start_date']??null)
                ||substr((string)($f['course']['DATAF']??''),0,10)!==($tax['course_end_date']??null))
                throw SifException::conflict('UC023 retired TPV frozen receipt differs');
            self::assertDiscountMatches($f['discount']??null,$price);
            // Proof may include an operator's bank reference: store only a
            // digest of the immutable evidence and no raw bank/PII fields.
            $result[$uuid]=self::digest($p);
        }
        ksort($result,SORT_STRING);
        return $result;
    }

    private static function assertDiscountMatches(mixed $discount,array $price):void
    {
        if(($price['contract_discount']??null)==='0.00'){
            if($discount!==null)throw SifException::conflict('UC023 original TPV discount differs');
            return;
        }
        if(!is_array($discount)||($discount['base']??null)!==$price['contract_gross']
            ||($discount['amount']??null)!==$price['contract_discount'])
            throw SifException::conflict('UC023 original TPV discount differs');
        $parts=$discount['components']??[['origin'=>$discount['origin']??null,'amount'=>$discount['amount']]];
        if(!is_array($parts)||!array_is_list($parts))throw SifException::conflict('UC023 original TPV components missing');
        $expected=array_map(static fn(array $p):array=>['origin'=>$p['origin'],'amount'=>$p['amount']],$price['discount_components']);
        $actual=[];
        foreach($parts as $p){
            if(!is_array($p))throw SifException::conflict('UC023 original TPV component invalid');
            $actual[]=['origin'=>$p['origin']??null,'amount'=>$p['amount']??null];
        }
        if($actual!==$expected)throw SifException::conflict('UC023 original TPV components differ');
    }

    /** PAY cannot use a reserved first collection while preparation
     * is unresolved. Durable even if feature flags are later turned off. */
    public static function assertCheckoutUnreserved(PDO $db,int $id):void
    {
        if(!in_array(getenv('SIF_ENV'),['development','dev','preproduction','production'],true))return;
        if(!$db->inTransaction()||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV')==='dev'?'sif_dev':ManualLinkedRuntime::schema('sif')))
            throw SifException::conflict('UC023 checkout reservation requires DEV transaction');
        $rows=self::rows($db,"SELECT e.UUID_EVENT FROM sif_audit_event e
            WHERE e.RESOURCE_TYPE='UC023_WORKSPACE_COMMAND' AND e.ACTION='DISPATCH' AND e.RESULT='REQUESTED'
              AND JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.inscription_id'))=?
              AND e.SOURCE_ENVIRONMENT='".(getenv('SIF_ENV')==='dev'?'DEVELOPMENT':ManualLinkedRuntime::auditEnvironment())."' AND e.SOURCE_CHANNEL='INTRANET'
              AND NOT EXISTS (
                SELECT 1 FROM commercial_operation o
                JOIN factura f ON f.UUID_FACTURA=o.UUID_FACTURA
                JOIN payment_allocation a ON a.UUID_FACTURA=f.UUID_FACTURA
                JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
                JOIN commercial_course_invoice_coverage c ON c.UUID_OPERATION=o.UUID_OPERATION AND c.UUID_FACTURA=f.UUID_FACTURA
                JOIN enrollment_fund_movement m ON m.UUID_PAYMENT=p.UUID_PAYMENT AND m.UUID_FACTURA=f.UUID_FACTURA
                JOIN sif_audit_event v ON v.RESOURCE_TYPE='PAYMENT' AND v.ACTION='CREATE' AND v.RESULT='SUCCEEDED'
                    AND v.REASON_CODE='UC023_FIRST_MANUAL_F1' AND v.RESOURCE_ID=p.UUID_PAYMENT
                WHERE o.UUID_OPERATION=JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.uuid_operation'))
                  AND f.TIPUS_FACTURA='F1' AND f.ESTAT_FACTURA='ISSUED'
                  AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' AND p.METODE='TRANSFERENCIA'
                  AND p.IDPAG=CAST(JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.idpag')) AS UNSIGNED)
                  AND SHA2(p.REFERENCIA_BANCARIA,256)=JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.receipt_reference_hash'))
                  AND p.IMPORT=f.TOTAL AND a.IMPORT_ASSIGNAT=p.IMPORT AND c.COVERED_AMOUNT=p.IMPORT
                  AND m.IMPORT=p.IMPORT AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
                  AND m.ID_INSC_DESTI=CAST(JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.inscription_id')) AS UNSIGNED)
                  AND a.TIPUS_ASSIGNACIO='INSTALLMENT_PAYMENT'
                  AND JSON_UNQUOTE(JSON_EXTRACT(v.CHANGESET_JSON,'$.uuid_operation'))=o.UUID_OPERATION
                  AND JSON_UNQUOTE(JSON_EXTRACT(v.CHANGESET_JSON,'$.uuid_factura'))=f.UUID_FACTURA
                  AND BINARY v.ACTOR_ID=BINARY e.ACTOR_ID
              )
            LIMIT 1 FOR UPDATE",[(string)$id]);
        if($rows!==[])throw SifException::conflict('Manual first collection already reserved; recover original command');
        if(ManualLinkedRuntime::fenceEnabled()){
            // UC004 dispatch has its own durable transaction. A lost ACK
            // cannot be treated as absence of the original preinvoice.
            $reserved=self::rows($db,"SELECT e.UUID_EVENT FROM sif_audit_event e
                WHERE e.RESOURCE_TYPE='UC004_WORKSPACE_COMMAND' AND e.ACTION='DISPATCH' AND e.RESULT='REQUESTED'
                AND e.REASON_CODE='UC004_WORKSPACE_DISPATCH' AND e.SOURCE_ENVIRONMENT=? AND e.SOURCE_CHANNEL='INTRANET'
                AND JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.inscription_id'))=?
                AND NOT EXISTS (
                    SELECT 1 FROM invoice_before_payment_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA
                    JOIN billing_profile_history h ON h.SUBJECT_TYPE='FACTURA' AND h.SUBJECT_ID=f.UUID_FACTURA AND h.VERSION_NO=1
                    JOIN sif_audit_event a ON a.RESOURCE_TYPE='FACTURA' AND a.RESOURCE_ID=f.UUID_FACTURA
                        AND a.ACTION='CONFIRM_FISCAL_SNAPSHOT' AND a.RESULT='SUCCEEDED'
                        AND a.REASON_CODE='UC069_FISCAL_CONFIRMED' AND a.AFTER_HASH=h.SNAPSHOT_HASH
                        AND a.REQUEST_ID=e.REQUEST_ID AND BINARY a.ACTOR_ID=BINARY e.ACTOR_ID
                    WHERE c.SOURCE_TYPE='INSCRIPCIO' AND c.SOURCE_ID=?
                        AND c.IDEMPOTENCY_KEY=JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.idempotency_key'))
                        AND f.IDEMPOTENCY_KEY=c.IDEMPOTENCY_KEY AND h.SNAPSHOT_HASH=e.AFTER_HASH
                        AND f.TIPUS_FACTURA='F1' AND f.ESTAT_FACTURA='ISSUED'
                        AND f.TOTAL=CAST(JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.amount')) AS DECIMAL(18,2))
                        AND EXISTS (SELECT 1 FROM factura_registres x WHERE x.UUID_FACTURA=f.UUID_FACTURA AND x.TIPUS_REGISTRE='ALTA')
                        AND EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO'
                            AND r.SOURCE_ID=c.SOURCE_ID AND r.IDPAG=CAST(JSON_UNQUOTE(JSON_EXTRACT(e.CHANGESET_JSON,'$.idpag')) AS UNSIGNED)
                            AND r.RELATION_TYPE='ORIGIN')
                ) LIMIT 1 FOR UPDATE",[ManualLinkedRuntime::auditEnvironment(),(string)$id,(string)$id]);
            if($reserved!==[])throw SifException::conflict('Manual preinvoice already reserved; recover original command');
        }
    }

    private static function digest(array $v):string
    {
        $canonical=static function(array $a)use(&$canonical):array{
            if(!array_is_list($a))ksort($a,SORT_STRING);
            foreach($a as $k=>$x)if(is_array($x))$a[$k]=$canonical($x);
            return $a;
        };
        return hash('sha256',json_encode($canonical($v),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($args))throw SifException::unavailable('UC023 historical reconciliation source unavailable');
        try{return $s->fetchAll(PDO::FETCH_ASSOC);}finally{$s->closeCursor();}
    }
}
