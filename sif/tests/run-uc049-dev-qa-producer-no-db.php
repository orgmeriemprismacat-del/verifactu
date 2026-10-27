<?php

declare(strict_types=1);

/**
 * UC049 scoped producer fixture using the real service and environment policy,
 * with PDO/preview/recipient/outbox/audit doubles. No MySQL/SMTP/HTTP/HMAC.
 */
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    final class Uc049ProducerTrace {
        public static array $events = [];
    }
    final class Uc049FiscalMailRecipientResolver {
        public static array $calls = [];
        public static ?int $failure = null;
        public static string $email = 'student@example.test';
        public static string $evidence = 'UC069_OPERATOR_SNAPSHOT_CONFIRMED';
        public function resolve(\PDO $db, array $actor, string $uuid, ?string $expectedHash = null): array {
            Uc049ProducerTrace::$events[] = 'resolve';
            self::$calls[] = ['actor' => $actor, 'uuid' => $uuid, 'hash' => $expectedHash, 'transaction' => $db->inTransaction()];
            if (self::$failure !== null) throw new SifException('synthetic recipient rejection', self::$failure);
            if ($db->inTransaction() || $expectedHash !== hash('sha256', self::$email)) {
                throw SifException::conflict('recipient changed or resolver inside transaction');
            }
            return ['invoice_uuid' => $uuid, 'recipient_email' => self::$email,
                'recipient_hash' => hash('sha256', self::$email),
                'policy_code' => 'UC049_CONFIRMED_FISCAL_CONTACT_V1',
                'fiscal_contact_evidence' => self::$evidence];
        }
    }
    final class Uc049InvoiceEmailPreflight {
        public static function assertInternalFullReader(array $a): void {
            if (($a['invoice_scope_source'] ?? null) !== 'INTERNAL_ROLE'
                || ($a['invoice_scope']['all'] ?? null) !== true
                || ($a['invoice_scope']['projection'] ?? null) !== 'FULL'
                || !in_array($a['invoice_scope_role'] ?? null, $a['roles'] ?? [], true)) {
                throw SifException::forbidden('invalid scoped actor');
            }
        }
    }
    final class Uc049PreviewSummaryPolicy {
        public static function assertSafe(array $r): void {
            if (($r['send_allowed'] ?? null) !== false
                || ($r['recipient_authorization'] ?? null) !== 'NOT_PROVEN'
                || ($r['status'] ?? null) !== 'REVIEW_REQUIRED') {
                throw SifException::conflict('unsafe preview');
            }
        }
    }
    final class Uc049PreviewAuditService {
        public int $calls = 0;
        public bool $fail = false;
        public array $changes = [];
        public function inspect(array $a, int $id): array {
            Uc049ProducerTrace::$events[] = 'preview';
            ++$this->calls;
            if ($this->fail) throw SifException::unavailable('synthetic audit failure');
            return array_replace([
                'status' => 'REVIEW_REQUIRED', 'send_allowed' => false,
                'recipient_authorization' => 'NOT_PROVEN',
                'invoice_uuid' => $id === 7
                    ? '11111111-2222-4333-8444-555555555555'
                    : 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'document_sha256' => str_repeat('a', 64),
                'recipient_hash' => hash('sha256','student@example.test'),
                'relation_scope' => 'SINGLE_ENROLLMENT_UNVERIFIED',
                'fiscal_contact_evidence' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            ], $this->changes);
        }
    }
}
namespace Prisma\Sif\Repository {
    use Prisma\Sif\Exception\SifException;
    final class NotificationOutboxRepository {
        public function enqueue(\PDO $db, array $message): array {
            \Prisma\Sif\Service\Uc049ProducerTrace::$events[] = 'enqueue';
            $k = $message['idempotency_key'];
            $row = $db->pending[$k] ?? $db->rows[$k] ?? null;
            if ($row !== null && $row['message'] !== $message)
                throw SifException::conflict('idempotency mismatch');
            if ($row === null) {
                $db->pending[$k] = ['message' => $message,
                    'uuid' => '99999999-8888-4777-8666-555555555555'];
                return ['status'=>'PENDING', 'uuid_notification'=>$db->pending[$k]['uuid'],
                    'idempotency_reused'=>false];
            }
            return ['status'=>'PENDING','uuid_notification'=>$row['uuid'],
                'idempotency_reused'=>true];
        }
    }
    final class SifAuditEventRepository {
        public bool $fail = false;
        public array $events = [];
        public function append(\PDO $db, array $event): string {
            \Prisma\Sif\Service\Uc049ProducerTrace::$events[] = 'audit';
            if ($this->fail) throw SifException::unavailable('audit failure');
            $this->events[] = $event;
            return '11111111-2222-4333-8444-555555555555';
        }
    }
}
namespace {
    if (PHP_SAPI !== 'cli') exit(2);
    require dirname(__DIR__) . '/src/autoload.php';
    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\Uc049DevQaSendService;
    use Prisma\Sif\Service\Uc049PreviewAuditService;
    use Prisma\Sif\Service\Uc049FiscalMailRecipientResolver as Recipient;
    use Prisma\Sif\Service\Uc049InvoiceMailScope as Scope;
    use Prisma\Sif\Service\Uc049ProducerTrace as Trace;
    use Prisma\Sif\Repository\NotificationOutboxRepository;
    use Prisma\Sif\Repository\SifAuditEventRepository;

