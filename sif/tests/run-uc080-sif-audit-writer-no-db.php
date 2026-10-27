<?php

declare(strict_types=1);

// Actual shared SIF audit writer, with synthetic PDO only. No external I/O.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

final class Uc080AuditWriterPdo extends PDO
{
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public bool $throwExecute = false;
    public array $writes = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failPrepare) {
            return false; // PDO::ERRMODE_SILENT
        }
        if (!str_contains($query, 'INSERT INTO sif_audit_event')) {
            throw new RuntimeException('Unexpected SQL');
        }
        return new Uc080AuditWriterStatement($this);
    }
}

final class Uc080AuditWriterStatement extends PDOStatement
{
    public function __construct(private Uc080AuditWriterPdo $pdo) {}

    public function execute(?array $params = null): bool
    {
        if ($this->pdo->failExecute) {
            return false; // PDO::ERRMODE_SILENT
        }
        if ($this->pdo->throwExecute) {
            throw new PDOException('Synthetic SQL fault', 'HY000');
        }
        if ($params === null || count($params) !== 19) {
            throw new RuntimeException('Wrong SIF audit binding count');
        }
        $this->pdo->writes[] = $params;
        return true;
    }
}

$db = new Uc080AuditWriterPdo();
$writer = new SifAuditEventRepository();
$event = [
    'request_id' => 'uc080-synthetic-request',
    'correlation_id' => 'uc080-synthetic-correlation',
    'action' => 'DOCUMENT_DOWNLOAD_ATTEMPT',
    'result' => 'DENIED',
    'resource_type' => 'FISCAL_DOCUMENT',
    'source_environment' => 'TEST',
    'source_channel' => 'INTERNAL_API',
    'actor_type' => 'UNAUTHENTICATED',
    'reason_code' => 'AUTHENTICATION_REJECTED',
];

$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('[FAIL] ' . $message);
    }
    ++$passed;
    echo '[PASS] ' . $message . PHP_EOL;
};
$expect = static function (callable $action, int $status, string $message) use ($check): void {
    try {
        $action();
    } catch (SifException $e) {
        $check($e->getCode() === $status, $message);
        return;
    }
    throw new RuntimeException('[FAIL] Expected SifException: ' . $message);
};

$uuid = $writer->append($db, $event);
$check(is_string($uuid) && preg_match('/^[a-f0-9-]{36}$/D', $uuid) === 1, 'real writer returns generated event UUID');
$check(count($db->writes) === 1, 'one successful audit INSERT');
$row = $db->writes[0];
$check($row[0] === $uuid, 'committed row UUID matches return');
$check($row[1] === 'uc080-synthetic-request' && $row[2] === 'uc080-synthetic-correlation', 'signed correlation fields preserved');
$check($row[4] === 'DOCUMENT_DOWNLOAD_ATTEMPT' && $row[5] === 'DENIED', 'event action/result normalized');
$check($row[6] === 'FISCAL_DOCUMENT' && $row[7] === null, 'no fabricated fiscal resource ID');
$check($row[10] === 'UNAUTHENTICATED' && $row[11] === null && $row[12] === null, 'unauthenticated actor remains anonymous');
$check($row[13] === 'AUTHENTICATION_REJECTED', 'bounded decision reason retained');
$check(is_string($row[18]) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\.\d{6}$/D', $row[18]) === 1, 'microsecond timestamp persisted');
$check($row[14] === null && $row[15] === null && $row[16] === null, 'no private snapshots created implicitly');

$db->failPrepare = true;
$expect(fn () => $writer->append($db, $event), 503, 'false prepare returns 503, not fabricated audit UUID');
$check(count($db->writes) === 1, 'failed prepare never appended an audit');
$db->failPrepare = false;

$db->failExecute = true;
$expect(fn () => $writer->append($db, $event), 503, 'false execute returns 503, not fabricated audit UUID');
$check(count($db->writes) === 1, 'failed execute never appended an audit');
$db->failExecute = false;

$db->throwExecute = true;
try {
    $writer->append($db, $event);
    throw new RuntimeException('[FAIL] PDO failure swallowed');
} catch (PDOException $e) {
    $check($e->getCode() === 'HY000', 'PDO exception propagates for caller to redact');
}
$check(count($db->writes) === 1, 'thrown execute never appended an audit');
$db->throwExecute = false;

$invalid = $event;
unset($invalid['source_channel']);
$expect(fn () => $writer->append($db, $invalid), 422, 'missing mandatory source channel rejected before SQL');
$check(count($db->writes) === 1, 'invalid audit did not execute SQL');

$withSnapshot = $event;
$withSnapshot['actor_type'] = 'INTERNAL_USER';
$withSnapshot['actor_id'] = 'synthetic-actor';
$withSnapshot['reason_code'] = 'INVALID_DOCUMENT_ID';
$withSnapshot['changeset'] = ['field' => 'document_id', 'status' => 'REJECTED'];
$writer->append($db, $withSnapshot);
$check(count($db->writes) === 2, 'valid writer remains usable after isolated failures');
$last = $db->writes[1];
$check($last[10] === 'INTERNAL_USER' && $last[11] === 'synthetic-actor', 'trusted actor attributed to the event');
$check(is_string($last[16]) && json_decode($last[16], true)['status'] === 'REJECTED', 'structured changeset serialized to JSON');
$check($last[13] === 'INVALID_DOCUMENT_ID', 'second event has independent reason');

echo "UC-080 shared audit writer: {$passed} PASS, 0 FAIL" . PHP_EOL;
