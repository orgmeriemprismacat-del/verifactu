<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\GroupedPaymentInvitationPolicy as Invitation;
use Prisma\Sif\Service\GroupedPaymentAccessIdentity as Identity;
use Prisma\Sif\Service\GroupedPaymentAccessOtpService as Otp;

// Scripted SQL boundary, not a MySQL concurrency test. Unexpected SQL fails.
final class InvocationDb extends PDO
{
    public array $events=[];
    public array $members=[];
    public array $contacts=[];
    public int $contactHistory=0;
    public int $invalidations=0;
    public bool $busy=false;
    public bool $failUpdate=false;
    public int $releases=0;
    private ?array $snapshot=null;
    public function __construct(private string $schema) {}
    public function prepare(string $query,array $options=[]): PDOStatement|false
    { return new InvocationStatement($this,$query); }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    { $stmt=$this->prepare($query); $stmt->execute(); return $stmt; }
    public function inTransaction(): bool { return $this->snapshot!==null; }
    public function beginTransaction(): bool { $this->snapshot=[$this->events,$this->invalidations]; return true; }
    public function commit(): bool { $this->snapshot=null; return true; }
    public function rollBack(): bool
    { [$this->events,$this->invalidations]=$this->snapshot; $this->snapshot=null; return true; }
    public function run(string $query,array $args): array {
        $q=preg_replace('/\s+/',' ',trim($query));
        if ($q==='SELECT DATABASE()') return [[$this->schema]];
        if (str_starts_with($q,'SELECT GET_LOCK(')) return [[$this->busy?0:1]];
        if (str_starts_with($q,'SELECT RELEASE_LOCK(')) { ++$this->releases; return [[1]]; }
        if (str_contains($q,'FROM inscripcions')) return $this->members;
        if (str_contains($q,'FROM payment_link_source_block')) return [];
        if (str_contains($q,'FROM payment_access_contact')) {
            if (str_starts_with($q,'SELECT COUNT(*)')) return [[max(count($this->contacts),$this->contactHistory)]];
            return $this->contacts;
        }
        if (str_contains($q,'FROM payment_access_audit')) return $this->events===[]?[]:[end($this->events)];
        if (str_starts_with($q,'INSERT INTO payment_access_audit')) {
            $this->events[]=['ID'=>count($this->events)+1,'EVENT_CODE'=>$args[0],'ID_INSC'=>$args[2],
                'UUID_AUTHORIZATION'=>$args[4],'RECIPIENT_SHA256'=>$args[7],'issued_epoch'=>$args[8]];
            return [];
        }
        if (str_starts_with($q,'UPDATE payment_access_challenge')) {
            if ($this->failUpdate) throw new RuntimeException('Simulated update failure',503);
            ++$this->invalidations; return [];
        }
        throw new RuntimeException('Unexpected SQL: '.$q);
    }
}
final class InvocationStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private InvocationDb $db,private string $sql) {}
    public function execute(?array $params=null): bool { $this->rows=$this->db->run($this->sql,$params??[]); return true; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed
    { return array_shift($this->rows)??false; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column=0): mixed
    { return isset($this->rows[0])?(array_values($this->rows[0])[$column]??false):false; }
    public function closeCursor(): bool { $this->rows=[]; return true; }
}
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Unexpected journal state'); }
function rejected(callable $call,int $code): void {
    try { $call(); } catch (RuntimeException $e) { check($e->getCode()===$code); return; }
    throw new RuntimeException('Unexpected command success');
}
foreach (['SIF_ENV=development','SIF_PAYMENT_ACCESS_OTP_ENABLED=1','SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1',
    'SIF_PAYMENT_LINK_REVOCATION_ENABLED=1','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=1',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1','SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=600',
    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET='.str_repeat('x',32),'SIF_PAY_WEB_ROOT=',
    'PRISMA_UC130_ENABLED=0'] as $setting) putenv($setting);
$sif=new InvocationDb('sif_dev'); $web=new InvocationDb('web_dev');
$member=['ID'=>1,'TIPUS_INSC'=>'P','INSC CURS'=>'1','NOM'=>'Example','COGNOMS'=>'Synthetic',
    'DNI'=>'TEST','CORREU'=>'example@example.invalid','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00'];
