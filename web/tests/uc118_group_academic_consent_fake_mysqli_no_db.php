<?php
declare(strict_types=1);
// Real consent, GET bearer and edition reader; only mysqli IO is synthetic.
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    throw new RuntimeException('Requires php -n without mysqli');
}
class mysqli
{
    public array $queries = [];
    public ?mysqli_stmt $last = null;
    public function __construct(public array $rows, public array $faults = []) {}
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->queries[] = $sql;
        return $this->last = new mysqli_stmt($this->rows, $this->faults);
    }
}
class mysqli_stmt
{
    public int $errno = 0;
    public bool $closed = false;
    public array $arguments = [];
    private array $outputs = [];
    private int $index = 0;
    public function __construct(private array $rows, private array $faults) {}
    public function bind_param(string $types, mixed &...$args): bool
    { $this->arguments = [$types, $args]; return true; }
    public function execute(): bool { return true; }
    public function bind_result(mixed &...$outputs): bool
    { foreach ($outputs as $i => &$value) $this->outputs[$i] =& $value; return true; }
    public function fetch(): ?bool
    {
        $index = $this->index++;
        if (($this->faults['false_at'] ?? null) === $index) return false;
        if (!isset($this->rows[$index])) {
            $this->errno = $this->faults['eof_errno'] ?? 0;
            return null;
        }
        foreach ($this->outputs as $i => &$value) $value = $this->rows[$index][$i] ?? null;
        return true;
    }
    public function close(): bool { $this->closed = true; return true; }
}
require_once __DIR__ . '/../app/inc/Uc118GroupPresentedQuoteGate.php';
$pass = 0; $failures = [];
$check = static function(string $name, callable $action) use (&$pass, &$failures): void {
    try { $action(); ++$pass; }
    catch (Throwable $e) { $failures[] = $name . ': ' . $e::class . ' ' . $e->getMessage(); }
};
$assert = static function(bool $ok): void { if (!$ok) throw new RuntimeException('Assertion failed'); };
$reject = static function(callable $action): void {
    try { $action(); } catch (DomainException|RuntimeException $expected) { return; }
    throw new LogicException('Expected rejection');
};
$context = ['request_key'=>str_repeat('a',32), 'commercial_sha256'=>str_repeat('b',64),
    'course'=>'C01', 'year'=>2026, 'month'=>'B2', 'price_id'=>33];
$academic = ['2026-11-01','2027-01-31','30',null];
$session = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$token = Uc118GroupPresentedQuoteGate::present($session,
    Uc118GroupPresentedQuoteGate::fingerprint($context['commercial_sha256'], 'grup', $academic), 's1', 100);
