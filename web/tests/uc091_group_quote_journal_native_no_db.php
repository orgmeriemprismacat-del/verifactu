<?php
declare(strict_types=1);

// Run with php -n so the real PHP mysqli extension cannot access databases.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if (extension_loaded('mysqli')) { throw new RuntimeException('Requires php -n'); }

final class mysqli
{
    public bool $active = true;
    public string $isolation = 'REPEATABLE READ';
    public bool $journalExists = true;
    public bool $failPrepare = false;
    public bool $failInsert = false;
    public bool $failExecute = false;
    public bool $fakeNoAffectedRows = false;
    public string $requestKey = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    public string $groupPayload = 'ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff';
    public int $idpag = 77;
    public string $clock = '2026-10-24 12:00:00';
    public array $editionRows = [['33','30','120.00','2026-01-01',null]];
    public array $tierRows = [['33','TOTS','TOTS','3','4','100.00','2026-01-01',null]];
    public array $members = [
        [101, 'G01', 2026, '10', 'G', '0', '100.00'],
        [102, 'G01', 2026, '10', 'G', '0', '100.00'],
        [103, 'G01', 2026, '10', 'G', '0', '100.00'],
    ];
    public ?array $frozen = null;
    public array $queries = [];
    public function prepare(string $sql): Uc091JournalFixtureStmt|false
    {
        $this->queries[] = $sql;
        if ($this->failPrepare || (!$this->journalExists && str_contains($sql, 'uc091_group_quote_snapshot'))) {
            return false;
        }
        return new Uc091JournalFixtureStmt($this, $sql);
    }
}

final class Uc091JournalFixtureStmt
{
    public int $affected_rows = 0;
    public int $errno = 0;
    private array $rows = [];
    private array $params = [];
    private array $resultBindings = [];
    private int $position = 0;

    public function __construct(private mysqli $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$args): bool
    {
        $this->params = array_map(static fn($x) => $x, $args);
        return true;
    }
    public function execute(): bool
    {
        if ($this->db->failExecute) {return false;}
        if (str_contains($this->sql, 'CURRENT_TIMESTAMP')) {
            $this->rows = [[$this->db->clock]];
        } elseif (str_contains($this->sql, 'INNER JOIN preu')) {
            if (!str_contains($this->sql,'c.PUBLIC = 1')
                || !str_contains($this->sql,"c.ESTAT NOT IN ('0','T')")
                || $this->params !== ['G01',2026,'10']) {
                throw new RuntimeException('Reader requested an unexpected WEB edition');
            }
            $this->rows = $this->db->editionRows;
        } elseif (str_contains($this->sql, 'FROM descomptes_grup')) {
            if ($this->params !== [33]) throw new RuntimeException('Reader requested the wrong tariff');
            $this->rows = $this->db->tierRows;
        } elseif (str_contains($this->sql, 'FROM group_enrollment_attempts')) {
            $this->rows = $this->params[0] === $this->db->requestKey
                ? [[$this->db->idpag, $this->db->groupPayload]] : [];
        } elseif (str_contains($this->sql, 'FROM inscripcions')) {
            $this->rows = $this->params[0] === $this->db->idpag ? $this->db->members : [];
        } elseif (str_contains($this->sql, 'FROM uc091_group_quote_snapshot')) {
            $this->rows = ($this->db->frozen !== null && $this->params[0] === $this->db->idpag)
                ? [[$this->db->frozen['key'], $this->db->frozen['digest'], $this->db->frozen['json']]] : [];
        } elseif (str_starts_with($this->sql, 'INSERT INTO uc091_group_quote_snapshot')) {
            if ($this->db->failInsert || $this->db->frozen !== null) return false;
            if (count($this->params) !== 5 || $this->params[0] !== $this->db->idpag) return false;
            if ($this->db->fakeNoAffectedRows) return true;
            $this->db->frozen = ['key' => $this->params[1], 'digest' => $this->params[2], 'json' => $this->params[3], 'acceptance_digest' => $this->params[4]];
            $this->affected_rows = 1;
        } else {
            throw new RuntimeException('Unrecognised SQL: ' . $this->sql);
        }
        return true;
    }
    public function bind_result(mixed &...$args): bool
    {
        foreach ($args as &$a) $this->resultBindings[] =& $a;
        return true;
    }
    public function fetch(): ?bool
    {
        if ($this->position >= count($this->rows)) return null;
        foreach ($this->rows[$this->position++] as $k => $v) $this->resultBindings[$k] = $v;
        return true;
    }
    public function close(): bool {return true;}
}

