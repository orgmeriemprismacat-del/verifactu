<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;

/** Recover terminal signed refusals or private UC112 external bank attestations. Expiry/absence alone is never a release.
 * Separate immutable retirement evidence, rechecked before later payments. */
final class InvoicePaymentLinkRecovery
{
    public static function retire(PDO $db,string $invoice,int $version,string $actor):array
    {
        return self::retireInternal($db,$invoice,$version,$actor,null,true);
    }

    /** Same private, freshly authenticated UC112 operator as other external retirements. */
    public static function retireExternally(PDO $db,string $invoice,int $version,array $actor,array $proof,bool $apply):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        return self::retireInternal($db,$invoice,$version,$actor['actor_id'],$proof,$apply);
    }

    private static function retireInternal(PDO $db,string $invoice,int $version,string $actor,?array $external,bool $apply):array
    {
        if(($external===null&&!InvoicePaymentLinkRuntime::enabled())||getenv('SIF_ENV')!=='development'||$db->inTransaction())throw SifException::unavailable('Recovery unavailable');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if($external!==null){
            $q=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
                AND TABLE_NAME IN ('redsys_payment_intent','invoice_payment_link','invoice_payment_link_event','invoice_payment_link_retirement')");
            if(!$q||(int)$q->fetchColumn()!==4)throw SifException::conflict('Invoice recovery requires transactional custody tables');
        }
        $initial=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM invoice_payment_link WHERE UUID_FACTURA=? AND VERSION_NO=? AND STATE=\'PENDING\'',[$invoice,$version]);
        $order=$initial['DS_ORDER']??null;
        if(!is_string($order)||!preg_match('/^[0-9]{12}$/D',$order))throw SifException::conflict('No matching pending authorization');
        $orderLock=RedsysOrderCriticalSection::acquire($db,$order);
        try{
            if(!$db->beginTransaction())throw SifException::unavailable('Recovery transaction unavailable');
            try{
                if(!InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]))throw SifException::conflict('Invoice not found');
                $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order,true);
                if(!$link||!$intent||$link['STATE']!=='PENDING'||$link['DS_ORDER']!==$order||(int)$link['VERSION_NO']!==$version
                    ||$intent['SOURCE_TYPE']!==InvoicePaymentLinkService::SOURCE||$intent['SOURCE_ID']!==$invoice||$intent['STATUS']!=='PENDING')
                    throw SifException::conflict('Pending invoice authorization changed');
                $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                if(($snapshot['public_id']??null)!==$link['PUBLIC_ID']||($snapshot['link_version']??null)!==$version
                    ||$intent['EXPECTED_AMOUNT']!==InvoicePaymentLinkService::expectedAmount($snapshot)
                    ||(new PayloadIdempotencyValidator())->calculateHash($snapshot['invoice_collection']??[])!==(new PayloadIdempotencyValidator())->calculateHash(json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR)))
                    throw SifException::conflict('Invoice order custody differs');
                if($external!==null){
                    self::assertExternalProof($external,$intent);
                    self::assertNoBankOutcome($db,$intent);
                    $proof=['bank_hash'=>$external['evidence_sha256']];
                }else $proof=(new SignedDeniedCourseIntentProof())->verifyInvoice($db,$intent);
                if(!$apply)return ['eligible'=>true,'retired'=>false];
                if($external!==null){
                    InvoicePaymentLinkService::execute($db,'INSERT INTO invoice_payment_link_retirement (UUID_INTENT,UUID_FACTURA,DS_ORDER,VERSION_NO,SNAPSHOT_SHA256,BANK_EVIDENCE_SHA256,ACTOR_ID,BANK_REFERENCE,BANK_VERIFIED_AT) VALUES (?,?,?,?,?,?,?,?,?)',
                        [$intent['UUID_INTENT'],$invoice,$order,$version,hash('sha256',$intent['SNAPSHOT_JSON']),$proof['bank_hash'],$actor,trim($external['bank_reference']),$external['verified_at']],1);
                }else
                InvoicePaymentLinkService::execute($db,'INSERT INTO invoice_payment_link_retirement (UUID_INTENT,UUID_FACTURA,DS_ORDER,VERSION_NO,SNAPSHOT_SHA256,BANK_EVIDENCE_SHA256,ACTOR_ID) VALUES (?,?,?,?,?,?,?)',
                    [$intent['UUID_INTENT'],$invoice,$order,$version,hash('sha256',$intent['SNAPSHOT_JSON']),$proof['bank_hash'],$actor],1);
                InvoicePaymentLinkService::execute($db,"UPDATE redsys_payment_intent SET STATUS='CANCELLED' WHERE UUID_INTENT=? AND STATUS='PENDING'",[$intent['UUID_INTENT']],1);
                // Old token invalidated, old original links never reactivated.
                InvoicePaymentLinkService::execute($db,"UPDATE invoice_payment_link SET STATE='REVOKED',DS_ORDER=NULL,VERSION_NO=VERSION_NO+1,ACTOR_ID=? WHERE UUID_FACTURA=? AND VERSION_NO=? AND STATE='PENDING'",[$actor,$invoice,$version],1);
                InvoicePaymentLinkService::event($db,$invoice,$version+1,$external===null?'BANK_DENIAL':'BANK_EXTERNAL',$actor);
                if(!$db->commit())throw SifException::unavailable('Invoice recovery commit uncertain');
                return ['uuid_factura'=>$invoice,'state'=>'REVOKED','version'=>$version+1,'url'=>null,'eligible'=>false,'recovered'=>true,'retired'=>true];
            }finally{if($db->inTransaction())$db->rollBack();}
        }finally{RedsysOrderCriticalSection::release($db,$orderLock);}
    }

    /** Reopen the already reserved order, never create a second DS_ORDER.
     * A signed envelope (including error/review) closes this browser path.
     * There is no release for an expired order without verified bank proof. */
    public static function resume(PDO $db,string $invoice,array $identity,bool $start,?string $giftAmount=null,?string $invoiceAmount=null):array
    {
        $row=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM invoice_payment_link WHERE UUID_FACTURA=? AND STATE=\'PENDING\'',[$invoice]);
        $order=$row['DS_ORDER']??null;
        if(!is_string($order)||!preg_match('/^[0-9]{12}$/D',$order))throw SifException::conflict('No pending bank order');
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try{
            if(!$db->beginTransaction())throw SifException::unavailable('Recovery unavailable');
            try{
                $f=InvoicePaymentLinkService::one($db,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order,true);
                if(!$f||!$link||!$intent||$link['STATE']!=='PENDING'||$link['DS_ORDER']!==$order||$link['PUBLIC_ID']!==$identity['public_id']
                    ||(int)$link['VERSION_NO']!==$identity['version']||$intent['SOURCE_TYPE']!==InvoicePaymentLinkService::SOURCE
                    ||$intent['SOURCE_ID']!==$invoice||$intent['STATUS']!=='PENDING'||$intent['IDPAG']!==null||$intent['CURRENCY']!=='EUR'
                    ||!self::beforeDeadline($link['EXPIRES_AT'])||!self::beforeDeadline($intent['EXPIRES_AT']))
                    throw SifException::conflict('Pending bank authorization cannot be resumed');
                $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $frozen=json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);
                if(($snapshot['public_id']??null)!==$link['PUBLIC_ID']||($snapshot['link_version']??null)!==$identity['version']
                    ||(new PayloadIdempotencyValidator())->calculateHash($snapshot['invoice_collection']??[])!==(new PayloadIdempotencyValidator())->calculateHash($frozen)
                    ||$intent['EXPECTED_AMOUNT']!==InvoicePaymentLinkService::expectedAmount($snapshot)
                    ||$intent['TERMINAL']!==InvoicePaymentLinkRuntime::merchant()['terminal'])throw SifException::conflict('Pending invoice order changed');
                if($giftAmount!==null&&(($frozen['kind']??null)!==GiftInvoiceLinkScope::KIND
                    ||InvoicePaymentLinkService::money(GiftInvoiceLinkScope::requestedCents($frozen,$giftAmount))!==$intent['EXPECTED_AMOUNT']))
                    throw SifException::conflict('Original reserved payment amount differs');
                if($invoiceAmount!==null&&(!InvoiceCollectionInstallmentPolicy::supported($frozen)
                    ||InvoicePaymentLinkService::money(InvoiceCollectionInstallmentPolicy::requestedCents($frozen,$invoiceAmount))!==$intent['EXPECTED_AMOUNT']))
                    throw SifException::conflict('Original reserved invoice amount differs');
                $document=InvoicePaymentLinkService::documentForScope($db,$frozen);
                if($document!==$invoice){
                    $f=InvoicePaymentLinkService::one($db,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$document]);
                    if(!$f)throw SifException::conflict('Replacement invoice unavailable');
                }
                foreach([
                    ['SELECT ID FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$order]],
                    ['SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$order]],
                    ['SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=? FOR UPDATE',[$order]],
                    ['SELECT UUID_INTENT FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]],
                    ['SELECT RECEIPT_KEY FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? FOR UPDATE',['DS_ORDER|'.$order]],
                ] as [$sql,$args])if(InvoicePaymentLinkService::rows($db,$sql,$args))throw SifException::conflict('Bank outcome requires reconciliation');
                $numbers=InvoicePaymentLinkService::payableNumbers($db,$frozen,$f['NUM_VISIBLE']);
                $result=['invoice_number'=>implode(', ',$numbers),'invoice_numbers'=>$numbers,'amount'=>$intent['EXPECTED_AMOUNT'],'resumed'=>true];
                if($start)$result+=['ds_order'=>$order,'terminal'=>$intent['TERMINAL']];
                if(!$db->commit())throw SifException::unavailable('Pending recovery read uncertain');
                return $result;
            }finally{if($db->inTransaction())$db->rollBack();}
        }finally{RedsysOrderCriticalSection::release($db,$lock);}
    }

    public static function beforeDeadline(mixed $value,?int $now=null):bool
    {
        if(!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$value))return false;
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone('UTC'));
        return $date!==false&&$date->format('Y-m-d H:i:s')===$value&&$date->getTimestamp()>($now??time());
    }

    public static function assertExternalProof(array $proof,array $intent,?int $now=null,string $source=InvoicePaymentLinkService::SOURCE):void
    {
        $now??=time();
        $reference=$proof['bank_reference']??null;
        $date=$proof['verified_at']??null;
        if(!in_array($source,[InvoicePaymentLinkService::SOURCE,'REGAL',ManualIndependentTpvService::ISSUE,ManualIndependentTpvService::COLLECT],true)||($intent['SOURCE_TYPE']??null)!==$source||!array_key_exists('IDPAG',$intent)||$intent['IDPAG']!==null||($intent['CURRENCY']??null)!=='EUR'
            ||!is_string($intent['DS_ORDER']??null)||!preg_match($source==='REGAL'?'/^[0-9]{4}[A-Za-z0-9]{0,8}$/D':'/^[0-9]{12}$/D',$intent['DS_ORDER'])
            ||($proof['ds_order']??null)!==($intent['DS_ORDER']??null)
            ||($proof['bank_verified_unpaid']??null)!==true||($proof['bank_final_closed']??null)!==true
            ||!is_string($reference)||trim($reference)===''||strlen($reference)>180
            ||preg_match('/[\x00-\x1f\x7f]/',$reference)||str_starts_with(trim($reference),SignedDeniedCourseIntentProof::REFERENCE_PREFIX)
            ||!is_string($proof['evidence_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$proof['evidence_sha256'])
            ||!is_string($date)||!is_string($intent['EXPIRES_AT']??null))
            throw SifException::validation('Final unpaid bank verification and evidence are required');
        $utc=new \DateTimeZone('UTC');
        $verified=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,$utc);
        $expiry=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$intent['EXPIRES_AT'],$utc);
        if(!$verified||!$expiry||$verified->format('Y-m-d H:i:s')!==$date||$expiry->format('Y-m-d H:i:s')!==$intent['EXPIRES_AT']
            ||$verified->getTimestamp()>$now||$expiry>$verified)
            throw SifException::conflict('Bank verification must follow order expiry');
    }

    public static function assertNoBankOutcome(PDO $db,array $intent):void
    {
        if(!$db->inTransaction())throw SifException::conflict('Bank outcome proof requires transaction');
        $order=$intent['DS_ORDER'];
        foreach([
            ['SELECT ID FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$order]],
            ['SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$order]],
            ['SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=? FOR UPDATE',[$order]],
            ['SELECT UUID_INTENT FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]],
            ['SELECT RECEIPT_KEY FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? FOR UPDATE',['DS_ORDER|'.$order]],
            ['SELECT DS_ORDER FROM course_payment_fiscal_link WHERE DS_ORDER=? FOR UPDATE',[$order]],
        ] as [$sql,$args])if(InvoicePaymentLinkService::rows($db,$sql,$args))throw SifException::conflict('Bank outcome contradicts external retirement');
    }

    /** Caller holds the invoice/FLOW lock and the intent row. No trust in
     * CANCELLED alone; reject late or contradictory signed evidence. */
    public static function assertRetired(PDO $db,array $intent):void
    {
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link_retirement WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]);
        if(!$p||$intent['STATUS']!=='CANCELLED'||$p['UUID_FACTURA']!==$intent['SOURCE_ID']||$p['DS_ORDER']!==$intent['DS_ORDER']
            ||!hash_equals($p['SNAPSHOT_SHA256'],hash('sha256',$intent['SNAPSHOT_JSON'])))throw SifException::conflict('Invoice retirement not proven');
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($snapshot['link_version']??null)!==(int)$p['VERSION_NO'])throw SifException::conflict('Retirement version differs');
        if(($p['BANK_REFERENCE']??null)!==null||($p['BANK_VERIFIED_AT']??null)!==null){
            self::assertExternalProof(['ds_order'=>$p['DS_ORDER'],'bank_verified_unpaid'=>true,'bank_final_closed'=>true,
                'bank_reference'=>$p['BANK_REFERENCE'],'verified_at'=>$p['BANK_VERIFIED_AT'],'evidence_sha256'=>$p['BANK_EVIDENCE_SHA256']],$intent);
            self::assertNoBankOutcome($db,$intent);
            return;
        }
        $bank=(new SignedDeniedCourseIntentProof())->verifyInvoice($db,$intent);
        if(!hash_equals($p['BANK_EVIDENCE_SHA256'],$bank['bank_hash']))throw SifException::conflict('Retired bank evidence changed');
    }
}

