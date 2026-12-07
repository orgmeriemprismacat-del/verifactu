<?php
declare(strict_types=1);

// Must be php -n: never access a live database in this test.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (extension_loaded('mysqli')) {
    throw new RuntimeException('Run php -n to use the synthetic mysqli');
}
final class mysqli {
    public bool $inTransaction = true;
    public string $isolation = 'REPEATABLE-READ';
    public string $clock = '2026-10-24 12:00:00';
    public array $editionRows = [['33','30','120.00','2026-01-01',null]];
    public array $tierRows = [['33','TOTS','TOTS','3','4','100.00','2026-01-01',null]];
    public bool $insertFails = false;
    public bool $schemaMissing = false;
    public bool $enrollmentExists = true;
    public int $enrollmentIdpag = 77;
    public string $enrollmentRequest = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    public string $enrollmentPayloadHash = 'ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff';
    public array $members = [
        [101, 'G01', 2026, '10', 'G', '0', '100.00'], [102, 'G01', 2026, '10', 'G', '0', '100.00'], [103, 'G01', 2026, '10', 'G', '0', '100.00'],
    ];
    public ?array $journal = null;
    public array $sql = [];
    public function prepare(string $sql): Uc091JournalFakeStmt|false {
        $this->sql[] = $sql;
        if ($this->schemaMissing && str_contains($sql, 'uc091_group_quote_snapshot')) return false;
        return new Uc091JournalFakeStmt($this, $sql);
    }
}
final class Uc091JournalFakeStmt {
    public int $affected_rows = 0;
    public int $errno = 0;
    private array $bindings = [];
    private array $bound = [];
    private array $rows = [];
    private int $offset = 0;
    public function __construct(private mysqli $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$args): bool {
        foreach ($args as &$value) $this->bindings[] =& $value;
        return true;
    }
    public function execute(): bool {
        if (str_contains($this->sql, 'FROM group_enrollment_attempts')) {
            $this->rows = $this->db->enrollmentExists
                && $this->bindings[0] === $this->db->enrollmentRequest
                ? [[$this->db->enrollmentIdpag, $this->db->enrollmentPayloadHash]] : [];
        } elseif (str_contains($this->sql, 'CURRENT_TIMESTAMP')) {
            $this->rows = [[$this->db->clock]];
        } elseif (str_contains($this->sql, 'INNER JOIN preu')) {
            $this->rows = $this->db->editionRows;
        } elseif (str_contains($this->sql, 'FROM descomptes_grup')) {
            $this->rows = $this->db->tierRows;
        } elseif (str_contains($this->sql, 'FROM inscripcions')) {
            $this->rows = $this->db->members;
        } elseif (str_contains($this->sql, 'SELECT REQUEST_KEY')) {
            $this->rows = $this->db->journal === null ? [] : [[
                $this->db->journal['request'], $this->db->journal['sha'], $this->db->journal['json']
            ]];
        } elseif (str_starts_with($this->sql, 'INSERT INTO uc091_group_quote_snapshot')) {
            if ($this->db->insertFails) throw new RuntimeException('Ambiguous or rejected SQL INSERT');
            if ($this->db->journal !== null) throw new RuntimeException('Duplicate journal record');
            if (count($this->bindings) !== 5 || $this->bindings[0] !== 77) {
                throw new RuntimeException('Wrong IDPAG or bind count');
            }
            $this->db->journal = [
                'request' => $this->bindings[1],
                'sha' => $this->bindings[2],
                'json' => $this->bindings[3],
                'acceptance_digest' => $this->bindings[4],
            ];
            $this->affected_rows = 1;
        } else throw new RuntimeException('Unexpected UC-091 SQL');
        return true;
    }
    public function bind_result(mixed &...$args): bool {
        foreach ($args as &$v) $this->bound[] =& $v;
        return true;
    }
    public function fetch(): ?bool {
        if ($this->offset >= count($this->rows)) return null;
        foreach ($this->rows[$this->offset++] as $i => $value) $this->bound[$i] = $value;
        return true;
    }
    public function close(): bool {return true;}
}

