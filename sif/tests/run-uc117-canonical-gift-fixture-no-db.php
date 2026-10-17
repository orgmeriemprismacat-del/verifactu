<?php

declare(strict_types=1);

/**
 * Run the actual test-only canonical GIFT event seeder with the real
 * appendEvent() repository method and a strict synthetic PDO double.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\CanonicalGiftEventFixture;

final class Uc117GiftFixturePdo extends PDO
{
    public bool $active = false;
    public int $started = 0;
    public int $committed = 0;
    public int $rolledBack = 0;
    public int $failAt = 0;
    public array $events = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool {
        if ($this->active) throw new LogicException('Nested transaction forbidden');
        $this->active=true; $this->started++; return true;
    }
    public function commit(): bool {
        if (!$this->active) throw new LogicException('No transaction to commit');
        $this->active=false; $this->committed++; return true;
    }
    public function rollBack(): bool {
        if (!$this->active) throw new LogicException('No transaction to roll back');
        $this->active=false; $this->rolledBack++; return true;
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        if (str_starts_with(ltrim($query), 'INSERT INTO commercial_entitlement_event')) {
            if (!$this->active) throw new LogicException('Untransactional fixture INSERT');
            return new Uc117GiftFixtureStmt($this, 'insert');
        }
        if (preg_match("/^DELETE FROM commercial_entitlement_event\\s+WHERE ACTION = 'CLAIM' AND UUID_ENTITLEMENT = \\?$/D", trim($query))) {
            return new Uc117GiftFixtureStmt($this, 'delete');
        }
        throw new LogicException('Fixture SQL not permitted');
    }
    public function exec(string $statement): int|false
    {
        throw new LogicException('Never issue broad event deletions in UC117 fixtures');
    }
}
final class Uc117GiftFixtureStmt extends PDOStatement
{
    public function __construct(private Uc117GiftFixturePdo $db, private string $kind) {}
    public function execute(?array $params=null): bool
    {
        if ($this->kind === 'delete') {
            if (count($params ?? []) !== 1 || !is_string($params[0])) {
                throw new LogicException('CLAIM reset requires one target entitlement');
            }
            $this->db->events = array_values(array_filter($this->db->events,
                static fn(array $event): bool => !(
                    $event[2] === 'CLAIM' && $event[1] === $params[0]
                )));
            return true;
        }
        if (!$this->db->active || count($params ?? [])!==14) {
            throw new LogicException('Incomplete or untransactional appendEvent');
        }
        if ($this->db->failAt>0 && count($this->db->events)+1===$this->db->failAt) {
            throw new RuntimeException('Synthetic second append failed');
        }
        $this->db->events[]=$params;
        return true;
    }
}
$id='00000000-0000-4000-8000-000000000001';
$origin='00000000-0000-4000-8000-000000000002';
$hash=hash('sha256','UC117-CANONICAL-GIFT');
$cause='GIFT|ENTITLEMENT|REGAL:500';
$issued='2026-10-17 08:00:00';
$holder='student:synthetic';
$passed=0;
$check=static function(bool $ok,string $label)use(&$passed):void{
    if(!$ok)throw new RuntimeException('FAIL '.$label);
    $passed++; echo "PASS $label\n";
};

$db=new Uc117GiftFixturePdo();
CanonicalGiftEventFixture::seed($db,$id,$origin,$hash,$cause,$issued);
$check($db->started===1 && $db->committed===1 && !$db->active,
    'seed opens and commits exactly one owned transaction');
$check(count($db->events)===1 && $db->events[0][2]==='ISSUE'
    && $db->events[0][3]==='SUCCESS' && $db->events[0][6]===$origin,
    'unclaimed gift gets exactly one ISSUE');
$changes=json_decode((string)$db->events[0][12],true,512,JSON_THROW_ON_ERROR);
$check($db->events[0][10]===$cause && $db->events[0][13]===$issued
    && $changes['code_hash']===$hash && $changes['holder_state']==='UNCLAIMED',
    'ISSUE event preserves original code hash and immutable cause');
$db->events=[];
CanonicalGiftEventFixture::seed($db,$id,$origin,$hash,$cause,$issued,$holder);
$check(count($db->events)===2 && $db->events[0][2]==='ISSUE'
    && $db->events[1][2]==='CLAIM',
    'claimed gift gets ISSUE then exactly one CLAIM');
$claim=json_decode((string)$db->events[1][12],true,512,JSON_THROW_ON_ERROR);
$check($db->events[1][4]==='ACTIVE' && $db->events[1][5]==='ACTIVE'
    && $db->events[1][6]===null
    && $claim['previous_holder_state']==='UNCLAIMED'
    && $claim['holder_key_hash']===hash('sha256',$holder),
    'CLAIM remains non-commercial and hashes holder without disclosure');
$check($db->events[0][7]==='SYSTEM' && $db->events[1][7]==='SYSTEM',
    'synthetic events use issuer-compatible system actor');
$db->events[] = array_replace($db->events[1], [1=>'00000000-0000-4000-8000-000000000099']);
CanonicalGiftEventFixture::resetToUnclaimed($db,$id);
$check(count($db->events)===2 && $db->events[0][2]==='ISSUE'
    && $db->events[1][2]==='CLAIM'
    && $db->events[1][1]==='00000000-0000-4000-8000-000000000099',
    'scoped synthetic rewind preserves unrelated GIFT claims');
try {
    CanonicalGiftEventFixture::resetToUnclaimed($db, 'bad-uuid');
    throw new RuntimeException('Invalid fixture UUID accepted');
} catch (InvalidArgumentException $error) {
    $check($error->getMessage()==='UC117_TEST_ENTITLEMENT_UUID_INVALID',
        'synthetic rewind rejects invalid entitlement IDs');
}

$db->events=[]; $db->failAt=2;
try {
    CanonicalGiftEventFixture::seed($db,$id,$origin,$hash,$cause,$issued,$holder);
    throw new RuntimeException('Accepted failed append');
} catch (RuntimeException $error) {
    $check($error->getMessage()==='Synthetic second append failed'
        && !$db->active && $db->rolledBack===1,
        'failed append rolls back owned transaction');
}
$db->failAt=0; $db->events=[]; $db->active=true;
CanonicalGiftEventFixture::seed($db,$id,$origin,$hash,$cause,$issued);
$check($db->active && count($db->events)===1,
    'fixture preserves transaction ownership when caller already owns it');
$db->active=false;

echo "UC117 canonical GIFT ledger fixture: $passed PASS (PDO double, no MySQL).\n";
