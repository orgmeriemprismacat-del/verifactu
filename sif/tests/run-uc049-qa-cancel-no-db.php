<?php

declare(strict_types=1);

/** UC049 QA cancellation: exact service source with isolated dependencies. */
namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function validation(string $s): self { return new self($s, 422); }
        public static function unavailable(string $s): self { return new self($s, 503); }
        public static function conflict(string $s): self { return new self($s, 409); }
        public static function forbidden(string $s): self { return new self($s, 403); }
    }
}
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    final class Uc049QaDeliveryStatusService {
        public string $status='PENDING';
        public string $scope='DEV_QA_REDIRECT_ONLY';
        public bool $denied=false;
        public int $reads=0;
        public function read(\PDO $db,array $actor,string $commandId):array{
            ++$this->reads;
            if($this->denied)throw SifException::forbidden('untrusted actor');
            return ['status'=>$this->status,
                'recipient_scope'=>$this->scope,
                'real_recipient_authorized'=>$this->scope==='CONFIRMED_FISCAL_CONTACT',
                'uuid_notification'=>'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'];
        }
    }
    final class NotificationOutboxDeliveryService {
        public bool $race=false;
        public int $cancels=0;
        public array $reasons=[];
        public function cancelPending(\PDO $db,string $uuid,string $reason):array{
            ++$this->cancels;
            $this->reasons[]=$reason;
            return $this->race
                ? ['cancelled'=>false,'status'=>'SENDING','idempotency_reused'=>false]
                : ['cancelled'=>true,'status'=>'CANCELLED','idempotency_reused'=>($this->cancels>1)];
        }
    }
}
namespace Prisma\Sif\Repository {
    use Prisma\Sif\Exception\SifException;
    final class SifAuditEventRepository {
        public bool $fail=false;
        public array $events=[];
        public function append(\PDO $db,array $event):string{
            if($this->fail)throw SifException::unavailable('audit failure');
            $this->events[]=$event;
            return 'ffffffff-ffff-4fff-8fff-ffffffffffff';
        }
    }
}
namespace {
    require dirname(__DIR__) . '/src/autoload.php';
    require dirname(__DIR__) . '/src/Service/Uc049InvoiceMailScope.php';
    require dirname(__DIR__) . '/src/Service/Uc049QaCancellationService.php';
    use Prisma\Sif\Service\Uc049QaCancellationService;
    use Prisma\Sif\Service\Uc049QaDeliveryStatusService;
    use Prisma\Sif\Service\NotificationOutboxDeliveryService;
    use Prisma\Sif\Repository\SifAuditEventRepository;
    use Prisma\Sif\Exception\SifException;
    final class Uc049CancelFakePdo extends PDO {
        public bool $tx=false;
        public int $mode=PDO::ERRMODE_EXCEPTION;
        public function __construct(){}
        public function inTransaction():bool{return $this->tx;}
        public function getAttribute(int $attribute):mixed{
            return $attribute===PDO::ATTR_ERRMODE?$this->mode:null;
        }
    }
    $db=new Uc049CancelFakePdo();
    $read=new Uc049QaDeliveryStatusService();
    $delivery=new NotificationOutboxDeliveryService();
    $audit=new SifAuditEventRepository();
    $service=new Uc049QaCancellationService($read,$delivery,$audit);
    $actor=['actor_id'=>'secretaria-qa','roles'=>['FACTURACIO'],
        'request_id'=>'11111111-2222-4333-8444-555555555555',
        'source_channel'=>'INTERNAL_API',
        'invoice_scope_source'=>'INTERNAL_ROLE','invoice_scope_role'=>'FACTURACIO',
        'invoice_scope'=>['all'=>true,'projection'=>'FULL'],
        'invoice_issue_scope_source'=>'INTERNAL_ROLE','invoice_issue_role'=>'FACTURACIO',
        'invoice_issue_scope'=>['issue'=>true]];
    $command='12345678-1234-4234-8234-123456789012';
    putenv('SIF_ENV=development');
    $pass=0;$fail=0;
    $check=static function(bool $ok,string $msg)use(&$pass,&$fail){
        if($ok){++$pass;echo "PASS $msg\n";}
        else{++$fail;fwrite(STDERR,"FAIL $msg\n");}
    };
    $reject=static function(int $status,callable $run,string $msg)use($check){
        try{$run();$check(false,$msg);}
        catch(SifException $e){$check($e->getCode()===$status,$msg);}
        catch(\Throwable $e){$check(false,$msg.' unexpected '.get_class($e));}
    };
    $call=static fn()=> $service->cancel($db,$actor,$command);
    try {
        $one=$call();
        $check(($one['status']??null)==='CANCELLED'&&($one['idempotency_reused']??null)===false,
            'pending QA is cancelled');
        $check($delivery->cancels===1&&count($audit->events)===1,'one cancellation and audit');
        $check(($one['real_recipient_authorized']??null)===false,'never authorizes customer');
        $auditor=$actor;$auditor['roles']=['AUDITOR'];$auditor['invoice_scope_role']='AUDITOR';
        unset($auditor['invoice_issue_scope_source'],$auditor['invoice_issue_role'],$auditor['invoice_issue_scope']);
        foreach(['DEV_QA_REDIRECT_ONLY','CONFIRMED_FISCAL_CONTACT'] as $scope){
            $restrictedRead=new Uc049QaDeliveryStatusService();$restrictedRead->scope=$scope;
            $restrictedDelivery=new NotificationOutboxDeliveryService();$restrictedAudit=new SifAuditEventRepository();
            $restricted=new Uc049QaCancellationService($restrictedRead,$restrictedDelivery,$restrictedAudit,$scope);
            $reject(403,static fn()=>$restricted->cancel($db,$auditor,$command),
                $scope.' FULL auditor without write authorization cannot cancel');
            $check($restrictedRead->reads===0 && $restrictedDelivery->cancels===0 && $restrictedAudit->events===[],
                $scope.' read-only actor denial precedes status lookup and cancellation mutation');
        }
        $read->status='CANCELLED';
        $two=$call();
        $check(($two['idempotency_reused']??null)===true,'cancellation replay idempotent');
        $check(count($audit->events)===2,'replay audited without new SMTP');
        foreach (['SENT','AMBIGUOUS_REVIEW','FAILED_REVIEW','UNEXPECTED'] as $state) {
            $read->status=$state;
            $before=$delivery->cancels;
            $reject(409,$call,'terminal/ineligible '.$state.' denied');
            $check($delivery->cancels===$before,'denial before cancellation '.$state);
        }
        $read->status='PENDING';
        $delivery->race=true;
        $reject(409,$call,'post-read SMTP race denied');
        $delivery->race=false;
        $audit->fail=true;
        $reject(503,$call,'audit failure after durable cancellation is not success');
        $audit->fail=false;
        $read->denied=true;
        $before=$delivery->cancels;
        $reject(403,$call,'other actor denied');
        $check($delivery->cancels===$before,'unauthorized actor cannot cancel');
        $read->denied=false;
        $db->tx=true;
        $reject(409,$call,'outer transaction denied');
        $db->tx=false;
        $db->mode=PDO::ERRMODE_SILENT;
        $reject(409,$call,'silent PDO denied');
        $db->mode=PDO::ERRMODE_EXCEPTION;
        putenv('SIF_ENV=production');
        $reject(503,$call,'non-DEV denied');
        $fiscalRead=new Uc049QaDeliveryStatusService();
        $fiscalRead->scope='CONFIRMED_FISCAL_CONTACT';
        $fiscalDelivery=new NotificationOutboxDeliveryService();
        $fiscalAudit=new SifAuditEventRepository();
        $fiscalService=new Uc049QaCancellationService($fiscalRead,$fiscalDelivery,$fiscalAudit,
            'CONFIRMED_FISCAL_CONTACT');
        $fiscalCall=static fn()=> $fiscalService->cancel($db,$actor,$command);
        putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
        putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
        $fiscalResult=$fiscalCall();
        $check(($fiscalResult['status']??null)==='CANCELLED'
            &&($fiscalResult['recipient_scope']??null)==='CONFIRMED_FISCAL_CONTACT'
            &&($fiscalResult['real_recipient_authorized']??null)===true,
            'fiscal cancellation available with SMTP disabled');
        $event=$fiscalAudit->events[0];
        $check($event['correlation_id']==='UC049|FISCAL_CONTACT|'.$command
            &&$event['action']==='UC049_FISCAL_CONTACT_CANCEL'
            &&$event['source_environment']==='PRODUCTION'
            &&$fiscalDelivery->reasons===['UC049_FISCAL_OPERATOR_CANCEL'],
            'fiscal audit and canonical cancellation retain distinct scope');
        $dualActor=array_replace($actor,['roles'=>['AUDITOR','FACTURACIO'],'invoice_scope_role'=>'AUDITOR']);
        $fiscalService->cancel($db,$dualActor,$command);
        $check(end($fiscalAudit->events)['actor_role']==='FACTURACIO',
            'mixed-role cancellation audit records the effective write role instead of AUDITOR');
        $fiscalRead->scope='DEV_QA_REDIRECT_ONLY';
        $before=$fiscalDelivery->cancels;
        $reject(409,$fiscalCall,'fiscal cancellation refuses QA reader');
        $check($fiscalDelivery->cancels===$before,'scope mismatch cannot cancel any outbox row');
        $fiscalRead->scope='CONFIRMED_FISCAL_CONTACT';
        foreach(['SENT','AMBIGUOUS_REVIEW','FAILED_REVIEW'] as $state){
            $fiscalRead->status=$state;
            $reject(409,$fiscalCall,'fiscal '.$state.' cannot be cancelled');
        }
        $fiscalRead->status='PENDING';$fiscalDelivery->race=true;
        $reject(409,$fiscalCall,'fiscal post-read SMTP race denied');
        $fiscalDelivery->race=false;$fiscalAudit->fail=true;
        $reject(503,$fiscalCall,'fiscal audit failure does not fabricate success');
        $fiscalAudit->fail=false;
        putenv('SIF_ENV=unknown');
        $reject(503,$fiscalCall,'unknown environment cannot cancel fiscal notification');
    } finally {
        putenv('SIF_ENV');
        putenv('SIF_NOTIFICATION_SMTP_ENABLED');
        putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION');
    }
    echo "UC049 QA cancel: $pass PASS / $fail FAIL (fake PDO, no SMTP)\n";
    exit($fail===0?0:1);
}
