<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(2);
require_once dirname(__DIR__).'/src/Exception/SifException.php';
require_once dirname(__DIR__).'/src/Service/InternalStudentEconomicScopeResolver.php';
require_once dirname(__DIR__).'/src/Service/StudentConsultationSectionAcl.php';
require_once dirname(__DIR__).'/src/Domain/UuidGenerator.php';
require_once dirname(__DIR__).'/src/Repository/PaymentActionEventWriter.php';
require_once dirname(__DIR__).'/src/Repository/PaymentActionEventRepository.php';
require_once dirname(__DIR__).'/src/Repository/StudentEconomicReadRepository.php';
require_once dirname(__DIR__).'/src/Service/InvoiceQueryCriteriaValidator.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\InternalStudentEconomicScopeResolver;
use Prisma\Sif\Service\StudentConsultationSectionAcl;

function check(bool $value,string $message):void {
    if (!$value) throw new LogicException($message);
}
function denied(callable $fn):void {
    try { $fn(); } catch (SifException $e) { check($e->getCode()===403,'Wrong denial status'); return; }
    throw new LogicException('Unauthorized economic role resolved');
}
// The current canonical apartado READ ACL is the only permission source
// for the main screen. Role zero is an exact legitimate value, not a wildcard.
$allowed=StudentConsultationSectionAcl::matchReadRoles([0,'42'],'0|42|','0|');
check($allowed===['0'],'Role zero is preserved in current READ policy');
$walletActor=['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>['42','FAC044_READ'],'source_channel'=>'INTERNAL_API'];
check(StudentConsultationSectionAcl::walletReadActor($walletActor)['roles']===['42'],'Route assertion removed only from numeric read evaluation');
denied(fn()=>StudentConsultationSectionAcl::walletReadActor(['roles'=>['42']]));
denied(fn()=>StudentConsultationSectionAcl::matchReadRoles(
    StudentConsultationSectionAcl::walletReadActor(['roles'=>['42','FAC044_READ','FAC044_WRITE']])['roles'],'42|','42|'));
final class StudentAclQueryDouble extends PDOStatement {
    private array $result=[];
    public function __construct(private array $data,private bool $account) {}
    public function execute(?array $params=null):bool {
        $this->result=$this->account?$this->data:array_merge(...array_map(fn($route)=>$this->data[$route]??[], $params));
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->result;}
}
final class StudentAclDatabaseDouble extends PDO {
    public function __construct(private array $routes) {}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return str_contains($query,'FROM usuaris')
            ?new StudentAclQueryDouble([['ROLS'=>'42|43|','LOGIN_ENABLED'=>1]],true)
            :new StudentAclQueryDouble($this->routes,false);
    }
}
$route='/alumnes/mostrar-alumne/';
$refundRoute=StudentConsultationSectionAcl::REFUNDS_ROUTE;
$invoiceRoute=StudentConsultationSectionAcl::INVOICE_ROUTE;
$actor=['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>['42','43'],'source_channel'=>'INTERNAL_API'];
$routes=[$route=>[['ROLS_VISUALITZAR'=>'42|']],$refundRoute=>[['ROLS_VISUALITZAR'=>'43|']],$invoiceRoute=>[['ROLS_VISUALITZAR'=>'43|']]];
check(StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($routes),$actor,$refundRoute)===['42'],'Both independent live read grants');
check(StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($routes),$actor,$invoiceRoute)===['42'],'Invoice needs its own live route');
denied(fn()=>StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($routes),array_replace($actor,['roles'=>['42']]),$refundRoute));
denied(fn()=>StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($routes),$actor,'/other/'));
$missing=$routes;unset($missing[$refundRoute]);
denied(fn()=>StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($missing),$actor,$refundRoute));
$currentRefundRoute='/facturacio/gestio-devolucions/';
$current=$missing;$current[$currentRefundRoute]=[['ROLS_VISUALITZAR'=>'43|']];
check(StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($current),$actor,$refundRoute)===['42'],'Moved refund route grants the same independently verified VIEW permission');
denied(fn()=>StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($current),array_replace($actor,['roles'=>['42']]),$refundRoute));
$ambiguous=$routes;$ambiguous[$currentRefundRoute]=$current[$currentRefundRoute];
denied(fn()=>StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($ambiguous),$actor,$refundRoute));
$duplicateRefund=$current;$duplicateRefund[$currentRefundRoute][]=['ROLS_VISUALITZAR'=>'43|'];
denied(fn()=>StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($duplicateRefund),$actor,$refundRoute));

