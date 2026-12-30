<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc107EnrollmentMutex.php');
require_once PrismaWebLayout::path('inc/Uc107ConfirmationTokenV2.php');

/**
 * Durable receipt for ONE browser capability. No PII or raw request secret stored.
 * All methods run under the academic mutex on this same WEB connection.
 */
final class Uc107EnrollmentReceipt
{
    private string $requestHash;
    private string $payloadHash;
    private string $academicKey;
    /** Immutable selected WEB schema used for the academic mutex key. */
    private string $database;
    private array $identity;
    private int $enrollmentId = 0;
    private bool $startedHere = false;

    public function __construct(
        private mysqli $db,
        string $database,
        array $identity,
        private string $channel,
        array $request
    ) {
        if (!in_array($channel, ['CURS', 'USOC', 'TALLER', 'PACK', 'GRUP'], true)) {
            throw new InvalidArgumentException('UC107_INVALID_CHANNEL');
        }
        $secret = $request['requestToken'] ?? null;
        if (!is_string($secret) || preg_match('/^[a-f0-9]{64}$/D', $secret) !== 1) {
            throw new InvalidArgumentException('UC107_REQUEST_CAPABILITY_REQUIRED');
        }
        $key = Uc107EnrollmentMutex::normalize($identity);
        $this->identity = [
            'dni' => (string) $identity['dni'], 'curs' => (string) $identity['curs'],
            'any' => $key['any'], 'mes' => (string) $identity['mes'],
        ];
        $this->academicKey = Uc107EnrollmentMutex::lockName($key, $database);
        $this->database = $database;
        $this->requestHash = hash('sha256', $secret);
        unset($request['requestToken']);
        if (count($request) > 80) throw new InvalidArgumentException('UC107_INVALID_PAYLOAD');
        foreach ($request as $field => $value) {
            if (!is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException('UC107_INVALID_PAYLOAD');
            }
            $request[$field] = str_replace(["\r\n", "\r"], "\n", (string) $value);
        }
        ksort($request, SORT_STRING);
        $json = json_encode([$channel, $request], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 131072) throw new InvalidArgumentException('UC107_INVALID_PAYLOAD');
        $this->payloadHash = hash('sha256', $json);
    }

    /** New attempt => null; proven original retry => original confirmation token. */
    public function begin(string $encryptionKey): ?string
    {
        $this->assertDurableJournalContext();
        $this->assertAcademicMutexOwned();
        $individual = in_array($this->channel, ['CURS', 'USOC', 'TALLER'], true);
        $existing = $this->rows(
            'SELECT ACADEMIC_KEY,PAYLOAD_HASH,CHANNEL,STATUS,IDPAG,ID_INSC,RETURN_TOKEN ' .
            'FROM uc107_enrollment_receipt WHERE REQUEST_HASH=?',
            's', [$this->requestHash], ['academic','payload','channel','status','idpag','id','token']
        );
        if ($existing !== []) {
            $attempt = $existing[0];
            if (!hash_equals((string) $attempt['academic'], $this->academicKey)
                || !hash_equals((string) $attempt['payload'], $this->payloadHash)
                || $attempt['channel'] !== $this->channel) {
                throw new RuntimeException('UC107_REQUEST_PAYLOAD_CONFLICT');
            }
            if ($attempt['status'] === 'RECONCILED_ABORTED') {
                throw new RuntimeException('UC107_RECONCILED_REQUEST_RETIRED');
            }
            // PACK/GRUP confirmations belong exclusively to their product
            // replay journal. An individual component receipt is never an
            // authorization to mint a COURSE V2 token, even if a caller
            // accidentally supplies a valid master key instead of ''.
            // Preserve all existing durable evidence for manual reconciliation.
            if (!$individual) {
                throw new RuntimeException('UC107_BATCH_REVIEW_REQUIRED');
            }
            $idpag = (int) $attempt['idpag'];
            $allRows = $idpag > 0 ? $this->rows(
                'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2', 'i', [$idpag], ['id']
            ) : [];
            // Replays must recheck the entire active academic key, not only
            // rows using the receipt's IDPAG. Otherwise an unguarded legacy
            // writer could create another 0/1 enrollment on a different IDPAG
            // while we would still return a seemingly valid original token.
            $matches = count($allRows) === 1 ? $this->matching(null) : [];
            if (count($matches) !== 1 || $idpag <= 0
                || (int) ($matches[0]['idpag'] ?? 0) !== $idpag
                || (int) ($allRows[0]['id'] ?? 0) !== (int) ($matches[0]['id'] ?? 0)) {
                // No row or competing row never proves SMTP was not sent.
                // Reconcile explicitly; no new token, IDPAG or email.
                throw new RuntimeException('UC107_ATTEMPT_REVIEW_REQUIRED');
            }
            $this->enrollmentId = (int) $matches[0]['id'];
            if ($attempt['id'] !== null && (int) $attempt['id'] !== $this->enrollmentId) {
                throw new RuntimeException('UC107_ATTEMPT_REVIEW_REQUIRED');
            }
            if ($attempt['status'] === 'COMMITTED' && is_string($attempt['token']) && $attempt['token'] !== '') {
                self::assertReceiptToken($attempt['token'], $this->enrollmentId, $encryptionKey, $this->channel);
                $this->assertAcademicMutexOwned();
                return $attempt['token'];
            }
            // Crash after durable enrollment but before receipt acknowledgement.
            $this->assertAcademicMutexOwned();
            $token = self::confirmationToken($this->enrollmentId, $encryptionKey, $this->channel);
            $this->saveReceipt($idpag, $this->enrollmentId, $token);
            return $token;
        }
        return null;
    }

