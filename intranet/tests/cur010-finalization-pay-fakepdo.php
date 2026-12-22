<?php
declare(strict_types=1);
require __DIR__.'/../app/CourseCancellationPayFacts.php';
require __DIR__.'/../app/CourseCancellationBatchPlan.php';
require __DIR__.'/../../sif/src/autoload.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;

putenv('SIF_ENV=development');
function check(bool $ok):void {if (!$ok) throw new RuntimeException('FAIL finalization PAY assertion');}
function rejected(Closure $run):void {
    try {$run();} catch (DomainException $e) {return;}
    throw new RuntimeException('FAIL expected finalization PAY rejection');
}
final class FinalizationPdo extends PDO {
    public array $queries=[];
    public bool $tx=false;
    public bool $lock=true;
    public array $row=[];
    public ?array $job=null;
    public function __construct(public string $schema) {}
    public function getAttribute(int $a):mixed {return PDO::ERRMODE_EXCEPTION;}
    public function inTransaction():bool {return $this->tx;}
    public function prepare(string $q,array $options=[]):PDOStatement|false {return new FinalizationStmt($this,$q);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        $s=$this->prepare($query);$s->execute();return $s;
    }
}
final class FinalizationStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private FinalizationPdo $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        $this->db->queries[]=$this->sql;
        $this->rows=match(true) {
            $this->sql==='SELECT DATABASE()'=>[['db'=>$this->db->schema]],
            str_starts_with($this->sql,'SELECT COALESCE(IS_USED_LOCK')=>[['owned'=>$this->db->lock?1:0]],
            str_starts_with($this->sql,'SELECT DNI FROM inscripcions')=>[['DNI'=>'TEST']],
            str_starts_with($this->sql,'SELECT ID,DNI,')=>[$this->db->row],
            str_starts_with($this->sql,'SELECT * FROM intra_course_cancellation_2008')=>$this->db->job===null?[]:[$this->db->job],
            str_starts_with($this->sql,'SELECT OBSERVACIONS,QUI_BAIXA')=>[['OBSERVACIONS'=>'fixture','QUI_BAIXA'=>'operator']],
            default=>throw new RuntimeException('Unexpected SQL or write during finalization read: '.$this->sql)
        };
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
}
$source=['edition'=>['key'=>'2026:12:ABC','state'=>'P'],'rooms'=>[],'legacy_rooms'=>[],'tutors'=>[],
    'future_editions'=>[],'enrollments'=>[['id'=>1,'state'=>'0','web_paid_cents'=>0,'web_due_cents'=>0,
        'invoice_hint'=>false,'payment_link_hint'=>false]]];
$m=CourseCancellationBatchPlan::freeze(str_repeat('a',32),'11111111-2222-3333-4444-555555555555','operator',$source);
$binding=IntranetCancellationCommand::batchBinding(['manifest'=>$m,'child_key'=>$m['children'][0]['child_key'],
    'baixa_request'=>Roots::childRequests($m)[1]],1,'operator');
$intent=['reason'=>'CURS ANUL·LAT','notes'=>'','skip'=>true,'choice'=>'REVIEW','paid'=>9000,'refund'=>0,'keep'=>0,'hold'=>9000,
    'notices'=>['tutor_hash'=>null],'mail'=>['student_hash'=>str_repeat('c',64),'author'=>'QA','department'=>'Secretaria',
        'course'=>['TITOL'=>'Prova','DATAI'=>'2026-12-30'],'more'=>false],'course_cancellation'=>$binding];
$sif=new FinalizationPdo('sif_dev');$web=new FinalizationPdo('web_dev');$web->tx=true;
$web->row=['ID'=>1,'ANY'=>'2026','MES'=>'12','CURS'=>'ABC','state'=>'X','DNI'=>'TEST','IDPAG'=>17];
$web->job=['phase'=>'COMPLETE','request_id'=>$binding['baixa_request'],'input_hash'=>hash('sha256',json_encode($intent,JSON_THROW_ON_ERROR)),
    'decision_json'=>json_encode($intent,JSON_THROW_ON_ERROR),'source_hash'=>str_repeat('d',64),'actor'=>'operator','enrollment_id'=>1];
$scope=['edition_id'=>'2026:12:ABC','request_id'=>$m['operation_id'],'actor'=>'operator'];
$guard=static fn(PDO $s,PDO $w,array $x):bool=>$s===$sif && $w===$web && $x===$scope;
$f=CourseCancellationPayFacts::read($sif,$web,$m,$guard);
check($web->tx && !$sif->tx && $f['owner_protocol_verified']===true);
check($f['children'][1]['pay']==='UNKNOWN'); // COMPLETE is verified independently by the original child receipt reader
check(count(array_filter($sif->queries,static fn($q)=>!str_contains($q,'DATABASE()')&&!str_contains($q,'IS_USED_LOCK')))===0);
$web->job['phase']='ACADEMIC';
rejected(fn()=>CourseCancellationPayFacts::read($sif,$web,$m,$guard));
check($web->tx && !$sif->tx);
$web->job['phase']='COMPLETE';
$sif->lock=false;rejected(fn()=>CourseCancellationPayFacts::read($sif,$web,$m,$guard));
$sif->lock=true;rejected(fn()=>CourseCancellationPayFacts::read($sif,$web,$m,static fn()=>false));
$web->job=null;$web->row['state']='0';
rejected(fn()=>CourseCancellationPayFacts::read($sif,$web,$m,$guard));
$source['enrollments']=[];
$empty=CourseCancellationBatchPlan::freeze($m['operation_id'],$m['event_uuid'],'operator',$source);
check(CourseCancellationPayFacts::read($sif,$web,$empty,$guard)['children']===[]);
echo "PASS finalization PAY read inside WEB transaction: completed/empty roster, incomplete or lost lock rejected (fake PDO)\n";