$duplicate=$routes;$duplicate[$invoiceRoute][]=['ROLS_VISUALITZAR'=>'43|'];
denied(fn()=>StudentConsultationSectionAcl::readRoles(new StudentAclDatabaseDouble($duplicate),$actor,$invoiceRoute));
$zero=new InternalStudentEconomicScopeResolver($allowed);
check($zero->resolveFull(['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>[0]])['student_economic_scope_role']==='0','Role zero has exact string audit identity');
denied(fn()=>$zero->resolveFull(['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>['99']]));
check(StudentConsultationSectionAcl::matchReadRoles(['42','99'],'42|99','42|')===['42'],'Only current view roles granted; no edit requirement');
denied(fn()=>StudentConsultationSectionAcl::matchReadRoles(['42'],'99','42'));
denied(fn()=>StudentConsultationSectionAcl::matchReadRoles(['42','99'],'42','42'));
denied(fn()=>StudentConsultationSectionAcl::matchReadRoles(['42'],'42','99'));
denied(fn()=>StudentConsultationSectionAcl::matchReadRoles(['42'],'42',''));
denied(fn()=>StudentConsultationSectionAcl::matchReadRoles(['42'],'42','42|*'));
denied(fn()=>StudentConsultationSectionAcl::matchReadRoles(['42'],'42|no','42'));
$actor=['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>[' 42 ',42,'99'],'request_id'=>'TEST'];
$scope=new InternalStudentEconomicScopeResolver(['42','ECONOMIC_FULL'],['99']);
$full=$scope->resolveFull($actor);
check($full['roles']===['42','99'],'Numeric roles must remain strings');
check($full['student_economic_scope_role']==='42','FULL audit label numeric string');
check($full['invoice_scope_role']==='42','Invoice audit label numeric string');
check($full['student_scope']['write']===false,'Read grants no writes');
$minimal=$scope->resolve(['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>[99]]);
check($minimal['student_economic_scope']['projection']==='MINIMAL','MINIMAL preserved');
check($minimal['student_economic_scope_role']==='99','MINIMAL audit label numeric string');
denied(fn()=>$scope->resolveFull(['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>[99]]));
denied(fn()=>$scope->resolve(['actor_id'=>'SYNTHETIC_OPERATOR','roles'=>['UNRELATED']]));
denied(fn()=>(new InternalStudentEconomicScopeResolver([],[]))->resolve($actor));
denied(fn()=>(new InternalStudentEconomicScopeResolver([],[]))->resolveFull($actor));
$eventRepository=new PaymentActionEventRepository(new UuidGenerator());
$validate=new ReflectionMethod($eventRepository,'validate');
$event=$validate->invoke($eventRepository,[
    'request_id'=>'SYNTHETIC-READ','correlation_id'=>'SYNTHETIC-READ','action'=>'SEARCH',
    'result'=>'REQUESTED','is_terminal'=>false,'source_environment'=>'DEVELOPMENT',
    'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$full['actor_id'],
    'actor_role'=>$full['student_economic_scope_role'],'occurred_at'=>'2026-12-28 00:00:00',
]);
check($event['actor_role']==='42','Existing audit repository accepts actual numeric role');
$case=new ReflectionMethod(\Prisma\Sif\Repository\StudentEconomicReadRepository::class,'identityCase');
check($case->invoke(null,' aBc123z ',true)==='ABC123Z','Exact ASCII document casing');
check($case->invoke(null,' EXAMPLE@EXAMPLE.ORG ',false)==='example@example.org','Exact ASCII fallback casing');
if (!function_exists('mb_strtoupper') || !function_exists('mb_strtolower')) {
    try { $case->invoke(null,'ÀBC',true); throw new LogicException('Unicode identity guessed without mbstring'); }
    catch (SifException $e) { check($e->getCode()===503,'Unverified Unicode must fail closed'); }
} else {
    check($case->invoke(null,'àbc',true)==='ÀBC','Existing Unicode normalization preserved');
}
$validator=new \Prisma\Sif\Service\InvoiceQueryCriteriaValidator();
check($validator->validate(['uuid_factura'=>'12345678-1234-4234-8234-123456789abc'])['uuid_factura']==='12345678-1234-4234-8234-123456789abc','Invoice reads do not need mbstring');
check(isset($validator->validate(['num_visible'=>str_repeat('à',40)])['num_visible']),'UTF-8 length is characters, not bytes');
try { $validator->validate(['num_visible'=>str_repeat('à',41)]); throw new LogicException('Overlong Unicode accepted'); }
catch (SifException $e) { check($e->getCode()===422,'Long criterion rejected'); }
try { $validator->validate(['num_visible'=>"\xff"]); throw new LogicException('Invalid UTF-8 accepted'); }
catch (SifException $e) { check($e->getCode()===422,'Invalid encoding rejected'); }
$source=file_get_contents(dirname(__DIR__).'/public/api/students/economics.php');
$begin=strpos($source,'$documentsOnly=');
$authorization=strpos($source,'$panelStage = \'ECONOMIC_AUTHORIZATION\'',$begin);
$connection=strpos($source,"ConnectionFactory::makeStudentConsultationReader(\$config,'web',\$actor)",$begin);
$read=strpos($source,'$gateway->view(',$begin);
check($begin!==false && $authorization!==false && $connection!==false && $read!==false && $authorization<$connection && $connection<$read,'Economic role must be checked before opening WEB');
$preflight=substr($source,$authorization,$connection-$authorization);
check(str_contains($preflight,'$scopeResolver->resolveFull($actor)') && str_contains($preflight,'$scopeResolver->resolve($actor)'),'FULL documents and FULL/MINIMAL aggregate preflight');
check(strpos($source,'$authenticator->authenticate(')<$authorization,'Signed actor first');
check(str_contains($preflight,'StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)'),'Explicit main-screen action uses canonical ACL');
check(str_contains($preflight,'StudentConsultationSectionAcl::INVOICE_ROUTE'),'Selected documents require the live invoice route');
$walletSource=file_get_contents(dirname(__DIR__).'/public/api/payments/pending-refunds.php');
$begin=strpos($walletSource,"if ((\$cmd['action']??null)==='wallet_summary')");
$end=strpos($walletSource,"\$actor=\$identity['actor_id'];",$begin);
$walletRead=substr($walletSource,$begin,$end-$begin);
check($begin!==false && $end!==false && strpos($walletSource,'->authenticate(')<$begin,'Wallet uses signed request');
check(str_contains($walletRead,'StudentConsultationSectionAcl::REFUNDS_ROUTE') &&
    str_contains($walletRead,'->resolveFull($readActor)') &&
    strpos($walletRead,'->resolveFull($readActor)')<strpos($walletRead,'PendingRefundRuntimeOwner::load($base)'),'Wallet authorization before owner');
check(!str_contains($walletRead,'full_read_roles') && !str_contains($walletRead,'FAC044_WRITE') &&
    str_contains($walletRead,'transitionalProjectionFenceEnabled()') && str_contains($walletRead,'walletSummary('),'No role list, write grant or fence bypass');
$acl=file_get_contents(dirname(__DIR__).'/src/Service/StudentConsultationSectionAcl.php');
check(!str_contains($acl,'SIF_STUDENT_ECONOMIC_FULL_READ_ROLES') && !str_contains($acl,'ROLS_EDITAR'),'No duplicate role configuration nor write grant');
check(str_contains($acl,'SELECT ROLS_VISUALITZAR FROM apartats') && str_contains($acl,'/alumnes/mostrar-alumne/'),'Exact current VIEW route');

$factory=file_get_contents(dirname(__DIR__).'/src/Database/ConnectionFactory.php');
$reader=substr($factory,strpos($factory,'public static function makeStudentConsultationReader'),strpos($factory,'public static function sharedUc023Projection')-strpos($factory,'public static function makeStudentConsultationReader'));
check(str_contains($acl,"ConnectionFactory::makeStudentConsultationReader(\$config,'intranet',\$actor)"),'ACL has its own read session');
check(!str_contains($reader,'TransitionalWebGrantBoundary::assertSession') && !str_contains($reader,'assertCoherentFence'),'Read does not depend on writer qualification');
foreach (['SifDatabaseCredentialBoundary::assertSafe','assertDatabase($db,$kind)','PDO::ATTR_PERSISTENT=>false','PDO::ATTR_EMULATE_PREPARES=>false','SET SESSION TRANSACTION READ ONLY','@@SESSION.transaction_read_only','@@SESSION.tx_read_only','STUDENT_READ_CONTEXT'] as $required)
    check(str_contains($reader,$required),'Reader boundary missing: '.$required);
check(str_contains($source,"? ConnectionFactory::makeStudentConsultationReader(\$config,'web',\$actor)"),'Scoped WEB reader selected');
check(str_contains($source,'reason=%s') && str_contains($source,'getPrevious()'),'Safe stage and nested errno diagnostics');

// No MySQL connection: exercise the exact enforcement routine with a PDO
// contract double (does not claim server qualification).
require_once dirname(__DIR__).'/src/Database/ConnectionFactory.php';
final class StudentReaderStateStatement extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column=0):mixed { return $this->value; }
}
final class StudentReaderSessionDouble extends PDO {
    public array $calls=[];
    public function __construct(private string $mode) {}
    public function inTransaction():bool { return $this->mode==='already_open'; }
    public function getAttribute(int $attribute):mixed {
        return match($attribute) {
            PDO::ATTR_DRIVER_NAME=>'mysql',
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_PERSISTENT=>$this->mode==='persistent',
            default=>throw new LogicException('Unexpected attribute'),
        };
    }
    public function exec(string $statement):int|false {
        $this->calls[]=$statement;
        return $this->mode==='set_failed'?false:0;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        $this->calls[]=$query;
        if ($query==='SELECT @@SESSION.transaction_read_only' && in_array($this->mode,['old_mysql','transport'],true)) {
            $error=new PDOException('synthetic');
            $error->errorInfo=['HY000',$this->mode==='old_mysql'?1193:2006,'synthetic'];
            throw $error;
        }
        return new StudentReaderStateStatement($this->mode==='not_read_only'?'0':'1');
    }
}
$enforce=new ReflectionMethod(\Prisma\Sif\Database\ConnectionFactory::class,'requireStudentReadOnlySession');
foreach (['ok','old_mysql'] as $mode) {
    $db=new StudentReaderSessionDouble($mode);
    $enforce->invoke(null,$db);
    check($db->calls[0]==='SET SESSION TRANSACTION READ ONLY','Server session is set before verifying');
    check(count($db->calls)===($mode==='old_mysql'?3:2),'Fallback only on unknown variable');
}
foreach (['already_open','persistent','set_failed','not_read_only','transport'] as $mode) {
    $db=new StudentReaderSessionDouble($mode);
    $rejected=false;
    try {$enforce->invoke(null,$db);}catch(RuntimeException $error){$rejected=true;}
    check($rejected,'Unsafe read-only session accepted: '.$mode);
    check(!in_array('SELECT @@SESSION.tx_read_only',$db->calls,true),'Fallback on unrelated error');
}

echo "STUDENT ECONOMIC PANEL ACL: numeric role/audit, FULL/MINIMAL denial and preflight ordering PASS\n";

$endpoint=file_get_contents(dirname(__DIR__).'/public/api/students/economics.php');
$begin=strpos($endpoint,"if ((\$payload['action']??null)==='student_consultation_balances')");
check($begin!==false,'Missing scoped balance endpoint');
$branch=substr($endpoint,$begin,strpos($endpoint,'// Manual invoice discovery',$begin)-$begin);
check(strpos($branch,'->resolveFull($actor)')<strpos($branch,'makeStudentConsultationReader'),'Balance must verify live ACL before WEB scope');
check(!str_contains($branch,'FAC044_WRITE')&&!str_contains($branch,'INSERT')&&!str_contains($branch,'UPDATE'),'Balance must not demand or call a writer');
