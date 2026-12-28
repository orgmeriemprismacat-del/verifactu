<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Return of an already applied monetary credit. Never refunds the wallet
 * itself, creates a new credit, or invents an enrollment movement. */
final class IndependentInvoiceRefundLedger
{
    private const RESOURCE='INDEPENDENT_COMPENSATION_RETURN';
    private const ACTION='INDEPENDENT_COMPENSATION_RETURNED';

    private static function need(bool $ok):void
    {
        if(!$ok)throw SifException::conflict('Independent compensation return requires exact approved ownership and remaining application');
    }

    private static function hash(array $value):string
    {return (new PayloadIdempotencyValidator())->calculateHash($value);}

    /** One signed binding identifies one application. Multiple applications
     * of the same credit cannot be disambiguated by a header-level receipt. */
    public static function select(array $applications,array $returned,array $part,array $evidence):array
    {
        $bindings=$part['credit_ownership_bindings']??null;
        self::need(($evidence['method']??null)==='TRANSFERENCIA'
            &&is_array($bindings)&&array_is_list($bindings)&&count($bindings)===1
            &&($part['ownership_basis']??null)==='DIRECT'&&($part['uuid_credit']??null)===null);
        $binding=$bindings[0];
        self::need(($binding['ownership_basis']??null)==='DIRECT'
            &&($binding['owner_type']??null)===($part['owner_type']??null)
            &&($binding['owner_ref']??null)===($part['owner_ref']??null)
            &&is_string($binding['ownership_evidence_ref']??null)&&$binding['ownership_evidence_ref']!=='');
        $matches=array_values(array_filter($applications,static fn($a)=>$a['credit']===($binding['uuid_credit']??null)
            &&$a['invoice']===($part['uuid_factura']??null)));
        self::need(count($matches)===1);
        $app=$matches[0];
        $roots=$part['origin_payment_uuids']??null;
        self::need(is_array($roots)&&array_is_list($roots));
        sort($roots,SORT_STRING);
        $amount=RefundRegistrationSourceResolver::cents($part['amount']??null);
        self::need($roots===$app['receipts']&&$amount>0
            &&$amount<=$app['cents']-($returned[$app['payment']]??0));
        return $app;
    }

    /** Recheck the whole monetary origin before any new bank receipt commits.
     * The credit remains spent; this is a return from its destination. */
    public static function assertBacking(PDO $db,array $app,array $part):void
    {
        $credit=InvoicePaymentLinkService::one($db,'SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$app['credit']]);
        self::need(is_array($credit)&&$credit['HOLDER_TYPE']===$part['owner_type']
            &&'NIF:'.strtoupper(trim((string)$credit['HOLDER_NIF_CIF']))===$part['owner_ref']);
        $source=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$credit);
        self::need($source['original_receipts']===$app['receipts']
            &&Uc004MultilineCreditOwner::approvedCreditOwner($db,$credit,$app['receipts'])===$app['owner']
            &&self::hash(IndependentInvoiceCompensationOwner::prior($db,$app['payment']))===self::hash($app));
    }

    /** Append-only proof, verified against the actual fiscal allocation. */
    public static function append(PDO $db,string $payment,array $app,int $amount,array $evidence,string $case):array
    {
        self::need($db->inTransaction()&&UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled()
            &&$amount>0&&$amount<=$app['cents']);
        $record=['payment'=>$payment,'application'=>$app,'cents'=>$amount,'case'=>$case,
            'evidence_id'=>$evidence['evidence_id'],'digest'=>$evidence['source_evidence_sha256'],
            'external_refund_id'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],'bank'=>$evidence['bank'],'settled_at'=>$evidence['settled_at']];
        (new SifAuditEventRepository())->append($db,['request_id'=>$payment,'correlation_id'=>$payment,
            'action'=>self::ACTION,'result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$payment,
            'source_environment'=>TransitionalBusinessRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'SYSTEM',
            'after_hash'=>self::hash($record),'changeset'=>['version'=>1,'return'=>$record]]);
        self::need(self::hash(self::read($db,$payment)??[])===self::hash($record));
        return $record;
    }

    public static function read(PDO $db,string $payment):?array
    {
        $rows=InvoicePaymentLinkService::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? AND RESULT='SUCCEEDED' FOR UPDATE",
            [self::RESOURCE,$payment,self::ACTION]);
        if($rows===[])return null;
        self::need(count($rows)===1);
        $data=json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $r=$data['return']??null;
        self::need(($data['version']??null)===1&&is_array($r)&&($r['payment']??null)===$payment
            &&is_array($r['application']??null)&&is_int($r['cents']??null)&&$r['cents']>0
            &&is_string($r['case']??null)&&is_string($r['evidence_id']??null)&&is_string($r['digest']??null)
            &&hash_equals((string)$rows[0]['AFTER_HASH'],self::hash($r)));
        $app=IndependentInvoiceCompensationOwner::prior($db,$r['application']['payment']);
        self::need(self::hash($app)===self::hash($r['application'])&&$r['cents']<=$app['cents']);
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        $a=InvoicePaymentLinkService::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        self::need(is_array($p)&&$p['TIPUS_MOVIMENT']==='REFUND'&&$p['METODE']==='TRANSFERENCIA'
            &&$p['ESTAT']==='CONFIRMED'&&$p['IDPAG']===null&&count($a)===1
            &&$p['PROVIDER_REF']===$r['external_refund_id']&&$p['REFERENCIA_BANCARIA']===$r['reference']
            &&$p['BANK_NAME']===$r['bank']&&$p['DATA_MOVIMENT']===$r['settled_at']
            &&$a[0]['UUID_FACTURA']===$app['invoice']&&$a[0]['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'
            &&DecimalAmount::cents($p['IMPORT'])===$r['cents']&&DecimalAmount::cents($a[0]['IMPORT_ASSIGNAT'])===$r['cents']
            &&InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$payment])===[]
            &&RefundRegistrationReceiptClaim::imported($db,'DEVELOPMENT',$r['digest'])===$r['evidence_id']);
        foreach ([['PROVIDER_REF|'.$r['external_refund_id']],
            ['BANK_REFERENCE|'.$r['reference'],'BANK_REF|'.$r['reference']]] as $keys) {
            $claims=InvoicePaymentLinkService::rows($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN ('.implode(',',array_fill(0,count($keys),'?')).') FOR UPDATE',$keys);
            self::need($claims!==[]);
            foreach($claims as $claim)self::need($claim['UUID_PAYMENT']===$payment);
        }
        return $r;
    }
}
