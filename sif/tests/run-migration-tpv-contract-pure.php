<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\MigrationRunner;

final class TpvContractRows extends PDOStatement {
    public function __construct(private array $rows) {}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
final class TpvContractPdo extends PDO {
    public function __construct(private array $ledger,private string $failure){}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if (!str_starts_with(ltrim($query),'SELECT')) throw new RuntimeException('Non-read-only SQL');
        if (str_contains($query,'SELECT TABLE_NAME FROM information_schema.TABLES')) return new TpvContractRows(['sif_schema_migration','sif_seed_migration','reconciliation_run','reconciliation_item']);
        if (str_contains($query,'SELECT MIGRATION_FILE, SHA256')) return new TpvContractRows($this->ledger);
        if (str_contains($query,'SELECT SEED_FILE, SHA256')) return new TpvContractRows([]);
        if (str_contains($query,'SELECT TABLE_NAME, COLUMN_NAME FROM')) return new TpvContractRows(['reconciliation_run'=>['ID','STARTED_BY'],'reconciliation_item'=>['ID','RESOLVED_BY']]);
        if (str_contains($query,'COLUMN_TYPE, IS_NULLABLE')) {
            $specs=[
                'reconciliation_run'=>['ID'=>['bigint','NO'],'RECONCILIATION_TYPE'=>['varchar(50)','NO'],'IDEMPOTENCY_KEY'=>['varchar(140)','NO'],'STARTED_BY'=>['varchar(120)','YES'],'CORRELATION_ID'=>['varchar(120)','NO']],
                'reconciliation_item'=>['ID'=>['bigint','NO'],'SOURCE_REFERENCE'=>['varchar(120)','YES'],'RESOLVED_BY'=>['varchar(120)','YES'],'RESOLVED_AT'=>['datetime(6)','YES']],
            ];
            $rows=[];foreach($specs as $table=>$cols)foreach($cols as $col=>[$type,$null])$rows[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$col,'COLUMN_TYPE'=>($this->failure==='type'&&$table==='reconciliation_run'&&$col==='ID')?'int':$type,'IS_NULLABLE'=>$null];
            return new TpvContractRows($rows);
        }
        if (str_contains($query,'information_schema.KEY_COLUMN_USAGE')) {
            $rows=[];foreach(['UUID_RUN'=>['reconciliation_run','UUID_RUN'],'UUID_FACTURA'=>['factura','UUID_FACTURA'],'UUID_PAYMENT'=>['payment_transaction','UUID_PAYMENT']] as $key=>[$table,$column])$rows[]=['COLUMN_NAME'=>$key,'REFERENCED_TABLE_NAME'=>$table,'REFERENCED_COLUMN_NAME'=>$column];
            if($this->failure==='fk')array_pop($rows);
            return new TpvContractRows($rows);
        }
        if (str_contains($query,'information_schema.STATISTICS')) {
            $rows=[
                ['TABLE_NAME'=>'reconciliation_run','INDEX_NAME'=>'uuid','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'UUID_RUN'],
                ['TABLE_NAME'=>'reconciliation_run','INDEX_NAME'=>'idem','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'IDEMPOTENCY_KEY'],
                ['TABLE_NAME'=>'reconciliation_item','INDEX_NAME'=>'uuid','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'UUID_ITEM'],
            ];
            if($this->failure==='run-index')array_shift($rows);
            if($this->failure==='item-index')array_pop($rows);
            if($this->failure==='composite')$rows[]=['TABLE_NAME'=>'reconciliation_run','INDEX_NAME'=>'uuid','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>2,'COLUMN_NAME'=>'CORRELATION_ID'];
            return new TpvContractRows($rows);
        }
        throw new RuntimeException('Unexpected SQL: '.$query);
    }
}
$dir=sys_get_temp_dir().'/tpv-migration-'.bin2hex(random_bytes(8));
mkdir($dir.'/migrations',0700,true);mkdir($dir.'/seeds',0700);
$first="CREATE TABLE IF NOT EXISTS reconciliation_run (\nID BIGINT NOT NULL,\nSTARTED_BY VARCHAR(120) NULL\n) ENGINE=InnoDB;\nCREATE TABLE IF NOT EXISTS reconciliation_item (\nID BIGINT NOT NULL,\nRESOLVED_BY VARCHAR(120) NULL\n) ENGINE=InnoDB;\n";
$second="CREATE TABLE IF NOT EXISTS reconciliation_run (\nID BIGINT NOT NULL,\nNONCANONICAL VARCHAR(10) NULL\n) ENGINE=InnoDB;\nCREATE TABLE IF NOT EXISTS reconciliation_item (\nID BIGINT NOT NULL\n) ENGINE=InnoDB;\n";
file_put_contents($dir.'/migrations/001.sql',$first);file_put_contents($dir.'/migrations/002.sql',$second);
try{
    $runner=new MigrationRunner($dir);$schema=$runner->expectedSchema();$passes=0;
    if($schema['reconciliation_run']!==['ID','STARTED_BY']||$schema['reconciliation_item']!==['ID','RESOLVED_BY'])throw new RuntimeException('Authoritative TPV schema was overwritten');++$passes;
    $ledger=['001.sql'=>hash('sha256',$first),'002.sql'=>hash('sha256',$second)];
    foreach([''=>'all','type'=>'reconciliation_run_canonical_types','fk'=>'reconciliation_item_canonical_foreign_keys','run-index'=>'reconciliation_run_canonical_unique_keys','item-index'=>'reconciliation_item_canonical_unique_key','composite'=>'reconciliation_run_canonical_unique_keys'] as $case=>$key){
        $checks=$runner->inspect(new TpvContractPdo($ledger,$case));
        if($case===''){if(in_array(false,$checks,true))throw new RuntimeException('Canonical schema rejected');}
        elseif(($checks[$key]??true)!==false)throw new RuntimeException('Invalid canonical contract accepted: '.$case);
        ++$passes;echo "PASS: ".($case===''?'canonical':$case)."\n";
    }
    echo "TPV migration contract: {$passes} PASS / 0 FAIL; PDO metadata fixtures, no MySQL\n";
}finally{unlink($dir.'/migrations/001.sql');unlink($dir.'/migrations/002.sql');rmdir($dir.'/migrations');rmdir($dir.'/seeds');rmdir($dir);}
