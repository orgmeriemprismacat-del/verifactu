<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\PaymentRepository;

/** Single independently verified receipt, without original fiscal command.
 * Authorization is NOT a fiscal draft or a payment. Only canonical issuance
 * may consume it in the same transaction as the F1 and its allocation. */
final class ManualIndependentHistoricalAuthorization
{
    private const TABLE='manual_independent_tpv_authorization';
    public static function present(PDO $db):bool
    {
        return (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".self::TABLE."'")->fetchColumn()===1;
    }
    private static function ready(PDO $db):void
    {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $count=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN ('manual_independent_tpv_authorization','manual_independent_tpv_reconciliation','payment_transaction','payment_allocation','payment_external_receipt_claim','factura')");
        if(!$count||(int)$count->fetchColumn()!==6)throw SifException::unavailable('Historical authorization custody unavailable');
    }
    public static function orderKey(string $order):string
    {
        if(!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order))throw SifException::validation('Invalid historical order');
        return ctype_digit($order)?'N:'.(ltrim($order,'0')?:'0'):'A:'.strtoupper($order);
    }
    public static function aliases(string $order):array
    {
        self::orderKey($order);
        if(!ctype_digit($order))return array_values(array_unique([$order,strtoupper($order),strtolower($order)]));
        $number=ltrim($order,'0')?:'0';$out=[];
        for($i=strlen($number);$i<=12;$i++)$out[]=str_pad($number,$i,'0',STR_PAD_LEFT);
        return $out;
    }
    private static function hash(array $p):string {return (new PayloadIdempotencyValidator())->calculateHash($p);}
    public static function validate(array $p):void
    {
        $keys=['ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at','bank_settled','commercial_confirmed','no_original_document','service_completed','service_date'];
        if(count($p)!==count($keys)||array_diff(array_keys($p),$keys)||($p['no_original_document']??null)!==true
            ||!is_bool($p['service_completed']??null)||!is_string($p['service_date']??null))
            throw SifException::validation('Explicit absence of original fiscal document and service status required');
        ManualIndependentHistoricalTpvService::validate($p,false);
        if(!preg_match('/^(?:0|[1-9][0-9]{0,8})\.\d{2}$/D',$p['amount'])
            ||preg_match('/[<>]/',$p['operation_reference'])||preg_match('//u',$p['operation_reference'])!==1)
            throw SifException::validation('Historical proof requires canonical amount and safe operation reference');
        $d=$p['service_date'];
        if($p['service_completed']){
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$d,new \DateTimeZone('Europe/Madrid'));
            if(!$date||$date->format('Y-m-d')!==$d||$d>(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d'))
                throw SifException::validation('Invalid completed service date');
        }elseif($d!=='')throw SifException::validation('Advance cannot declare completed service date');
    }
    private static function row(PDO $db,string $order):?array
    {
        return InvoicePaymentLinkService::one($db,'SELECT * FROM '.self::TABLE.' WHERE ORDER_KEY=?'.($db->inTransaction()?' FOR UPDATE':''),[self::orderKey($order)]);
    }
    public static function assertNotReserved(PDO $db,string $order):void
    {
        if(self::present($db)&&self::row($db,$order))throw SifException::conflict('Receipt reserved by independent historical authorization');
    }
    private static function entity(PDO $intra,array $p):int
    {
        TransitionalBusinessRuntime::assertDatabase($intra,'intranet');
        $rows=InvoicePaymentLinkService::rows($intra,'SELECT ID,CIF FROM entitats WHERE CIF=? LIMIT 2',[$p['recipient_nif']]);
        if(count($rows)!==1||$rows[0]['CIF']!==$p['recipient_nif']||(int)$rows[0]['ID']<1)throw SifException::conflict('Historical recipient absent or ambiguous');
        return (int)$rows[0]['ID'];
    }
    public static function proof(array $row):array
    {
        $p=json_decode($row['PROOF_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::validate($p);
        if(!hash_equals($row['PROOF_SHA256'],self::hash($p))||$row['DS_ORDER']!==$p['ds_order']
            ||$row['ORDER_KEY']!==self::orderKey($p['ds_order'])||$row['BANK_REFERENCE']!==$p['bank_reference']
            ||$row['COMMERCIAL_EVIDENCE_SHA256']!==$p['commercial_hash'])
            throw SifException::conflict('Historical authorization proof changed');
        return $p;
    }
    /** Authoritative sources: saved intra entity, GESTIO invoice history,
     * SIF fiscal/academic and PSP ownership, plus private reviewed evidence. */
    private static function available(PDO $db,PDO $history,array $p):?array
    {
        ManualExternalTpvReceipt::assertNotReserved($db,$p['ds_order'],$p['bank_reference'],$p['commercial_hash']);
        if($history->query('SELECT DATABASE()')->fetchColumn()!=='gestio_dev')throw SifException::unavailable('Historical GESTIO reader unavailable');
        $aliases=self::aliases($p['ds_order']);$in=implode(',',array_fill(0,count($aliases),'?'));
        $identity=ctype_digit($p['ds_order'])?"DS_ORDER IN ($in)":"UPPER(DS_ORDER)=?";
        $args=ctype_digit($p['ds_order'])?$aliases:[strtoupper($p['ds_order'])];
        if(InvoicePaymentLinkService::rows($history,"SELECT id FROM factures WHERE CAST(num_comanda AS CHAR) IN ($in) LIMIT 1",$aliases))
            throw SifException::conflict('Original historical invoice exists in GESTIO');
        foreach(['redsys_payment_intent','fact_rels','course_payment_fiscal_link','shared_receipt_verified_owner','invoice_payment_link','manual_independent_tpv_reconciliation'] as $table)
            if(InvoicePaymentLinkService::rows($db,"SELECT DS_ORDER FROM $table WHERE $identity FOR UPDATE",$args))
                throw SifException::conflict('Historical order already has a fiscal or commercial owner');
        if(InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER FROM manual_independent_tpv_reconciliation WHERE BANK_REFERENCE=? OR COMMERCIAL_EVIDENCE_SHA256=? FOR UPDATE',[$p['bank_reference'],$p['commercial_hash']]))
            throw SifException::conflict('Historical evidence already reconciled');
        foreach(['redsys_notifications','redsys_signed_callback_evidence'] as $table){
            $rows=InvoicePaymentLinkService::rows($db,"SELECT DS_ORDER FROM $table WHERE $identity FOR UPDATE",$args);
            if(count($rows)>1||($rows&&$rows[0]['DS_ORDER']!==$p['ds_order']))throw SifException::conflict('Historical bank order aliases ambiguous');
        }
        ManualIndependentHistoricalTpvService::assertBankJournal($db,['DS_ORDER'=>$p['ds_order'],'UUID_INTENT'=>null,'AMOUNT'=>$p['amount'],'TERMINAL'=>$p['terminal'],'MERCHANT_CODE'=>$p['merchant_code'],'MOVEMENT_DATE'=>$p['movement_date']],true);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $receipt=ManualIndependentHistoricalTpvService::receiptPayload($p);
        $payment=$repo->findByExternalReceipt($db,$receipt,true);
        // No second charge for a zero-padded or otherwise aliased order.
        $refIdentity=str_replace('DS_ORDER','PROVIDER_REF',$identity);
        foreach(InvoicePaymentLinkService::rows($db,"SELECT UUID_PAYMENT,DS_ORDER FROM payment_transaction WHERE ($identity) OR ($refIdentity) FOR UPDATE",array_merge($args,$args)) as $candidate)
            if(!$payment||$candidate['UUID_PAYMENT']!==$payment['UUID_PAYMENT']||$candidate['DS_ORDER']!==$p['ds_order'])
                throw SifException::conflict('Historical receipt alias already registered');
        $claimIdentity=ctype_digit($p['ds_order'])?"RECEIPT_VALUE IN ($in)":"UPPER(RECEIPT_VALUE)=?";
        foreach(InvoicePaymentLinkService::rows($db,"SELECT UUID_PAYMENT,RECEIPT_VALUE FROM payment_external_receipt_claim WHERE RECEIPT_TYPE IN ('DS_ORDER','PROVIDER_REF') AND ($claimIdentity) FOR UPDATE",$args) as $candidate)
            if(!$payment||$candidate['UUID_PAYMENT']!==$payment['UUID_PAYMENT']||$candidate['RECEIPT_VALUE']!==$p['ds_order'])
                throw SifException::conflict('Historical receipt alias already claimed');
        if($payment){
            if($payment['DS_ORDER']!==$p['ds_order']||$payment['IDPAG']!==null||$payment['ESTAT']!=='CONFIRMED'||$payment['TIPUS_MOVIMENT']!=='CHARGE'
                ||$payment['METODE']!=='REDSYS'||$payment['IMPORT']!==$p['amount']||$payment['DATA_MOVIMENT']!==$p['movement_date'])
                throw SifException::conflict('Historical CHARGE identity differs');
            foreach(['commercial_operation','enrollment_fund_movement','payment_allocation'] as $table)
                if(InvoicePaymentLinkService::rows($db,"SELECT UUID_PAYMENT FROM $table WHERE UUID_PAYMENT=? FOR UPDATE",[$payment['UUID_PAYMENT']]))
                    throw SifException::conflict('Historical CHARGE already allocated');
        }
        return $payment;
    }
    public function authorize(PDO $db,PDO $intra,PDO $history,array $actor,array $p,bool $apply):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        return $this->authorizeOwned($db,$intra,$history,$actor,$p,$apply,false);
    }
    public function authorizeReport(PDO $db,PDO $intra,PDO $history,array $config,array $actor,array $p,bool $apply):array
    {
        ManualExternalTpvWorkspace::authorizeReport($db,$config,$actor);
        $enabled=getenv('SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED')==='1'&&getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED')==='1';
        if($apply&&!$enabled)throw SifException::unavailable('Historical authorization remains disabled');
        return $this->authorizeOwned($db,$intra,$history,$actor,$p,$apply,true)+['execution_available'=>$enabled];
    }
    private function authorizeOwned(PDO $db,PDO $intra,PDO $history,array $actor,array $p,bool $apply,bool $report):array
    {
        if(strlen($actor['actor_id'])>80)throw SifException::forbidden('Historical authorization actor exceeds audit storage');
        self::ready($db);self::validate($p);
        if($db->inTransaction())throw SifException::unavailable('Historical authorization requires its own transaction');
        $normalized=ManualExternalTpvReceipt::acquireAliasLock($db,$p['ds_order']);
        try{$lock=RedsysOrderCriticalSection::acquire($db,$p['ds_order']);
        try{return (new TransactionRunner($db))->run(function(PDO $tx)use($intra,$history,$actor,$p,$apply,$report):array{
            $row=self::row($tx,$p['ds_order']);
            if($row){
                $frozen=self::proof($row);
                // Re-analysis of the identical report may have a later
                // verification clock; never replace the frozen custody proof.
                if($report&&($row['AUTHORIZED_BY']??null)===$actor['actor_id']){
                    $candidate=$p;$candidate['verified_at']=$frozen['verified_at'];
                    if(hash_equals($row['PROOF_SHA256'],self::hash($candidate)))$p=$frozen;
                }
                if(!hash_equals($row['PROOF_SHA256'],self::hash($p)))throw SifException::conflict('Historical authorization already frozen with different evidence');
                if($row['COMMAND_ID']!==null){self::issueProof($tx,$row['COMMAND_ID']);return ['status'=>'CONSUMED'];}
            }
            if(InvoicePaymentLinkService::rows($tx,'SELECT DS_ORDER FROM '.self::TABLE.' WHERE (BANK_REFERENCE=? OR COMMERCIAL_EVIDENCE_SHA256=?) AND ORDER_KEY<>? FOR UPDATE',[$p['bank_reference'],$p['commercial_hash'],self::orderKey($p['ds_order'])]))
                throw SifException::conflict('Historical bank or commercial evidence already authorized');
            $entity=self::entity($intra,$p);$payment=self::available($tx,$history,$p);$uuid=$payment['UUID_PAYMENT']??null;
            if($row){
                if((int)$row['ENTITY_ID']!==$entity||($row['ORIGINAL_PAYMENT']!==null&&$row['ORIGINAL_PAYMENT']!==$uuid))
                    throw SifException::conflict('Historical authorization source changed');
                return ['status'=>'AUTHORIZED','existing_payment'=>$uuid];
            }
            if($apply){
                InvoicePaymentLinkService::execute($tx,'INSERT INTO '.self::TABLE.' (DS_ORDER,ORDER_KEY,BANK_REFERENCE,COMMERCIAL_EVIDENCE_SHA256,ENTITY_ID,PROOF_JSON,PROOF_SHA256,AUTHORIZED_BY,ORIGINAL_PAYMENT) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$p['ds_order'],self::orderKey($p['ds_order']),$p['bank_reference'],$p['commercial_hash'],$entity,json_encode($p,JSON_THROW_ON_ERROR),self::hash($p),$actor['actor_id'],$uuid],1);
            }
            return ['status'=>$apply?'AUTHORIZED':'ELIGIBLE','existing_payment'=>$uuid];
        });}finally{RedsysOrderCriticalSection::release($db,$lock);}}finally{RedsysOrderCriticalSection::release($db,$normalized);}
    }
    public static function plan(PDO $db,PDO $intra,PDO $history,string $order,string $command,?string $invoice=null):array
    {
        self::ready($db);
        if(!$db->inTransaction())throw new \LogicException('Historical authorization transaction required');
        $row=self::row($db,$order);
        if(!$row||$row['DS_ORDER']!==$order)throw SifException::conflict('Historical receipt not authorized in private SIF panel');
        $p=self::proof($row);
        if($row['COMMAND_ID']!==null){
            if($invoice!==null||$row['COMMAND_ID']!==$command)throw SifException::conflict('Historical receipt already invoiced');
            self::issueProof($db,$command);
            return ['row'=>$row,'proof'=>$p,'payment'=>null];
        }
        if((int)$row['ENTITY_ID']!==self::entity($intra,$p))throw SifException::conflict('Historical recipient changed');
        if(ManualIndependentTpvService::hasIssueIntent($db,$command))throw SifException::conflict('Original command already reserved');
        $f=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY=? FOR UPDATE',['INTRANET|INDEPENDENT|'.$command]);
        if(($f['UUID_FACTURA']??null)!==$invoice)throw SifException::conflict('Historical fiscal command already used');
        $payment=self::available($db,$history,$p);
        if($row['ORIGINAL_PAYMENT']!==null&&$row['ORIGINAL_PAYMENT']!==($payment['UUID_PAYMENT']??null))
            throw SifException::conflict('Original historical payment changed');
        return ['row'=>$row,'proof'=>$p,'payment'=>$payment];
    }
    public static function consume(PDO $db,array $row,string $command,string $actor,string $fp,string $invoice,string $payment):void
    {
        if(!$db->inTransaction())throw new \LogicException('Historical authorization transaction required');
        InvoicePaymentLinkService::execute($db,'UPDATE '.self::TABLE.' SET COMMAND_ID=?,ISSUED_BY=?,FISCAL_FINGERPRINT=?,UUID_FACTURA=?,UUID_PAYMENT=?,CONSUMED_AT=CURRENT_TIMESTAMP WHERE DS_ORDER=? AND PROOF_SHA256=? AND COMMAND_ID IS NULL AND UUID_FACTURA IS NULL',
            [$command,$actor,$fp,$invoice,$payment,$row['DS_ORDER'],$row['PROOF_SHA256']],1);
    }
    public static function issueProof(PDO $db,string $command):?array
    {
        if(!self::present($db))return null;
        if(!$db->inTransaction())return (new TransactionRunner($db))->run(fn(PDO $tx)=>['proof'=>self::issueProof($tx,$command)])['proof'];
        $r=InvoicePaymentLinkService::one($db,'SELECT * FROM '.self::TABLE.' WHERE COMMAND_ID=? FOR UPDATE',[$command]);
        if(!$r)return null;
        $p=self::proof($r);
        $f=InvoicePaymentLinkService::one($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$r['UUID_FACTURA']]);
        $a=InvoicePaymentLinkService::one($db,'SELECT * FROM manual_independent_tpv_reconciliation WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]);
        $pay=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$r['UUID_PAYMENT']]);
        $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$r['UUID_PAYMENT']]);
        if(!$f||!$a||!$pay||$r['CONSUMED_AT']===null||$f['IDEMPOTENCY_KEY']!=='INTRANET|INDEPENDENT|'.$command
            ||$f['TIPUS_FACTURA']!=='F1'||(int)$f['EMESA_ABANS_COBRAMENT']!==0||$f['CREATED_BY']!==$r['ISSUED_BY']||$f['BILLING_NIF_CIF']!==$p['recipient_nif']||$f['TOTAL']!==$p['amount']
            ||$a['UUID_FACTURA']!==$r['UUID_FACTURA']||$a['UUID_PAYMENT']!==$r['UUID_PAYMENT']||$a['UUID_INTENT']!==null
            ||!hash_equals($r['PROOF_SHA256'],$a['PROOF_SHA256'])||$a['ACTOR_ID']!==$r['AUTHORIZED_BY']
            ||$a['BANK_REFERENCE']!==$p['bank_reference']||$a['BANK_EVIDENCE_SHA256']!==$p['bank_hash']||$a['COMMERCIAL_EVIDENCE_SHA256']!==$p['commercial_hash']
            ||$a['OPERATION_REFERENCE']!==$p['operation_reference']||$a['AMOUNT']!==$p['amount']||$a['MERCHANT_CODE']!==$p['merchant_code']||$a['TERMINAL']!==$p['terminal']
            ||$a['MOVEMENT_DATE']!==$p['movement_date']||$a['BANK_VERIFIED_AT']!==$p['verified_at']||$pay['DS_ORDER']!==$p['ds_order']||$pay['IMPORT']!==$p['amount']
            ||$pay['IDPAG']!==null||$pay['TIPUS_MOVIMENT']!=='CHARGE'||$pay['METODE']!=='REDSYS'||$pay['ESTAT']!=='CONFIRMED'
            ||$pay['DATA_MOVIMENT']!==$p['movement_date']||count($alloc)!==1||$alloc[0]['UUID_FACTURA']!==$r['UUID_FACTURA']
            ||$alloc[0]['IMPORT_ASSIGNAT']!==$p['amount']||$alloc[0]['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT')
            throw SifException::conflict('Historical fiscal settlement evidence differs');
        ManualIndependentHistoricalTpvService::assertBankJournal($db,$a,true);
        return ['UUID_FACTURA'=>$r['UUID_FACTURA'],'UUID_PAYMENT'=>$r['UUID_PAYMENT'],'ACTOR_ID'=>$r['ISSUED_BY'],
            'OPERATION_REASON'=>$p['operation_reference'],'AMOUNT'=>$p['amount'],'DS_ORDER'=>$p['ds_order'],'NUM_VISIBLE'=>$f['NUM_VISIBLE']];
    }
}