$web->members=[$member,array_replace($member,['ID'=>2])];
$run=fn(string $action,?int $version=null)=>Invitation::command($sif,$web,'PACK',20,$action,$version,'synthetic');
check($run('READ')['status']==='INITIAL');
$first=$run('ROTATE',0);
check($first['status']==='ROTATED'&&$first['version']===1&&count($sif->events)===1&&$sif->invalidations===1);
putenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=1200');
check($run('READ')['expires_at']===$first['expires_at']);
rejected(fn()=>$run('ROTATE',0),409);
$sif->busy=true; rejected(fn()=>$run('REVOKE',1),409); $sif->busy=false;
$sif->failUpdate=true; rejected(fn()=>$run('REVOKE',1),503); $sif->failUpdate=false;
check(count($sif->events)===1&&$sif->invalidations===1&&!$sif->inTransaction());
$revoked=$run('REVOKE',1);
check($revoked['status']==='REVOKED'&&$revoked['url']===null&&$revoked['version']===2);
check($run('REVOKE',2)['version']===2&&count($sif->events)===2);
rejected(fn()=>$run('ROTATE',1),409);
$replacement=$run('ROTATE',2);
check($replacement['status']==='ROTATED'&&$replacement['version']===3);

// Exercise the real PAY-to-Redsys admission boundary, with a sentinel in
// place of the shared financial owner. No bank or financial writes here.
$contact=Identity::contact($sif,$web,['source'=>'PACK','idpag'=>20,'version'=>3]);
$proof=Otp::checkoutProof('PACK',20,$contact,time()+300);
$calls=0;
$owner=function () use (&$calls) { ++$calls; return 'admitted'; };
$admit=fn(mixed $candidate)=>Otp::withCheckoutProof($sif,$web,'PACK',20,$candidate,$owner);
check($admit($proof)==='admitted'&&$calls===1);
rejected(fn()=>$admit(null),409);
rejected(fn()=>$admit(array_replace($proof,['idpag'=>21])),409);
rejected(fn()=>$admit(array_replace($proof,['source'=>'GRUP'])),409);
rejected(fn()=>$admit(array_replace($proof,['verified_until'=>time()-1])),409);
rejected(fn()=>$admit(array_replace($proof,['version'=>1])),403);
$sif->busy=true; rejected(fn()=>$admit($proof),409); $sif->busy=false;
$web->members[0]['PAGAMENT']='1.00';
rejected(fn()=>$admit($proof),409);
$web->members[0]['PAGAMENT']='0.00';
check($calls===1);

// A changed authorized payer cannot use an invitation or grant bound to the
// previous contact. Only a new generation bound to the new contact works.
$sif->contacts=[['UUID_AUTHORIZATION'=>'synthetic-authorization','ID_INSC'=>1,
    'PAYER_NAME'=>'Synthetic changed payer','PAYER_EMAIL'=>'changed@example.invalid',
    'EMAIL_SHA256'=>hash('sha256','changed@example.invalid')]];
$sif->contactHistory=1;
rejected(fn()=>$admit($proof),403);
check($run('READ')['status']==='STALE_CONTACT'&&$calls===1);
$new=$run('ROTATE',3);
check($new['status']==='ROTATED'&&$new['version']===4);
$newContact=Identity::contact($sif,$web,['source'=>'PACK','idpag'=>20,'version'=>4]);
$newProof=Otp::checkoutProof('PACK',20,$newContact,time()+300);
rejected(fn()=>$admit($proof),403);
check($admit($newProof)==='admitted'&&$calls===2);
$sif->contacts=[];
rejected(fn()=>$admit($newProof),403);
check($calls===2);

$web->members[0]['TIPUS_INSC']='G';
rejected(fn()=>$run('READ'),409);check(count($sif->events)===4);
$web->members[0]['TIPUS_INSC']='P';
$web->members[0]['PAGAMENT']=$web->members[1]['PAGAMENT']='100.00';
check($run('READ')['status']==='UNAVAILABLE');
check($run('REVOKE',4)['status']==='REVOKED');
check($calls===2);
check($sif->releases>0);
echo "PASS grouped command and payment admission SQL boundaries (synthetic)\n";
