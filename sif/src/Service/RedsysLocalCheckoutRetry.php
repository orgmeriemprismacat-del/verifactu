<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Domain\UuidGenerator;

/** A local attempt is superseded, never certified unpaid. No bank calls, no
 * deletion, no credit, no verified retirement ledger. The owner transaction
 * must retain its commercial/enrollment lock until the replacement commits. */
final class RedsysLocalCheckoutRetry
{
    public const STATE='SUPERSEDED';
    public static function enabled():bool{return in_array(getenv('SIF_ENV'),['development','dev','production'],true);}
    public static function expired(array $row,?int $now=null):bool
    {
        $raw=$row['EXPIRES_AT']??null;
        $expires=ExpiredRedsysRecoveryProof::utc($raw);
        // The old no-TTL contract now has a bounded local retry window. This
        // is not a statement of bank expiry or bank nonpayment.
        if(array_key_exists('EXPIRES_AT',$row)&&$raw===null){
            $created=ExpiredRedsysRecoveryProof::utc($row['CREATED_AT']??null);
            $expires=$created?->modify('+30 minutes');
        }
        return ($row['STATUS']??null)==='PENDING' && $expires!==null && $expires->getTimestamp()<=($now??time());
    }
    /** A new confirmed checkout is distinct from a replay; no bank expiry is inferred. */
    public static function replaceable(array $row,bool $freshCheckout=false):bool
    {
        return self::expired($row)||($freshCheckout&&($row['STATUS']??null)==='PENDING');
    }
    public static function deadline(mixed $raw):?string
    {if(!self::enabled())return $raw===null?null:trim((string)$raw);return $raw===null||$raw===''?gmdate('Y-m-d H:i:s',time()+1800):(string)$raw;}
    public static function scope(\PDO $db,string $kind,int $id,?int $idpag=null,?string $operation=null,bool $freshCheckout=false):array
    {
        if(!self::enabled())return [];
        if(!$db->inTransaction()||$id<=0)throw SifException::conflict('Local checkout retry requires owner transaction');
        $where=match($kind){
            'CURS','USOC_ALUMNE'=>"SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? AND IDPAG=?",
            'PACK','GRUP'=>'SOURCE_TYPE=? AND IDPAG=?',
            'REGAL'=>"SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND IDPAG IS NULL",
            default=>throw SifException::conflict('Unsupported local retry source')};
        $params=match($kind){'CURS','USOC_ALUMNE'=>[(string)$id,$idpag],'PACK','GRUP'=>[$kind,$id],default=>[(string)$id]};
        $rows=self::rows($db,"SELECT * FROM redsys_payment_intent WHERE $where AND STATUS IN ('PENDING','SUPERSEDED') ORDER BY DS_ORDER FOR UPDATE",$params);
        $retired=[];
        foreach($rows as $row){
            if(($row['STATUS']??null)===self::STATE){self::assertNoLocalReceipt($db,$row);continue;}
            if(!self::replaceable($row,$freshCheckout)&&self::signedRefusalCode($db,$row,true)===null)continue;
            $snapshot=self::snapshot($row);
            $owner=$snapshot['operation']['uuid']??null;
            if(!is_string($owner)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$owner))throw SifException::conflict('Expired checkout has no commercial owner');
            if($operation!==null && $owner!==$operation)throw SifException::conflict('Expired checkout belongs to another operation');
            self::supersede($db,$row,$owner);$retired[]=$row;
        }
        return $retired;
    }
    public static function supersedeDirectStudent(\PDO $db,int $id,int $idpag,bool $freshCheckout=false):array
    {
        if(!self::enabled())return [];
        if(!$db->inTransaction())throw SifException::conflict('Direct student retry requires owner transaction');
        $retired=[];
        foreach(self::rows($db,"SELECT * FROM redsys_payment_intent WHERE SOURCE_TYPE='USOC_ALUMNE' AND SOURCE_ID=? AND IDPAG=? AND STATUS IN ('PENDING','SUPERSEDED') ORDER BY DS_ORDER FOR UPDATE",[(string)$id,$idpag]) as $row){
            if(($row['STATUS']??null)===self::STATE){self::assertNoLocalReceipt($db,$row);continue;}
            if(!self::replaceable($row,$freshCheckout)&&self::signedRefusalCode($db,$row,true)===null)continue;
            $snapshot=self::snapshot($row);
            if(($snapshot['payment']['uc004_student_collection']??null)!=='V7'||isset($snapshot['operation']))throw SifException::conflict('Direct student retry scope differs');
            self::assertNoLocalReceipt($db,$row);
            self::write($db,"UPDATE redsys_payment_intent SET STATUS='SUPERSEDED' WHERE UUID_INTENT=? AND STATUS='PENDING'",[$row['UUID_INTENT']]);$retired[]=$row;
        }
        return $retired;
    }
    private static function supersede(\PDO $db,array $row,string $owner):void
    {
        self::assertNoLocalReceipt($db,$row);
        $ops=self::rows($db,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$owner]);
        if(count($ops)!==1)throw SifException::conflict('Expired checkout commercial owner missing');
        $op=$ops[0];$uuid=$row['UUID_INTENT'];
        $types=match($row['SOURCE_TYPE']){'CURS'=>['CURS_PAYMENT','CURS'],'USOC_ALUMNE'=>['USOC_ALUMNE'],'PACK'=>['PACK_PAYMENT'],'GRUP'=>['GRUP_INVOICE'],'REGAL'=>['REGAL'],default=>[]};
        if(!in_array($op['SOURCE_TYPE']??null,$types,true))throw SifException::conflict('Expired checkout owner type mismatch');
        $shared=in_array($row['SOURCE_TYPE'],['PACK','GRUP'],true)||($row['SOURCE_TYPE']==='CURS'&&str_starts_with((string)($op['IDEMPOTENCY_KEY']??''),'UC020|ALUMNE_PRISMA|INSCRIPCIO:'));
        $snapshot=self::snapshot($row);$scoped=($snapshot['recipient_scoped_protocol']??null)==='UC088_V1';
        if(!$shared&&(($op['UUID_INTENT']??null)!==$uuid||($op['STATUS']??null)!=='INTENT_CREATED'||!empty($op['UUID_FACTURA'])||!empty($op['UUID_PAYMENT'])))throw SifException::conflict('Expired individual checkout owner is no longer pending');
        if($scoped){
            $frozen=(new RecipientScopedReceiptEvidence())->frozen($db,$row['DS_ORDER'],true);
            if(($frozen['request']['STATUS']??null)!=='PENDING'||($frozen['scope']['uuid_operation']??null)!==$owner||($frozen['intent']??null)!==$row)throw SifException::conflict('Expired recipient checkout has no matching frozen request');
        }
        if(($op['UUID_INTENT']??null)===$uuid){
            if(($op['STATUS']??null)==='INTENT_CREATED'&&empty($op['UUID_FACTURA'])&&empty($op['UUID_PAYMENT'])){
                self::write($db,"UPDATE commercial_operation SET UUID_INTENT=NULL, STATUS='READY_FOR_PAYMENT' WHERE UUID_OPERATION=? AND UUID_INTENT=? AND STATUS='INTENT_CREATED' AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL",[$owner,$uuid]);
            }elseif($shared){
                // Shared owner may have prior settled receipts; only unlink the expired attempt.
                self::write($db,'UPDATE commercial_operation SET UUID_INTENT=NULL WHERE UUID_OPERATION=? AND UUID_INTENT=?',[$owner,$uuid]);
            }else throw SifException::conflict('Expired checkout owner cannot reopen');
        }
        self::write($db,"UPDATE redsys_payment_intent SET STATUS='SUPERSEDED' WHERE UUID_INTENT=? AND STATUS='PENDING'",[$uuid]);
    }
    public static function assertNoLocalReceipt(\PDO $db,array $row,bool $lock=true):void
    {
        // Existing five local custody sources; not a query to the bank.
        if(self::signedRefusalCode($db,$row,$lock)!==null)return;
        (new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()))->assertLocalRetryEvidenceEmpty($db,$row,$lock);
    }
    /** A signed refusal already in SIF is not a bank query. Never allow a
     * contradictory envelope, queue, receipt claim or charge. */
    public static function signedRefusalCode(\PDO $db,array $row,bool $lock=true):?string
    {
        $order=$row['DS_ORDER'];$suffix=$lock?' FOR UPDATE':'';
        $notices=self::rows($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 2'.$suffix,[$order,$order]);
        $e=self::rows($db,'SELECT * FROM redsys_signed_callback_evidence WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 2'.$suffix,[$order,$order]);
        if(count($e)!==1)return null;
        if(count($notices)===1){
            $n=$notices[0];$code=(string)($n['RESPONSE_CODE']??'');$hash=$n['PAYLOAD_HASH']??null;
            if(($n['STATUS']??null)!=='ERROR'||(int)($n['SIGNATURE_VALID']??0)!==1
                ||!CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry($code)||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
                ||(string)($n['IDPAG']??'')!==(string)($row['IDPAG']??'')||(string)($n['CURRENCY_CODE']??'')!=='978'
                ||!RedsysTerminalIdentity::matches($n['TERMINAL']??null,$row['TERMINAL']??null)
                ||CourseLegacyNoticePolicy::cents($n['IMPORT']??null)!==CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT']))return null;
            if(($e[0]['STATUS']??null)!=='CAPTURED'||($e[0]['PAYLOAD_HASH']??null)!==$hash
                ||(string)($e[0]['RESPONSE_CODE']??'')!==$code||CourseLegacyNoticePolicy::cents($e[0]['IMPORT']??null)!==CourseLegacyNoticePolicy::cents($row['EXPECTED_AMOUNT']))return null;
        }elseif($notices===[]&&($e[0]['STATUS']??null)==='REVIEW_REQUIRED'){
            $hash=$e[0]['PAYLOAD_HASH']??null;
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return null;
            $inc=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,TIPUS_INCIDENCIA,DETAILS FROM errors_verifactu WHERE IDEMPOTENCY_KEY=? LIMIT 2'.$suffix,
                ['REDSYS_SIGNED_REVIEW|'.$order.'|'.substr($hash,0,32)]);
            if(count($inc)!==1)return null;
            $code=RedsysQuarantinedTerminalRefusal::verifiedCode($row,$e[0],$inc[0],
                (string)getenv('SIF_REDSYS_MERCHANT_KEY'),
                trim((string)(getenv('SIF_REDSYS_MERCHANT_CODE')?:getenv('REDSYS_MERCHANT_CODE')?:'')));
            if($code===null)return null;
        }else return null;
        foreach([['SELECT 1 FROM payment_transaction WHERE DS_ORDER=? LIMIT 1',[$order]],
            ['SELECT 1 FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? LIMIT 1',['DS_ORDER|'.$order]],
            ['SELECT 1 FROM redsys_callback_queue WHERE UUID_INTENT=? LIMIT 1',[$row['UUID_INTENT']]],
            ['SELECT 1 FROM course_payment_fiscal_link WHERE DS_ORDER=? LIMIT 1',[$order]]] as [$sql,$args])if(self::rows($db,$sql.$suffix,$args)!==[])return null;
        return $code;
    }
    public static function snapshot(array $row):array
    {
        $s=json_decode((string)($row['SNAPSHOT_JSON']??''),true);
        if(!is_array($s))throw SifException::conflict('Invalid frozen checkout');return $s;
    }
    /** Local history is only admissible for checkout renewal, never for
     * callers that require final bank closure (manual transfer/cancellation). */
    public static function operationHistory(\PDO $db,string $operation,string $type,int $id,int $idpag,bool $lock=true):array
    {
        $rows=self::rows($db,"SELECT * FROM redsys_payment_intent WHERE SOURCE_TYPE=? AND SOURCE_ID=? AND IDPAG=? AND STATUS='SUPERSEDED' ORDER BY DS_ORDER".($lock?' FOR UPDATE':''),[$type,(string)$id,$idpag]);
        $found=[];foreach($rows as $row){if((self::snapshot($row)['operation']['uuid']??null)!==$operation)continue;self::assertNoLocalReceipt($db,$row,$lock);$found[]=$row;}return $found;
    }
    private static function rows(\PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);if(!$s||!$s->execute($args))throw SifException::unavailable('Local retry storage unavailable');$rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($s->errorCode(),[null,'00000','02000'],true))throw SifException::unavailable('Local retry storage unavailable');return $rows;
    }
    private static function write(\PDO $db,string $sql,array $args):void
    { $s=$db->prepare($sql);if(!$s||!$s->execute($args)||$s->rowCount()!==1)throw SifException::conflict('Local retry state changed'); }
}
