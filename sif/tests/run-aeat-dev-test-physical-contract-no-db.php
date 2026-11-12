<?php

declare(strict_types=1);

/** Synthetic physical-contract guard tests: NO MYSQL, NO NETWORK, NO DDL/DML. */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Database\AeatDevTestKnownDriftGate;

final class AeatDevContractStatement extends PDOStatement
{
    public function __construct(private mixed $data) {}
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (!is_array($this->data)) throw new RuntimeException('Expected array fixture');
        return $this->data;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->data; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->data;
    }
}
final class AeatDevContractDatabase extends PDO
{
    public function __construct(private array $tables, private array $columns,
        private array $indexes, private array $fks, private int $triggerCount = 0,
        private array $governance = []) {}
    public function query(string $sql, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if (!preg_match('/^\\s*SELECT\\b/i', $sql)) throw new RuntimeException('NO_WRITE');
        if (str_contains($sql,'information_schema.TABLES')) {
            return new AeatDevContractStatement($this->tables);
        }
        if (str_contains($sql,'information_schema.COLUMNS')) {
            return new AeatDevContractStatement($this->columns);
        }
        if (str_contains($sql,'information_schema.STATISTICS')) {
            return new AeatDevContractStatement($this->indexes);
        }
        if (str_contains($sql,'information_schema.KEY_COLUMN_USAGE')) {
            return new AeatDevContractStatement($this->fks);
        }
        if (str_contains($sql,'information_schema.TRIGGERS')) {
            return new AeatDevContractStatement($this->triggerCount);
        }
        if (str_contains($sql,'AS versions')) {
            return new AeatDevContractStatement($this->governance ?: [
                'versions'=>0,'declarations'=>0,'activations'=>0,
                'states'=>1,'initial_states'=>1,
            ]);
        }
        throw new RuntimeException('Unexpected fixture SQL');
    }
    public function exec(string $sql): int|false { throw new RuntimeException('NO_WRITE'); }
    public function beginTransaction(): bool { throw new RuntimeException('NO_TRANSACTIONS'); }
}

