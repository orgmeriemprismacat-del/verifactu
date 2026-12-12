<?php
declare(strict_types=1);

/**
 * #2024 opt-in DEV adapter. Historical explanation only:
 * keep the original cancellation/change journal and its actor intact.
 * The DEV adapter remains disabled until audit schema and policy are approved.
 */
final class IntranetAcademicCorrectionCandidate
{
    private const KEYS = ['state', 'date', 'reason', 'who'];

    /** Pure planner. Neither field names nor SQL come from the request. */
    public static function plan(int $id, string $dni, array $expected, string $note): array
    {
        if ($id < 1 || $id > 2147483647 || !preg_match('~^[a-z0-9./ -]{1,32}$~iD', $dni)
            || trim($dni) === '' || count($expected) !== count(self::KEYS)
            || array_diff(self::KEYS, array_keys($expected))) {
            throw new RuntimeException('Dades de correcció invàlides', 422);
        }
        foreach ($expected as $value) {
            if ($value !== null && (!is_string($value) || strlen($value) > 16000
                || preg_match('//u', $value) !== 1)) {
                throw new RuntimeException('Valor històric no compatible', 422);
            }
        }
        // Original updInscCanviCurs writes C, updInscBaixaCurs writes X.
        // Do not infer a cancellation from D, a missing date, or a note alone.
        if (!in_array($expected['state'], ['C', 'X'], true)
            || !is_string($expected['date'])) {
            throw new RuntimeException('Cal una baixa o canvi ja registrat', 409);
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expected['date']);
        if (!$date || $date->format('Y-m-d H:i:s') !== $expected['date']
            || (int) $date->format('Y') < 1000) {
            throw new RuntimeException('Data històrica no vàlida', 409);
        }
        $note = trim($note);
        if ($note === '' || strlen($note) > 8000 || preg_match('//u', $note) !== 1
            || preg_match_all('/./us', $note) > 2000
            || strpbrk($note, '<>') !== false
            || preg_match('/[\x00-\x1F\x7F]/', $note) !== 0
            || str_contains($note, ' // ') || str_contains($note, '[RECTIFICACIÓ]')) {
            throw new RuntimeException('Text de correcció no admès', 422);
        }
        if (!function_exists('iconv')) throw new RuntimeException('Validació de caràcters no disponible', 503);
        $old = $expected['reason'];
        $new = ($old === null || $old === '' ? '' : $old . ' // ') . '[RECTIFICACIÓ] ' . $note;
        $encoded = @iconv('UTF-8', 'Windows-1252', $new);
        if (!is_string($encoded) || strlen($encoded) > 16000
            || @iconv('Windows-1252', 'UTF-8', $encoded) !== $new) {
            throw new RuntimeException('El text històric no es pot preservar sense pèrdua', 422);
        }
        return [
            'sql' => 'UPDATE inscripcions SET MOTIU_BAIXA = ? WHERE ID = ? AND BINARY CONVERT(DNI USING utf8mb4) = BINARY ?'
                . ' AND (BINARY CONVERT(`INSC CURS` USING utf8mb4) <=> BINARY ?)'
                . ' AND (DATA_BAIXA <=> ?)'
                . ' AND (BINARY CONVERT(MOTIU_BAIXA USING utf8mb4) <=> BINARY ?)'
                . ' AND (BINARY CONVERT(QUI_BAIXA USING utf8mb4) <=> BINARY ?)',
            'types' => 'sisssss',
            'params' => [$new, $id, $dni, $expected['state'], $expected['date'], $old, $expected['who']],
            'old' => $old, 'new' => $new, 'note' => $note,
        ];
    }

