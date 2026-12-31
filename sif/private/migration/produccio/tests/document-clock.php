<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require __DIR__.'/../engine.php';
// No database. PDO fakes verify only the session command protocol and restoration.
final class ClockStatement extends PDOStatement{
    public function __construct(private string $value){}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
final class ClockPDO extends PDO{
    public array $commands=[];public bool $busy=false;public bool $ignoreSet=false;
    public function __construct(public string $zone){}
    public function inTransaction():bool{return $this->busy;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        guard($query==='SELECT @@session.time_zone','CLOCK_QUERY');return new ClockStatement($this->zone);
    }
    public function quote(string $string,int $type=PDO::PARAM_STR):string|false{return "'".str_replace("'","''",$string)."'";}
    public function exec(string $statement):int|false{
        $this->commands[]=$statement;
        guard(preg_match("/^SET SESSION time_zone='(SYSTEM|[+-][0-9]{2}:[0-9]{2})'$/D",$statement,$m)===1,'CLOCK_COMMAND');
        if(!$this->ignoreSet)$this->zone=$m[1];return 0;
    }
}
function clockBlocked(callable $f,string $code):void{
    try{$f();}catch(DomainException $e){guard($e->getMessage()===$code,'UNEXPECTED');return;}
    throw new Exception('Expected rejection');
}
guard(prodInitialDocumentClock([])==='LEGACY'&&prodInitialDocumentClock(['dev_transfer_manifest'=>str_repeat('a',64)])==='UTC','CLOCK_SCOPE');
$d=new ClockPDO('SYSTEM');
prodSetDocumentClock($d,'LEGACY');guard(!$d->commands,'LEGACY_UNCHANGED');
prodSetDocumentClock($d,'UTC');guard($d->zone==='+00:00'&&$d->commands===["SET SESSION time_zone='+00:00'"],'UTC_SESSION');
prodSetDocumentClock($d,'UTC');guard(count($d->commands)===1,'UTC_REUSE');
prodSetDocumentClock($d,'LEGACY');guard($d->zone==='SYSTEM'&&count($d->commands)===2,'RESTORE_LEGACY');
$other=new ClockPDO('+01:00');
prodSetDocumentClock($other,'UTC');prodSetDocumentClock($other,'LEGACY');guard($other->zone==='+01:00','ISOLATED_ORIGINAL');
clockBlocked(fn()=>prodSetDocumentClock($other,'unknown'),'INITIAL_DOCUMENT_CLOCK');
$other->busy=true;clockBlocked(fn()=>prodSetDocumentClock($other,'UTC'),'INITIAL_DOCUMENT_CLOCK');
$other->busy=false;$other->ignoreSet=true;clockBlocked(fn()=>prodSetDocumentClock($other,'UTC'),'INITIAL_DOCUMENT_CLOCK');
// Full production map: UTC and +01:00 render one TIMESTAMP differently.
// In UTC an actual changed value still fails the original digest guard.
$cols=prodMap()['inscripcions']['cols'];$row=array_fill_keys($cols,null);$row['ID']='1';
$key='DATA_INSC';guard(in_array($key,$cols,true),'MAPPED_DATE');
$now=new DateTimeImmutable('2026-12-31T12:05:00+00:00');
$row[$key]=$now->format('Y-m-d H:i:s');$expected=MigrationInitialSource::digest($row,$cols);
$entry=['member_digests'=>[1=>$expected]];
prodInitialMemberProof($entry,[$row]);
$otherRow=$row;$otherRow[$key]=$now->setTimezone(new DateTimeZone('+01:00'))->format('Y-m-d H:i:s');
clockBlocked(fn()=>prodInitialMemberProof($entry,[$otherRow]),'INITIAL_MEMBER_SOURCE_CHANGED');
$changed=$row;$changed['PAGAMENT']='1';
clockBlocked(fn()=>prodInitialMemberProof($entry,[$changed]),'INITIAL_MEMBER_SOURCE_CHANGED');
echo "UTC manifest policy, dedicated session protocol, legacy restoration and exact member digest OK\n";
restore_error_handler();
