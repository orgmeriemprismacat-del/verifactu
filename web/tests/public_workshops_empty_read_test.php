<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/PublicWorkshopsListPage.php';
function check(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); }
function reject(callable $fn, string $reason): void {
    try { $fn(); } catch (RuntimeException $e) { check($e->getMessage()===$reason,$reason); return; }
    throw new RuntimeException('Expected '.$reason);
}
final class WorkshopStatementFixture
{
    public int $errno=0;
    public int $num_rows;
    private array $refs=[];
    private int $index=0;
    public bool $executeOk=true, $bufferOk=true, $bindOk=true;
    public ?int $failureAt=null;
    public function __construct(private array $rows) {$this->num_rows=count($rows);}
    public function execute(): bool {return $this->executeOk;}
    public function store_result(): bool {return $this->bufferOk;}
    public function bind_result(&...$refs): bool {$this->refs=$refs;return $this->bindOk;}
    public function fetch(): ?bool {
        if ($this->failureAt===$this->index) {$this->errno=2013;return false;}
        if (!isset($this->rows[$this->index])) return null;
        foreach ($this->refs as $i=>&$ref) { $ref=$this->rows[$this->index][$i]; } unset($ref);
        $this->index++;return true;
    }
}
$m=new ReflectionMethod(PublicWorkshopsListPage::class,'readPreparedRows');
$row=['Un taller & més','/tallers/taller-prova','2027-01-21','Badalona'];
$empty=$m->invoke(null,new WorkshopStatementFixture([]));
check($empty===[],'successful empty SELECT');
check(str_contains(PublicWorkshopsListPage::renderContent($empty),'No hi ha tallers programats actualment.'),'empty message');
check($m->invoke(null,new WorkshopStatementFixture([$row]))===[$row],'real row projection');
$html=PublicWorkshopsListPage::renderContent([$row]);
check(str_contains($html,'Un taller &amp; més') && str_contains($html,'/tallers/taller-prova'),'escaped list');
foreach (['executeOk','bufferOk','bindOk'] as $setting) {
    $s=new WorkshopStatementFixture([]);$s->$setting=false;
    reject(fn()=>$m->invoke(null,$s),$setting==='bindOk'?'WEB_WORKSHOPS_FETCH_FAILED':'WEB_WORKSHOPS_QUERY_EXECUTION_FAILED');
}
$s=new WorkshopStatementFixture([$row]);$s->failureAt=0;reject(fn()=>$m->invoke(null,$s),'WEB_WORKSHOPS_FETCH_FAILED');
$s=new WorkshopStatementFixture([]);$s->num_rows=1;reject(fn()=>$m->invoke(null,$s),'WEB_WORKSHOPS_FETCH_FAILED');
$s=new WorkshopStatementFixture([$row]);$s->num_rows=0;reject(fn()=>$m->invoke(null,$s),'WEB_WORKSHOPS_FETCH_FAILED');
$s=new WorkshopStatementFixture(array_fill(0,101,$row));reject(fn()=>$m->invoke(null,$s),'WEB_WORKSHOPS_ROWS_EXCESSIVE');
reject(fn()=>PublicWorkshopsListPage::renderContent([$row,$row]),'WEB_WORKSHOPS_DUPLICATE');
reject(fn()=>PublicWorkshopsListPage::renderContent([['taller','https://outside.example','2027-01-21','Badalona']]),'WEB_WORKSHOPS_INVALID_ROW');
echo "PASS: empty, valid, failed and truncated workshop queries; render and URL guards\n";
