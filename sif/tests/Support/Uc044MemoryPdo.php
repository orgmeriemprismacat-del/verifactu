<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

use PDO;
use PDOStatement;
use PDOException;

/** Executes the real PDO adapter against transactional synthetic row sets. */
final class Uc044MemoryPdo extends PDO
{
    public array $data=['commands'=>[],'events'=>[],'audit'=>[],'operational'=>[],
        'relations'=>[],'lines'=>[],'enrollments'=>[],'links'=>[],'invoice'=>[],'rectifications'=>[]];
    public array $sql=[];
    public string $engine='InnoDB';
    public ?string $fail=null;
    private bool $inside=false;
    private array $backup=[];
    public function __construct(public string $database) {}
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new Uc044MemoryStatement($this,$query); }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    {
        $s=new Uc044MemoryStatement($this,$query);$s->execute([]);return $s;
    }
    public function exec(string $statement): int|false
    {
        if (!str_starts_with($statement,'SET SESSION TRANSACTION ISOLATION LEVEL ')) throw new \RuntimeException('Unexpected exec');
        $this->sql[]=$statement;return 0;
    }
    public function beginTransaction(): bool
    {
        if ($this->inside) throw new \RuntimeException('Nested transaction');
        $this->backup=$this->data;$this->inside=true;return true;
    }
    public function inTransaction(): bool { return $this->inside; }
    public function rollBack(): bool { $this->data=$this->backup;$this->inside=false;return true; }
    public function commit(): bool
    {
        if ($this->fail==='commit_before') { $this->fail=null;throw new PDOException('synthetic commit before'); }
        $this->inside=false;
        if ($this->fail==='commit_after') { $this->fail=null;throw new PDOException('synthetic commit after'); }
        return true;
    }
    public function run(string $sql,array $p): array
    {
        $sql=preg_replace('/\s+/',' ',trim($sql));$this->sql[]=$sql;
        if ($sql==='SELECT DATABASE()') return [[[$this->database]],0];
        if (str_contains($sql,'information_schema.TABLES')) return [[['ENGINE'=>$this->engine]],0];
        if (str_starts_with($sql,'INSERT INTO fact_relation_maintenance_command')) {
            foreach ($this->data['commands'] as $row) if ($row['KEY_HASH']===$p[2]) return [[],0];
            $this->data['commands'][$p[1]]=['UUID_RUN'=>$p[0],'UUID_ITEM'=>$p[1],'KEY_HASH'=>$p[2],
                'UUID_FACTURA'=>$p[3],'INPUT_HASH'=>$p[4],'INTENT_JSON'=>$p[5],
                'STATUS'=>'PREPARED','RESULT_JSON'=>null,'CREATED_AT'=>'synthetic'];return [[],1];
        }
        if (str_contains($sql,'FROM fact_relation_maintenance_command')) {
            $column=str_contains($sql,'WHERE KEY_HASH=')?'KEY_HASH':(str_contains($sql,'WHERE UUID_ITEM=')?'UUID_ITEM':'UUID_FACTURA');
            $rows=array_values(array_filter($this->data['commands'],static fn(array $r): bool=>$r[$column]===$p[0]));
            if (str_contains($sql,'WHERE UUID_FACTURA=? AND UUID_ITEM=?')) $rows=array_values(array_filter($rows,static fn(array $r):bool=>$r['UUID_ITEM']===$p[1]));
            if (str_contains($sql,'CREATED_AT < ?')) $rows=array_values(array_filter($rows,static fn(array $r):bool=>
                $r['CREATED_AT']<$p[1] || $r['CREATED_AT']===$p[2] && $r['UUID_ITEM']<$p[3]));
            if (str_contains($sql,'ORDER BY CREATED_AT DESC')) usort($rows,static fn(array $a,array $b):int=>[$b['CREATED_AT'],$b['UUID_ITEM']]<=>[$a['CREATED_AT'],$a['UUID_ITEM']]);
            return [str_contains($sql,'LIMIT 51')?array_slice($rows,0,51):$rows,0];
        }
        if (str_starts_with($sql,'UPDATE fact_relation_maintenance_command')) {
            if ($this->fail==='finish') { $this->fail=null;throw new PDOException('synthetic SIF unavailable'); }
            if (($this->data['commands'][$p[2]]['STATUS']??'')!=='PREPARED') return [[],0];
            $this->data['commands'][$p[2]]['STATUS']=$p[0];$this->data['commands'][$p[2]]['RESULT_JSON']=$p[1];return [[],1];
        }
        if (str_starts_with($sql,'INSERT INTO sif_audit_event')) {
            if ($this->fail==='audit' || $this->fail==='audit_finish' && count($this->data['audit'])>=1) {
                $this->fail=null;throw new PDOException('synthetic audit failure');
            }
            $this->data['audit'][]=$p;return [[],1];
        }
        if (str_starts_with($sql,'INSERT INTO operational_event')) { $this->data['operational'][]=$p;return [[],1]; }
        if (str_contains($sql,'FROM factura WHERE')) return [$this->data['invoice']===[]?[]:[$this->data['invoice']],0];
        if (str_contains($sql,'FROM factura_rectificacio')) {
            $rows=[];
            foreach ($this->data['rectifications'] as $rect=>$original) if (in_array($rect,$p,true)) $rows[]=[$original];
            return [$rows,0];
        }
        if (str_contains($sql,'FROM factura_linia')) return [array_values($this->data['lines']),0];
        if (str_contains($sql,'FROM inscripcions WHERE ID IN')) return [array_values(array_filter($this->data['enrollments'],static fn(array $r):bool=>in_array((int)$r['ID'],$p,true))),0];
        if (str_contains($sql,'FROM inscripcions WHERE FACTURA_RELACIONADA IN')) return [array_values(array_filter($this->data['enrollments'],static fn(array $r):bool=>in_array((int)$r['FACTURA_RELACIONADA'],$p,true))),0];
        if (str_contains($sql,'FROM fact_relation_maintenance_event')) {
            if ($this->fail==='receipt_wrong_invoice') {
                $this->fail=null;
                $command=$this->data['commands'][$p[0]]??null;
                if ($command===null) throw new \RuntimeException('Synthetic command missing');
                return [[['UUID_ITEM'=>$p[0],'UUID_RUN'=>$command['UUID_RUN'],
                    'UUID_FACTURA'=>'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee',
                    'INPUT_HASH'=>$command['INPUT_HASH'],'RESULT_JSON'=>'{"ok":true,"status":"APPLIED"}']],0];
            }
            if ($this->fail==='receipt_bad_snapshot' && isset($this->data['events'][$p[0]])) {
                $this->fail=null;
                $receipt=$this->data['events'][$p[0]];
                $after=json_decode($receipt['AFTER_JSON'],true,64,JSON_THROW_ON_ERROR);
                $after['FACTURA_RELACIONADA']=999;
                $receipt['AFTER_JSON']=json_encode($after,JSON_THROW_ON_ERROR);
                return [[$receipt],0];
            }
            if ($this->fail==='receipt_bad_result' && isset($this->data['events'][$p[0]])) {
                $this->fail=null;
                $receipt=$this->data['events'][$p[0]];
                $result=json_decode($receipt['RESULT_JSON'],true,64,JSON_THROW_ON_ERROR);
                $result['operation']='FORGED_OPERATION';
                $receipt['RESULT_JSON']=json_encode($result,JSON_THROW_ON_ERROR);
                return [[$receipt],0];
            }
            return [isset($this->data['events'][$p[0]])?[$this->data['events'][$p[0]]]:[],0];
        }
        if (str_starts_with($sql,'INSERT INTO fact_relation_maintenance_event')) {
            if (isset($this->data['events'][$p[0]])) throw new PDOException('duplicate receipt');
            $this->data['events'][$p[0]]=['UUID_ITEM'=>$p[0],'UUID_RUN'=>$p[1],'UUID_FACTURA'=>$p[2],
                'INPUT_HASH'=>$p[3],'ACTOR_ID'=>$p[4],'ACTOR_ROLE'=>$p[5],'REASON_CODE'=>$p[6],
                'CORRELATION_ID'=>$p[7],'BEFORE_JSON'=>$p[8],'AFTER_JSON'=>$p[9],'RESULT_JSON'=>$p[10]];return [[],1];
        }
        if (str_starts_with($sql,'UPDATE fact_rels SET FACTURA_RELACIONADA')) {
            if ($this->fail==='update_zero') { $this->fail=null;return [[],0]; }
            foreach ($this->data['links'] as &$r) if ((int)$r['ID']===$p[2]
                && strtolower($r['SIF_UUID_FACTURA'])===$p[3] && (int)$r['FACTURA_RELACIONADA']===$p[4] && $r['SYNC_STATE']===$p[5]) {
                $r['FACTURA_RELACIONADA']=$p[0];$r['SYNC_STATE']=$p[1];$r['UPDATED_AT']='synthetic-updated';
                if ($this->fail==='postcondition') {$this->fail=null;$r['SYNC_STATE']='PENDING';}
                return [[],1];
            }
            unset($r);return [[],0];
        }
        if (str_contains($sql,'FROM fact_rels')) {
            if ($this->database==='sif_dev') return [array_values(array_filter($this->data['relations'],
                static fn(array $r):bool=>in_array($r['UUID_FACTURA'],$p,true)
                    && (!str_contains($sql,"RELATION_TYPE <> 'RECTIFIES'") || $r['RELATION_TYPE']!=='RECTIFIES'))),0];
            if (str_contains($sql,'WHERE ID=?')) return [array_values(array_filter($this->data['links'],static fn(array $r):bool=>(int)$r['ID']===$p[0])),0];
            return [array_values(array_filter($this->data['links'],static fn(array $r):bool=>strtolower($r['SIF_UUID_FACTURA'])===$p[0])),0];
        }
        throw new \RuntimeException('Unimplemented fixture SQL: '.$sql);
    }
}
final class Uc044MemoryStatement extends PDOStatement
{
    private array $rows=[];private int $affected=0;
    public function __construct(private Uc044MemoryPdo $db,private string $sql) {}
    public function execute(?array $params=null): bool { [$this->rows,$this->affected]=$this->db->run($this->sql,$params??[]);return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column=0): mixed { $r=array_shift($this->rows);return $r===null?false:array_values($r)[$column]; }
    public function rowCount(): int { return $this->affected; }
}
