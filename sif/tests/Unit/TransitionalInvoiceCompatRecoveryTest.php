<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\TransitionalInvoiceCompat;

final class CompatPdo extends PDO {
    public array $invoice = [], $record = [], $origins = [], $enrollments = [], $links = [], $legacy = [];
    public bool $failLegacy = false;
    private ?array $before = null;
    public function __construct() {}
    public function beginTransaction(): bool {
        $this->before = [$this->enrollments,$this->links,$this->legacy]; return true;
    }
    public function inTransaction(): bool { return $this->before !== null; }
    public function commit(): bool { $this->before=null; return true; }
    public function rollBack(): bool {
        [$this->enrollments,$this->links,$this->legacy]=$this->before; $this->before=null; return true;
    }
    public function prepare(string $sql, array $opts=[]): PDOStatement|false { return new CompatStatement($this,$sql); }
    public function query(string $query, ?int $fetchMode=null, mixed ...$args): PDOStatement|false {
        $s=$this->prepare($query); $s->execute(); return $s;
    }
    public function run(string $sql, array $args): array {
        if (str_contains($sql,'GET_LOCK') || str_contains($sql,'RELEASE_LOCK')) return [[[1]],0];
        if (str_contains($sql,'FROM factura WHERE UUID_FACTURA')) return [[$this->invoice],0];
        if (str_contains($sql,'FROM factura_registres')) return [[$this->record],0];
        if (str_contains($sql,'FROM payment_transaction p')) return [[],0];
        if (str_contains($sql,'FROM fact_rels r')) return [$this->origins,0];
        if (str_contains($sql,'FROM inscripcions WHERE ID IN')) return [array_values($this->enrollments),0];
        if (str_contains(strtoupper($sql),'SELECT MAX(FACTURA_RELACIONADA)')) {
            if (str_contains($sql,'FROM factures')) return [[[41]],0];
            return [[[$this->enrollments[11]['FACTURA_RELACIONADA']??null]],0];
        }
        if (str_contains($sql,'UPDATE inscripcions SET FACTURA_RELACIONADA')) {
            if ($this->enrollments[$args[1]]['FACTURA_RELACIONADA']!==null) return [[],0];
            $this->enrollments[$args[1]]['FACTURA_RELACIONADA']=$args[0]; return [[],1];
        }
        if (str_contains($sql,'FROM inscripcions WHERE FACTURA_RELACIONADA IN')) {
            return [array_values(array_filter($this->enrollments,fn($r)=>in_array($r['FACTURA_RELACIONADA'],$args,true))),0];
        }
        if (str_contains($sql,'FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)')) return [$this->links,0];
        if (str_contains($sql,'FROM fact_rels WHERE IDEMPOTENCY_KEY IN')) return [$this->links,0];
        if (str_contains($sql,'INSERT INTO fact_rels')) {
            $this->links[]=['ID'=>1,'FACTURA_RELACIONADA'=>$args[0],'SIF_UUID_FACTURA'=>$args[1],
                'TIPUS_DOCUMENT'=>$args[2],'SYNC_STATE'=>'VERIFIED','IDEMPOTENCY_KEY'=>$args[3]]; return [[],1];
        }
        if (str_contains($sql,'SELECT HORES FROM curs')) return [[[30]],0];
        if (str_contains($sql,'SELECT * FROM factures WHERE')) return [$this->legacy,0];
        if (str_contains($sql,'INSERT INTO factures')) {
            if ($this->failLegacy) throw new PDOException('fixture outage');
            preg_match('/INSERT INTO factures \(([^)]+)\)/',$sql,$m);
            $cols=array_map(fn($v)=>trim($v,'`'),explode(',',$m[1]));
            $this->legacy[]=['id'=>123]+array_combine($cols,$args); return [[],1];
        }
        if (str_contains($sql,'UPDATE factures SET data_pagament')) {
            [$this->legacy[0]['data_pagament'],$this->legacy[0]['forma_pagament'],$this->legacy[0]['num_comanda']] = array_slice($args,0,3);
            return [[],1];
        }
        throw new RuntimeException('Unexpected fixture SQL '.$sql);
    }
}
final class CompatStatement extends PDOStatement {
    private array $rows=[]; private int $n=0;
    public function __construct(private CompatPdo $db,private string $sql) {}
    public function execute(?array $params=null): bool {
        [$this->rows,$this->n]=$this->db->run($this->sql,$params??[]); return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed {return $this->rows[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        return $mode===PDO::FETCH_COLUMN ? array_map(fn($x)=>reset($x),$this->rows) : $this->rows;
    }
    public function fetchColumn(int $column=0): mixed {return $this->rows===[]?false:array_values($this->rows[0])[$column];}
    public function rowCount(): int {return $this->n;}
}
function ck(bool $b,string $label): void { if (!$b) throw new RuntimeException($label); }
$sif=new CompatPdo();$web=new CompatPdo();$gestio=new CompatPdo();
$uuid='aaaaaaaa-1111-4111-8111-000000000001';
$sif->invoice=['UUID_FACTURA'=>$uuid,'TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','ESTAT_AEAT'=>'PENDING','SOURCE_CHANNEL'=>'REDSYS',
 'NUM_VISIBLE'=>'A2027/1','TIPUS_SERIE'=>'A','ANY_FACT'=>2027,'NUM_SEQ'=>1,'TOTAL'=>'120.00','DATA_EMISSIO'=>'2027-01-02 00:01:00','DATA_PAGAMENT'=>null,'E_FACT'=>0];
$payload=['uuid_factura'=>$uuid,'num_visible'=>'A2027/1','fiscal_snapshot'=>['issuer'=>['nif'=>'TESTNIF01'],'invoice'=>[
 'number'=>'A2027/1','type'=>'F1','issued_at'=>'2027-01-02T00:01:00+01:00','totals'=>['total'=>'120.00'],
 'billing'=>['name'=>'Fake','nif'=>'12345678X','address'=>'Test','cp'=>'08001','city'=>'Test'],'lines'=>[['concept'=>'Curs','detail'=>'Test']]]]];
$sif->record=['PAYLOAD_JSON'=>json_encode($payload),'HASH_FACT'=>(new HashCalculator())->calculate($payload,null),'HASH_FACT_ANT'=>null];
$sif->origins=[['UUID_FACTURA'=>$uuid,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>11,'RELATION_TYPE'=>'ORIGIN','FACTURA_RELACIONADA'=>null,
 'ID_FACTURA_LINIA'=>1,'LINE_UUID'=>$uuid,'LINE_SOURCE_TYPE'=>'INSCRIPCIO','LINE_SOURCE_ID'=>11]];
$web->enrollments[11]=['ID'=>11,'FACTURA_RELACIONADA'=>null,'ANY'=>2027,'ENTITAT'=>null,'IDPAG'=>22,'TIPUS_INSC'=>'I','CURS'=>'CURS','MES'=>'01'];
$compat=new TransitionalInvoiceCompat('TESTNIF01','Asso',['REDSYS'=>'TPV']);
$original=$sif->invoice;
$gestio->failLegacy=true;
try { $compat->sync($sif,$web,$gestio,$uuid); throw new RuntimeException('expected outage'); } catch(PDOException) {}
ck($web->enrollments[11]['FACTURA_RELACIONADA']===42,'group committed before GESTIO outage');
ck(count($web->links)===1 && $gestio->legacy===[],'retry retains WEB exactly once');
$gestio->failLegacy=false;
ck($compat->sync($sif,$web,$gestio,$uuid)['code']==='GESTIO_AND_WEB','retry succeeds');
ck($gestio->legacy[0]['factura_relacionada']===42 && $gestio->legacy[0]['num']==='A2027/1','mirror uses same group and exact number');
$compat->sync($sif,$web,$gestio,$uuid);
ck(count($gestio->legacy)===1 && count($web->links)===1,'replay no duplicate');
ck($sif->invoice===$original,'SIF invariant');
$sif->invoice['DATA_PAGAMENT']='2027-01-03 00:01:00';
$compat->sync($sif,$web,$gestio,$uuid);
ck($gestio->legacy[0]['data_pagament']==='2027-01-03 00:01:00','later full cash projection');
$gestio->legacy[0]['observacions']='historic';
try { $compat->sync($sif,$web,$gestio,$uuid); throw new RuntimeException('expected collision'); }
catch(DomainException $e) { ck($e->getMessage()==='COMPAT_GESTIO_NUMBER_COLLISION','historic number held'); }
ck(count($gestio->legacy)===1 && count($web->links)===1,'collision unchanged');
echo "PASS 9 fake recovery and compatibility checks\n";
