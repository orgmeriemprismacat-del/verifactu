<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\PrivateRuntimePathPolicy;

/**
 * Private durable evidence for the existing WEB relation writer/outbox.
 * This component never connects to a database or authorizes a fiscal operation.
 * Keep this directory with the reviewed plan when moving or resuming a release.
 */
final class WebInvoiceHistoricalPlanJournal
{
    private string $checkoutRoot;
    private string $publicRoot;
    private string $runtimeRoot;
    private string $bytes;
    private array $document;
    /** @var array<string,resource> */
    private array $locks = [];

    public function __construct(
        private string $planPath,
        private string $externalSha256,
        private string $journalDirectory,
        ?string $checkoutRoot = null,
        ?string $publicRoot = null,
        ?string $runtimeRoot = null
    ) {
        $runtime=realpath($runtimeRoot ?? dirname(__DIR__,2));
        if ($runtime===false) throw new \InvalidArgumentException('HISTORICAL_RUNTIME_ROOT_REQUIRED');
        $this->runtimeRoot=$runtime;
        $this->publicRoot = $publicRoot ?? $runtime . '/public';
        if ($checkoutRoot===null) {
            // A flat FTP release has no Git checkout. Reuse the existing
            // runtime path policy for htdocs/private while protecting src and
            // the physical DocumentRoot. A real checkout is always excluded.
            $cursor=$runtime;
            while ($cursor!==dirname($cursor)) {
                if (file_exists($cursor.'/.git')) { $checkoutRoot=$cursor; break; }
                $cursor=dirname($cursor);
            }
            $checkoutRoot ??= $runtime.'/src';
        }
        $this->checkoutRoot=$checkoutRoot;
        if (preg_match('/^[a-f0-9]{64}$/D', $externalSha256) !== 1) {
            throw new \InvalidArgumentException('HISTORICAL_PLAN_SHA256_REQUIRED');
        }
        $this->bytes = $this->readPlan();
        $document = json_decode($this->bytes, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($document) || array_is_list($document)) {
            throw new \InvalidArgumentException('HISTORICAL_PLAN_OBJECT_REQUIRED');
        }
        $this->document = $document;
        // Validate the spelling now, without creating files for preflight.
        $this->assertDirectoryPath(false);
    }

    public function plan(): array
    {
        // A changed source must never silently become a new approved plan.
        if (!hash_equals($this->bytes, $this->readPlan())) {
            throw new \DomainException('HISTORICAL_PLAN_CHANGED');
        }
        return $this->document;
    }

    public function planSha256(): string { return $this->externalSha256; }

