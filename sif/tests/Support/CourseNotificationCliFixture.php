<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

/** Canonical CLI bytes, real DB/services, inert PHPMailer double; no SMTP socket. */
final class CourseNotificationCliFixture
{
    private const PDF = "%PDF-1.4\nSynthetic USOC invoice\n%%EOF\n";

    public static function prepareInvoice(\PDO $db, string $invoice): void
    {
        $config = require dirname(__DIR__, 2) . '/config/sif.php';
        TestDatabase::assertSafeTestConfig($config);
        if (!preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $db->query('SELECT DATABASE()')->fetchColumn())) {
            throw new \LogicException('Isolated invoice database required');
        }
        $db->prepare("UPDATE factura SET ESTAT_AEAT='ACCEPTED' WHERE UUID_FACTURA=?")->execute([$invoice]);
        $db->prepare("INSERT INTO factura_documents (UUID_FACTURA,TIPUS,PATH_FITXER,HASH_FITXER,ESTAT)
            VALUES (?, 'PDF', 'invoice.pdf', ?, 'READY')")->execute([$invoice, hash('sha256', self::PDF)]);
    }

    public static function run(string $uuid, array $overrides = [], bool $dryRun = false): array
    {
        $connections = [];
        foreach (['db'=>'SIF_DB','legacy_db'=>'SIF_LEGACY_DB'] as $role=>$prefix) {
            $dsn = (string) getenv($prefix . '_DSN');
            TestDatabase::assertSafeTestConfig(['env'=>(string) getenv('SIF_ENV'),'db'=>['dsn'=>$dsn]]);
            $connections[$role] = ['dsn'=>$dsn,'user'=>(string) getenv($prefix . '_USER'),'password'=>(string) getenv($prefix . '_PASSWORD')];
        }
        $root = sys_get_temp_dir() . '/uc013-notice-' . bin2hex(random_bytes(8));
        foreach (['scripts','src','config','vendor/phpmailer/src'] as $dir) mkdir($root . '/' . $dir, 0700, true);
        $source = dirname(__DIR__, 2);
        copy($source . '/scripts/process-course-notification-outbox.php', $root . '/scripts/worker.php');
        file_put_contents($root . '/src/autoload.php', '<?php require ' . var_export($source . '/src/autoload.php', true) . ';');
        file_put_contents($root . '/invoice.pdf', self::PDF);
        $connections['documents'] = ['root' => $root];
        // Never resolve a deployed WEB SMTP identity for the synthetic subprocess.
        file_put_contents($root . '/src/autoload.php', "\nrequire_once " . var_export($source . '/src/Service/MailConfig.php', true)
            . "; require __DIR__.'/profile.php';", FILE_APPEND);
        file_put_contents($root . '/src/profile.php', <<<'PHP'
<?php
namespace Prisma\Sif\Service;
final class WorkerSmtpProfile {
    public static function resolve(array $config, string $circuit): array {
        if ($circuit !== 'COURSE_PAYMENT' || $config['env'] !== 'development') throw new \LogicException('Unexpected mail profile');
        return ['host'=>'never-connect.invalid','port'=>587,'username'=>'qa@example.test','password'=>'synthetic',
            'from_email'=>'qa@example.test','from_name'=>'Test','reply_to'=>'qa@example.test'];
    }
}
PHP
        );
        // Fixture-only config: the worker's DEV/PROD delivery gates run against
        // guarded sif_test* connections. Deployed credential validation is separate.
        file_put_contents($root . '/config/sif.php', '<?php $config=' . var_export($connections, true)
            . '; $config[\'env\']=getenv(\'SIF_ENV\'); return $config;');
        foreach (['Exception.php','SMTP.php'] as $file) file_put_contents($root . '/vendor/phpmailer/src/' . $file, '<?php');
        file_put_contents($root . '/vendor/phpmailer/src/PHPMailer.php', <<<'PHP'
<?php
namespace PHPMailer\PHPMailer;
#[\AllowDynamicProperties]
final class PHPMailer {
    private array $addresses = [];
    public function __construct(bool $exceptions = false) {}
    public function isSMTP(): void {}
    public function isHTML(bool $value = true): void {}
    public function setFrom(string $email, string $name): bool { return true; }
    public function addReplyTo(string $email, string $name): bool { return true; }
    public function addAddress(string $email, string $name): bool { $this->addresses[] = $email; return true; }
    private array $attachments = [];
    public function addStringAttachment(string $bytes, string $name, string $encoding, string $type): bool {
        if ($type !== 'application/pdf' || $encoding !== 'base64') return false;
        $this->attachments[] = hash('sha256', $bytes);
        return true;
    }
    public function send(): bool {
        file_put_contents(getenv('UC013_FAKE_SMTP_LOG'), json_encode(['attachments'=>$this->attachments,'to'=>$this->addresses,'subject'=>$this->Subject,'html'=>$this->Body,'text'=>$this->AltBody]) . "\n", FILE_APPEND);
        if (getenv('UC013_FAKE_SMTP_MODE') === 'throw') throw new \RuntimeException('Synthetic uncertain transport');
        return getenv('UC013_FAKE_SMTP_MODE') !== 'false';
    }
    public function getLastMessageID(): string { return '<synthetic-notice@example.test>'; }
}
PHP
        );
        $env = array_merge(getenv(), [
            'SIF_ENV'=>'development','SIF_NOTIFICATION_SMTP_ENABLED'=>'1',
            'SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'0','SIF_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.test',
            'SIF_SMTP_HOST'=>'never-connect.invalid','SIF_SMTP_PORT'=>'587',
            'SIF_SMTP_USERNAME'=>'synthetic','SIF_SMTP_PASSWORD'=>'synthetic',
            'SIF_SMTP_FROM_EMAIL'=>'secretaria@example.test', 'UC013_FAKE_SMTP_LOG'=>$root . '/transport.jsonl',
            'UC013_FAKE_SMTP_MODE'=>'success',
        ], $overrides);
        $command = [PHP_BINARY, $root . '/scripts/worker.php', $uuid];
        if ($dryRun) $command[] = '--dry-run';
        try {
            $process = proc_open($command, [1=>['pipe','w'],2=>['pipe','w']], $pipes, null, $env);
            if (!is_resource($process)) throw new \RuntimeException('Could not start notice CLI fixture');
            $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
            $sent = [];
            if (is_file($root . '/transport.jsonl')) {
                foreach (file($root . '/transport.jsonl', FILE_IGNORE_NEW_LINES) as $line) $sent[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            }
            $result = json_decode($stdout, true);
            if (!is_array($result)) throw new \RuntimeException('Notice CLI fixture returned invalid JSON: ' . $stdout . ' ' . $stderr);
            return ['exit_code'=>$exit,'result'=>$result,'stderr'=>$stderr,'sent'=>$sent];
        } finally {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $path) $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
            rmdir($root);
        }
    }
}