    /** Claim only AFTER admission/price guards, immediately before reserving IDPAG. */
    public function start(): void
    {
        // Product batches MUST create all member STARTED claims through the
        // single atomic INSERT in startBatch(). A stand-alone component claim
        // could survive while another participant fails, before any IDPAG.
        if ($this->channel === 'PACK' || $this->channel === 'GRUP') {
            throw new RuntimeException('UC107_BATCH_ATOMIC_CLAIM_REQUIRED');
        }
        // begin() normally performed this earlier; a direct call must never
        // create a durable STARTED claim without WEB/UC106 journal preflight.
        $this->assertDurableJournalContext();
        $this->assertStartAllowed();
        if ($this->db instanceof WebDevEnrollmentScopedMysqli) {
            $this->db->preflightCompanions(true);
        }
        $this->write(
            "INSERT INTO uc107_enrollment_receipt (REQUEST_HASH,ACADEMIC_KEY,PAYLOAD_HASH,CHANNEL,STATUS) VALUES (?,?,?,?,'STARTED')",
            'ssss', [$this->requestHash, $this->academicKey, $this->payloadHash, $this->channel]
        );
        $this->startedHere = true;
    }

    /**
     * Only the live process that created this claim can prove that it failed
     * before external effects. Historical rows always require reconciliation.
     * Never recycle an IDPAG or erase the UC106 operational journal.
     */
    public function retireBeforeEffects(): bool
    {
        if (!$this->startedHere || $this->database !== 'web_dev'
            || getenv('SIF_ENV') !== 'development'
            || !in_array($this->channel, ['CURS', 'USOC'], true)) return false;
        $this->assertDurableJournalContext();
        $this->assertAcademicMutexOwned();
        if ($this->matching(null) !== []) return false;
        $rows = $this->rows(
            "SELECT IDPAG,STATUS FROM uc107_enrollment_receipt WHERE REQUEST_HASH=? AND ACADEMIC_KEY=? "
            . "AND PAYLOAD_HASH=? AND CHANNEL=? AND ID_INSC IS NULL AND RETURN_TOKEN IS NULL "
            . "AND RESOLUTION_JSON IS NULL",
            'ssss', [$this->requestHash, $this->academicKey, $this->payloadHash, $this->channel],
            ['idpag','status']
        );
        if (count($rows) !== 1) return false;
        $idpag = (int)$rows[0]['idpag'];
        $status = $rows[0]['status'];
        if (!(($status === 'STARTED' && $rows[0]['idpag'] === null)
            || ($status === 'ID_RESERVED' && $idpag > 0))) return false;
        if ($idpag > 0 && $this->rows('SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 1',
            'i', [$idpag], ['id']) !== []) return false;
        if ($this->rows("SELECT REQUEST_HASH FROM uc107_enrollment_receipt WHERE REQUEST_HASH<>? "
            . "AND ((ACADEMIC_KEY=? AND STATUS<>'RECONCILED_ABORTED') OR (IDPAG=? AND IDPAG>0)) LIMIT 1",
            'ssi', [$this->requestHash, $this->academicKey, $idpag], ['hash']) !== []) return false;
        $this->assertAcademicMutexOwned();
        $this->write(
            "UPDATE uc107_enrollment_receipt SET STATUS='RECONCILED_ABORTED',UPDATED_AT=CURRENT_TIMESTAMP(6), "
            . "RESOLUTION_JSON=JSON_OBJECT('actor',CURRENT_USER(),'action','ABORT_WITHOUT_ENROLLMENT',"
            . "'reason','UC107_RUNTIME_BEFORE_EFFECTS','at_utc',UTC_TIMESTAMP(6)) "
            . "WHERE REQUEST_HASH=? AND ACADEMIC_KEY=? AND PAYLOAD_HASH=? AND CHANNEL=? AND STATUS=? "
            . "AND COALESCE(IDPAG,0)=? AND ID_INSC IS NULL AND RETURN_TOKEN IS NULL AND RESOLUTION_JSON IS NULL",
            'sssssi', [$this->requestHash, $this->academicKey, $this->payloadHash, $this->channel, $status, $idpag]
        );
        $this->startedHere = false;
        return true;
    }

