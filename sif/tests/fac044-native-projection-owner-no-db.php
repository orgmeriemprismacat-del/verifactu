<?php
declare(strict_types=1);

use Prisma\Sif\Service\Fac044NativeProjectionCoverage as Coverage;
use Prisma\Sif\Service\Cur010PhpAdmissionReadiness as Readiness;
use Prisma\Sif\Service\SharedTransitionalProjectionFence as Fence;
use Prisma\Sif\Service\TransitionalProjectionIngress as Ingress;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;

require dirname(__DIR__).'/src/autoload.php';

function check(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS ".$label."\n";
}
final class OwnerSession extends PDO {
    public bool $tx=true;
    public string $server='fixture-server';
    public array $owners=[];
    public array $members=[];
    public string $engine='InnoDB';
    public string $editionEngine='InnoDB';
    public array $editionParents=[];
    public function __construct(public string $schema,public string $id) {}
    public function inTransaction():bool {return $this->tx;}
    public function getAttribute(int $attr):mixed {return match($attr) {
        PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
        default=>throw new RuntimeException('Unexpected attribute')
    };}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return new OwnerStatement($this,$sql);
    }
}
final class OwnerStatement extends PDOStatement {
    private array $rows=[];
    public function __construct(private OwnerSession $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        $params??=[];
        $db=$this->db;
        $this->rows=match(true) {
            $this->sql==='SELECT DATABASE()'=>[[$db->schema]],
            $this->sql==='SELECT CONNECTION_ID()'=>[[$db->id]],
            $this->sql==='SELECT @@server_uuid'=>[[$db->server]],
            $this->sql==='SELECT IS_USED_LOCK(?)'=>[[$db->owners[$params[0]]??null]],
            str_starts_with($this->sql,'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES')=>[
                ['TABLE_NAME'=>'curs','ENGINE'=>$db->editionEngine],['TABLE_NAME'=>'inscripcions','ENGINE'=>$db->engine]],
            str_starts_with($this->sql,'SELECT /*+ MAX_EXECUTION_TIME(2000) */')=>$this->census($params),
            default=>throw new RuntimeException('Unexpected SQL')
        };
        return true;
    }
    private function census(array $payments):array {
        $rows=[];$members=$this->db->members;ksort($members,SORT_NUMERIC);
        foreach ($members as $id=>$row) {
            if (!in_array((int)$row['IDPAG'],$payments,true)) continue;
            $parents=$this->db->editionParents[$id]??[[$row['ANY'],$row['MES'],$row['CURS']]];
            foreach ($parents?:[[null,null,null]] as [$y,$m,$c])
                $rows[]=$row+['edition_year'=>$y,'edition_month'=>$m,'edition_course'=>$c];
        }
        return $rows;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        return match($mode) {
            PDO::FETCH_COLUMN=>array_map(static fn(array $r)=>array_values($r)[0],$this->rows),
            PDO::FETCH_NUM=>array_map('array_values',$this->rows),
            default=>$this->rows
        };
    }
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function errorCode():?string {return '00000';}
}
putenv('SIF_ENV=development');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
$config=require dirname(__DIR__).'/private/config/fac044-projection-owner.php';
check(array_keys($config)===['all_channel_coverage']&&$config['all_channel_coverage'] instanceof Closure,'private config contains no credentials or flags');
$base=['env'=>'development','shared_dev_owner'=>'FAC044','legacy_db'=>['dsn'=>'mysql:dbname=web_dev','user'=>'fixture','password'=>'fixture']];
check(Fence::fromPrivateConfiguration($base,$config) instanceof Fence,'existing central WEB bundle reused');
try {
    Fence::fromPrivateConfiguration(array_replace($base,['shared_dev_owner'=>'OTHER']),$config);
    throw new Exception('unscoped account accepted');
} catch (LogicException) {echo "PASS unscoped shared account rejected\n";}
$s=new OwnerSession('sif_dev','17');$w=new OwnerSession('web_dev','28');
$baseline=[42=>['idpag'=>73,'before_cents'=>100],44=>['idpag'=>74,'before_cents'=>0]];
$w->members=[42=>['ID'=>'42','IDPAG'=>'73','ANY'=>'2026','MES'=>'12','CURS'=>'TEST'],
    44=>['ID'=>'44','IDPAG'=>'74','ANY'=>'2026','MES'=>'12','CURS'=>'TEST']];
