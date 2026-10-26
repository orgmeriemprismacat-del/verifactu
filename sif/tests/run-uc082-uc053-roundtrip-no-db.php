<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
if (!class_exists(\Prisma\Sif\Repository\PdoLegacyDivergenceStore::class)
    || !class_exists(\Prisma\Sif\Service\SifLegacyReconciliationService::class)) {
    fwrite(STDERR, "NO EXECUTAT: requires #918 item workflow; no copied substitute.\n"); exit(77);
}
// Reuse the existing UC-082 SQL fixture and execute its baseline checks first.
require __DIR__ . '/run-uc082-batch-no-db.php';

use Prisma\Sif\Repository\PdoLegacyDivergenceStore;
use Prisma\Sif\Repository\LegacyReconciliationRunRepository;
use Prisma\Sif\Service\LegacyReconciliationBatchService;
use Prisma\Sif\Service\LegacyDivergenceContract as C;
use Prisma\Sif\Service\LegacyDivergenceSource;
use Prisma\Sif\Service\SifLegacyReconciliationService;

/** Bridge both real repositories to the same synthetic rows; not a DB engine. */
final class Uc082ItemBridge extends PDO
{
    public bool $active = false;
    public array $events = [];
    public function __construct(public Uc082Pdo $batch) {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function commit(): bool { $this->active = false; return true; }
    public function rollBack(): bool { $this->active = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return new Uc082ItemBridgeStatement($this, $query);
    }
    public function rows(string $sql, array $a): array {
        if (str_contains($sql, 'information_schema')) return array_map(
            fn($t) => ['TABLE_NAME'=>$t,'ENGINE'=>'InnoDB'], $a);
        if (str_contains($sql, 'GET_LOCK') || str_contains($sql, 'RELEASE_LOCK')) return [[1]];
        if (str_contains($sql, 'FROM reconciliation_item i INNER JOIN')) {
            $i = $this->batch->items[$a[0]] ?? null;
            return $i === null ? [] : [$i + $this->batch->runs[$i['UUID_RUN']]];
        }
        if (str_contains($sql, 'FROM sif_audit_event')) {
            if (str_contains($sql, 'UUID_EVENT=?')) return isset($this->events[$a[0]])
                ? [['CHANGESET_JSON'=>json_encode($this->events[$a[0]], JSON_THROW_ON_ERROR)]] : [];
            foreach (array_reverse($this->events) as $event) {
                if ($event['uuid_item'] === $a[0] && in_array($event['result'],['RESOLVED','PENDING'],true))
                    return [['CHANGESET_JSON'=>json_encode($event, JSON_THROW_ON_ERROR)]];
            }
            return [];
        }
        if (str_contains($sql, 'INSERT INTO sif_audit_event')) {
            $event=json_decode($a[12],true,64,JSON_THROW_ON_ERROR);
            $this->events[$a[0]]=$event; return [];
        }
        if (str_contains($sql, 'UPDATE reconciliation_item SET')) {
            $this->batch->items[$a[4]]['RESOLUTION_STATUS']=$a[0];
            $this->batch->items[$a[4]]['RESOLUTION_ACTION']=$a[1];
            $this->batch->items[$a[4]]['RESOLVED_BY']=$a[2]; return [];
        }
        if (str_contains($sql, 'FROM reconciliation_item WHERE')) return [$this->batch->items[$a[0]]];
        throw new RuntimeException('Unexpected roundtrip fixture SQL');
    }
}
final class Uc082ItemBridgeStatement extends PDOStatement
{
    private array $result=[];
    public function __construct(private Uc082ItemBridge $db, private string $sql) {}
    public function execute(?array $params=null): bool { $this->result=$this->db->rows($this->sql,$params??[]);return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->result; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return $this->result[0]??false; }
    public function fetchColumn(int $column=0): mixed { return isset($this->result[0])?array_values($this->result[0])[$column]:false; }
}
$batchDb = new Uc082Pdo();
$batch = new LegacyReconciliationBatchService($planner,
    new LegacyReconciliationRunRepository($batchDb,new \Prisma\Sif\Domain\UuidGenerator()));
[$manifest,$sifBytes,$webBytes]=bundle082();
$manifest['rule_version']='UC082-IDENTITY-V2';
$created=$batch->run($manifest,$sifBytes,$webBytes,$actor);
foreach ($batchDb->items as $id=>$row) {
    $e=json_decode($row['DIFFERENCE_JSON'],true)['evidence'];
    if (($e['source_id']??null)==='101') { $itemId=$id;$invoice=$e['uuid_factura'];break; }
}
if (!isset($itemId)) throw new RuntimeException('Missing actual UC-082 individual item');
$frozen=$batchDb->items[$itemId]['DIFFERENCE_JSON'];
// Simulate JSON storage member normalization before either consumer reads it.
$decoded=json_decode($frozen,true);$decoded['evidence']=array_reverse($decoded['evidence'],true);
$batchDb->items[$itemId]['DIFFERENCE_JSON']=json_encode(array_reverse($decoded,true));
$source = new class($invoice) implements LegacyDivergenceSource {
    public int $reads=0;
    public function __construct(private string $invoice) {}
    public function read(array $scope): array {
        $this->reads++;
        $s=['inventory_mode'=>'FULL','detail_version'=>1,'scope_complete'=>true,'requested_scope'=>$scope,
            'sif_invoices'=>[['uuid_factura'=>$this->invoice,'num_visible'=>'F26-1','tipus_factura'=>'F1',
                'estat_factura'=>'ISSUED','estat_cobrament'=>'PAID','total'=>'100.00','paid_amount'=>'100.00',
                'calculated_payment_state'=>'PAID','enrollment_count'=>1,'economic_scope_simple'=>true]],
            'sif_relations'=>[['uuid_factura'=>$this->invoice,'source_type'=>'INSCRIPCIO','source_id'=>'101',
                'relation_type'=>'ORIGIN','line_id'=>'1','factura_relacionada'=>'8','idpag'=>'20']],
            'legacy_inscriptions'=>[['id'=>'101','idpag'=>'20','factura_relacionada'=>'8',
                'due_amount'=>'100.00','paid_amount'=>'100.00','payment_date'=>'2026-10-16',
                'summary_markers'=>[['uuid_factura'=>$this->invoice,'num_visible'=>'F26-1','estat_cobrament'=>'PAID']]]],
            'web_relations'=>[['uuid_factura'=>$this->invoice,'factura_relacionada'=>'8',
                'document_type'=>'INVOICE','sync_state'=>'VERIFIED']]];
        return ['snapshot'=>$s,'state_hash'=>C::hash($s),
            'read_started_at'=>'2026-10-16T12:00:00Z','read_finished_at'=>'2026-10-16T12:00:01Z'];
    }
};
$bridge=new Uc082ItemBridge($batchDb);
$resolver=new SifLegacyReconciliationService($source,
    new PdoLegacyDivergenceStore($bridge,'development'),['TECH'],['TECH']);
$operator=['actor_id'=>'operator','roles'=>['TECH'],'request_id'=>'resolve-1','correlation_id'=>'roundtrip'];
$before=$resolver->inspect($itemId,$operator);
check082($before['resolution_status']==='PENDING','roundtrip UC053 accepts actual V2 frozen item despite member order');
$resolved=$resolver->resolve($itemId,$before['version'],'RECHECK','OBSERVED_MATCH',$operator);
check082($resolved['resolution_status']==='RESOLVED' && $source->reads===2,'roundtrip real UC053 service resolves supported simple case after two reads');
$replay=$batch->run($manifest,$sifBytes,$webBytes,$actor);
check082($replay['uuid_run']===$created['uuid_run'] && $batchDb->items[$itemId]['RESOLUTION_STATUS']==='RESOLVED',
    'roundtrip batch replay preserves real UC053 resolution');
check082(json_decode($batchDb->items[$itemId]['DIFFERENCE_JSON'],true)==json_decode($frozen,true),
    'roundtrip neither repository changes the frozen evidence');
$again=$resolver->resolve($itemId,$before['version'],'RECHECK','OBSERVED_MATCH',$operator);
check082($again['idempotency_reused'] && $source->reads===2 && count($bridge->events)===2,
    'roundtrip resolver retry reuses durable intent and terminal receipt');
check082(!$replay['financially_verified'] && !$replay['uc082_complete'] && count($batchDb->incidents)===1,
    'roundtrip individual resolution neither closes global financial gap nor duplicates incident');
echo "UC082_UC053_ROUNDTRIP: 6 PASS / 0 FAIL after 66 baseline checks; PDO doubles, synthetic source, no MySQL/E2E\n";
