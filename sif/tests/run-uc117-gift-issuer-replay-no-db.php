<?php

declare(strict_types=1);
/**
 * UC-017/UC-117: run the REAL GiftEntitlementIssuerService with the real
 * CommercialEntitlementRepository and immutable proof, backed by a strict
 * transaction-aware PDO protocol double. No MySQL, payment, fiscal, or SMTP.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Service\GiftEntitlementIssuerService;

final class Uc117IssuerReplayPDO extends PDO
{
    public bool $active = false;
    public int $commits = 0;
    public int $rollbacks = 0;
    public int $writes = 0;
    public array $operation = [];
    public array $entitlement = [];
    public array $events = [];
    public array $queries = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool
    {
        if ($this->active) throw new LogicException('Already in a transaction');
        $this->active = true;
        return true;
    }
    public function commit(): bool
    {
        if (!$this->active) throw new LogicException('No transaction to commit');
        $this->active = false;
        $this->commits++;
        return true;
    }
    public function rollBack(): bool
    {
        if (!$this->active) throw new LogicException('No transaction to roll back');
        $this->active = false;
        $this->rollbacks++;
        return true;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!$this->active) throw new LogicException('No unlocked/auto-commit ISSUE lookup');
        if (str_starts_with(ltrim($query), 'UPDATE') ||
            str_starts_with(ltrim($query), 'INSERT') ||
            str_starts_with(ltrim($query), 'DELETE')) {
            $this->writes++;
            throw new LogicException('Issued gift replay must be read-only');
        }
        if (str_contains($query, 'FROM commercial_operation WHERE IDEMPOTENCY_KEY = ? FOR UPDATE')) {
            return new Uc117IssuerReplayStmt($this, 'operation', $query);
        }
        if (str_contains($query, 'FROM commercial_entitlement WHERE CODE_HASH = ? FOR UPDATE')) {
            return new Uc117IssuerReplayStmt($this, 'entitlement', $query);
        }
        if (str_contains($query, 'FROM commercial_entitlement_event') &&
            str_contains($query, "ACTION = 'ISSUE'") &&
            str_contains($query, 'LIMIT 2 FOR UPDATE')) {
            return new Uc117IssuerReplayStmt($this, 'issue', $query);
        }
        throw new LogicException('Unexpected UC117 replay query');
    }
}
final class Uc117IssuerReplayStmt extends PDOStatement
{
    private array $params = [];
    public function __construct(private Uc117IssuerReplayPDO $db, private string $kind,
        private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (count($this->params) !== 1) throw new LogicException('Unexpected parameter count');
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->kind === 'operation') {
            if ($this->params[0] !== 'GIFT|PURCHASE|REGAL:500') {
                throw new LogicException('Wrong purchase lookup');
            }
            return $this->db->operation;
        }
        if ($this->kind === 'entitlement') {
            if ($this->params[0] !== hash('sha256', 'SYNTHETIC-ISSUED-500')) {
                throw new LogicException('Wrong gift code hash');
            }
            return $this->db->entitlement;
        }
        throw new LogicException('Cannot fetch single ISSUE row');
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->kind !== 'issue') throw new LogicException('Unexpected batch fetch');
        return array_values(array_filter($this->db->events, fn(array $e): bool =>
            ($e['UUID_ENTITLEMENT'] ?? '') === $this->params[0]
            && ($e['ACTION'] ?? '') === 'ISSUE'
        ));
    }
}
$giftId = 500;
$code = 'SYNTHETIC-ISSUED-500';
$codeHash = hash('sha256', $code);
$purchase = '00000000-0000-4000-8000-000000000001';
$invoice = '00000000-0000-4000-8000-000000000002';
$payment = '00000000-0000-4000-8000-000000000003';
$right = '00000000-0000-4000-8000-000000000004';
$issuedAt = '2026-10-17 09:00:00';
$entitlementCause = 'GIFT|ENTITLEMENT|REGAL:500';
$operation = [
    'UUID_OPERATION'=>$purchase,'SOURCE_TYPE'=>'REGAL','SOURCE_ID'=>'500',
    'STATUS'=>'PAID','CURRENCY'=>'EUR','NET_AMOUNT'=>'100.00',
    'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,
];
$entitlement = [
    'UUID_ENTITLEMENT'=>$right,
    'ENTITLEMENT_TYPE'=>'GIFT',
    'CODE_HASH'=>$codeHash,
    'ORIGIN_UUID_OPERATION'=>$purchase,
    'IDEMPOTENCY_KEY'=>$entitlementCause,
    'HOLDER_PARTY_KEY'=>CommercialEntitlementRepository::unclaimedGiftHolderKey($codeHash),
    'RULE_VERSION'=>'GIFT_V1',
    'RULE_SNAPSHOT_JSON'=>json_encode([
        'legacy_gift_id'=>500,'legacy_course_code'=>'CURS',
    ], JSON_THROW_ON_ERROR),
    'FACE_VALUE'=>'100.00','CURRENCY'=>'EUR','STATUS'=>'ACTIVE',
    'ISSUED_AT'=>$issuedAt,
];
$event = [
    'UUID_ENTITLEMENT'=>$right,'ACTION'=>'ISSUE','RESULT'=>'SUCCESS',
    'FROM_STATUS'=>null,'TO_STATUS'=>'ACTIVE',
    'UUID_OPERATION'=>$purchase,'ACTOR_TYPE'=>'SYSTEM',
    'CAUSATION_ID'=>$entitlementCause,'REASON_CODE'=>'UC017_GIFT_PURCHASE',
    'OCCURRED_AT'=>$issuedAt,
    'CHANGESET_JSON'=>json_encode([
        'holder_state'=>'UNCLAIMED','code_hash'=>$codeHash,
    ], JSON_THROW_ON_ERROR),
];
$gift = ['ID'=>500, 'CODI'=>$code, 'CCURS'=>'CURS', 'IMPORT'=>'100.00'];
$invoiceResult = ['uuid_factura'=>$invoice,'uuid_payment'=>$payment];
$db = new Uc117IssuerReplayPDO();
$db->operation = $operation; $db->entitlement = $entitlement; $db->events = [$event];
$service = new GiftEntitlementIssuerService(new UuidGenerator(),
    new CommercialEntitlementRepository(new UuidGenerator()));
$pass = 0;
$check = static function (bool $success,string $description) use (&$pass): void {
    if (!$success) throw new RuntimeException('FAIL '.$description);
    $pass++;
    echo "PASS $description\n";
};
$issue = static fn() => $service->issue($db, $gift, $invoiceResult, 'SYNTHETIC-ORDER', 'REDSYS', 'worker');
$replay = $issue();
$check($replay['idempotency_reused'] === true &&
    $replay['uuid_entitlement'] === $right && $replay['uuid_operation'] === $purchase,
    'existing paid gift returns original issued entitlement');
$check($db->commits===1 && $db->rollbacks===0 && $db->writes===0,
    'replay commits after three locked reads without new writes');
$check(count($db->queries)===3 && str_contains($db->queries[2], 'LIMIT 2 FOR UPDATE'),
    'ISSUE proof is the third locked query');
$db->queries=[]; $db->entitlement['STATUS']='CONSUMED';
$replay = $issue();
$check($replay['status']==='CONSUMED' && $db->commits===2 && $db->writes===0,
    'already consumed gift may prove its original successful ISSUE');
$db->entitlement = $entitlement;
$deny = static function (string $name, array $events, ?array $rightRow=null,
    ?array $purchaseRow=null) use ($db,$issue,$check,$entitlement,$operation): void {
    $before = $db->rollbacks;
    $commits = $db->commits;
    $db->events = $events;
    $db->entitlement = $rightRow ?? $entitlement;
    $db->operation = $purchaseRow ?? $operation;
    try { $issue(); }
    catch (SifException $error) {
        $check($error->getCode()===409 && $db->rollbacks===$before+1
            && $db->commits===$commits && !$db->active && $db->writes===0,
            $name.' rolls back without creating new rights');
        return;
    }
    throw new RuntimeException('Accepted invalid issued GIFT: '.$name);
};
$deny('missing ISSUE event',[]);
$deny('two original ISSUE events',[$event,$event]);
$deny('failed ISSUE event',[array_replace($event,['RESULT'=>'FAILED'])]);
$deny('different ISSUE source operation',[array_replace($event,['UUID_OPERATION'=>'other'])]);
$deny('different ISSUE causation',[array_replace($event,['CAUSATION_ID'=>'other'])]);
$deny('different original CODE_HASH',
    [$event],array_replace($entitlement,['CODE_HASH'=>hash('sha256','OTHER')]));
$deny('different original issue timestamp',
    [$event],array_replace($entitlement,['ISSUED_AT'=>'2026-10-17 09:00:01']));
$deny('malformed immutable event JSON',
    [array_replace($event,['CHANGESET_JSON'=>'{broken'])]);
$deny('changed purchase evidence',[$event],null,array_replace($operation,['UUID_PAYMENT'=>'other']));
$check($db->writes===0 && !$db->active,'all rejected and reused issuance paths are read-only');
echo "UC117 real GIFT issuer replay: $pass PASS (PDO double, no MySQL).\n";
