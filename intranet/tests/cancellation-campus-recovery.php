<?php
declare(strict_types=1);
// Only the MySQL schema probe and row lock syntax are adapted for SQLite.
// The two transactions and the production withdrawal queries run unchanged.
if (PHP_SAPI !== 'cli') {http_response_code(404); exit(1);}
require_once __DIR__.'/../app/UsocMoodleCourseWithdrawal.php';
require_once __DIR__.'/../app/IntranetCancellationCommand.php';
function verify($ok,$msg){if(!$ok)throw new Exception($msg);echo "PASS $msg\n";}
class Campus extends PDO {
 function __construct(){
 parent::__construct('sqlite::memory:');
 $this->exec("CREATE TABLE mdl_course(id INTEGER,shortname TEXT); INSERT INTO mdl_course VALUES(1,'CURS'),(2,'ALTRE');
 CREATE TABLE mdl_user(id INTEGER,username TEXT); INSERT INTO mdl_user VALUES(1,'alumne'),(2,'altre');
 CREATE TABLE mdl_enrol(id INTEGER, enrol TEXT,courseid INTEGER); INSERT INTO mdl_enrol VALUES(11,'manual',1),(12,'manual',2);
 CREATE TABLE mdl_user_enrolments(id INTEGER,enrolid INTEGER,userid INTEGER); INSERT INTO mdl_user_enrolments VALUES(1,11,1),(2,11,2),(3,12,1);
 CREATE TABLE mdl_context(id INTEGER,contextlevel INTEGER,instanceid INTEGER); INSERT INTO mdl_context VALUES (21,50,1),(22,50,2);
 CREATE TABLE mdl_role_assignments(id INTEGER,userid INTEGER,contextid INTEGER); INSERT INTO mdl_role_assignments VALUES(1,1,21),(2,2,21),(3,1,22)");
 }
 function prepare(string $sql,array $opts=[]):PDOStatement|false{return parent::prepare(str_contains($sql,'information_schema')?"SELECT 'InnoDB' WHERE ? IS NOT NULL":str_replace(' FOR UPDATE','',$sql));}
}
$a=new Campus;$b=new Campus;$svc=new UsocMoodleCourseWithdrawal($a,$b);
$b->exec("CREATE TRIGGER fail BEFORE DELETE ON mdl_role_assignments BEGIN SELECT RAISE(ABORT,'retry');END");
try{$svc->withdraw('CURS','alumne');throw new Exception('no error');}catch(RuntimeException $e){verify($e->getCode()===503,'previous campus error');}
verify($b->query('SELECT count(*) FROM mdl_user_enrolments')->fetchColumn()===3,'rollback');
$b->exec('DROP TRIGGER fail');
verify($svc->withdraw('CURS','alumne')===['current'=>'ABSENT','previous'=>'WITHDRAWN'],'resume');
verify($svc->withdraw('CURS','alumne')===['current'=>'ABSENT','previous'=>'ABSENT'],'repeat');
foreach([$a,$b] as $db)foreach(['mdl_user_enrolments','mdl_role_assignments'] as $table)verify($db->query("SELECT id FROM $table ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)===[2,3],'preserved unrelated records');
foreach([15=>true,16=>false] as $n=>$want)verify(IntranetCancellationModal::tutorDue('1','2026-04-01',new DateTimeImmutable("2026-04-01 +$n days",new DateTimeZone('Europe/Madrid')))===$want,"tutor $n days");
foreach([[0,'NO_PAYMENT','',0,0],[6000,'KEEP','',0,6000],[6000,'REFUND_TOTAL','',6000,0],[6000,'REFUND_PARTIAL','20,01',2001,3999],[6000,'REVIEW','',0,0]] as [$paid,$choice,$partial,$refund,$keep]){
 $v=IntranetCancellationCommand::normalize(['choice'=>$choice,'reason'=>'Test','notes'=>'Test','partial'=>$partial,'skip'=>true],$paid);
 verify($v['refund']===$refund&&$v['keep']===$keep&&$v['hold']===$paid-$refund-$keep,$choice);
}