final class ConnexioBBDDSTMT {
    public function __construct(private mysqli $db) {}
    public function assertActiveGroupTransaction(mysqli $db): void {
        if ($db !== $this->db || !$db->active) {
            throw new RuntimeException('UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
        }
        if (str_replace(' ', '-', $db->isolation) !== 'REPEATABLE-READ') {
            throw new DomainException('UC091_GROUP_TRANSACTION_ISOLATION_MISMATCH');
        }
    }
}
require_once __DIR__ . '/../app/inc/Uc091GroupTierQuotePolicy.php';
require_once __DIR__ . '/../app/inc/Uc091GroupTierQuoteSeal.php';
require_once __DIR__ . '/../app/inc/Uc091GroupTierQuoteJournal.php';

$rows = [[
    'ID_PREU' => 33, 'NUM_ALUMN_MIN' => 3, 'NUM_ALUMN_MAX' => 4,
    'PREU' => '100.00', 'DATAI' => '2026-01-01', 'DATAF' => null
]];
$quote = Uc091GroupTierQuotePolicy::resolve(33, 3, '120.00', '2026-01-01', null, $rows, '2026-10-24 12:00:00', ['course'=>'G01','edition'=>'10','hours'=>'30']);
$quote['edition'] = ['course_code' => 'G01', 'year' => 2026, 'month' => '10', 'id_preu' => 33];
$quote['group_payload_sha256'] = str_repeat('f', 64);
$quote['group_quoted_snapshot_sha256'] = str_repeat('c', 64);
$sealed = Uc091GroupTierQuoteSeal::seal($quote, [101, 102, 103]);
$key = str_repeat('a', 32);
$passed = 0; $failed = [];
$case = static function(string $name, callable $fn) use (&$passed, &$failed): void {
    try {$fn(); ++$passed;}
    catch (Throwable $e) {$failed[] = "$name: " . get_class($e) . ': ' . $e->getMessage();}
};
$check = static function(bool $ok, string $msg): void {if (!$ok) throw new RuntimeException($msg);};
$reject = static function(callable $fn): void {
    try {$fn();} catch (RuntimeException|DomainException|InvalidArgumentException $e) {return;}
    throw new LogicException('Expected guarded failure');
};
$invoke = static function(mysqli $db, array $data, string $request = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'): string {
    $session = 'UC091-AUTHENTICATED-SESSION';
    $secret = str_repeat('S',48);
    $now = 1792854000;
    $token = Uc091GroupQuoteAcceptance::issue($data,$request,$session,$secret,$now);
    return Uc091GroupTierQuoteJournal::stageInitial($db,77,$request,$data,$token,$session,$secret,$now,new ConnexioBBDDSTMT($db));
};

$case('valid-stage-uncommitted', static function() use ($sealed,$key,$invoke,$check) {
    $db = new mysqli(); $status = $invoke($db, $sealed, $key);
    $check($status === 'STAGED_UNCOMMITTED', 'Invalid initial status');
    $check($db->frozen !== null, 'No staged evidence');
    $check(hash_equals(hash('sha256', '77|' . $key . '|' . $db->frozen['json']), $db->frozen['digest']), 'Custody hash mismatch');
    $session = 'UC091-AUTHENTICATED-SESSION';$secret=str_repeat('S',48);$now=1792854000;
    $token=Uc091GroupQuoteAcceptance::issue($sealed,$key,$session,$secret,$now);
    $check(hash_equals(hash('sha256',$token),$db->frozen['acceptance_digest']), 'Initial acceptance digest missing');
    $check(!str_contains($db->frozen['json'],$token), 'Bearer token leaked to quote JSON');
    $check(count($db->queries) === 4, 'Unexpected SQL statements');
    $check(str_contains($db->queries[0], 'FOR UPDATE') && str_contains($db->queries[1], 'FOR UPDATE')
        && str_contains($db->queries[2], 'FOR UPDATE'), 'Missing locks');
    $check(count(array_filter($db->queries, static fn($x) => str_starts_with($x, 'INSERT INTO'))) === 1, 'Expected one INSERT');
    $check(count(array_filter($db->queries, static fn($x) => preg_match('/^\s*(UPDATE|DELETE|REPLACE)\b/i', $x))) === 0,
        'Unexpected existing-row mutation');
});
$case('reissued-valid-token-keeps-first-acceptance', static function() use ($sealed,$key,$invoke,$check) {
    $db=new mysqli();$invoke($db,$sealed,$key);
    $first=$db->frozen['acceptance_digest'];
    $session='UC091-AUTHENTICATED-SESSION';$secret=str_repeat('S',48);$now=1792854000;
    $nextToken=Uc091GroupQuoteAcceptance::issue($sealed,$key,$session,$secret,$now-30);
    $status=Uc091GroupTierQuoteJournal::stageInitial($db,77,$key,$sealed,$nextToken,$session,$secret,$now,new ConnexioBBDDSTMT($db));
    $check($status==='REUSED_UNCOMMITTED','Duplicate stage after renewed acceptance');
    $check(hash_equals($first,$db->frozen['acceptance_digest']),'First accepted token digest was overwritten');
    $check(!hash_equals($first,hash('sha256',$nextToken)),'Renewed token not distinct');
});
$case('identical-replay-idempotent', static function() use ($sealed,$invoke,$check) {
    $db = new mysqli();$invoke($db, $sealed);$result = $invoke($db, $sealed);
    $check($result === 'REUSED_UNCOMMITTED', 'Replay not idempotent');
    $check(count(array_filter($db->queries, static fn($s) => str_starts_with($s, 'INSERT INTO'))) === 1, 'Two inserts');
    $oldAcceptance=$db->frozen['acceptance_digest'];
    $check(preg_match('/^[a-f0-9]{64}$/D',$oldAcceptance)===1,'Missing stored digest');
});
$cases = [
    'not-in-transaction' => static fn(mysqli $d) => $d->active = false,
    'wrong-isolation' => static fn(mysqli $d) => $d->isolation = 'READ COMMITTED',
    'missing-enrollment-operation' => static fn(mysqli $d) => $d->requestKey = str_repeat('b',32),
    'wrong-enrollment-idpag' => static fn(mysqli $d) => $d->idpag = 78,
    'different-enrollment-digest' => static fn(mysqli $d) => $d->groupPayload = str_repeat('e',64),
    'no-group-members' => static fn(mysqli $d) => $d->members = [],
    'member-removed' => static fn(mysqli $d) => array_pop($d->members),
    'member-substituted' => static fn(mysqli $d) => $d->members[2][0] = 104,
    'member-duplicate' => static fn(mysqli $d) => $d->members[2][0] = 101,
    'member-other-course' => static fn(mysqli $d) => $d->members[0][1] = 'OTHER',
    'member-other-year' => static fn(mysqli $d) => $d->members[0][2] = 2027,
    'member-other-month' => static fn(mysqli $d) => $d->members[0][3] = '11',
    'member-not-group' => static fn(mysqli $d) => $d->members[0][4] = 'C',
    'member-ineligible-status' => static fn(mysqli $d) => $d->members[0][5] = '9',
    'member-undercharged' => static fn(mysqli $d) => $d->members[0][6] = '99.99',
    'member-overcharged' => static fn(mysqli $d) => $d->members[0][6] = '100.01',
    'member-subcent' => static fn(mysqli $d) => $d->members[0][6] = '100.001',
    'member-numeric-float' => static fn(mysqli $d) => $d->members[0][6] = 100.0,
    'member-unexpected-additional' => static fn(mysqli $d) => $d->members[] = [104,'G01',2026,'10','C','0','100.00'],
    'query-unavailable' => static fn(mysqli $d) => $d->failPrepare = true,
    'query-execution-failed' => static fn(mysqli $d) => $d->failExecute = true,
    'snapshot-schema-missing' => static fn(mysqli $d) => $d->journalExists = false,
    'insert-not-acknowledged' => static fn(mysqli $d) => $d->fakeNoAffectedRows = true,
    'insert-fails' => static fn(mysqli $d) => $d->failInsert = true,
];
foreach ($cases as $name => $change) {
    $case('reject-' . $name, static function () use ($change,$sealed,$reject,$invoke) {
        $db = new mysqli();$change($db);
        $reject(static fn() => $invoke($db, $sealed));
    });
}
$case('deny-changed-quote-same-REQUEST_KEY', static function() use ($sealed,$invoke,$reject) {
    $db=new mysqli();$invoke($db,$sealed);$new=$sealed;$new['snapshot_sha256']=str_repeat('0',64);
    $reject(static fn()=>$invoke($db,$new));
});
$case('deny-corrupt-existing-row', static function() use ($sealed,$invoke,$reject) {
    $db=new mysqli();$invoke($db,$sealed);$db->frozen['digest']=str_repeat('0',64);
    $reject(static fn()=>$invoke($db,$sealed));
});
$case('deny-different-request-key', static function() use ($sealed,$invoke,$reject) {
    $db=new mysqli();$invoke($db,$sealed);
    $reject(static fn()=>$invoke($db,$sealed,str_repeat('b',32)));
});
$case('deny-invalid-payload-sha', static function() use ($sealed,$invoke,$reject) {
    $db=new mysqli();$new=$sealed;$new['group_payload_sha256']='1234';
    $reject(static fn()=>$invoke($db,$new));
});
$case('journal-denies-invalid-HMAC-before-SQL', static function() use ($sealed,$key,$reject) {
    $db = new mysqli();
    $reject(static fn()=>Uc091GroupTierQuoteJournal::stageInitial(
        $db,77,$key,$sealed,'invalid-token','UC091-AUTHENTICATED-SESSION',str_repeat('S',48),1792854000));
    if ($db->queries !== []) throw new RuntimeException('Invalid HMAC reached the DB');
});
$case('journal-denies-other-session-before-SQL', static function() use ($sealed,$key,$reject) {
    $db = new mysqli();$session='UC091-AUTHENTICATED-SESSION';$secret=str_repeat('S',48);$now=1792854000;
    $token=Uc091GroupQuoteAcceptance::issue($sealed,$key,$session,$secret,$now);
    $reject(static fn()=>Uc091GroupTierQuoteJournal::stageInitial(
        $db,77,$key,$sealed,$token,'DIFFERENT-SESSION',$secret,$now));
    if ($db->queries !== []) throw new RuntimeException('Wrong session reached the DB');
});
$case('deny-fraudulent-discount', static function() use ($sealed,$invoke,$reject) {
    $db=new mysqli();$new=$sealed;$new['participant']['DESC_IMPORT']='19.99';
    $reject(static fn()=>$invoke($db,$new));
});

// Real acceptance + seal + bridge + journal. Only the tariff reader is a stub;
// it supplies a server-controlled quote and requires an explicit lock flag.
require_once __DIR__ . '/../app/inc/Uc091GroupTierEnrollmentBridge.php';
$testSession = 'UC091-AUTHENTICATED-SESSION';
$testSecret = str_repeat('S', 48);
$testNow = 1792854000;
$case('bridge-acceptance-stages-unchanged-quote', static function() use ($quote,$key,$testSession,$testSecret,$testNow,$check) {
    $db = new mysqli();
    $token = Uc091GroupQuoteAcceptance::issue($quote,$key,$testSession,$testSecret,$testNow);
    $status = Uc091GroupTierEnrollmentBridge::stageAccepted($db,77,$key,$quote,[101,102,103],$token,$testSession,$testSecret,$testNow,new ConnexioBBDDSTMT($db));
    $check($status === 'STAGED_UNCOMMITTED' && $db->frozen !== null,'Acceptance did not reach journal');
    $check(count(array_filter($db->queries, static fn($q) => str_contains($q, 'INNER JOIN preu'))) === 1,
        'Real WEB tariff reader not called');
    $check(count(array_filter($db->queries, static fn($q) => str_contains($q, 'FOR SHARE'))) === 2,
        'Missing shared locks on tariff and course');
});
$case('bridge-rejects-wrong-session-before-SQL', static function() use ($quote,$key,$testSession,$testSecret,$testNow,$reject) {
    $db = new mysqli();
    $token = Uc091GroupQuoteAcceptance::issue($quote,$key,$testSession,$testSecret,$testNow);
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted($db,77,$key,$quote,[101,102,103],$token,'ANOTHER-SESSION',$testSecret,$testNow,new ConnexioBBDDSTMT($db)));
    if ($db->queries !== []) throw new RuntimeException('Mutating DB reached before acceptance');
});
$case('bridge-rejects-changed-member-payload-before-SQL', static function() use ($quote,$key,$testSession,$testSecret,$testNow,$reject) {
    $db = new mysqli();
    $token = Uc091GroupQuoteAcceptance::issue($quote,$key,$testSession,$testSecret,$testNow);
    $newQuote = $quote; $newQuote['group_payload_sha256'] = str_repeat('e',64);
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted($db,77,$key,$newQuote,[101,102,103],$token,$testSession,$testSecret,$testNow,new ConnexioBBDDSTMT($db)));
    // A changed POST-only digest cannot invalidate the signed GET price, but
    // must be rejected against the authoritative enrollment journal before INSERT.
    if ($db->frozen !== null) throw new RuntimeException('Changed final payload reached custody');
});
$case('bridge-rejects-tariff-change-before-journal', static function() use ($quote,$key,$testSession,$testSecret,$testNow,$reject) {
    $db = new mysqli();
    $token = Uc091GroupQuoteAcceptance::issue($quote,$key,$testSession,$testSecret,$testNow);
    $db->tierRows[0][5] = '95.00';
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted($db,77,$key,$quote,[101,102,103],$token,$testSession,$testSecret,$testNow,new ConnexioBBDDSTMT($db)));
    if ($db->frozen !== null) throw new RuntimeException('Changed tariff was staged');
    });