    public function withCaseLock(string $uuid, callable $work): mixed
    {
        self::uuid($uuid);
        if (isset($this->locks[$uuid])) {
            throw new \RuntimeException('HISTORICAL_JOURNAL_LOCK_REENTRY');
        }
        $this->prepareDirectory();
        $path = $this->journalDirectory . '/' . $uuid . '.lock';
        $handle = $this->openPrivateFile($path, 'c+b');
        try {
            if (!flock($handle, LOCK_EX)) throw new \RuntimeException('HISTORICAL_JOURNAL_LOCK_FAILED');
            $this->locks[$uuid] = $handle;
            $this->assertPlanArchive();
            return $work();
        } finally {
            unset($this->locks[$uuid]);
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** Must complete before the first WEB write, while the case lock is held. */
    public function appendPrepared(array $case, array $claim, array $targets): array
    {
        $uuid = self::claim($claim);
        $this->requireLock($uuid);
        $plan = $this->plan();
        if (($case['uuid_factura'] ?? null) !== $uuid
            || ($plan['targets'] ?? null) !== $targets
            || !in_array($case, $plan['cases'] ?? [], true)) {
            throw new \DomainException('HISTORICAL_JOURNAL_PLAN_CASE_MISMATCH');
        }
        $record = [
            'kind' => 'WEB_PREPARED',
            'plan_sha256' => $this->externalSha256,
            'case_uuid' => $uuid,
            'case_sha256' => self::digest($case),
            'targets' => $targets,
            'outbox_claim' => $claim,
        ];
        $previous = $this->latestPrepared($uuid, $claim['token']);
        if ($previous !== null) {
            foreach ($record as $key => $value) {
                if (($previous[$key] ?? null) !== $value) {
                    throw new \DomainException('HISTORICAL_JOURNAL_PREPARED_CONFLICT');
                }
            }
            return $previous;
        }
        return $this->append($uuid, $record);
    }

    public function latestPrepared(string $uuid, string $leaseToken): ?array
    {
        self::uuid($uuid);
        if (preg_match('/^[a-f0-9]{32}$/D', $leaseToken) !== 1) {
            throw new \InvalidArgumentException('HISTORICAL_JOURNAL_CLAIM_INVALID');
        }
        $result = null;
        foreach ($this->readRecords($uuid) as $record) {
            if ($record['kind'] === 'WEB_PREPARED'
                && ($record['outbox_claim']['token'] ?? null) === $leaseToken) $result = $record;
        }
        return $result;
    }

    /** Bind the actual immutable SIF outbox event, never a hash in LAST_CODE. */
    public function appendResult(array $claim, string $state, string $code, array $event): array
    {
        $uuid = self::claim($claim);
        if (!in_array($state, ['DONE','RETRY','REVIEW_REQUIRED','SKIPPED'], true)
            || preg_match('/^[A-Z0-9_]{2,80}$/D', $code) !== 1
            || !isset($event['ID']) || !ctype_digit((string) $event['ID']) || (int) $event['ID'] < 1
            || ($event['UUID_FACTURA'] ?? null) !== $uuid
            || ($event['LEASE_TOKEN'] ?? null) !== $claim['token']
            || (string) ($event['ATTEMPT'] ?? '') !== (string) $claim['attempt']
            || ($event['RESULT_STATUS'] ?? null) !== $state
            || ($event['RESULT_CODE'] ?? null) !== $code) {
            throw new \DomainException('HISTORICAL_JOURNAL_EVENT_CONFLICT');
        }
        $write = function () use ($uuid, $claim, $state, $code, $event): array {
            $prepared = $this->latestPrepared($uuid, $claim['token']);
            if ($state === 'DONE' && $prepared === null) {
                throw new \DomainException('HISTORICAL_JOURNAL_PREPARED_MISSING');
            }
            $payload = [
                'kind' => 'OUTBOX_RESULT', 'plan_sha256' => $this->externalSha256,
                'case_uuid' => $uuid, 'outbox_claim' => $claim,
                'prepared_record_sha256' => $prepared['record_sha256'] ?? null,
                'state' => $state, 'code' => $code, 'outbox_event' => $event,
            ];
            foreach ($this->readRecords($uuid) as $record) {
                if ($record['kind'] !== 'OUTBOX_RESULT'
                    || (string) ($record['outbox_event']['ID'] ?? '') !== (string) $event['ID']) continue;
                foreach ($payload as $key => $value) {
                    if (($record[$key] ?? null) !== $value) {
                        throw new \DomainException('HISTORICAL_JOURNAL_EVENT_CONFLICT');
                    }
                }
                return $record;
            }
            return $this->append($uuid, $payload);
        };
        return isset($this->locks[$uuid]) ? $write() : $this->withCaseLock($uuid, $write);
    }

    private function append(string $uuid, array $record): array
    {
        $this->requireLock($uuid);
        $this->assertPlanArchive();
        $records = $this->readRecords($uuid);
        $record['sequence'] = count($records) + 1;
        $record['previous_record_sha256'] = $records === [] ? null : $records[count($records)-1]['record_sha256'];
        $record['recorded_at'] = gmdate('Y-m-d\TH:i:s\Z');
        $record['record_sha256'] = self::digest($record);
        $path = $this->journalDirectory . '/' . $uuid . '.jsonl';
        $handle = $this->openPrivateFile($path, 'ab');
        try {
            $bytes = self::json($record) . "\n";
            if (fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle) || !fsync($handle)) {
                throw new \RuntimeException('HISTORICAL_JOURNAL_DURABILITY_FAILED');
            }
        } finally { fclose($handle); }
        $this->syncDirectory();
        $verified = $this->readRecords($uuid);
        if ($verified[count($verified)-1] !== $record) {
            throw new \RuntimeException('HISTORICAL_JOURNAL_READBACK_FAILED');
        }
        return $record;
    }

    private function readRecords(string $uuid): array
    {
        $path = $this->journalDirectory . '/' . $uuid . '.jsonl';
        if (!file_exists($path) && !is_link($path)) return [];
        $this->assertRegularPrivateFile($path);
        $bytes = file_get_contents($path);
        if (!is_string($bytes) || strlen($bytes) > 16777216 || ($bytes !== '' && !str_ends_with($bytes, "\n"))) {
            throw new \DomainException('HISTORICAL_JOURNAL_TRUNCATED');
        }
        $records = [];
        foreach (explode("\n", rtrim($bytes, "\n")) as $line) {
            if ($line === '') continue;
            $record = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($record) || !isset($record['record_sha256'])) {
                throw new \DomainException('HISTORICAL_JOURNAL_CORRUPT');
            }
            $hash = $record['record_sha256']; $payload = $record; unset($payload['record_sha256']);
            $previous = $records === [] ? null : $records[count($records)-1]['record_sha256'];
            if (!is_string($hash) || !hash_equals($hash, self::digest($payload))
                || ($record['sequence'] ?? null) !== count($records)+1
                || ($record['previous_record_sha256'] ?? null) !== $previous
                || ($record['plan_sha256'] ?? null) !== $this->externalSha256
                || ($record['case_uuid'] ?? null) !== $uuid) {
                throw new \DomainException('HISTORICAL_JOURNAL_CORRUPT');
            }
            $records[] = $record;
        }
        return $records;
    }