$_SERVER['REQUEST_METHOD'] = 'POST';
$proof = Uc118GroupPresentedQuoteGate::captureAccepted($session,$context,$academic,'grup',$token,'1','s1',999);
$check('capture-does-not-store-token-or-session-id', static function() use ($assert,$session,$token): void {
    $json=json_encode($session,JSON_THROW_ON_ERROR);
    $assert(!str_contains($json,$token) && !str_contains($json,'"s1"'));
});
$check('cannot-stage-without-entry', static function() use ($reject,$session,$proof,$context): void {
    $db=new mysqli([]);
    $reject(static fn()=>Uc118GroupPresentedQuoteGate::verifyAcceptedLocked($db,$session,$proof,$context,'s1',1001));
    if ($db->queries !== []) throw new RuntimeException('Unauthorized SQL');
});
$check('valid-post-before-ttl-end', static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',999));
$check('entry-keeps-valid-acceptance-after-get-ttl', static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',1001));
$check('entry-at-60-second-boundary', static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',1059));
$check('entry-after-60-second-boundary-rejected', static fn()=>$reject(static fn()=>
    Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',1060)));
$check('future-acceptance-rejected', static fn()=>$reject(static fn()=>
    Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',998)));
$check('slow-transaction-keeps-original-valid-consent', static function() use ($session,$proof,$context,$academic,$assert): void {
    $db=new mysqli([$academic]);
    Uc118GroupPresentedQuoteGate::verifyAcceptedLocked($db,$session,$proof,$context,'s1',9999);
    $assert(count($db->queries)===1 && str_ends_with($db->queries[0],' FOR SHARE')
        && $db->last->closed && $db->last->arguments===['sisi',['C01',2026,'B2',33]]);
});
foreach ([0=>'2026-11-02',1=>'2027-02-01',2=>'40',3=>'2026-10-27'] as $field=>$value) {
    $check('locked-academic-change-'.$field, static function() use ($reject,$session,$proof,$context,$academic,$field,$value):void {
        $changed=$academic;$changed[$field]=$value;$db=new mysqli([$changed]);
        $reject(static fn()=>Uc118GroupPresentedQuoteGate::verifyAcceptedLocked($db,$session,$proof,$context,'s1',1100));
        if (!$db->last->closed) throw new RuntimeException('Statement leaked');
    });
}
foreach ([[],[$academic,$academic]] as $i=>$rows) {
    $check('invalid-edition-cardinality-'.$i, static fn()=>$reject(static fn()=>
        Uc118GroupPresentedQuoteGate::verifyAcceptedLocked(new mysqli($rows),$session,$proof,$context,'s1',1100)));
}
foreach ([['false_at'=>0],['false_at'=>1],['eof_errno'=>2013]] as $i=>$faults) {
    $check('strict-mysqli-'.$i, static fn()=>$reject(static fn()=>
        Uc118GroupPresentedQuoteGate::verifyAcceptedLocked(new mysqli([$academic],$faults),$session,$proof,$context,'s1',1100)));
}
foreach (['accepted_at'=>998,'token'=>str_repeat('c',64),'academic'=>[$academic[0],$academic[1],'40',null],
    'enrollment_type'=>'centre-escolar','session_sha256'=>str_repeat('c',64)] as $field=>$value) {
    $check('proof-tampering-'.$field, static function() use ($reject,$session,$proof,$context,$field,$value):void {
        $p=$proof;$p[$field]=$value;
        $reject(static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$p,$context,'s1',1000));
    });
}
foreach (['course'=>'C02','year'=>2027,'month'=>'A','price_id'=>34,'request_key'=>str_repeat('c',32),
    'commercial_sha256'=>str_repeat('c',64)] as $field=>$value) {
    $check('scope-change-'.$field, static function() use ($reject,$session,$proof,$context,$field,$value):void {
        $c=$context;$c[$field]=$value;
        $reject(static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$c,'s1',1000));
    });
}
$check('wrong-session', static fn()=>$reject(static fn()=>
    Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s2',1000)));
$check('missing-proof', static fn()=>$reject(static fn()=>
    Uc118GroupPresentedQuoteGate::verifyAccepted($session,null,$context,'s1',1000)));
$check('missing-acceptance', static fn()=>$reject(static fn()=>
    Uc118GroupPresentedQuoteGate::verifyAccepted([],$proof,$context,'s1',1000)));
$check('revoked-get-cannot-be-resurrected', static function() use ($reject,$session,$proof,$context):void {
    Uc118GroupPresentedQuoteGate::invalidate($session);
    $reject(static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',1000));
});
$check('acceptance-invalidated', static function() use ($reject,$session,$proof,$context):void {
    Uc118GroupPresentedQuoteGate::invalidate($session);
    $reject(static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',1000));
});
foreach ([['confirmation'=>'0'],['now'=>1001],['token'=>str_repeat('d',64)],['type'=>'other']] as $i=>$changes) {
    $check('invalid-capture-'.$i, static function() use ($reject,$session,$context,$academic,$token,$changes):void {
        $reject(static function() use (&$session,$context,$academic,$token,$changes):void {
            Uc118GroupPresentedQuoteGate::captureAccepted($session,$context,$academic,$changes['type']??'grup',
                $changes['token']??$token,$changes['confirmation']??'1','s1',$changes['now']??999);
        });
    });
}
$check('year-2200-invalid', static function() use ($reject,$session,$proof,$context):void {
    $context['year']=2200;
    $reject(static fn()=>Uc118GroupPresentedQuoteGate::verifyAccepted($session,$proof,$context,'s1',1000));
});
$check('capture-on-GET-invalid', static function() use ($reject,$session,$context,$academic,$token):void {
    $_SERVER['REQUEST_METHOD']='GET';
    $reject(static function() use (&$session,$context,$academic,$token):void {
        Uc118GroupPresentedQuoteGate::captureAccepted($session,$context,$academic,'grup',$token,'1','s1',999);
    });
    $_SERVER['REQUEST_METHOD']='POST';
});
echo 'UC118 academic consent: '.$pass.' PASS / '.count($failures).' FAIL; fake mysqli only'.PHP_EOL;
foreach($failures as $failure) fwrite(STDERR,'FAIL '.$failure.PHP_EOL);
exit($failures ? 1 : 0);