    /**
     * Read-only evidence for a PENDING intent. A matching snapshot is not
     * proof of causation (legacy writers do not share the advisory lock).
     * Caller must derive ID/DNI from an authorized enrollment, enforce
     * DEV/POST/READ+WRITE/CSRF/same-origin and never expose journal text.
     * The evidence inspector is not exposed by a route.
     */
    public static function pendingEvidenceQuery(int $id, string $dni, string $operation): array
    {
        if ($id < 1 || $id > 2147483647 || !preg_match('~^[a-z0-9./ -]{1,32}$~iD', $dni)
            || trim($dni) === '' || !preg_match('/^[0-9a-f]{32}$/D', $operation)) {
            throw new RuntimeException('Identificadors de conciliació invàlids', 422);
        }
        // Only a classification leaves the database, never the reason, actor
        // or DNI. NULL and byte comparisons match the original write CAS.
        $sql = "SELECT CASE"
            . " WHEN i.ID IS NULL THEN 'MISSING_OR_IDENTITY_MISMATCH'"
            . " WHEN NOT ((BINARY CONVERT(i.`INSC CURS` USING utf8mb4) <=> BINARY a.expected_state)"
            . " AND (i.DATA_BAIXA <=> a.expected_date)"
            . " AND (BINARY CONVERT(i.QUI_BAIXA USING utf8mb4) <=> BINARY a.expected_who)) THEN 'CONTEXT_CHANGED'"
            . " WHEN (BINARY a.old_reason <=> BINARY a.new_reason) THEN 'AMBIGUOUS_INTENT'"
            . " WHEN (BINARY CONVERT(i.MOTIU_BAIXA USING utf8mb4) <=> BINARY a.new_reason) THEN 'MATCH_NEW'"
            . " WHEN (BINARY CONVERT(i.MOTIU_BAIXA USING utf8mb4) <=> BINARY a.old_reason) THEN 'MATCH_OLD'"
            . " ELSE 'DIVERGED' END AS evidence"
            . " FROM intra_academic_correction_audit a"
            . " LEFT JOIN inscripcions i ON i.ID = a.enrollment_id AND BINARY CONVERT(i.DNI USING utf8mb4) = BINARY ?"
            . " WHERE a.operation_id = ? AND a.enrollment_id = ? AND a.identity_mac = ? AND a.outcome = 'PENDING'";
        return ['sql' => $sql, 'types' => 'ssis', 'params' => [$dni, $operation, $id, self::identityMac($id, $dni)]];
    }

