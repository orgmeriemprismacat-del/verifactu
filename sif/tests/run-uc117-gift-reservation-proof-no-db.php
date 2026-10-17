<?php
declare(strict_types=1);
/**
 * UC-117 exact GIFT repository proof: a reservation cannot be consumed
 * without the same committed RESERVE event. Runs without any DB driver.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

final class Uc117ReserveProofPDO extends PDO {
    public bool $active = true;
    public int $affected = 1;
    public int $writes = 0;
    public array $eventRows = [];
    public array $queries = [];
    public array $lastUpdate = [];
    public array $lastAppend = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $sql, array $options = []): PDOStatement|false {
        $this->queries[] = $sql;
        if (str_contains($sql, 'SELECT * FROM commercial_entitlement_event')) {
            if (!str_contains($sql, 'LIMIT 2 FOR UPDATE')) {
                throw new LogicException('Reservation evidence needs a locked two-row read');
            }
            return new Uc117ReserveProofStatement($this,'read',$sql);
        }
        if (str_starts_with(ltrim($sql),'UPDATE commercial_entitlement')) {
            return new Uc117ReserveProofStatement($this,'update',$sql);
        }
        if (str_starts_with(ltrim($sql),'INSERT INTO commercial_entitlement_event')) {
            return new Uc117ReserveProofStatement($this,'append',$sql);
        }
        throw new LogicException('Unexpected SQL in reservation proof test');
    }
}
final class Uc117ReserveProofStatement extends PDOStatement {
    public array $params = [];
    public array $rows = [];
    public function __construct(private Uc117ReserveProofPDO $db, private string $kind,
        private string $sql) {}
    public function execute(?array $params = null): bool {
        $this->params = $params ?? [];
        if ($this->kind === 'read') {
            if (count($this->params) !== 3) throw new LogicException('Proof must bind three identifiers');
            $this->rows = array_values(array_filter($this->db->eventRows,fn(array $row):bool=>
                ($row['UUID_ENTITLEMENT']??'') === $this->params[0]
                && ($row['ACTION']??'') === $this->params[1]
                && ($row['CAUSATION_ID']??'') === $this->params[2]
            ));
        }
        if ($this->kind === 'update') {
            $this->db->writes++;
            $this->db->lastUpdate = $this->params;
            if (!$this->db->active || count($this->params) !== 4
                || !str_contains($this->sql, "STATUS = 'RESERVED'")
                || !str_contains($this->sql,'EXPIRES_AT > UTC_TIMESTAMP()')) {
                throw new LogicException('Unsafe GIFT consumption UPDATE');
            }
        }
        if ($this->kind === 'append') {
            $this->db->writes++;
            $this->db->lastAppend = $this->params;
            if (!$this->db->active || count($this->params) !== 14) {
                throw new LogicException('Unsafe GIFT consumption event');
            }
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function rowCount(): int { return $this->kind==='update' ? $this->db->affected : 1; }
}
$repo=new CommercialEntitlementRepository(new UuidGenerator());
$now=new DateTimeImmutable('2026-10-17 12:00:00',new DateTimeZone('UTC'));
$uuid='00000000-0000-4000-8000-000000000001';
$destination='00000000-0000-4000-8000-000000000002';
$idempotency='synthetic-reservation';
$entitlement=[
    'UUID_ENTITLEMENT'=>$uuid,
    'ENTITLEMENT_TYPE'=>'GIFT',
    'STATUS'=>'RESERVED',
    'RESERVED_AT'=>'2026-10-17 11:50:00',
    'EXPIRES_AT'=>'2027-11-17 23:59:59',
];
$proof=[
    'UUID_ENTITLEMENT'=>$uuid,'ACTION'=>'RESERVE','RESULT'=>'SUCCESS',
    'FROM_STATUS'=>'ACTIVE','TO_STATUS'=>'RESERVED',
    'UUID_OPERATION'=>null,'CAUSATION_ID'=>$idempotency,
];
$pass=0;
$assert=static function(bool $condition,string $label)use(&$pass):void{
    if(!$condition)throw new RuntimeException('FAIL: '.$label);
    $pass++; echo "PASS $label\n";
};
$deny=static function(Uc117ReserveProofPDO $db,array $value,string $key,string $label,
    ?DateTimeImmutable $time=null)use($repo,$destination,$assert):void{
    try {$repo->consume($db,$value,$destination,'corr','test-actor',$key,$time);
        throw new RuntimeException('Accepted forbidden gift consumption');}
    catch(SifException $e){$assert($e->getCode()===409,$label);}
    $assert($db->writes===0,$label.' had no DML');
};
$db=new Uc117ReserveProofPDO();
$deny($db,$entitlement,$idempotency,'missing original RESERVE');
$db->eventRows=[$proof];
$deny($db,$entitlement,'different-reservation','wrong reservation idempotency');
$db->eventRows=[array_replace($proof,['RESULT'=>'FAILED'])];
$deny($db,$entitlement,$idempotency,'failed original RESERVE');
$db->eventRows=[array_replace($proof,['FROM_STATUS'=>'CONSUMED'])];
$deny($db,$entitlement,$idempotency,'RESERVE impossible source state');
$db->eventRows=[array_replace($proof,['UUID_OPERATION'=>$destination])];
$deny($db,$entitlement,$idempotency,'RESERVE unexpectedly bound to operation');
$db->eventRows=[$proof,$proof];
$deny($db,$entitlement,$idempotency,'duplicate original RESERVE events');
$db->eventRows=[$proof];
$deny($db,array_replace($entitlement,['EXPIRES_AT'=>'2026-10-17 11:59:59']),
    $idempotency,'expired reserved right',$now);
$deny($db,array_replace($entitlement,['RESERVED_AT'=>null]),
    $idempotency,'reservation missing timestamp');
$deny($db,array_replace($entitlement,['ENTITLEMENT_TYPE'=>'PROMO']),
    $idempotency,'non gift right');
$db->active=false;
try {$repo->consume($db,$entitlement,$destination,'corr','test-actor',$idempotency,$now);
    throw new RuntimeException('Untransactional GIFT consume accepted');
} catch(LogicException $e) {
    $assert($e->getMessage()==='GIFT_ENTITLEMENT_TRANSACTION_REQUIRED','consume requires transaction');
}
$assert($db->writes===0,'rejected untransactional consume did not write');
$db->active=true;
$db->affected=0;
try {$repo->consume($db,$entitlement,$destination,'corr','test-actor',$idempotency,$now);
    throw new RuntimeException('Stale consumption CAS was accepted');
} catch(SifException $e){$assert($e->getCode()===409,'stale consumption CAS rejected');}
$assert($db->writes===1 && $db->lastAppend===[],
    'stale consumption never appends event');
$db->writes=0;$db->affected=1;
$result=$repo->consume($db,$entitlement,$destination,'corr','test-actor',$idempotency,$now);
$assert($result === ['status'=>'CONSUMED','reused'=>false,'uuid_operation'=>$destination],
    'valid reserved entitlement consumed');
$assert($db->writes===2,'valid consumption updates status and appends event once');
$assert($db->lastUpdate === [$destination,'2026-10-17 12:00:00',$uuid],
    'consumption UPDATE binds operation and entitlement');
$assert($db->lastAppend[1]===$uuid
    && $db->lastAppend[2]==='CONSUME'
    && $db->lastAppend[3]==='SUCCESS'
    && $db->lastAppend[6]===$destination
    && $db->lastAppend[10]===$idempotency,
    'CONSUME event binds original reservation identity');
echo 'UC117 GIFT RESERVE→CONSUME proof: '.$pass." PASS (real repo, PDO double).\n";