    /**
     * One InnoDB statement makes all PACK/GRUP STARTED claims durable together.
     * If any member fails, MySQL rolls back the entire INSERT statement:
     * no orphan STARTED claims before IDPAG, SMTP or the enrollment transaction.
     * The caller must hold every academic lock on this same WEB connection.
     * This method NEVER commits a caller's business transaction.
     *
     * @param list<self> $receipts
     */
    public static function startBatch(mysqli $db, array $receipts): void
    {
        $count = count($receipts);
        if ($count < 1 || $count > 500) {
            throw new InvalidArgumentException('UC107_INVALID_BATCH_RECEIPT');
        }
        // Enforce the same autocommit/InnoDB prerequisites even when a future
        // caller invokes startBatch() directly without first calling begin().
        // The first receipt is on the SAME mysqli connection and channel;
        // begin('') is read-only for a new PACK/GRUP component, and an
        // existing claim is explicitly refused by the product replay guard.
        $first = $receipts[0] ?? null;
        if (!($first instanceof self) || $first->db !== $db
            || !in_array($first->channel, ['PACK','GRUP'], true)) {
            throw new RuntimeException('UC107_INVALID_BATCH_RECEIPT');
        }
        if ($first->begin('') !== null) {
            throw new RuntimeException('UC107_BATCH_REVIEW_REQUIRED');
        }
        $seen = [];
        $channel = null;
        $parameters = [];
        foreach ($receipts as $receipt) {
            if (!($receipt instanceof self) || $receipt->db !== $db
                || $receipt->database !== $first->database
                || !hash_equals($first->payloadHash, $receipt->payloadHash)
                || !in_array($receipt->channel, ['PACK', 'GRUP'], true)
                || ($channel !== null && $channel !== $receipt->channel)
                || isset($seen[$receipt->academicKey])) {
                throw new RuntimeException('UC107_INVALID_BATCH_RECEIPT');
            }
            $seen[$receipt->academicKey] = true;
            $channel = $receipt->channel;
            // Full preflight for ALL components before the single INSERT.
            $receipt->assertStartAllowed();
            array_push($parameters, $receipt->requestHash, $receipt->academicKey,
                $receipt->payloadHash, $receipt->channel);
        }
        $tuple = "(?,?,?,?,'STARTED')";
        if ($db instanceof WebDevEnrollmentScopedMysqli) {
            $db->preflightCompanions(false);
        }
        $sql = 'INSERT INTO uc107_enrollment_receipt ' .
            '(REQUEST_HASH,ACADEMIC_KEY,PAYLOAD_HASH,CHANNEL,STATUS) VALUES ' .
            implode(',', array_fill(0, $count, $tuple));
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('UC107_JOURNAL_PREPARE_FAILED');
        try {
            $types = str_repeat('ssss', $count);
            if (!$stmt->bind_param($types, ...$parameters)
                || !$stmt->execute() || $stmt->affected_rows !== $count) {
                throw new RuntimeException('UC107_JOURNAL_WRITE_FAILED');
            }
        } finally { $stmt->close(); }
    }

