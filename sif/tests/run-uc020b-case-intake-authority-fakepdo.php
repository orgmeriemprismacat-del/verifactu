<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain {
    final class UuidGenerator { public function generate():string {return '22222222-2222-4222-8222-222222222222';} }
}
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    /** The actual WEB reader has its own dedicated FakePDO regression runner. */
    final class SensitiveDiscountPendingEnrollmentGuard {
        public static bool $reject=false;
        public static int $reads=0;
        public static int $releasedSuccess=0;
        public static int $releasedFailure=0;
        public static bool $held=false;
        public static bool $failRelease=false;
        public function assertPendingHoldingLock(array $operation,string $type):void {
            ++self::$reads;
            if(self::$reject)throw SifException::conflict('WEB enrollment is no longer pending.');
            if(self::$held)throw SifException::conflict('WEB lock already held');
            self::$held=true;
        }
        public function releaseHeld(bool $committed):void {
            if(!self::$held)return;
            self::$held=false;
            if($committed){++self::$releasedSuccess;if(self::$failRelease)throw SifException::conflict('WEB lock release uncertain');}
            else ++self::$releasedFailure;
        }
    }
    /** Adapter checks authority closures in isolation; core request has its own runner. */
    final class SensitiveDiscountCaseRegistrationService {
        private \Closure $authorize;
        private \Closure $rule;
        public function __construct(
            object $uuid, array $types, array $statuses, array $roles,
            \Closure $authorize, \Closure $rule
        ) {
            if ($types===[] || $statuses===[] || $roles===[])throw SifException::unavailable('Not configured');
            $this->authorize=$authorize;$this->rule=$rule;
        }
        public function request(
            \PDO $db,string $actor,string $requestId,string $op,string $subject,
            string $type,\DateTimeImmutable $now
        ): array {
            $operation=['UUID_OPERATION'=>$op,'PRODUCT_CODE'=>$GLOBALS['product']??'COURSE_A'];
            if($db->beginTransaction()!==true)throw SifException::unavailable('BEGIN missing');
            try {
                if(($this->authorize)($actor,$operation,$subject,$type)!==true)throw SifException::forbidden('Operation grant denied');
                $rule=($this->rule)($db,$operation,$subject,$type);
                if(($rule['configured']??false)!==true)throw SifException::unavailable('No approved request policy');
                $db->commit();
                return ['uuid_validation'=>'22222222-2222-4222-8222-222222222222',
                    'status'=>'PENDING','idempotency_reused'=>false,
                    'commercial_applied'=>false,'payment_enabled'=>false];
            }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        }
    }
}
namespace {
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountCaseIntakeAuthority;
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/SensitiveDiscountCaseIntakeAuthority.php';
const OP='11111111-1111-4111-8111-111111111111';
const SUBJECT='BENEF:712';
const REQ='uc020b:case:intake:2026';
final class IntakeGrantFakePdo extends \PDO {
    public bool $active=false;
    public bool $grant=true;
    public bool $duplicate=false;
    public bool $queryUnavailable=false;
    public int $queries=0;
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{$this->active=true;return true;}
    public function commit():bool{$this->active=false;return true;}
    public function rollBack():bool{$this->active=false;return true;}
    public function prepare(string $sql,array $options=[]):\PDOStatement|false {
        ++$this->queries;
        if($this->queryUnavailable)return false;
        if(!str_contains($sql,'uc020b_operation_request_grant')
            || !str_contains($sql,'REVOKED_AT IS NULL')
            || !str_contains($sql,'EXPIRES_AT>UTC_TIMESTAMP()')
            || !str_contains($sql,'FOR UPDATE'))throw new \LogicException('Unsafe grant SQL');
        return new IntakeGrantFakeStatement($this);
    }
}
final class IntakeGrantFakeStatement extends \PDOStatement {
    private array $rows=[];
    public function __construct(private IntakeGrantFakePdo $db) {}
    public function execute(?array $params=null):bool{
        if(count($params??[])!==3)throw new \LogicException('Grant query must bind operation, subject and actor');
        $this->rows=[];
        if(($params[0]??null)===OP && ($params[1]??null)===SUBJECT
            && ($params[2]??null)==='secretary' && $this->db->grant) {
            $this->rows=[['ACTOR_ID'=>'secretary']];
            if($this->db->duplicate)$this->rows[]=$this->rows[0];
        }
        return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$policy=[
    'request_roles'=>['SECRETARIA'],
    'pending_states'=>['PENDING_VALIDATION'],
    'beneficiary_roles'=>['BENEFICIARY'],
    'rules'=>['5'=>[
        'rule_code'=>'DOC_REQUEST_V1','rule_version'=>'v1','product_codes'=>['COURSE_A']
    ]],
];
$passed=0;$failed=0;
function ok(bool $c,string $label):void{global $passed,$failed;if($c){++$passed;echo '[PASS] '.$label.PHP_EOL;}else{++$failed;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function blocked(int $expected,callable $fn,string $label):void{
    try {$fn();ok(false,$label);}catch(SifException $e){ok($e->getCode()===$expected,$label);}
    catch(\Throwable $e){ok(false,$label.' unexpected '.$e::class);}
}
function runIntake(array $p,?IntakeGrantFakePdo $db=null,array $roles=['SECRETARIA'],string $type='5',string $actor='secretary'):array{
    $db??=new IntakeGrantFakePdo();
    return (new SensitiveDiscountCaseIntakeAuthority($p,new \Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard()))->register($db,$actor,$roles,REQ,OP,SUBJECT,$type);
}
$db=new IntakeGrantFakePdo();
$res=runIntake($policy,$db);
ok($res['status']==='PENDING'&&$res['commercial_applied']===false&&$res['payment_enabled']===false,'authorized intake returns pending without price/payment');
ok($db->queries===1&&!$db->inTransaction(),'grant scoped SQL checked inside transaction');
ok(\Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard::$reads===1,'WEB pending enrollment must be checked before case grant');
ok(\Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard::$releasedSuccess===1&&!\Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard::$held,'WEB lock released only after SIF success');
\Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard::$reject=true;
blocked(409,fn()=>runIntake($policy),'stale WEB enrollment blocks pending case even with valid grant');
\Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard::$reject=false;
$db=new IntakeGrantFakePdo();$db->grant=false;
blocked(403,fn()=>runIntake($policy,$db),'missing per-operation grant blocks even allowed role');
ok(!$db->inTransaction(),'denied grant rolls back');
$db=new IntakeGrantFakePdo();$db->duplicate=true;
blocked(403,fn()=>runIntake($policy,$db),'ambiguous operation grants blocked');
$db=new IntakeGrantFakePdo();$db->queryUnavailable=true;
blocked(503,fn()=>runIntake($policy,$db),'unavailable grant SQL fails closed');
blocked(403,fn()=>runIntake($policy,null,['WORKER']),'different role denied');
blocked(401,fn()=>runIntake($policy,null,['sEcReTaRiA']),'noncanonical roles rejected');
blocked(401,fn()=>runIntake($policy,null,[]),'no roles rejected');
blocked(401,fn()=>runIntake($policy,null,['SECRETARIA'],'5',''),'no actor rejected');
blocked(503,fn()=>runIntake($policy,null,['SECRETARIA'],'6'),'category not configured');
blocked(503,fn()=>runIntake(['request_roles'=>['SECRETARIA'],'pending_states'=>['PENDING_VALIDATION'],'beneficiary_roles'=>['BENEFICIARY'],'rules'=>[]]),'no configured documentary categories');
$bad=$policy;$bad['rules']['5']['internal_cause']='personal';
blocked(422,fn()=>runIntake($bad),'rule cannot smuggle a personal reason');
$bad=$policy;$bad['rules']['5']['rule_code']='';
blocked(422,fn()=>runIntake($bad),'missing configured rule code');
$bad=$policy;$bad['rules']['9']=$bad['rules']['5'];
blocked(422,fn()=>runIntake($bad),'unknown category rejected');
$bad=$policy;$bad['request_roles']=[];
blocked(503,fn()=>runIntake($bad),'no role defaults');
$bad=$policy;$bad['beneficiary_roles']=[];
blocked(503,fn()=>runIntake($bad),'no subject role defaults');
$bad=$policy;$bad['pending_states']=[];
blocked(503,fn()=>runIntake($bad),'no commercial status defaults');
$bad=$policy;$bad['rules']['5']['product_codes']=['COURSE_B'];
blocked(403,fn()=>runIntake($bad),'product outside explicit requested rule denied');
$bad=$policy;$bad['rules']['5']['product_codes']=['COURSE_A','COURSE_A'];
ok(runIntake($bad)['status']==='PENDING','duplicate product configuration collapses safely');
$GLOBALS['product']='COURSE_B';
blocked(403,fn()=>runIntake($policy),'runtime operation course cannot be spoofed by policy request');
unset($GLOBALS['product']);
$universal=$policy;$universal['rules']['5']['product_codes']=['TOTS'];
$GLOBALS['product']='COURSE_B';
ok(runIntake($universal)['status']==='PENDING','all-course TOTS rule accepts another WEB course when case grant exists');
unset($GLOBALS['product']);
$guardClass=\Prisma\Sif\Service\SensitiveDiscountPendingEnrollmentGuard::class;
$guardClass::$releasedSuccess=0;$guardClass::$releasedFailure=0;
$db=new IntakeGrantFakePdo();$db->grant=false;
blocked(403,fn()=>runIntake($policy,$db),'operation grant failure must unwind held WEB read');
ok($guardClass::$releasedFailure===1&&!$guardClass::$held,'SIF authorization error releases WEB lock');
$guardClass::$releasedSuccess=0;$guardClass::$failRelease=true;
blocked(409,fn()=>runIntake($policy),'WEB lock release uncertainty must not acknowledge case success');
ok(!$guardClass::$held,'ambiguous lock release does not leave lock held');
$guardClass::$failRelease=false;

echo 'UC020b case intake authority: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed?1:0);
}
