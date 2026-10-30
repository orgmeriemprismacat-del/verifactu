<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require __DIR__ . '/../app/inc/UC020bPendingStageRecovery.php';

final class Uc020bRecoveryFakeDb extends PDO
{
    public bool $active = false, $unsafeSession = false, $failQuery = false;
    public ?string $failReadStage = null;
    public bool $throwOnRead = false;
    public bool $throwOnSqlState = false;
    public bool $throwOnPrepare = false;
    public bool $throwOnExecute = false;
    public string $schema = 'web_dev';
    public array $sql = [];
    public array $tables = [
        ['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],
        ['TABLE_NAME'=>'uc020b_pending_enrollment_request','ENGINE'=>'InnoDB'],
    ];
    public array $keys = [
        ['TABLE_NAME'=>'uc020b_pending_enrollment_request','INDEX_NAME'=>'PRIMARY','COLUMN_NAME'=>'REQUEST_HASH','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1],
        ['TABLE_NAME'=>'uc020b_pending_enrollment_request','INDEX_NAME'=>'uq_academic','COLUMN_NAME'=>'ACADEMIC_KEY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1],
        ['TABLE_NAME'=>'uc020b_pending_enrollment_request','INDEX_NAME'=>'uq_insc','COLUMN_NAME'=>'ID_INSC','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1],
    ];
    public array $rows;
    public function __construct()
    {
        $this->rows = [self::pending(12), self::pending(15), self::pending(18)];
        $this->rows[1]['VALID_DESC'] = 1;
        $this->rows[2]['TIPUS_DESC'] = 8;
        $this->rows[2]['DISCOUNT_TYPE'] = 8;
    }
    public static function pending(int $id): array
    {
        return [
            'ID_INSC'=>$id,'REQUEST_HASH'=>str_repeat(dechex($id % 15 + 1),64),
            'DISCOUNT_TYPE'=>5,'GROSS_AMOUNT'=>'100.00','NET_AMOUNT'=>'80.00',
            'TIPUS_DESC'=>5,'VALID_DESC'=>0,'IDPAG'=>901,'PAGAMENT'=>'0.00','A_PAGAR'=>'80.00',
        ];
    }
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        if ($this->throwOnPrepare) throw new PDOException('SYNTHETIC_PRIVATE_PREPARE');
        if ($this->failQuery) { return false; }
        if (!preg_match('/^SELECT\s/i', $query)) { throw new LogicException('Read-only scanner attempted a write'); }
        return new Uc020bRecoveryFakeStmt($this, $query);
    }
}

final class Uc020bRecoveryFakeStmt extends PDOStatement
{
    private array $rows = [];
    private array $params = [];
    public function __construct(private Uc020bRecoveryFakeDb $db, private string $sql) {}
    public function bindValue(int|string $param, mixed $value, int $type=PDO::PARAM_STR): bool
    {
        if ($type !== PDO::PARAM_INT) { throw new LogicException('Expected integer cursor'); }
        $this->params[$param] = $value;
        return true;
    }
    public function execute(?array $params=null): bool
    {
        if ($this->db->throwOnExecute) throw new PDOException('SYNTHETIC_PRIVATE_EXECUTE');
        if (str_contains($this->sql, 'SELECT DATABASE()')) {
            $this->rows = [['schema_name'=>$this->db->schema,'autocommit_enabled'=>$this->db->unsafeSession?0:1]];
        } elseif (str_contains($this->sql, 'information_schema.TABLES')) {
            $this->rows = $this->db->tables;
        } elseif (str_contains($this->sql, 'information_schema.STATISTICS')) {
            $this->rows = $this->db->keys;
        } elseif (str_contains($this->sql, 'FROM uc020b_pending_enrollment_request r')) {
            $this->rows = array_values(array_filter($this->db->rows, fn(array $row): bool => $row['ID_INSC'] > $this->params[1]));
            usort($this->rows, fn(array $a,array $b):int => $a['ID_INSC'] <=> $b['ID_INSC']);
            $this->rows = array_slice($this->rows,0,$this->params[2]);
        } else { throw new LogicException('Unknown SELECT'); }
        return true;
    }
    private function stage(): string {
        if (str_contains($this->sql, 'SELECT DATABASE()')) return 'session';
        if (str_contains($this->sql, 'information_schema.TABLES')) return 'tables';
        if (str_contains($this->sql, 'information_schema.STATISTICS')) return 'indexes';
        return 'candidates';
    }
    public function errorCode(): ?string {
        if ($this->db->throwOnSqlState && $this->db->failReadStage === $this->stage()) {
            throw new PDOException('SYNTHETIC_PRIVATE_SQLSTATE_FAILURE');
        }
        return $this->db->failReadStage === $this->stage() ? 'HY000' : '00000';
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT, int $orientation=PDO::FETCH_ORI_NEXT, int $offset=0): mixed {
        if ($this->db->failReadStage === $this->stage()) {
            if ($this->db->throwOnRead) throw new PDOException('SYNTHETIC_PRIVATE_FETCH_ERROR');
            return false;
        }
        return $this->rows[0] ?? false;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array|false {
        if ($this->db->failReadStage === $this->stage()) {
            if ($this->db->throwOnRead) throw new PDOException('SYNTHETIC_PRIVATE_FETCHALL_ERROR');
            return false;
        }
        return $this->rows;
    }
}

$pass = 0; $fail = 0;
function ok(bool $condition, string $label): void
{
    global $pass,$fail;
    if ($condition) { ++$pass; echo "PASS: $label\n"; }
    else { ++$fail; fwrite(STDERR,"FAIL: $label\n"); }
}
function denied(int $code, callable $operation, string $label): void
{
    try { $operation(); ok(false,$label); }
    catch (RuntimeException $e) { ok($e->getCode()===$code,$label); }
    catch (Throwable) { ok(false,$label); }
}

$db = new Uc020bRecoveryFakeDb();
$recovery = new UC020bPendingStageRecovery($db);
$first = $recovery->scan();
ok($first['scanned']===3 && $first['skipped']===1,'3 receipts inspected, decided receipt skipped');
ok($first['last_id']===18 && count($first['candidates'])===2,'cursor and pending candidates retained');
ok(array_column($first['candidates'],'id_insc')===[12,18],'only pending IDs returned');
ok($first['candidates'][0]['request_hash']===$db->rows[0]['REQUEST_HASH'],'opaque hash unchanged');
ok(count($db->sql)===4 && !preg_grep('/\b(INSERT|UPDATE|DELETE|ALTER|LOCK)\b/i',$db->sql),'SELECT-only with no named locks or writes');
$page=$recovery->scan(12,1);
ok($page['scanned']===1 && $page['last_id']===15 && $page['skipped']===1,'bounded page includes decided receipt');
$page=$recovery->scan(15,1);
ok($page['scanned']===1 && $page['candidates'][0]['id_insc']===18,'cursor advances to remaining pending receipt');
ok($recovery->scan(18,1)['candidates']===[],'no duplicate on exhausted cursor');

$sent = 0;
$stage = static function(int $id,string $hash) use (&$sent, $db):array {
    ++$sent;
    if ($id!==12 || $hash!==$db->rows[0]['REQUEST_HASH']) { throw new LogicException('binding'); }
    return ['uuid_operation'=>'123e4567-e89b-42d3-a456-426614174000','id_insc'=>$id,'status'=>'SIF_OPERATION_STAGED','idempotency_reused'=>false,
        'payment_enabled'=>false,'sif_case_created'=>false,'fiscal_authorized'=>false];
};
$replayed=UC020bPendingStageRecovery::replay($first['candidates'][0],$stage);
ok($sent===1 && $replayed['status']==='SIF_OPERATION_STAGED','replay only delegates signed stage');
ok($replayed['payment_enabled']===false && !isset($replayed['request_hash']),'result never authorizes payment or discloses hash');
denied(409,static function() use($first){UC020bPendingStageRecovery::replay($first['candidates'][0],static fn()=>[
    'status'=>'READY_FOR_PAYMENT','uuid_operation'=>'123e4567-e89b-42d3-a456-426614174000','id_insc'=>12,'idempotency_reused'=>false,
    'payment_enabled'=>false,'sif_case_created'=>false,'fiscal_authorized'=>false]);},'reject billable stage status');
denied(409,static function() use($first){UC020bPendingStageRecovery::replay($first['candidates'][0],static fn()=>[
    'status'=>'SIF_OPERATION_STAGED','uuid_operation'=>'123e4567-e89b-42d3-a456-426614174000','id_insc'=>12,'idempotency_reused'=>false,
    'payment_enabled'=>true,'sif_case_created'=>false,'fiscal_authorized'=>false]);},'reject payment enabled reply');
denied(409,static function() use($first){UC020bPendingStageRecovery::replay($first['candidates'][0],static fn()=>[
    'status'=>'SIF_OPERATION_STAGED','uuid_operation'=>'123e4567-e89b-42d3-a456-426614174000','id_insc'=>13,'idempotency_reused'=>false,
    'payment_enabled'=>false,'sif_case_created'=>false,'fiscal_authorized'=>false]);},'reject other enrollment reply');
denied(409,static function() use($first){UC020bPendingStageRecovery::replay($first['candidates'][0],static fn()=>[
    'status'=>'SIF_OPERATION_STAGED','uuid_operation'=>'invalid','id_insc'=>12,'idempotency_reused'=>false,
    'payment_enabled'=>false,'sif_case_created'=>false,'fiscal_authorized'=>false]);},'reject malformed SIF operation id');
denied(422,static fn()=>UC020bPendingStageRecovery::replay(['id_insc'=>1,'request_hash'=>'oops'],static fn()=>[]),'invalid replay hash refused');

function probe(callable $modify, int $status,string $label):void {
    $db = new Uc020bRecoveryFakeDb();$modify($db);
    denied($status,static fn()=>(new UC020bPendingStageRecovery($db))->scan(),$label);
}
probe(static fn($d)=>$d->schema='gestio',503,'wrong physical WEB schema blocked');
probe(static fn($d)=>$d->unsafeSession=true,503,'autocommit disabled blocked');
probe(static fn($d)=>$d->active=true,409,'external transaction blocked');
probe(static fn($d)=>$d->tables[0]['ENGINE']='MyISAM',503,'legacy MyISAM blocked');
probe(static fn($d)=>$d->tables=[],503,'missing migration/tables blocked');
probe(static fn($d)=>$d->keys=[],503,'unique anti-replay keys required');
probe(static function($d){$d->keys[0]['COLUMN_NAME']='ID_INSC';},503,'composite/missing request uniqueness blocked');
probe(static fn($d)=>$d->rows[0]['IDPAG']=0,409,'missing canonical payer id blocked');
probe(static fn($d)=>$d->rows[0]['PAGAMENT']='1.00',409,'paid enrollment blocked');
probe(static fn($d)=>$d->rows[0]['TIPUS_DESC']=6,409,'category drift blocked');
probe(static fn($d)=>$d->rows[0]['NET_AMOUNT']='79.00',409,'WEB amount drift blocked');
probe(static fn($d)=>$d->rows[0]['REQUEST_HASH']='invalid',409,'corrupt receipt hash blocked');
probe(static fn($d)=>$d->rows[0]['A_PAGAR']=null,409,'missing exact price blocked');
probe(static fn($d)=>$d->rows[0]['VALID_DESC']=null,409,'orphaned enrollment blocked');
probe(static fn($d)=>$d->rows[0]['VALID_DESC']=3,409,'unknown documentary decision state blocked');
probe(static fn($d)=>$d->failQuery=true,503,'SQL failure fails closed');
probe(static fn($d)=>$d->throwOnPrepare=true,503,'PDO prepare exception is technical 503');
probe(static fn($d)=>$d->throwOnExecute=true,503,'PDO execute exception is technical 503');
probe(static function($d) { $d->failReadStage='session'; $d->throwOnSqlState=true; },503,
    'failed session SQLSTATE inspection is technical 503');
foreach (['session','tables','indexes','candidates'] as $part) {
    probe(static function($d) use($part) { $d->failReadStage=$part; },503,
        "silent PDO fetch false ($part) is unavailable");
    probe(static function($d) use($part) { $d->failReadStage=$part; $d->throwOnRead=true; },503,
        "PDO fetch exception ($part) is unavailable");
}
denied(422,static fn()=>(new UC020bPendingStageRecovery(new Uc020bRecoveryFakeDb()))->scan(-1,50),'negative cursor refused');
denied(422,static fn()=>(new UC020bPendingStageRecovery(new Uc020bRecoveryFakeDb()))->scan(0,51),'unbounded scan refused');

echo "UC020b recovery: $pass PASS / $fail FAIL\n";
exit($fail===0?0:1);
