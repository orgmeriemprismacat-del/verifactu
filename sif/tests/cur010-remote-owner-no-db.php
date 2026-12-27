<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\Cur010PayRelease;
use Prisma\Sif\Service\Cur010PayCallbackProof;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\Cur010PayCourseStatusOwner;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;
function ok(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);echo "PASS $why\n";}
function denied(Closure $run,string $why):void {try{$run();}catch(Throwable){ok(true,$why);return;}throw new RuntimeException($why);}
Cur010PayRelease::load();
ok(!method_exists('IntranetCancellationCommand','run') && !method_exists('MailSMTPComvive','sendQaEnvelope')
    && !method_exists('IntranetCourseStateCommand','authorize'),'PAY release contains read-only journal and pure mail/parser, not browser or SMTP owner');
$scope=['edition_id'=>'2027:01:ACO','request_id'=>str_repeat('a',32),'actor'=>'secretaria'];
[$body,$m]=Cur010RemoteProtocol::seal($scope,42,'readiness',[],'key','secret');
$headers=['HTTP_X_CUR010_KEY'=>$m['key'],'HTTP_X_CUR010_TIME'=>$m['time'],'HTTP_X_CUR010_NONCE'=>$m['nonce'],'HTTP_X_CUR010_SIGNATURE'=>$m['sig']];
[$p,$verified]=Cur010RemoteProtocol::decode($body,$headers,'key','secret');
ok($verified===$m&&$p['scope']===$scope,'signed reverse callback binds body and lease');
denied(fn()=>Cur010RemoteProtocol::decode(str_replace('readiness','child',$body),$headers,'key','secret'),'tampered body refused');
denied(fn()=>Cur010RemoteProtocol::verify(array_replace($m,['lease'=>43]),'key','secret'),'wrong connection refused');
denied(fn()=>Cur010RemoteProtocol::verify($m,'key','secret',(int)$m['time']+181),'expired callback refused');
denied(fn()=>Cur010RemoteProtocol::verify($m,'key','other'),'wrong key refused');
final class Cur010ProofPdo extends PDO {
    public array $records=[];public int $holder=42;
    public function __construct(){}
    public function inTransaction():bool {return false;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {return new Cur010ProofStmt($this,$query);}
    public function prepare(string $query,array $options=[]):PDOStatement|false {return new Cur010ProofStmt($this,$query);}
}
final class Cur010ProofStmt extends PDOStatement {
    private array $args=[];
    public function __construct(private Cur010ProofPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $this->args=$params??[];
        if(str_starts_with($this->sql,'INSERT INTO internal_api_request')){
            $a=$this->args;
            if(isset($this->db->records[$a[0]])) throw new PDOException('duplicate',23000);
            $this->db->records[$a[0]]=['KEY_ID'=>$a[1],'ACTOR_ID'=>$a[2],'HTTP_METHOD'=>$a[4],'REQUEST_PATH'=>$a[5],'BODY_HASH'=>$a[6]];
        }
        return true;
    }
    public function fetchColumn(int $column=0):mixed {
        if(str_contains($this->sql,'DATABASE()'))return 'sif_dev';
        if(str_contains($this->sql,'IS_USED_LOCK'))return $this->db->holder;
        throw new RuntimeException('unexpected SQL');
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        if(str_contains($this->sql,'internal_api_request'))return isset($this->db->records[$this->args[0]])?[$this->db->records[$this->args[0]]]:[];
        throw new RuntimeException('unexpected SQL');
    }
}
$db=new Cur010ProofPdo();$identity=['actor_id'=>'secretaria','roles'=>['1']];
$internal=['key_id'=>'key','secret'=>'secret'];
denied(fn()=>Cur010PayCallbackProof::check($db,$identity,$m,true,$internal),'signature alone cannot claim unissued callback');
(new InternalApiRequestRepository())->claim($db,$m['nonce'],$m['key'],$scope['actor'],['1'],'POST',
    Cur010RemoteProtocol::PATH.'#issued',$m['hash'],new DateTimeImmutable('@'.$m['time']));
denied(fn()=>Cur010PayCallbackProof::check($db,$identity,$m,false,$internal),'unclaimed callback cannot recheck');
ok(Cur010PayCallbackProof::check($db,$identity,$m,true,$internal)['held']===true,'original issued callback claimed');
denied(fn()=>Cur010PayCallbackProof::check($db,$identity,$m,true,$internal),'callback replay refused');
ok(Cur010PayCallbackProof::check($db,$identity,$m,false,$internal)['held']===true,'claimed callback can recheck');
$db->holder=7;
denied(fn()=>Cur010PayCallbackProof::check($db,$identity,$m,false,$internal),'lost original lease refused');
$db->holder=42;
denied(fn()=>Cur010PayCallbackProof::check($db,['actor_id'=>'other','roles'=>['1']],$m,false,$internal),'different actor refused');
$cmd=['action'=>'confirm','edition'=>['any'=>'2027','mes'=>'01','curs'=>'ACO'],'from'=>'ACTIU','to'=>'PENDENT',
    'reason'=>'','request_id'=>str_repeat('a',32),'fingerprint'=>null,'confirmed'=>true];
ok(IntranetCourseStateCommand::parse(json_encode($cmd))===$cmd,'same original command parser in PAY release');
denied(fn()=>IntranetCourseStateCommand::parse(json_encode($cmd+['actor'=>'forged'])),'actor not accepted in command body');
$ports=[];foreach(CourseCancellationSpecialistBridge::OWNERS as $name)$ports[]=new CourseCancellationNativeProducer($name,'secretaria',['1']);
ok(count($ports)===4,'all four real native specialist producers available in selective release');
$old=getenv('SIF_ENV');putenv('SIF_ENV=production');denied(fn()=>Cur010PayCourseStatusOwner::gate(),'PROD refused');putenv($old===false?'SIF_ENV':'SIF_ENV='.$old);
echo "CUR010 PAY remote owner offline contract PASS; no MySQL, SMTP, Moodle or HTTP calls performed\n";
