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

    /** New TPV proof is part of the signed envelope, not a value supplied by
     * the operator. One Redsys return is tied to one physical original order. */
    public static function assertReceiptMethod(array $evidence):void
    {
        if(($evidence['method']??null)==='TRANSFERENCIA'){
            self::need(!array_key_exists('redsys_origin',$evidence));return;
        }
        $origin=$evidence['redsys_origin']??null;
        self::need(($evidence['method']??null)==='REDSYS'&&($evidence['environment']??null)==='development'
            &&is_array($origin)&&count($origin)===2&&CourseReceiptOwnershipJournal::uuid($origin['uuid_payment']??null)
            &&is_string($origin['ds_order']??null)&&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$origin['ds_order'])===1
            &&is_array($evidence['allocations']??null)&&$evidence['allocations']!==[]);
        foreach($evidence['allocations'] as $p)self::need(($p['origin_payment_uuids']??null)===[$origin['uuid_payment']]
            &&($p['ownership_basis']??null)==='DIRECT');
    }

    /** Do not use the refund order as a second charge or assume a legacy
     * manual TPV entry is the captured Redsys receipt. */
    public static function assertTpvOrigin(PDO $db,array $evidence):void
    {
        self::assertReceiptMethod($evidence);
        if($evidence['method']!=='REDSYS')return;
        $origin=$evidence['redsys_origin'];$uuid=$origin['uuid_payment'];$order=$origin['ds_order'];
        $p=self::lockedOriginalCharge($db,$uuid,$order,Fac044OriginalTpvReturn::receiptDestination($evidence['beneficiary']['type']??null));
        self::need(DecimalAmount::cents($p['IMPORT'])>=RefundRegistrationSourceResolver::cents($evidence['amount'])
            &&$p['DATA_MOVIMENT']<=$evidence['settled_at']
            &&($evidence['external_refund_id']??null)!==$order);
    }

    /** Original WEB or native manual checkout capture, independent of the
     * identity of the cardholder. A historical/manual entry alone is not capture. */
    public static function lockedOriginalCharge(PDO $db,string $uuid,string $order,bool $allowExternal=false):array
    {
        self::need($db->inTransaction()
            &&CourseReceiptOwnershipJournal::uuid($uuid)&&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)===1);
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        self::need(is_array($p)&&$p['TIPUS_MOVIMENT']==='CHARGE'&&$p['ESTAT']==='CONFIRMED'&&$p['METODE']==='REDSYS'
            &&$p['DS_ORDER']===$order
            &&preg_match('/^[a-f0-9]{64}$/D',(string)$p['PAYLOAD_HASH'])===1
            &&DecimalAmount::cents($p['IMPORT'])>0);
        // External TPV means a durable reconciled receipt, not a manually
        // typed order or a historical migration. Native callback checks stay intact.
        if($allowExternal&&getenv('SIF_ENV')==='development'&&$p['SOURCE_CHANNEL']==='RECONCILIATION'){
            $key=(string)$p['IDEMPOTENCY_KEY'];
            if(str_starts_with($key,ManualExternalTpvInvoiceReceipt::PREFIX)){
                ManualExternalTpvInvoiceReceipt::verified($db,$uuid);
                return $p;
            }
            if($p['IDPAG']===null&&$key==='PAYMENT|RECONCILIATION|MANUAL:'.$order){
                // Independent manual receipt already reconciled by its private
                // terminal. Re-read the immutable accounting outcome, not the
                // name of the customer or an asserted cardholder.
                $r=InvoicePaymentLinkService::one($db,'SELECT * FROM manual_independent_tpv_reconciliation WHERE DS_ORDER=? FOR UPDATE',[$order]);
                self::need(is_array($r)&&$r['UUID_PAYMENT']===$uuid&&$r['DS_ORDER']===$order
                    &&$r['AMOUNT']===$p['IMPORT']&&$r['MOVEMENT_DATE']===$p['DATA_MOVIMENT']
                    &&$r['BANK_REFERENCE']===$p['REFERENCIA_BANCARIA']&&$p['PROVIDER_REF']===$order
                    &&CourseReceiptOwnershipJournal::sha($r['PROOF_SHA256'])&&CourseReceiptOwnershipJournal::sha($r['BANK_EVIDENCE_SHA256'])
                    &&CourseReceiptOwnershipJournal::sha($r['COMMERCIAL_EVIDENCE_SHA256'])
                    &&!empty($r['BANK_VERIFIED_AT'])&&!empty($r['ACTOR_ID']));
                ManualIndependentHistoricalTpvService::assertBankJournal($db,$r,true);
                $allocation=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
                self::need($allocation===[['UUID_FACTURA'=>$r['UUID_FACTURA'],'IMPORT_ASSIGNAT'=>$r['AMOUNT'],'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']]);
                $claims=InvoicePaymentLinkService::rows($db,'SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?,?,?) FOR UPDATE',
                    ['DS_ORDER|'.$order,'PROVIDER_REF|'.$order,'BANK_REFERENCE|'.$r['BANK_REFERENCE'],'BANK_REF|'.$r['BANK_REFERENCE']]);
                self::need(in_array('DS_ORDER|'.$order,array_column($claims,'RECEIPT_KEY'),true)
                    &&array_intersect(['BANK_REFERENCE|'.$r['BANK_REFERENCE'],'BANK_REF|'.$r['BANK_REFERENCE']],array_column($claims,'RECEIPT_KEY'))!==[]
                    &&array_values(array_unique(array_column($claims,'UUID_PAYMENT')))===[$uuid]);
                return $p;
            }
            if(str_starts_with($key,ManualExternalTpvReceipt::PREFIX)){
                $roots=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()))
                    ->findLogicalExternalAllocationsForPayment($db,$uuid,true);
                self::need(count($roots)===1&&(int)$roots[0]['ID_INSC_DESTI']>0&&(int)$p['IDPAG']>0);
                self::need(ManualExternalTpvReceipt::fiscalEvidence($db,$p,[
                    'kind'=>'CURS','idpag'=>(int)$p['IDPAG'],'member_ids'=>[(int)$roots[0]['ID_INSC_DESTI']]])!==null);
                return $p;
            }
        }
        self::need($p['SOURCE_CHANNEL']==='REDSYS');
        $signed=InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,STATUS,RESPONSE_CODE FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$order]);
        self::need(count($signed)===1&&$signed[0]['DS_ORDER']===$order&&$signed[0]['STATUS']==='CAPTURED'
            &&ctype_digit((string)$signed[0]['RESPONSE_CODE'])&&(int)$signed[0]['RESPONSE_CODE']<=99
            &&preg_match('/^[a-f0-9]{64}$/D',(string)$signed[0]['PAYLOAD_HASH'])===1
            &&DecimalAmount::cents($signed[0]['IMPORT'])===DecimalAmount::cents($p['IMPORT']));
        $notes=InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER,PAYLOAD_HASH,STATUS,SIGNATURE_VALID,IMPORT,CURRENCY_CODE,RESPONSE_CODE FROM redsys_notifications WHERE DS_ORDER=? AND PAYLOAD_HASH=? FOR UPDATE',[$order,$signed[0]['PAYLOAD_HASH']]);
        self::need(count($notes)===1&&$notes[0]['DS_ORDER']===$order&&$notes[0]['PAYLOAD_HASH']===$signed[0]['PAYLOAD_HASH']
            &&$notes[0]['STATUS']==='VALIDATED'&&(int)$notes[0]['SIGNATURE_VALID']===1&&(string)$notes[0]['CURRENCY_CODE']==='978'
            &&(string)$notes[0]['RESPONSE_CODE']===(string)$signed[0]['RESPONSE_CODE']
            &&DecimalAmount::cents($notes[0]['IMPORT'])===DecimalAmount::cents($p['IMPORT']));
        $claims=InvoicePaymentLinkService::rows($db,'SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) FOR UPDATE',['DS_ORDER|'.$order,'PROVIDER_REF|'.$order]);
        self::need(in_array('DS_ORDER|'.$order,array_column($claims,'RECEIPT_KEY'),true)
            &&array_values(array_unique(array_column($claims,'UUID_PAYMENT')))===[$uuid]);
        return $p;
    }

    /** Each source owner and intermediate credit must attest the same right
     * to the one settled beneficiary. A transfer may have different owners,
     * but consent/assignment must be explicit on both signed records. */
    public static function assertRights(array $part,array $binding,array $beneficiary):void
    {
        self::assertOwnerRight($part,$beneficiary);
        $basis=$part['ownership_basis'];
        self::need(($binding['ownership_basis']??null)===$basis
            &&($binding['owner_type']??null)===($part['owner_type']??null)
            &&($binding['owner_ref']??null)===($part['owner_ref']??null)
            &&is_string($binding['ownership_evidence_ref']??null)&&$binding['ownership_evidence_ref']!=='');
        if($basis!=='DIRECT')self::need(is_string($binding['consent_evidence_ref']??null)&&trim($binding['consent_evidence_ref'])!=='');
    }

    /** Signed source entitlement shared with native entity line returns. */
    public static function assertOwnerRight(array $part,array $beneficiary):void
    {
        $basis=$part['ownership_basis']??null;
        self::need(in_array($basis,['DIRECT','THIRD_PARTY','ASSIGNMENT'],true)
            &&is_string($part['ownership_evidence_ref']??null)&&trim($part['ownership_evidence_ref'])!=='');
        if($basis==='DIRECT')self::need(($part['owner_type']??null)===($beneficiary['type']??null)
            &&($part['owner_ref']??null)===($beneficiary['ref']??null));
        else self::need(is_string($part['consent_evidence_ref']??null)&&trim($part['consent_evidence_ref'])!=='');
    }

    /** One signed binding identifies one application. */
    public static function select(array $applications,array $returned,array $part,array $evidence):array
    {
        self::assertReceiptMethod($evidence);
        $bindings=$part['credit_ownership_bindings']??null;
        self::need(is_array($bindings)&&array_is_list($bindings)&&count($bindings)===1&&($part['uuid_credit']??null)===null);
        $binding=$bindings[0];
        self::need(is_array($binding));
        self::assertRights($part,$binding,$evidence['beneficiary']??[]);
        $matches=array_values(array_filter($applications,static fn($a)=>$a['credit']===($binding['uuid_credit']??null)
            &&$a['invoice']===($part['uuid_factura']??null)
            &&(!isset($part['uuid_application'])||$a['payment']===$part['uuid_application'])));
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

    /** New records preserve every allocation of the one external receipt.
     * Legacy version 1 records remain readable without reinterpretation. */
    public static function append(PDO $db,string $payment,array $app,int $amount,array $evidence,string $case):array
    {
        return self::appendBatch($db,$payment,[['application'=>$app,'cents'=>$amount,'case'=>$case,'part'=>$evidence['allocations'][0]]],$evidence)[0];
    }

    public static function appendBatch(PDO $db,string $payment,array $slices,array $evidence):array
    {
        self::need($db->inTransaction()&&UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled()
            &&$slices!==[]&&count($slices)===count($evidence['allocations']));
        self::assertTpvOrigin($db,$evidence);
        $signed=array_map([self::class,'hash'],$evidence['allocations']);
        $selected=array_map(static fn($s)=>self::hash($s['part']),$slices);
        sort($signed,SORT_STRING);sort($selected,SORT_STRING);self::need($signed===$selected);
        $records=[];
        foreach($slices as $s){
            self::need($s['cents']>0&&$s['cents']<=$s['application']['cents']);
            $records[]=['payment'=>$payment,'application'=>$s['application'],'cents'=>$s['cents'],'case'=>$s['case'],
                'evidence_id'=>$evidence['evidence_id'],'digest'=>$evidence['source_evidence_sha256'],
                'external_refund_id'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],'bank'=>$evidence['bank'],'settled_at'=>$evidence['settled_at'],
                'method'=>$evidence['method'],'beneficiary'=>$evidence['beneficiary'],'part'=>$s['part'],'redsys_origin'=>$evidence['redsys_origin']??null];
        }
        (new SifAuditEventRepository())->append($db,['request_id'=>$payment,'correlation_id'=>$payment,
            'action'=>self::ACTION,'result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$payment,
            'source_environment'=>TransitionalBusinessRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'SYSTEM',
            'after_hash'=>self::hash($records),'changeset'=>['version'=>2,'returns'=>$records]]);
        self::need(self::hash(self::readAll($db,$payment))===self::hash($records));
        return $records;
    }

    /** V3 records the specialist subset of the full physical receipt.
     * Each application gets a distinct signed slice, even in one case.
     * Direct USOC slices carry no application, and never consume a wallet. */
    public static function appendMixed(PDO $db,string $payment,array $slices,array $evidence):array
    {
        self::need($db->inTransaction()&&UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled()&&$slices!==[]);
        $records=[];
        foreach($slices as $s){
            $records[]=['payment'=>$payment,'application'=>$s['application'],'cents'=>$s['cents'],'case'=>$s['case'],
                'evidence_id'=>$evidence['evidence_id'],'digest'=>$evidence['source_evidence_sha256'],
                'external_refund_id'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],'bank'=>$evidence['bank'],'settled_at'=>$evidence['settled_at'],
                'method'=>$evidence['method'],'beneficiary'=>$evidence['beneficiary'],'part'=>$s['part'],'redsys_origin'=>$evidence['redsys_origin']??null];
        }
        $receipt=array_intersect_key($evidence,array_flip(['version','environment','status','currency','method','beneficiary','amount',
            'allocations','evidence_id','source_evidence_sha256','external_refund_id','reference','bank','settled_at','redsys_origin']));
        $data=['version'=>3,'receipt'=>$receipt,'returns'=>$records];
        self::verifyMixedRecords($db,$payment,$data);
        (new SifAuditEventRepository())->append($db,['request_id'=>$payment,'correlation_id'=>$payment,
            'action'=>self::ACTION,'result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$payment,
            'source_environment'=>TransitionalBusinessRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'SYSTEM',
            'after_hash'=>self::hash($data),'changeset'=>$data]);
        self::need(self::hash(self::readAll($db,$payment))===self::hash($records));
        return $records;
    }

    /** Validate the whole payment, not just the specialist subset. Only member
     * portions may have enrollment fund movements. The UC028 journal verifies
     * those movements and the native journal independently. */
    private static function verifyMixedRecords(PDO $db,string $payment,array $data):array
    {
        $e=$data['receipt'];$records=$data['returns'];
        $plan=(new RefundRegistrationSourceResolver())->receiptPlan($e);
        self::need(is_array($records)&&array_is_list($records)&&count($records)>0&&count($records)<=50);
        self::assertTpvOrigin($db,$e);
        $expected=array_map([self::class,'hash'],RefundRegistrationSourceResolver::specialist($e)['allocations']);
        $actual=[];$apps=[];$roots=[];$caseScopes=[];
        foreach($records as $r){
            $part=$r['part'];$kind=RefundRegistrationSourceResolver::kind($part);$app=$r['application'];$root=$part['uuid_factura'];
            self::need(in_array($kind,['FREE','USOC'],true)&&$r['payment']===$payment&&CourseReceiptOwnershipJournal::uuid($r['case'])
                &&is_int($r['cents'])&&$r['cents']>0&&$r['cents']===RefundRegistrationSourceResolver::cents($part['amount'])
                &&$r['evidence_id']===$e['evidence_id']&&$r['digest']===$e['source_evidence_sha256']
                &&$r['method']===$e['method']&&$r['beneficiary']===$e['beneficiary']&&$r['redsys_origin']===($e['redsys_origin']??null));
            foreach(['external_refund_id','reference','bank','settled_at'] as $f)self::need($r[$f]===$e[$f]);
            $target=$root.'|'.($kind==='FREE'?'E:'.$part['uc004_entity_line']:'USOC:'.$part['source_enrollment_id']);
            if(isset($caseScopes[$r['case']]))self::need($caseScopes[$r['case']]===$target);
            $caseScopes[$r['case']]=$target;
            if($app!==null){
                self::need(is_array($app)&&!isset($apps[$app['payment']])
                    &&($app['kind']??null)===($kind==='FREE'?'FREE_LINE':'USOC_ENTITY')
                    &&self::hash(IndependentInvoiceCompensationOwner::prior($db,$app['payment']))===self::hash($app));
                $apps[$app['payment']]=true;
                self::need(self::hash(self::select([$app],[],$part,$e))===self::hash($app));
                $credit=InvoicePaymentLinkService::one($db,'SELECT HOLDER_TYPE,HOLDER_NIF_CIF FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$app['credit']]);
                self::need(is_array($credit)&&$credit['HOLDER_TYPE']===$part['owner_type']
                    &&'NIF:'.strtoupper(trim((string)$credit['HOLDER_NIF_CIF']))===$part['owner_ref']);
            }else{
                $directFree=$kind==='FREE'&&Fac044OriginalTpvReturn::independentPart($part);
                self::need(($kind==='USOC'||$directFree)&&!isset($part['credit_ownership_bindings']));
                self::assertOwnerRight($part,$e['beneficiary']);
                if($directFree){
                    Fac044OriginalTpvReturn::assertEvidence($e);
                    $source=IndependentInvoicePendingRefund::lockedDirect($db,$root,$part['origin_payment_uuids'][0]);
                    self::need($source['DATA_MOVIMENT']<=$e['settled_at']&&DecimalAmount::cents($source['IMPORT'])>=$r['cents']);
                }
                // Direct independent/USOC funds have exactly the original invoice scope.
                $sourceTotal=0;
                foreach($part['origin_payment_uuids'] as $origin){
                    $source=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$origin]);
                    $a=InvoicePaymentLinkService::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$origin]);
                    self::need(is_array($source)&&$source['TIPUS_MOVIMENT']==='CHARGE'&&$source['ESTAT']==='CONFIRMED'&&$source['IDPAG']===null
                        &&count($a)===1&&$a[0]['UUID_FACTURA']===$root&&$a[0]['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'
                        &&DecimalAmount::cents($a[0]['IMPORT_ASSIGNAT'])===DecimalAmount::cents($source['IMPORT'])
                        &&InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$origin])===[]);
                    $sourceTotal+=DecimalAmount::cents($source['IMPORT']);
                }
                self::need($sourceTotal>=$r['cents']);
            }
            $actual[]=self::hash($part);$roots[$root]=true;
        }
        sort($expected,SORT_STRING);sort($actual,SORT_STRING);self::need($expected===$actual);
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        $rows=InvoicePaymentLinkService::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA FOR UPDATE',[$payment]);
        $actual=array_map(static fn($r)=>['uuid_factura'=>$r['UUID_FACTURA'],'amount'=>$r['IMPORT_ASSIGNAT'],'allocation_type'=>$r['TIPUS_ASSIGNACIO']],$rows);
        self::need(is_array($p)&&$p['TIPUS_MOVIMENT']==='REFUND'&&$p['ESTAT']==='CONFIRMED'&&$p['IDPAG']===null&&empty($p['DS_ORDER'])
            &&$p['METODE']===$e['method']&&$p['PROVIDER_REF']===$e['external_refund_id']&&$p['REFERENCIA_BANCARIA']===$e['reference']
            &&$p['BANK_NAME']===$e['bank']&&$p['DATA_MOVIMENT']===$e['settled_at']
            &&DecimalAmount::cents($p['IMPORT'])===RefundRegistrationSourceResolver::cents($e['amount'])
            &&$actual===$plan['allocations']&&RefundRegistrationReceiptClaim::imported($db,'DEVELOPMENT',$e['source_evidence_sha256'])===$e['evidence_id']);
        foreach(array_keys($roots) as $root)self::need(InvoicePaymentLinkService::rows($db,
            'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND UUID_FACTURA=? FOR UPDATE',[$payment,$root])===[]);
        foreach ([['PROVIDER_REF|'.$e['external_refund_id']],['BANK_REFERENCE|'.$e['reference'],'BANK_REF|'.$e['reference']]] as $keys) {
            $claims=InvoicePaymentLinkService::rows($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN ('.implode(',',array_fill(0,count($keys),'?')).') FOR UPDATE',$keys);
            self::need($claims!==[]);
            foreach($claims as $claim)self::need($claim['UUID_PAYMENT']===$payment);
        }
        return $records;
    }

    public static function forInvoice(PDO $db,string $payment,string $root):array
    {
        return array_values(array_filter(self::readAll($db,$payment),static fn($r)=>
            ($r['part']['uuid_factura']??$r['application']['invoice']??null)===$root));
    }

    /** Single-case consumers (USOC) must never accidentally consume a batch. */
    public static function read(PDO $db,string $payment):?array
    {
        $records=self::readAll($db,$payment);
        if($records===[])return null;
        self::need(count($records)===1);
        return $records[0];
    }

    public static function readAll(PDO $db,string $payment):array
    {
        $rows=InvoicePaymentLinkService::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? AND RESULT='SUCCEEDED' FOR UPDATE",
            [self::RESOURCE,$payment,self::ACTION]);
        if($rows===[])return [];
        self::need(count($rows)===1);
        $data=json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $v=$data['version']??null;
        if($v===3){
            self::need(hash_equals((string)$rows[0]['AFTER_HASH'],self::hash($data)));
            return self::verifyMixedRecords($db,$payment,$data);
        }
        $records=$v===1?[$data['return']??null]:($data['returns']??null);
        self::need(in_array($v,[1,2],true)&&is_array($records)&&array_is_list($records)&&count($records)>=1&&count($records)<=50
            &&hash_equals((string)$rows[0]['AFTER_HASH'],self::hash($v===1?$records[0]:$records)));
        $first=$records[0];$method=$v===1?'TRANSFERENCIA':($first['method']??null);
        $parts=[];$totals=[];$seen=[];$cases=[];$total=0;
        foreach($records as $r){
            self::need(is_array($r)&&($r['payment']??null)===$payment&&is_array($r['application']??null)
                &&is_int($r['cents']??null)&&$r['cents']>0&&is_string($r['case']??null)&&is_string($r['evidence_id']??null)&&is_string($r['digest']??null));
            foreach(['evidence_id','digest','external_refund_id','reference','bank','settled_at'] as $field)
                self::need(is_string($r[$field]??null)&&$r[$field]===$first[$field]);
            $app=IndependentInvoiceCompensationOwner::prior($db,$r['application']['payment']);
            self::need(self::hash($app)===self::hash($r['application'])&&$r['cents']<=$app['cents']);
            self::need(!isset($seen[$app['payment']])&&!isset($cases[$r['case']]));
            $seen[$app['payment']]=true;$cases[$r['case']]=true;
            if($v===2){
                self::need($r['method']===$method&&$r['beneficiary']===$first['beneficiary']&&$r['redsys_origin']===$first['redsys_origin']
                    &&RefundRegistrationSourceResolver::cents($r['part']['amount']??null)===$r['cents']);
                $parts[]=$r['part'];
            }
            $totals[$app['invoice']]=($totals[$app['invoice']]??0)+$r['cents'];$total+=$r['cents'];
        }
        if($v===2){
            $e=['method'=>$method,'environment'=>'development','beneficiary'=>$first['beneficiary'],'allocations'=>$parts,
                'amount'=>RefundRegistrationSourceResolver::amount($total),'settled_at'=>$first['settled_at'],'external_refund_id'=>$first['external_refund_id']];
            if($first['redsys_origin']!==null)$e['redsys_origin']=$first['redsys_origin'];
            self::assertTpvOrigin($db,$e);
            foreach($records as $r){
                self::select([$r['application']],[],$r['part'],$e);
                $credit=InvoicePaymentLinkService::one($db,'SELECT HOLDER_TYPE,HOLDER_NIF_CIF FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$r['application']['credit']]);
                self::need(is_array($credit)&&$credit['HOLDER_TYPE']===$r['part']['owner_type']
                    &&'NIF:'.strtoupper(trim((string)$credit['HOLDER_NIF_CIF']))===$r['part']['owner_ref']);
            }
        }
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        $a=InvoicePaymentLinkService::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);$actual=[];
        foreach($a as $row){
            self::need($row['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'&&!isset($actual[$row['UUID_FACTURA']]));
            $actual[$row['UUID_FACTURA']]=DecimalAmount::cents($row['IMPORT_ASSIGNAT']);
        }
        ksort($actual);ksort($totals);
        self::need(is_array($p)&&$p['TIPUS_MOVIMENT']==='REFUND'&&$p['METODE']===$method
            &&$p['ESTAT']==='CONFIRMED'&&$p['IDPAG']===null&&empty($p['DS_ORDER'])&&$actual===$totals
            &&$p['PROVIDER_REF']===$first['external_refund_id']&&$p['REFERENCIA_BANCARIA']===$first['reference']
            &&$p['BANK_NAME']===$first['bank']&&$p['DATA_MOVIMENT']===$first['settled_at']
            &&DecimalAmount::cents($p['IMPORT'])===$total
            &&InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$payment])===[]
            &&RefundRegistrationReceiptClaim::imported($db,'DEVELOPMENT',$first['digest'])===$first['evidence_id']);
        foreach ([['PROVIDER_REF|'.$first['external_refund_id']],
            ['BANK_REFERENCE|'.$first['reference'],'BANK_REF|'.$first['reference']]] as $keys) {
            $claims=InvoicePaymentLinkService::rows($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN ('.implode(',',array_fill(0,count($keys),'?')).') FOR UPDATE',$keys);
            self::need($claims!==[]);
            foreach($claims as $claim)self::need($claim['UUID_PAYMENT']===$payment);
        }
        return $records;
    }
}
