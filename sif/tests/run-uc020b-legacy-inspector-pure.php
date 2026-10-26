<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\SensitiveDiscountLegacyStateInspector as Inspector;
use Prisma\Sif\Service\SensitiveDiscountProjectionPayload as Payload;
use Prisma\Sif\Exception\SifException;
final class LegacyInspectionPdo extends PDO{
    public array $queries=[];public bool $active=false;public bool $fail=false;
    public function __construct(public array $rows=[]){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        if(!str_starts_with($sql,'SELECT ')||str_contains($sql,'FOR UPDATE'))throw new RuntimeException('Inspection attempted mutation/lock');
        $this->queries[]=$sql;return $this->fail?false:new LegacyInspectionStmt($this->rows);
    }
}
final class LegacyInspectionStmt extends PDOStatement{
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function errorCode():?string{return '00000';}
}
$pass=0;
function yes(bool $ok,string $message):void{global $pass;if(!$ok)throw new RuntimeException($message);++$pass;}
$reader=new Inspector();$sif=new LegacyInspectionPdo();$web=new LegacyInspectionPdo();
$result=$reader->inspect($sif,$web);yes(!$result['requires_reconciliation']&&$result['may_enable_flags']===false,'clean sample is not activation approval');
$pending=Payload::pending(str_repeat('a',64),str_repeat('b',64),'synthetic');$packed=Payload::encode($pending,Payload::WAITING);
$sif->rows=[['REQUEST_ID'=>'old:request:1','UUID_VALIDATION'=>'private:case:1','STATUS'=>Payload::WAITING,'PAYLOAD_JSON'=>$packed['json'],'PAYLOAD_HASH'=>$packed['hash']]];
$web->rows=[['SOURCE_ID'=>42]];$result=$reader->inspect($sif,$web);
yes($result['requires_reconciliation']&&count($result['issues'])===2,'old zero payer and WAITING both detected');
yes(!str_contains(json_encode($result),'private:case:1')&&!str_contains(json_encode($result),'old:request:1'),'output minimizes identifiers');
yes($result['issues'][1]['kind']==='LEGACY_PROJECTION_RECONCILIATION_REQUIRED','valid legacy metadata not silently converted');
$sif->rows[0]['PAYLOAD_HASH']=str_repeat('f',64);$result=$reader->inspect($sif,$web);
yes($result['issues'][1]['kind']==='INVALID_PROJECTION_RECONCILIATION_REQUIRED','tampered journal is distinct from legacy version');
$web->rows[]=['SOURCE_ID'=>43];$result=$reader->inspect($sif,$web,1);
yes($result['sample_truncated']&&$result['legacy_zero_payers_sample']===1,'truncated sample is explicit');
foreach([0,501] as $limit){try{$reader->inspect($sif,$web,$limit);throw new RuntimeException('invalid limit allowed');}catch(SifException $e){yes($e->getCode()===422,'invalid limits denied');}}
$sif->fail=true;try{$reader->inspect($sif,$web);throw new RuntimeException('lookup failure allowed');}catch(SifException $e){yes($e->getCode()===503,'lookup failure never reports clean environment');}
$sif->active=true;try{$reader->inspect($sif,$web);throw new RuntimeException('uncommitted read allowed');}catch(SifException $e){yes($e->getCode()===409,'uncommitted inspection denied');}
echo "UC020b legacy read-only inspector: $pass PASS / 0 FAIL\n";
