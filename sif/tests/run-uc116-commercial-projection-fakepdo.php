<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require dirname(__DIR__) . '/src/Service/DiscountEvidenceCommercialProjectionPolicy.php';
require dirname(__DIR__) . '/src/Service/DiscountEvidenceCommercialProjectionService.php';
use Prisma\Sif\Service\DiscountEvidenceCommercialProjectionService;
use Prisma\Sif\Exception\SifException;

class Uc116ProjectPdo extends PDO {
    public bool $tx=false;
    public array $log=[];
    public array $state=[];
    public function __construct(public string $which, public bool $reject=false,public bool $ap=false){
        $this->state=['validation'=>'PENDING_PROJECTION','web_status'=>0,'journal'=>null,
            'idpag'=>16,'proof'=>true,'economic'=>false,'bad_price'=>false];
    }
    public function beginTransaction():bool {$this->tx=true;$this->log[]='BEGIN';return true;}
    public function commit():bool {$this->tx=false;$this->log[]='COMMIT';return true;}
    public function rollBack():bool {$this->tx=false;$this->log[]='ROLLBACK';return true;}
    public function inTransaction():bool {return $this->tx;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {return new Uc116ProjectStmt($this,$query);}
}
class Uc116ProjectStmt extends PDOStatement {
    public array $rows=[];public int $affected=0;
    public function __construct(public Uc116ProjectPdo $db,public string $sql){}
    public function execute(?array $params=null):bool {
        $p=$params??[];$s=$this->db->state;$q=$this->sql;$this->rows=[];$this->affected=0;
        if($this->db->which==='sif') {
            if(str_contains($q,'FROM discount_evidence_work w')) {
                $review=json_encode(['actor'=>'secretary','validation'=>'validation-1','operation'=>'operation-1',
                    'subject'=>'legacy-dni-sha256:'.hash('sha256','AB2341'),'decision'=>$this->db->reject?'REJECTED':'APPROVED',
                    'content_hash'=>str_repeat('a',64)],JSON_THROW_ON_ERROR);
                $this->rows=[['PAYLOAD_JSON'=>$review,'PAYLOAD_HASH'=>hash('sha256',$review),
                    'REQUEST_ID'=>$p[0],'WORK_STATUS'=>$s['validation'],
                    'UUID_VALIDATION'=>'validation-1','UUID_EVIDENCE'=>'evidence-1','UUID_OPERATION'=>'operation-1',
                    'DISCOUNT_TYPE'=>'5','SUBJECT_PARTY_KEY'=>'legacy-dni-sha256:'.hash('sha256','AB2341'),
                    'DECISION'=>$this->db->reject?'REJECTED':'APPROVED','VALIDATED_AT'=>'2026-10-17 12:00:00',
                    'VALIDATED_BY'=>'secretary','RULE_SNAPSHOT_JSON'=>json_encode(['idpag'=>16,'document_only'=>true]),
                    'SOURCE_ID'=>'42','SOURCE_TYPE'=>'UC116_DOC','PRODUCT_CODE'=>'COURSE','PRODUCT_EDITION'=>'2026/10',
                    'CLASSIFICATION'=>'NON_BILLABLE','UUID_INTENT'=>null,'UUID_FACTURA'=>null]];
            } elseif(str_contains($q,'FROM commercial_operation_party')) {
                $this->rows=[['PARTY_KEY'=>'legacy-dni-sha256:'.hash('sha256','AB2341')]];
            } elseif(str_contains($q,'FROM discount_evidence WHERE')) {
                $this->rows=$s['proof']?[['UUID_EVIDENCE'=>'evidence-1','ACCESS_CLASSIFICATION'=>'RESTRICTED','CONTENT_HASH'=>str_repeat('a',64),'STORAGE_STATUS'=>'READY','DELETED_AT'=>null]]:[];
            } elseif(str_contains($q,'FROM redsys_payment_intent')||str_contains($q,'FROM factura_linia')||str_contains($q,'FROM commercial_operation WHERE')) {
                $this->rows=$s['economic']?[['UUID_OPERATION'=>'economic']]:[];
            } elseif(str_starts_with($q,'UPDATE discount_evidence_work')) {
                $this->db->state['validation']=$p[0];$this->affected=1;
            } else throw new RuntimeException('Unknown SIF SQL '.$q);
        } else {
            if(str_contains($q,'FROM inscripcions WHERE ID=? FOR UPDATE')) {
                $this->rows=[['ID'=>42,'IDPAG'=>16,'TIPUS_DESC'=>5,'VALID_DESC'=>$s['web_status'],'DNI'=>'AB-2341',
                    'CURS'=>'COURSE','ANY'=>'2026','MES'=>'10','INSC CURS'=>'0','PAGAMENT'=>'0.00','A_PAGAR'=>'74.00',
                    'GENERAT'=>0,'FACTURA_RELACIONADA'=>null]];
            } elseif(str_contains($q,'FROM discount_documentary_projection')) {
                $this->rows=$s['journal']===null?[]:[$s['journal']];
            } elseif(str_contains($q,'FROM curs WHERE')) {
                $this->rows=[['ID_PREU'=>1,'HORES'=>'30']];
            } elseif(str_contains($q,'FROM preu WHERE')) {
                $this->rows=[['AMOUNT'=>'100.00']];
            } elseif(str_contains($q,'FROM descomptes WHERE')) {
                $this->rows=[['AMOUNT'=>str_contains($q,'TIPUS=1')?'82.00':($s['bad_price']?'74.01':'74.00')]];
            } elseif(str_contains($q,'FROM inscripcions WHERE DNI=?')) {
                $this->rows=$this->db->ap?[['ID'=>3]]:[];
            } elseif(str_starts_with($q,'INSERT INTO discount_documentary_projection')) {
                $this->db->state['journal']=['REQUEST_ID'=>$p[0],'UUID_VALIDATION'=>$p[1],
                    'ID_INSC'=>$p[2],'IDPAG'=>$p[3],'TARGET_TYPE'=>$p[7],'TARGET_AMOUNT'=>$p[9],
                    'DECISION'=>$p[6],'STATE'=>$p[10]];$this->affected=1;
            } elseif(str_starts_with($q,'UPDATE inscripcions')) {
                $this->db->state['web_status']=1;$this->affected=1;
            } else throw new RuntimeException('Unknown WEB SQL '.$q);
        }
        $this->db->log[]=$q;return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args):array {return $this->rows;}
    public function rowCount():int {return $this->affected;}
}
$count=0;
function check(bool $condition,string $name):void {global $count;if(!$condition)throw new RuntimeException('FAIL '.$name);$count++;}
function expectRefusal(callable $run,string $name):void {try{$run();}catch(SifException $e){check($e->getCode()===409,$name);return;}throw new RuntimeException('Not refused '.$name);}
$worker=new DiscountEvidenceCommercialProjectionService();
foreach([false,true] as $denied){foreach([false,true] as $eligible){
    $sif=new Uc116ProjectPdo('sif',$denied);$web=new Uc116ProjectPdo('web',$denied,$eligible);
    $preview=$worker->project($sif,$web,'UC116:REQUEST-123456',false);
    check(!$preview['applied'],'dry-run no writes');
    check($sif->state['validation']==='PENDING_PROJECTION'&&$web->state['journal']===null,'dry-run state unchanged');
    check(!$sif->inTransaction()&&!$web->inTransaction(),'dry-run releases transactions');
    $result=$worker->project($sif,$web,'UC116:REQUEST-123456',true);
    check($result['applied']===true,'apply true');
    check($web->state['journal']!==null,'WEB journal durable');
    check($sif->state['validation']==='PROJECTED','SIF acknowledged');
    check($web->state['web_status']===1,'both decisions are projected without student acceptance');
    check($result['target_type']===($denied?($eligible?1:0):5),'target category');
    check($result['target_amount']===($denied?($eligible?'82.00':'100.00'):'74.00'),'target money');
}}
$sif=new Uc116ProjectPdo('sif');$web=new Uc116ProjectPdo('web');
$sif->state['proof']=false;
expectRefusal(fn()=>$worker->project($sif,$web,'UC116:REQUEST-123456',true),'missing proof');
check($web->state['journal']===null,'proof error never writes WEB');
$sif=new Uc116ProjectPdo('sif');$web=new Uc116ProjectPdo('web');
$sif->state['economic']=true;
expectRefusal(fn()=>$worker->project($sif,$web,'UC116:REQUEST-123456',true),'economic effects');
check($web->state['journal']===null,'economic error never writes WEB');
$sif=new Uc116ProjectPdo('sif');$web=new Uc116ProjectPdo('web');
$web->state['bad_price']=true;
expectRefusal(fn()=>$worker->project($sif,$web,'UC116:REQUEST-123456',true),'stale documentary price');
check($web->state['journal']===null,'stale price never writes WEB');
echo "UC116 commercial projector fake PDO: $count PASS / 0 FAIL\n";
