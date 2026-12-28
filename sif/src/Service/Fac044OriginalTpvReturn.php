<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** An original instrument is a refund destination, not a person's economic
 * identity. Never export this proof as owner_verified, wallet or consent. */
final class Fac044OriginalTpvReturn
{
    public const SCHEMA='FAC044_ORIGINAL_TPV_V1';
    public const BENEFICIARY='ORIGINAL_TPV';

    private static function need(bool $ok):void
    {
        if(!$ok) throw new \DomainException('FAC044 original TPV receipt requires review');
    }

    /** Only one directly attributed, individual CURS capture. The normal
     * snapshot has already reconciled physical and fiscal lots and protection. */
    public static function read(PDO $db,int $id,array $snapshot,string $payment):array
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development'
            &&($snapshot['receipts_verified']??false)===true
            &&is_int($snapshot['protected_cents']??null)&&$snapshot['protected_cents']>=0
            &&CourseReceiptOwnershipJournal::uuid($payment)&&$id>0);
        $roots=$snapshot['receipt_attributions_by_lot']??[];
        self::need(is_array($roots)&&$roots!==[]&&count($roots)<=200);
        $p=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        self::need(is_array($p)&&is_string($p['DS_ORDER']));
        $charge=IndependentInvoiceRefundLedger::lockedOriginalCharge($db,$payment,$p['DS_ORDER']);
        $invoice=null;$line=null;$lots=[];
        foreach($roots as $lot=>$r){
            self::need(($r['uuid_payment']??null)===$payment&&($r['root_movement_uuid']??null)===$lot
                &&($r['root_enrollment_id']??null)===$id
                &&!isset($r['incoming_transfer_uuid'])&&!isset($r['compensation_receipt_uuid'])&&!isset($r['historical_receipt_parts'])
                &&($r['current_invoice_uuid']??null)===($r['uuid_factura']??null)
                &&CourseReceiptOwnershipJournal::uuid($r['uuid_factura']??null)&&is_int($r['line_id']??null)&&$r['line_id']>0);
            $invoice??=$r['uuid_factura'];$line??=$r['line_id'];
            self::need($invoice===$r['uuid_factura']&&$line===$r['line_id']);
            $lots[]=$lot;
        }
        $f=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$line]);
        self::need(is_array($f)&&$f['UUID_FACTURA']===$invoice&&$f['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$f['SOURCE_ID']===(string)$id);
        // Full gross capture allocated to one original enrollment/invoice.
        // Include spent lots: multiple original recipients must not pass.
        $rows=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($db,$payment,true);
        $total=0;$seen=[];
        foreach($rows as $r){
            self::need(($r['UUID_PAYMENT']??null)===$payment&&($r['UUID_FACTURA']??null)===$invoice
                &&(string)($r['ID_FACTURA_LINIA']??'')===(string)$line
                &&(string)($r['ID_INSC_DESTI']??'')===(string)$id&&($r['CURRENCY']??null)==='EUR'
                &&CourseReceiptOwnershipJournal::uuid($r['UUID_MOVEMENT']??null)&&!isset($seen[$r['UUID_MOVEMENT']]));
            $seen[$r['UUID_MOVEMENT']]=true;$total+=DecimalAmount::cents($r['IMPORT']);
        }
        self::need($total===DecimalAmount::cents($charge['IMPORT'])&&array_diff($lots,array_keys($seen))===[]);
        sort($lots,SORT_STRING);
        return ['schema'=>self::SCHEMA,'uuid_payment'=>$payment,'ds_order'=>$p['DS_ORDER'],'enrollment_id'=>$id,
            'uuid_factura'=>$invoice,'line_id'=>$line,'lots'=>$lots,'confirmed_charge_cents'=>$total];
    }

    public static function candidate(PDO $db,int $id,array $snapshot,string $payment):?array
    {
        try{return self::read($db,$id,$snapshot,$payment);}
        catch(\DomainException|SifException){return null;}
    }

    public static function matches(array $source,array $scope):bool
    {
        return ($scope['schema']??null)===self::SCHEMA&&($source['original_tpv_scope']??null)===$scope
            &&($source['receipts_verified']??null)===true
            &&is_array($scope['lots']??null)&&$scope['lots']!==[]
            &&array_diff(array_keys($source['eligible_lots']??[]),$scope['lots'])===[]
            &&array_diff($scope['lots'],array_keys($source['eligible_lots']??[]))===[];
    }

    public static function destinationHash(string $payment,string $order):string
    {return hash('sha256',self::SCHEMA.'|'.$payment.'|'.$order);}

    /** The independent settled-receipt signer attests the same original order,
     * not a fictional person. This identity is never accepted on bank rails,
     * credits, specialist or multisource allocations. */
    public static function assertEvidence(array $e):void
    {
        if(($e['beneficiary']['type']??null)!==self::BENEFICIARY) return;
        $o=$e['redsys_origin']??[];$parts=$e['allocations']??[];
        self::need(($e['environment']??null)==='development'&&($e['method']??null)==='REDSYS'
            &&is_array($o)&&CourseReceiptOwnershipJournal::uuid($o['uuid_payment']??null)&&is_string($o['ds_order']??null)
            &&($e['beneficiary']['ref']??null)===$o['uuid_payment']
            &&($e['beneficiary']['destination_sha256']??null)===self::destinationHash($o['uuid_payment'],$o['ds_order'])
            &&($e['beneficiary']['name']??null)==='TPV original'
            &&is_array($parts)&&array_is_list($parts)&&count($parts)===1&&is_array($parts[0]));
        $p=$parts[0];
        self::need(RefundRegistrationSourceResolver::kind($p)==='MEMBER'&&is_int($p['source_enrollment_id']??null)
            &&($p['owner_type']??null)===self::BENEFICIARY&&($p['owner_ref']??null)===$o['uuid_payment']
            &&($p['ownership_basis']??null)==='DIRECT'&&($p['ownership_evidence_ref']??null)===self::destinationHash($o['uuid_payment'],$o['ds_order'])
            &&($p['consent_evidence_ref']??null)===null&&($p['uuid_credit']??null)===null
            &&!isset($p['credit_ownership_bindings'])&&!isset($p['uuid_application'])
            &&($p['origin_payment_uuids']??null)===[$o['uuid_payment']]);
        IndependentInvoiceRefundLedger::assertReceiptMethod($e);
    }

    /** Checked under case and FLOW locks before UC028 registers any receipt. */
    public static function assertCase(array $case,array $evidence):void
    {
        $display=json_decode($case['display_json'],true,16,JSON_THROW_ON_ERROR);
        $scope=$display['original_tpv_scope']??null;
        if($scope===null)return;
        $origin=$evidence['redsys_origin']??[];
        $parts=$evidence['allocations']??[];
        self::need(($evidence['method']??null)==='REDSYS'&&is_array($parts)&&array_is_list($parts)&&count($parts)===1&&is_array($parts[0])
            &&($origin['uuid_payment']??null)===$scope['uuid_payment']&&($origin['ds_order']??null)===$scope['ds_order']
            &&($parts[0]['source_enrollment_id']??null)===$scope['enrollment_id']
            &&($parts[0]['uuid_factura']??null)===$scope['uuid_factura']
            &&($parts[0]['origin_payment_uuids']??null)===[$scope['uuid_payment']]
            &&($parts[0]['ownership_basis']??null)==='DIRECT'&&($parts[0]['uuid_credit']??null)===null
            &&!isset($parts[0]['credit_ownership_bindings'])&&RefundRegistrationSourceResolver::kind($parts[0])==='MEMBER');
    }

    /** Actual UC028 selected movements must be direct on the same enrollment
     * and invoice; matching only the ancestry of a transferred lot is unsafe. */
    public static function assertSelection(PDO $db,array $evidence,array $selection):void
    {
        if(($evidence['beneficiary']['type']??null)!==self::BENEFICIARY)return;
        self::assertEvidence($evidence);
        $p=$evidence['allocations'][0];$id=$p['source_enrollment_id'];$uuid=$evidence['redsys_origin']['uuid_payment'];
        self::need(count($selection)===1&&isset($selection[$id])&&$selection[$id]!==[]);
        $charge=IndependentInvoiceRefundLedger::lockedOriginalCharge($db,$uuid,$evidence['redsys_origin']['ds_order']);
        $roots=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($db,$uuid,true);
        $gross=0;$seen=[];
        foreach($roots as $root){
            self::need(($root['UUID_PAYMENT']??null)===$uuid&&($root['UUID_FACTURA']??null)===$p['uuid_factura']
                &&(int)($root['ID_INSC_DESTI']??0)===$id&&($root['CURRENCY']??null)==='EUR'
                &&CourseReceiptOwnershipJournal::uuid($root['UUID_MOVEMENT']??null)&&!isset($seen[$root['UUID_MOVEMENT']]));
            $seen[$root['UUID_MOVEMENT']]=true;$gross+=DecimalAmount::cents($root['IMPORT']);
        }
        self::need($gross===DecimalAmount::cents($charge['IMPORT'])&&array_diff_key($selection[$id],$seen)===[]);
        foreach($selection[$id] as $lot=>$n){
            $r=InvoicePaymentLinkService::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot]);
            self::need(is_array($r)&&$r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$r['UUID_PAYMENT']===$uuid
                &&$r['UUID_FACTURA']===$p['uuid_factura']&&(int)$r['ID_INSC_DESTI']===$id
                &&(int)($r['ID_INSC_ORIGEN']??0)===0&&$r['UUID_CREDIT']===null);
            $line=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$r['ID_FACTURA_LINIA']]);
            self::need(is_array($line)&&$line['SOURCE_TYPE']==='INSCRIPCIO'&&$line['UUID_FACTURA']===$p['uuid_factura']&&(string)$line['SOURCE_ID']===(string)$id);
        }
    }
}
