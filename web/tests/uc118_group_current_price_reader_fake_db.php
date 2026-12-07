<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/inc/Uc118GroupCurrentPriceGuard.php';

final class Uc118FakePriceDb
{
    public array $calls = [];
    public function __construct(private array $answers, public array $fetchFaults = []) {}
    public function prepare(string $query): Uc118FakePriceStatement
    {
        $step = count($this->calls);
        $this->calls[] = ['query'=>$query, 'types'=>null, 'params'=>[]];
        return new Uc118FakePriceStatement($this, $step, $this->answers[$step] ?? [], $this->fetchFaults[$step] ?? []);
    }
    public function storeArgs(int $i, string $types, array $args): void
    {
        $this->calls[$i]['types'] = $types;
        $this->calls[$i]['params'] = $args;
    }
}
final class Uc118FakePriceStatement
{
    public int $errno = 0;
    private array $bound = [];
    private int $cursor = 0;
    private bool $closed = false;
    public function __construct(private Uc118FakePriceDb $db, private int $step, private array $rows, private array $faults = []) {}
    public function bind_param(string $types, &...$params): bool
    {
        $this->db->storeArgs($this->step, $types, $params);
        return true;
    }
    public function execute(): bool { return true; }
    public function bind_result(&...$refs): bool
    {
        foreach ($refs as &$ref) { $this->bound[] = &$ref; }
        return true;
    }
    public function fetch(): ?bool
    {
        if (($this->faults['false_at'] ?? null) === $this->cursor) {
            ++$this->cursor;
            $this->errno = (int) ($this->faults['false_errno'] ?? 0);
            return false;
        }
        if ($this->cursor >= count($this->rows)) {
            $this->errno = (int) ($this->faults['eof_errno'] ?? 0);
            return null;
        }
        $row = $this->rows[$this->cursor++];
        foreach ($row as $i => $value) { $this->bound[$i] = $value; }
        return true;
    }
    public function close(): void { $this->closed = true; }
}

$passes = 0;
$fails = 0;
function assertUc118(bool $condition, string $label): void
{
    global $passes, $fails;
    if ($condition) { ++$passes; }
    else { ++$fails; fwrite(STDERR, "FAIL: $label\n"); }
}
function raisesUc118(callable $test, string $expected): bool
{
    try { $test(); return false; }
    catch (Throwable $e) { return $e->getMessage() === $expected; }
}
$guard = new Uc118GroupCurrentPriceGuard();
$valid = new Uc118FakePriceDb([
    [['15','30']], // exact course and edition PRICE ID
    [['100.00']], // one current base price
    [['TOTS','TOTS','3', '0', '79.99']], // 0 is open-ended max in legacy WEB
]);
$offer = $guard->loadCurrent($valid, 'CURS-A', 2026, '10', 4);
assertUc118($offer === ['priceId'=>15, 'min'=>3, 'max'=>null, 'price'=>'79.99', 'base'=>'100.00'], 'current tier loaded and normalized');
assertUc118($offer['priceId'] === 15, 'selected edition price category preserved');
assertUc118(count($valid->calls) === 3, 'exactly three read-only queries');
assertUc118($valid->calls[0]['types'] === 'sis' && $valid->calls[0]['params'] === ['CURS-A',2026,'10'], 'course id and edition bound');
assertUc118(str_contains($valid->calls[0]['query'], 'ID_PREU, HORES'), 'course hours read for scoped tier');
assertUc118(str_contains($valid->calls[2]['query'], 'SELECT CURS, MES, NUM_ALUMN_MIN'), 'tier CURS/MES scope must be read');

