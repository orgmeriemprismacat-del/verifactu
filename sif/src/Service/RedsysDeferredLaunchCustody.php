<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Private building block for a future two-phase checkout. NOT a bank proof,
 * and NOT an authorization to retire a payment. Existing issuers must never
 * opt in until every delivery/replay path obeys this protocol. */
final class RedsysDeferredLaunchCustody
{
    public const SOURCES = ['CURS','PACK','GRUP','USOC_ALUMNE','REGAL'];
    public const VERSION = 1;

    /** Exact immutable terms from a locked, persisted intent (not caller input). */
    public static function fingerprint(array $intent): string
    {
        $terms=[];
        foreach(['UUID_INTENT','DS_ORDER','SOURCE_TYPE','SOURCE_ID','IDPAG','EXPECTED_AMOUNT','CURRENCY','TERMINAL','EXPIRES_AT','SNAPSHOT_JSON'] as $name){
            if(!array_key_exists($name,$intent))throw new \RuntimeException('DEFERRED_LAUNCH_IDENTITY_MISSING');
            $terms[$name]=$intent[$name];
        }
        if(!is_string($terms['UUID_INTENT'])||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$terms['UUID_INTENT'])
            ||!ExpiredRedsysRecoveryProof::order($terms['DS_ORDER'])||!in_array($terms['SOURCE_TYPE'],self::SOURCES,true)
            ||!is_string($terms['SOURCE_ID'])||$terms['SOURCE_ID']===''
            ||($terms['SOURCE_TYPE']==='REGAL'?$terms['IDPAG']!==null:(!is_int($terms['IDPAG'])&&!is_string($terms['IDPAG'])||!preg_match('/^[1-9][0-9]*$/D',(string)$terms['IDPAG'])))
            ||!is_string($terms['EXPECTED_AMOUNT'])||!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$terms['EXPECTED_AMOUNT'])||$terms['EXPECTED_AMOUNT']==='0.00'
            ||$terms['CURRENCY']!=='EUR'||!is_string($terms['TERMINAL'])||!preg_match('/^[0-9]{1,3}$/D',$terms['TERMINAL'])
            ||!ExpiredRedsysRecoveryProof::utc($terms['EXPIRES_AT'])||!is_string($terms['SNAPSHOT_JSON'])||$terms['SNAPSHOT_JSON']===''){
            throw new \RuntimeException('DEFERRED_LAUNCH_IDENTITY_INVALID');
        }
        // PDO can return an integer as a string; normalize only IDPAG, not
        // order, merchant, terminal, amount or frozen JSON bytes.
        if($terms['IDPAG']!==null)$terms['IDPAG']=(string)$terms['IDPAG'];
        return hash('sha256',json_encode($terms,JSON_THROW_ON_ERROR));
    }

    /** An absent journal, or a historical order, is UNKNOWN, never RESERVED. */
    public static function assertReserved(array $intent,?array $journal,bool $expired,?int $now=null): void
    {
        $now??=time();$digest=self::fingerprint($intent);
        if($journal===null||($journal['STATE']??null)!=='RESERVED'||(string)($journal['PROTOCOL_VERSION']??'')!==(string)self::VERSION
            ||($intent['STATUS']??null)!=='PENDING'||($journal['UUID_INTENT']??null)!==$intent['UUID_INTENT']
            ||($journal['DS_ORDER']??null)!==$intent['DS_ORDER']||!is_string($journal['TERMS_SHA256']??null)
            ||!hash_equals($digest,$journal['TERMS_SHA256'])||!array_key_exists('EXPOSED_AT',$journal)||$journal['EXPOSED_AT']!==null||!array_key_exists('RETIRED_AT',$journal)||$journal['RETIRED_AT']!==null){
            throw new \RuntimeException('DEFERRED_LAUNCH_NOT_RESERVED');
        }
        $deadline=ExpiredRedsysRecoveryProof::utc($intent['EXPIRES_AT']);
        if(($deadline->getTimestamp()<=$now)!==$expired)throw new \RuntimeException('DEFERRED_LAUNCH_EXPIRY_MISMATCH');
    }

    /** One-use release capability; do not persist or log the raw capability. */
    public static function assertCapability(array $journal,string $capability): void
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$capability)||!is_string($journal['CAPABILITY_SHA256']??null)
            ||!hash_equals($journal['CAPABILITY_SHA256'],hash('sha256',$capability)))throw new \RuntimeException('DEFERRED_LAUNCH_CAPABILITY_INVALID');
    }

    private static function assertLock(\PDO $db,string $order): void
    {
        if(!$db->inTransaction()||!ExpiredRedsysRecoveryProof::order($order))throw new \RuntimeException('DEFERRED_LAUNCH_LOCK_REQUIRED');
        $name='sif:redsys:order:'.substr(hash('sha256',$order),0,40);
        $s=$db->prepare('SELECT IS_USED_LOCK(?), CONNECTION_ID()');
        if(!$s||!$s->execute([$name]))throw new \RuntimeException('DEFERRED_LAUNCH_LOCK_UNAVAILABLE');
        $row=$s->fetch(\PDO::FETCH_NUM);
        if(!is_array($row)||(int)($row[1]??0)<1||(string)($row[0]??'')!==(string)$row[1])throw new \RuntimeException('DEFERRED_LAUNCH_LOCK_REQUIRED');
    }

    private static function read(\PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($args))throw new \RuntimeException('DEFERRED_LAUNCH_READ_UNAVAILABLE');
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($s->errorCode(),[null,'00000','02000'],true))throw new \RuntimeException('DEFERRED_LAUNCH_READ_UNAVAILABLE');
        return $rows;
    }

    private static function lockedIntent(\PDO $db,string $uuid,string $order):array
    {
        self::assertLock($db,$order);
        $rows=self::read($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? AND DS_ORDER=? LIMIT 2 FOR UPDATE',[$uuid,$order]);
        if(count($rows)!==1||($rows[0]['UUID_INTENT']??null)!==$uuid||($rows[0]['DS_ORDER']??null)!==$order)throw new \RuntimeException('DEFERRED_LAUNCH_INTENT_MISMATCH');
        return $rows[0];
    }

    private static function lockedJournal(\PDO $db,string $uuid):?array
    {
        $rows=self::read($db,'SELECT * FROM redsys_deferred_launch_custody WHERE UUID_INTENT=? LIMIT 2 FOR UPDATE',[$uuid]);
        if(count($rows)>1)throw new \RuntimeException('DEFERRED_LAUNCH_JOURNAL_AMBIGUOUS');
        return $rows[0]??null;
    }

    /** New insertion only: duplicate UUID/order fails, never adopts an old row.
     * Future canonical owner must validate and stage its operation in this same
     * transaction and roll back all failures. No DS_ORDER is returned. */
    public function reserveNew(\PDO $db,array $intent):array
    {
        $uuid=$intent['uuid_intent']??null;$order=$intent['ds_order']??null;
        if(!is_string($uuid)||!is_string($order)||!in_array($intent['source_type']??null,self::SOURCES,true)
            ||($intent['status']??null)!=='PENDING')throw new \RuntimeException('DEFERRED_LAUNCH_RESERVATION_INVALID');
        self::assertLock($db,$order);
        $saved=(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->insert($db,$intent);
        if(($saved['uuid_intent']??null)!==$uuid||($saved['ds_order']??null)!==$order||($saved['idempotency_reused']??null)!==false)
            throw new \RuntimeException('DEFERRED_LAUNCH_INSERT_UNCONFIRMED');
        return ['uuid_intent'=>$uuid,'launch_capability'=>$this->recordInserted($db,$uuid,$order)];
    }

    /** Only the new-intent INSERT owner may call this, in the SAME uncommitted
     * transaction. Not a migration/backfill or an adoption API. No order has
     * been returned to a caller. The caller must commit before returning the
     * opaque capability; do not call from legacy or mixed-version issuers. */
    private function recordInserted(\PDO $db,string $uuid,string $order):string
    {
        $intent=self::lockedIntent($db,$uuid,$order);
        if(self::lockedJournal($db,$uuid)!==null||($intent['STATUS']??null)!=='PENDING'
            ||!ExpiredRedsysRecoveryProof::utc($intent['EXPIRES_AT']??null)||ExpiredRedsysRecoveryProof::utc($intent['EXPIRES_AT'])->getTimestamp()<=time())throw new \RuntimeException('DEFERRED_LAUNCH_RESERVATION_INVALID');
        $digest=self::fingerprint($intent);
        $cap=bin2hex(random_bytes(32));
        $s=$db->prepare("INSERT INTO redsys_deferred_launch_custody (UUID_INTENT,DS_ORDER,PROTOCOL_VERSION,STATE,TERMS_SHA256,CAPABILITY_SHA256,RESERVED_AT) VALUES (?,?,1,'RESERVED',?,?,UTC_TIMESTAMP(6))");
        if(!$s||!$s->execute([$uuid,$order,$digest,hash('sha256',$cap)])||$s->rowCount()!==1)throw new \RuntimeException('DEFERRED_LAUNCH_RESERVATION_UNCONFIRMED');
        return $cap;
    }

    /** Call under source and order locks, after canonical payer/saldo checks.
     * Commit successfully BEFORE returning/signing any usable bank payload.
     * An already exposed reservation is never reset, even after timeout. */
    public function markExposed(\PDO $db,string $uuid,string $order,string $capability):void
    {
        $intent=self::lockedIntent($db,$uuid,$order);$journal=self::lockedJournal($db,$uuid);
        self::assertReserved($intent,$journal,false);self::assertCapability($journal,$capability);
        self::assertNoLocalOutcome($db,$intent);
        $s=$db->prepare("UPDATE redsys_deferred_launch_custody SET STATE='EXPOSED', EXPOSED_AT=UTC_TIMESTAMP(6) WHERE UUID_INTENT=? AND STATE='RESERVED' AND EXPOSED_AT IS NULL AND RETIRED_AT IS NULL");
        if(!$s||!$s->execute([$uuid])||$s->rowCount()!==1)throw new \RuntimeException('DEFERRED_LAUNCH_EXPOSURE_UNCONFIRMED');
    }

    /** Read-only CANDIDACY under order lock, not a retirement nor bank proof.
     * A future canonical owner must additionally verify commercial/fiscal
     * ownership and atomically disarm publication and cancel the intent. */
    public function assertUnexposedCandidate(\PDO $db,string $uuid,string $order):void
    {
        $intent=self::lockedIntent($db,$uuid,$order);$journal=self::lockedJournal($db,$uuid);
        self::assertReserved($intent,$journal,true);self::assertNoLocalOutcome($db,$intent);
    }

    /** Future canonical owner's atomic hook. The owner callback must verify
     * the economic/fiscal identity, detach only the exact pending attempt and
     * set CANCELLED, inside the caller-owned transaction. Never commit here.
     * If any step fails the caller MUST roll back the entire transaction. */
    public function retireWithOwner(\PDO $db,string $uuid,string $order,callable $retirePendingOwner):void
    {
        $this->assertUnexposedCandidate($db,$uuid,$order);
        $before=self::lockedIntent($db,$uuid,$order);
        $retirePendingOwner($before);
        $after=self::lockedIntent($db,$uuid,$order);
        if(($after['STATUS']??null)!=='CANCELLED'||!hash_equals(self::fingerprint($before),self::fingerprint($after)))
            throw new \RuntimeException('DEFERRED_LAUNCH_OWNER_RETIREMENT_UNCONFIRMED');
        self::assertNoLocalOutcome($db,$after);
        $s=$db->prepare("UPDATE redsys_deferred_launch_custody SET STATE='RETIRED_UNEXPOSED', RETIRED_AT=UTC_TIMESTAMP(6) WHERE UUID_INTENT=? AND STATE='RESERVED' AND EXPOSED_AT IS NULL AND RETIRED_AT IS NULL");
        if(!$s||!$s->execute([$uuid])||$s->rowCount()!==1)throw new \RuntimeException('DEFERRED_LAUNCH_RETIREMENT_UNCONFIRMED');
    }

    /** Local proof recheck for a future renewal owner, under the same lock.
     * Not interchangeable with a bank closure or a signed denial. */
    public function assertRetiredUnexposed(\PDO $db,string $uuid,string $order):void
    {
        $intent=self::lockedIntent($db,$uuid,$order);$j=self::lockedJournal($db,$uuid);
        $retired=ExpiredRedsysRecoveryProof::utc(is_string($j['RETIRED_AT']??null)?substr($j['RETIRED_AT'],0,19):null);
        if(($intent['STATUS']??null)!=='CANCELLED'||($j['STATE']??null)!=='RETIRED_UNEXPOSED'||(string)($j['PROTOCOL_VERSION']??'')!==(string)self::VERSION
            ||($j['UUID_INTENT']??null)!==$uuid||($j['DS_ORDER']??null)!==$order||!array_key_exists('EXPOSED_AT',$j)||$j['EXPOSED_AT']!==null
            ||!is_string($j['TERMS_SHA256']??null)||!hash_equals(self::fingerprint($intent),$j['TERMS_SHA256'])
            ||!$retired||$retired<ExpiredRedsysRecoveryProof::utc($intent['EXPIRES_AT'])||$retired->getTimestamp()>time())
            throw new \RuntimeException('DEFERRED_LAUNCH_RETIRED_PROOF_INVALID');
        self::assertNoLocalOutcome($db,$intent);
    }

    private static function assertNoLocalOutcome(\PDO $db,array $intent):void
    {
        $order=$intent['DS_ORDER'];$uuid=$intent['UUID_INTENT'];
        foreach([
            ['redsys_notifications','DS_ORDER',$order],['redsys_signed_callback_evidence','DS_ORDER',$order],
            ['payment_transaction','DS_ORDER',$order],['redsys_callback_queue','UUID_INTENT',$uuid],
            ['payment_external_receipt_claim','RECEIPT_KEY','DS_ORDER|'.$order],['course_payment_fiscal_link','DS_ORDER',$order],
            ['redsys_verified_intent_retirement','UUID_INTENT',$uuid],['redsys_payment_intent_revocation','UUID_INTENT',$uuid],
        ] as [$table,$column,$value]){
            if(self::read($db,"SELECT 1 FROM $table WHERE $column=? LIMIT 1 FOR UPDATE",[$value])!==[])throw new \RuntimeException('DEFERRED_LAUNCH_CUSTODY_CONFLICT');
        }
    }
}
