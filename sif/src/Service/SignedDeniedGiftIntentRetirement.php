<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** REGAL-specific owner of a signed denial retirement. Never creates money. */
final class SignedDeniedGiftIntentRetirement
{
    public const VERIFIED_BY = 'REDSYS_SIGNED_GIFT_DENIAL';
    public const EXTERNAL_PREFIX = 'REGAL_EXTERNAL:';

    public static function enabled(): bool
    {
        return (in_array(getenv('SIF_ENV'),['development','preproduction'],true)
                || (getenv('SIF_ENV') === 'production' && PaymentAccessOtpService::giftEnabled()))
            && getenv('SIF_GIFT_DENIED_RETRY_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') === '1'
            && (getenv('SIF_ENV') === 'production' || getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1')
            && getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1';
    }

    /** Source lock is acquired by checkout or the settlement wrapper. */
    public static function assertSourceLock(\PDO $db,int $giftId): void
    {
        $r=self::rows($db,'SELECT IS_USED_LOCK(?) AS owner, CONNECTION_ID() AS connection_id',['uc017_gift_intent_'.$giftId]);
        if(count($r)!==1 || (int)$r[0]['connection_id']<1 || (string)$r[0]['owner']!==(string)$r[0]['connection_id']) {
            throw SifException::conflict('REGAL retry requires source lock');
        }
    }

    /** No bank-order lock waits while owning the source lock: a worker may own
     * an order and be waiting for this source. Fail retryably instead. */
    public static function acquireOrders(\PDO $db,int $giftId): array
    {
        self::assertSourceLock($db,$giftId);
        if($db->inTransaction()) throw SifException::conflict('REGAL order locks require committed reads');
        $rows=self::history($db,$giftId,false);
        $locks=[];
        try {
            foreach($rows as $row) {
                $locks[]=RedsysOrderCriticalSection::acquire($db,(string)$row['DS_ORDER'],0);
            }
            return $locks;
        } catch(\Throwable $e) {
            self::releaseOrders($db,$locks);
            throw $e;
        }
    }

    public static function releaseOrders(\PDO $db,array $locks): void
    {
        $error=null;
        foreach(array_reverse($locks) as $lock) {
            try { RedsysOrderCriticalSection::release($db,$lock); }
            catch(\Throwable $e) { $error??=$e; }
        }
        if($error!==null) throw $error;
    }

    public static function history(\PDO $db,int $giftId,bool $lock): array
    {
        $r=self::rows($db,"SELECT * FROM redsys_payment_intent WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? ORDER BY DS_ORDER LIMIT 51".($lock?' FOR UPDATE':''),[(string)$giftId]);
        if(count($r)>50) throw SifException::conflict('REGAL bank history requires manual reconciliation');
        return $r;
    }

    private static function assertOrderLock(\PDO $db,string $order): void
    {
        $name='sif:redsys:order:'.substr(hash('sha256',$order),0,40);
        $r=self::rows($db,'SELECT IS_USED_LOCK(?) AS owner, CONNECTION_ID() AS connection_id',[$name]);
        if(count($r)!==1 || (int)$r[0]['connection_id']<1 || (string)$r[0]['owner']!==(string)$r[0]['connection_id']) {
            throw SifException::conflict('REGAL retry bank order lock unavailable');
        }
    }

    public static function frozenGift(array $intent,int $giftId,string $operation): array
    {
        $s=json_decode((string)($intent['SNAPSHOT_JSON']??''),true);
        if(($intent['SOURCE_TYPE']??null)!=='REGAL' || !array_key_exists('IDPAG',$intent) || $intent['IDPAG']!==null
            || (string)($intent['SOURCE_ID']??'')!==(string)$giftId || !is_array($s)
            || (string)($s['gift']['ID']??'')!==(string)$giftId || ($s['operation']['uuid']??null)!==$operation
            || !is_string($s['gift']['CODI']??null) || trim($s['gift']['CODI'])===''
            || (isset($s['gift_first_charge'])?GiftFirstCardInstallment::amount($s)!==($intent['EXPECTED_AMOUNT']??null):CourseLegacyNoticePolicy::cents($s['gift']['IMPORT']??null)!==CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT']??null))) {
            throw SifException::conflict('REGAL historical intent identity differs');
        }
        return $s;
    }

    public static function assertSameGift(array $old,array $current,array $confirmation): void
    {
        // Preserve the frozen commercial identity. Require original
        // personalization evidence, not a reconstruction from mutable WEB.
        foreach(['ID','CCURS','NOM_CURS','CODI','IMPORT','MAILC','DESTI','ORIGEN','ESTIL','DEDICATORIA'] as $field) {
            if(!array_key_exists($field,$old['gift']) || !array_key_exists($field,$current)
                || $old['gift'][$field]!==$current[$field]) {
                throw SifException::conflict('REGAL original personalization or purchase changed');
            }
        }
        GiftBillingConfirmationPolicy::assertSameFrozen($old,$confirmation);
    }

    /** Prior orders must be provably retired, even if the feature is later disabled. */
    public function assertPrior(\PDO $db,int $giftId,string $operation,?string $current,bool $localCheckout=false): void
    {
        if(!$db->inTransaction()) throw SifException::conflict('REGAL history requires transaction');
        self::assertSourceLock($db,$giftId);
        foreach(self::history($db,$giftId,true) as $intent) {
            if(($intent['UUID_INTENT']??null)===$current) continue;
            if($localCheckout&&($intent['STATUS']??null)===RedsysLocalCheckoutRetry::STATE){
                self::frozenGift($intent,$giftId,$operation);self::assertOrderLock($db,$intent['DS_ORDER']);
                RedsysLocalCheckoutRetry::assertNoLocalReceipt($db,$intent);continue;
            }
            $this->verifyRetired($db,$intent,$giftId,$operation);
        }
    }

    /** Read-only evidence for a transfer after all original attempts were
     * retired. A null commercial intent is not itself proof of non-payment. */
    public function assertAllRetired(\PDO $db,int $giftId,?string $operation):void
    {
        $own=!$db->inTransaction();
        // Preserve the read-only fast path when there is no bank history.
        // Confirming commands always repeat the check under their transaction.
        if($own&&self::history($db,$giftId,false)===[])return;
        if($own&&!$db->beginTransaction())throw SifException::unavailable('REGAL history unavailable');
        try{
            foreach(self::history($db,$giftId,true) as $intent){
                if($operation===null)throw SifException::conflict('REGAL historical owner missing');
                $this->assertRetiredEvidence($db,$intent,$giftId,$operation);
            }
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }

    private function verifyRetired(\PDO $db,array $intent,int $giftId,string $operation): void
    {
        self::assertOrderLock($db,(string)$intent['DS_ORDER']);
        $this->assertRetiredEvidence($db,$intent,$giftId,$operation);
    }

    /** Evidence-only read under the caller's row locks. It cannot retire,
     * reopen or authorize another original bank order. */
    public function assertRetiredEvidence(\PDO $db,array $intent,int $giftId,string $operation): void
    {
        if(!$db->inTransaction())throw SifException::conflict('REGAL retirement requires locked evidence');
        self::frozenGift($intent,$giftId,$operation);
        if(($intent['STATUS']??null)!=='CANCELLED') throw SifException::conflict('REGAL has another unresolved bank intent');
        $r=self::rows($db,'SELECT * FROM redsys_verified_intent_retirement WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]);
        $p=$r[0]??[];
        $by=$p['VERIFIED_BY']??null;
        if(!is_string($by))throw SifException::conflict('REGAL retirement authority missing');
        if(str_starts_with($by,self::EXTERNAL_PREFIX)&&strlen($by)>strlen(self::EXTERNAL_PREFIX)){
            $proof=['ds_order'=>$p['DS_ORDER'],'bank_verified_unpaid'=>true,'bank_final_closed'=>true,
                'bank_reference'=>$p['BANK_REFERENCE'],'verified_at'=>$p['BANK_VERIFIED_AT'],'evidence_sha256'=>$p['BANK_EVIDENCE_SHA256']];
            $bank=$this->externalBank($db,$intent,$proof);
        }elseif($by===self::VERIFIED_BY)$bank=$this->verifyBank($db,$intent);
        else throw SifException::conflict('REGAL retirement authority unknown');
        if(count($r)!==1
            || ($p['DS_ORDER']??null)!==$intent['DS_ORDER'] || ($p['UUID_OPERATION']??null)!==$operation
            || ($p['SOURCE_TYPE']??null)!=='REGAL' || (string)($p['SOURCE_ID']??'')!==(string)$giftId
            || !array_key_exists('IDPAG',$p) || $p['IDPAG']!==null
            || !hash_equals(hash('sha256',(string)$intent['SNAPSHOT_JSON']),(string)($p['SNAPSHOT_SHA256']??''))
            || ($p['BANK_REFERENCE']??null)!==$bank['bank_reference']
            || !hash_equals($bank['bank_hash'],(string)($p['BANK_EVIDENCE_SHA256']??''))) {
            throw SifException::conflict('REGAL retirement proof missing or changed');
        }
    }

    /** Called only by the authenticated intent-creation command, not mail or GET. */
    public function retire(\PDO $db,int $giftId,array $staged,array $gift,array $confirmation): void
    {
        [$intent,$bank]=$this->candidate($db,$giftId,$staged,$gift,$confirmation);
        $this->persistRetirement($db,$giftId,$staged,$intent,$bank,self::VERIFIED_BY,gmdate('Y-m-d H:i:s'));
    }

    private function persistRetirement(\PDO $db,int $giftId,array $staged,array $intent,array $bank,string $verifiedBy,string $verifiedAt):void
    {
        $uuid=$intent['UUID_INTENT'];
        $order=$intent['DS_ORDER'];
        $opId=$staged['uuid_operation'];
        self::write($db,'INSERT INTO redsys_verified_intent_retirement
            (UUID_INTENT,DS_ORDER,UUID_OPERATION,IDPAG,SOURCE_TYPE,SOURCE_ID,SNAPSHOT_SHA256,BANK_REFERENCE,BANK_EVIDENCE_SHA256,BANK_VERIFIED_AT,VERIFIED_BY)
            VALUES (?,?,?,NULL,?,?,?,?,?,?,?)',
            [$uuid,$order,$opId,'REGAL',(string)$giftId,hash('sha256',$intent['SNAPSHOT_JSON']),$bank['bank_reference'],$bank['bank_hash'],$verifiedAt,$verifiedBy]);
        self::write($db,"UPDATE redsys_payment_intent SET STATUS='CANCELLED' WHERE UUID_INTENT=? AND STATUS='PENDING'",[$uuid]);
        self::write($db,"UPDATE commercial_operation SET UUID_INTENT=NULL, STATUS='READY_FOR_PAYMENT'
            WHERE UUID_OPERATION=? AND UUID_INTENT=? AND STATUS='INTENT_CREATED' AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL",[$opId,$uuid]);
    }

    private function candidate(\PDO $db,int $giftId,array $staged,array $gift,array $confirmation,?array $external=null): array
    {
        if(!self::enabled() || !$db->inTransaction()) throw SifException::forbidden('REGAL signed retry not enabled');
        self::assertSourceLock($db,$giftId);
        $schema=$db->query('SELECT DATABASE()');
        $expectedSchema = match (getenv('SIF_ENV')) {
            'development' => 'sif_dev', 'preproduction' => 'sif_pre', 'production' => 'factures',
            default => null,
        };
        if(!$schema instanceof \PDOStatement || $expectedSchema === null || $schema->fetchColumn() !== $expectedSchema) {
            throw SifException::forbidden('REGAL signed retry database not authorized');
        }
        $columns=self::rows($db,"SELECT IS_NULLABLE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='redsys_verified_intent_retirement' AND COLUMN_NAME='IDPAG'",[]);
        if(count($columns)!==1 || $columns[0]['IS_NULLABLE']!=='YES') {
            throw SifException::conflict('REGAL retirement schema not ready');
        }
        $uuid=$staged['uuid_intent'];
        $opId=$staged['uuid_operation'];
        $rows=self::rows($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? FOR UPDATE',[$uuid]);
        if(count($rows)!==1) throw SifException::conflict('REGAL original intent missing');
        $intent=$rows[0];
        $order=(string)$intent['DS_ORDER'];
        self::assertOrderLock($db,$order);
        $old=self::frozenGift($intent,$giftId,$opId);
        self::assertSameGift($old,$gift,$confirmation);
        if(($intent['STATUS']??null)!=='PENDING') throw SifException::conflict('REGAL original intent not pending');
        $this->assertPrior($db,$giftId,$opId,$uuid);
        RedsysGiftPaymentIntentService::assertNoCoveredPurchase($db,$giftId);
        $owners=self::rows($db,'SELECT * FROM commercial_operation WHERE UUID_INTENT=? FOR UPDATE',[$uuid]);
        $op=$owners[0]??[];
        if(count($owners)!==1 || ($op['UUID_OPERATION']??null)!==$opId || ($op['STATUS']??null)!=='INTENT_CREATED'
            || ($op['SOURCE_TYPE']??null)!=='REGAL' || ($op['OPERATION_TYPE']??null)!=='GIFT_PURCHASE'
            || (string)($op['SOURCE_ID']??'')!==(string)$giftId || ($op['UUID_FACTURA']??null)!==null
            || ($op['UUID_PAYMENT']??null)!==null || ($op['CURRENCY']??null)!=='EUR'
            || CourseLegacyNoticePolicy::cents($op['NET_AMOUNT']??null)!==CourseLegacyNoticePolicy::cents($old['gift']['IMPORT']??null)
            || ($old['operation']['line_uuid']??null)!==$staged['uuid_operation_line']) {
            throw SifException::conflict('REGAL original commercial owner not safe to reopen');
        }
        $sourceOwners=self::rows($db,"SELECT UUID_OPERATION FROM commercial_operation
            WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? LIMIT 2 FOR UPDATE",[(string)$giftId]);
        $lines=self::rows($db,'SELECT UUID_LINE, PRODUCT_TYPE, PRODUCT_CODE, NET_AMOUNT, STATUS
            FROM commercial_operation_line WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$opId]);
        if(count($sourceOwners)!==1 || $sourceOwners[0]['UUID_OPERATION']!==$opId
            || count($lines)!==1 || $lines[0]['UUID_LINE']!==$staged['uuid_operation_line']
            || $lines[0]['PRODUCT_TYPE']!=='REGAL'
            || $lines[0]['PRODUCT_CODE']!==strtoupper(trim((string)$gift['CCURS']))
            || $lines[0]['STATUS']!=='READY_FOR_PAYMENT'
            || CourseLegacyNoticePolicy::cents($lines[0]['NET_AMOUNT'])!==CourseLegacyNoticePolicy::cents($old['gift']['IMPORT'])) {
            throw SifException::conflict('REGAL original purchase line or owner differs');
        }
        if(self::rows($db,'SELECT UUID_ENTITLEMENT FROM commercial_entitlement WHERE ORIGIN_UUID_OPERATION=? OR CODE_HASH=? LIMIT 1',[$opId,hash('sha256',trim($gift['CODI']))])!==[]) {
            throw SifException::conflict('REGAL original operation has an entitlement');
        }
        $bank=$external===null?$this->verifyBank($db,$intent):$this->externalBank($db,$intent,$external);
        return [$intent,$bank];
    }

    /** Private UC112 no-callback route. No bank result is manufactured;
     * expiry, operator attestation and an external evidence digest are all
     * required. Checkout still has to revalidate current WEB before a retry. */
    public function retireExternally(\PDO $db,string $order,array $actor,array $proof,bool $apply):array
    {
        \Prisma\Sif\Http\PrivatePaymentRecoveryAccess::assertAllowed($actor);
        return $this->retireExternallyAuthorized($db,$order,$actor['actor_id'],$proof,$apply,null);
    }

    /** Private cron authority is independent of panel ACL; preserve REGAL business gates. */
    public function retireAutomatically(\PDO $db,ExpiredRedsysRecoveryProof $proof,string $actor,bool $apply):array
    {
        ExpiredRedsysRecoveryPolicy::assertCli($db,$actor,$apply);
        ExpiredRedsysRecoveryPolicy::assertProof($proof);
        return $this->retireExternallyAuthorized($db,$proof->dsOrder(),$actor,$proof->canonical(),$apply,$proof);
    }

    private function retireExternallyAuthorized(\PDO $db,string $order,string $actorId,array $proof,bool $apply,?ExpiredRedsysRecoveryProof $automated):array
    {
        if(!self::enabled()||$db->inTransaction())throw SifException::unavailable('REGAL external recovery disabled');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        $verifiedBy=self::EXTERNAL_PREFIX.$actorId;
        if(strlen($verifiedBy)>120||preg_match('/[\x00-\x1f\x7f]/',$verifiedBy))throw SifException::validation('Invalid recovery actor');
        $engine=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB'
            AND TABLE_NAME IN ('redsys_payment_intent','commercial_operation','redsys_verified_intent_retirement')");
        if(!$engine||(int)$engine->fetchColumn()!==3)throw SifException::conflict('REGAL recovery requires transactional custody tables');
        $initial=(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
        if(!$initial||$initial['DS_ORDER']!==$order||$initial['SOURCE_TYPE']!=='REGAL'||$initial['IDPAG']!==null
            ||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$initial['SOURCE_ID'])||(int)$initial['SOURCE_ID']>2147483647)
            throw SifException::conflict('REGAL recovery order identity differs');
        $id=(int)$initial['SOURCE_ID'];
        return GiftInvoiceLinkScope::locked($db,$id,function()use($db,$id,$initial,$proof,$apply,$verifiedBy,$automated):array{
            $locks=self::acquireOrders($db,$id);
            try{
                if(!$db->beginTransaction())throw SifException::unavailable('REGAL recovery transaction unavailable');
                try{
                    $rows=self::rows($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? FOR UPDATE',[$initial['UUID_INTENT']]);
                    if(count($rows)!==1||$rows[0]!==$initial)throw SifException::conflict('REGAL original intent changed');
                    if($automated!==null)$automated->assertMatches($rows[0]);
                    $old=json_decode($initial['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                    $staged=['uuid_intent'=>$initial['UUID_INTENT'],'uuid_operation'=>$old['operation']['uuid']??null,
                        'uuid_operation_line'=>$old['operation']['line_uuid']??null];
                    foreach(['uuid_operation','uuid_operation_line'] as $key)
                        if(!is_string($staged[$key])||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$staged[$key]))
                            throw SifException::conflict('REGAL original owner missing');
                    $confirmation=['billing'=>$old['confirmed_billing']??null,'payer'=>$old['declared_payer']??null,'gift_scope'=>$old['confirmed_gift_scope']??null];
                    foreach($confirmation as $part)if(!is_array($part))throw SifException::conflict('REGAL original billing missing');
                    [$intent,$bank]=$this->candidate($db,$id,$staged,$old['gift'],$confirmation,$proof);
                    if(!$apply)return ['eligible'=>true,'retired'=>false];
                    $this->persistRetirement($db,$id,$staged,$intent,$bank,$verifiedBy,$proof['verified_at']);
                    if(!$db->commit())throw SifException::unavailable('REGAL retirement commit uncertain');
                    return ['eligible'=>false,'retired'=>true];
                }finally{if($db->inTransaction())$db->rollBack();}
            }finally{self::releaseOrders($db,$locks);}
        });
    }

    private function externalBank(\PDO $db,array $intent,array $proof):array
    {
        if(!$db->inTransaction())throw SifException::conflict('REGAL external proof requires transaction');
        InvoicePaymentLinkRecovery::assertExternalProof($proof,$intent,null,'REGAL');
        if(self::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent_revocation WHERE UUID_INTENT=? LIMIT 1 FOR UPDATE',[$intent['UUID_INTENT']])!==[])
            throw SifException::conflict('Revoked REGAL order requires explicit reconciliation');
        InvoicePaymentLinkRecovery::assertNoBankOutcome($db,$intent);
        return ['bank_reference'=>trim($proof['bank_reference']),'bank_hash'=>$proof['evidence_sha256']];
    }

    private function verifyBank(\PDO $db,array $intent): array
    {
        if(self::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent_revocation WHERE UUID_INTENT=? LIMIT 1',[$intent['UUID_INTENT']])!==[]) {
            throw SifException::conflict('Revoked REGAL order requires explicit reconciliation');
        }
        return (new SignedDeniedCourseIntentProof())->verifyGift($db,$intent);
    }

    /** Preview only: no INSERT/UPDATE, no retirement or new DS_ORDER in mail. */
    public function canRetry(\PDO $db,int $giftId,array $gift,array $bank,array $snapshot): bool
    {
        if(!self::enabled() || $db->inTransaction()) return false;
        $name='uc017_gift_intent_'.$giftId;
        $q=$db->prepare('SELECT GET_LOCK(?,0)');
        if(!$q || !$q->execute([$name]) || (int)$q->fetchColumn()!==1) return false;
        $locks=[];
        try {
            $locks=self::acquireOrders($db,$giftId);
            if(!$db->beginTransaction()) throw SifException::unavailable('REGAL retry preview unavailable');
            $rows=self::rows($db,'SELECT * FROM redsys_payment_intent WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? FOR UPDATE',[$bank['DS_ORDER'],$bank['DS_ORDER']]);
            if(count($rows)!==1 || json_decode((string)$rows[0]['SNAPSHOT_JSON'],true)!==$snapshot) throw SifException::conflict('REGAL retry evidence changed');
            $confirmation=['billing'=>$snapshot['confirmed_billing']??null,'payer'=>$snapshot['declared_payer']??null,'gift_scope'=>$snapshot['confirmed_gift_scope']??null];
            if(!is_array($confirmation['billing'])||!is_array($confirmation['payer'])||!is_array($confirmation['gift_scope'])) throw SifException::conflict('Original billing evidence missing');
            $this->candidate($db,$giftId,[
                'uuid_intent'=>$rows[0]['UUID_INTENT'],
                'uuid_operation'=>$snapshot['operation']['uuid']??null,
                'uuid_operation_line'=>$snapshot['operation']['line_uuid']??null,
            ],$gift,$confirmation);
            $db->rollBack();
            return true;
        } catch(\Throwable $e) {
            if($db->inTransaction()) $db->rollBack();
            // The buyer may receive a contact-only notice, but no payable link.
            return false;
        } finally {
            try {self::releaseOrders($db,$locks);}
            finally {
                $q=$db->prepare('SELECT RELEASE_LOCK(?)');
                if(!$q || !$q->execute([$name]) || (int)$q->fetchColumn()!==1) throw SifException::unavailable('REGAL retry preview lock release uncertain');
            }
        }
    }

    private static function rows(\PDO $db,string $sql,array $args): array
    {
        $s=$db->prepare($sql);
        if(!$s || !$s->execute($args)) throw SifException::unavailable('REGAL retry evidence unavailable');
        $r=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($r) || !in_array($s->errorCode(),[null,'00000','02000'],true)) throw SifException::unavailable('REGAL retry evidence unreadable');
        return $r;
    }
    private static function write(\PDO $db,string $sql,array $args): void
    {
        $s=$db->prepare($sql);
        if(!$s || !$s->execute($args) || $s->rowCount()!==1) throw SifException::conflict('REGAL retirement mutation not confirmed');
    }
}

