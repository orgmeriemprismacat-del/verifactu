<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Real session/ACL/CSRF/HMAC/HTTP/MySQL, synthetic local identities only. */
final class Uc029aIntranetHttpTest
{
    private array $servers=[];
    private function port(): string
    {
        $s=stream_socket_server('tcp://127.0.0.1:0',$code,$error);
        if(!is_resource($s))throw new \RuntimeException('No test port');
        $address=stream_socket_get_name($s,false);fclose($s);return $address;
    }
    private function start(string $address,string $root,string $router,array $env): void
    {
        $log=tmpfile();
        $p=proc_open([PHP_BINARY,'-S',$address,'-t',$root,$router],[0=>['pipe','r'],1=>$log,2=>$log],$pipes,$root,$env);
        if(!is_resource($p))throw new \RuntimeException('No test HTTP process');
        fclose($pipes[0]);$this->servers[]=[$p,$log];
        for($i=0;$i<100;$i++){
            $probe=@stream_socket_client('tcp://'.$address,$code,$error,0.1);
            if(is_resource($probe)){fclose($probe);return;}usleep(25000);
        }
        throw new \RuntimeException('Test HTTP startup failed');
    }
    private function request(string $address,string $path,array $body=[],string $cookie='',string $csrf='',string $method='POST',?string $origin=null): array
    {
        $headers=['Content-Type: application/json','X-Requested-With: XMLHttpRequest','Origin: '.($origin??'http://'.$address)];
        if($cookie!=='')$headers[]='Cookie: '.$cookie;
        if($csrf!=='')$headers[]='X-CSRF-Token: '.$csrf;
        $ctx=stream_context_create(['http'=>['method'=>$method,'content'=>json_encode($body,JSON_THROW_ON_ERROR),
            'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
        $raw=file_get_contents('http://'.$address.$path,false,$ctx);
        preg_match('/\s([0-9]{3})\s/',$http_response_header[0]??'',$m);
        $newCookie='';foreach($http_response_header as $header)if(preg_match('/^Set-Cookie:\s*([^;]+)/i',$header,$c))$newCookie=$c[1];
        return ['status'=>(int)($m[1]??0),'raw'=>$raw,'json'=>json_decode($raw,true),'cookie'=>$newCookie];
    }
    public function testRealIntranetCompensationWithRevokedRoleAndLostAcknowledgement(): void
    {
        $db=TestDatabase::fresh();
        // Reuse the monetary fixture already exercised by the SIF HTTP suite.
        [$credit,$invoice]=(new \ReflectionMethod(PaymentRegistrationHttpAuditTest::class,'credit'))->invoke(new PaymentRegistrationHttpAuditTest(),$db);
        $config=require dirname(__DIR__,2).'/config/sif.php';
        $env=getenv(); $databases=[];
        foreach(['SIF_LEGACY_DB'=>'sif_test_uc001_identity_web','SIF_LEGACY_INTRANET_DB'=>'sif_test_uc001_identity_intra'] as $prefix=>$name){
            $db->exec('CREATE DATABASE IF NOT EXISTS '.$name.' CHARACTER SET utf8mb4');
            $dsn=preg_replace('/dbname=[^;]+/','dbname='.$name,$config['db']['dsn']);
            $databases[$prefix]=new \PDO($dsn,$config['db']['user'],$config['db']['password'],[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
            $env[$prefix.'_DSN']=$dsn;$env[$prefix.'_USER']=$config['db']['user'];$env[$prefix.'_PASSWORD']=$config['db']['password'];
        }
        $web=$databases['SIF_LEGACY_DB']; $intra=$databases['SIF_LEGACY_INTRANET_DB'];
        $web->exec('DROP TABLE IF EXISTS params');$web->exec('CREATE TABLE params (TIPUS VARCHAR(50),VALOR TEXT,DATAI TIMESTAMP,DATAF TIMESTAMP NULL)');
        $intra->exec('DROP TABLE IF EXISTS usuaris');$intra->exec('DROP TABLE IF EXISTS apartats');
        $intra->exec('CREATE TABLE usuaris (USUARI VARCHAR(80),PASSWORD TEXT,ROLS TEXT,MENU_EXT TEXT)');
        $intra->exec('CREATE TABLE apartats (URL VARCHAR(190),ROLS_VISUALITZAR TEXT,ROLS_EDITAR TEXT)');
        $key='uc029a-synthetic-legacy-key';$iv=random_bytes(16);
        $cipher=openssl_encrypt('synthetic-password','AES-128-CBC',$key,OPENSSL_RAW_DATA,$iv);
        $credential=base64_encode($iv.hash_hmac('sha256',$cipher,$key,true).$cipher);
        $web->prepare('INSERT INTO params VALUES (?,?,CURRENT_TIMESTAMP-INTERVAL 1 DAY,NULL)')->execute(['keyEncriptar',$key]);
        $intra->prepare('INSERT INTO usuaris VALUES (?,?,?,?)')->execute(['uc029a-operator',$credential,'FACTURACIO','']);
        $intra->prepare('INSERT INTO apartats VALUES (?,?,?)')->execute(['/alumnes/pagaments/','FACTURACIO|SUPORT','FACTURACIO']);
        $tmp=sys_get_temp_dir().'/uc029a-http-'.bin2hex(random_bytes(8));mkdir($tmp,0700);mkdir($tmp.'/sessions',0700);
        $repo=dirname(__DIR__,3);$sif=$this->port();$ui=$this->port();
        $env=array_merge($env,['UC029A_TEST_REPO'=>$repo,'UC029A_TEST_CREDENTIAL'=>$credential,
            'SIF_INTERNAL_API_KEY_ID'=>'uc029a-http-test','SIF_INTERNAL_API_SECRET'=>'uc029a-http-synthetic-secret',
            'SIF_PAYMENT_WRITE_ROLES'=>'FACTURACIO','SIF_INTERNAL_API_ALLOW_HTTP'=>'1',
            'SIF_INTERNAL_API_URL'=>'http://'.$sif.'/api/factures/query.php',
            'SIF_CREDIT_APPLY_API_URL'=>'http://'.$sif.'/api/credits/apply.php',
            'INTRANET_ALLOWED_ORIGINS'=>'http://'.$ui]);
        file_put_contents($tmp.'/router.php', <<<'ROUTER'
<?php
ini_set('session.save_path',__DIR__.'/sessions');
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/fixture-login'){
    require getenv('UC029A_TEST_REPO').'/intranet/Text.php';
    require getenv('UC029A_TEST_REPO').'/intranet/Usuari.php';
    session_start();$user=new Usuari();$user->setUsuari('uc029a-operator');
    $user->setHashPass(getenv('UC029A_TEST_CREDENTIAL'));$user->setRols('ADMIN');
    $_SESSION['usuari']=serialize($user);echo '{}';return;
}
if($path==='/api/credits/apply.php' && is_file(__DIR__.'/lose-ack')){
    $body=json_decode(file_get_contents('php://input'),true);
    if(($body['action']??null)==='apply_credit'){
        unlink(__DIR__.'/lose-ack');ob_start();require getenv('UC029A_TEST_REPO').'/sif/public/api/credits/apply.php';ob_end_clean();
        http_response_code(502);echo 'synthetic lost acknowledgement';return;
    }
}
return false;
ROUTER);
        try {
            $this->start($sif,$repo.'/sif/public',$tmp.'/router.php',$env);
            $this->start($ui,$repo.'/intranet',$tmp.'/router.php',$env);
            $endpoint='/ajax/alumnes/compensarSaldo.php';$page='/alumnes-compensacio-saldo.php';
            Assert::same(405,$this->request($ui,$endpoint,[],method:'GET')['status']);
            Assert::same(401,$this->request($ui,$endpoint,['action'=>'current'])['status']);
            $cookie=$this->request($ui,'/fixture-login')['cookie'];Assert::same(true,$cookie!=='');
            $view=$this->request($ui,$page,[],$cookie,method:'GET');Assert::same(200,$view['status']);
            Assert::same(1,preg_match('/name="uc029a-csrf" content="([a-f0-9]{64})"/',$view['raw'],$match));$csrf=$match[1];
            Assert::same(403,$this->request($ui,$endpoint,['action'=>'current'],$cookie)['status']);
            Assert::same(403,$this->request($ui,$endpoint,['action'=>'current'],$cookie,$csrf,origin:'https://foreign.test')['status']);
            $prepared=$this->request($ui,$endpoint,['action'=>'prepare','uuid_credit'=>$credit,'uuid_factura'=>$invoice,
                'amount'=>'20.00','movement_date'=>'2026-10-26','target_enrollment_id'=>'20','notes'=>'real HTTP fixture'],$cookie,$csrf);
            Assert::same(200,$prepared['status']);Assert::same('PREPARED',$prepared['json']['draft']['status']);
            $id=$prepared['json']['draft']['id'];$confirm=['action'=>'confirm','draft_id'=>$id,'confirmed'=>true,'review_confirmed'=>true];
            // DB roles are reloaded even though the session claimed ADMIN at login.
            $intra->exec("UPDATE usuaris SET ROLS='SUPORT'");
            Assert::same(403,$this->request($ui,$endpoint,$confirm,$cookie,$csrf)['status']);
            Assert::same('80.00',$db->query('SELECT IMPORT_DISPONIBLE FROM credit_balance')->fetchColumn());
            $intra->exec("UPDATE usuaris SET ROLS='FACTURACIO'");
            file_put_contents($tmp.'/lose-ack','1');
            $unknown=$this->request($ui,$endpoint,$confirm,$cookie,$csrf);
            Assert::same(200,$unknown['status']);Assert::same('UNCERTAIN',$unknown['json']['draft']['status']);
            Assert::same('60.00',$db->query('SELECT IMPORT_DISPONIBLE FROM credit_balance')->fetchColumn());
            $current=$this->request($ui,$endpoint,['action'=>'current'],$cookie,$csrf);
            Assert::same($id,$current['json']['draft']['id']);Assert::same('UNCERTAIN',$current['json']['draft']['status']);
            Assert::same(409,$this->request($ui,$endpoint,['action'=>'reset'],$cookie,$csrf)['status']);
            $done=$this->request($ui,$endpoint,$confirm+['amount'=>'999.00','uuid_credit'=>'tampered'],$cookie,$csrf);
            Assert::same(200,$done['status']);Assert::same('CONFIRMED',$done['json']['draft']['status']);
            Assert::same(true,$done['json']['draft']['result']['idempotency_reused']);
            Assert::same('60.00',$done['json']['draft']['result']['import_disponible']);
            Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='COMPENSATION'")->fetchColumn());
            Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='COMPENSATION_ALLOCATION'")->fetchColumn());
            Assert::same('uc029a-operator',$db->query("SELECT ACTOR_ID FROM payment_action_event WHERE RESULT='SUCCEEDED' ORDER BY ID DESC LIMIT 1")->fetchColumn());
            Assert::same(200,$this->request($ui,$endpoint,['action'=>'reset'],$cookie,$csrf)['status']);
        } finally {
            foreach($this->servers as [$process,$log]){proc_terminate($process);proc_close($process);fclose($log);}
            foreach(glob($tmp.'/sessions/*')?:[] as $file)unlink($file);
            foreach(glob($tmp.'/*')?:[] as $file)if(is_file($file))unlink($file);
            rmdir($tmp.'/sessions');rmdir($tmp);
        }
    }
}
