<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Database\TransactionRunner;

/** Private bank recovery for the two native, non-academic manual TPV owners. */
final class ManualIndependentTpvRetirement
{
    public static function isSource(mixed $source):bool
    { return in_array($source,[ManualIndependentTpvService::ISSUE,ManualIndependentTpvService::COLLECT],true); }

    private static function proof(PDO $db,array $i,?array $external):array
    {
        if(!self::isSource($i['SOURCE_TYPE']??null)||$i['IDPAG']!==null||$i['CURRENCY']!=='EUR'
            ||!preg_match('/^[0-9]{12}$/D',$i['DS_ORDER']))throw SifException::conflict('Invalid independent intent');
        foreach([
            ['SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=? OR PROVIDER_REF=? FOR UPDATE',[$i['DS_ORDER'],$i['DS_ORDER']]],
            ['SELECT RECEIPT_KEY FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) FOR UPDATE',['DS_ORDER|'.$i['DS_ORDER'],'PROVIDER_REF|'.$i['DS_ORDER']]],
        ] as [$sql,$args])if(InvoicePaymentLinkService::rows($db,$sql,$args))throw SifException::conflict('Receipt identity already claimed');
        if($external!==null){
            InvoicePaymentLinkRecovery::assertExternalProof($external,$i,null,$i['SOURCE_TYPE']);
            // No callback, or a sole coherent signed non-approval. Only the
            // bank's final closed/unpaid attestation resolves technical errors.
            // A positive, unsigned, ambiguous or changed signed outcome cannot.
            $notes=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$i['DS_ORDER']]);
            $evidence=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$i['DS_ORDER']]);
            $outcome=null;
            if(!$notes&&!$evidence)InvoicePaymentLinkRecovery::assertNoBankOutcome($db,$i);
            else{
                $n=$notes[0]??[];$e=$evidence[0]??[];
                if(count($notes)!==1||count($evidence)!==1||($n['STATUS']??null)!=='ERROR'||(int)($n['SIGNATURE_VALID']??0)!==1
                    ||$n['DS_ORDER']!==$i['DS_ORDER']||$n['IDPAG']!==null||$n['IMPORT']!==$i['EXPECTED_AMOUNT']||$n['TERMINAL']!==$i['TERMINAL']
                    ||(string)$n['CURRENCY_CODE']!=='978'||!preg_match('/^[0-9]{1,4}$/D',(string)$n['RESPONSE_CODE'])||(int)$n['RESPONSE_CODE']<100
                    ||$e['DS_ORDER']!==$i['DS_ORDER']||$e['STATUS']!=='CAPTURED'||$e['PAYLOAD_HASH']!==$n['PAYLOAD_HASH']
                    ||$e['RESPONSE_CODE']!==$n['RESPONSE_CODE']||$e['IMPORT']!==$n['IMPORT'])
                    throw SifException::conflict('Bank outcome contradicts external retirement');
                self::assertMerchant($i,$n);
                foreach([
                    ['SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=? OR PROVIDER_REF=? FOR UPDATE',[$i['DS_ORDER'],$i['DS_ORDER']]],
                    ['SELECT UUID_INTENT FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$i['UUID_INTENT']]],
                    ['SELECT RECEIPT_KEY FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) FOR UPDATE',['DS_ORDER|'.$i['DS_ORDER'],'PROVIDER_REF|'.$i['DS_ORDER']]],
                    ['SELECT DS_ORDER FROM course_payment_fiscal_link WHERE DS_ORDER=? FOR UPDATE',[$i['DS_ORDER']]],
                ] as [$sql,$args])if(InvoicePaymentLinkService::rows($db,$sql,$args))throw SifException::conflict('Bank outcome already has money or queued settlement');
                $outcome=(new PayloadIdempotencyValidator())->calculateHash([$n['PAYLOAD_HASH'],$n['RESPONSE_CODE'],$n['SIGNATURE_VERSION'],$e['STATUS']]);
            }
            return ['EXTERNAL',$external['evidence_sha256'],trim($external['bank_reference']),$external['verified_at'],$outcome];
        }
        $proof=(new SignedDeniedCourseIntentProof())->verifyIndependent($db,$i);
        $n=InvoicePaymentLinkService::one($db,'SELECT RAW_PAYLOAD_JSON,SIGNATURE_VERSION FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$i['DS_ORDER']]);
        self::assertMerchant($i,$n??[]);
        return ['SIGNED',$proof['bank_hash'],$proof['bank_reference'],null,$proof['bank_hash']];
    }

    private static function assertMerchant(array $i,array $n):void
    {
        $signed=json_decode($n['RAW_PAYLOAD_JSON']??'',true,32,JSON_THROW_ON_ERROR);
        $snapshot=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_string($snapshot['merchant_code']??null)||($signed['merchant_code']??null)!==$snapshot['merchant_code']
            ||(string)($signed['transaction_type']??'')!=='0'||($n['SIGNATURE_VERSION']??null)!=='HMAC_SHA512_V2')
            throw SifException::conflict('Independent denial merchant differs');
    }

    public static function retire(PDO $db,string $order,array $actor,?array $external,bool $apply):bool
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if(getenv('SIF_ENV')!=='development'||$db->inTransaction())throw SifException::unavailable('Independent recovery unavailable');
        $q=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN ('manual_independent_tpv_retirement','redsys_payment_intent')");
        if(!$q||(int)$q->fetchColumn()!==2)throw SifException::unavailable('Independent retirement custody unavailable');
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try{
            $initial=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
            if(!$initial||!self::isSource($initial['SOURCE_TYPE']))throw SifException::conflict('Independent order not found');
            $run=fn()=> (new TransactionRunner($db))->run(function(PDO $tx)use($initial,$order,$actor,$external,$apply):array{
                if($initial['SOURCE_TYPE']===ManualIndependentTpvService::COLLECT){
                    $f=InvoicePaymentLinkService::one($tx,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$initial['SOURCE_ID']]);
                    if(!$f)throw SifException::conflict('Independent invoice missing');
                    (new ManualIndependentPendingPaymentScope())->assertOriginal($tx,$f,$initial['SOURCE_ID']);
                }elseif(InvoicePaymentLinkService::one($tx,'SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY=? FOR UPDATE',['INTRANET|INDEPENDENT|'.$initial['SOURCE_ID']]))
                    throw SifException::conflict('Independent invoice already issued');
                $i=(new RedsysPaymentIntentRepository())->findByDsOrder($tx,$order,true);
                if(!$i||$i['UUID_INTENT']!==$initial['UUID_INTENT']||$i['SOURCE_TYPE']!==$initial['SOURCE_TYPE']||$i['SOURCE_ID']!==$initial['SOURCE_ID']||!in_array($i['STATUS'],['PENDING','REVIEW'],true))
                    throw SifException::conflict('Independent intent changed');
                $p=self::proof($tx,$i,$external);
                if($apply){
                    InvoicePaymentLinkService::execute($tx,'INSERT INTO manual_independent_tpv_retirement (UUID_INTENT,DS_ORDER,SOURCE_TYPE,SOURCE_ID,SNAPSHOT_SHA256,PROOF_TYPE,BANK_EVIDENCE_SHA256,BANK_REFERENCE,BANK_VERIFIED_AT,OUTCOME_SHA256,ACTOR_ID) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                        [$i['UUID_INTENT'],$order,$i['SOURCE_TYPE'],$i['SOURCE_ID'],hash('sha256',$i['SNAPSHOT_JSON']),...$p,$actor['actor_id']],1);
                    InvoicePaymentLinkService::execute($tx,"UPDATE redsys_payment_intent SET STATUS='CANCELLED' WHERE UUID_INTENT=? AND STATUS IN ('PENDING','REVIEW')",[$i['UUID_INTENT']],1);
                }
                return ['ok'=>true];
            });
            $result=$initial['SOURCE_TYPE']===ManualIndependentTpvService::ISSUE
                ?ManualIndependentTpvService::withCommand($db,$initial['SOURCE_ID'],$run):$run();
            return $result['ok']===true;
        }finally{RedsysOrderCriticalSection::release($db,$lock);}
    }

    public static function assertRetired(PDO $db,array $i):void
    {
        if(!$db->inTransaction()||$i['STATUS']!=='CANCELLED')throw SifException::conflict('Independent retirement requires locked cancelled intent');
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM manual_independent_tpv_retirement WHERE UUID_INTENT=? FOR UPDATE',[$i['UUID_INTENT']]);
        if(!$p||$p['DS_ORDER']!==$i['DS_ORDER']||$p['SOURCE_TYPE']!==$i['SOURCE_TYPE']||$p['SOURCE_ID']!==$i['SOURCE_ID']
            ||!hash_equals($p['SNAPSHOT_SHA256'],hash('sha256',$i['SNAPSHOT_JSON'])))throw SifException::conflict('Independent retirement custody differs');
        $external=$p['PROOF_TYPE']==='EXTERNAL'?['ds_order'=>$p['DS_ORDER'],'bank_verified_unpaid'=>true,'bank_final_closed'=>true,
            'bank_reference'=>$p['BANK_REFERENCE'],'evidence_sha256'=>$p['BANK_EVIDENCE_SHA256'],'verified_at'=>$p['BANK_VERIFIED_AT']]:null;
        if(self::proof($db,$i,$external)!==[$p['PROOF_TYPE'],$p['BANK_EVIDENCE_SHA256'],$p['BANK_REFERENCE'],$p['BANK_VERIFIED_AT'],$p['OUTCOME_SHA256']])
            throw SifException::conflict('Independent retirement proof changed');
    }
}
