<?php

declare(strict_types=1);

/**
 * Run using: php -n web/tests/uc111_jasom_stage_outbox_fake_mysqli.php
 * Real helper methods against fake mysqli statements. NO actual database.
 */
if (class_exists('mysqli', false)) {
    fwrite(STDERR, "UC111 fake outbox tests require php -n; zero tests executed.\n");
    exit(2);
}

final class FakeUc111Statement
{
    public int $num_rows;
    public int $affected_rows;
    public array $inputs = [];
    public bool $closed = false;
    private array $outputs = [];
    private int $cursor = 0;
    public function __construct(private array $plan)
    {
        $this->num_rows = count($plan['rows'] ?? []);
        $this->affected_rows = $plan['affected'] ?? 0;
    }
    public function bind_param(string $types, &...$values): bool
    {
        $this->inputs = ['types'=>$types,'values'=>$values];
        return $this->plan['bind_ok'] ?? true;
    }
    public function execute(): bool { return $this->plan['execute_ok'] ?? true; }
    public function store_result(): bool { return $this->plan['store_ok'] ?? true; }
    public function bind_result(&...$targets): bool
    {
        foreach ($targets as &$target) $this->outputs[] = &$target;
        return $this->plan['bind_result_ok'] ?? true;
    }
    public function fetch(): ?bool
    {
        if ($this->plan['fetch_error'] ?? false) return false;
        if (!isset($this->plan['rows'][$this->cursor])) return null;
        foreach ($this->plan['rows'][$this->cursor++] as $i=>$value) $this->outputs[$i] = $value;
        return true;
    }
    public function close(): void { $this->closed = true; }
}
if (!class_exists('mysqli', false)) {
class mysqli
{
    public array $statements = [];
    public array $sql = [];
    public function __construct(private array $plans) {}
    public function prepare(string $sql): FakeUc111Statement|false
    {
        $plan = array_shift($this->plans);
        if (!is_array($plan)) throw new LogicException('Unexpected SQL in UC111 fake');
        $this->sql[] = $sql;
        // Only the claim's post-CAS source read needs the freshly generated
        // token. Keep it in-memory; no real mysqli connection is opened.
        if (($plan['claimed_source'] ?? false) === true) {
            $prior = $this->statements[count($this->statements)-1] ?? null;
            $token = $prior?->inputs['values'][0] ?? null;
            if (!is_string($token)) throw new LogicException('Missing simulated claim token');
            $row = $plan['row'];
            $row[4] = 'PROCESSING';
            $row[5] = $token;
            $row[7] = 1;
            foreach (($plan['override'] ?? []) as $index => $value) $row[$index] = $value;
            $plan = ['rows'=>[$row]];
        }
        if (($plan['prepare_ok'] ?? true) === false) return false;
        $stmt = new FakeUc111Statement($plan);
        $this->statements[] = $stmt;
        return $stmt;
    }
}
}