    /** Batch preflight checks every component before creating its first claim. */
    public function assertStartAllowed(): void
    {
        $this->assertSelectedDatabase();
        $this->assertAcademicMutexOwned();
        if ($this->matching(null) !== []) {
            throw new RuntimeException('UC107_EXISTING_ACTIVE_ENROLLMENT');
        }
        $pending = $this->rows(
            "SELECT REQUEST_HASH FROM uc107_enrollment_receipt WHERE ACADEMIC_KEY=? AND STATUS NOT IN ('COMMITTED','RECONCILED_ABORTED') LIMIT 1",
            's', [$this->academicKey], ['request']
        );
        if ($pending !== []) throw new RuntimeException('UC107_ATTEMPT_REVIEW_REQUIRED');
    }

    /** MUST precede all SMTP and the business BEGIN. */
    public function recordIdpag(int $idpag): void
    {
        $this->assertSelectedDatabase();
        $this->assertAcademicMutexOwned();
        // This checkpoint MUST be durable before SMTP and business BEGIN.
        // A switched-off autocommit here would let rollback erase IDPAG proof.
        $this->assertAutocommit();
        if ($idpag <= 0) throw new RuntimeException('UC107_INVALID_IDPAG');
        $this->write(
            "UPDATE uc107_enrollment_receipt SET IDPAG=?,STATUS='ID_RESERVED',UPDATED_AT=CURRENT_TIMESTAMP(6) " .
            "WHERE REQUEST_HASH=? AND STATUS='STARTED' AND IDPAG IS NULL",
            'is', [$idpag, $this->requestHash]
        );
    }

    /** Same transaction as enrollment + any promotion/USOC snapshot. */
    public function complete(int $idpag, int $id, string $encryptionKey): string
    {
        $this->assertSelectedDatabase();
        $this->assertAcademicMutexOwned();
        if (!in_array($this->channel, ['CURS','USOC','TALLER'], true)) {
            throw new RuntimeException('UC107_BATCH_COMPONENT_TOKEN_FORBIDDEN');
        }
        if ($id <= 0 || $idpag <= 0) throw new RuntimeException('UC107_INVALID_RECEIPT');
        // A real inserted ID must belong to THIS academic identity and
        // reserved IDPAG, not merely be any positive lastInsertId.
        $this->assertExactEnrollment($idpag, $id);
        $token = self::confirmationToken($id, $encryptionKey, $this->channel);
        $this->saveReceipt($idpag, $id, $token);
        $this->enrollmentId = $id;
        return $token;
    }

    /** A batch keeps its original product token; do not mint component handoffs. */
    public function completeComponent(int $idpag, int $id): void
    {
        $this->assertSelectedDatabase();
        $this->assertAcademicMutexOwned();
        if (!in_array($this->channel, ['PACK','GRUP'], true)) {
            throw new RuntimeException('UC107_INDIVIDUAL_RECEIPT_REQUIRES_TOKEN');
        }
        if ($id <= 0 || $idpag <= 0) throw new RuntimeException('UC107_INVALID_RECEIPT');
        $this->assertExactEnrollment($idpag, $id);
        $this->saveReceipt($idpag, $id, null);
        $this->enrollmentId = $id;
    }

    public function enrollmentId(): int { return $this->enrollmentId; }