    final class Uc049QaFakePdo extends PDO {
        public bool $tx=false, $startFail=false, $startUncertain=false, $commitFail=false;
        public int $errmode=PDO::ERRMODE_EXCEPTION, $commits=0, $begins=0, $rollbacks=0;
        public array $rows=[], $pending=[];
        public function __construct() {}
        public function inTransaction(): bool {return $this->tx;}
        public function getAttribute(int $attribute): mixed {
            return $attribute===PDO::ATTR_ERRMODE?$this->errmode:null;
        }
        public function beginTransaction(): bool {
            Trace::$events[]='begin';
            if ($this->startFail) return false;
            if ($this->startUncertain) {$this->tx=true;return false;}
            $this->tx=true;++$this->begins;return true;
        }
        public function commit(): bool {
            Trace::$events[]='commit';
            if ($this->commitFail) return false;
            $this->rows=array_merge($this->rows,$this->pending);
            $this->pending=[];$this->tx=false;++$this->commits;return true;
        }
        public function rollBack(): bool {
            Trace::$events[]='rollback';
            $this->pending=[];$this->tx=false;++$this->rollbacks;return true;
        }
    }
    $passed=0;$failed=0;
    $check=static function(bool $ok,string $label)use(&$passed,&$failed):void {
        if($ok){++$passed;echo "PASS $label\n";}
        else{++$failed;fwrite(STDERR,"FAIL $label\n");}
    };
    $reject=static function(int $code,callable $run,string $label)use($check):void {
        try{$run();$check(false,$label);}
        catch(SifException $e){$check($e->getCode()===$code,$label);}
        catch(Throwable $e){$check(false,$label.' unexpected '.$e::class);}
    };
    set_error_handler(static fn(int $s,string $m): never => throw new ErrorException($m,0,$s));
    $savedEnv=[];
    foreach(['SIF_ENV','SIF_NOTIFICATION_SMTP_ENABLED','SIF_DEV_SMTP_TEST_RECIPIENT','SIF_NOTIFICATION_ALLOW_PRODUCTION'] as $name) {
        $savedEnv[$name]=getenv($name);
    }
    try {
        putenv('SIF_ENV=development');
        putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
        $actor=[
            'actor_id'=>'secretaria-qa', 'roles'=>['FACTURACIO'],
            'invoice_scope_source'=>'INTERNAL_ROLE','invoice_scope_role'=>'FACTURACIO',
            'invoice_scope'=>['all'=>true,'projection'=>'FULL'],
            'invoice_issue_scope_source'=>'INTERNAL_ROLE','invoice_issue_role'=>'FACTURACIO',
            'invoice_issue_scope'=>['issue'=>true],
            'source_channel'=>'INTERNAL_API',
            'request_id'=>'22222222-3333-4333-8444-555555555555',
        ];
        $command=['document_id'=>7,'command_id'=>'12345678-1234-4234-8234-123456789012'];
        $db=new Uc049QaFakePdo();$preview=new Uc049PreviewAuditService();
        $outbox=new NotificationOutboxRepository();$audit=new SifAuditEventRepository();
        $service=new Uc049DevQaSendService($preview,$outbox,$audit);
        $a=$service->queue($db,$actor,$command);
        $check($a['ok']===true && $a['status']==='PENDING','QA command enqueued');
        $check($a['idempotency_reused']===false,'first command not reused');
        $check(count($db->rows)===1 && !$db->tx && $db->commits===1,'outbox transaction committed');
        $check($preview->calls===1 && count($audit->events)===1,'preview and operational audit');
        $message=array_values($db->rows)[0]['message'];
        $check($message['template_code']==='UC049_DEV_INVOICE_QA','dedicated QA template');
        $check($message['uuid_payment']===null,'no payment mutation');
        $check(!isset($message['to']) && !isset($message['payload']['email']),'no raw email persisted');
        $check($message['idempotency_key']==='UC049|DEV_QA|'.$command['command_id'],'stable key');
        $check($a['recipient_authorization']==='NOT_PROVEN_FOR_REAL_RECIPIENT','not approved for customer');
        $check(Recipient::$calls===[],'default QA never invokes the fiscal authorization resolver');
        $b=$service->queue($db,$actor,$command);
        $check($b['idempotency_reused']===true,'idempotent replay');
        $check(count($db->rows)===1,'no second outbox message');
        $reject(409,static fn()=>$service->queue($db,$actor,
            array_replace($command,['document_id'=>8])),'same key changed document denied');
        $check(count($db->rows)===1 && $db->rollbacks===1,'idempotency conflict rolled back');
        $new=array_replace($command,['command_id'=>'ffffffff-ffff-4fff-8fff-ffffffffffff']);
        $audit->fail=true;
        $reject(503,static fn()=>$service->queue($db,$actor,$new),'audit failure');
        $check(count($db->rows)===1 && $db->pending===[],'audit failure atomically rolls back');
        $audit->fail=false;$preview->fail=true;$begin=$db->begins;
        $reject(503,static fn()=>$service->queue($db,$actor,$new),'preview failure');
        $check($db->begins===$begin,'preview failure before enqueue transaction');
        $preview->fail=false;
        putenv('SIF_ENV=production');
        $reject(503,static fn()=>$service->queue($db,$actor,$new),'non DEV rejected');
        putenv('SIF_ENV=development');putenv('SIF_DEV_SMTP_TEST_RECIPIENT=');
        $reject(503,static fn()=>$service->queue($db,$actor,$new),'missing QA sink rejected');
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
        $reject(403,static fn()=>$service->queue($db,
            array_replace($actor,['source_channel'=>'BROWSER']),$new),'unsigned browser identity denied');
        $reject(403,static fn()=>$service->queue($db,
            array_replace($actor,['invoice_scope'=>['all'=>true,'projection'=>'MINIMAL']]),$new),'non-full role denied');
        $auditor=$actor;
        $auditor['roles']=['AUDITOR'];$auditor['invoice_scope_role']='AUDITOR';
        unset($auditor['invoice_issue_scope_source'],$auditor['invoice_issue_role'],$auditor['invoice_issue_scope']);
        foreach([Scope::QA,Scope::FISCAL] as $scope) {
            $restrictedDb=new Uc049QaFakePdo();$restrictedPreview=new Uc049PreviewAuditService();
            $restrictedAudit=new SifAuditEventRepository();
            $restricted=new Uc049DevQaSendService($restrictedPreview,$outbox,$restrictedAudit,$scope);
            $beforeResolver=count(Recipient::$calls);
            $reject(403,static fn()=>$restricted->queue($restrictedDb,$auditor,$new),
                $scope.' FULL auditor without invoice-write authorization cannot enqueue');
            $check($restrictedPreview->calls===0 && count(Recipient::$calls)===$beforeResolver
                && $restrictedDb->begins===0 && $restrictedDb->rows===[] && $restrictedAudit->events===[],
                $scope.' read-only actor denial precedes custody, recipient resolution and every mutation');
        }
        $db->errmode=PDO::ERRMODE_SILENT;
        $reject(409,static fn()=>$service->queue($db,$actor,$new),'PDO silent errors rejected');
        $db->errmode=PDO::ERRMODE_EXCEPTION;$db->tx=true;
        $reject(409,static fn()=>$service->queue($db,$actor,$new),'outer transaction rejected');
        $db->tx=false;$db->startFail=true;
        $reject(503,static fn()=>$service->queue($db,$actor,$new),'unconfirmed begin rejected');
        $db->startFail=false;$db->startUncertain=true;
        $before=$db->rollbacks;
        $reject(503,static fn()=>$service->queue($db,$actor,$new),'ambiguous BEGIN denied');
        $check(!$db->tx && $db->pending===[] && $db->rollbacks===$before+1,
            'ambiguous BEGIN connection rolled back before returning');
        $db->startUncertain=false;$db->commitFail=true;
        $reject(503,static fn()=>$service->queue($db,$actor,$new),'unconfirmed commit rejected');
        $check(!$db->tx && $db->pending===[],'commit failure rolls back pending writes');

        // The real producer uses the same transaction boundary for the
        // explicit fiscal scope, after a distinct recipient-policy decision.
        $db=new Uc049QaFakePdo();$preview=new Uc049PreviewAuditService();
        $audit=new SifAuditEventRepository();$outbox=new NotificationOutboxRepository();
        $fiscal=new Uc049DevQaSendService($preview,$outbox,$audit,Scope::FISCAL);
        Trace::$events=[];Recipient::$calls=[];
        $result=$fiscal->queue($db,$actor,$command);
        $check(Trace::$events===['preview','resolve','begin','enqueue','audit','commit'],
            'fiscal confirmation resolves before any outbox transaction or mutation');
        $check(Recipient::$calls===[['actor'=>$actor,'uuid'=>'11111111-2222-4333-8444-555555555555',
            'hash'=>hash('sha256','student@example.test'),'transaction'=>false]],
            'producer passes original signed actor, exact invoice and preview recipient hash');
        $check($result['delivery_scope']===Scope::FISCAL
            && $result['recipient_authorization']==='CONFIRMED_FISCAL_CONTACT',
            'fiscal response reports the typed confirmed-contact policy');
        $fiscalKey='UC049|FISCAL_CONTACT|'.$command['command_id'];
        $message=$db->rows[$fiscalKey]['message'];
        $check($message['template_code']==='UC049_FISCAL_INVOICE' && $message['template_version']==='v1'
            && $message['recipient_type']==='FISCAL_CONTACT','fiscal envelope uses its own versioned template and recipient type');
        $check($message['idempotency_key']===$fiscalKey && $message['correlation_id']===$fiscalKey
            && $message['payload']['purpose']===Scope::FISCAL,'fiscal key, correlation and purpose are scope-bound');
        $check($message['recipient_hash']===hash('sha256','student@example.test')
            && $message['payload']['actor_sha256']===hash('sha256',$actor['actor_id'])
            && $message['payload']['document_sha256']===str_repeat('a',64)
            && $message['payload']['fiscal_contact_evidence']==='UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            'fiscal payload freezes recipient, actor, document hash and confirmation evidence');
        $serialized=json_encode([$message,$result,$audit->events],JSON_THROW_ON_ERROR);
        $check(!str_contains($serialized,'student@example.test') && !str_contains($serialized,'qa@example.test'),
            'raw resolver email and DEV mailbox never enter outbox, audit or command response');
        $check($audit->events[0]['action']==='UC049_FISCAL_INVOICE_ENQUEUE'
            && $audit->events[0]['reason_code']===Scope::FISCAL
            && $audit->events[0]['after_snapshot']['recipient_policy']==='UC049_CONFIRMED_FISCAL_CONTACT_V1',
            'fiscal audit records the specific action, scope and recipient policy');
        $dualActor=array_replace($actor,['roles'=>['AUDITOR','FACTURACIO'],'invoice_scope_role'=>'AUDITOR']);
        $fiscal->queue($db,$dualActor,$command);
        $check(end($audit->events)['actor_role']==='FACTURACIO',
            'mixed-role enqueue audit attributes the action to invoice-write role, not AUDITOR read role');
        $again=$fiscal->queue($db,$actor,$command);
        $check($again['idempotency_reused']===true && count($db->rows)===1,'fiscal replay reuses exactly one durable command');
        $qa=new Uc049DevQaSendService($preview,$outbox,$audit);
        $qa->queue($db,$actor,$command);
        $check(count($db->rows)===2 && isset($db->rows['UC049|DEV_QA|'.$command['command_id']]),
            'same command UUID in QA and fiscal has separate idempotency domains');
        $reject(409,static fn()=>$fiscal->queue($db,$actor,array_replace($command,['document_id'=>8])),
            'fiscal key cannot be reused for a different invoice/document');

        foreach([409,503] as $failure) {
            $blockedDb=new Uc049QaFakePdo();$blockedPreview=new Uc049PreviewAuditService();
            $blockedAudit=new SifAuditEventRepository();
            $blocked=new Uc049DevQaSendService($blockedPreview,$outbox,$blockedAudit,Scope::FISCAL);
            Recipient::$failure=$failure;Trace::$events=[];
            $reject($failure,static fn()=>$blocked->queue($blockedDb,$actor,$command),
                'fiscal recipient failure '.$failure.' blocks producer');
            $check(Trace::$events===['preview','resolve'] && $blockedDb->begins===0
                && $blockedDb->rows===[] && $blockedAudit->events===[],
                'failed fiscal resolution '.$failure.' leaves no outbox or enqueue audit');
        }
        Recipient::$failure=null;
        $blockedDb=new Uc049QaFakePdo();Trace::$events=[];
        Recipient::$email='changed@example.test';
        $reject(409,static fn()=>$fiscal->queue($blockedDb,$actor,$command),'recipient drift between preview and resolver blocks queue');
        $check($blockedDb->begins===0 && $blockedDb->rows===[],'recipient drift does not begin an enqueue transaction');
        Recipient::$email='student@example.test';
        $preview->changes=['fiscal_contact_evidence'=>'NO_OPERATOR_CONFIRMATION_RECORD'];
        $reject(409,static fn()=>$fiscal->queue($blockedDb,$actor,$command),'confirmation evidence drift blocks fiscal queue');
        $check($blockedDb->begins===0 && $blockedDb->rows===[],'evidence mismatch does not create an outbox row');
        $preview->changes=[];
        $audit->fail=true;
        $reject(503,static fn()=>$fiscal->queue($blockedDb,$actor,$command),'fiscal enqueue audit failure rolls back');
        $check($blockedDb->rows===[] && $blockedDb->pending===[] && !$blockedDb->tx,
            'fiscal audit failure leaves no committed or pending command');
        $audit->fail=false;

        foreach(['preproduction','production'] as $environment) {
            putenv('SIF_ENV='.$environment);putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
            $targetDb=new Uc049QaFakePdo();$before=$preview->calls;
            $reject(503,static fn()=>$fiscal->queue($targetDb,$actor,$command),
                $environment.' fiscal producer requires existing production-allow flag');
            $check($preview->calls===$before && $targetDb->begins===0,
                $environment.' disabled transport stops before custody preview');
            putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');
            putenv('SIF_DEV_SMTP_TEST_RECIPIENT');
            $sent=$fiscal->queue($targetDb,$actor,$command);
            $check($sent['delivery_scope']===Scope::FISCAL && count($targetDb->rows)===1,
                $environment.' enabled fiscal producer queues without requiring a DEV mailbox');
            $check(end($audit->events)['source_environment']===strtoupper($environment),
                $environment.' audit records the actual environment');
            $reject(503,static fn()=>$qa->queue(new Uc049QaFakePdo(),$actor,$command),
                $environment.' still rejects QA even when production flag is enabled');
        }
        putenv('SIF_ENV=test');
        $reject(503,static fn()=>$fiscal->queue(new Uc049QaFakePdo(),$actor,$command),
            'test environment never queues a real fiscal SMTP command');
        putenv('SIF_ENV=development');putenv('SIF_DEV_SMTP_TEST_RECIPIENT=');
        $reject(503,static fn()=>$fiscal->queue(new Uc049QaFakePdo(),$actor,$command),
            'fiscal DEV also requires the private redirect mailbox');
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
        $reject(503,static fn()=>$fiscal->queue(new Uc049QaFakePdo(),$actor,$command),
            'fiscal producer cannot enable SMTP itself');
    } finally {
        restore_error_handler();
        foreach($savedEnv as $name=>$value) putenv($value===false?$name:$name.'='.$value);
    }
    echo "UC049 scoped producer: $passed PASS / $failed FAIL\n";
    exit($failed?1:0);
}