require dirname(__DIR__) . '/app/inc/Uc111JasomStageOutbox.php';
$passed = 0;
function uc111Check(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('UC111 fake failure: ' . $label);
    $passed++;
}
function uc111Throws(callable $action, string $message): void
{
    global $passed;
    try { $action(); }
    catch (RuntimeException $error) {
        if ($error->getMessage() !== $message) throw $error;
        $passed++; return;
    }
    throw new RuntimeException('UC111 fake expected error: ' . $message);
}
$indexes = [
    ['uq_web_sif_outbox_idempotency', 0, 1, 'IDEMPOTENCY_KEY', null],
    ['uq_web_sif_outbox_uuid', 0, 1, 'REQUEST_UUID', null],
    ['PRIMARY', 0, 1, 'ID', null],
];
$plan = static fn (array $tables = [['web_sif_integration_outbox','InnoDB']], ?array $keys = null): array => [
    ['rows'=>$tables], ['rows'=>$keys ?? $indexes], ['rows'=>[]],
];
$db = new mysqli($plan());
Uc111JasomStageOutbox::assertReady($db);
uc111Check(count($db->sql) === 3, 'three schema probes');
uc111Check(str_contains($db->sql[1], 'STATISTICS'), 'unique metadata inspected');
uc111Check(str_contains($db->sql[2], 'LIMIT 0'), 'column shape inspected');
// Preflight must cover the post-COMMIT worker columns, not just enqueue().
foreach (['ATTEMPTS','NEXT_ATTEMPT_AT','CLAIM_TOKEN','ACK_RESOURCE_UUID',
          'LAST_ERROR_CODE','CREATED_AT','UPDATED_AT'] as $column) {
    uc111Check(str_contains($db->sql[2], $column), 'runtime column ' . $column);
}
uc111Check(array_reduce($db->statements, static fn(bool $ok, FakeUc111Statement $s):bool => $ok && $s->closed, true), 'all statements closed');
foreach ([[],[['web_sif_integration_outbox','MyISAM']], [['web_sif_integration_outbox','InnoDB'],['web_sif_integration_outbox','InnoDB']]] as $tables) {
    uc111Throws(static fn() => Uc111JasomStageOutbox::assertReady(new mysqli($plan($tables))), 'UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
}
foreach ([['prepare_ok'=>false],['execute_ok'=>false],['store_ok'=>false],['bind_result_ok'=>false]] as $fault) {
    uc111Throws(static fn() => Uc111JasomStageOutbox::assertReady(new mysqli([$fault+['rows'=>[['web_sif_integration_outbox','InnoDB']]]])), 'UC111_STAGE_OUTBOX_SCHEMA_REQUIRED');
}
foreach ([
    [['PRIMARY',0,1,'ID',null]],
    [['uuid',0,1,'REQUEST_UUID',null],['idempotency',1,1,'IDEMPOTENCY_KEY',null]],
    [['uuid',0,1,'REQUEST_UUID',null],['idempotency',0,1,'IDEMPOTENCY_KEY',24]],
    [['uuid',0,1,'REQUEST_UUID',null],['idempotency',0,1,'IDEMPOTENCY_KEY',null],['idempotency',0,2,'SOURCE_ID',null]],
] as $keys) {
    $input = [];
    foreach ($keys as [$index,$nonUnique,$seq,$col,$prefix]) $input[$index][] = [$nonUnique,$seq,$col,$prefix];
    uc111Throws(static fn()=>Uc111JasomStageOutbox::assertUniqueIndexes($input), 'UC111_STAGE_OUTBOX_UNIQUE_REQUIRED');
}
$valid = ['uuid'=>[[0,1,'REQUEST_UUID',null]], 'idem'=>[[0,1,'IDEMPOTENCY_KEY',null]]];
Uc111JasomStageOutbox::assertUniqueIndexes($valid);
$passed++;
uc111Check(Uc111JasomStageOutbox::idempotencyKey(1) === 'UC111|JASOM|INSCRIPCIO:1', 'key stable');
uc111Throws(static fn()=>Uc111JasomStageOutbox::idempotencyKey(0), 'UC111_STAGE_OUTBOX_ID_INVALID');
uc111Throws(static fn()=>Uc111JasomStageOutbox::enqueue(new mysqli([]),1,0), 'UC111_STAGE_OUTBOX_ID_INVALID');
foreach ([1,2] as $n) {
    $db=new mysqli([['affected'=>1]]);
    Uc111JasomStageOutbox::enqueue($db,$n,90);
    $params=$db->statements[0]->inputs;
    uc111Check($params['types'] === 'sssssss', 'typed insert');
    uc111Check($params['values'][6] === null, 'legacy technical intent does not invent a price');
    uc111Check($params['values'][1] === 'INSCRIPCIO', 'source kind');
    uc111Check($params['values'][2] === (string)$n, 'source id');
    uc111Check($params['values'][3] === 'NOVICE_JASOM_STAGE_REQUESTED', 'event');
    uc111Check($params['values'][4] === Uc111JasomStageOutbox::idempotencyKey($n), 'idempotency');
    uc111Check((bool)preg_match('/^[a-f0-9]{64}$/D',$params['values'][5]),'digest format');
    uc111Check((bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$params['values'][0]),'uuid4 format');
    uc111Check($db->statements[0]->closed, 'insert closed');
}
foreach ([['affected'=>0],['affected'=>2],['execute_ok'=>false],['bind_ok'=>false],['prepare_ok'=>false]] as $fault) {
    $db=new mysqli([$fault]);
    uc111Throws(static fn()=>Uc111JasomStageOutbox::enqueue($db,22,42), 'UC111_STAGE_OUTBOX_WRITE_FAILED');
    if ($db->statements !== []) uc111Check($db->statements[0]->closed,'failure closed');
}
// Replay: a UC107 receipt can only be reused if the same JASOM academic
// origin, technical intent and complete processing state still coexist.
$replayDigest = hash('sha256', 'uc111:stage-intent:v1|34|90');
$uuid='a981d09c-f820-4f54-93aa-e33a17ab2012';
$claimToken='b981d09c-f820-4f54-93aa-e33a17ab2014';
$baseRow = [
    'SOURCE_KIND'=>'INSCRIPCIO',
    'SOURCE_ID'=>'34',
    'EVENT_KIND'=>'NOVICE_JASOM_STAGE_REQUESTED',
    'STATUS'=>'PENDING',
    'ACK_RESOURCE_UUID'=>null,
    'CLAIM_TOKEN'=>null,
    'ATTEMPTS'=>0,
    'SNAPSHOT_SHA256'=>$replayDigest,
    'COURSE'=>'JASOM',
    'IDPAG'=>90,
    'ENROLLMENT_STATUS'=>'0',
    'NOVICE_STATUS'=>'0',
    'RECEIPT_CHANNEL'=>'CURS',
    'RECEIPT_STATUS'=>'COMMITTED',
    'RECEIPT_IDPAG'=>90,
];
$replayColumns = array_keys($baseRow);
$replaySelectRow = static function (array $row) use ($replayColumns): array {
    return array_map(static fn(string $name): mixed => $row[$name], $replayColumns);
};
$validStates=[
    ['STATUS'=>'PENDING','ACK_RESOURCE_UUID'=>null,'CLAIM_TOKEN'=>null,'ATTEMPTS'=>0],
    ['STATUS'=>'PENDING','ACK_RESOURCE_UUID'=>null,'CLAIM_TOKEN'=>null,'ATTEMPTS'=>'3'],
    ['STATUS'=>'PROCESSING','ACK_RESOURCE_UUID'=>null,'CLAIM_TOKEN'=>$claimToken,'ATTEMPTS'=>'1'],
    ['STATUS'=>'ACKNOWLEDGED','ACK_RESOURCE_UUID'=>$uuid,'CLAIM_TOKEN'=>null,'ATTEMPTS'=>5],
];
foreach($validStates as $case) {
    Uc111JasomStageOutbox::assertReplayRow(array_replace($baseRow,$case),34);
    ++$passed;
}
// A previous secretary decision (0 -> 1/2) doesn't retroactively invalidate
// an academic UC107 receipt; it is not an authority to grant promotional value.
foreach ([0,1,2,'0','1','2'] as $novice) {
    Uc111JasomStageOutbox::assertReplayRow(array_replace(
        $baseRow,['NOVICE_STATUS'=>$novice]),34);
    ++$passed;
}
$invalidStates=[
    ['SOURCE_KIND'=>'OTHER'],
    ['SOURCE_ID'=>34],['SOURCE_ID'=>'35'],
    ['EVENT_KIND'=>'OTHER'],['COURSE'=>'OTHER'],
    ['ENROLLMENT_STATUS'=>2],['ENROLLMENT_STATUS'=>'2'],
    ['NOVICE_STATUS'=>'1junk'],['NOVICE_STATUS'=>true],['NOVICE_STATUS'=>3],
    ['NOVICE_STATUS'=>null],
    ['RECEIPT_CHANNEL'=>'TALLER'],['RECEIPT_STATUS'=>'STARTED'],
    ['IDPAG'=>0],['IDPAG'=>'090'],['IDPAG'=>'90.0'],['IDPAG'=>90.0],
    ['RECEIPT_IDPAG'=>91],['RECEIPT_IDPAG'=>'090'],
    ['SNAPSHOT_SHA256'=>str_repeat('a',64)],
    ['SNAPSHOT_SHA256'=>null],
    ['STATUS'=>'FAILED'],['STATUS'=>'REVIEW_REQUIRED'],['STATUS'=>'UNKNOWN'],
    ['STATUS'=>'PENDING','ACK_RESOURCE_UUID'=>$uuid],
    ['STATUS'=>'PENDING','CLAIM_TOKEN'=>$claimToken],
    ['STATUS'=>'PENDING','ATTEMPTS'=>5],
    ['STATUS'=>'PENDING','ATTEMPTS'=>-1],
    ['STATUS'=>'PENDING','ATTEMPTS'=>'1junk'],
    ['STATUS'=>'PROCESSING','CLAIM_TOKEN'=>null,'ATTEMPTS'=>1],
    ['STATUS'=>'PROCESSING','CLAIM_TOKEN'=>'not-a-token','ATTEMPTS'=>1],
    ['STATUS'=>'PROCESSING','CLAIM_TOKEN'=>$claimToken,'ATTEMPTS'=>0],
    ['STATUS'=>'PROCESSING','CLAIM_TOKEN'=>$claimToken,'ATTEMPTS'=>6],
    ['STATUS'=>'PROCESSING','CLAIM_TOKEN'=>$claimToken,'ATTEMPTS'=>1,'ACK_RESOURCE_UUID'=>$uuid],
    ['STATUS'=>'ACKNOWLEDGED','ACK_RESOURCE_UUID'=>null,'ATTEMPTS'=>1],
    ['STATUS'=>'ACKNOWLEDGED','ACK_RESOURCE_UUID'=>'not-a-uuid','ATTEMPTS'=>1],
    ['STATUS'=>'ACKNOWLEDGED','ACK_RESOURCE_UUID'=>$uuid,'CLAIM_TOKEN'=>$claimToken,'ATTEMPTS'=>1],
    ['STATUS'=>'ACKNOWLEDGED','ACK_RESOURCE_UUID'=>$uuid,'ATTEMPTS'=>0],
    ['STATUS'=>'ACKNOWLEDGED','ACK_RESOURCE_UUID'=>'a981d09c-f820-1f54-93aa-e33a17ab2012','ATTEMPTS'=>1],
];
foreach ($invalidStates as $delta) {
    uc111Throws(
        static fn() => Uc111JasomStageOutbox::assertReplayRow(array_replace($baseRow,$delta),34),
        'UC111_STAGE_OUTBOX_REVIEW_REQUIRED'
    );
}
foreach ([$baseRow,
          array_replace($baseRow,['STATUS'=>'PROCESSING','CLAIM_TOKEN'=>$claimToken,'ATTEMPTS'=>1]),
          array_replace($baseRow,['STATUS'=>'ACKNOWLEDGED','ACK_RESOURCE_UUID'=>$uuid,'ATTEMPTS'=>1]),
         ] as $row) {
    $db=new mysqli([['rows'=>[$replaySelectRow($row)]]]);
    Uc111JasomStageOutbox::assertReplayQueued($db,34);
    uc111Check($db->statements[0]->closed,'replay closes statement');
    uc111Check($db->statements[0]->inputs['types']==='is','replay bind ID and key');
    uc111Check($db->statements[0]->inputs['values'] === [34,'UC111|JASOM|INSCRIPCIO:34'],
        'replay params verified');
    uc111Check(str_contains($db->sql[0],'JOIN inscripcions i'), 'replay has academic source');
    uc111Check(str_contains($db->sql[0],'JOIN recent_titulat r'), 'replay has novice state');
    uc111Check(str_contains($db->sql[0],'uc107_enrollment_receipt'), 'replay has committed receipt');
    uc111Check(str_contains($db->sql[0],"UPPER(t.ENGINE)='INNODB'"), 'replay requires InnoDB');
}
foreach ([[],
          [$replaySelectRow($baseRow),$replaySelectRow($baseRow)],
          [$replaySelectRow(array_replace($baseRow,['NOVICE_STATUS'=>'1junk']))],
          [$replaySelectRow(array_replace($baseRow,['RECEIPT_IDPAG'=>91]))],
          [$replaySelectRow(array_replace($baseRow,['SNAPSHOT_SHA256'=>str_repeat('b',64)]))],
         ] as $rows) {
    uc111Throws(
        static fn()=>Uc111JasomStageOutbox::assertReplayQueued(new mysqli([['rows'=>$rows]]),34),
        'UC111_STAGE_OUTBOX_REVIEW_REQUIRED'
    );
}
foreach ([['prepare_ok'=>false],['bind_ok'=>false],['execute_ok'=>false],
          ['store_ok'=>false],['bind_result_ok'=>false],['fetch_error'=>true]] as $fault) {
    uc111Throws(
        static fn()=>Uc111JasomStageOutbox::assertReplayQueued(
            new mysqli([$fault+['rows'=>[$replaySelectRow($baseRow)]]]),34),
        'UC111_STAGE_OUTBOX_REVIEW_REQUIRED'
    );
}
echo "UC111 staging outbox fake mysqli: {$passed} PASS / 0 FAIL (no DB, HTTP or SMTP).\n";
