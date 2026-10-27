<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db, int $id):void { if($id!==17) throw new \DomainException('Wrong enrollment'); }
    }
}
namespace Prisma\Sif\Service {
    final class LateDiscountPayerContext {
        public static function token(string $c,int $max):void {if(strlen($c)<8||strlen($c)>$max) throw new \DomainException('case');}
        public function locate(\PDO $db,string $case):array {return ['case_id'=>$case,'id_insc'=>17,'payer_party_key'=>'payer-key-123456'];}
        public function locked(\PDO $db,string $case):array {return $this->locate($db,$case);}
    }
    final class DiscountEvidencePrivateStorage {
        public function verifyPrivate(string $ref,string $hash,int $size):void {
            if($ref!=='private/verified'||$hash!==str_repeat('d',64)||$size!==100)throw new \DomainException('Evidence');
        }
    }
    final class LateDiscountPayerIdentity {
        public static function forAdministration(\PDO $db,string $binding):self {
            if($db->inTransaction() || $binding!=='binding1') {
                throw new \LogicException('UC102 must resolve before worker transaction.');
            }
            return new self();
        }
        public function bindingId():string{return 'binding1';}
        public function lockCurrent(\PDO $db):array {
            if(!$db->inTransaction() || !$db instanceof \TestDb) {
                throw new \LogicException('UC090 verified identity must be locked in transaction.');
            }
            $db->identityWasLocked=true;
            return ['subject_type'=>'ENTITY_REPRESENTATIVE'];
        }
        public function assertControlsPayerKey(string $key):void {if($key!=='payer-key-123456')throw new \DomainException('payer');}
        public function fingerprint():string{return str_repeat('e',64);}
    }
    final class LateDiscountPayerAuthority {
        public static function email(string $email):string {
            $lower=strtolower(trim($email));
            if(!filter_var($lower,FILTER_VALIDATE_EMAIL))throw new \DomainException('email');
            return $lower;
        }
        public static function assertBinding(array $m,array $context):void {
            if($m['CASE_ID']!==$context['case_id']||$m['PAYER_PARTY_KEY']!==$context['payer_party_key'])throw new \DomainException('mandate');
        }
    }
    interface NotificationMailTransportInterface {
        public function send(array $message,string $key):string;
    }
    final class LateDiscountNotificationDeliveryJournal {
        public static bool $already=false;
        public static bool $ackFail=false;
        public function __construct(private \Closure $auth,private \Closure $ack){}
        public function claim(\PDO $db,string $case,string $event,string $token):array {
            if(self::$already)return ['should_send'=>false,'status'=>'SENDING','reason'=>'MANUAL_RECONCILIATION_REQUIRED'];
            $key=hash('sha256','UC090|NOTIFY|'.$case.'|'.$event);
            $proof=($this->auth)($db,['case_id'=>$case,'event_type'=>$event,'event_key'=>$key,
                'source_fingerprint'=>str_repeat('a',64),'payer_party_key'=>'payer-key-123456']);
            if(($proof['principal_type']??null)!=='VERIFIED_REPRESENTATIVE'
                ||($proof['recipient_hash']??null)!==hash('sha256','sample@example.test')
                ||($proof['verified']??null)!==true)throw new \DomainException('bad claim proof');
            return ['should_send'=>true,'status'=>'SENDING','recipient_hash'=>$proof['recipient_hash'],
                'provider_idempotency_key'=>$key];
        }
        public function acknowledge(\PDO $db,string $case,string $event,string $token):array {
            if(self::$ackFail)throw new \RuntimeException('ack failed');
            $key=hash('sha256','UC090|NOTIFY|'.$case.'|'.$event);
            $proof=($this->ack)($db,['case_id'=>$case,'event_type'=>$event,'event_key'=>$key,
                'source_fingerprint'=>str_repeat('a',64),'lease_token'=>$token,
                'recipient_hash'=>hash('sha256','sample@example.test'),
                'authorization_hash'=>str_repeat('b',64)]);
            if(($proof['provider_accepted']??null)!==true||($proof['provider_idempotency_key']??null)!==$key)
                throw new \DomainException('Bad transport ACK');
            return ['status'=>'SENT'];
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountNotificationMessage.php';
    require_once __DIR__.'/../../src/Service/LateDiscountNotificationWorker.php';
}
namespace {
    use Prisma\Sif\Service\LateDiscountNotificationWorker;
    use Prisma\Sif\Service\LateDiscountNotificationMessage;
    use Prisma\Sif\Service\LateDiscountNotificationDeliveryJournal as Journal;
    use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
    use Prisma\Sif\Service\NotificationMailTransportInterface;
    final class TestDb extends \PDO {
        public bool $active=false;
        public int $commits=0;
        public int $rollbacks=0;
        public bool $commitUnknown=false;
        public bool $badRecipient=false;
        public bool $foreignMandate=false;
        public bool $identityWasLocked=false;
        public function __construct(){}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool { if($this->active)throw new \LogicException('double begin');$this->active=true;$this->identityWasLocked=false;return true; }
        public function commit():bool { if($this->commitUnknown)return false;$this->active=false;++$this->commits;return true; }
        public function rollBack():bool { $this->active=false;++$this->rollbacks;return true; }
        public function prepare(string $sql,array $options=[]):\PDOStatement|false {return new TestStmt($this,$sql);}
    }
    final class TestStmt extends \PDOStatement {
        public function __construct(private TestDb $db,private string $sql){}
        public function execute(?array $values=null):bool{return true;}
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array {
            if(str_contains($this->sql,'uc090_payer_mandate')) {
                if(str_contains($this->sql,'FOR UPDATE') && !$this->db->identityWasLocked) {
                    throw new \LogicException('Mandate was locked before authenticated fiscal identity.');
                }
                return [[
                'CASE_ID'=>'UC090-NOTIFY-CASE','PAYER_PARTY_KEY'=>'payer-key-123456',
                'IDENTITY_BINDING_ID'=>($this->db->foreignMandate
                    && str_contains($this->sql,'FOR UPDATE'))?'foreign':'binding1',
                'IDENTITY_HASH'=>str_repeat('e',64),
                'EVIDENCE_REF'=>'private/verified','EVIDENCE_HASH'=>str_repeat('d',64),
                'EVIDENCE_SIZE'=>'100','RECIPIENT_EMAIL'=>$this->db->badRecipient?'bad':'sample@example.test',
                'SNAPSHOT_HASH'=>str_repeat('c',64),
            ]];
            }
            if(str_contains($this->sql,'fiscal_document_identity_binding'))return [[
                'IDENTITY_BINDING_ID'=>'binding1','PROVIDER'=>'MOODLE',
                'PROVIDER_ORIGIN'=>'https://campus.dev','PROVIDER_SUBJECT_ID'=>'5',
            ]];
            return [];
        }
    }
    final class TestMail implements NotificationMailTransportInterface {
        public int $calls=0;
        public array $commitCounts=[];
        public bool $fail=false;
        public function __construct(private TestDb $db){}
        public function send(array $message,string $key):string {
            ++$this->calls;
            $this->commitCounts[]=$this->db->commits;
            if($this->fail)throw new \RuntimeException('SMTP timeout');
            if($message['to']!=='sample@example.test'||count($message['attachments'])!==0)throw new \DomainException('email leak');
            return '<test-accepted@example.test>';
        }
    }
    putenv('SIF_ENV=development');putenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED=1');
    $count=0;
    $ok=static function(bool $v,string $label)use(&$count):void {
        if(!$v)throw new \RuntimeException('UC090 notification test: '.$label);++$count;
    };
    $deny=static function(callable $run,string $label)use($ok):void {
        try {$run();}catch(\Throwable $e){$ok(true,$label);return;}throw new \RuntimeException('Expected failure: '.$label);
    };
    foreach(['CHOICE_REQUESTED','CHOICE_RECORDED','SETTLEMENT_VERIFIED'] as $event){
        $msg=LateDiscountNotificationMessage::compose($event,'sample@example.test');
        $ok($msg['to']==='sample@example.test','actual reviewed recipient');
        $ok($msg['attachments']===[],'no PII attachments');
        $ok(str_contains($msg['html'],'<p>')&&str_contains($msg['subject'],'PrisMa'),'fixed template');
    }
    $deny(fn()=>LateDiscountNotificationMessage::compose('NOT_ALLOWED','sample@example.test'),'unknown event blocked');
    $deny(fn()=>LateDiscountNotificationMessage::compose('CHOICE_REQUESTED','bad'),'bad address blocked');
    $db=new TestDb();$mail=new TestMail($db);
    $worker=new LateDiscountNotificationWorker($db,new DiscountEvidencePrivateStorage(),$mail);
    $first=$worker->process('UC090-NOTIFY-CASE','CHOICE_REQUESTED',false);
    $ok($first['status']==='READY_DRY_RUN' && !$db->active,'dry-run does not claim');
    $ok($mail->calls===0 && $db->rollbacks===1,'dry-run no delivery');
    $second=$worker->process('UC090-NOTIFY-CASE','CHOICE_REQUESTED',true);
    $ok($second['status']==='SENT' && $second['sent']===true,'provider ACK persisted');
    $ok($mail->calls===1 && $mail->commitCounts[0]===1,'SMTP only after first durable commit');
    $ok($db->commits===2 && !$db->active,'separate ack transaction');
    Journal::$already=true;
    $third=$worker->process('UC090-NOTIFY-CASE','CHOICE_REQUESTED',true);
    $ok($third['sent']===false && $mail->calls===1,'in-flight no resend');
    Journal::$already=false;
    $mail->fail=true;
    $fourth=$worker->process('UC090-NOTIFY-CASE','CHOICE_RECORDED',true);
    $ok($fourth['status']==='SENDING_REVIEW_REQUIRED' && $fourth['sent']===null,'ambiguous SMTP never marked failed or resent');
    $mail->fail=false;
    Journal::$ackFail=true;
    $fifth=$worker->process('UC090-NOTIFY-CASE','SETTLEMENT_VERIFIED',true);
    $ok($fifth['status']==='SENDING_REVIEW_REQUIRED' && $fifth['sent']===null,'ambiguous DB ACK kept manual');
    Journal::$ackFail=false;
    $db->commitUnknown=true;
    $before=$mail->calls;
    $deny(fn()=>$worker->process('UC090-NOTIFY-CASE','CHOICE_REQUESTED',true),'unknown commit denies SMTP');
    $ok($mail->calls===$before,'unknown commit no SMTP');
    $db->commitUnknown=false;
    $db->badRecipient=true;
    $deny(fn()=>$worker->process('UC090-NOTIFY-CASE','CHOICE_REQUESTED',true),'bad mandate recipient denies mail');
    $ok($mail->calls===$before,'malformed source no SMTP');
    $db->badRecipient=false;
    $db->foreignMandate=true;
    $deny(fn()=>$worker->process('UC090-NOTIFY-CASE','CHOICE_REQUESTED',true),
        'mandate substituted after unlocked identity preflight');
    $ok($mail->calls===$before,'new payer may not inherit original SMTP claim');
    $db->foreignMandate=false;
    putenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED=0');
    $deny(fn()=>$worker->process('UC090-NOTIFY-CASE','CHOICE_REQUESTED',true),'worker OFF default');
    echo "$count PASS / 0 FAIL\n";
}