    private function readPlan(): string
    {
        $resolved=HistoricalInvoicePrivateInputGuard::resolvedFile(
            $this->planPath,$this->checkoutRoot,$this->publicRoot,16777216
        );
        if (!PrivateRuntimePathPolicy::allows($resolved,$this->runtimeRoot)) {
            throw new \InvalidArgumentException('HISTORICAL_PRIVATE_PLAN_REQUIRED');
        }
        $bytes = HistoricalInvoicePrivateInputGuard::readBytes(
            $this->planPath, $this->checkoutRoot, $this->publicRoot, 16777216
        );
        $this->assertRegularPrivateFile($this->planPath);
        if (!hash_equals($this->externalSha256, hash('sha256', $bytes))) {
            throw new \DomainException('HISTORICAL_PLAN_SHA256_MISMATCH');
        }
        return $bytes;
    }

    private function prepareDirectory(): void
    {
        if (!function_exists('fsync')) throw new \RuntimeException('HISTORICAL_JOURNAL_FSYNC_REQUIRED');
        $this->assertDirectoryPath(true);
        if (!is_dir($this->journalDirectory) && !mkdir($this->journalDirectory, 0700)) {
            throw new \RuntimeException('HISTORICAL_JOURNAL_DIRECTORY_FAILED');
        }
        $this->assertDirectoryPath(true);
        $writer = new PrivateDocumentWriter($this->journalDirectory, 16777216, $this->publicRoot);
        $writer->writeVerified('plan.json', $this->readPlan());
        $handle = $this->openPrivateFile($this->journalDirectory . '/plan.json', 'rb');
        try { if (!fsync($handle)) throw new \RuntimeException('HISTORICAL_JOURNAL_DURABILITY_FAILED'); }
        finally { fclose($handle); }
        $this->syncDirectory();
    }

    private function assertPlanArchive(): void
    {
        $this->plan();
        $path = $this->journalDirectory . '/plan.json';
        $this->assertRegularPrivateFile($path);
        if (!hash_equals($this->externalSha256, (string) hash_file('sha256', $path))) {
            throw new \DomainException('HISTORICAL_JOURNAL_PLAN_ARCHIVE_CHANGED');
        }
    }