$required = [
    'factura'=>['UUID_FACTURA','TIPUS_FACTURA','ESTAT_AEAT'],
    'factura_registres'=>['ID','UUID_FACTURA','FISCAL_ORDER','HASH_FACT','HASH_FACT_ANT',
        'PAYLOAD_JSON','XML_PAYLOAD','AEAT_RESPONSE_JSON','ESTAT_AEAT','DATE_SENT'],
    'fiscal_chain_state'=>['ID','LAST_FISCAL_ORDER','LAST_HASH'],
    'fiscal_queue'=>['ID','UUID_FACTURA','IDEMPOTENCY_KEY','PAYLOAD_JSON','STATUS',
        'ATTEMPTS','LOCKED_AT','CLAIM_TOKEN','NEXT_RETRY_AT','SENT_AT','LAST_ERROR'],
    'aeat_submission_attempt'=>['ID','UUID_ATTEMPT','FACTURA_REGISTRE_ID','FISCAL_QUEUE_ID',
        'ATTEMPT_NO','ENVIRONMENT','ENDPOINT_CODE','RELEASE_ID','REQUEST_HASH',
        'EVIDENCE_ID','STATUS','EVIDENCE_RESPONSE_SHA256','EVIDENCE_HTTP_STATUS'],
    'aeat_worker_state'=>['ID','NEXT_SEND_AT'],
    'sif_version_state'=>['ID','ACTIVE_UUID_VERSION','LOCK_VERSION'],
    'sif_version'=>['UUID_VERSION','STATUS'],
    'sif_declaration'=>['UUID_DECLARATION','STATUS'],
    'sif_version_activation'=>['UUID_VERSION'],
];
$typed=[
    'factura_registres.HASH_FACT'=>['char(64)','NO'],
    'factura_registres.HASH_FACT_ANT'=>['char(64)','YES'],
    'factura_registres.PAYLOAD_JSON'=>['json','NO'],
    'factura_registres.FISCAL_ORDER'=>['bigint','NO'],
    'fiscal_queue.IDEMPOTENCY_KEY'=>['varchar(140)','NO'],
    'fiscal_queue.PAYLOAD_JSON'=>['json','NO'],
    'fiscal_queue.CLAIM_TOKEN'=>['char(36)','YES'],
    'aeat_submission_attempt.UUID_ATTEMPT'=>['char(36)','NO'],
    'aeat_submission_attempt.REQUEST_HASH'=>['char(64)','NO'],
    'aeat_submission_attempt.RELEASE_ID'=>['varchar(128)','YES'],
];
$tables=[];$columns=[];
foreach($required as $table=>$names){
    $tables[$table]='InnoDB';
    foreach($names as $name) {
        [$type,$nullable] = $typed[$table.'.'.$name] ?? ['varchar(100)','YES'];
        $columns[]=[
            'TABLE_NAME'=>$table,'COLUMN_NAME'=>$name,
            'COLUMN_TYPE'=>$type,'IS_NULLABLE'=>$nullable,
        ];
    }
}
$indexes=[];
foreach([
    'factura_registres'=>[['PRIMARY',['ID']],['uq_fiscal_order',['FISCAL_ORDER']]],
    'fiscal_queue'=>[['PRIMARY',['ID']],['uq_queue_key',['IDEMPOTENCY_KEY']]],
    'aeat_submission_attempt'=>[
        ['PRIMARY',['ID']],['uq_attempt_uuid',['UUID_ATTEMPT']],
        ['uq_attempt_number',['FACTURA_REGISTRE_ID','ATTEMPT_NO']],
    ],
] as $table=>$definition){
    foreach($definition as [$indexName,$indexedColumns]){
        foreach($indexedColumns as $pos=>$column){
            $indexes[]=['TABLE_NAME'=>$table,'INDEX_NAME'=>$indexName,
                'NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>$pos+1,'COLUMN_NAME'=>$column];
        }
    }
}
$fks=[];
foreach([
    ['factura_registres','UUID_FACTURA','factura','UUID_FACTURA'],
    ['fiscal_queue','UUID_FACTURA','factura','UUID_FACTURA'],
    ['aeat_submission_attempt','FACTURA_REGISTRE_ID','factura_registres','ID'],
    ['aeat_submission_attempt','FISCAL_QUEUE_ID','fiscal_queue','ID'],
] as [$table,$column,$targetTable,$targetColumn]){
    $fks[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$column,
        'REFERENCED_TABLE_NAME'=>$targetTable,'REFERENCED_COLUMN_NAME'=>$targetColumn];
}

$gate=new AeatDevTestKnownDriftGate();
$schemaMethod=new ReflectionMethod(AeatDevTestKnownDriftGate::class,'assertReadOnlyRuntimeContract');
$versionMethod=new ReflectionMethod(AeatDevTestKnownDriftGate::class,'assertInactiveVersionGovernance');
$passed=0;
$run=static function(string $name,bool $shouldPass,array $tableRows,array $columnRows,
    array $indexRows,array $fkRows,int $triggers=0,array $governance=[]) use
    ($gate,$schemaMethod,$versionMethod,&$passed):void {
    $db=new AeatDevContractDatabase($tableRows,$columnRows,$indexRows,$fkRows,
        $triggers,$governance);
    $ok=false;
    try{
        $schemaMethod->invoke($gate,$db);
        $versionMethod->invoke($gate,$db);
        $ok=true;
    }catch(RuntimeException){}
    if($ok!==$shouldPass)throw new RuntimeException('FAIL: '.$name);
    $passed++;
};
$run('canonical_runtime_contract',true,$tables,$columns,$indexes,$fks);
$missingCol=array_values(array_filter($columns,
    static fn(array $c):bool=>!($c['TABLE_NAME']==='fiscal_queue'
        && $c['COLUMN_NAME']==='IDEMPOTENCY_KEY')));
$run('missing_queue_idempotency_column',false,$tables,$missingCol,$indexes,$fks);
$badType=$columns;
foreach($badType as &$column)if($column['TABLE_NAME']==='factura_registres'
    && $column['COLUMN_NAME']==='HASH_FACT')$column['COLUMN_TYPE']='char(63)';
unset($column);
$run('fiscal_hash_wrong_width',false,$tables,$badType,$indexes,$fks);
$badNull=$columns;
foreach($badNull as &$column)if($column['TABLE_NAME']==='aeat_submission_attempt'
    && $column['COLUMN_NAME']==='REQUEST_HASH')$column['IS_NULLABLE']='YES';
unset($column);
$run('attempt_hash_nullable',false,$tables,$badNull,$indexes,$fks);
$badEngine=$tables;
$badEngine['fiscal_queue']='MyISAM';
$run('queue_engine_not_innodb',false,$badEngine,$columns,$indexes,$fks);
$badUnique=array_values(array_filter($indexes,
    static fn(array $i):bool=>$i['INDEX_NAME']!=='uq_attempt_number'));
$run('attempt_sequence_not_unique',false,$tables,$columns,$badUnique,$fks);
$badFks=array_values(array_filter($fks,
    static fn(array $fk):bool=>!($fk['TABLE_NAME']==='aeat_submission_attempt'
        && $fk['COLUMN_NAME']==='FISCAL_QUEUE_ID')));
$run('attempt_queue_foreign_key_missing',false,$tables,$columns,$indexes,$badFks);
$run('partial_trigger_installation',false,$tables,$columns,$indexes,$fks,1);
$run('uc010_active_governance',false,$tables,$columns,$indexes,$fks,0,
    ['versions'=>1,'declarations'=>0,'activations'=>0,'states'=>1,'initial_states'=>1]);
echo "AEAT DEV physical gate offline: {$passed} PASS, 0 FAIL; NO MYSQL/NETWORK\n";