foreach ([42,44] as $id) {
    $s->owners[Ingress::lockName($id)]='17';$s->owners['sif:uc014:course:'.$id]='17';
    $w->owners['intra-cancel-2008:'.$id]='28';
}
check(!Coverage::runtimeScope($s,$w,$baseline),'disabled gate rejects live scope');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
check(Coverage::runtimeScope($s,$w,$baseline),'exact scope and held mutexes');
check(!$config['all_channel_coverage']($s,$w,$baseline),'no documentary evidence is not qualification');
$w->members[44]['IDPAG']='75';
check(!Coverage::runtimeScope($s,$w,$baseline),'changed IDPAG rejected');
$w->members[44]['IDPAG']='74';
$w->engine='MyISAM';
check(!Coverage::runtimeScope($s,$w,$baseline),'nontransactional table rejected');
$w->engine='InnoDB';
$w->editionEngine='MyISAM';
check(!Coverage::runtimeScope($s,$w,$baseline),'nontransactional edition rejected');
$w->editionEngine='InnoDB';
$w->editionParents[42]=[];
check(!Coverage::runtimeScope($s,$w,$baseline),'missing edition rejected');
$w->editionParents[42]=[['2026','12','TEST'],['2026','12','TEST']];
check(!Coverage::runtimeScope($s,$w,$baseline),'duplicate edition rejected without unique index');
$w->editionParents[42]=[['2026','12','OTHER']];
check(!Coverage::runtimeScope($s,$w,$baseline),'wrong parent edition rejected');
unset($w->editionParents[42]);
$w->members[45]=['ID'=>'45','IDPAG'=>'73','ANY'=>'2026','MES'=>'12','CURS'=>'TEST'];
$w->editionParents[45]=[];
check(!Coverage::runtimeScope($s,$w,$baseline),'unlisted same-IDPAG member with no parent is not hidden');
unset($w->members[45],$w->editionParents[45]);
check(Coverage::runtimeScope($s,$w,$baseline),'original scope restored');
unset($w->owners['intra-cancel-2008:44']);
check(!Coverage::runtimeScope($s,$w,$baseline),'lost member mutex rejected');
$w->owners['intra-cancel-2008:44']='28';
$w->server='other-server';
try { Coverage::runtimeScope($s,$w,$baseline);throw new Exception('different server accepted'); }
catch (Prisma\Sif\Exception\SifException) {echo "PASS different MySQL server rejected\n";}
$w->server=$s->server;
$manifest=Projection::plan('TRANSFER',[['movement_uuid'=>'11111111-1111-4111-8111-111111111111',
    'origin'=>42,'destination'=>44,'cents'=>100]],$baseline);
check(Coverage::runtimeScope($s,$w,$manifest),'canonical recovery manifest');
$s->tx=$w->tx=false;
unset($s->owners[Ingress::lockName(42)],$s->owners[Ingress::lockName(44)]);
check(Coverage::runtimeScope($s,$w,$manifest),'after ACK borrowed CURS may have been released');
check(!Coverage::runtimeScope($s,$w,$baseline),'baseline cannot lose CURS');
$s->tx=$w->tx=true;
foreach ([42,44] as $id) $s->owners[Ingress::lockName($id)]='17';
$w->members[44]['IDPAG']='73';
$shared=[42=>['idpag'=>73,'before_cents'=>100,'shared_family'=>['owner'=>'PACK','members'=>[42=>'2026:12:TEST',44=>'2026:12:TEST']]]];
check(Coverage::runtimeScope($s,$w,$shared),'shared family expanded to every member');
$w->members[44]['CURS']='OTHER';
check(!Coverage::runtimeScope($s,$w,$shared),'changed shared-member edition rejected');
$hash=str_repeat('a',64);
$proof=['concurrency'=>['actual_writer_cases_sha256'=>$hash]];
check(!Readiness::fac044ScopeValid($proof,$hash),'CUR010-only proof not FAC044 authority');
$proof['fac044_projection']=['schema_profile'=>Readiness::FAC044_SCHEMA_PROFILE,'schema_sha256'=>$hash,'reviewed'=>true,'writer_cases_sha256'=>$hash,'cases'=>[
    'CRONS','CUR010','EXTERNAL_SQL','FAC044_REFUND','FAC044_TRANSFER',
    'INTRANET_MONEY','PAY_CALLBACKS','UC071','WEB_PAYMENTS']];
check(Readiness::fac044ScopeValid($proof,$hash),'explicit matching FAC044 scope');
check(!Readiness::fac044ScopeValid($proof,str_repeat('b',64)),'changed tested writer evidence rejected');
$proof['fac044_projection']['schema_profile']='OLD';
check(!Readiness::fac044ScopeValid($proof,$hash),'old schema profile cannot qualify');
$proof['fac044_projection']['schema_profile']=Readiness::FAC044_SCHEMA_PROFILE;
array_pop($proof['fac044_projection']['cases']);
check(!Readiness::fac044ScopeValid($proof,$hash),'incomplete cases rejected');
