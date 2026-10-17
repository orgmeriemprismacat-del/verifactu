<?php

declare(strict_types=1);

/**
 * UC-117: execute the actual CommercialEntitlementRepository using a strict
 * PDO double for the GIFT CODE_HASH compare-and-set claim. No MySQL/DDL/SMTP.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

final class Uc117ClaimCasPDO extends PDO
{
    public bool $active = false;
    public bool $changedAtUpdate = false;
    public array $row = [];
    public array $sql = [];
    public array $updateParams = [];
    public array $eventParams = [];
    public int $writes = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        if (str_starts_with(ltrim($query), 'SELECT')) {
            if (!str_contains($query, 'FROM commercial_entitlement')
                || str_contains($query, 'commercial_entitlement_event')) {
                throw new LogicException('Unexpected SELECT in CAS test');
            }
            return new Uc117ClaimCasStatement($this, 'lookup', $query);
        }
        if (str_starts_with(ltrim($query), 'UPDATE commercial_entitlement')) {
            return new Uc117ClaimCasStatement($this, 'claim', $query);
        }
        if (str_starts_with(ltrim($query), 'INSERT INTO commercial_entitlement_event')) {
            return new Uc117ClaimCasStatement($this, 'event', $query);
        }
        throw new LogicException('Unexpected mutation in CAS fixture');
    }
}
final class Uc117ClaimCasStatement extends PDOStatement
{
    public array $params = [];
    public function __construct(private Uc117ClaimCasPDO $db, private string $kind, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if ($this->kind === 'lookup') {
            if (count($this->params) !== 1 || !is_string($this->params[0])) {
                throw new LogicException('GIFT lookup must use single code hash');
            }
        } elseif ($this->kind === 'claim') {
            $this->db->writes++;
            $this->db->updateParams = $this->params;
            if (!$this->db->active
                || !str_contains($this->sql, 'CODE_HASH = ?')
                || !str_contains($this->sql, 'ENTITLEMENT_TYPE = ?')
                || !str_contains($this->sql, 'EXPIRES_AT > UTC_TIMESTAMP()')
                || count($this->params) !== 6) {
                throw new LogicException('Unsafe GIFT holder update contract');
            }
        } elseif ($this->kind === 'event') {
            $this->db->writes++;
            $this->db->eventParams = $this->params;
            if (!$this->db->active || count($this->params) !== 14) {
                throw new LogicException('Unsafe GIFT claim event contract');
            }
        }
        return true;
    }
    public function rowCount(): int
    {
        return $this->kind === 'claim' && $this->db->changedAtUpdate ? 0 : 1;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        return $this->kind === 'lookup' ? $this->db->row : false;
    }
}
$repo = new CommercialEntitlementRepository(new UuidGenerator());
$hash = hash('sha256', 'UC117-SYNTHETIC-GIFT');
$id = '00000000-0000-4000-8000-000000000001';
$unclaimed = CommercialEntitlementRepository::unclaimedGiftHolderKey($hash);
$base = [
    'UUID_ENTITLEMENT'=>$id, 'ENTITLEMENT_TYPE'=>'GIFT',
    'CODE_HASH'=>$hash, 'HOLDER_PARTY_KEY'=>$unclaimed,
    'STATUS'=>'ACTIVE', 'EXPIRES_AT'=>null,
];
$passed=0;
$assert = static function (bool $condition, string $name) use (&$passed): void {
    if (!$condition) { throw new RuntimeException('FAIL '.$name); }
    $passed++; echo "PASS $name\n";
};
$expect = static function (callable $run, string $name, int $code) use ($assert): void {
    try { $run(); }
    catch (Throwable $error) {
        $ok = $code === 409
            ? $error instanceof SifException && $error->getCode() === 409
            : ($code === 422
                ? $error instanceof SifException && $error->getCode() === 422
                : $error instanceof LogicException
                    && $error->getMessage() === 'GIFT_ENTITLEMENT_TRANSACTION_REQUIRED');
        $assert($ok, $name);
        return;
    }
    throw new RuntimeException('Forbidden GIFT state accepted: '.$name);
};
$db = new Uc117ClaimCasPDO();
$db->row = $base;
$expect(static fn()=> $repo->findByCodeHash($db,$hash,true),
    'locked lookup requires active transaction', 0);
$assert(count($db->sql) === 0, 'no SQL executed on rejected lock');
$assert($repo->findByCodeHash($db,$hash,false) === $base,
    'read-only preview lookup permitted without transaction');
$assert(!str_contains($db->sql[0], 'FOR UPDATE'), 'preview does not request lock');
$db->active = true;
$assert($repo->findByCodeHash($db,$hash,true) === $base,
    'lock lookup permitted inside transaction');
$assert(str_contains($db->sql[1], 'FOR UPDATE'), 'transactional lookup requests lock');

$corrupt = array_replace($base,['CODE_HASH'=>hash('sha256', 'DIFFERENT')]);
$expect(static fn()=> $repo->claimGiftHolder($db,$corrupt,$hash,'synthetic-holder',
    'corr','tester','synthetic-claim-key'),'mismatched CODE_HASH rejected before UPDATE',409);
$assert($db->writes === 0,'mismatched CODE_HASH has no side effects');
$expect(static fn()=> $repo->claimGiftHolder($db,$base,'invalid','synthetic-holder',
    'corr','tester','synthetic-claim-key'),'invalid code hash rejected',422);
$assert($db->writes === 0,'invalid input has no side effects');
$db->active = false;
$expect(static fn()=> $repo->claimGiftHolder($db,$base,$hash,'synthetic-holder',
    'corr','tester','synthetic-claim-key'),'new claim requires transaction',0);
$assert($db->writes === 0,'untransactional claim has no side effects');

$db->active = true;
$db->changedAtUpdate = true;
$expect(static fn()=> $repo->claimGiftHolder($db,$base,$hash,'synthetic-holder',
    'corr','tester','synthetic-claim-key'),'concurrent CODE_HASH/holder update denied',409);
$assert($db->writes === 1 && $db->eventParams === [],'failed CAS never appends event');
$db->writes=0;
$db->changedAtUpdate=false;
$result=$repo->claimGiftHolder($db,$base,$hash,'synthetic-holder',
    'corr','tester','synthetic-claim-key');
$assert($result === ['holder_party_key'=>'synthetic-holder','reused'=>false],
    'correct claim transitions once');
$assert($db->writes === 2, 'exactly one UPDATE and one append-only event');
$assert($db->updateParams === ['synthetic-holder',$id,$unclaimed,'ACTIVE',$hash,'GIFT'],
    'UPDATE binds canonical hash and GIFT type explicitly');
$assert($db->eventParams[1] === $id
    && $db->eventParams[2] === 'CLAIM'
    && $db->eventParams[3] === 'SUCCESS'
    && $db->eventParams[11] === 'UC018_CLAIM_HOLDER',
    'immutable CLAIM event has correct identity and reason');
$changes=json_decode((string) $db->eventParams[12],true,512,JSON_THROW_ON_ERROR);
$assert($changes['previous_holder_state'] === 'UNCLAIMED'
    && $changes['holder_key_hash'] === hash('sha256','synthetic-holder'),
    'CLAIM persists only hashed holder snapshot');
echo "UC117 GIFT canonical claim CAS: $passed PASS (strict PDO double; no DB).\n";