assertUc118(str_contains($valid->calls[0]['query'], "ESTAT NOT IN ('0','T')"), 'canceled and closed editions excluded');
assertUc118($valid->calls[1]['types'] === 'i' && $valid->calls[1]['params'] === [15], 'base price ID bound');
assertUc118($valid->calls[2]['types'] === 'iii' && $valid->calls[2]['params'] === [15,4,4], 'current member count bound');
assertUc118(str_contains($valid->calls[2]['query'], 'CURRENT_TIMESTAMP'), 'timestamp validity used for tiers');
assertUc118(str_contains($valid->calls[2]['query'], 'NUM_ALUMN_MAX = 0'), 'open-ended legacy max recognized');
assertUc118(!str_contains(implode(' ', array_column($valid->calls, 'query')), 'INSERT'), 'read-only (no INSERT)');
Uc118GroupCurrentPriceGuard::assertSameOffer(
    ['min'=>3, 'max'=>null, 'price'=>'79.99', 'base'=>'100.00'], $offer, 4
);
assertUc118(true, 'authoritative current price matches frozen offer');
$changed = new Uc118FakePriceDb([[['15','30']], [['100']], [['TOTS','TOTS','3','0','79.98']]]);
assertUc118(raisesUc118(function () use ($guard, $changed) {
    $current = $guard->loadCurrent($changed, 'CURS-A', 2026, '10', 4);
    Uc118GroupCurrentPriceGuard::assertSameOffer(
        ['min'=>3,'max'=>null,'price'=>'79.99','base'=>'100'], $current, 4
    );
}, 'UC118_GROUP_OFFER_STALE'), 'changes require renewed acceptance');
$missingCourse = new Uc118FakePriceDb([[]]);
assertUc118(raisesUc118(fn()=>$guard->loadCurrent($missingCourse, 'CURS-A', 2026, '10', 4), 'UC118_GROUP_COURSE_NOT_AVAILABLE'), 'missing/public=false edition rejected');
$multipleCourses = new Uc118FakePriceDb([[['15'],['16']]]);
assertUc118(raisesUc118(fn()=>$guard->loadCurrent($multipleCourses, 'CURS-A', 2026, '10', 4), 'UC118_GROUP_COURSE_NOT_AVAILABLE'), 'ambiguous editions rejected');
// The DB tariff identity is an INT, not a best-effort cast of PHP text.
foreach (['0', '015', '-15', '15e0', '99999999999999999999999999999'] as $badId) {
    $badDb = new Uc118FakePriceDb([[[$badId,'30']]]);
    assertUc118(raisesUc118(
        fn()=>$guard->loadCurrent($badDb,'CURS-A',2026,'10',4),
        'UC118_GROUP_PRICE_SOURCE_INVALID'
    ), 'malformed or overflowing price ID rejected: '.$badId);
}
$duplicateTiers = new Uc118FakePriceDb([[['15','30']], [['100']], [['TOTS','TOTS','3','5','80'],['TOTS','TOTS','4','8','80']]]);
assertUc118(raisesUc118(fn()=>$guard->loadCurrent($duplicateTiers, 'CURS-A', 2026, '10', 4), 'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS'), 'overlapping tiers rejected');
$wrongScope = new Uc118FakePriceDb([[['15','30']], [['100']], [['OTHER','10','3','0','80']]]);
assertUc118(raisesUc118(
    fn()=>$guard->loadCurrent($wrongScope,'CURS-A',2026,'10',4),
    'UC118_GROUP_TIER_SCOPE_MISMATCH'
), 'other course may not borrow ID_PREU scoped tier');
$wrongEdition = new Uc118FakePriceDb([[['15','30']], [['100']], [['CURS-A','11','3','0','80']]]);
assertUc118(raisesUc118(
    fn()=>$guard->loadCurrent($wrongEdition,'CURS-A',2026,'10',4),
    'UC118_GROUP_TIER_SCOPE_MISMATCH'
), 'wrong edition tier must be rejected');
$validHours = new Uc118FakePriceDb([[['15','30']], [['100']], [['30','10','3','0','80']]]);
assertUc118($guard->loadCurrent($validHours,'CURS-A',2026,'10',4)['price'] === '80', 'hours-specific scope works');
$missingBase = new Uc118FakePriceDb([[['15','30']], []]);
assertUc118(raisesUc118(fn()=>$guard->loadCurrent($missingBase, 'CURS-A', 2026, '10', 4), 'UC118_GROUP_BASE_PRICE_AMBIGUOUS'), 'missing base rejected');
$missingTier = new Uc118FakePriceDb([[['15','30']], [['100']], []]);
assertUc118(raisesUc118(fn()=>$guard->loadCurrent($missingTier, 'CURS-A', 2026, '10', 4), 'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS'), 'missing tier rejected');
assertUc118(raisesUc118(fn()=>$guard->loadCurrent($valid, 'CURS-A', 2026, '10', 2), 'UC118_GROUP_COURSE_SCOPE_INVALID'), 'less than three rejected before DB');
foreach ([
    ['CURS-A',2026,'10',501],
    [str_repeat('X',11),2026,'10',3],
    ['CURS-A',2200,'10',3],
    ['CURS-A',2026,'ABC',3],
] as [$badCode,$badYear,$badEdition,$badMembers]) {
    $before=count($valid->calls);
    assertUc118(raisesUc118(
        fn()=>$guard->loadCurrent($valid,$badCode,$badYear,$badEdition,$badMembers),
        'UC118_GROUP_COURSE_SCOPE_INVALID'
    ), 'invalid scope rejected before DB');
    assertUc118(count($valid->calls)===$before, 'invalid scope must not query DB');
}

