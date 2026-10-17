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
        if (!$this->active || !str_starts_with(ltrim($query),'INSERT INTO commercial_entitlement_event')) {
            throw new LogicException('Unexpected or untransactional fixture SQL');
        }
        return new Uc117GiftFixtureStmt($this);
    }
    public function exec(string $statement): int|false
    {
        if (trim($statement) !== "DELETE FROM commercial_entitlement_event WHERE ACTION = 'CLAIM'") {
            throw new LogicException('Dangerous fixture DML refused');
        }
        $old = count($this->events);
        $this->events = array_values(array_filter($this->events,
            static fn(array $event) => $event[2] !== 'CLAIM'));
        return $old-count($this->events);
    }
}
final class Uc117GiftFixtureStmt extends PDOStatement
{
    public function __construct(private Uc117GiftFixturePdo $db) {}
    public function execute(?array $params=null): bool
    {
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
CanonicalGiftEventFixture::resetToUnclaimed($db);
$check(count($db->events)===1 && $db->events[0][2]==='ISSUE',
    'synthetic rewind only removes the CLAIM event');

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
