<?php

declare(strict_types=1);

/** Hermetic cron bootstrap tests: synthetic PDO, no network or real mailbox. */
if (PHP_SAPI !== 'cli') exit(2);
$source = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/discount-cron-test-' . bin2hex(random_bytes(8));
$files = [
    'config/sif.php', 'config/load-runtime-secrets.php', 'config/SifDatabaseCredentialBoundary.php',
    'src/autoload.php',
    'src/Exception/SifException.php', 'src/Service/CourseLegacyNoticePolicy.php',
    'src/Service/PostPaymentCronResultRecorder.php',
    'src/Service/TransitionalCronEnvironment.php',
    'src/Service/DiscountEvidenceNoticeQueue.php',
    'src/Service/NotificationOutboxDeliveryService.php',
    'src/Service/NoviceSecretaryOutboxDeliveryGate.php',
    'src/Domain/UuidGenerator.php',
    'scripts/process-usoc-secretary-notifications.php',
    'scripts/process-discount-evidence-notices.php',
    'scripts/process-discount-evidence-notices-batch.php',
    'scripts/process-usoc-secretary-notifications-batch.php',
    'scripts/comvive-batch-discount-evidence-notices.php',
    'scripts/comvive-batch-usoc-secretary-notifications.php',
    'scripts/comvive-usoc-secretary-notifications.php',
    'scripts/comvive-discount-evidence-notices.php',
];
$pass = 0;
$assert = static function (bool $okay, string $name) use (&$pass): void {
    if (!$okay) throw new RuntimeException('FAIL ' . $name);
    ++$pass;
};
$remove = static function (string $directory) use (&$remove): void {
    if (!is_dir($directory)) return;
    foreach (scandir($directory) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $path = $directory . '/' . $name;
        if (is_dir($path) && !is_link($path)) $remove($path);
        else unlink($path);
    }
    rmdir($directory);
};
try {
    foreach ($files as $file) {
        $target = $sandbox . '/' . $file;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        if (!copy($source . '/' . $file, $target)) throw new RuntimeException('Fixture setup failed');
    }
    mkdir($sandbox . '/private/config', 0700, true);
    mkdir($sandbox . '/src/Database', 0700, true);
    file_put_contents($sandbox . '/src/Database/ConnectionFactory.php', <<<'PHP'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory {
    public static function make(array $config): \PDO { return new OfflineDatabase('sif_dev'); }
    public static function makeLegacy(array $config): \PDO { return new OfflineDatabase('web_dev'); }
}
final class OfflineDatabase extends \PDO {
    private bool $tx=false;private array $backup=[];public array $state=[];
    public function __construct(private string $name) {
        file_put_contents(dirname(__DIR__, 2) . '/db-accessed.txt', 'synthetic only');
        $this->state=json_decode((string)@file_get_contents(dirname(__DIR__,2).'/queue-state.json'),true)??['outbox'=>[],'attempts'=>[]];
    }
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->backup=$this->state;$this->tx=true;return true;}
    public function rollBack():bool{$this->state=$this->backup;$this->tx=false;return true;}
    public function commit():bool{file_put_contents(dirname(__DIR__,2).'/queue-state.json',json_encode($this->state));$this->tx=false;return true;}
    public function prepare(string $sql,array $options=[]):\PDOStatement|false{return new QueueStatement($this,preg_replace('/\s+/',' ',trim($sql)));}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false {
        if ($query === 'SELECT DATABASE()') return new OfflineStatement($this->name);
        if ((str_starts_with($query, 'SELECT UUID_NOTIFICATION FROM notification_outbox ')
            && str_contains($query, "STATUS = 'PENDING'")) || str_starts_with($query,
                "SELECT UUID_NOTIFICATION FROM notification_outbox WHERE STATUS='PENDING' ")) {
            // Support USOC cron's one-due-row selector without a real DB.
            if (str_contains($query, 'USOC_VALIDATION_')) {
                if (($this->state['fixture_query_failure'] ?? false) === true) {
                    return new OfflineStatement(false,'HY000');
                }
                foreach ($this->state['outbox'] as $row) {
                    if ($row['STATUS'] === 'PENDING'
                        && str_starts_with($row['TEMPLATE_CODE'], 'USOC_VALIDATION_')) {
                        return new OfflineStatement($row['UUID_NOTIFICATION']);
                    }
                }
            }
            return new OfflineStatement(false);
        }
        throw new \RuntimeException('Fixture rejects every nonqueue query and write');
    }
}
final class QueueStatement extends \PDOStatement {
    private array $rows=[];private int $affected=0;
    public function __construct(private OfflineDatabase $db,private string $sql){}
    public function execute(?array $parameters=null):bool{
        $p=$parameters??[];$s=$this->sql;$d=&$this->db->state;$this->rows=[];$this->affected=0;
        if(str_starts_with($s,'SELECT UUID_NOTIFICATION FROM notification_outbox WHERE STATUS=')){
            foreach($d['outbox'] as $r)if($r['STATUS']==='PENDING')$this->rows[]=['UUID_NOTIFICATION'=>$r['UUID_NOTIFICATION']];
        }elseif(str_contains($s,'FROM novice_secretary_decision_journal'))return true;
        elseif(str_contains($s,'FROM notification_outbox')){$r=$d['outbox'][$p[0]]??null;if($r!==null)$this->rows=[$r];}
        elseif(str_contains($s,'SELECT COALESCE(MAX(ATTEMPT_NO)')){$this->rows=[['next'=>1+count(array_filter($d['attempts'],fn($a)=>$a['UUID_NOTIFICATION']===$p[0]))]];}
        elseif(str_contains($s,'FROM notification_delivery_attempt')){
            $a=$d['attempts'][$p[0]]??null;if($a!==null&&$a['UUID_NOTIFICATION']===$p[1])$this->rows=[$a];
        }elseif(str_starts_with($s,'INSERT INTO notification_delivery_attempt')){
            $d['attempts'][$p[0]]=['UUID_DELIVERY_ATTEMPT'=>$p[0],'UUID_NOTIFICATION'=>$p[1],'ATTEMPT_NO'=>$p[2],'CHANNEL'=>$p[3],'STATUS'=>$p[4]];$this->affected=1;
        }elseif(str_starts_with($s,'UPDATE notification_delivery_attempt')){
            $d['attempts'][$p[3]]+=['PROVIDER_REF'=>$p[1],'ERROR_CODE'=>$p[2]];$d['attempts'][$p[3]]['STATUS']=$p[0];$this->affected=1;
        }elseif(str_starts_with($s,'UPDATE notification_outbox')){
            foreach(['SENDING','FAILED','SENT'] as $status)if(str_contains($s,"SET STATUS = '$status'"))$d['outbox'][$p[0]]['STATUS']=$status;
            $this->affected=1;
        }else throw new \RuntimeException('Unsupported worker SQL: '.$s);
        if($this->affected&&!$this->db->inTransaction())throw new \RuntimeException('Worker mutation without transaction');
        return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $orientation=\PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->rows[0]??false;}
    public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?array_values($this->rows[0])[$column]:false;}
    public function rowCount():int{return $this->affected;}
    public function errorCode():?string{return '00000';}
}
final class OfflineStatement extends \PDOStatement {
    public function __construct(private string|false $result,private string $sqlState='00000') {}
    public function fetchColumn(int $column = 0): mixed { return $this->result; }
    public function errorCode(): ?string { return $this->sqlState; }
}
PHP);
    // These boundaries are already tested independently with real source,
    // composer and transport classes. Here only their deterministic outcomes
    // are injected; worker, queue and claim/complete service stay real.
    foreach([
        'DiscountSecretaryLegacySmtpProfile'=><<<'PHP'
final class DiscountSecretaryLegacySmtpProfile { public function resolve(\PDO $web,string $env):array{return ['from_email'=>'secretary@example.test'];} }
PHP,
        'UsocSecretaryNoticeDeliverySource'=><<<'PHP'
final class UsocSecretaryNoticeDeliverySource {
 public function load(\PDO $sif,\PDO $web,string $uuid):array{
   $row=$sif->state['outbox'][$uuid];
   return ['payload'=>['id'=>$uuid],'notice'=>['RECIPIENT_HASH'=>$row['RECIPIENT_HASH']]];
 }
}
PHP,
        'UsocSecretaryNoticeMail'=><<<'PHP'
final class UsocSecretaryNoticeMail {
 public function compose(\PDO $web,array $validated,array $smtp):array{
   return ['to'=>'qa@example.test','subject'=>'synthetic USOC','text'=>'synthetic',
       'html'=>'synthetic','attachments'=>[]];
 }
}
PHP,
        'DiscountEvidenceNoticeDeliverySource'=><<<'PHP'
final class DiscountEvidenceNoticeDeliverySource {
 public function load(\PDO $sif,\PDO $web,string $uuid):array{
  $r=$sif->state['outbox'][$uuid];$fault=$r['fixture_fault']??'';
  if($fault==='stale')throw \Prisma\Sif\Exception\SifException::conflict('Synthetic stale source');
  if($fault==='unavailable')throw \Prisma\Sif\Exception\SifException::unavailable('Synthetic technical failure');
  if($fault==='changed-after-claim'&&$r['STATUS']==='SENDING')throw \Prisma\Sif\Exception\SifException::conflict('Synthetic source changed');
  return ['email'=>'qa@example.test','notification'=>$r,'plan'=>['id'=>$uuid],'review_result'=>['decision'=>'APPROVED']];
 }
}
PHP,
        'DiscountEvidenceNoticeMessageFactory'=><<<'PHP'
final class DiscountEvidenceNoticeMessageFactory {
 public function build(\PDO $sif,\PDO $web,array $verified,array $smtp):array{
   if(($verified['notification']['fixture_fault']??'')==='message-unavailable')
     throw \Prisma\Sif\Exception\SifException::unavailable('Bookmarkable documentary payment invitation unavailable.');
   return ['message'=>['to'=>$verified['email'],'subject'=>'synthetic','html'=>'synthetic','text'=>'synthetic','attachments'=>[]],'fingerprint'=>hash('sha256',$verified['plan']['id'])];
 }
}
PHP,
        'NotificationPhpMailerTransport'=><<<'PHP'
final class NotificationPhpMailerTransport {
 public function __construct(array $smtp){}
 public function send(array $message,string $key):string{
  file_put_contents(dirname(__DIR__,2).'/virtual-smtp.jsonl',json_encode(['key'=>$key,'to'=>$message['to']])."\n",FILE_APPEND);
  if(getenv('SIF_FIXTURE_SMTP_AMBIGUOUS')==='1')throw new \RuntimeException('Synthetic accepted but response lost');
  return 'synthetic-provider-id';
 }
}
PHP,
    ] as $class=>$code)file_put_contents($sandbox.'/src/Service/'.$class.'.php',"<?php\nnamespace Prisma\\Sif\\Service;\n".$code);
    $runtime = $sandbox . '/private/config/runtime-secrets.ini';
    $defaults = [
        'SIF_ENV' => 'development',
        'SIF_DB_DSN' => 'mysql:host=fixture.invalid;dbname=sif_dev',
        'SIF_DB_USER' => 'synthetic',
        'SIF_DB_PASSWORD' => 'synthetic-password-never-used',
        'SIF_UC019_SECRETARIA_DEV_ENABLED' => '1',
        'SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED' => '1',
        'SIF_UC116_SMTP_DEV_ENABLED' => '1',
        'SIF_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
    ];
    $run = static function (string $script, array $overrides = [], array $args = [])
        use ($sandbox, $runtime, $defaults): array {
        $values = array_replace($defaults, $overrides);
        $ini = '';
        foreach ($values as $key => $value) $ini .= $key . '="' . $value . '"' . PHP_EOL;
        file_put_contents($runtime, $ini);
        @unlink($sandbox . '/db-accessed.txt');
        foreach (glob($sandbox . '/private/logs/*') ?: [] as $report) unlink($report);
        $pipes = [];
        // Isolated environment proves values come only from private INI.
        $process = proc_open(
            array_merge([PHP_BINARY, $sandbox . '/scripts/' . $script], $args),
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $sandbox,
            ['SIF_RUNTIME_SECRETS_FILE' => $runtime,
                'LD_LIBRARY_PATH' => (string) getenv('LD_LIBRARY_PATH'),
                'PHPRC' => (string) getenv('PHPRC'),
                'PHP_INI_SCAN_DIR' => (string) getenv('PHP_INI_SCAN_DIR')]
        );
        if (!is_resource($process)) throw new RuntimeException('Fixture subprocess unavailable');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        $reports = [];
        foreach (glob($sandbox . '/private/logs/*') ?: [] as $report) {
            $reports[basename($report)] = json_decode((string) file_get_contents($report), true);
        }
        return ['exit' => $exit, 'out' => json_decode((string) $stdout, true),
            'err' => $stderr, 'raw' => $stdout, 'reports' => $reports,
            'db' => is_file($sandbox . '/db-accessed.txt')];
    };
    foreach (['process-usoc-secretary-notifications.php', 'process-discount-evidence-notices.php'] as $script) {
        $result = $run($script);
        $assert($result['exit'] === 0 && ($result['out']['status'] ?? '') === 'IDLE'
            && $result['db'] === true, 'direct worker reads private runtime before DEV gate: ' . $script);
        $result = $run($script, ['SIF_ENV' => 'production']);
        $assert($result['exit'] !== 0 && $result['db'] === false, 'direct worker denies non-DEV before PDO');
    }
    $wrappers = [
        ['comvive-usoc-secretary-notifications.php', 'SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED',
            'USOC_SECRETARY_SMTP_QA', 'usoc-secretary-mail-last.json'],
        ['comvive-discount-evidence-notices.php', 'SIF_UC116_SMTP_DEV_ENABLED',
            'DISCOUNT_EVIDENCE_SMTP_QA', 'discount-evidence-mail-last.json'],
    ];
    foreach ($wrappers as [$script, $flag, $role, $reportName]) {
        $result = $run($script);
        $report = $result['reports'][$reportName] ?? [];
        $assert($result['exit'] === 0 && $result['db'] === true
            && $result['out'] === ['status' => 'SUCCEEDED', 'role' => $role]
            && ($report['worker_result']['status'] ?? '') === 'IDLE',
            'no-argument cron invokes canonical due-only worker with safe heartbeat');
        $assert(!str_contains(json_encode($report), 'qa@example.test')
            && !str_contains(json_encode($report), $runtime),
            'private cron report omits runtime path and recipient');
        $result = $run($script, [$flag => '0']);
        $assert($result['exit'] === 0 && $result['db'] === false
            && ($result['reports'][$reportName]['error_code'] ?? '') === 'DISCOUNT_NOTICE_SMTP_DISABLED',
            'disabled delivery never opens PDO');
        $result = $run($script, ['SIF_DEV_SMTP_TEST_RECIPIENT' => '']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'missing QA inbox never claims or connects');
        $result = $run($script, ['WEB_DEV_SMTP_MODE' => 'mock']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'WEB mock cannot become remote SMTP through cron');
        $result = $run($script, ['WEB_DEV_SMTP_MODE' => 'redirect',
            'WEB_DEV_SMTP_TEST_RECIPIENT' => 'other@example.test']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'shared WEB/SIF QA recipients must agree');
        $result = $run($script, ['SIF_ENV' => 'production']);
        $assert($result['exit'] !== 0 && $result['db'] === false,
            'no-argument wrapper remains DEV-only');
        $result = $run($script, [], ['--send']);
        $assert($result['exit'] === 64 && $result['db'] === false && $result['reports'] === [],
            'hosting entrypoint rejects extra arguments');
    }
    $first='11111111-1111-4111-8111-111111111111';$second='22222222-2222-4222-8222-222222222222';
    $queue=static function(array $specs)use($sandbox):void{
        $state=['outbox'=>[],'attempts'=>[]];
        foreach($specs as [$uuid,$fault,$status])$state['outbox'][$uuid]=[
            'UUID_NOTIFICATION'=>$uuid,'IDEMPOTENCY_KEY'=>'NOTIFY|UC020B|'.$uuid,'RECIPIENT_TYPE'=>'ALUMNE',
            'RECIPIENT_HASH'=>hash('sha256','qa@example.test'),'TEMPLATE_CODE'=>'COURSE_PRICE_UPDATED_ALUMNE',
            'TEMPLATE_VERSION'=>'v2','CORRELATION_ID'=>'UC020B|ID_INSC:712','PAYLOAD_JSON'=>'{}',
            'STATUS'=>$status,'NEXT_ATTEMPT_AT'=>null,'fixture_fault'=>$fault];
        file_put_contents($sandbox.'/queue-state.json',json_encode($state));@unlink($sandbox.'/virtual-smtp.jsonl');
    };
    $state=static fn()=>json_decode(file_get_contents($sandbox.'/queue-state.json'),true);
    $smtpCalls=static fn()=>is_file($sandbox.'/virtual-smtp.jsonl')?count(file($sandbox.'/virtual-smtp.jsonl')):0;
    $deliveryFlags=['SIF_NOTIFICATION_SMTP_ENABLED'=>'1','WEB_DEV_SMTP_MODE'=>'redirect','WEB_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.test'];
    // USOC decisions for student and secretary must both be sent by one cron.
    // They remain two distinct outbox IDs and provider idempotency keys.
    $usocState=['outbox'=>[],'attempts'=>[]];
    foreach([
        [$first,'USOC_VALIDATION_APPROVED_ALUMNE','ALUMNE'],
        [$second,'USOC_VALIDATION_APPROVED_SECRETARIA','SECRETARIA'],
    ] as [$uuid,$template,$recipient]){
        $usocState['outbox'][$uuid]=[
            'UUID_NOTIFICATION'=>$uuid,'IDEMPOTENCY_KEY'=>'UC019|DECISION|'.$uuid,
            'RECIPIENT_TYPE'=>$recipient,'RECIPIENT_HASH'=>hash('sha256','qa@example.test'),
            'TEMPLATE_CODE'=>$template,'TEMPLATE_VERSION'=>'v1',
            'CORRELATION_ID'=>'USOC|fixture','PAYLOAD_JSON'=>'{}',
            'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null,
            'STATUS'=>'PENDING','NEXT_ATTEMPT_AT'=>null,
        ];
    }
    file_put_contents($sandbox.'/queue-state.json',json_encode($usocState));
    @unlink($sandbox.'/virtual-smtp.jsonl');
    $result=$run('comvive-batch-usoc-secretary-notifications.php',$deliveryFlags);
    $current=$state();$report=$result['reports']['usoc-secretary-mail-last.json']??[];
    $assert($result['exit']===0&&$smtpCalls()===2&&count($current['attempts'])===2
        &&($current['outbox'][$first]['STATUS']??null)==='SENT'
        &&($current['outbox'][$second]['STATUS']??null)==='SENT'
        &&($report['worker_result']['processed']??null)===2,
        'one USOC Comvive cron sends student and secretary with separate claims');
    $run('comvive-batch-usoc-secretary-notifications.php',$deliveryFlags);
    $assert($smtpCalls()===2&&count($state()['attempts'])===2,
        'USOC replay never sends twice after both acknowledgements');
    // SQLSTATE must be inspected: PDO false on a failed query is NOT IDLE.
    $failedState=['outbox'=>[],'attempts'=>[],'fixture_query_failure'=>true];
    file_put_contents($sandbox.'/queue-state.json',json_encode($failedState));
    @unlink($sandbox.'/virtual-smtp.jsonl');
    $result=$run('comvive-batch-usoc-secretary-notifications.php',$deliveryFlags);
    $assert($result['exit']!==0&&$smtpCalls()===0
        &&($result['reports']['usoc-secretary-mail-last.json']['worker_result']['status']??'')==='ERROR',
        'silent USOC SQLSTATE failure is not reported as an empty queue');

    // Malformed persistent identities must fail before source resolution and SMTP.
    $malformed=str_repeat('-',36);
    $invalidState=['outbox'=>[$malformed=>array_replace(
        $usocState['outbox'][$first],['UUID_NOTIFICATION'=>$malformed,'STATUS'=>'PENDING'])],
        'attempts'=>[]];
    file_put_contents($sandbox.'/queue-state.json',json_encode($invalidState));
    @unlink($sandbox.'/virtual-smtp.jsonl');
    $result=$run('comvive-batch-usoc-secretary-notifications.php',$deliveryFlags);
    $assert($result['exit']!==0&&$smtpCalls()===0
        &&($result['reports']['usoc-secretary-mail-last.json']['worker_result']['status']??'')==='ERROR',
        'malformed 36-character USOC UUID cannot be claimed or delivered');


    $queue([[$first,'stale','PENDING'],[$second,'','PENDING']]);
    $result=$run('process-discount-evidence-notices.php',$deliveryFlags,['--dry-run']);
    $assert($result['exit']===0&&$result['out']['status']==='READY'&&$smtpCalls()===0&&$state()['attempts']===[],
        'dry-run scans past stale source with no claims, metadata writes or SMTP');
    $result=$run('process-discount-evidence-notices.php',$deliveryFlags,['--send']);$current=$state();
    $assert($result['exit']===0&&$result['out']['status']==='SENT'&&$current['outbox'][$first]['STATUS']==='FAILED'
        &&$current['outbox'][$second]['STATUS']==='SENT'&&$smtpCalls()===1&&count($current['attempts'])===2,
        'real worker quarantines stale first source and sends only valid later source');
    $result=$run('process-discount-evidence-notices.php',$deliveryFlags,['--send']);
    $assert($result['exit']===0&&$result['out']['status']==='IDLE'&&$smtpCalls()===1,
        'real worker never retries SENT or quarantined source');
    // Three notices from the same documentary case must be delivered in one
    // cron invocation, not one notice per minute. Their delivery attempts stay
    // independent and no replay sends another SMTP message.
    $third='33333333-3333-4333-8333-333333333333';
    $queue([[$first,'','PENDING'],[$second,'','PENDING'],[$third,'','PENDING']]);
    $result=$run('comvive-batch-discount-evidence-notices.php',$deliveryFlags);
    $current=$state();$report=$result['reports']['discount-evidence-mail-last.json']??[];
    $assert($result['exit']===0&&$smtpCalls()===3&&count($current['attempts'])===3
        &&($current['outbox'][$first]['STATUS']??null)==='SENT'
        &&($current['outbox'][$second]['STATUS']??null)==='SENT'
        &&($current['outbox'][$third]['STATUS']??null)==='SENT'
        &&($report['worker_result']['processed']??null)===3
        &&($report['worker_result']['selected']??null)===3,
        'one Comvive cron drains three documentary notices with three distinct ACKs');
    $result=$run('comvive-batch-discount-evidence-notices.php',$deliveryFlags);
    $assert($result['exit']===0&&$smtpCalls()===3&&count($state()['attempts'])===3
        &&($result['reports']['discount-evidence-mail-last.json']['worker_result']['status']??null)==='IDLE',
        'second cron cannot resend any of the three delivered notices');

    $queue([[$first,'','PENDING']]);
    $result=$run('process-discount-evidence-notices.php',$deliveryFlags+['SIF_FIXTURE_SMTP_AMBIGUOUS'=>'1'],['--send']);
    $assert($result['exit']!==0&&$result['out']['status']==='SENDING'&&$state()['outbox'][$first]['STATUS']==='SENDING'&&$smtpCalls()===1,
        'ambiguous SMTP leaves the durable claim SENDING');
    $result=$run('process-discount-evidence-notices.php',$deliveryFlags,['--send']);
    $assert($result['exit']===0&&$result['out']['status']==='IDLE'&&$smtpCalls()===1&&count($state()['attempts'])===1,
        'ambiguous SENDING never triggers automatic second SMTP');
    $queue([[$first,'unavailable','PENDING'],[$second,'','PENDING']]);
    $result=$run('process-discount-evidence-notices.php',$deliveryFlags,['--send']);
    $assert($result['exit']!==0&&$state()['attempts']===[]&&$smtpCalls()===0,
        'transient source outage is not quarantined as an obsolete decision');
    $queue([[$first,'message-unavailable','PENDING']]);
    $result=$run('comvive-discount-evidence-notices.php',$deliveryFlags);
    $report=$result['reports']['discount-evidence-mail-last.json']??[];
    $assert($result['exit']!==0
        && ($report['worker_result']['status']??null)==='ERROR'
        && ($report['worker_result']['stage']??null)==='MESSAGE_RENDER'
        && ($report['worker_result']['reason']??null)==='BOOKMARKABLE_KEY_UNAVAILABLE'
        && $state()['attempts']===[]&&$smtpCalls()===0,
        'message dependency failure identifies safe cause before any SMTP claim in private JSON');
    $queue([[$first,'changed-after-claim','PENDING']]);
    $result=$run('process-discount-evidence-notices.php',$deliveryFlags,['--send']);
    $assert($result['exit']!==0&&$result['out']['reason']==='PRE_SEND_CONFLICT'&&$state()['outbox'][$first]['STATUS']==='FAILED'&&$smtpCalls()===0,
        'source recheck after claim prevents SMTP with changed context');
    echo "Discount cron: {$pass} checks PASS, no real DB or SMTP\n";
} finally {
    $remove($sandbox);
}