$case('bridge-denies-unpublished-edition', static function() use ($quote,$key,$testSession,$testSecret,$testNow,$reject) {
    $db=new mysqli();$db->editionRows=[];
    $token=Uc091GroupQuoteAcceptance::issue($quote,$key,$testSession,$testSecret,$testNow);
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted($db,77,$key,$quote,[101,102,103],$token,$testSession,$testSecret,$testNow,new ConnexioBBDDSTMT($db)));
    if($db->frozen!==null)throw new RuntimeException('Unavailable edition reached journal');
});
$case('bridge-denies-overlapping-active-tier', static function() use ($quote,$key,$testSession,$testSecret,$testNow,$reject) {
    $db=new mysqli();$db->tierRows[]=['33','TOTS','TOTS','3','4','100.00','2026-01-01',null];
    $token=Uc091GroupQuoteAcceptance::issue($quote,$key,$testSession,$testSecret,$testNow);
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted($db,77,$key,$quote,[101,102,103],$token,$testSession,$testSecret,$testNow,new ConnexioBBDDSTMT($db)));
    if($db->frozen!==null)throw new RuntimeException('Overlapping tier reached journal');
});
$case('bridge-rejects-unbound-group-quote', static function() use ($quote,$key,$testSession,$testSecret,$testNow,$reject) {
    $db = new mysqli();
    $noPayload = $quote; unset($noPayload['group_payload_sha256']);
    $token=Uc091GroupQuoteAcceptance::issue($noPayload,$key,$testSession,$testSecret,$testNow);
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageAccepted(
        $db,77,$key,$noPayload,[101,102,103],$token,$testSession,$testSecret,$testNow,new ConnexioBBDDSTMT($db)));
    if ($db->queries !== []) throw new RuntimeException('Missing final enrollment hash reached SQL');
});
$case('GET-UC118-summary-hash-then-POST-final-enrollment-stage',static function()use($quote,$key,$testSession,$testSecret,$testNow,$check){
    $db=new mysqli();$screen=$quote;unset($screen['group_payload_sha256']);
    $session=[];$_SERVER['REQUEST_METHOD']='GET';
    $token=Uc091GroupQuotePresentationGate::present($session,$screen,$key,$testSession,$testSecret,$testNow);
    $_SERVER['REQUEST_METHOD']='POST';
    $post=$quote;
    $post['quoted_at']='2026-10-24 12:05:00';
    $status=Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary(
        $db,$session,77,$key,$post,[101,102,103],$token,$testSession,$testSecret,$testNow+300,new ConnexioBBDDSTMT($db));
    $check($status==='STAGED_UNCOMMITTED','GET presentation could not reach journal');
    $check($db->frozen!==null,'No frozen quote');
    $stored=json_decode($db->frozen['json'],true,512,JSON_THROW_ON_ERROR);
    $check($stored['group_quoted_snapshot_sha256']===str_repeat('c',64),'Commercial summary identity lost');
    $check($stored['group_payload_sha256']===str_repeat('f',64),'Final enrollment identity lost');
    $check($stored['quoted_at']==='2026-10-24 12:00:00','Presented time not retained');
    $check($stored['snapshot_sha256']!==null,'Quote custody absent');
});
$case('POST-without-prior-summary-cannot-stage',static function()use($quote,$key,$testSession,$testSecret,$testNow,$reject){
    $db=new mysqli();$_SERVER['REQUEST_METHOD']='POST';
    $token=Uc091GroupQuoteAcceptance::issue($quote,$key,$testSession,$testSecret,$testNow);
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary(
        $db,[],77,$key,$quote,[101,102,103],$token,$testSession,$testSecret,$testNow+1,new ConnexioBBDDSTMT($db)));
    if($db->queries!==[])throw new RuntimeException('Unpresented quote reached SQL');
});
$case('changed-commercial-membership-before-POST-cannot-stage',static function()use($quote,$key,$testSession,$testSecret,$testNow,$reject){
    $db=new mysqli();$screen=$quote;unset($screen['group_payload_sha256']);
    $_SERVER['REQUEST_METHOD']='GET';$sess=[];
    $token=Uc091GroupQuotePresentationGate::present($sess,$screen,$key,$testSession,$testSecret,$testNow);
    $post=$quote;$post['group_quoted_snapshot_sha256']=str_repeat('e',64);
    $_SERVER['REQUEST_METHOD']='POST';
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary(
        $db,$sess,77,$key,$post,[101,102,103],$token,$testSession,$testSecret,$testNow+1,new ConnexioBBDDSTMT($db)));
    if($db->queries!==[])throw new RuntimeException('Changed displayed group reached SQL');
});
$case('changed-final-enrollment-payload-after-GET-not-stored',static function()use($quote,$key,$testSession,$testSecret,$testNow,$reject){
    $db=new mysqli();$screen=$quote;unset($screen['group_payload_sha256']);
    $_SERVER['REQUEST_METHOD']='GET';$sess=[];
    $token=Uc091GroupQuotePresentationGate::present($sess,$screen,$key,$testSession,$testSecret,$testNow);
    $post=$quote;$post['group_payload_sha256']=str_repeat('e',64);
    $_SERVER['REQUEST_METHOD']='POST';
    $reject(static fn()=>Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary(
        $db,$sess,77,$key,$post,[101,102,103],$token,$testSession,$testSecret,$testNow+1,new ConnexioBBDDSTMT($db)));
    if($db->frozen!==null)throw new RuntimeException('Changed final enrollment written despite journal mismatch');
});
echo json_encode(['scope'=>'UC091_JOURNAL_ACTUAL_CLASS_FAKE_MYSQLI', 'passed'=>$passed,
    'failed'=>count($failed), 'failures'=>$failed, 'mysql'=>'NOT_EXECUTED',
    'outer_commit'=>'NOT_EXECUTED', 'redsys'=>'NOT_EXECUTED'], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===[]?0:1);
