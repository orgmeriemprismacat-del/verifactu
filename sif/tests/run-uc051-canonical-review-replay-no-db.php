<?php
declare(strict_types=1);

/**
 * Offline regression of canonical late-authorization REVIEW -> exact signed replay.
 * Production review service is loaded unchanged; only PDO/journal/incidents are faked.
 * No bank signatures, HTTP, MySQL or settlement are claimed.
 */
namespace Prisma\Sif\Repository {
    final class RedsysSignedCallbackEvidenceRepository
    {
        public function markReview(\PDO $db, string $order, string $hash): void
        {
            if ($db->failMarker) {
                throw new \RuntimeException('Synthetic marker failure');
            }
            $db->reviewRequired = true;
        }
    }
    final class IncidentRepository
    {
        public function openDetailedWithJournal(\PDO $db, array $payload): void
        {
            $db->opened++;
            $db->incidents[$payload['idempotency_key']] = [
                'SOURCE_TYPE' => $payload['source_type'],
                'SOURCE_ID' => $payload['source_id'],
                'TIPUS_INCIDENCIA' => $payload['type'],
                'DETAILS' => $payload['message'],
                'ESTAT' => 'OPEN',
            ];
        }
    }
}

namespace {
    final class Uc051ReviewDb extends \PDO
    {
        public bool $reviewRequired = false;
        public bool $failMarker = false;
        public bool $failLookup = false;
        public int $opened = 0;
        public int $commits = 0;
        public array $queries = [];
        public array $incidents = [];
        public ?array $receipt = null;
        private bool $transaction = false;
        private bool $snapshotReview = false;

