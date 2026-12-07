<?php
declare(strict_types=1);
/**
 * PREPARED ONLY. Native PHP is expressly deferred for UC087.
 * Run later: php -n intranet/tests/uc087-summary-read-failclosed-no-db.php
 * In-memory mysqli model; no connection, SQL execution, session or transport.
 */
if (extension_loaded('mysqli') || class_exists('mysqli_stmt', false) || class_exists('ConnexioWeb', false)) {
    throw new RuntimeException('UC087_SYNTHETIC_READER_REQUIRED: run with php -n');
} else {
// Conditional declarations avoid registering the model before the guard runs.
final class mysqli_stmt
{
    public int $num_rows;
    public int $errno=0;
    public bool $bindOk=true, $executeOk=true, $storeOk=true, $resultBindOk=true;
    public bool $errorAtEnd=false;
    public ?int $falseAt=null, $prematureAt=null;
    public int $fetchCalls=0, $executeCalls=0, $storeCalls=0;
    public string $types='';
    public array $parameters=[];
    private array $refs=[];
    private int $cursor=0;
    public function __construct(public array $rows)
    {
        $this->num_rows=count($rows);
    }
    public function bind_param(string $types, mixed &...$parameters): bool
    {
        $this->types=$types; $this->parameters=array_values($parameters);
        return $this->bindOk;
    }
    public function execute(): bool { ++$this->executeCalls; return $this->executeOk; }
    public function store_result(): bool { ++$this->storeCalls; return $this->storeOk; }
    public function bind_result(mixed &...$refs): bool
    {
        $this->refs=&$refs; return $this->resultBindOk;
    }
    public function fetch(): ?bool
    {
        ++$this->fetchCalls;
        if ($this->falseAt === $this->cursor) return false;
        if ($this->prematureAt === $this->cursor || $this->cursor >= count($this->rows)) {
            if ($this->errorAtEnd) $this->errno=1;
            return null;
        }
        foreach ($this->rows[$this->cursor++] as $index=>$value) $this->refs[$index]=$value;
        return true;
    }
}
final class ConnexioWeb
{
    public array $queries=[];
    public function __construct(public mysqli_stmt $statement) {}
    public function prepare(string $sql): mysqli_stmt
    {
        $this->queries[]=$sql; return $this->statement;
    }
}
}
require_once dirname(__DIR__) . '/UC116DiscountSummary.php';
require_once dirname(__DIR__) . '/UC116DiscountSummaryReader.php';
$checks=0;
$check=static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new LogicException('UC087_SUMMARY_READ: '.$label);
    ++$checks;
};
$reject=static function (callable $call, string $label, int $status=503) use ($check): void {
    try { $call(); }
    catch (RuntimeException $error) {
        $check($error->getCode()===$status, $label.' rejects with expected status');
        return;
    }
    throw new LogicException('UC087_SUMMARY_READ: unexpected partial success '.$label);
};
$rows=static function (int $count): array {
    $all=[];
    for ($i=0; $i<$count; ++$i) {
        // Synthetic data only, in the same nine-column binding order.
        $all[]=[1000-$i,2000-$i,'DEMO','2026','10','5','0','100.00','0.00'];
    }
    return $all;
};
$reader=new UC116DiscountSummaryReader();
$invoke=static function (string $mode, mysqli_stmt $stmt) use ($reader): mixed {
    $web=new ConnexioWeb($stmt);
    return match ($mode) {
        'detail'=>$reader->detail($web,42),
        'search'=>$reader->searchDocument($web,'ab.cd/12345'),
        'history'=>$reader->historicPage($web,1001),
    };
};
foreach (['detail','search','history'] as $mode) {
    foreach (['bindOk','executeOk','storeOk','resultBindOk'] as $phase) {
        $stmt=new mysqli_stmt($rows(1)); $stmt->$phase=false;
        $reject(static fn()=>$invoke($mode,$stmt),$mode.' '.$phase);
        $check($stmt->fetchCalls===0,$mode.' cannot fetch after '.$phase.' fails');
        if ($phase==='bindOk') $check($stmt->executeCalls===0,$mode.' cannot execute after bind failure');
        if ($phase==='executeOk') $check($stmt->storeCalls===0,$mode.' cannot store after execute failure');
    }
    foreach ([0,1] as $at) {
        $stmt=new mysqli_stmt($rows(1)); $stmt->falseAt=$at;
        $reject(static fn()=>$invoke($mode,$stmt),$mode.' false fetch at '.$at);
    }
    $stmt=new mysqli_stmt($rows(1)); $stmt->prematureAt=0;
    $reject(static fn()=>$invoke($mode,$stmt),$mode.' premature EOF after stored count');
    $stmt=new mysqli_stmt($rows(1)); $stmt->errorAtEnd=true;
    $reject(static fn()=>$invoke($mode,$stmt),$mode.' terminal driver error at expected count');
}
$detail=new mysqli_stmt($rows(1));
$entry=$invoke('detail',$detail);
$check($entry['id_insc']===1000 && $entry['may_pay']===false && $entry['may_decide']===false,
    'complete detail retains metadata-only presentation');