final class ConnexioBBDDSTMT {
    public function __construct(private mysqli $db) {}
    public function assertActiveGroupTransaction(mysqli $db): void {
        if ($db !== $this->db || !$db->inTransaction) {
            throw new RuntimeException('UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
        }
        if ($db->isolation !== 'REPEATABLE-READ') {
            throw new DomainException('UC091_GROUP_TRANSACTION_ISOLATION_MISMATCH');
        }
    }
}
require_once dirname(__DIR__) . '/app/inc/Uc091GroupTierQuotePolicy.php';
require_once dirname(__DIR__) . '/app/inc/Uc091GroupTierQuoteJournal.php';
require_once dirname(__DIR__) . '/app/inc/Uc091GroupTierEnrollmentBridge.php';

$rule = [[
    'ID_PREU' => 33, 'NUM_ALUMN_MIN' => 3, 'NUM_ALUMN_MAX' => 4,
    'PREU' => '100.00', 'DATAI' => '2026-01-01', 'DATAF' => null
]];
$quote = Uc091GroupTierQuotePolicy::resolve(
    33, 3, '120.00', '2026-01-01', null, $rule, '2026-10-24 12:00:00',
    ['course'=>'G01','edition'=>'10','hours'=>'30']
);
$quote['edition'] = ['course_code' => 'G01', 'year' => 2026, 'month' => '10', 'id_preu' => 33];
$quote['group_payload_sha256'] = str_repeat('f', 64);
$quote['group_quoted_snapshot_sha256'] = str_repeat('c', 64);
$sealed = Uc091GroupTierQuoteSeal::seal($quote, [101,102,103]);
$key = str_repeat('a', 32);
function uc091Stage(mysqli $db, int $idpag, string $key, array $sealed): string {
    $session='fixture-session';$secret=str_repeat('S',48);$now=1792854000;
    $token=Uc091GroupQuoteAcceptance::issue($sealed,$key,$session,$secret,$now);
    return Uc091GroupTierQuoteJournal::stageInitial(
        $db,$idpag,$key,$sealed,$token,$session,$secret,$now,
        new ConnexioBBDDSTMT($db));
}
$ok = 0; $errors = [];
$case = static function (string $name, callable $fn) use (&$ok,&$errors): void {
    try {$fn(); ++$ok;} catch (Throwable $e) {$errors[] = $name . ': ' . $e::class . ' ' . $e->getMessage();}
};
$check = static function (bool $condition,string $reason):void {
    if (!$condition) throw new RuntimeException($reason);
};
$reject = static function (callable $fn):void {
    try {$fn();} catch (DomainException|InvalidArgumentException|RuntimeException $e) {return;}
    throw new RuntimeException('Expected fail-closed rejection');
};
$case('stage-first-under-lock', static function () use ($sealed,$key,$check):void {
    $db = new mysqli();
    $status = uc091Stage($db,77,$key,$sealed);
    $check($status === 'STAGED_UNCOMMITTED','Must not claim COMMITTED');
    $check($db->journal !== null, 'Row not staged');
    $check(count($db->sql) === 4, 'Must use request lock, members, lookup, insert');
    $check(str_contains($db->sql[0], 'group_enrollment_attempts'),'REQUEST_KEY not linked');
    $check(str_contains($db->sql[1], 'FOR UPDATE'),'Members not locked');
    $check(str_contains($db->sql[2], 'FOR UPDATE'),'Quote not locked');
});
$case('journal-denies-unmanaged-transaction',static function()use($sealed,$key,$check):void {
    $db=new mysqli();$session='fixture-session';$secret=str_repeat('S',48);$now=1792854000;
    $token=Uc091GroupQuoteAcceptance::issue($sealed,$key,$session,$secret,$now);
    try {
        Uc091GroupTierQuoteJournal::stageInitial($db,77,$key,$sealed,$token,$session,$secret,$now);
    } catch (RuntimeException $e) {
        $check($e->getMessage()==='UC091_GROUP_TRANSACTION_CONTEXT_INVALID','Missing scope rejection');
        $check($db->journal===null && $db->sql===[], 'Unmanaged transaction reached SQL');
        return;
    }
    throw new RuntimeException('Unmanaged transaction was accepted');
});
$case('same-request-reuse-no-reinsert', static function()use($sealed,$key,$check):void {
    $db = new mysqli();
    uc091Stage($db,77,$key,$sealed);
    $status = uc091Stage($db,77,$key,$sealed);
    $check($status === 'REUSED_UNCOMMITTED','Identical replay must reuse');
    $check(count(array_filter($db->sql,static fn($s)=>str_starts_with($s,'INSERT')))===1,'Replay duplicate INSERT');
});
$variations = [
    'no-tx' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->inTransaction=false;},
    'no-enrollment-journal' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->enrollmentExists=false;},
    'enrollment-journal-wrong-idpag' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->enrollmentIdpag=78;},
    'enrollment-journal-wrong-payload' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->enrollmentPayloadHash=str_repeat('e',64);},
    'wrong-registered-unit-price' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[0][6]='99.00';},
    'wrong-member-type' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[0][4]='C';},
    'wrong-member-status' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[0][5]='9';},
    'extra-nongroup-row' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[]=[104,'G01',2026,'10','C','0','100.00'];},
    'invalid-idpag' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$id=0;},
    'invalid-key' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$k='INVALID';},
    'member-missing' => static function(mysqli $db,array &$s,string &$k,int &$id):void {array_pop($db->members);},
    'member-replaced' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[2][0]=105;},
    'member-duplicate' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[2][0]=101;},
    'member-edition-change' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[1][3]='11';},
    'member-course-change' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[0][1]='OTHER';},
    'member-year-change' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[0][2]=2027;},
    'tampered-seal' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$s['group_total']='301.00';},
    'bad-inscription-id' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->members[0][0]='abc';},
    'missing-journal-schema' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->schemaMissing=true;},
    'insert-error' => static function(mysqli $db,array &$s,string &$k,int &$id):void {$db->insertFails=true;},
];
foreach($variations as $name=>$change) {
    $case('reject-'.$name,static function()use($change,$sealed,$key,$reject):void {
        $db=new mysqli(); $s=$sealed;$k=$key;$id=77;
        $change($db,$s,$k,$id);
        $reject(static fn()=>uc091Stage($db,$id,$k,$s));
    });
}
// A field-specific failure must preserve the original fail-closed semantics:
 // no staged quote, no automatic UC107 reconciliation and no personal values in errors.