    private function saveReceipt(int $idpag, int $id, ?string $token): void
    {
        $this->write(
            "UPDATE uc107_enrollment_receipt SET ID_INSC=?,RETURN_TOKEN=?,STATUS='COMMITTED',UPDATED_AT=CURRENT_TIMESTAMP(6) " .
            "WHERE REQUEST_HASH=? AND IDPAG=? AND STATUS='ID_RESERVED'",
            'issi', [$id, $token, $this->requestHash, $idpag]
        );
    }

    /**
     * A receipt cannot be committed against an unrelated participant, changed
     * edition or IDPAG. This current locking read sees the row inserted by
     * the caller's ongoing WEB transaction on the SAME mysqli connection.
     * It is an identity precondition, not evidence of the later COMMIT.
     */
    private function assertExactEnrollment(int $idpag, int $id): void
    {
        // Check ALL active academic rows, not only rows on this IDPAG.
        // A second unguarded legacy writer with another IDPAG would still
        // violate UC107 and must not be disguised by a matching receipt.
        $rows = $this->matching(null);
        if (count($rows) !== 1 || (int) ($rows[0]['id'] ?? 0) !== $id
            || (int) ($rows[0]['idpag'] ?? 0) !== $idpag) {
            throw new RuntimeException('UC107_RECEIPT_ENROLLMENT_MISMATCH');
        }
    }

    private function matching(?int $idpag): array
    {
        $key = $this->identity;
        $sql = "SELECT ID,IDPAG FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=? " .
            "AND (`INSC CURS`='0' OR `INSC CURS`='1')";
        $values = [$key['dni'], $key['curs'], $key['any'], $key['mes']];
        $types = 'ssis';
        if ($idpag !== null) { $sql .= ' AND IDPAG=?'; $values[] = $idpag; $types .= 'i'; }
        return $this->rows($sql . ' LIMIT 2 FOR UPDATE', $types, $values, ['id','idpag']);
    }

    private static function confirmationToken(int $id, string $key, string $channel): string
    {
        // The confirmation token must bind IV, ciphertext and purpose.
        // V1 CBC (HMAC over ciphertext alone) is unsafe to promote to readers.
        return Uc107ConfirmationTokenV2::issue($id, $key, $channel === 'TALLER' ? 'TALLER' : 'COURSE');
    }

    private static function assertReceiptToken(string $token, int $id, string $key, string $channel): void
    {
        try {
            $decoded = Uc107ConfirmationTokenV2::decode($token, $key, $channel === 'TALLER' ? 'TALLER' : 'COURSE');
        } catch (Throwable $invalid) {
            throw new RuntimeException('UC107_RECEIPT_INTEGRITY_REQUIRED', 0, $invalid);
        }
        if ($decoded !== $id) {
            throw new RuntimeException('UC107_RECEIPT_INTEGRITY_REQUIRED');
        }
    }

    /**
     * The academic mutex is scoped to the actual selected WEB schema. A
     * receipt created with the right mysqli handle but the wrong schema name
     * must never read/write a different academic namespace.
     * SELECT DATABASE() uses exactly the receipt's write session.
     */
    /**
     * Called by both the normal read-first path and a direct STARTED claim.
     * InnoDB prerequisites are the same for both. PACK/GRUP still use the
     * product-only startBatch() path for atomic multi-member claims.
     */
    private function assertDurableJournalContext(): void
    {
        $this->assertSelectedDatabase();
        $this->assertAutocommit();
        // Individual writers also require the independent UC106 operational
        // journal. Refuse a missing/non-InnoDB journal BEFORE creating a
        // durable UC107 STARTED claim: the writer cannot safely continue.
        // PACK/GRUP retain their own product journals instead.
        $individual = in_array($this->channel, ['CURS', 'USOC', 'TALLER'], true);
        // All writers reserve IDPAG via an independent mysqli connection.
        // Refuse a missing/MyISAM allocator BEFORE creating STARTED claims;
        // otherwise no receipt can safely progress to ID_RESERVED.
        $tableList = "'inscripcions','uc107_enrollment_receipt','idpag_sequence'";
        if ($individual) $tableList .= ",'course_enrollment_attempt_journal'";
        $engines = $this->rows(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() " .
            "AND TABLE_NAME IN (" . $tableList . ")",
            '', [], ['name', 'engine']
        );
        if (count($engines) !== ($individual ? 4 : 3)) {
            throw new RuntimeException('UC107_JOURNAL_SCHEMA_REQUIRED');
        }
        foreach ($engines as $table) {
            if (strtoupper((string) $table['engine']) !== 'INNODB') {
                throw new RuntimeException('UC107_INNODB_REQUIRED');
            }
        }
        // One initialized singleton row is required by reserveIdPag().
        // Only a read-only existence flag is inspected, not any IDPAG value.
        $sequence = $this->rows(
            'SELECT EXISTS(SELECT 1 FROM idpag_sequence WHERE ID=1)',
            '', [], ['ready']
        );
        if (count($sequence) !== 1 || (int) ($sequence[0]['ready'] ?? 0) !== 1) {
            throw new RuntimeException('UC107_IDPAG_SEQUENCE_NOT_INITIALIZED');
        }
    }

