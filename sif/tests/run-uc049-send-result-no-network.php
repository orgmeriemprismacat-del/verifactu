<?php

declare(strict_types=1);

/**
 * Execute the exact PAY send endpoint and Intranet gateway with isolated
 * dependencies. No database, filesystem document, SMTP or network is used.
 * The status reader itself is covered by run-uc049-qa-delivery-status-no-db.php.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    exit(2);
}
$repo = dirname(__DIR__, 2);
$scratch = sys_get_temp_dir() . '/uc049-send-results-' . bin2hex(random_bytes(12));
foreach (['sif/public/api/notifications', 'sif/src/Service', 'sif/config', 'intranet/app/ajax/alumnes'] as $path) {
    if (!mkdir($scratch . '/' . $path, 0700, true) && !is_dir($scratch . '/' . $path)) {
        throw new RuntimeException('Could not create isolated endpoint fixture');
    }
}
$payPath = '/sif/public/api/notifications/uc049-send-dev.php';
$intranetPath = '/intranet/app/ajax/alumnes/sifUc049QaSend.php';
$payFiscalPath = '/sif/public/api/notifications/uc049-send-fiscal.php';
$intranetFiscalPath = '/intranet/app/ajax/alumnes/sifUc049InvoiceSend.php';
foreach ([$payPath, $intranetPath, $payFiscalPath, $intranetFiscalPath] as $path) {
    copy($repo . $path, $scratch . $path);
}
// Exercise the actual route policy and parser, including the existing SMTP
// activation controls. Only persistence, identity and transport are doubled.
foreach (['Uc049InvoiceMailScope', 'Uc049DevQaSendRequest', 'DocumentDownloadId',
    'InternalInvoiceScopeResolver', 'InternalInvoiceIssueScopeResolver'] as $class) {
    $path = '/sif/src/Service/' . $class . '.php';
    copy($repo . $path, $scratch . $path);
}
file_put_contents($scratch . '/sif/config/load-runtime-secrets.php', '<?php');
file_put_contents($scratch . '/sif/config/sif.php', <<<'CONFIG'
<?php
return ['env'=>getenv('SIF_ENV'),'invoice_query'=>['full_read_roles'=>['FACTURACIO','AUDITOR']],
    'invoice_issue'=>['write_roles'=>['FACTURACIO']],
    'documents'=>['root'=>'/synthetic/no-documents'],'internal_api'=>[]];
CONFIG);
file_put_contents($scratch . '/sif/src/autoload.php', <<<'PAY'
<?php
namespace Prisma\Sif\Exception {
    class SifException extends \RuntimeException {
        public static function validation(string $s):self{return new self($s,422);}
        public static function conflict(string $s):self{return new self($s,409);}
        public static function forbidden(string $s):self{return new self($s,403);}
        public static function unavailable(string $s):self{return new self($s,503);}
    }
}
namespace Prisma\Sif\Http {
    class JsonResponse {public static function send(array $body,int $status):void{
        http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);
    }}
}
namespace Prisma\Sif\Domain {class UuidGenerator {}}
namespace Prisma\Sif\Database {class ConnectionFactory {public static function make(array $config):object{return new \stdClass();}}}
namespace Prisma\Sif\Repository {
    class DocumentAccessRepository {}
    class FiscalDocumentAccessRepository {public function __construct(...$args){}}
    class InternalApiRequestRepository {}
    class InvoiceReadRepository {}
    class NotificationOutboxRepository {public function __construct(...$args){}}
    class SifAuditEventRepository {public function __construct(...$args){}}
}
namespace Prisma\Sif\Service {
    class Component {public function __construct(...$args){}}
    class InternalApiAuthenticator extends Component {public function authenticate(...$args):array{
        $GLOBALS['qa_signed_path']=$args[3]??null;
        if(($args[2]??null)!=='POST'||($args[1]??null)!==getenv('UC049_INPUT')
            || (isset($GLOBALS['qa_fixture']['signature_path'])
                &&$GLOBALS['qa_fixture']['signature_path']!==$GLOBALS['qa_signed_path'])){
            throw \Prisma\Sif\Exception\SifException::forbidden('Signature belongs to a different route');
        }
        if(isset($GLOBALS['qa_fixture']['authentication_error'])){
            throw new \Prisma\Sif\Exception\SifException('Authentication denied',$GLOBALS['qa_fixture']['authentication_error']);
        }
        return ['actor_id'=>'qa-operator','roles'=>$GLOBALS['qa_fixture']['actor_roles']
            ??(isset($GLOBALS['qa_fixture']['authorization_error'])?['NO_FISCAL_ROLE']:['FACTURACIO'])];
    }}
    class NotificationMailComposer extends Component {}
    class NotificationOutboxDeliveryService extends Component {}
    class NotificationPhpMailerTransport extends Component {}
    class PrivateDocumentStore extends Component {}
    class Uc049FiscalContactEvidenceReader extends Component {}
    class Uc049InvoiceEmailPreflight extends Component {}
    class Uc049InvoiceMailInspectionService extends Component {}
    class Uc049PreviewAuditService extends Component {}
    class Uc049DevQaSendService extends Component {
        public function __construct($preview,$outbox,$audit,string $scope='DEV_QA_REDIRECT_ONLY') {
            $GLOBALS['qa_queue_scope']=$scope;
        }
        public function queue(...$args):array{
        Uc049InvoiceMailScope::assertOperator($args[1]);
        ++$GLOBALS['qa_queue_calls'];
        return ['uuid_notification'=>'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','idempotency_reused'=>true];
    }}
    class PrivatePaymentNotificationWorker extends Component {public function processOne(...$args):array{
        ++$GLOBALS['qa_worker_calls'];
        return ['status'=>$GLOBALS['qa_fixture']['worker_status']??'SENT'];
    }}
    class Uc049QaDeliveryStatusService extends Component {
        public function __construct($outbox=null,string $scope='DEV_QA_REDIRECT_ONLY') {
            $GLOBALS['qa_reader_scope']=$scope;
        }
        public function read($db,array $actor,string $command):array{
        ++$GLOBALS['qa_reader_calls'];
        if($actor['actor_id']!=='qa-operator'||$command!=='12345678-1234-4234-8234-123456789012'){
            throw new \RuntimeException('Wrong delivery status scope');
        }
        if(isset($GLOBALS['qa_fixture']['reader_error'])){
            throw new \Prisma\Sif\Exception\SifException('No durable SMTP acceptance',$GLOBALS['qa_fixture']['reader_error']);
        }
        return $GLOBALS['qa_fixture']['reader'];
    }}
}
namespace {
    spl_autoload_register(static function(string $class):void {
        $prefix='Prisma\\Sif\\';
        if(str_starts_with($class,$prefix)){
            $file=__DIR__.'/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
            if(is_file($file))require $file;
        }
    });
}
PAY);
file_put_contents($scratch . '/intranet/app/LegacyInvoiceReadContext.php', <<<'INTRANET'
<?php
class LegacyInvoiceReadContext {
    public static function open():array{
        if(isset($GLOBALS['qa_fixture']['authentication_error'])){
            throw new RuntimeException('No authenticated session',$GLOBALS['qa_fixture']['authentication_error']);
        }
        return [new stdClass(),new stdClass()];
    }
    public static function persist(...$args):void{}
}
class LegacyInvoiceMutationAuthorization {public static function assertSameOrigin():void{
    if(isset($GLOBALS['qa_fixture']['origin_error']))throw new RuntimeException('Origin denied',403);
}}
class SifAuthenticatedActor {}
class SifRectificationAccess {
    public static function resolve(...$args):array{
        if(isset($GLOBALS['qa_fixture']['authorization_error']))throw new RuntimeException('Full invoice scope denied',403);
        return ['actor_id'=>'qa-operator','roles'=>['FACTURACIO']];
    }
    public static function assertCsrf(array $server):void{
        if(isset($GLOBALS['qa_fixture']['csrf_error']))throw new RuntimeException('CSRF denied',403);
    }
}
class SifInternalApiClient {
    public function requestUc049DevInvoiceQa(...$args):array{
        $this->assertActorAndCommand($args);
        ++$GLOBALS['qa_client_calls'];$GLOBALS['qa_client_method']='QA';
        return $GLOBALS['qa_fixture']['response'];
    }
    public function requestUc049InvoiceMail(...$args):array{
        $this->assertActorAndCommand($args);
        ++$GLOBALS['qa_client_calls'];$GLOBALS['qa_client_method']='FISCAL';
        return $GLOBALS['qa_fixture']['response'];
    }
    private function assertActorAndCommand(array $args):void{
        if($args!==['qa-operator',['FACTURACIO'],12,'12345678-1234-4234-8234-123456789012']){
            throw new RuntimeException('Authenticated actor and command changed before client request');
        }
    }
}
INTRANET);
foreach (['LegacyInvoiceMutationAuthorization','SifAuthenticatedActor','SifRectificationAccess','SifInternalApiClient'] as $file) {
    file_put_contents($scratch . '/intranet/app/' . $file . '.php', '<?php');
}
$driver = <<<'DRIVER'
$GLOBALS['qa_fixture']=json_decode(getenv('UC049_FIXTURE'),true,32,JSON_THROW_ON_ERROR);
$GLOBALS['qa_queue_calls']=$GLOBALS['qa_worker_calls']=$GLOBALS['qa_reader_calls']=$GLOBALS['qa_client_calls']=0;
$GLOBALS['qa_signed_path']=$GLOBALS['qa_queue_scope']=$GLOBALS['qa_reader_scope']=$GLOBALS['qa_client_method']=null;
$_SERVER['REQUEST_METHOD']='POST';$_SERVER['CONTENT_TYPE']='application/json';
class SyntheticQaInput {
    public $context;
    private int $position=0;
    private string $data;
    public function __construct(){$this->data=(string)getenv('UC049_INPUT');}
    public function stream_open($path,$mode,$options,&$openedPath):bool{return $path==='php://input';}
    public function stream_read(int $count):string{$data=substr($this->data,$this->position,$count);$this->position+=strlen($data);return $data;}
    public function stream_eof():bool{return $this->position>=strlen($this->data);}
    public function stream_stat():array{return [];}
}
stream_wrapper_unregister('php');stream_wrapper_register('php',SyntheticQaInput::class);
ob_start();require getenv('UC049_ENDPOINT');$body=ob_get_clean();
echo json_encode(['http'=>http_response_code(),'body'=>json_decode($body,true),
    'queue'=>$GLOBALS['qa_queue_calls'],'worker'=>$GLOBALS['qa_worker_calls'],
    'reader'=>$GLOBALS['qa_reader_calls'],'client'=>$GLOBALS['qa_client_calls'],
    'signed_path'=>$GLOBALS['qa_signed_path'],'queue_scope'=>$GLOBALS['qa_queue_scope'],
    'reader_scope'=>$GLOBALS['qa_reader_scope'],'client_method'=>$GLOBALS['qa_client_method']],JSON_THROW_ON_ERROR);
DRIVER;
$notification = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$sent = ['ok'=>true,'status'=>'SENT','smtp_accepted'=>true,'uuid_notification'=>$notification,
    'recipient_scope'=>'DEV_QA_REDIRECT_ONLY','real_recipient_authorized'=>false];
$response = ['ok'=>true,'status'=>'SENT','smtp_accepted'=>true,'uuid_notification'=>$notification,
    'delivery_scope'=>'DEV_QA_REDIRECT_ONLY','real_recipient_authorized'=>false,
    'idempotency_reused'=>true,'_http_status'=>200];
$cases = [
    ['PAY verified acceptance',$payPath,['reader'=>$sent],200,'SENT'],
    ['PAY raw SENT without attempt is not success',$payPath,['worker_status'=>'SENT','reader_error'=>409],409,'UC049_SEND_UNAVAILABLE'],
    ['PAY acceptance evidence unavailable',$payPath,['worker_status'=>'SENT','reader_error'=>503],503,'UC049_SEND_UNAVAILABLE'],
    ['PAY status lookup identity drift',$payPath,['reader'=>array_replace($sent,['uuid_notification'=>'11111111-2222-4333-8444-555555555555'])],409,'UC049_SEND_UNAVAILABLE'],
    ['Intranet verified acceptance',$intranetPath,['response'=>$response],200,'SENT'],
];
foreach (['PENDING','AMBIGUOUS_REVIEW','FAILED_REVIEW','CANCELLED'] as $state) {
    $cases[]=['PAY normalized '.$state,$payPath,['worker_status'=>'SENT','reader'=>array_replace($sent,['status'=>$state,'smtp_accepted'=>false])],202,$state];
    $cases[]=['Intranet normalized '.$state,$intranetPath,['response'=>array_replace($response,['status'=>$state,'smtp_accepted'=>false,'_http_status'=>202])],202,$state];
}
foreach ([
    'missing status'=>['status'=>null],
    'invented status'=>['status'=>'ANYTHING'],
    'missing SMTP evidence'=>['smtp_accepted'=>null],
    'string SMTP evidence'=>['smtp_accepted'=>'true'],
    'SENT without acceptance'=>['smtp_accepted'=>false],
    'pending with acceptance'=>['status'=>'PENDING'],
    'HTTP 200 without acceptance'=>['status'=>'PENDING','smtp_accepted'=>false],
    'HTTP 202 with acceptance'=>['_http_status'=>202],
    'missing replay flag'=>['idempotency_reused'=>null],
    'string replay flag'=>['idempotency_reused'=>'false'],
] as $label=>$change) {
    $cases[]=['Intranet rejects '.$label,$intranetPath,['response'=>array_replace($response,$change)],502,'UC049_QA_SEND_UNAVAILABLE'];
}
$fiscalSent=array_replace($sent,['recipient_scope'=>'CONFIRMED_FISCAL_CONTACT','real_recipient_authorized'=>true]);
$fiscalResponse=array_replace($response,['delivery_scope'=>'CONFIRMED_FISCAL_CONTACT','real_recipient_authorized'=>true]);
$fiscalInput=['command_id'=>'12345678-1234-4234-8234-123456789012',
    'confirmation'=>'SEND_CONFIRMED_FISCAL_CONTACT','document_id'=>12];
$qaInput=array_replace($fiscalInput,['confirmation'=>'SEND_DEV_TEST_ONLY']);
$cases[]=['PAY fiscal verified acceptance',$payFiscalPath,['reader'=>$fiscalSent],200,'SENT'];
$cases[]=['PAY fiscal production controls explicitly enabled in isolated fixture',$payFiscalPath,
    ['reader'=>$fiscalSent,'environment'=>['SIF_ENV'=>'production','SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'1']],200,'SENT'];
$cases[]=['PAY fiscal missing ACK is not success',$payFiscalPath,['reader_error'=>409],409,'UC049_SEND_UNAVAILABLE'];
$cases[]=['PAY fiscal acceptance unavailable',$payFiscalPath,['reader_error'=>503],503,'UC049_SEND_UNAVAILABLE'];
$cases[]=['PAY fiscal accepted notification identity drift',$payFiscalPath,
    ['reader'=>array_replace($fiscalSent,['uuid_notification'=>'11111111-2222-4333-8444-555555555555'])],409,'UC049_SEND_UNAVAILABLE'];
foreach(['PENDING','AMBIGUOUS_REVIEW','FAILED_REVIEW','CANCELLED'] as $state){
    $cases[]=['PAY fiscal normalized '.$state,$payFiscalPath,
        ['reader'=>array_replace($fiscalSent,['status'=>$state,'smtp_accepted'=>false])],202,$state];
    $cases[]=['Intranet fiscal normalized '.$state,$intranetFiscalPath,
        ['response'=>array_replace($fiscalResponse,['status'=>$state,'smtp_accepted'=>false,'_http_status'=>202])],202,$state];
}
$cases[]=['Intranet fiscal verified acceptance',$intranetFiscalPath,['response'=>$fiscalResponse],200,'SENT'];
foreach([
    'QA scope'=>['delivery_scope'=>'DEV_QA_REDIRECT_ONLY'],
    'unconfirmed recipient'=>['real_recipient_authorized'=>false],
    'missing ACK'=>['smtp_accepted'=>null],
    'unaccepted SENT'=>['smtp_accepted'=>false],
    'wrong acknowledgement HTTP'=>['_http_status'=>202],
] as $label=>$change){
    $cases[]=['Intranet fiscal rejects '.$label,$intranetFiscalPath,
        ['response'=>array_replace($fiscalResponse,$change)],502,'UC049_QA_SEND_UNAVAILABLE'];
}
$cases[]=['Intranet QA refuses fiscal response',$intranetPath,['response'=>$fiscalResponse],502,'UC049_QA_SEND_UNAVAILABLE'];
foreach([
    [$payFiscalPath,$qaInput],[$payPath,$fiscalInput],
    [$intranetFiscalPath,$qaInput],[$intranetPath,$fiscalInput],
    [$payFiscalPath,$fiscalInput+['scope'=>'DEV_QA_REDIRECT_ONLY']],
    [$intranetFiscalPath,$fiscalInput+['scope'=>'DEV_QA_REDIRECT_ONLY']],
] as [$path,$input]){
    $cases[]=['Confirmation/scope rejected before effects '.$path.' '.count($input),$path,
        ['input'=>$input,'before_effects'=>true],422,str_starts_with($path,'/sif/')?'UC049_SEND_UNAVAILABLE':'UC049_QA_SEND_UNAVAILABLE'];
}
foreach([
    ['production','0','0','qa@example.test'],
    ['production','1','0','qa@example.test'],
    ['preproduction','1','0','qa@example.test'],
    ['test','1','1','qa@example.test'],
    ['unknown','1','1','qa@example.test'],
    ['development','1','0',''],
] as [$env,$smtp,$production,$sink]){
    $cases[]=['Fiscal environment gate '.$env.' SMTP='.$smtp.' production='.$production.' sink='.($sink===''?'missing':'set'),
        $payFiscalPath,['before_effects'=>true,'environment'=>['SIF_ENV'=>$env,
            'SIF_NOTIFICATION_SMTP_ENABLED'=>$smtp,'SIF_NOTIFICATION_ALLOW_PRODUCTION'=>$production,
            'SIF_DEV_SMTP_TEST_RECIPIENT'=>$sink]],503,'UNAVAILABLE'];
}
$cases[]=['QA route never sends outside DEV',$payPath,['before_effects'=>true,
    'environment'=>['SIF_ENV'=>'production','SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'1']],503,'UNAVAILABLE'];
foreach([$payPath,$payFiscalPath] as $path){
    $wrong=$path===$payPath?'/api/notifications/uc049-send-fiscal.php':'/api/notifications/uc049-send-dev.php';
    $cases[]=['HMAC path cannot cross scopes '.$path,$path,
        ['before_effects'=>true,'signature_path'=>$wrong],403,'UC049_SEND_UNAVAILABLE'];
    $cases[]=['Read-only AUDITOR cannot send '.$path,$path,
        ['before_effects'=>true,'actor_roles'=>['AUDITOR']],403,'UC049_SEND_UNAVAILABLE'];
}
foreach([$payPath,$payFiscalPath,$intranetPath,$intranetFiscalPath] as $path){
    foreach(['authentication_error'=>401,'authorization_error'=>403] as $gate=>$http){
        $cases[]=['Authorization gate '.$gate.' '.$path,$path,
            ['before_effects'=>true,$gate=>$http],$http,
            str_starts_with($path,'/sif/')?'UC049_SEND_UNAVAILABLE':'UC049_QA_SEND_UNAVAILABLE'];
    }
}
foreach([$intranetPath,$intranetFiscalPath] as $path){
    foreach(['csrf_error','origin_error'] as $gate){
        $cases[]=['Browser authorization gate '.$gate.' '.$path,$path,
            ['before_effects'=>true,$gate=>403],403,'UC049_QA_SEND_UNAVAILABLE'];
    }
}
$internal=['email'=>'private@example.test','pdf_bytes'=>'%PDF-private',
    'storage_ref'=>'/private/example','recipient_hash'=>str_repeat('a',64)];
$cases[]=['Intranet fiscal strips private response fields',$intranetFiscalPath,
    ['response'=>$fiscalResponse+$internal],200,'SENT'];
$passed=0;$failed=0;
try {
    foreach($cases as [$label,$path,$fixture,$http,$status]) {
        $isPay=str_starts_with($path,'/sif/');
        $isFiscal=$path===$payFiscalPath||$path===$intranetFiscalPath;
        $scope=$isFiscal?'CONFIRMED_FISCAL_CONTACT':'DEV_QA_REDIRECT_ONLY';
        $input=$fixture['input']??($isFiscal?$fiscalInput:$qaInput);
        $env=array_replace(['SIF_ENV'=>'development','SIF_NOTIFICATION_SMTP_ENABLED'=>'1',
            'SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'0','SIF_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.test'],
            $fixture['environment']??[]);
        $pipes=[];
        $process=proc_open([PHP_BINARY,'-n','-r',$driver],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,
            $env+['UC049_ENDPOINT'=>$scratch.$path,'UC049_FIXTURE'=>json_encode($fixture,JSON_THROW_ON_ERROR),
                'UC049_INPUT'=>json_encode($input,JSON_THROW_ON_ERROR)]);
        if(!is_resource($process))throw new RuntimeException('Could not execute endpoint subprocess');
        fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($process);
        $result=json_decode($stdout,true);$body=$result['body']??null;
        $ok=$exit===0&&$stderr===''&&is_array($body)&&($result['http']??null)===$http&&($body['status']??null)===$status;
        $expectedEffects=($fixture['before_effects']??false)?0:1;
        $ok=$ok&&($isPay?($result['queue']??0)===$expectedEffects&&($result['worker']??0)===$expectedEffects
            &&($result['reader']??0)===$expectedEffects:($result['client']??0)===$expectedEffects);
        if($isPay&&($result['signed_path']??null)!==null){
            $ok=$ok&&$result['signed_path']===($isFiscal?'/api/notifications/uc049-send-fiscal.php':'/api/notifications/uc049-send-dev.php');
        }
        if($expectedEffects===1){
            $ok=$ok&&($isPay?($result['queue_scope']??null)===$scope&&($result['reader_scope']??null)===$scope
                &&($result['signed_path']??null)===($isFiscal?'/api/notifications/uc049-send-fiscal.php':'/api/notifications/uc049-send-dev.php')
                :($result['client_method']??null)===($isFiscal?'FISCAL':'QA'));
        }
        if($http===200||$http===202){
            $ok=$ok&&($body['ok']??null)===true&&($body['smtp_accepted']??null)===($status==='SENT')
                &&($body['idempotency_reused']??null)===true
                &&($body['delivery_scope']??null)===$scope
                &&($body['real_recipient_authorized']??null)===$isFiscal
                &&!array_intersect(array_keys($internal),array_keys($body));
        } else {$ok=$ok&&($body['ok']??null)===false;}
        if($ok){++$passed;echo "PASS $label\n";}
        else{++$failed;fwrite(STDERR,"FAIL $label: exit=$exit output=$stdout stderr=$stderr\n");}
    }
} finally {
    $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($scratch,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($entries as $entry){$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}
    rmdir($scratch);
}
echo "UC049 send result: $passed PASS / $failed FAIL (exact endpoints, isolated dependencies, no network)\n";
exit($failed===0?0:1);