$check($detail->fetchCalls===2,'detail verifies normal EOF after the row');
$reject(static fn()=>$invoke('detail',new mysqli_stmt([])),'missing detail',409);
$reject(static fn()=>$invoke('detail',new mysqli_stmt($rows(2))),'ambiguous detail',409);
foreach ([['search',20],['history',50]] as [$mode,$visible]) {
    $empty=new mysqli_stmt([]);
    $page=$invoke($mode,$empty);
    $check($page['entries']===[] && $page['has_more']===false,$mode.' complete empty result accepted');
    $check($empty->fetchCalls===1,$mode.' empty result verifies EOF');
    $full=new mysqli_stmt($rows($visible+1));
    $page=$invoke($mode,$full);
    $check(count($page['entries'])===$visible && $page['has_more']===true,$mode.' visible limit retained');
    $check($full->fetchCalls===$visible+2,$mode.' consumes sentinel and EOF');
    $check(!array_key_exists('dni',$page['entries'][0])&&!array_key_exists('DNI',$page['entries'][0]),
        $mode.' never adds raw document to response');
    foreach ([1,$visible,$visible+1] as $at) {
        $broken=new mysqli_stmt($rows($visible+1)); $broken->falseAt=$at;
        $reject(static fn()=>$invoke($mode,$broken),$mode.' partial/sentinel/EOF failure '.$at);
    }
    $truncated=new mysqli_stmt($rows($visible+1)); $truncated->prematureAt=$visible;
    $reject(static fn()=>$invoke($mode,$truncated),$mode.' sentinel is missing');
    $extra=new mysqli_stmt($rows(2)); $extra->num_rows=1;
    $reject(static fn()=>$invoke($mode,$extra),$mode.' more rows than stored count');
    $oversized=new mysqli_stmt($rows($visible+2));
    $reject(static fn()=>$invoke($mode,$oversized),$mode.' stored count exceeds SQL bound');
}
$fullDocument=str_repeat('A',30);
$exact=new mysqli_stmt([]);
$web=new ConnexioWeb($exact);
$reader->searchDocument($web,strtolower($fullDocument));
$check($exact->types==='s'&&$exact->parameters===[$fullDocument],'thirty-character document remains full and bound');
$check(str_contains($web->queries[0],'WHERE DNI=? ORDER BY ID DESC LIMIT 21'),'exact bounded document predicate retained');
$history=new mysqli_stmt($rows(51)); $page=$invoke('history',$history);
$check($page['next_before']==='951','history cursor remains last visible row, not look-ahead row');
echo "UC087 summary read failure: $checks PASS / 0 FAIL (synthetic mysqli, no DB)\n";