// Final transaction mode must lock each source (course, base and tier),
// whereas the pre-SMTP read must remain nonlocking.
$locked = new Uc118FakePriceDb([[['15','30']], [['100.00']], [['TOTS','TOTS','3','0','79.99']]]);
$lockedOffer = $guard->loadCurrent($locked, 'CURS-A', 2026, '10', 4, true);
assertUc118($lockedOffer === $offer, 'locked recheck yields same offer');
assertUc118(count($locked->calls) === 3, 'locked recheck visits three sources');
assertUc118(str_contains($locked->calls[0]['query'], 'FOR UPDATE'), 'course locked');
assertUc118(str_contains($locked->calls[1]['query'], 'FOR UPDATE'), 'base price locked');
assertUc118(str_contains($locked->calls[2]['query'], 'FOR UPDATE'), 'group tier locked');
assertUc118(!str_contains($valid->calls[0]['query'], 'FOR UPDATE'), 'preflight course not locked');
assertUc118(!str_contains($valid->calls[1]['query'], 'FOR UPDATE'), 'preflight base not locked');
assertUc118(!str_contains($valid->calls[2]['query'], 'FOR UPDATE'), 'preflight tier not locked');
$lockedStale = new Uc118FakePriceDb([[['15','30']], [['100.00']], [['TOTS','TOTS','3','0','79.98']]]);
assertUc118(raisesUc118(function () use ($guard, $lockedStale) {
    $lockedPrice = $guard->loadCurrent($lockedStale, 'CURS-A', 2026, '10', 4, true);
    Uc118GroupCurrentPriceGuard::assertSameOffer(
        ['min'=>3,'max'=>null,'price'=>'79.99','base'=>'100'], $lockedPrice, 4
    );
}, 'UC118_GROUP_OFFER_STALE'), 'changed tier under final recheck rejected');
$otherEdition = new Uc118FakePriceDb([[['16','30']], [['100.00']], [['TOTS','TOTS','3','0','79.99']]]);
$nextEditionOffer = $guard->loadCurrent($otherEdition, 'CURS-A', 2026, '11', 4);
assertUc118($nextEditionOffer['priceId'] === 16, 'next edition preserves a different ID_PREU');
assertUc118($nextEditionOffer['price'] === $offer['price'], 'two editions may share identical money');
assertUc118(raisesUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSamePriceId(
        $offer['priceId'], $nextEditionOffer['priceId']
    ),
    'UC118_GROUP_OFFER_STALE'
), 'different price category requires renewed acceptance despite equal money');
assertUc118($otherEdition->calls[0]['params'] === ['CURS-A',2026,'11'], 'new edition lookup stays exact');
// All three authoritative source reads require a true null EOF; false is
// a database failure even when mysqli_stmt::errno was unexpectedly left 0.
$goodRows = [[['15','30']], [['100.00']], [['TOTS','TOTS','3','0','79.99']]];
foreach ([0=>'course',1=>'base',2=>'tier'] as $stage=>$label) {
    foreach ([0,1] as $at) {
        $faultDb = new Uc118FakePriceDb($goodRows,[$stage=>['false_at'=>$at,'false_errno'=>0]]);
        assertUc118(raisesUc118(
            fn()=>$guard->loadCurrent($faultDb,'CURS-A',2026,'10',4,$at===1),
            'UC118_GROUP_PRICE_READ_FAILED'
        ),'false mysqli fetch must reject '.$label.' at position '.$at);
    }
    $faultDb = new Uc118FakePriceDb($goodRows,[$stage=>['eof_errno'=>2013]]);
    assertUc118(raisesUc118(
        fn()=>$guard->loadCurrent($faultDb,'CURS-A',2026,'10',4,true),
        'UC118_GROUP_PRICE_READ_FAILED'
    ),'errored null EOF must reject '.$label);
}

echo "UC-118 group price reader fake DB: $passes PASS, $fails FAIL (no MySQL)\n";
exit($fails ? 1 : 0);
