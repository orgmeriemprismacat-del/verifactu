<?php

declare(strict_types=1);
/**
 * Executes the real GIFT repository + redemption service from the checkout.
 * Strict PDO protocol double; no network, DB, writes, finance or new rights.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\GiftRedemptionService;

final class Uc117ReplayPdo extends PDO
{
    public bool $active = false;
    public int $writes = 0;
    public array $queries = [];
    public ?array $event = null;
    public ?array $reserveEvent = null;
    public ?array $issueEvent = null;
    public array $duplicateIssueEvents = [];
    public array $duplicateEvents = [];
    public array $entitlement = [];
    public bool $originReached = false;

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function rollBack(): bool { $this->active = false; return true; }
    public function commit(): bool { throw new LogicException('Test forbids committing'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (str_starts_with(ltrim($query), 'UPDATE') || str_starts_with(ltrim($query), 'INSERT')) {
            $this->writes++;
            throw new LogicException('Test must never write');
        }
        if (str_contains($query, 'SELECT * FROM commercial_entitlement_event')) {
            if (!str_contains($query, 'LIMIT 2')) {
                throw new LogicException('Replay must detect duplicate events');
            }
            return new Uc117ReplayStatement($this,
                str_contains($query, "ACTION = 'CONSUME'") ? 'consumption'
                : (str_contains($query, "ACTION = 'CLAIM'") ? 'claim'
                : (str_contains($query, "ACTION = 'ISSUE'") ? 'issue' : 'event')));
        }
        if (str_contains($query, 'SELECT * FROM commercial_entitlement WHERE CODE_HASH = ?')) {
            return new Uc117ReplayStatement($this, 'entitlement');
        }
        if (str_contains($query, 'FROM commercial_operation')) {
            $this->originReached = true;
            throw new RuntimeException('REACHED_ORIGIN_AFTER_REPLAY_PROOF');
        }
        throw new LogicException('Unexpected GIFT replay query: ' . $query);
    }
}
final class Uc117ReplayStatement extends PDOStatement
{
    private array $parameters = [];
    public function __construct(private Uc117ReplayPdo $db, private string $kind) {}
    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        if ($this->kind === 'event') {
            if (count($this->parameters) !== 3) throw new LogicException('Event must bind exactly three filters');
        }
        if ($this->kind === 'consumption' && count($this->parameters) !== 2) {
            throw new LogicException('Consumed event lookup binds entitlement+operation');
        }
        if ($this->kind === 'claim' && count($this->parameters) !== 1) {
            throw new LogicException('Existing holder proof binds only entitlement UUID');
        }
        if ($this->kind === 'issue' && count($this->parameters) !== 1) {
            throw new LogicException('Original ISSUE proof binds only entitlement UUID');
        }
        if ($this->kind === 'entitlement' && count($this->parameters) !== 1) {
            throw new LogicException('Entitlement lookup must bind one hash');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->kind === 'issue') {
            $rows = $this->db->issueEvent === null ? [] : [$this->db->issueEvent];
            $rows = array_merge($rows, $this->db->duplicateIssueEvents);
            return array_values(array_filter($rows, fn(array $row): bool =>
                (string) ($row['UUID_ENTITLEMENT'] ?? '') === (string) $this->parameters[0]
                && (string) ($row['ACTION'] ?? '') === 'ISSUE'
            ));
        }
        if ($this->kind === 'claim') {
            $rows = $this->db->event === null ? [] : [$this->db->event];
            $rows = array_merge($rows, $this->db->duplicateEvents);
            return array_values(array_filter($rows, fn(array $row): bool =>
                (string) ($row['UUID_ENTITLEMENT'] ?? '') === (string) $this->parameters[0]
                && (string) ($row['ACTION'] ?? '') === 'CLAIM'
            ));
        }
        if ($this->kind === 'consumption') {
            $rows = $this->db->event === null ? [] : [$this->db->event];
            $rows = array_merge($rows, $this->db->duplicateEvents);
            return array_values(array_filter($rows, fn(array $row): bool =>
                (string) ($row['UUID_ENTITLEMENT'] ?? '') === (string) $this->parameters[0]
                && (string) ($row['ACTION'] ?? '') === 'CONSUME'
                && (string) ($row['UUID_OPERATION'] ?? '') === (string) $this->parameters[1]
            ));
        }
        if ($this->kind !== 'event') throw new LogicException('Unexpected batch fetch');
        $candidate = $this->parameters[1] === 'RESERVE'
            ? ($this->db->reserveEvent ?? $this->db->event)
            : $this->db->event;
        $rows = $candidate === null ? [] : [$candidate];
        $rows = array_merge($rows, $this->db->duplicateEvents);
        return array_values(array_filter($rows, fn(array $row): bool =>
            (string) ($row['UUID_ENTITLEMENT'] ?? '') === (string) $this->parameters[0]
            && (string) ($row['ACTION'] ?? '') === (string) $this->parameters[1]
            && (string) ($row['CAUSATION_ID'] ?? '') === (string) $this->parameters[2]
        ));
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->kind === 'entitlement') return $this->db->entitlement;
        $row = $this->db->event;
        if ($row === null) return false;
        if ((string) ($row['UUID_ENTITLEMENT'] ?? '') !== (string) $this->parameters[0]
            || (string) ($row['ACTION'] ?? '') !== (string) $this->parameters[1]
            || (string) ($row['CAUSATION_ID'] ?? '') !== (string) $this->parameters[2]) {
            return false;
        }
        return $row;
    }
}
$entitlement = [
    'UUID_ENTITLEMENT'=>'00000000-0000-4000-8000-000000000001',
    'ENTITLEMENT_TYPE'=>'GIFT',
    'STATUS'=>'CONSUMED',
    'CONSUMED_AT'=>'2026-10-17 12:00:00',
    'RESERVED_AT'=>'2026-10-17 11:59:59',
    'CONSUMED_UUID_OPERATION'=>'00000000-0000-4000-8000-000000000002',
    'HOLDER_PARTY_KEY'=>'synthetic-person',
    'ORIGIN_UUID_OPERATION'=>'00000000-0000-4000-8000-000000000003',
    'CODE_HASH'=>hash('sha256','SYNTHETIC-GIFT'),
    'IDEMPOTENCY_KEY'=>'GIFT|ENTITLEMENT|REGAL:500',
    'ISSUED_AT'=>'2026-10-17 11:00:00',
];
$consume = [
    'UUID_ENTITLEMENT'=>$entitlement['UUID_ENTITLEMENT'],
    'ACTION'=>'CONSUME','RESULT'=>'SUCCESS','FROM_STATUS'=>'RESERVED',
    'TO_STATUS'=>'CONSUMED',
    'UUID_OPERATION'=>$entitlement['CONSUMED_UUID_OPERATION'],
    'CAUSATION_ID'=>'synthetic-key',
];
$issueEvent = [
    'UUID_ENTITLEMENT'=>$entitlement['UUID_ENTITLEMENT'],
    'ACTION'=>'ISSUE','RESULT'=>'SUCCESS',
    'FROM_STATUS'=>null,'TO_STATUS'=>'ACTIVE',
    'UUID_OPERATION'=>$entitlement['ORIGIN_UUID_OPERATION'],
    'ACTOR_TYPE'=>'SYSTEM',
    'CAUSATION_ID'=>$entitlement['IDEMPOTENCY_KEY'],
    'REASON_CODE'=>'UC017_GIFT_PURCHASE',
    'OCCURRED_AT'=>$entitlement['ISSUED_AT'],
    'CHANGESET_JSON'=>json_encode([
        'holder_state'=>'UNCLAIMED',
        'code_hash'=>$entitlement['CODE_HASH'],
    ], JSON_THROW_ON_ERROR),
];
$reserved = array_replace($entitlement,['STATUS'=>'RESERVED','RESERVED_AT'=>'2026-10-17 11:59:59','CONSUMED_AT'=>null,'CONSUMED_UUID_OPERATION'=>null]);
$reserve = array_replace($consume,['ACTION'=>'RESERVE','FROM_STATUS'=>'ACTIVE','TO_STATUS'=>'RESERVED','UUID_OPERATION'=>null]);
$repo = new CommercialEntitlementRepository(new UuidGenerator());
$service = new GiftRedemptionService($repo,new EnrollmentFundMovementRepository(new UuidGenerator()));
$pass=0;
$check=static function(bool $ok,string $label)use(&$pass):void{if(!$ok)throw new RuntimeException('FAIL '.$label);$pass++;echo 'PASS '.$label."\n";};
$reject=static function(callable $run,string $label)use($check):void{
    try{$run();}catch(SifException $e){$check($e->getCode()===409,$label);return;}
    throw new RuntimeException('FAIL accepted forbidden '.$label);
};
$db=new Uc117ReplayPdo();$db->active=true;$db->entitlement=$entitlement;$db->event=$consume;
$check($repo->consume($db,$entitlement,$entitlement['CONSUMED_UUID_OPERATION'],'corr','actor','synthetic-key')['reused']===true,'repository valid consume replay');
$db->active=false;
try { $repo->consume($db,$entitlement,$entitlement['CONSUMED_UUID_OPERATION'],
    'corr','actor','synthetic-key'); throw new RuntimeException('Unsafe replay was allowed'); }
catch (LogicException $e) {
    $check($e->getMessage()==='GIFT_ENTITLEMENT_TRANSACTION_REQUIRED',
        'read-only consumed replay requires a locking transaction');
}
$db->active=true;

$check($db->writes===0,'repository replay no SQL writes');
$db->duplicateEvents = [$consume];
$reject(static fn()=> $repo->consume($db,$entitlement,$entitlement['CONSUMED_UUID_OPERATION'],'corr','actor','synthetic-key'),
    'repository rejects two matching CONSUME events for one idempotency key');
$db->duplicateEvents = [];
$db->event=null;
$reject(static fn()=> $repo->consume($db,$entitlement,$entitlement['CONSUMED_UUID_OPERATION'],'corr','actor','synthetic-key'),'repository refuses consumed without event');
$db->event=array_replace($consume,['RESULT'=>'FAILED']);
$reject(static fn()=> $repo->consume($db,$entitlement,$entitlement['CONSUMED_UUID_OPERATION'],'corr','actor','synthetic-key'),'repository refuses failed event');
$db->entitlement=$reserved;$db->event=$reserve;
$check($repo->reserve($db,$reserved,'corr','actor','synthetic-key')['reused']===true,'repository valid reservation replay');
$db->event=null;
$reject(static fn()=> $repo->reserve($db,$reserved,'corr','actor','synthetic-key'),'repository refuses reservation without event');
$released = array_replace($reserved, ['STATUS'=>'ACTIVE','RESERVED_AT'=>null]);
$release = array_replace($reserve, [
    'ACTION'=>'RELEASE','FROM_STATUS'=>'RESERVED','TO_STATUS'=>'ACTIVE',
    'REASON_CODE'=>'MANUAL_REVIEW',
]);
$db->event=$release;
$check($repo->release($db,$released,'corr','actor','synthetic-key','MANUAL_REVIEW')['reused']===true,
    'repository idempotent RELEASE replay');
$check($db->writes===0, 'release replay never performs SQL writes');
$expiredEntitlement = array_replace($released, ['STATUS'=>'EXPIRED']);
$db->event = array_replace($release, ['TO_STATUS'=>'EXPIRED']);
$check($repo->release($db,$expiredEntitlement,'corr','actor','synthetic-key','MANUAL_REVIEW')['reused']===true,
    'repository idempotent expired RELEASE replay');
$db->event=$release;
$db->event=null;
$reject(static fn()=> $repo->release($db,$released,'corr','actor','synthetic-key','MANUAL_REVIEW'),
    'repository refuses release replay without event');
$db->event=$release;
$reject(static fn()=> $repo->release($db,$released,'corr','actor','synthetic-key','OTHER_REASON'),
    'repository refuses conflicting release reason');
$db->event=$release;
$rejectBadReleaseReason=static function(string $reason,string $label) use ($repo,$db,$released,$check): void {
    $previousWrites=$db->writes;
    try {
        $repo->release($db,$released,'corr','actor','synthetic-key',$reason);
    } catch (SifException $error) {
        $check($error->getCode()===422 && $db->writes===$previousWrites,$label);
        return;
    }
    throw new RuntimeException('Invalid GIFT release reason accepted: '.$label);
};
$rejectBadReleaseReason('', 'empty RELEASE reason rejected before any event lookup');
$rejectBadReleaseReason('   ', 'blank RELEASE reason rejected before any event lookup');
$rejectBadReleaseReason(str_repeat('X',81),
    'oversized RELEASE reason rejected before any event lookup');

// Before any new GIFT write, the repository itself must enforce
// an active transaction (even if called without the usual orchestrator).
$rejectTx=static function(callable $action,string $label) use ($check): void {
    try { $action(); }
    catch (LogicException $error) {
        $check($error->getMessage()==='GIFT_ENTITLEMENT_TRANSACTION_REQUIRED',$label);
        return;
    }
    throw new RuntimeException('FAIL accepted out-of-transaction transition: '.$label);
};
$newGift = array_replace($entitlement, [
    'STATUS'=>'ACTIVE','EXPIRES_AT'=>null,'CONSUMED_AT'=>null,
    'CONSUMED_UUID_OPERATION'=>null, 'RESERVED_AT'=>null,
]);
$db->active=false;
$rejectTx(static fn()=> $repo->reserve($db,$newGift,'corr','actor','fresh-key'),
    'new RESERVE requires transaction');
$rejectTx(static fn()=> $repo->consume($db,$reserved,$entitlement['CONSUMED_UUID_OPERATION'],'corr','actor','fresh-key'),
    'new CONSUME requires transaction');
$rejectTx(static fn()=> $repo->release($db,$reserved,'corr','actor','fresh-key','MANUAL_REVIEW'),
    'new RELEASE requires transaction');
$unclaimedCodeHash=hash('sha256','SYNTHETIC-UNCLAIMED-GIFT');
$unclaimed=array_replace($newGift, [
    'HOLDER_PARTY_KEY'=>CommercialEntitlementRepository::unclaimedGiftHolderKey($unclaimedCodeHash),
]);
$rejectTx(static fn()=> $repo->claimGiftHolder($db,$unclaimed,$unclaimedCodeHash,
    'synthetic-person','corr','actor','fresh-key'),
    'new CLAIM requires transaction');
$rejectTx(static fn()=> $repo->appendEvent($db, ['action'=>'ISSUE']),
    'direct event append requires transaction');
$check($db->writes===0,'none of the rejected transitions has side effects');

// A fresh mutation must reject expired or corrupt timestamps before UPDATE.
$db->active=true;
$now=new DateTimeImmutable('2026-10-17 12:00:00',new DateTimeZone('UTC'));
// The new CONSUME path must prove that the same command RESERVED first.
$db->event=$reserve;
$reject(static fn()=> $repo->consume($db,$reserved,$entitlement['CONSUMED_UUID_OPERATION'],
    'corr','actor','different-key'),
    'new CONSUME cannot reuse a reservation from another command');
$db->event=null;
$reject(static fn()=> $repo->consume($db,$reserved,$entitlement['CONSUMED_UUID_OPERATION'],
    'corr','actor','synthetic-key'),
    'new CONSUME requires a prior RESERVE event');
$check($db->writes===0,'missing or mismatched RESERVE proof blocks UPDATE');
$db->event=$reserve;
try {
    $repo->consume($db,$reserved,$entitlement['CONSUMED_UUID_OPERATION'],
        'corr','actor','synthetic-key');
    throw new RuntimeException('Authorized CONSUME did not reach UPDATE');
} catch (LogicException $e) {
    $check($e->getMessage()==='Test must never write',
        'matching RESERVE proof permits reaching guarded UPDATE');
}
$check($db->writes===1,'matching reservation reaches exactly one intended update');
$db->writes=0;
$expiredGift=array_replace($newGift,['EXPIRES_AT'=>'2026-10-17 11:59:59']);
$reject(static fn()=> $repo->reserve($db,$expiredGift,'corr','actor','fresh-key',$now),
    'new RESERVE rejects expired GIFT');
$expiredReserved=array_replace($reserved,['EXPIRES_AT'=>'2026-10-17 11:59:59']);
$db->event=array_replace($reserve,['CAUSATION_ID'=>'fresh-key']);
$reject(static fn()=> $repo->consume($db,$expiredReserved,$entitlement['CONSUMED_UUID_OPERATION'],
    'corr','actor','fresh-key',$now),'new CONSUME rejects expired GIFT');
$expiredUnclaimed=array_replace($unclaimed,['EXPIRES_AT'=>'2026-10-17 11:59:59']);
$reject(static fn()=> $repo->claimGiftHolder($db,$expiredUnclaimed,$unclaimedCodeHash,
    'synthetic-person','corr','actor','fresh-key',$now),
    'new CLAIM rejects expired GIFT');
$db->active=false;
$check($db->writes===0,'no expired or untransactional mutation performs DML');

$holderCodeHash = hash('sha256', 'SYNTHETIC-GIFT');
$claimedGift = array_replace($entitlement, [
    'STATUS'=>'ACTIVE',
    'CODE_HASH'=>$holderCodeHash,
    'HOLDER_PARTY_KEY'=>'synthetic-person',
]);
$claimEvent = array_replace($reserve, [
    'ACTION'=>'CLAIM', 'FROM_STATUS'=>'ACTIVE', 'TO_STATUS'=>'ACTIVE',
    'REASON_CODE'=>'UC018_CLAIM_HOLDER',
    'CHANGESET_JSON'=>json_encode([
        'previous_holder_state'=>'UNCLAIMED',
        'holder_key_hash'=>hash('sha256','synthetic-person'),
    ], JSON_THROW_ON_ERROR),
]);
$db->active=false;
$db->event=$claimEvent;
try { $repo->claimGiftHolder($db,$claimedGift,$holderCodeHash,
    'synthetic-person','corr','actor','synthetic-key');
    throw new RuntimeException('Untransactional CLAIM replay accepted');
} catch (LogicException $e) {
    $check($e->getMessage()==='GIFT_ENTITLEMENT_TRANSACTION_REQUIRED',
        'CLAIM replay requires transaction for immutable proof');
}
$db->active=true;
$check($repo->claimGiftHolder($db,$claimedGift,$holderCodeHash,
    'synthetic-person','corr','actor','synthetic-key')['reused']===true,
    'repository CLAIM replay reuses matching committed event');
$check($repo->claimGiftHolder($db,$claimedGift,$holderCodeHash,
    'synthetic-person','corr','actor','another-enrollment-key')['reused']===true,
    'same claimed GIFT holder can stage a new enrollment after release');
$db->event=null;
$reject(static fn()=> $repo->claimGiftHolder($db,$claimedGift,$holderCodeHash,
    'synthetic-person','corr','actor','synthetic-key'),
    'repository denies CLAIM without an event');
$db->event=$claimEvent;
$reject(static fn()=> $repo->claimGiftHolder($db,$claimedGift,hash('sha256','DIFFERENT'),
    'synthetic-person','corr','actor','synthetic-key'),
    'repository denies CLAIM with a different code hash');
$db->event=array_replace($claimEvent,['RESULT'=>'FAILED']);
$reject(static fn()=> $repo->claimGiftHolder($db,$claimedGift,$holderCodeHash,
    'synthetic-person','corr','actor','synthetic-key'),
    'repository denies CLAIM with failed prior event');
$check($db->writes===0,'CLAIM replays and denials never perform SQL writes');

$command=[
 'code'=>'SYNTHETIC-GIFT','holder_party_key'=>'synthetic-person',
 'destination_operation_uuid'=>$entitlement['CONSUMED_UUID_OPERATION'],
 'idempotency_key'=>'synthetic-key','correlation_id'=>'test-corr','actor_id'=>'test-actor',
];
$db->active=false;$db->entitlement=$entitlement;$db->event=$consume;
$db->issueEvent=null;
$reject(static fn()=> $service->redeem($db,$command),
    'service blocks missing original ISSUE before reading origin');
$check(!$db->active && !$db->originReached && $db->writes===0,
    'missing issuance proof rolls back without money movement');
$db->issueEvent=$issueEvent;
$db->duplicateIssueEvents=[$issueEvent];
$reject(static fn()=> $service->redeem($db,$command),
    'service blocks duplicated original ISSUE events');
$check(!$db->active && !$db->originReached && $db->writes===0,
    'duplicated issuance proof rolls back before origin');
$db->duplicateIssueEvents=[];
$db->event=null;
$reject(static fn()=> $service->redeem($db,$command),'service blocks missing CONSUME before origin read');
$check(!$db->active && !$db->originReached && $db->writes===0,'service rolls back without origin or writes');
$db->event=$consume;
$db->reserveEvent=$reserve;
try { $service->redeem($db,$command);throw new RuntimeException('Origin was not reached'); }
catch(RuntimeException $e){$check($e->getMessage()==='REACHED_ORIGIN_AFTER_REPLAY_PROOF','service validates original consumption and reservation before origin');}
$db->originReached=false;
$anotherKey=$command;
$anotherKey['idempotency_key']='fresh-request-key';
try { $service->redeem($db,$anotherKey);throw new RuntimeException('Alternate key was rejected before origin'); }
catch(RuntimeException $e){$check($e->getMessage()==='REACHED_ORIGIN_AFTER_REPLAY_PROOF',
    'UC018 existing destination permits new request key with original immutable event proof');}
$db->originReached=false;
$db->reserveEvent=null;
$reject(static fn()=> $service->redeem($db,$anotherKey),
    'service denies replay when original RESERVE evidence is absent');
$check(!$db->originReached && !$db->active && $db->writes===0,
    'replay denial rolls back before funds/origin');
$db->reserveEvent=$reserve;
$db->duplicateEvents=[$consume];
$reject(static fn()=> $service->redeem($db,$anotherKey),
    'service denies two consumption events for one destination');
$db->duplicateEvents=[];
$db->originReached=false;
try { $service->redeem($db,$anotherKey);throw new RuntimeException('Final replay did not reach origin'); }
catch(RuntimeException $e){$check($e->getMessage()==='REACHED_ORIGIN_AFTER_REPLAY_PROOF',
    'final alternative-key replay continues only after event proof');}
$check(!$db->active && $db->originReached && $db->writes===0,'service rollback after synthetic origin boundary');
echo "UC117 GIFT replay full wiring: $pass PASS (PDO protocol double, no DB).\n";
