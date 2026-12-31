<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** UC086 payer scope: never projects entity funds into the student's balance. */
final class UsocEntityInvoiceLinkScope
{
    public const KIND='USOC_ENTITY';
    public static function discover(PDO $db,string $invoice):?array
    {
        return InvoicePaymentLinkService::one($db,'SELECT * FROM usoc_financing_case WHERE UUID_ENTITY_INVOICE=?',[$invoice]);
    }

    public static function readLocked(PDO $db,PDO $web,string $invoice,array $expected):array
    {
        if(!$db->inTransaction()||$db===$web||$web->inTransaction())throw SifException::conflict('USOC custody requires owning transaction');
        return self::inspect($db,$web,$invoice,$expected);
    }

    public static function transferTarget(PDO $db,PDO $web,string $invoice,array $expected):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($db,$web);
        if(!$db->inTransaction()||!$web->inTransaction())throw SifException::conflict('Missing USOC transfer locks');
        return self::inspect($db,$web,$invoice,$expected,true);
    }

    private static function inspect(PDO $db,PDO $web,string $invoice,array $expected,bool $transfer=false):array
    {
        $id=(int)$expected['ID_INSC'];$idpag=(int)$expected['IDPAG'];
        if($id<1||$idpag<1)throw SifException::conflict('USOC entity identity invalid');
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        $case=InvoicePaymentLinkService::one($db,'SELECT * FROM usoc_financing_case WHERE UUID_ENTITY_INVOICE=? FOR UPDATE',[$invoice]);
        if(!$case||self::identity($case)!==self::identity($expected))throw SifException::conflict('USOC entity case changed');
        if(!in_array($case['STATUS'],['ENTITY_INVOICED','ENTITY_PARTIAL'],true)||$case['STUDENT_PAYMENT_STATUS']!=='PAID')throw SifException::conflict('USOC entity case not collectible');
        $enrollment=InvoicePaymentLinkService::one($web,'SELECT ID,IDPAG,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,DATA_BAIXA FROM inscripcions WHERE ID=?',[$id]);
        if(!$enrollment||(int)$enrollment['IDPAG']!==$idpag||(int)$enrollment['TIPUS_DESC']!==4||(int)$enrollment['VALID_DESC']!==1
            ||$enrollment['USOC_PAYMENT_MODEL']!==UsocCheckoutModelPolicy::ENTITY_FINANCING
            ||!in_array($enrollment['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true))throw SifException::conflict('USOC entity WEB scope changed');
        $student=$case['UUID_STUDENT_INVOICE'];
        $nativeStudent=Uc004MultilineUsocQuota::student($db,$case);
        $headers=[];
        $uuids=[$invoice,$student];sort($uuids,SORT_STRING);
        foreach($uuids as $uuid){
            $headers[$uuid]=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,TOTAL,ESTAT_FACTURA,ESTAT_COBRAMENT,TIPUS_FACTURA,TIPUS_SERIE,IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            $nativeLeg=$uuid===$student&&$nativeStudent!==null;
            if(!$headers[$uuid]||!in_array($headers[$uuid]['ESTAT_FACTURA'],$nativeLeg?['ISSUED','RECTIFIED']:['ISSUED'],true)||$headers[$uuid]['TIPUS_FACTURA']!=='F1'||$headers[$uuid]['TIPUS_SERIE']!=='A'
                ||(!$nativeLeg&&InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$uuid])))throw SifException::conflict('USOC fiscal scope requires reconciliation');
        }
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        $rels=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        $frozen=$f['payload']['relations']??null;
        $line=InvoicePaymentLinkService::one($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        $total=self::cents($case['ENTITY_AMOUNT']);
        $studentAggregate=ManualUsocStudentInstallment::isKey($headers[$student]['IDEMPOTENCY_KEY']);
        $transferred=Fac044UsocStudentTransfer::isKey($headers[$student]['IDEMPOTENCY_KEY']);
        if($transferred)
            Fac044UsocStudentTransfer::assertPaid($db,$student,$id,$idpag,$case['STUDENT_AMOUNT']);
        if($studentAggregate)ManualUsocStudentInstallment::assertComplete($db,$student,$id,$idpag,$case['STUDENT_AMOUNT']);
        if(count($rels)!==1||!is_array($frozen)||count($frozen)!==1||!self::matchesRelation($rels[0],$id,$idpag)||!self::matchesRelation(array_change_key_case($frozen[0],CASE_UPPER),$id,$idpag)
            ||!$line||$line['SOURCE_TYPE']!=='INSCRIPCIO'||(int)$line['SOURCE_ID']!==$id||self::cents($line['TOTAL'])!==$total
            ||self::cents($headers[$invoice]['TOTAL'])!==$total||self::cents($f['payload']['totals']['total']??null)!==$total
            ||($nativeStudent!==null?(!$nativeStudent['unchanged']||$nativeStudent['status']!=='PAID'):
                ($headers[$student]['ESTAT_COBRAMENT']!=='PAID'
                ||(!$studentAggregate&&!$transferred&&(self::cents($headers[$student]['TOTAL'])!==self::cents($case['STUDENT_AMOUNT'])
                ||self::cents((new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($db,$student))!==self::cents($case['STUDENT_AMOUNT']))))))
            throw SifException::conflict('USOC payer allocation or frozen fiscal evidence differs');
        // Dedicated transfer allocations have no credit application. Verify both journal copies once.
        $history=$transfer?Fac044UsocEntityTransfer::posted($db,$invoice):null;
        $paid=0;
        foreach(InvoicePaymentLinkService::rows($db,'SELECT p.UUID_PAYMENT,p.IDPAG,p.IMPORT AS PAYMENT_TOTAL,p.ESTAT,p.TIPUS_MOVIMENT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS PAYMENT_ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? FOR UPDATE',[$invoice]) as $p){
            $joint=$p['TIPUS_MOVIMENT']==='CHARGE'?ManualExternalTpvInvoiceReceipt::entityScope($db,$p['UUID_PAYMENT'],$invoice,self::KIND):null;
            if($joint!==null){
                if($joint['case_uuid']!==$case['UUID_CASE'])throw SifException::conflict('USOC joint entity ownership differs');
                $p['PAYMENT_TOTAL']=$p['IMPORT_ASSIGNAT'];$p['PAYMENT_ALLOCATION_COUNT']=1;
            }
            if($history!==null){
                if($p['TIPUS_MOVIMENT']!=='COMPENSATION'||!in_array($p['UUID_PAYMENT'],array_column($history['events'],'payment'),true))
                    throw SifException::conflict('Unexpected reassigned USOC payment');
            }elseif($p['TIPUS_MOVIMENT']==='COMPENSATION'){
                $proof=IndependentInvoiceCompensationOwner::prior($db,$p['UUID_PAYMENT']);
                if($proof['kind']!==self::KIND||$proof['invoice']!==$invoice||$proof['case']!==$case['UUID_CASE']
                    ||$proof['cents']!==self::cents($p['IMPORT_ASSIGNAT']))throw SifException::conflict('USOC entity compensation ownership differs');
            }else self::assertEntityPriorReceipt($p);
            if(InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=?'.($joint!==null?' AND UUID_FACTURA=?':'').' LIMIT 1 FOR UPDATE',$joint!==null?[$p['UUID_PAYMENT'],$invoice]:[$p['UUID_PAYMENT']]))
                throw SifException::conflict('USOC entity receipt has student fund allocation');
            $paid+=self::cents($p['IMPORT_ASSIGNAT']);
        }
        if($total<=0||$paid<0||$paid>=$total||$headers[$invoice]['ESTAT_COBRAMENT']!==($paid===0?'PENDING':'PARTIAL')||$case['ENTITY_PAYMENT_STATUS']!==$headers[$invoice]['ESTAT_COBRAMENT'])
            throw SifException::conflict('USOC entity balance changed');
        $scope=InvoicePaymentLinkScope::summarize($invoice,[['id_insc'=>$id,'idpag'=>$idpag,'line_id'=>(int)$line['ID'],'pending_cents'=>$total-$paid,'bank_review_required'=>false]]);
        return $scope+['kind'=>self::KIND,'case_uuid'=>$case['UUID_CASE'],'student_invoice'=>$student];
    }

    /** Prior historical money is attributable only to this payer, never
     * implicitly mixed with the student obligation by a shared IDPAG. */
    public static function assertEntityPriorReceipt(array $p):void
    {
        if(($p['ESTAT']??null)!=='CONFIRMED'||($p['TIPUS_MOVIMENT']??null)!=='CHARGE'
            ||($p['IDPAG']??null)!==null||!in_array($p['PAYMENT_ALLOCATION_COUNT']??null,[1,'1'],true)
            ||($p['TIPUS_ASSIGNACIO']??null)!=='INVOICE_PAYMENT'
            ||self::cents($p['IMPORT_ASSIGNAT']??null)<=0
            ||self::cents($p['IMPORT_ASSIGNAT']??null)!==self::cents($p['PAYMENT_TOTAL']??null))
            throw SifException::conflict('USOC entity receipt requires exclusive fiscal attribution');
    }
    private static function cents(mixed $v):int
    {
        if(!is_string($v)&&!is_int($v)||!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))throw SifException::conflict('USOC exact money required');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function identity(array $case):array
    {
        return [(string)($case['UUID_CASE']??''),(string)($case['UUID_ENTITY_INVOICE']??''),(string)($case['UUID_STUDENT_INVOICE']??''),(int)($case['ID_INSC']??0),(int)($case['IDPAG']??0),(string)($case['STUDENT_AMOUNT']??''),(string)($case['ENTITY_AMOUNT']??'')];
    }
    public static function matchesRelation(array $r,int $id,int $idpag):bool
    {
        return ($r['SOURCE_TYPE']??null)==='INSCRIPCIO'&&($r['RELATION_TYPE']??null)==='USOC_ENTITY'
            &&(string)($r['SOURCE_ID']??'')===(string)$id&&(string)($r['IDPAG']??'')===(string)$idpag
            &&array_key_exists('VISIBLE_ALUMNE',$r)&&in_array($r['VISIBLE_ALUMNE'],[0,'0',false],true);
    }
}
