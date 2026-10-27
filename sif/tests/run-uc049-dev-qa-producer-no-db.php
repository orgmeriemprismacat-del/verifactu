<?php

declare(strict_types=1);

/**
 * UC049 QA producer native fixture using exact source service + fake PDO and
 * read-only preview/outbox/audit doubles. No MySQL/SMTP/HTTP/HMAC.
 */
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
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
        public function inspect(array $a, int $id): array {
            ++$this->calls;
            if ($this->fail) throw SifException::unavailable('synthetic audit failure');
            return [
                'status' => 'REVIEW_REQUIRED', 'send_allowed' => false,
                'recipient_authorization' => 'NOT_PROVEN',
                'invoice_uuid' => $id === 7
                    ? '11111111-2222-4333-8444-555555555555'
                    : 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'document_sha256' => str_repeat('a', 64),
                'recipient_hash' => hash('sha256','student@example.test'),
                'relation_scope' => 'SINGLE_ENROLLMENT_UNVERIFIED',
                'fiscal_contact_evidence' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            ];
        }
    }
}
namespace Prisma\Sif\Repository {
    use Prisma\Sif\Exception\SifException;
    final class NotificationOutboxRepository {
        public function enqueue(\PDO $db, array $message): array {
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
            if ($this->startFail) return false;
            if ($this->startUncertain) {$this->tx=true;return false;}
            $this->tx=true;++$this->begins;return true;
        }
        public function commit(): bool {
            if ($this->commitFail) return false;
            $this->rows=array_merge($this->rows,$this->pending);
            $this->pending=[];$this->tx=false;++$this->commits;return true;
        }
        public function rollBack(): bool {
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
    try {
        putenv('SIF_ENV=development');
        putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
        $actor=[
            'actor_id'=>'secretaria-qa', 'roles'=>['FACTURACIO'],
            'invoice_scope_source'=>'INTERNAL_ROLE','invoice_scope_role'=>'FACTURACIO',
            'invoice_scope'=>['all'=>true,'projection'=>'FULL'],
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
    } finally {
        restore_error_handler();
        putenv('SIF_ENV');putenv('SIF_NOTIFICATION_SMTP_ENABLED');
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT');
    }
    echo "UC049 DEV producer: $passed PASS / $failed FAIL\n";
    exit($failed?1:0);
}
