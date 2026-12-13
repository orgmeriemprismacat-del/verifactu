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