foreach ([
    ['course-case', 1, 'g01', 'UC091_GROUP_MEMBER_COURSE_MISMATCH'],
    ['year', 2, 2027, 'UC091_GROUP_MEMBER_YEAR_MISMATCH'],
    ['edition', 3, '11', 'UC091_GROUP_MEMBER_EDITION_MISMATCH'],
    ['type', 4, 'I', 'UC091_GROUP_MEMBER_TYPE_MISMATCH'],
    ['status', 5, '9', 'UC091_GROUP_MEMBER_STATUS_MISMATCH'],
    ['amount', 6, '99.99', 'UC091_GROUP_MEMBER_AMOUNT_MISMATCH'],
    ['invalid-amount', 6, '100,00', 'UC091_GROUP_MEMBER_AMOUNT_FORMAT_INVALID'],
    ['id', 0, 'abc', 'UC091_GROUP_MEMBER_ID_INVALID'],
] as [$label, $column, $value, $reason]) {
    $case('field-specific-'.$label, static function()use($sealed,$key,$check,$column,$value,$reason):void {
        $db = new mysqli();
        $db->members[0][$column] = $value;
        $actual = null;
        try {
            uc091Stage($db, 77, $key, $sealed);
        } catch (DomainException $error) {
            $actual = $error->getMessage();
        }
        $check($actual === $reason, 'Wrong UC091 mismatch reason for '.$reason);
        $check($db->journal === null, 'Invalid member staged quote evidence');
    });
}
$case('legacy-decimal-whole-number-still-matches', static function()use($sealed,$key,$check):void {
    $db = new mysqli();
    $db->members[0][6] = '100';
    $check(uc091Stage($db,77,$key,$sealed) === 'STAGED_UNCOMMITTED',
        'Exact decimal 100 should normalize to 100.00');
});

