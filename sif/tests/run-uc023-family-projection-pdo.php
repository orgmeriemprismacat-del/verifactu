<?php

declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/CourseInstallmentFamilyProjectionPlan.php';
require __DIR__.'/../src/Service/CourseCommercialReceiptScope.php';
require __DIR__.'/../src/Service/CourseInstallmentFrozenContractGuard.php';
require __DIR__.'/../src/Service/CourseInstallmentFamilyWebProjection.php';
require __DIR__.'/uc023-family-fixture.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseInstallmentFamilyWebProjection;

final class FakeProjectionStatement extends PDOStatement {
    private array $rows = [];
    private mixed $col = null;
    private int $changed = 0;
    public function __construct(private FakeProjectionPdo $db,private string $sql) {}
    public function execute(?array $params=null): bool {
        $p=$params??[]; $s=$this->sql; $this->rows=[]; $this->col=null;$this->changed=0;
        if($this->db->kind==='WEB') {
            if(str_contains($s,'information_schema.TABLES'))$this->rows=[['ENGINE'=>'InnoDB']];
            elseif(str_contains($s,'FROM inscripcions WHERE ID = ?'))$this->rows=[$this->db->row];
            elseif(str_contains($s,'UPDATE inscripcions SET PAGAMENT')) {
                if($this->db->errorOnUpdate)throw new RuntimeException('WEB update failed');
                $this->db->row['PAGAMENT']=$p[0];
                if($p[1]===1 && empty($this->db->row['DATA PAG']))$this->db->row['DATA PAG']=$p[2];
                if($p[3]===1 && $this->db->row['INSC CURS']==='M')$this->db->row['INSC CURS']='1';
                $this->changed=1;
            } else throw new RuntimeException('Unknown WEB query '.substr($s,0,110));
        } elseif(str_contains($s,'GET_LOCK(') || str_contains($s,'RELEASE_LOCK(')) $this->col='1';
        elseif(str_contains($s,'FROM commercial_operation')) $this->rows=$this->db->operations;
        elseif(str_contains($s,'SELECT DISTINCT UUID_FACTURA FROM fact_rels')) $this->rows=array_map(fn($x)=>['UUID_FACTURA'=>$x['uuid_factura']],$this->db->invoices);
        elseif(str_contains($s,'SELECT DISTINCT UUID_FACTURA FROM factura_linia')) $this->rows=array_map(fn($x)=>['UUID_FACTURA'=>$x['uuid_factura']],$this->db->invoices);
        elseif(str_contains($s,'FROM factura WHERE UUID_FACTURA = ?')) {
            foreach($this->db->invoices as $f)if($f['uuid_factura']===$p[0])$this->rows[]=[
              'UUID_FACTURA'=>$f['uuid_factura'],'TOTAL'=>$f['total'],'ESTAT_FACTURA'=>$f['estat_factura'],
              'TIPUS_SERIE'=>$f['tipus_serie'],'TIPUS_FACTURA'=>$f['tipus_factura'],'BILLING_NIF_CIF'=>$f['billing_nif']];
        } elseif(str_contains($s,'FROM factura_rectificacio')) {
            foreach($this->db->invoices as $f)if($f['uuid_factura']===$p[0])$this->col=($f['has_rectification']?1:0);
        } elseif(str_contains($s,'FROM fact_rels WHERE UUID_FACTURA = ?')) {
            foreach($this->db->invoices as $f)if($f['uuid_factura']===$p[0])foreach($f['relations'] as $rr)$this->rows[]=[
               'SOURCE_TYPE'=>$rr['source_type'],'SOURCE_ID'=>$rr['source_id'],'RELATION_TYPE'=>$rr['relation_type']];
        } elseif(str_contains($s,'FROM factura_linia WHERE UUID_FACTURA = ?')) {
            foreach($this->db->invoices as $f)if($f['uuid_factura']===$p[0])foreach($f['lines'] as $l)$this->rows[]=[
              'ID'=>$l['id'],'SOURCE_TYPE'=>$l['source_type'],'SOURCE_ID'=>$l['source_id'],'TOTAL'=>$l['total'],'DESC_IMPORT'=>$l['desc_import']];
        } elseif(str_contains($s,'SELECT COUNT(*) FROM payment_transaction pt')) $this->col=(string)$this->db->orphans;
        elseif(str_contains($s,'FROM payment_allocation pa')) {
            foreach($this->db->allocations as $a)$this->rows[]=[
               'UUID_PAYMENT'=>$a['uuid_payment'],'UUID_FACTURA'=>$a['uuid_factura'],
               'IMPORT_ASSIGNAT'=>$a['amount'],'TIPUS_ASSIGNACIO'=>$a['allocation_type'],
               'PAYMENT_AMOUNT'=>$a['payment_amount'],'ESTAT'=>$a['payment_status'],
               'TIPUS_MOVIMENT'=>$a['movement_type'],'SOURCE_CHANNEL'=>$a['source_channel'],
               'METODE'=>$a['method'],'IDPAG'=>$a['idpag'],'DATA_MOVIMENT'=>$a['movement_date']];
        } elseif(str_contains($s,'FROM enrollment_fund_movement')) {
            foreach($this->db->funds as $f)$this->rows[]=[
               'UUID_PAYMENT'=>$f['uuid_payment'],'UUID_FACTURA'=>$f['uuid_factura'],
               'ID_FACTURA_LINIA'=>$f['id_factura_linia'],'ID_INSC_ORIGEN'=>$f['id_insc_origen'],
               'ID_INSC_DESTI'=>$f['id_insc_desti'],'MOVEMENT_TYPE'=>$f['movement_type'],
               'IMPORT'=>$f['amount'],'CURRENCY'=>$f['currency']];
        } else throw new RuntimeException('Unknown SIF query '.substr($s,0,120));
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array{return $this->rows;}
    public function fetchColumn(int $column=0): mixed{return $this->col;}
    public function rowCount(): int{return $this->changed;}
}
final class FakeProjectionPdo extends PDO {
    public bool $tx=false;
    public int $commits=0,$rollbacks=0,$orphans=0;
    public bool $errorOnUpdate=false;
    public array $row=[],$invoices=[],$allocations=[],$funds=[],$operations=[];
    public function __construct(public string $kind) {}
    public function prepare(string $query,array $options=[]): PDOStatement|false{return new FakeProjectionStatement($this,$query);}
    public function beginTransaction(): bool{$this->tx=true;return true;}
    public function inTransaction(): bool{return $this->tx;}
    public function commit():bool{$this->tx=false;$this->commits++;return true;}
    public function rollBack():bool{$this->tx=false;$this->rollbacks++;return true;}
}
function setup(bool $paid=true): array{
    [$invoices,$allocs,$funds]=fixture();
    $sif=new FakeProjectionPdo('SIF');$web=new FakeProjectionPdo('WEB');
    $sif->invoices=$paid?$invoices:[$invoices[0]];
    $sif->allocations=$paid?$allocs:[$allocs[0]];
    $sif->funds=$paid?$funds:[$funds[0]];
    $sif->operations=[[
        'UUID_OPERATION'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'SOURCE_TYPE'=>'CURS', 'SOURCE_ID'=>'10', 'CURRENCY'=>'EUR',
        'NET_AMOUNT'=>'90.00', 'PRICE_SNAPSHOT_JSON'=>'{}',
    ]];
    $web->row=['ID'=>10,'IDPAG'=>15,'TIPUS_INSC'=>null,'A_PAGAR'=>'90.00','PAGAMENT'=>'0.00','INSC CURS'=>'M','DATA PAG'=>null];
    return [$sif,$web];
}
$pass=0;$fail=0;
function chk(string $name,callable $fn):void{global $pass,$fail;try{$fn();$pass++;echo "PASS $name\n";}catch(Throwable $e){$fail++;echo "FAIL $name: ".$e->getMessage()."\n";}}
function eq2($a,$b):void{if($a!==$b)throw new RuntimeException(var_export($a,true).' != '.var_export($b,true));}
function rejected(callable $mut):void{[$sif,$web]=setup();$mut($sif,$web);$original=$web->row['PAGAMENT'];try{(new CourseInstallmentFamilyWebProjection())->sync($sif,$web,10,15);}catch(SifException){eq2(0,$web->commits);eq2($original,$web->row['PAGAMENT']);return;}throw new RuntimeException('Failed to reject invalid family');}
chk('2 fiscal invoices update WEB once',static function(){[$sif,$web]=setup();$r=(new CourseInstallmentFamilyWebProjection())->sync($sif,$web,10,15);eq2('90.00',$r['projected_payment']);eq2('90.00',$web->row['PAGAMENT']);eq2('1',$web->row['INSC CURS']);eq2(1,$web->commits);eq2(1,$sif->commits);});
chk('first 40 receipt is partial no premature academic completion',static function(){[$sif,$web]=setup(false);$r=(new CourseInstallmentFamilyWebProjection())->sync($sif,$web,10,15);eq2('40.00',$r['projected_payment']);eq2('40.00',$web->row['PAGAMENT']);eq2('M',$web->row['INSC CURS']);});
chk('replay is substitutive and idempotent',static function(){[$sif,$web]=setup();$proj=new CourseInstallmentFamilyWebProjection();$proj->sync($sif,$web,10,15);$proj->sync($sif,$web,10,15);eq2('90.00',$web->row['PAGAMENT']);eq2(2,$web->commits);});
chk('WEB update failure preserves money and rolls back',static function(){[$sif,$web]=setup();$web->errorOnUpdate=true;try{(new CourseInstallmentFamilyWebProjection())->sync($sif,$web,10,15);}catch(Throwable){eq2(0,$web->commits);eq2(1,$web->rollbacks);return;}throw new RuntimeException('expected failure');});
chk('legacy fully issued F1 can project without commercial staging',static function(){
    [$sif,$web]=setup();
    $sif->operations=[];
    $sif->invoices=[$sif->invoices[0]];
    $sif->invoices[0]['total']='90.00';
    $sif->invoices[0]['lines'][0]['total']='95.00';
    $sif->allocations=[$sif->allocations[0]];
    $sif->allocations[0]['amount']='90.00';
    $sif->allocations[0]['payment_amount']='90.00';
    $sif->funds=[$sif->funds[0]];
    $sif->funds[0]['amount']='90.00';
    $r=(new CourseInstallmentFamilyWebProjection())->sync($sif,$web,10,15);
    eq2('90.00',$r['projected_payment']);
    eq2(1,$web->commits);
});
chk('CURS_PAYMENT frozen source supports family projection',static function(){
    [$sif,$web]=setup();
    $sif->operations=[[
        'UUID_OPERATION'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        'SOURCE_TYPE'=>'CURS_PAYMENT',
        'SOURCE_ID'=>'ID_INSC:10|IDPAG:15|PAID_BEFORE:0',
        'CURRENCY'=>'EUR','NET_AMOUNT'=>'40.00',
        'PRICE_SNAPSHOT_JSON'=>json_encode([
            'source'=>'legacy_pending_balance',
            'contract_total'=>'90.00',
            'paid_before'=>'0.00',
            'requested_amount'=>'40.00',
        ]),
    ]];
    $r=(new CourseInstallmentFamilyWebProjection())->sync($sif,$web,10,15);
    eq2('90.00',$r['projected_payment']);
});
chk('refuse WEB money decline without lifecycle reconciliation',static function(){rejected(static function($s,$w){$w->row['PAGAMENT']='90.00';$s->allocations=array_slice($s->allocations,0,1);$s->funds=array_slice($s->funds,0,1);});});
chk('refuse unsound IDPAG',static function(){rejected(static function($s,$w){$w->row['IDPAG']=100;});});
chk('refuse unrelated fiscal invoice',static function(){rejected(static function($s,$w){$s->invoices[1]['relations'][0]['source_id']=77;});});
chk('refuse orphaned IDPAG receipt',static function(){rejected(static function($s,$w){$s->orphans=1;});});
chk('refuse negative discount mismatch',static function(){rejected(static function($s,$w){$s->invoices[0]['lines'][1]['desc_import']='1.00';});});
chk('refuse un-attributed fund lot',static function(){rejected(static function($s,$w){$s->funds[1]['id_insc_desti']=11;});});
chk('refuse missing 2nd allocation',static function(){rejected(static function($s,$w){array_pop($s->allocations);});});
chk('refuse WEB A_PAGAR divergent from frozen SIF NET_AMOUNT',static function(){rejected(static function($s,$w){$w->row['A_PAGAR']='95.00';});});
chk('refuse stale SIF commercial price',static function(){rejected(static function($s,$w){$s->operations[0]['NET_AMOUNT']='95.00';});});
chk('refuse partial family without frozen commercial operation',static function(){rejected(static function($s,$w){$s->operations=[];});});
chk('refuse mismatching CURS_PAYMENT commercial IDPAG',static function(){rejected(static function($s,$w){$s->operations[0]['SOURCE_TYPE']='CURS_PAYMENT';$s->operations[0]['SOURCE_ID']='ID_INSC:10|IDPAG:16|PAID_BEFORE:0';});});

echo "UC023 projection PDO stubs: $pass PASS, $fail FAIL\n";exit($fail===0?0:1);
