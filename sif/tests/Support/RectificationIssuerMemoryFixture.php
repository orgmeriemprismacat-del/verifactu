<?php
declare(strict_types=1);
// An in-memory SQL-outcome fixture. It is deliberately NOT a database engine,
// and cannot establish real MySQL isolation, constraint or durability behavior.
class IssuerMemoryPdo extends CompositionPdo
{
    public array $tables=[];public int $lastId=1;public ?string $failAction=null;private array $snapshot=[];
    public function __construct(array $invoice,array $record){parent::__construct($invoice,$record);$this->tables=['factura'=>[$invoice], 'factura_registres'=>[$record], 'fiscal_chain_state'=>[['ID'=>1,'LAST_FISCAL_ORDER'=>1,'LAST_HASH'=>$record['HASH_FACT']]]];}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new IssuerMemoryStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
    public function lastInsertId(?string $name=null):string|false{return (string)$this->lastId;}
    public function beginTransaction():bool{if($this->tx)throw new RuntimeException('Nested transaction');$this->snapshot=[$this->tables,$this->events,$this->invoice,$this->record,$this->lastId];return parent::beginTransaction();}
    public function rollBack():bool{[$this->tables,$this->events,$this->invoice,$this->record,$this->lastId]=$this->snapshot;$this->tx=false;return true;}
}
class IssuerMemoryStatement extends CompositionStatement
{
    public function execute(?array $params=null):bool
    {
        $p=$params??[];$this->rows=[];$this->offset=0;$db=$this->db;$sql=$this->sql;
        if(str_contains($sql,'INSERT INTO sif_audit_event')){
            if($db->failAction!==null&&($p[4]??null)===$db->failAction&&in_array($p[5]??null,['SUCCEEDED','REUSED'],true))throw new RuntimeException('Injected terminal audit failure');
            return parent::execute($p);
        }
        if(preg_match('/INSERT INTO (\w+)\s*\((.*?)\)\s*VALUES\s*\((.*?)\)/s',$sql,$m)){
            $table=$m[1];$columns=array_map('trim',explode(',',$m[2]));$tokens=array_map('trim',explode(',',$m[3]));$row=[];$i=0;
            foreach($columns as $j=>$column){$v=$tokens[$j];$row[$column]=$v==='?'?$p[$i++]:($v==='NULL'?null:trim($v,"'\\"));}
            $existing=$db->tables[$table]??[];
            if($table==='factura_rectificacio')foreach($existing as $e)if($e['UUID_FACTURA_RECTIFICATIVA']===$row['UUID_FACTURA_RECTIFICATIVA']&&$e['UUID_FACTURA_RECTIFICADA']===$row['UUID_FACTURA_RECTIFICADA'])return true;
            if($table==='fiscal_sequence'&&$existing!==[])return true;
            $row['ID']=++$db->lastId;$db->tables[$table][]=$row;return true;
        }
        if(str_starts_with($sql,'UPDATE fiscal_sequence SET LAST_NUM')){$db->tables['fiscal_sequence'][0]['LAST_NUM']=$p[0];return true;}
        if(str_starts_with($sql,'UPDATE fiscal_chain_state')){$db->tables['fiscal_chain_state'][0]=['ID'=>1,'LAST_FISCAL_ORDER'=>$p[0],'LAST_HASH'=>$p[1]];return true;}
        if(str_starts_with($sql,'UPDATE factura SET ESTAT_FACTURA')){
            foreach($db->tables['factura'] as &$row)if($row['UUID_FACTURA']===$p[0])$row['ESTAT_FACTURA']='RECTIFIED';unset($row);$db->invoice['ESTAT_FACTURA']='RECTIFIED';return true;
        }
        if(str_contains($sql,'SELECT f.ESTAT_FACTURA')){
            $row=array_values(array_filter($db->tables['factura'],fn($r)=>$r['UUID_FACTURA']===$p[0]))[0];
            $this->rows=[$row+['FISCAL_ORDER'=>2,'FISCAL_QUEUE_STATUS'=>'PENDING','PDF_JOB_STATUS'=>'PENDING','PDF_DOCUMENT_STATUS'=>null,'DOCUMENT_STATUS'=>null,'DOCUMENT_TYPE'=>null]];return true;
        }
        if(preg_match('/\bFROM\s+(factura|factura_registres|factura_rectificacio|factura_documents|document_job|fiscal_chain_state|fiscal_sequence|fact_rels)\b/',$sql,$m)){
            $table=$m[1];$rows=$db->tables[$table]??[];
            if($table==='factura'&&str_contains($sql,'IDEMPOTENCY_KEY = ?'))$rows=array_values(array_filter($rows,fn($r)=>($r['IDEMPOTENCY_KEY']??null)===$p[0]));
            elseif(in_array($table,['factura','factura_documents','document_job','fact_rels','factura_registres'],true)&&str_contains($sql,'UUID_FACTURA = ?'))$rows=array_values(array_filter($rows,fn($r)=>$r['UUID_FACTURA']===$p[0]));
            elseif($table==='document_job'&&str_contains($sql,'IDEMPOTENCY_KEY = ?'))$rows=array_values(array_filter($rows,fn($r)=>$r['IDEMPOTENCY_KEY']===$p[0]));
            elseif($table==='factura_registres'&&str_contains($sql,'FISCAL_ORDER = ?'))$rows=array_values(array_filter($rows,fn($r)=>$r['FISCAL_ORDER']===$p[0]));
            elseif($table==='factura_rectificacio'&&str_contains($sql,'UUID_FACTURA_RECTIFICATIVA = ?'))$rows=array_values(array_filter($rows,fn($r)=>$r['UUID_FACTURA_RECTIFICATIVA']===$p[0]));
            if(preg_match('/^SELECT\s+(PAYLOAD_JSON|ID|UUID_FACTURA_RECTIFICADA|LAST_NUM)\s+FROM/',$sql,$col))$rows=array_map(fn($r)=>[$col[1]=>$r[$col[1]]],$rows);
            $this->rows=$rows;return true;
        }
        return parent::execute($p);
    }
}
