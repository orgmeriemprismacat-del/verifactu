<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\RedsysProductionWriters as Writers;
function expect(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); }
final class SchemaFixture extends PDO {
    public array $queries=[];
    public function __construct(public array $tables) {}
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        expect(str_starts_with($query,'SELECT '),'no DDL/DML');
        $this->queries[]=$query;
        return new SchemaStatement($this->tables,str_contains($query,'information_schema.TABLES'));
    }
}
final class SchemaStatement extends PDOStatement {
    private string $table='';
    public function __construct(private array $tables,private bool $tableQuery) {}
    public function execute(?array $params=null):bool {$this->table=$params[0];return true;}
    public function fetchColumn(int $column=0):mixed {return isset($this->tables[$this->table])?1:false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->tables[$this->table]??[];}
    public function closeCursor():bool{return true;}
}
$state=['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','VERSION_NO','NUM_VISIBLE','ESTAT_COBRAMENT','SNAPSHOT_HASH','PROJECTION_KEY','UPDATED_AT'];
$history=array_merge(array_slice($state,0,-1),['RECORDED_AT']);
$web=new SchemaFixture([]);
$checks=[];
Writers::schemaChecks($web,'web',$checks);
expect(count($checks)===4 && !in_array(true,$checks,true),'PROD missing tables all false');
expect(count($web->queries)===2,'absent tables do not prepare writes');
$web->tables=['sif_legacy_summary_state'=>$state,'sif_legacy_summary_history'=>$history];
Writers::schemaChecks($web,'web',$checks);
expect(!in_array(false,$checks,true),'DEV canonical schema passes');
array_pop($web->tables['sif_legacy_summary_history']);
Writers::schemaChecks($web,'web',$checks);
expect($checks['uc047_web_history'] && !$checks['uc047_web_history_columns'],'partial history blocked');
$sif=new SchemaFixture([
 'sif_legacy_summary_revision'=>['UUID_FACTURA','VERSION_NO','SNAPSHOT_HASH','LAST_CHECKED_AT'],
 'sif_legacy_summary_projection'=>['PROJECTION_KEY','UUID_FACTURA','UUID_PAYMENT','PAYLOAD_JSON','STATUS','ATTEMPTS','LAST_ERROR_CODE','CREATED_AT','UPDATED_AT'],
 'sif_legacy_summary_projection_item'=>['PROJECTION_KEY','SOURCE_TYPE','SOURCE_ID','RESULT','LAST_ERROR_CODE','UPDATED_AT'],
 'sif_legacy_summary_projection_event'=>['ID','PROJECTION_KEY','ACTION','ACTOR_ID','REASON_CODE','OUTCOMES_JSON','CREATED_AT'],
]);
$checks=[];
Writers::schemaChecks($sif,'sif',$checks);
expect(!$checks['uc047_sif_projection_columns'],'missing SUPERSEDED_BY flagged');
$sif->tables['sif_legacy_summary_projection'][]='SUPERSEDED_BY';
Writers::schemaChecks($sif,'sif',$checks);
expect(count($checks)===8 && !in_array(false,$checks,true),'canonical SIF schema accepted');
expect(array_diff(array_keys($checks),Writers::diagnosticKeys())===[],'all schema diagnostics safe');
expect(!in_array('secret',Writers::diagnosticKeys(),true),'no arbitrary diagnostic keys');
echo "PASS: UC047 schema missing/partial/complete contracts and read-only probes\n";