    private function assertAutocommit(): void
    {
        $rows = $this->rows('SELECT @@autocommit', '', [], ['enabled']);
        if (count($rows) !== 1 || (int) ($rows[0]['enabled'] ?? 0) !== 1) {
            throw new RuntimeException('UC107_JOURNAL_REQUIRES_AUTOCOMMIT');
        }
    }

    /**
     * A correct schema name is not proof that THIS mysqli session owns
     * the GET_LOCK protecting the academic key. Callers must use the UC107
     * WriteScope/BatchScope, and a lost/foreign lock must fail closed before
     * any STARTED/ID_RESERVED/COMMITTED journal mutation or V2 replay.
     * This is the identical server-side proof used by the mutex store.
     */
    private function assertAcademicMutexOwned(): void
    {
        $rows = $this->rows(
            'SELECT COALESCE(IS_USED_LOCK(?), 0) = CONNECTION_ID()',
            's', [$this->academicKey], ['owned']
        );
        if (count($rows) !== 1 || (int) ($rows[0]['owned'] ?? 0) !== 1) {
            throw new RuntimeException('UC107_LOCK_OWNERSHIP_LOST');
        }
    }

    private function assertSelectedDatabase(): void
    {
        $rows = $this->rows('SELECT DATABASE()', '', [], ['schema']);
        if (count($rows) !== 1 || !is_string($rows[0]['schema'])
            || !hash_equals($this->database, $rows[0]['schema'])) {
            throw new RuntimeException('UC107_DATABASE_SCOPE_CHANGED');
        }
    }

    private function rows(string $sql, string $types, array $params, array $columns): array
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('UC107_JOURNAL_PREPARE_FAILED');
        try {
            if (($types !== '' && !$stmt->bind_param($types, ...$params)) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('UC107_JOURNAL_QUERY_FAILED');
            }
            $expectedRows = $stmt->num_rows;
            if (!is_int($expectedRows) || $expectedRows < 0) {
                throw new RuntimeException('UC107_JOURNAL_RESULT_FAILED');
            }
            $values = array_fill(0, count($columns), null);
            if (!$stmt->bind_result(...$values)) throw new RuntimeException('UC107_JOURNAL_RESULT_FAILED');
            $rows = [];
            while (($fetched = $stmt->fetch()) === true) {
                if ($stmt->errno !== 0) {
                    throw new RuntimeException('UC107_JOURNAL_FETCH_FAILED');
                }
                $row = [];
                foreach ($columns as $i => $column) $row[$column] = $values[$i];
                $rows[] = $row;
            }
            if ($fetched !== null || $stmt->errno !== 0 || count($rows) !== $expectedRows) {
                throw new RuntimeException('UC107_JOURNAL_FETCH_FAILED');
            }
            return $rows;
        } finally { $stmt->close(); }
    }

    private function write(string $sql, string $types, array $params): void
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false) throw new RuntimeException('UC107_JOURNAL_PREPARE_FAILED');
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('UC107_JOURNAL_WRITE_FAILED');
            }
        } finally { $stmt->close(); }
    }
}
