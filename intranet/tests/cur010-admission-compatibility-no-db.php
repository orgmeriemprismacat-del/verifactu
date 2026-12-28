<?php
declare(strict_types=1);
// Contract with no database, SMTP, HTTP or real operation.
require dirname(__DIR__).'/app/CourseStatusExecutionBridge.php';
require_once dirname(__DIR__).'/app/IntranetCourseStateManager.php';
function cur010check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
final class AdmissionStmt extends PDOStatement {
    public function __construct(private array $values) {}
    public function execute(?array $params=null):bool {return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->values;}
    public function fetchColumn(int $column=0):mixed {return $this->values[0]??false;}
}
final class AdmissionDb extends PDO {
    public array $queries=[];
    public function __construct(private mixed $marker,private int $error=0,private int $metadata=0,private string $state='1',private int $legacy=0) {}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        $this->queries[]=$query;
        if ($query==='SELECT DATABASE()') return new AdmissionStmt(['web_dev']);
        if (str_contains($query,'information_schema.COLUMNS')) return new AdmissionStmt([$this->legacy]);
        if (str_contains($query,'information_schema.TABLES')) return new AdmissionStmt([$this->metadata]);
        throw new RuntimeException('Unexpected query');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->queries[]=$query;
        if (str_contains($query,'SELECT a.REQUEST_ID')) {
            if ($this->error) {$e=new PDOException('fixture');$e->errorInfo=['HY000',$this->error,'fixture'];throw $e;}
            return new AdmissionStmt([$this->marker]);
        }
        if (str_contains($query,'SELECT ESTAT')) return new AdmissionStmt([$this->state]);
        throw new RuntimeException('Unexpected query');
    }
}
$edition='2027:01:TEST';
$normal=new AdmissionDb(null);
cur010check(Cur010IntranetEconomicPort::ordinaryAdmissionClear($normal,$edition,'ACTIU','PENDENT'),'existing empty admission table');
cur010check(!Cur010IntranetEconomicPort::ordinaryAdmissionClear(new AdmissionDb(str_repeat('a',32)),$edition,'ACTIU','PENDENT'),'protected marker');
cur010check(!Cur010IntranetEconomicPort::ordinaryAdmissionClear(new AdmissionDb(null,0,0,'1',1),$edition,'ACTIU','PENDENT'),'legacy column requires reconciliation');
$legacy=new AdmissionDb(null,1146);
cur010check(Cur010IntranetEconomicPort::ordinaryAdmissionClear($legacy,$edition,'ACTIU','PENDENT'),'legacy ordinary active to pending');
cur010check(Cur010IntranetEconomicPort::ordinaryAdmissionClear(new AdmissionDb(null,1146,0,'P'),$edition,'PENDENT','ACTIU'),'legacy ordinary pending to active');
cur010check(!Cur010IntranetEconomicPort::ordinaryAdmissionClear(new AdmissionDb(null,1146,0,'0'),$edition,'ACTIU','PENDENT'),'legacy state changed');
foreach ([ [1146,1,'ACTIU'], [1143,0,'ACTIU'], [1054,0,'ACTIU'], [1146,0,'ANUL·LAT'] ] as [$errno,$visible,$from]) {
    try {Cur010IntranetEconomicPort::ordinaryAdmissionClear(new AdmissionDb(null,$errno,$visible),$edition,$from,'PENDENT');}
    catch (PDOException $e) {cur010check((int)$e->errorInfo[1]===$errno,'original error retained');continue;}
    throw new RuntimeException('Unsafe absence fallback');
}
cur010check(!Cur010IntranetEconomicPort::ordinaryAdmissionClear($legacy,$edition,'ACTIU','ANUL·LAT'),'no cancellation fallback');
$src=file_get_contents(dirname(__DIR__).'/app/Cur010IntranetEconomicPort.php');
cur010check(str_contains($src,"$"."this->call('ingress')!==['available'=>true]")&&str_contains($src,'$this->assertCancellationAdmission()'),'shared lease and canonical SIF ingress still mandatory');
$factoryCalls=0;$factory=static function()use(&$factoryCalls):object {$factoryCalls++;return new stdClass;};
$manager=IntranetCourseStateManager::withCommunications($normal,$factory,new stdClass);
cur010check($factoryCalls===0,'composition never loads communication owner');
cur010check(IntranetCourseStateManager::communicationOwner($factory) instanceof stdClass&&$factoryCalls===1,'lazy owner resolved on demand');
echo "PASS CUR010 existing/missing marker ordinary-only, permissions, stale edition, cancellation fence and lazy communication owner\n";
