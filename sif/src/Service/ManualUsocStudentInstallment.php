<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{LegacyUsocSnapshotRepository,InvoiceDocumentSnapshotRepository,SharedInstallmentCommercialCoverageRepository,UsocFinancingCaseRepository};

/** UC019A manual transfers. Only a continuous, exclusive student ledger is
 * admitted; a foreign TPV, historical charge, credit or correction wins. */
final class ManualUsocStudentInstallment
{
    private const PREFIX='INTRANET|USOC_STUDENT_PART|';
    public static function isKey(mixed $key):bool
    { return is_string($key)&&str_starts_with($key,self::PREFIX); }

    public static function issueKey(int $idpag,int $before,string $reference):string
    { return self::PREFIX.hash('sha256',json_encode([$idpag,$before,$reference],JSON_THROW_ON_ERROR)); }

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
    public static function ledger(PDO $db,int $id,int $idpag,string $cap,bool $lock=false,bool $allowEntity=false):array
    {
        if($id<1||$idpag<1||($lock&&!$db->inTransaction()))self::conflict();
        $suffix=$lock?' FOR UPDATE':'';
        $base='ID_INSC:'.$id.'|IDPAG:'.$idpag;
        $ops=self::rows($db,"SELECT * FROM commercial_operation WHERE SOURCE_TYPE='USOC_ALUMNE' AND (SOURCE_ID=? OR SOURCE_ID LIKE ?) ORDER BY SOURCE_ID LIMIT 1001".$suffix,[$base,$base.'|FRACTION:%']);
        $fractions=[];
        foreach($ops as $op){
            if(!preg_match('/^'.preg_quote($base,'/').'\|FRACTION:(0|[1-9][0-9]{0,3})$/D',$op['SOURCE_ID'],$m)
                ||$op['OPERATION_TYPE']!=='USOC_STUDENT_INVOICE'||$op['SOURCE_CHANNEL']!=='INTRANET'||$op['STATUS']!=='INVOICED'
                ||$op['UUID_INTENT']!==null||!is_string($op['UUID_FACTURA'])||!is_string($op['UUID_PAYMENT']))self::conflict();
            $before=(int)$m[1];$amount=self::cents($op['NET_AMOUNT']);
            if($op['IDEMPOTENCY_KEY']!=='UC019A|USOC_STUDENT_INSTALLMENT|'.$op['SOURCE_ID']
                ||$op['GROSS_AMOUNT']!==$op['NET_AMOUNT']||self::cents($op['DISCOUNT_AMOUNT'])!==0||$op['CURRENCY']!=='EUR')self::conflict();
            $price=json_decode($op['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $quote=$price['approved_contract']??null;
            if(($price['student_installment_before']??null)!==$before||!is_array($quote)
                ||($quote['student_amount']??null)!==$cap||($price['net_amount']??null)!==$op['NET_AMOUNT']
                ||($price['id_insc']??null)!==$id||($price['idpag']??null)!==$idpag)self::conflict();
            ksort($quote,SORT_STRING);
            $uuid=$op['UUID_FACTURA'];$payment=$op['UUID_PAYMENT'];
            $f=self::one($db,'SELECT IDEMPOTENCY_KEY,TOTAL,ESTAT_FACTURA,ESTAT_COBRAMENT,TIPUS_FACTURA,TIPUS_SERIE,SOURCE_CHANNEL FROM factura WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            if(!$f||!self::isKey($f['IDEMPOTENCY_KEY'])||$f['SOURCE_CHANNEL']!=='INTRANET'||$f['ESTAT_FACTURA']!=='ISSUED'
                ||$f['ESTAT_COBRAMENT']!=='PAID'||$f['TIPUS_FACTURA']!=='F1'||$f['TIPUS_SERIE']!=='A'||self::cents($f['TOTAL'])!==$amount
                ||self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1'.$suffix,[$uuid]))self::conflict();
            $r=self::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            $line=self::one($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            if(!$r||$r['SOURCE_TYPE']!=='INSCRIPCIO'||(int)$r['SOURCE_ID']!==$id||(int)$r['IDPAG']!==$idpag||$r['RELATION_TYPE']!=='ORIGIN'||(int)$r['VISIBLE_ALUMNE']!==1
                ||!$line||$line['SOURCE_TYPE']!=='INSCRIPCIO'||(int)$line['SOURCE_ID']!==$id||self::cents($line['TOTAL'])!==$amount)self::conflict();
            $p=self::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?'.$suffix,[$payment]);
            $a=self::one($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?'.$suffix,[$payment]);
            $all=self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
            if(!$p||$p['IDEMPOTENCY_KEY']!=='USOC_STUDENT_TRANSFER|'.hash('sha256',$f['IDEMPOTENCY_KEY'])
                ||$p['TIPUS_MOVIMENT']!=='CHARGE'||$p['ESTAT']!=='CONFIRMED'||$p['SOURCE_CHANNEL']!=='INTRANET'
                ||$p['METODE']!=='TRANSFERENCIA'||!in_array($p['BANK_NAME'],['BBVA','CAIXA'],true)
                ||!is_string($p['REFERENCIA_BANCARIA'])||$f['IDEMPOTENCY_KEY']!==self::issueKey($idpag,$before,$p['REFERENCIA_BANCARIA'])
                ||(int)$p['IDPAG']!==$idpag||self::cents($p['IMPORT'])!==$amount||!$a||$a['UUID_FACTURA']!==$uuid
                ||self::cents($a['IMPORT_ASSIGNAT'])!==$amount||$a['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT'||array_column($all,'UUID_PAYMENT')!==[$payment])self::conflict();
            $lot=self::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=?'.$suffix,[$payment]);
            if(!$lot||$lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$lot['UUID_CREDIT']!==null||$lot['ID_INSC_ORIGEN']!==null
                ||$lot['UUID_FACTURA']!==$uuid||(int)$lot['ID_FACTURA_LINIA']!==(int)$line['ID']||(int)$lot['ID_INSC_DESTI']!==$id
                ||self::cents($lot['IMPORT'])!==$amount||$lot['CURRENCY']!=='EUR'||$lot['UUID_OPERATION']!==$op['UUID_OPERATION']
                ||$lot['REVERSES_UUID_MOVEMENT']!==null
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1'.$suffix,[$lot['UUID_MOVEMENT'],$lot['UUID_MOVEMENT']])
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1'.$suffix,[$lot['UUID_MOVEMENT']]))self::conflict();
            $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
            $fp=$frozen['payload'];$fr=$fp['relations']??[];$fl=$fp['lines']??[];
            if(count($fr)!==1||count($fl)!==1||($fr[0]['source_type']??null)!=='INSCRIPCIO'
                ||(int)($fr[0]['source_id']??0)!==$id||(int)($fr[0]['idpag']??0)!==$idpag||(int)($fr[0]['visible_alumne']??0)!==1
                ||($fr[0]['relation_type']??'ORIGIN')!=='ORIGIN'||($fl[0]['source_type']??null)!=='INSCRIPCIO'
                ||(int)($fl[0]['source_id']??0)!==$id||self::cents($fl[0]['total']??null)!==$amount
                ||self::cents($fp['totals']['total']??null)!==$amount)self::conflict();
            $recipient=SharedInstallmentCommercialCoverageRepository::billingIdentity($fp['billing']);
            $fractions[]=['before'=>$before,'amount'=>$amount,'invoice'=>$uuid,'payment'=>$payment,'lot'=>$lot['UUID_MOVEMENT'],
                'recipient'=>$recipient,'quote'=>$quote,'date'=>$p['DATA_MOVIMENT']];
        }
        $plan=self::plan($fractions,self::cents($cap));
        $ids=static function(array $rows,string $key):array{$v=array_column($rows,$key);sort($v,SORT_STRING);return $v;};
        $payments=$plan['payments'];sort($payments,SORT_STRING);$lots=$plan['lots'];sort($lots,SORT_STRING);
        if($ids(self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=?'.$suffix,[$idpag]),'UUID_PAYMENT')!==$payments
            ||$ids(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?'.$suffix,[$id,$id]),'UUID_MOVEMENT')!==$lots
            ||self::rows($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 1".$suffix,[$idpag,(string)$id]))self::conflict();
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
            if(!$header||$header['ESTAT_FACTURA']!=='ISSUED'||$header['TIPUS_FACTURA']!=='F1'
                ||$header['IDEMPOTENCY_KEY']!=='INTRANET|USOC_ENTITAT|ID_INSC:'.$id.'|FACT_ALUMNE:'.($plan['invoices'][0]??'')
                ||$header['TOTAL']!==($plan['quote']['entity_amount']??null))self::conflict();
        }
        return $plan;
    }

    public static function assertComplete(PDO $db,string $first,int $id,int $idpag,string $cap):void
    {
        $ledger=self::ledger($db,$id,$idpag,$cap,$db->inTransaction(),true);
        if($ledger['paid']!==$cap||($ledger['invoices'][0]??null)!==$first)self::conflict();
    }

    public static function observe(PDO $db,PDO $web,int $id,bool $lock=false):array
    {
        $row=self::one($web,"SELECT IDPAG,ENTITAT,DATA_BAIXA FROM inscripcions WHERE ID=? LIMIT 2",[$id]);
        if(!$row||strtoupper(trim($row['ENTITAT']??''))!=='USOC'||!in_array($row['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true))self::conflict();
        $idpag=(int)$row['IDPAG'];
        $snapshot=(new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,$idpag,$id);
        $cap=$snapshot['usoc']['student_amount'];
        $ledger=self::ledger($db,$id,$idpag,$cap,$lock);
        if($ledger['pending']==='0.00'||self::cents($snapshot['inscription']['PAGAMENT']??'0.00')!==self::cents($ledger['paid'])
            ||!empty($snapshot['inscription']['FACTURA_RELACIONADA'])
            ||self::rows($db,'SELECT UUID_CASE FROM usoc_financing_case WHERE ID_INSC=? OR IDPAG=? LIMIT 1'.($lock?' FOR UPDATE':''),[$id,$idpag]))self::conflict();
        if($ledger['quote']!==null){
            $quote=array_intersect_key($snapshot['usoc'],$ledger['quote']);ksort($quote,SORT_STRING);
            if($quote!==$ledger['quote'])self::conflict();
        }
        return ['snapshot'=>$snapshot,'ledger'=>$ledger];
    }

    /** Monotonic WEB projection of the proven student-only ledger. This is
     * postcommit recovery, not another fiscal issue or movement. */
    public static function project(PDO $db,PDO $web,int $id,int $idpag,string $cap,string $invoice,string $receipt):array
    {
        return TransitionalProjectionIngress::runOrdinary($db,$web,$id,static function(\Closure $checkpoint)use($db,$web,$id,$idpag,$cap,$invoice,$receipt):array{
            $q=$web->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'");
            $q->execute();if($q->fetchColumn()!=='InnoDB')self::conflict();
            $name='uc013-academic-source:'.$id;
            $q=$web->prepare('SELECT GET_LOCK(?,5)');$q->execute([$name]);
            if((int)$q->fetchColumn()!==1)self::conflict();
            try{
                if(!$web->beginTransaction())self::conflict();
                $row=self::one($web,"SELECT IDPAG,A_PAGAR,PAGAMENT,DNI,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,ENTITAT,DATA_BAIXA,`INSC CURS` AS STATE FROM inscripcions WHERE ID=? FOR UPDATE",[$id]);
                $ledger=self::ledger($db,$id,$idpag,$cap,false,true);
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

    public static function prepare(PDO $db,PDO $web,int $id,array $billing,array $transfer,string $actor):array
    {
        $e=self::observe($db,$web,$id);
        if($e['ledger']['recipient']!==null&&$e['ledger']['recipient']!==SharedInstallmentCommercialCoverageRepository::billingIdentity($billing))self::conflict();
        $payload=(new LegacyUsocInvoicePayloadBuilder())->buildManualStudentInstallment($e['snapshot'],$billing,$transfer,self::cents($e['ledger']['paid']),$actor);
        return $e+['payload'=>$payload];
    }
}