$case('different-request-key-rejected', static function()use($sealed,$key,$reject):void {
    $db=new mysqli();
    uc091Stage($db,77,$key,$sealed);
    $reject(static fn()=>uc091Stage($db,77,str_repeat('b',32),$sealed));
});
$case('different-quote-rejected', static function()use($sealed,$key,$reject):void {
    $db=new mysqli();
    uc091Stage($db,77,$key,$sealed);
    $new=$sealed;$new['snapshot_sha256']=str_repeat('0',64);
    $reject(static fn()=>uc091Stage($db,77,$key,$new));
});
$case('corrupt-existing-hash-rejected', static function()use($sealed,$key,$reject):void {
    $db=new mysqli();
    uc091Stage($db,77,$key,$sealed);
    $db->journal['sha']=str_repeat('0',64);
    $reject(static fn()=>uc091Stage($db,77,$key,$sealed));
});
$case('bridge-stages-with-trusted-web-quote',static function()use($key,$check):void{
    $db=new mysqli();
    $quote=Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3);
    $quote['group_payload_sha256']=str_repeat('f',64);
    $quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $status=Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$quote,[101,102,103],
        Uc091GroupQuoteAcceptance::issue($quote,$key,'fixture-session',str_repeat('S',48),1792854000),
        'fixture-session',str_repeat('S',48),1792854000,new ConnexioBBDDSTMT($db));
    $check($status==='STAGED_UNCOMMITTED','Bridge failed to stage');
    $check($db->journal!==null,'Bridge lost durable quote');
    $record=json_decode($db->journal['json'],true,512,JSON_THROW_ON_ERROR);
    $check($record['quoted_at']==='2026-10-24 12:00:00','Original accepted time missing');
});
$case('bridge-clock-advanced-with-same-tariff',static function()use($key,$check):void{
    $db=new mysqli();
    $quote=Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3);
    $quote['group_payload_sha256']=str_repeat('f',64);
    $quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $db->clock='2026-10-24 13:00:00';
    $status=Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$quote,[101,102,103],
        Uc091GroupQuoteAcceptance::issue($quote,$key,'fixture-session',str_repeat('S',48),1792854000),
        'fixture-session',str_repeat('S',48),1792854000,new ConnexioBBDDSTMT($db));
    $check($status==='STAGED_UNCOMMITTED','False conflict from server clock');
});
$case('bridge-rejects-tariff-drift',static function()use($key,$reject):void{
    $db=new mysqli();
    $quote=Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3);
    $quote['group_payload_sha256']=str_repeat('f',64);
    $quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $db->tierRows[0][5]='95.00';
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$quote,[101,102,103],
        Uc091GroupQuoteAcceptance::issue($quote,$key,'fixture-session',str_repeat('S',48),1792854000),
        'fixture-session',str_repeat('S',48),1792854000,new ConnexioBBDDSTMT($db)));
    if($db->journal!==null)throw new RuntimeException('Changed tariff was staged');
});
$case('bridge-rejects-read-committed',static function()use($key,$reject):void{
    $db=new mysqli();
    $quote=Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3);
    $quote['group_payload_sha256']=str_repeat('f',64);
    $quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $db->isolation='READ-COMMITTED';
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$quote,[101,102,103],
        Uc091GroupQuoteAcceptance::issue($quote,$key,'fixture-session',str_repeat('S',48),1792854000),
        'fixture-session',str_repeat('S',48),1792854000,new ConnexioBBDDSTMT($db)));
});
$case('bridge-rejects-member-change',static function()use($key,$reject):void{
    $db=new mysqli();
    $quote=Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3);
    $quote['group_payload_sha256']=str_repeat('f',64);
    $quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $db->members[2][0]=104;
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$quote,[101,102,103],
        Uc091GroupQuoteAcceptance::issue($quote,$key,'fixture-session',str_repeat('S',48),1792854000),
        'fixture-session',str_repeat('S',48),1792854000,new ConnexioBBDDSTMT($db)));
    if($db->journal!==null)throw new RuntimeException('Wrong members were staged');
});
$case('bridge-denies-invalid-acceptance',static function()use($key,$quote,$reject):void{
    $db=new mysqli();
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$quote,[101,102,103],
        'not-a-valid-signed-acceptance','fixture-session',str_repeat('S',48),1792854000));
    if($db->journal!==null)throw new RuntimeException('Acceptance guard failed before INSERT');
});
$case('deny-unbound-commercial-token-issuance',static function()use($quote,$key,$reject):void{
    $unbound=$quote;unset($unbound['group_payload_sha256']);
    $reject(static fn()=>Uc091GroupQuoteAcceptance::issue(
        $unbound,$key,'fixture-session',str_repeat('S',48),1792854000));
});
$case('deny-substituted-group-on-same-count-and-price',static function()use($quote,$key,$reject):void{
    $db=new mysqli();
    $token=Uc091GroupQuoteAcceptance::issue(
        $quote,$key,'fixture-session',str_repeat('S',48),1792854000);
    $replacement=$quote;$replacement['group_payload_sha256']=str_repeat('e',64);
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$replacement,[101,102,103],
        $token,'fixture-session',str_repeat('S',48),1792854000,new ConnexioBBDDSTMT($db)));
    if($db->journal!==null)throw new RuntimeException('Replaced members reached quote storage');
});
$case('denies-HMAC-bypass-to-journal',static function()use($sealed,$key,$reject):void{
    $db=new mysqli();
    $reject(static fn()=>Uc091GroupTierQuoteJournal::stageInitial(
        $db,77,$key,$sealed,'invalid-token','fixture-session',str_repeat('S',48),1792854000));
    if($db->sql!==[])throw new RuntimeException('Invalid HMAC reached SQL');
});
$case('denies-another-session-direct-to-journal',static function()use($sealed,$key,$reject):void{
    $db=new mysqli();$session='fixture-session';$secret=str_repeat('S',48);$now=1792854000;
    $token=Uc091GroupQuoteAcceptance::issue($sealed,$key,$session,$secret,$now);
    $reject(static fn()=>Uc091GroupTierQuoteJournal::stageInitial(
        $db,77,$key,$sealed,$token,'DIFFERENT-SESSION',$secret,$now));
    if($db->sql!==[])throw new RuntimeException('Wrong session reached SQL');
});
echo json_encode(['scope'=>'UC091_INITIAL_QUOTE_JOURNAL_FAKE_MYSQLI',
 'passed'=>$ok,'failed'=>count($errors),'errors'=>$errors,
 'database'=>'NOT_EXECUTED','migration'=>'NOT_APPLIED','outer_commit'=>'NOT_EXECUTED'],
 JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($errors===[]?0:1);