        public function __construct() {}
        public function inTransaction(): bool { return $this->transaction; }
        public function beginTransaction(): bool
        {
            $this->transaction = true;
            $this->snapshotReview = $this->reviewRequired;
            return true;
        }
        public function commit(): bool
        {
            $this->transaction = false;
            ++$this->commits;
            return true;
        }
        public function rollBack(): bool
        {
            $this->reviewRequired = $this->snapshotReview;
            $this->transaction = false;
            return true;
        }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            if (str_contains($query, 'FROM redsys_notifications')) {
                return new Uc051ReviewStatement($this, 'receipt');
            }
            if (str_contains($query, 'FROM errors_verifactu WHERE IDEMPOTENCY_KEY')) {
                return new Uc051ReviewStatement($this, 'incident');
            }
            throw new \RuntimeException('Unexpected SQL in UC-051 offline test');
        }
    }

    final class Uc051ReviewStatement extends \PDOStatement
    {
        private array $params = [];
        public function __construct(private Uc051ReviewDb $db, private string $kind) {}
        public function execute(?array $params = null): bool
        {
            if ($this->db->failLookup) throw new \RuntimeException('Synthetic lookup failure');
            $this->params = $params ?? [];
            $this->db->queries[] = [$this->kind, $this->params];
            return true;
        }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if ($this->kind === 'incident') {
                return $this->db->incidents[(string) ($this->params[0] ?? '')] ?? false;
            }
            return $this->params === [ORDER, ORDER] ? ($this->db->receipt ?? false) : false;
        }
    }

    require dirname(__DIR__) . '/src/Service/RedsysSignedCallbackReviewService.php';
    const ORDER = '051000000001';
    const HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    const ORIGINAL = 'INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:' . ORDER;
    const GENERIC = 'REDSYS_SIGNED_REVIEW|' . ORDER . '|' . 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    $service = new \Prisma\Sif\Service\RedsysSignedCallbackReviewService(
        new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository(),
        new \Prisma\Sif\Repository\IncidentRepository()
    );
    $passed = 0;
    $failed = 0;
    function check(string $name, bool $condition): void
    {
        global $passed, $failed;
        $condition ? $passed++ : $failed++;
        echo ($condition ? 'PASS ' : 'FAIL ') . $name . "\n";
    }
    function fixture(): Uc051ReviewDb
    {
        $db = new Uc051ReviewDb();
        $db->receipt = ['DS_ORDER' => ORDER, 'PAYLOAD_HASH' => HASH,
            'SIGNATURE_VALID' => 1, 'STATUS' => 'REVIEW', 'RESPONSE_CODE' => '0000'];
        $db->incidents[ORIGINAL] = [
            'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '123',
            'TIPUS_INCIDENCIA' => 'REDSYS_CALLBACK_LATE_AUTHORIZED',
            'DETAILS' => json_encode([
                'ds_order' => ORDER, 'source_type' => 'CURS', 'source_id' => '123',
                'uuid_intent' => 'synthetic-uuid', 'expires_at' => '2026-10-16 15:00:00',
            ], JSON_THROW_ON_ERROR),
            'ESTAT' => 'IN_REVIEW',
        ];
        return $db;
    }
    function quarantine(Uc051ReviewDb $db, string $reason = 'SIGNED_EVIDENCE_REVIEW_REQUIRED'): void
    {
        global $service;
        $service->quarantine($db, ORDER, HASH, $reason);
    }

    $db = fixture();
    $original = $db->incidents[ORIGINAL];
    quarantine($db);
    check('first exact replay preserves canonical incident only', count($db->incidents) === 1 && $db->opened === 0);
    check('quarantine committed independently', $db->reviewRequired && !$db->inTransaction() && $db->commits === 1);
    check('canonical incident reason/status unchanged', $db->incidents[ORIGINAL] === $original);
    quarantine($db);
    check('second exact replay still one incident, no settlement', count($db->incidents) === 1 && $db->opened === 0 && $db->commits === 2);

    $db = fixture(); $db->receipt['PAYLOAD_HASH'] = str_repeat('b', 64);
    quarantine($db);
    check('different signed hash cannot reuse canonical incident', count($db->incidents) === 2 && $db->opened === 1);
    $db = fixture(); $db->receipt['STATUS'] = 'VALIDATED';
    quarantine($db);
    check('non-review notification cannot reuse canonical incident', $db->opened === 1);
    $db = fixture(); $db->receipt['RESPONSE_CODE'] = '0190';
    quarantine($db);
    check('denied response cannot reuse authorized canonical incident', $db->opened === 1);
    $db = fixture(); $db->receipt['SIGNATURE_VALID'] = 0;
    quarantine($db);
    check('unverified notification cannot reuse canonical incident', $db->opened === 1);
    $db = fixture(); unset($db->incidents[ORIGINAL]);
    quarantine($db);
    check('missing canonical incident repairs with signed review', isset($db->incidents[GENERIC]) && $db->opened === 1);
    quarantine($db);
    check('repaired signed-review incident is idempotent', $db->opened === 1 && count($db->incidents) === 1);

    $db = fixture(); $db->incidents[ORIGINAL]['DETAILS'] = '{}';
    try { quarantine($db); $rejected = false; }
    catch (\RuntimeException $error) { $rejected = $error->getMessage() === 'REDSYS_CANONICAL_REVIEW_INCIDENT_IDENTITY_CONFLICT'; }
    check('canonical incident identity corruption fails closed', $rejected && $db->reviewRequired && $db->opened === 0);

    $db = fixture(); quarantine($db, 'LEGACY_SIGNING_KEY');
    check('retired key still creates separate signed review', isset($db->incidents[GENERIC]) && $db->opened === 1);
    $db = fixture(); $db->failLookup = true;
    try { quarantine($db); $rejected = false; }
    catch (\RuntimeException $error) { $rejected = true; }
    check('read failure fails closed after review commit', $rejected && $db->reviewRequired && $db->opened === 0);
    $db = fixture(); $db->failMarker = true;
    try { quarantine($db); $rejected = false; }
    catch (\RuntimeException $error) { $rejected = true; }
    check('marker failure rolls back and cannot create incident', $rejected && !$db->reviewRequired && $db->opened === 0);
    $db = fixture(); $db->beginTransaction();
    try { quarantine($db); $rejected = false; }
    catch (\RuntimeException $error) { $rejected = $error->getMessage() === 'REDSYS_REVIEW_REQUIRES_OWN_TRANSACTION'; }
    check('caller transaction rejected without mutation', $rejected && $db->inTransaction() && !$db->reviewRequired);
    $db->rollBack();

    echo "UC-051 canonical REVIEW replay: {$passed} passed, {$failed} failed\n";
    exit($failed > 0 ? 1 : 0);
}