    /**
     * Inspect a single intent without changing or resolving it. Missing and
     * inaccessible rows are not distinguishable to the caller. A subsequent
     * operator decision needs fresh evidence; this is only a point-in-time read.
     */
    public static function inspectPending(int $id, string $dni, string $operation): string
    {
        $query = self::pendingEvidenceQuery($id, $dni, $operation);
        $legacy = new LegacyConnexioWeb();
        $db = null;
        try {
            $legacy->connectarBD();
            $db = $legacy->connexio;
            if (!$db instanceof mysqli || !$db->set_charset('utf8mb4')) {
                throw new RuntimeException('Conciliació no disponible', 503);
            }
            $stmt = self::statement($db, $query['sql'], $query['types'], $query['params']);
            try {
                if (!$stmt->store_result()) throw new RuntimeException('Conciliació no disponible', 503);
                if ($stmt->num_rows === 0) throw new RuntimeException('Intenció pendent no disponible', 404);
                if ($stmt->num_rows !== 1 || !$stmt->bind_result($evidence) || $stmt->fetch() !== true
                    || !in_array($evidence, ['MISSING_OR_IDENTITY_MISMATCH', 'CONTEXT_CHANGED',
                        'AMBIGUOUS_INTENT', 'MATCH_NEW', 'MATCH_OLD', 'DIVERGED'], true)) {
                    throw new RuntimeException('Conciliació no disponible', 503);
                }
                return $evidence;
            } finally { $stmt->close(); }
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException && !$e instanceof mysqli_sql_exception && $e->getCode() === 404) throw $e;
            throw new RuntimeException('Conciliació no disponible', 503);
        } finally {
            if ($db instanceof mysqli) $legacy->desconectarBD();
        }
    }

    /** Opt-in only after the proposed audit schema and QA are approved. */
    public static function enabled(): bool
    {
        return getenv('INTRA_DEV_ACADEMIC_CORRECTION_ENABLED') === '1';
    }

    /** Exact snapshot, not formatted values from the HTML. */
    public static function snapshot(int $id, string $dni): array
    {
        if ($id < 1 || $id > 2147483647 || !preg_match('~^[a-z0-9./ -]{1,32}$~iD', $dni)
            || trim($dni) === '') throw new RuntimeException('Identificadors invàlids', 422);
        self::identityMac($id, $dni); // fail closed if the audit identity key is absent
        $legacy = new LegacyConnexioWeb();
        $db = null;
        try {
            $legacy->connectarBD();
            $db = $legacy->connexio;
            if (!$db instanceof mysqli || !$db->set_charset('utf8mb4')) {
                throw new RuntimeException('Correcció no disponible', 503);
            }
            $engine = self::scalar($db, 'SELECT ENGINE FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', 's', ['intra_academic_correction_audit']);
            if (strtoupper((string) $engine) !== 'INNODB') {
                throw new RuntimeException('Auditoria durable no disponible', 503);
            }
            if ((int) self::scalar($db, "SELECT COUNT(*) FROM intra_academic_correction_audit"
                . " WHERE enrollment_id = ? AND outcome = 'PENDING'", 'i', [$id]) !== 0) {
                throw new RuntimeException('Hi ha una correcció pendent de conciliació', 409);
            }
            $stmt = self::statement($db, 'SELECT `INSC CURS`, DATA_BAIXA, MOTIU_BAIXA, QUI_BAIXA'
                . ' FROM inscripcions WHERE ID = ? AND BINARY CONVERT(DNI USING utf8mb4) = BINARY ? LIMIT 2', 'is', [$id, $dni]);
            try {
                if (!$stmt->store_result() || $stmt->num_rows !== 1
                    || !$stmt->bind_result($state, $date, $reason, $who) || $stmt->fetch() !== true) {
                    throw new RuntimeException('Matrícula no disponible', 409);
                }
                $expected = ['state' => $state, 'date' => $date, 'reason' => $reason, 'who' => $who];
                // Reject unsupported historical values without silently truncating.
                self::plan($id, $dni, $expected, 'a');
                return $expected;
            } finally { $stmt->close(); }
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException && !$e instanceof mysqli_sql_exception
                && in_array($e->getCode(), [409, 422], true)) throw $e;
            throw new RuntimeException('Correcció no disponible', 503);
        } finally {
            if ($db instanceof mysqli) $legacy->desconectarBD();
        }
    }

    /** A keyed pseudonym binds the operation to the exact enrolled identity.
     * Never store or log the raw document, and never use a guessable plain hash.
     * Provision a stable 32-byte random key in the private DEV environment.
     */
    private static function identityMac(int $id, string $dni): string
    {
        $key = getenv('INTRA_DEV_ACADEMIC_CORRECTION_AUDIT_KEY');
        if (!is_string($key) || !preg_match('/^[0-9a-f]{64}$/Di', $key)) {
            throw new RuntimeException('Clau d’auditoria no disponible', 503);
        }
        return hash_hmac('sha256', "academic-correction:v1:" . $id . ":" . $dni, hex2bin($key));
    }

    /** Separate opt-in operator allowlist, not a new general WRITE privilege. */
    public static function canReview(string $actor): bool
    {
        if (!self::enabled() || $actor === '' || strlen($actor) > 191
            || preg_match('//u', $actor) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $actor) !== 0) return false;
        $raw = getenv('INTRA_DEV_ACADEMIC_CORRECTION_REVIEWERS');
        if (!is_string($raw) || strlen($raw) > 8192) return false;
        $allowed = json_decode($raw, true);
        if (!is_array($allowed) || !array_is_list($allowed)) return false;
        foreach ($allowed as $item) {
            if (!is_string($item) || $item === '' || strlen($item) > 191) return false;
        }
        return in_array($actor, $allowed, true);
    }

    /** Return only the opaque operation identifier and its current evidence.
     * A pending intent for a different identity is never disclosed here.
     */
    public static function findPending(int $id, string $dni, string $actor): ?array
    {
        if (!self::canReview($actor)) throw new RuntimeException('Sense permís de conciliació', 403);
        if ($id < 1 || $id > 2147483647 || !preg_match('~^[a-z0-9./ -]{1,32}$~iD', $dni)
            || trim($dni) === '') throw new RuntimeException('Identificadors invàlids', 422);
        $mac = self::identityMac($id, $dni);
        $legacy = new LegacyConnexioWeb();
        $db = null;
        try {
            $legacy->connectarBD();
            $db = $legacy->connexio;
            if (!$db instanceof mysqli || !$db->set_charset('utf8mb4')) {
                throw new RuntimeException('Conciliació no disponible', 503);
            }
            $stmt = self::statement($db, "SELECT operation_id FROM intra_academic_correction_audit"
                . " WHERE enrollment_id = ? AND identity_mac = ? AND outcome = 'PENDING' LIMIT 2", 'is', [$id, $mac]);
            try {
                if (!$stmt->store_result()) throw new RuntimeException('Conciliació no disponible', 503);
                if ($stmt->num_rows === 0) return null;
                if ($stmt->num_rows !== 1 || !$stmt->bind_result($operation) || $stmt->fetch() !== true
                    || !is_string($operation)) {
                    throw new RuntimeException('Conciliació no inequívoca', 409);
                }
            } finally { $stmt->close(); }
            $query = self::pendingEvidenceQuery($id, $dni, $operation);
            $evidence = self::scalar($db, $query['sql'], $query['types'], $query['params']);
            if (!in_array($evidence, ['MISSING_OR_IDENTITY_MISMATCH', 'CONTEXT_CHANGED',
                'AMBIGUOUS_INTENT', 'MATCH_NEW', 'MATCH_OLD', 'DIVERGED'], true)) {
                throw new RuntimeException('Conciliació no disponible', 503);
            }
            return ['operation' => $operation, 'evidence' => $evidence];
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException && !$e instanceof mysqli_sql_exception && $e->getCode() === 409) throw $e;
            throw new RuntimeException('Conciliació no disponible', 503);
        } finally {
            if ($db instanceof mysqli) $legacy->desconectarBD();
        }
    }

    /** Administrative review, NOT proof of which process wrote the legacy row.
     * The independent evidence reference must identify a privately retained
     * operational record, not contain a DNI, reason or free-text personal data.
     * Divergent or ambiguous cases are deliberately not resolved here.
     */
    public static function reviewPlan(int $id, string $dni, string $operation, string $actor,
        string $evidence, string $reference): array
    {
        $query = self::pendingEvidenceQuery($id, $dni, $operation);
        if (!in_array($evidence, ['MATCH_NEW', 'MATCH_OLD'], true)
            || !preg_match('~^[A-Za-z0-9][A-Za-z0-9._:/-]{2,119}$~D', $reference)) {
            throw new RuntimeException('Cal una evidència independent de conciliació', 422);
        }
        if (!self::canReview($actor)) throw new RuntimeException('Sense permís de conciliació', 403);
        // Re-evaluate the entire context and matching old/new value in the
        // actual audit UPDATE; no write to inscripcions, no repeated append.
        $target = $evidence === 'MATCH_NEW' ? 'a.new_reason' : 'a.old_reason';
        $sql = "UPDATE intra_academic_correction_audit a"
            . " INNER JOIN inscripcions i ON i.ID = a.enrollment_id AND BINARY CONVERT(i.DNI USING utf8mb4) = BINARY ?"
            . " SET a.outcome = 'REVIEWED', a.reviewed_by = ?, a.review_evidence = ?,"
            . " a.review_reference = ?, a.resolved_at = UTC_TIMESTAMP(6)"
            . " WHERE a.operation_id = ? AND a.enrollment_id = ? AND a.identity_mac = ? AND a.outcome = 'PENDING'"
            . " AND (BINARY CONVERT(i.`INSC CURS` USING utf8mb4) <=> BINARY a.expected_state)"
            . " AND (i.DATA_BAIXA <=> a.expected_date)"
            . " AND (BINARY CONVERT(i.QUI_BAIXA USING utf8mb4) <=> BINARY a.expected_who)"
            . " AND NOT (BINARY a.old_reason <=> BINARY a.new_reason)"
            . " AND (BINARY CONVERT(i.MOTIU_BAIXA USING utf8mb4) <=> BINARY " . $target . ")";
        return ['sql' => $sql, 'types' => 'sssssis',
            'params' => [$dni, $actor, $evidence, $reference, $operation, $id, $query['params'][3]]];
    }

    /** Only for a caller with verified DEV session, READ+WRITE and CSRF.
     * The same per-enrollment lock serializes review and the correction writer.
     * REVIEWED records the operator's attestation, not automatic APPLIED.
     */
    public static function reviewPending(int $id, string $dni, string $operation, string $actor,
        string $evidence, string $reference): void
    {
        $plan = self::reviewPlan($id, $dni, $operation, $actor, $evidence, $reference);
        $legacy = new LegacyConnexioWeb();
        $db = null;
        $lock = 'intra-acad-correction:' . $id;
        $locked = false;
        try {
            $legacy->connectarBD();
            $db = $legacy->connexio;
            if (!$db instanceof mysqli || !$db->set_charset('utf8mb4') || !$db->autocommit(true)) {
                throw new RuntimeException('Conciliació no disponible', 503);
            }
            $engine = self::scalar($db, 'SELECT ENGINE FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', 's', ['intra_academic_correction_audit']);
            if (strtoupper((string) $engine) !== 'INNODB') throw new RuntimeException('Auditoria no disponible', 503);
            if ((int) self::scalar($db, 'SELECT GET_LOCK(?, 0)', 's', [$lock]) !== 1) {
                throw new RuntimeException('Correcció concurrent', 409);
            }
            $locked = true;
            $stmt = self::statement($db, $plan['sql'], $plan['types'], $plan['params']);
            try {
                if ($stmt->affected_rows !== 1) throw new RuntimeException('L’evidència ha canviat o ja s’ha revisat', 409);
            } finally { $stmt->close(); }
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException && !$e instanceof mysqli_sql_exception && $e->getCode() === 409) throw $e;
            throw new RuntimeException('Revisió no confirmada; consulta l’auditoria abans de repetir', 503);
        } finally {
            if ($locked) {
                try { self::scalar($db, 'SELECT RELEASE_LOCK(?)', 's', [$lock]); } catch (Throwable $ignored) {}
            }
            if ($db instanceof mysqli) $legacy->desconectarBD();
        }
    }

    private static function statement(mysqli $db, string $sql, string $types, array $params): mysqli_stmt
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Correcció no disponible', 503);
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute()) {
                throw new RuntimeException('Correcció no disponible', 503);
            }
            return $stmt;
        } catch (Throwable $e) {
            $stmt->close();
            throw $e;
        }
    }

    private static function scalar(mysqli $db, string $sql, string $types, array $params): mixed
    {
        $stmt = self::statement($db, $sql, $types, $params);
        try {
            if (!$stmt->store_result() || $stmt->num_rows !== 1
                || !$stmt->bind_result($value) || $stmt->fetch() !== true) {
                throw new RuntimeException('Correcció no disponible', 503);
            }
            return $value;
        } finally { $stmt->close(); }
    }

    /**
     * Candidate persistence protocol for legacy MyISAM enrollment plus InnoDB
     * journal. An intent must commit before any enrollment mutation. A crash
     * can leave PENDING, never a falsely completed audit; do not retry an
     * unresolved enrollment automatically. Not a cross-engine transaction.
     *
     * Caller MUST enforce DEV, POST, READ+WRITE, CSRF, same origin, session,
     * and derive actor from that session; the DEV adapter is opt-in.
     */
    public static function save(int $id, string $dni, string $actor, array $expected, string $note): string
    {
        $plan = self::plan($id, $dni, $expected, $note);
        $identity = self::identityMac($id, $dni);
        if ($actor === '' || strlen($actor) > 191 || preg_match('//u', $actor) !== 1
            || preg_match('/[\x00-\x1F\x7F]/', $actor) !== 0) {
            throw new RuntimeException('Actor de sessió no vàlid', 403);
        }
        $legacy = new LegacyConnexioWeb();
        $db = null;
        $lock = 'intra-acad-correction:' . $id;
        $locked = false;
        try {
            $legacy->connectarBD();
            $db = $legacy->connexio;
            if (!$db instanceof mysqli || !$db->set_charset('utf8mb4') || !$db->autocommit(true)
                || !$db->query("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_ALL_TABLES')")) {
                throw new RuntimeException('Correcció no disponible', 503);
            }
            $engine = self::scalar($db, 'SELECT ENGINE FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', 's', ['intra_academic_correction_audit']);
            if (strtoupper((string) $engine) !== 'INNODB') {
                throw new RuntimeException('Auditoria durable no disponible', 503);
            }
            if ((int) self::scalar($db, 'SELECT GET_LOCK(?, 0)', 's', [$lock]) !== 1) {
                throw new RuntimeException('Correcció concurrent', 409);
            }
            $locked = true;
            if ((int) self::scalar($db, "SELECT COUNT(*) FROM intra_academic_correction_audit"
                . " WHERE enrollment_id = ? AND outcome = 'PENDING'", 'i', [$id]) !== 0) {
                throw new RuntimeException('Hi ha una correcció pendent de conciliació', 409);
            }
            // Check the entire expected snapshot before journaling it as
            // historical data. The subsequent UPDATE still checks it again.
            $where = strstr($plan['sql'], ' WHERE ');
            if ($where === false) throw new RuntimeException('Correcció no disponible', 503);
            $count = self::scalar($db, 'SELECT COUNT(*) FROM inscripcions' . $where,
                substr($plan['types'], 1), array_slice($plan['params'], 1));
            if ((int) $count !== 1) throw new RuntimeException('Matrícula no disponible', 409);
            $operation = bin2hex(random_bytes(16));
            $stmt = self::statement($db, 'INSERT INTO intra_academic_correction_audit'
                . ' (operation_id, enrollment_id, identity_mac, actor, old_reason, new_reason, expected_state, expected_date, expected_who, outcome)'
                . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING')", 'sisssssss',
                [$operation, $id, $identity, $actor, $plan['old'], $plan['new'], $expected['state'], $expected['date'], $expected['who']]);
            try {
                if ($stmt->affected_rows !== 1) throw new RuntimeException('No s’ha registrat la intenció', 503);
            } finally { $stmt->close(); }
            // If anything fails after the intent, PENDING is durable and blocks
            // another edit. Never log the exception or its data/SQL publicly.
            $stmt = self::statement($db, $plan['sql'], $plan['types'], $plan['params']);
            try { $affected = $stmt->affected_rows; }
            finally { $stmt->close(); }
            if ($affected !== 0 && $affected !== 1) throw new RuntimeException('Resultat no confirmat', 503);
            $outcome = $affected === 1 ? 'APPLIED' : 'CONFLICT';
            $stmt = self::statement($db, "UPDATE intra_academic_correction_audit"
                . " SET outcome = ?, resolved_at = UTC_TIMESTAMP(6) WHERE operation_id = ? AND outcome = 'PENDING'",
                'ss', [$outcome, $operation]);
            try {
                if ($stmt->affected_rows !== 1) throw new RuntimeException('Resultat no confirmat', 503);
            } finally { $stmt->close(); }
            if ($affected === 0) throw new RuntimeException('La matrícula ha canviat', 409);
            return $operation;
        } catch (Throwable $e) {
            // Do not propagate database error strings or private journal data.
            if ($e instanceof RuntimeException && in_array($e->getCode(), [403, 409], true)
                && !$e instanceof mysqli_sql_exception) throw $e;
            throw new RuntimeException('Correcció no confirmada; cal revisar l’auditoria abans de repetir-la', 503);
        } finally {
            if ($locked) {
                try { self::scalar($db, 'SELECT RELEASE_LOCK(?)', 's', [$lock]); } catch (Throwable $ignored) {}
            }
            if ($db instanceof mysqli) $legacy->desconectarBD();
        }
    }
}
