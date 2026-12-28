<?php

declare(strict_types=1);

/**
 * Legacy WEB params SMTP source: pure synthetic PDO, no MySQL/SMTP/network.
 * The source under test returns credentials only to the private CURS mailer;
 * neither fixture output nor production preflight includes those values.
 */
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CoursePaymentLegacySmtpProfile;

final class LegacySmtpFakeDb extends PDO
{
    /** @var list<array{VALOR:string}> */
    public array $rows = [];
    public string $name = 'web_dev';
    public bool $inTx = false;
    public int $mode = PDO::ERRMODE_EXCEPTION;
    public int $reads = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->inTx; }
    public function getAttribute(int $attribute): mixed {
        return $attribute === PDO::ATTR_ERRMODE ? $this->mode : null;
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        if (trim($query) !== 'SELECT DATABASE()') {
            throw new RuntimeException('Unexpected or writing query');
        }
        ++$this->reads;
        return new LegacySmtpFakeStmt($this, 'database');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (!str_starts_with(ltrim($query), 'SELECT VALOR FROM params')
            || !str_contains($query, 'DATAI <= CURRENT_TIMESTAMP')
            || !str_contains($query, 'DATAF >= CURRENT_TIMESTAMP')
            || !str_contains($query, 'LIMIT 2')) {
            throw new RuntimeException('Legacy SMTP must be a bounded, dated SELECT');
        }
        ++$this->reads;
        return new LegacySmtpFakeStmt($this, 'profile');
    }
}
final class LegacySmtpFakeStmt extends PDOStatement
{
    public function __construct(private LegacySmtpFakeDb $db, private string $kind) {}
    public function fetchColumn(int $column = 0): mixed {
        if ($this->kind !== 'database') throw new RuntimeException('Unexpected fetchColumn');
        return $this->db->name;
    }
    public function execute(?array $params = null): bool {
        if ($this->kind !== 'profile' || $params !== ['autentificacioPagament']) {
            throw new RuntimeException('Legacy profile type must be bound exactly');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        if ($this->kind !== 'profile' || $mode !== PDO::FETCH_ASSOC) {
            throw new RuntimeException('Unexpected profile fetch');
        }
        return $this->db->rows;
    }
    public function errorCode(): ?string { return '00000'; }
}

$pass = 0;
$assert = static function (bool $okay, string $name) use (&$pass): void {
    if (!$okay) throw new RuntimeException('UC058 SMTP profile: ' . $name);
    ++$pass;
    echo 'PASS ' . $name . PHP_EOL;
};
$blocked = static function (callable $run) use ($assert): void {
    try {
        $run();
    } catch (SifException) {
        $assert(true, 'invalid/ambiguous source rejected');
        return;
    }
    throw new RuntimeException('SMTP source unexpectedly approved');
};

$db = new LegacySmtpFakeDb();
$db->rows = [['VALOR' => 'comptabilitat@formacio.prisma.cat|fictional-password|Secretaria PrisMa']];
$resolver = new CoursePaymentLegacySmtpProfile();
$p = $resolver->resolve($db, 'development');
$assert($p['username'] === 'comptabilitat@formacio.prisma.cat'
    && $p['password'] === 'fictional-password'
    && $p['from_email'] === $p['username']
    && $p['reply_to'] === $p['username']
    && $p['from_name'] === 'Secretaria PrisMa'
    && $p['host'] === 'formacio.prisma.cat' && $p['smtp_auth'] === true && $p['port'] === 587
    && $p['security'] === 'tls',
    'original sender and Comvive host/587/TLS preserved');
$assert($db->reads === 2, 'exactly two bounded read-only calls');
$public = $resolver->inspect($db, 'development');
$assert($public === [
    'source' => 'WEB_PARAMS_AUTENTIFICACIO_PAGAMENT',
    'ready' => true,
    'transport_verified' => false,
    'status_code' => 'PROFILE_READY_NO_SMTP_TEST',
], 'preflight does not contain credentials, emails or raw profile');

// Workspace profile may intentionally have an empty or obsolete password.
foreach (['','obsolete-secret'] as $password) {
    $db->rows=[['VALOR'=>'comptabilitat@prisma.cat|'.$password.'|Secretaria PrisMa']];
    $ws=$resolver->resolve($db,'development');
    $assert($ws['host']==='smtp-relay.gmail.com' && $ws['smtp_auth']===false
        && $ws['username']==='' && $ws['password']==='' && $ws['from_email']==='comptabilitat@prisma.cat',
        'Workspace IP relay ignores stale credentials');
}
$db->rows=[['VALOR'=>'comptabilitat@example.test|fictional-password|Secretaria']];
$blocked(fn()=>$resolver->resolve($db,'development'));
$db->rows = [];
$assert($resolver->inspect($db, 'development')['status_code'] ===
    'PROFILE_MISSING_OR_MULTIPLE', 'missing active WEB.params row is diagnosable');
$blocked(fn () => $resolver->resolve($db, 'development'));
$db->rows = [
    ['VALOR' => 'comptabilitat@formacio.prisma.cat|one|Secretaria'],
    ['VALOR' => 'comptabilitat@formacio.prisma.cat|two|Secretaria'],
];
$assert($resolver->inspect($db, 'development')['status_code'] ===
    'PROFILE_MISSING_OR_MULTIPLE', 'overlapping profile rows are diagnosable');
$blocked(fn () => $resolver->resolve($db, 'development'));
$db->rows = [['VALOR' => 'invalid|fictional-password|Secretaria']];
$assert($resolver->inspect($db, 'development')['status_code'] ===
    'PROFILE_FIELDS_INVALID', 'invalid profile fields have a safe diagnostic code');
$blocked(fn () => $resolver->resolve($db, 'development'));
$db->rows = [['VALOR' => 'comptabilitat@formacio.prisma.cat|fictional-password|Secretaria']];
$db->name = 'gestio';
$assert($resolver->inspect($db, 'development')['status_code'] ===
    'SOURCE_NOT_WEB_DEV', 'wrong WEB schema is diagnosable without exposing DSN');
$blocked(fn () => $resolver->resolve($db, 'development'));
$db->name = 'web_dev';
$db->inTx = true;
$blocked(fn () => $resolver->resolve($db, 'development'));
$db->inTx = false;
$db->mode = PDO::ERRMODE_SILENT;
$blocked(fn () => $resolver->resolve($db, 'development'));
$db->mode = PDO::ERRMODE_EXCEPTION;
$blocked(fn () => $resolver->resolve($db, 'production'));

$worker = (string) file_get_contents(dirname(__DIR__) . '/scripts/process-course-notification-outbox.php');
$inspector = (string) file_get_contents(dirname(__DIR__) . '/src/Service/PostPaymentPipelineInspector.php');
$assert(str_contains($worker, 'CoursePaymentLegacySmtpProfile')
    && str_contains($worker, 'ConnectionFactory::makeLegacy($config)')
    && str_contains($worker, 'buildMailer($config)'),
    'the existing course outbox worker uses the original WEB profile');
$assert(str_contains($inspector, 'CoursePaymentLegacySmtpProfile::SOURCE')
    && str_contains($inspector, 'smtp_credentials_source')
    && str_contains($inspector, 'smtp_transport_verified'),
    'existing preflight reports readiness but never credentials');

echo "UC058 WEB params SMTP: {$pass}/16 tests PASS, synthetic PDO only\n";