    private function assertDirectoryPath(bool $apply): void
    {
        $path = $this->journalDirectory;
        if ($path === '' || $path[0] !== '/' || str_contains($path, "\0")) {
            throw new \InvalidArgumentException('HISTORICAL_PRIVATE_JOURNAL_REQUIRED');
        }
        $cursor = '';
        foreach (explode('/', substr($path, 1)) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \InvalidArgumentException('HISTORICAL_PRIVATE_JOURNAL_REQUIRED');
            }
            $cursor .= '/' . $segment;
            if (is_link($cursor)) throw new \InvalidArgumentException('HISTORICAL_PRIVATE_JOURNAL_REQUIRED');
        }
        $checkout = realpath($this->checkoutRoot); $public = realpath($this->publicRoot);
        foreach ([$checkout, $public] as $root) {
            if ($root !== false && ($path === $root || str_starts_with($path, $root . '/')
                || str_starts_with($root, $path . '/'))) {
                throw new \InvalidArgumentException('HISTORICAL_PRIVATE_JOURNAL_REQUIRED');
            }
        }
        if (!PrivateRuntimePathPolicy::allows($path,$this->runtimeRoot)) {
            throw new \InvalidArgumentException('HISTORICAL_PRIVATE_JOURNAL_REQUIRED');
        }
        if (file_exists($path) && (!is_dir($path) || (fileperms($path) & 0777) !== 0700)) {
            throw new \InvalidArgumentException('HISTORICAL_PRIVATE_JOURNAL_REQUIRED');
        }
        if ($apply && !is_dir(dirname($path))) {
            throw new \InvalidArgumentException('HISTORICAL_JOURNAL_PARENT_REQUIRED');
        }
    }

    private function openPrivateFile(string $path, string $mode): mixed
    {
        $this->assertDirectoryPath(true);
        if (file_exists($path) || is_link($path)) $this->assertRegularPrivateFile($path);
        $old = umask(0077);
        try { $handle = fopen($path, $mode); } finally { umask($old); }
        if (!is_resource($handle)) throw new \RuntimeException('HISTORICAL_JOURNAL_OPEN_FAILED');
        $opened = fstat($handle); $actual = lstat($path);
        if (!is_array($opened) || !is_array($actual) || $opened['ino'] !== $actual['ino']
            || $opened['dev'] !== $actual['dev'] || ($opened['mode'] & 0777) !== 0600
            || is_link($path)) {
            fclose($handle); throw new \RuntimeException('HISTORICAL_JOURNAL_FILE_UNSAFE');
        }
        return $handle;
    }

    private function assertRegularPrivateFile(string $path): void
    {
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path) || (fileperms($path) & 0777) !== 0600) {
            throw new \InvalidArgumentException('HISTORICAL_PRIVATE_FILE_MODE_REQUIRED');
        }
    }

    private function syncDirectory(): void
    {
        $handle = fopen($this->journalDirectory, 'r');
        if (!is_resource($handle)) throw new \RuntimeException('HISTORICAL_JOURNAL_DIRECTORY_SYNC_FAILED');
        try { if (!fsync($handle)) throw new \RuntimeException('HISTORICAL_JOURNAL_DIRECTORY_SYNC_FAILED'); }
        finally { fclose($handle); }
    }

    private function requireLock(string $uuid): void
    {
        if (!isset($this->locks[$uuid])) throw new \RuntimeException('HISTORICAL_JOURNAL_CASE_LOCK_REQUIRED');
    }

    private static function claim(array $claim): string
    {
        $uuid = $claim['uuid'] ?? null;
        if (!is_string($uuid)) throw new \InvalidArgumentException('HISTORICAL_JOURNAL_CLAIM_INVALID');
        self::uuid($uuid);
        if (preg_match('/^[a-f0-9]{32}$/D', (string) ($claim['token'] ?? '')) !== 1
            || !is_int($claim['attempt'] ?? null) || $claim['attempt'] < 1) {
            throw new \InvalidArgumentException('HISTORICAL_JOURNAL_CLAIM_INVALID');
        }
        return $uuid;
    }

    private static function uuid(string $uuid): void
    {
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw new \InvalidArgumentException('HISTORICAL_JOURNAL_UUID_INVALID');
        }
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function digest(array $value): string { return hash('sha256', self::json($value)); }
}
