<?php
declare(strict_types=1);
// No database/network/SMTP: synthetic PDO only; no outbox or payment mutation.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\WorkerSmtpProfile as Profile;
use Prisma\Sif\Service\GiftPaymentResguard;
use Prisma\Sif\Service\GiftCardRecoveryService;

final class ProfileDb extends PDO
{
    public string $database = 'web_dev';
    public array $profiles = [];
    public array $reads = [];
    public bool $transaction = false;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function getAttribute(int $attribute): mixed { return PDO::ERRMODE_EXCEPTION; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') throw new RuntimeException('Unexpected SQL');
        return new ProfileStatement($this);
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        if (!str_contains($query,'SELECT VALOR FROM params WHERE TIPUS=?')
            || !str_contains($query,'DATAI<=CURRENT_TIMESTAMP')
            || !str_contains($query,'DATAF>=CURRENT_TIMESTAMP')
            || !str_contains($query,'LIMIT 2')) throw new RuntimeException('Unexpected SQL');
        return new ProfileStatement($this);
    }
}
final class ProfileStatement extends PDOStatement
{
    private string $key = '';
    public function __construct(private ProfileDb $db) {}
    public function fetchColumn(int $column=0): mixed { return $this->db->database; }
    public function execute(?array $params=null): bool
    {
        if (count($params??[])!==1) throw new RuntimeException('Missing bound key');
        $this->key=$params[0]; $this->db->reads[]=$this->key;
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array
    {
        if ($mode!==PDO::FETCH_COLUMN) throw new RuntimeException('Unexpected mode');
        return $this->db->profiles[$this->key]??[];
    }
    public function errorCode(): ?string {return '00000';}
}
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;
}
function denied(callable $run,string $status): bool {
    try {$run();} catch (RuntimeException $error) {return $error->getMessage()===$status;}
    return false;
}
$db=new ProfileDb();
$db->profiles=[
    'autentificacioPagament'=>['payment@formacio.prisma.cat|synthetic|Payment'],
    'autentificacioSecretaria'=>['secretary@prisma.cat||Secretary'],
    'autentificacioGestio'=>['management@prisma.cat||Management'],
];
putenv('SIF_SMTP_HOST=obsolete.invalid');
putenv('SIF_SMTP_FROM_EMAIL=obsolete@example.invalid');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.invalid');
foreach (['development'=>'web_dev','preproduction'=>'web_pre','production'=>'gestio','production:web'=>'web'] as $label=>$schema) {
    $env=explode(':',$label)[0];
    $dsn='mysql:host=synthetic;dbname='.$schema;
    putenv('SIF_ENV='.$env); putenv('SIF_LEGACY_DB_DSN='.$dsn);
    $config=['env'=>$env,'legacy_db'=>['dsn'=>$dsn]];
    $db->database=$schema;
    $payment=Profile::resolve($config,'COURSE_PAYMENT',$db);
    $secretary=Profile::resolve($config,'COURSE_CHANGE',$db);
    $management=Profile::resolve($config,'DEBT_CLAIM',$db);
    check($payment['host']==='formacio.prisma.cat' && $payment['smtp_auth']===true
        && $secretary['host']==='smtp-relay.gmail.com' && $secretary['smtp_auth']===false
        && $secretary['password']==='' && $management['from_email']!==$secretary['from_email']
        && $payment['dev_test_recipient']===($env==='development'?'qa@example.invalid':''),
        $label.' exact runtime schema and independent approved providers/identities');
}
check(Profile::genericPaymentRole('COURSE_CHANGE_CONFIRMED')==='COURSE_CHANGE'
    && Profile::genericPaymentRole('UC049_FISCAL_INVOICE')==='INVOICE'
    && Profile::genericPaymentRole('PACK_PAYMENT_CONFIRMED')==='PAYMENT'
    && Profile::genericPaymentRole(GiftPaymentResguard::CODE)==='PAYMENT'
    && Profile::genericPaymentRole(GiftCardRecoveryService::RESEND)==='PAYMENT'
    && denied(fn()=>Profile::genericPaymentRole('UNKNOWN'),'SMTP_TEMPLATE_UNKNOWN'),
    'generic mixed batch selects profile from an allowlisted template');
check(Profile::profileKey('REFUND_INTERNAL')==='autentificacioGestio'
    && Profile::profileKey('REFUND_RECEIPT')==='autentificacioGestio'
    && Profile::profileKey('WORKER_ALERT')==='autentificacioSecretaria'
    && Profile::profileKey('MANUAL_RECEIPT')==='autentificacioPagament',
    'financial, receipt and alert roles use distinct profiles');
$db->database='gestio'; // both schemas are allowed in PROD, only current DSN is selected.
check(denied(fn()=>Profile::resolve($config,'PAYMENT',$db),'WEB_READER_INVALID'),'no implicit fallback to gestio');
$db->database='web';
putenv('SIF_LEGACY_DB_DSN=mysql:host=synthetic;dbname=gestio');
check(denied(fn()=>Profile::resolve($config,'PAYMENT',$db),'WEB_RUNTIME_MISMATCH'),'runtime/config mismatch rejected');
putenv('SIF_LEGACY_DB_DSN='.$dsn);
$db->transaction=true;
check(denied(fn()=>Profile::resolve($config,'PAYMENT',$db),'WEB_READER_INVALID'),'transaction rejected');
$db->transaction=false;
$db->profiles['autentificacioPagament']=[];
check(denied(fn()=>Profile::resolve($config,'PAYMENT',$db),'PROFILE_NOT_FOUND'),'missing payment profile never falls back to Secretaria');
$db->profiles['autentificacioPagament']=['a','b'];
check(denied(fn()=>Profile::resolve($config,'PAYMENT',$db),'MULTIPLE_ACTIVE_PROFILES'),'overlapping profile denied');
check(Profile::profileStatus(['x@formacio.prisma.cat||X'],'autentificacioPagament')==='PROFILE_INVALID'
    && Profile::profileStatus(['x@prisma.cat||X'],'autentificacioInscripcioCopiaInscripcionsFormacio')==='PROFILE_INVALID'
    && Profile::profileStatus(['x@prisma.cat||X'],'autentificacioGestio')==='READY','provider and WEB registration rules remain enforced');
$source=file_get_contents(dirname(__DIR__).'/src/Service/PrivatePaymentNotificationWorker.php');
check(strpos($source,'$transport = ($this->transportResolver)') < strpos($source,'$prepared = $this->composer->prepare(')
    && str_contains($source,"'status'=>'SMTP_PROFILE_UNAVAILABLE','sent'=>false"),
    'profile unavailable leaves notice untouched before composer or claim');
echo "Worker SMTP profiles: PASS; no network, writes or mail\n";
