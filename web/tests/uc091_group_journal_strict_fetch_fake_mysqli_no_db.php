<?php
declare(strict_types=1);
// Run ONLY with php -n: mysqli types are inert test doubles.
// No database, SMTP, HTTP, worker, migration or payment operations.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (extension_loaded('mysqli')) {
    throw new RuntimeException('UC091 fake test requires php -n (no mysqli extension)');
}
class mysqli
{
    public array $queries = [];
    public bool $active = true;
    public string $isolation = 'REPEATABLE READ';
    public ?mysqli_stmt $last = null;
    public function __construct(public array $rows = [], public array $faults = []) {}
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->queries[] = $sql;
        if (($this->faults['prepare'] ?? true) === false) return false;
        $this->last = new mysqli_stmt($this->rows, $this->faults);
        return $this->last;
    }
}
class mysqli_stmt
{
    public int $errno = 0;
    public bool $closed = false;
    private int $index = 0;
    private array $outputs = [];
    public function __construct(private array $rows, private array $faults) {}
    public function bind_param(string $types, mixed &...$params): bool
    {
        return $this->faults['bind_param'] ?? true;
    }
    public function execute(): bool
    {
        return $this->faults['execute'] ?? true;
    }
    public function bind_result(mixed &...$columns): bool
    {
        if (($this->faults['bind_result'] ?? true) === false) return false;
        foreach ($columns as $idx => &$column) $this->outputs[$idx] =& $column;
        return true;
    }
    public function fetch(): ?bool
    {
        $at = $this->index++;
        if (($this->faults['fetch_false_at'] ?? null) === $at) {
            $this->errno = (int) ($this->faults['false_errno'] ?? 0);
            return false; // error is false even when errno is unexpectedly 0
        }
        if ($at < count($this->rows)) {
            foreach ($this->outputs as $i => &$value) $value = $this->rows[$at][$i] ?? null;
            return true;
        }
        $this->errno = (int) ($this->faults['eof_errno'] ?? 0);
        return null;
    }
    public function close(): bool { $this->closed = true; return true; }
}
class ConnexioBBDDSTMT
{
    public function __construct(private mysqli $db) {}
    public function assertActiveGroupTransaction(mysqli $db): void {
        if ($db !== $this->db || !$db->active) {
            throw new RuntimeException('UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
        }
        if ($db->isolation !== 'REPEATABLE READ') {
            throw new DomainException('UC091_GROUP_TRANSACTION_ISOLATION_MISMATCH');
        }
    }
}
require_once dirname(__DIR__).'/app/inc/Uc091GroupTierQuoteJournal.php';

$pass = 0;
$fail = [];
$call = static function(string $method, mysqli $db, mixed ...$arguments): mixed {
    $result = null;
    $failure = null;
    try {
        $result = (new ReflectionMethod(Uc091GroupTierQuoteJournal::class, $method))
            ->invoke(null, $db, ...$arguments);
    } catch (Throwable $e) {
        $failure = $e;
    }
    // Check cleanup even when a fetch/query/binding throws. LogicException
    // is intentionally NOT caught by $deny(), so broken cleanup cannot pass.
    if (!($db->last instanceof mysqli_stmt) || !$db->last->closed
        || count($db->queries) !== 1 || !str_contains($db->queries[0], 'SELECT ')
        || preg_match('/\\b(?:UPDATE|INSERT|DELETE)\\b/i', $db->queries[0])) {
        throw new LogicException('UC091 fake lookup must be read-only and closed');
    }
    if ($failure !== null) throw $failure;
    return $result;
};
$ok = static function(string $name, callable $fn) use (&$pass,&$fail): void {
    try { $fn(); ++$pass; } catch (Throwable $e) { $fail[] = $name.': '.$e::class.' '.$e->getMessage(); }
};
$deny = static function(callable $fn): void {
    try { $fn(); } catch (DomainException|RuntimeException $e) { return; }
    throw new RuntimeException('Unsafe incomplete read accepted');
};
$key = str_repeat('a',32);
$hash = str_repeat('b',64);
$transaction = [['ACTIVE','REPEATABLE READ']];
$journal = [['77',$hash]];
$quote = [['aabb',str_repeat('c',64),'{"sealed":true}']];
$sealed = [
    'edition' => ['course_code'=>'C01','year'=>2026,'month'=>'A1'],
    'participant'=>['TOTAL'=>'80.00'],
    'inscription_ids'=>[101,102,103],
];
$members = [
    ['101','C01','2026','A1','G','0','80.00'],
    ['102','C01','2026','A1','G','1','80'],
    ['103','C01','2026','A1','G','M','80.0'],
];
$ok('transaction-valid-managed-owner',static function():void {
    $db=new mysqli();$owner=new ConnexioBBDDSTMT($db);
    (new ReflectionMethod(Uc091GroupTierQuoteJournal::class,'requireTransaction'))
        ->invoke(null,$db,$owner);
    if ($db->queries!==[]) throw new RuntimeException('Managed transaction used privileged SQL');
});
$ok('journal-valid-exactly-one',static function()use($call,$journal,$key,$hash):void {
    $db=new mysqli($journal);
    $call('lockEnrollmentRequest',$db,77,$key,$hash);
    if (!str_contains($db->queries[0], 'LIMIT 2 FOR UPDATE')) throw new RuntimeException('unbounded request read');
});
$ok('members-valid-three-clean-eof',static function()use($call,$members,$sealed):void {
    $call('lockAndCheckMembers',new mysqli($members),77,$sealed);
});
$ok('quote-empty-clean-eof',static function()use($call):void {
    if($call('findInitialForUpdate',new mysqli([]),77)!==null)throw new RuntimeException('empty lookup not empty');
});
$ok('quote-single-complete',static function()use($call,$quote):void {
    $db=new mysqli($quote);
    if ($call('findInitialForUpdate',$db,77)!==$quote[0])throw new RuntimeException('quote bytes changed');
    if (!str_contains($db->queries[0], 'LIMIT 2 FOR UPDATE'))throw new RuntimeException('quote not bounded');
});

foreach ([
    'journal'=> ['lockEnrollmentRequest',$journal,[77,$key,$hash]],
    'members'=> ['lockAndCheckMembers',$members,[77,$sealed]],
    'quote'=> ['findInitialForUpdate',$quote,[77]]
] as $section=>[$method,$rows,$args]) {
    foreach([
        'first-row-false-errno-zero'=>['fetch_false_at'=>0,'false_errno'=>0],
        'first-row-false-errno-error'=>['fetch_false_at'=>0,'false_errno'=>2013],
        'post-row-false-errno-zero'=>['fetch_false_at'=>count($rows),'false_errno'=>0],
        'post-row-false-errno-error'=>['fetch_false_at'=>count($rows),'false_errno'=>2013],
        'post-row-null-with-errno'=>['eof_errno'=>2013],
        'failed-bind-result'=>['bind_result'=>false],
        'failed-execute'=>['execute'=>false],
        'failed-bind-param'=>['bind_param'=>false]
    ] as $failure=>$faults) {
        $ok($section.'-'.$failure,static function()use($call,$deny,$method,$rows,$faults,$args):void {
            $deny(static fn()=>$call($method,new mysqli($rows,$faults),...$args));
        });
    }
}
$ok('journal-no-row',static fn()=>$deny(
    static fn()=>$call('lockEnrollmentRequest',new mysqli([]),77,$key,$hash)
));
$ok('journal-duplicate',static fn()=>$deny(
    static fn()=>$call('lockEnrollmentRequest',new mysqli([$journal[0],$journal[0]]),77,$key,$hash)
));
$ok('journal-wrong-hash',static fn()=>$deny(
    static fn()=>$call('lockEnrollmentRequest',new mysqli([['77',str_repeat('e',64)]]),77,$key,$hash)
));
$ok('transaction-without-owner-denied',static function()use($deny):void {
    $db=new mysqli();
    $deny(static fn()=>(new ReflectionMethod(Uc091GroupTierQuoteJournal::class,'requireTransaction'))
        ->invoke(null,$db,null));
    if ($db->queries!==[]) throw new RuntimeException('Unmanaged transaction reached SQL');
});
$ok('transaction-wrong-owner-denied',static function()use($deny):void {
    $db=new mysqli();$owner=new ConnexioBBDDSTMT(new mysqli());
    $deny(static fn()=>(new ReflectionMethod(Uc091GroupTierQuoteJournal::class,'requireTransaction'))
        ->invoke(null,$db,$owner));
});
$ok('transaction-closed-denied',static function()use($deny):void {
    $db=new mysqli();$db->active=false;$owner=new ConnexioBBDDSTMT($db);
    $deny(static fn()=>(new ReflectionMethod(Uc091GroupTierQuoteJournal::class,'requireTransaction'))
        ->invoke(null,$db,$owner));
});
$ok('transaction-wrong-isolation-denied',static function()use($deny):void {
    $db=new mysqli();$db->isolation='READ COMMITTED';$owner=new ConnexioBBDDSTMT($db);
    $deny(static fn()=>(new ReflectionMethod(Uc091GroupTierQuoteJournal::class,'requireTransaction'))
        ->invoke(null,$db,$owner));
});
$ok('members-incomplete-clean-eof',static fn()=>$deny(
    static fn()=>$call('lockAndCheckMembers',new mysqli(array_slice($members,0,2)),77,$sealed)
));
$ok('members-extra-row',static fn()=>$deny(
    static fn()=>$call('lockAndCheckMembers',new mysqli([...$members,['104','C01','2026','A1','G','0','80']]),77,$sealed)
));
$ok('members-wrong-total',static fn()=>$deny(
    static fn()=>$call('lockAndCheckMembers',new mysqli([
        $members[0],$members[1],['103','C01','2026','A1','G','M','81.00']
    ]),77,$sealed)
));
$ok('quote-duplicate',static fn()=>$deny(
    static fn()=>$call('findInitialForUpdate',new mysqli([$quote[0],$quote[0]]),77)
));
$ok('quote-first-false-empty',static fn()=>$deny(
    static fn()=>$call('findInitialForUpdate',new mysqli([],['fetch_false_at'=>0,'false_errno'=>0]),77)
));
echo 'UC091 strict fake mysqli journal: '.$pass.' PASS / '.count($fail).' FAIL'.PHP_EOL;
foreach($fail as $error)fwrite(STDERR,'FAIL '.$error.PHP_EOL);
exit($fail?1:0);
