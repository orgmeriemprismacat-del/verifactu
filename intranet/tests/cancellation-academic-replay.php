<?php
declare(strict_types=1);
// SQLite exercises transaction/replay logic only, not MySQL locking or runtime wiring.
require_once __DIR__.'/../app/EnrollmentCancellationAcademicService.php';
final class CancellationFixtureDb extends PDO {
    public function __construct() {
        parent::__construct('sqlite::memory:');
        $this->sqliteCreateFunction('GET_LOCK',fn()=>1);
        $this->sqliteCreateFunction('RELEASE_LOCK',fn()=>1);
        $this->sqliteCreateFunction('UTC_TIMESTAMP',fn()=>'2026-12-13 00:01:00');
        $this->sqliteCreateFunction('CONCAT',fn(...$args)=>implode('',$args));
    }
    public function query(string $sql,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        return parent::query(str_contains($sql,'information_schema.TABLES')?"SELECT 'InnoDB'":$sql);
    }
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);
    }
}
$db=new CancellationFixtureDb();
$db->exec("CREATE TABLE inscripcions(ID,`ANY`,MES,CURS,Grup,usuari,CORREU,`INSC CURS`,PERENNE,TIPUS_DESC,USOC_PAYMENT_MODEL,OBSERVACIONS,QUI_BAIXA,MOTIU_BAIXA,DATA_BAIXA,PAGAMENT)");
$db->exec("INSERT INTO inscripcions VALUES ('1','2026','12','EE','A','test','alumne@example.org','1','1',0,'','Abans','','Anterior',NULL,'0.00')");
$seen=[];
$svc=new EnrollmentCancellationAcademicService($db,static function($course,$username) use (&$seen) {
    $seen[]=$course;
    if(count($seen)===1) throw new RuntimeException('Transient Moodle failure');
    return ['current'=>'WITHDRAWN','previous'=>'ABSENT'];
});
$guard=static function(PDO $connection):void { if(!$connection->inTransaction())throw new LogicException(); };
$run=fn($notes)=>$svc->complete(1,'CANCEL-1','secretaria','Motiu',$notes,$guard);
if($run('Nota')['moodle_status']!=='REVIEW_REQUIRED')throw new LogicException();
$again=$run('Nota');
if($again['legacy_status']!=='ALREADY_CANCELLED'||$again['moodle_status']!=='REVOKED'
    || $seen!==['2026EE12A','2026EE12A','EE'])throw new LogicException();
$row=$db->query('SELECT * FROM inscripcions')->fetch(PDO::FETCH_ASSOC);
if($row['PAGAMENT']!=='0.00'||$row['INSC CURS']!=='X'||$row['QUI_BAIXA']!=='secretaria'
    ||$row['MOTIU_BAIXA']!=='Motiu'||$row['PERENNE']!=='X'||!$row['DATA_BAIXA']
    ||substr_count($row['OBSERVACIONS'],'Nota')!==1||!str_contains($row['OBSERVACIONS'],'Anterior'))throw new LogicException();
try{$run('Alterada');throw new LogicException();}catch(RuntimeException $e){if($e->getCode()!==409)throw $e;}
echo "OK academic replay\n";

/* #2113 PAY barrier: committed WEB, recovery on failure, then Moodle. */
$db->exec("INSERT INTO inscripcions VALUES ('2','2026','12','EE','A','test','alumne@example.org','1','0',0,'','Abans','','',NULL,'0.00')");
$events=[];
$payAttempts=0;
$paySvc=new EnrollmentCancellationAcademicService($db,static function($course,$username) use (&$events) {
    $events[]='MOODLE';
    return ['current'=>'WITHDRAWN','previous'=>'ABSENT'];
});
$payBarrier=static function() use ($db,&$events,&$payAttempts): void {
    $saved=$db->query("SELECT `INSC CURS`,DATA_BAIXA FROM inscripcions WHERE ID='2'")->fetch(PDO::FETCH_ASSOC);
    if($db->inTransaction() || $saved['INSC CURS']!=='X' || !$saved['DATA_BAIXA']) throw new LogicException('PAY called before durable withdrawal');
    $events[]='PAY';
    if(++$payAttempts<=2) throw new RuntimeException('Revocation or readback not confirmed',503);
};
$payRun=fn(int $idpag)=>$paySvc->complete(2,'CANCEL-2','secretaria','Motiu','Nota PAY',$guard,$payBarrier,$idpag);
for($attempt=0;$attempt<2;++$attempt) {
    try { $payRun(123); throw new LogicException('PAY failure allowed academic ACK'); }
    catch(RuntimeException $e) { if($e->getCode()!==503) throw $e; }
}
if($events!==['PAY','PAY']) throw new LogicException('Moodle ran before PAY verification');
try { $payRun(124); throw new LogicException('Different PAY identity allowed'); }
catch(RuntimeException $e) { if($e->getCode()!==409) throw $e; }
if($events!==['PAY','PAY']) throw new LogicException('Changed IDPAG reached PAY');
$completed=$payRun(123);
if($completed['legacy_status']!=='ALREADY_CANCELLED' || $completed['moodle_status']!=='REVOKED'
    || $events!==['PAY','PAY','PAY','MOODLE']) throw new LogicException('PAY recovery order incorrect');
$saved=$db->query("SELECT OBSERVACIONS,PAGAMENT FROM inscripcions WHERE ID='2'")->fetch(PDO::FETCH_ASSOC);
if(substr_count($saved['OBSERVACIONS'],'Nota PAY')!==1 || $saved['PAGAMENT']!=='0.00') throw new LogicException('Replay modified payment or duplicated notes');
echo "OK PAY barrier and replay\n";
