<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc091GroupTierQuoteSeal.php');
require_once PrismaWebLayout::path('inc/Uc091GroupQuoteAcceptance.php');

/**
 * UC-091: initial, write-once commercial quote custody.
 *
 * Must be called inside the EXISTING WEB enrollment transaction, after the
 * insertions of every group member and BEFORE its final COMMIT. It never
 * opens/commits/rolls back a transaction, sends SMTP or creates money.
 *
 * An ambiguous COMMIT always needs reconciliation of the outer operation;
 * STAGED/REUSED is NOT a bank, email, enrollment or invoice success.
 */
final class Uc091GroupTierQuoteJournal
{
    public static function stageInitial(
        mysqli $db,
        int $idpag,
        string $requestKey,
        array $sealed,
        string $acceptanceToken,
        string $authenticatedSessionId,
        string $hmacSecret,
        int $now
    ): string {
        if ($idpag <= 0
            || preg_match('/^[a-f0-9]{32}$/D', $requestKey) !== 1
        ) {
            throw new InvalidArgumentException('Invalid UC-091 group enrollment identity');
        }
        // No direct writer bypass: even callers that do not use the WEB
        // bridge must prove the explicit server-issued commercial acceptance.
        self::validateSeal($sealed);
        Uc091GroupQuoteAcceptance::verify(
            $acceptanceToken, $sealed, $requestKey,
            $authenticatedSessionId, $hmacSecret, $now
        );
        self::requireTransaction($db);
        self::lockEnrollmentRequest(
            $db, $idpag, $requestKey, $sealed['group_payload_sha256'] ?? null
        );
        self::lockAndCheckMembers($db, $idpag, $sealed);

        $json = json_encode($sealed,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        if (strlen($json) > 250000) {
            throw new DomainException('UC-091 quote evidence exceeds safe size');
        }
        $fingerprint = hash('sha256', $idpag . '|' . $requestKey . '|' . $json);
        // Retain a privacy-minimizing reference to the VERIFIED first token,
        // never the bearer token, WEB session ID or secret itself.
        $acceptanceDigest = hash('sha256', $acceptanceToken);

        $existing = self::findInitialForUpdate($db, $idpag);
        if ($existing !== null) {
            [$oldRequest, $oldHash, $oldJson] = $existing;
            if (!hash_equals($requestKey, $oldRequest)
                || !hash_equals($fingerprint, $oldHash)
                || !hash_equals($json, $oldJson)
            ) {
                throw new DomainException('UC-091 conflicting frozen quote for the same IDPAG');
            }
            return 'REUSED_UNCOMMITTED';
        }

        $insert = $db->prepare(
            'INSERT INTO uc091_group_quote_snapshot '
            . '(IDPAG, REVISION, REQUEST_KEY, SNAPSHOT_SHA256, SNAPSHOT_JSON, ACCEPTANCE_TOKEN_SHA256) '
            . 'VALUES (?, 1, ?, ?, ?, ?)'
        );
        if (!$insert) {
            throw new RuntimeException('UC-091 quote journal insert unavailable');
        }
        try {
            $insert->bind_param('issss', $idpag, $requestKey, $fingerprint, $json, $acceptanceDigest);
            if (!$insert->execute() || $insert->affected_rows !== 1) {
                throw new RuntimeException('UC-091 quote journal insert not acknowledged');
            }
        } finally {
            $insert->close();
        }
        return 'STAGED_UNCOMMITTED';
    }

    private static function validateSeal(array $sealed): void
    {
        foreach (['edition', 'pricing', 'participant', 'inscription_ids'] as $part) {
            if (!is_array($sealed[$part] ?? null)) {
                throw new DomainException('UC-091 incomplete frozen quote');
            }
        }
        if (!is_string($sealed['group_quoted_snapshot_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $sealed['group_quoted_snapshot_sha256']) !== 1) {
            throw new DomainException('UC-091 missing independently presented commercial identity');
        }
        if (!is_string($sealed['group_payload_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $sealed['group_payload_sha256']) !== 1) {
            throw new DomainException('UC-091 missing accepted group composition hash');
        }
        Uc091GroupTierQuoteSeal::assertCurrentMatches(
            $sealed,
            ['edition' => $sealed['edition'], 'pricing' => $sealed['pricing'],
                'participant' => $sealed['participant'],
                'group_total' => $sealed['group_total'] ?? null,
                'quoted_at' => $sealed['quoted_at'] ?? null,
                'group_payload_sha256' => $sealed['group_payload_sha256'],
                'group_quoted_snapshot_sha256' => $sealed['group_quoted_snapshot_sha256']],
            $sealed['inscription_ids']
        );
    }

    private static function requireTransaction(mysqli $db): void
    {
        $stmt = $db->prepare(
            "SELECT STATE, ISOLATION_LEVEL " .
            "FROM performance_schema.events_transactions_current " .
            "WHERE THREAD_ID = PS_CURRENT_THREAD_ID()"
        );
        if (!$stmt) {
            throw new RuntimeException('UC-091 transaction preflight unavailable');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('UC-091 transaction preflight failed');
            }
            if (!$stmt->bind_result($state, $isolation)) {
                throw new RuntimeException('UC-091 transaction preflight binding failed');
            }
            $first = $stmt->fetch();
            if ($first !== true || $stmt->errno !== 0
                || strtoupper((string) $state) !== 'ACTIVE'
                || strtoupper(str_replace(' ', '-', (string) $isolation)) !== 'REPEATABLE-READ') {
                throw new DomainException('UC-091 requires an active REPEATABLE READ WEB enrollment transaction');
            }
            // mysqli_stmt::fetch() returns null at clean EOF and false on error.
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC-091 transaction preflight incomplete');
            }
        } finally {
            $stmt->close();
        }
    }

    private static function lockEnrollmentRequest(
        mysqli $db, int $idpag, string $requestKey, mixed $payloadHash
    ): void
    {
        // Same transactional enrollment journal inserted earlier by
        // DescompteGrup::enviarDades(). No standalone quote without enrollment.
        $stmt = $db->prepare(
            'SELECT IDPAG, PAYLOAD_SHA256 FROM group_enrollment_attempts '
            . 'WHERE REQUEST_KEY = ? LIMIT 2 FOR UPDATE'
        );
        if (!$stmt) {
            throw new RuntimeException('UC-091 enrollment journal linkage unavailable');
        }
        try {
            if (!$stmt->bind_param('s', $requestKey) || !$stmt->execute()) {
                throw new RuntimeException('UC-091 enrollment journal lookup failed');
            }
            if (!$stmt->bind_result($actualIdpag, $actualPayloadHash)) {
                throw new RuntimeException('UC-091 enrollment journal binding failed');
            }
            $first = $stmt->fetch();
            if ($first !== true || $stmt->errno !== 0
                || (string) $actualIdpag !== (string) $idpag
                || !is_string($payloadHash) || !is_string($actualPayloadHash)
                || !hash_equals($actualPayloadHash, $payloadHash)) {
                throw new DomainException('UC-091 quote has no matching group enrollment journal');
            }
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC-091 incomplete enrollment journal result');
            }
        } finally {
            $stmt->close();
        }
    }

    private static function lockAndCheckMembers(mysqli $db, int $idpag, array $sealed): void
    {
        // UC-118/016 allow only a single WEB course/edition at initial group
        // registration. Mixed-course company groups need a separate admin UC.
        $stmt = $db->prepare(
            "SELECT ID, CURS, `ANY`, MES, TIPUS_INSC, `INSC CURS`, A_PAGAR FROM inscripcions "
            . "WHERE IDPAG = ? ORDER BY ID FOR UPDATE"
        );
        if (!$stmt) {
            throw new RuntimeException('UC-091 group member lock query unavailable');
        }
        try {
            if (!$stmt->bind_param('i', $idpag) || !$stmt->execute()) {
                throw new RuntimeException('UC-091 group member lock read failed');
            }
            if (!$stmt->bind_result($id, $course, $year, $month, $kind, $status, $enrollmentPrice)) {
                throw new RuntimeException('UC-091 group member lock binding failed');
            }
            $ids = [];
            $edition = $sealed['edition'];
            while (($fetched = $stmt->fetch()) === true) {
                if ((!is_int($id) && !is_string($id))
                    || preg_match('/^[1-9][0-9]*$/D', (string) $id) !== 1
                    || (string) (int) $id !== (string) $id
                    || (string) $course !== (string) ($edition['course_code'] ?? '')
                    || (string) $year !== (string) ($edition['year'] ?? '')
                    || (string) $month !== (string) ($edition['month'] ?? '')
                    || (string) $kind !== 'G'
                    || !in_array((string) $status, ['0','1','M'], true)
                    || self::exactMoney($enrollmentPrice) !== ($sealed['participant']['TOTAL'] ?? null)
                    || isset($ids[(int) $id])
                    || count($ids) >= 500
                ) {
                    throw new DomainException('UC-091 invalid group member or edition');
                }
                $ids[(int) $id] = true;
            }
            // An incomplete fetch is not proof of a sealed group.
            if ($fetched !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC-091 incomplete group member lock read');
            }
        } finally {
            $stmt->close();
        }
        $actual = array_keys($ids);
        sort($actual, SORT_NUMERIC);
        if ($actual !== $sealed['inscription_ids']) {
            throw new DomainException('UC-091 registered members differ from accepted quote');
        }
    }

    private static function exactMoney(mixed $raw): string
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new DomainException('UC-091 current enrollment amount is not decimal');
        }
        $value = (string) $raw;
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw new DomainException('UC-091 invalid amount in enrollment');
        }
        [$whole, $decimals] = array_pad(explode('.', $value, 2), 2, '');
        return $whole . '.' . str_pad($decimals, 2, '0');
    }

    /** @return null|array{string,string,string} */
    private static function findInitialForUpdate(mysqli $db, int $idpag): ?array
    {
        $stmt = $db->prepare(
            'SELECT REQUEST_KEY, SNAPSHOT_SHA256, SNAPSHOT_JSON '
            . 'FROM uc091_group_quote_snapshot WHERE IDPAG = ? AND REVISION = 1 LIMIT 2 FOR UPDATE'
        );
        if (!$stmt) {
            throw new RuntimeException('UC-091 quote journal lookup unavailable');
        }
        try {
            if (!$stmt->bind_param('i', $idpag) || !$stmt->execute()) {
                throw new RuntimeException('UC-091 quote journal lookup failed');
            }
            if (!$stmt->bind_result($request, $hash, $json)) {
                throw new RuntimeException('UC-091 quote journal binding failed');
            }
            $first = $stmt->fetch();
            if ($first === null && $stmt->errno === 0) {
                return null;
            }
            if ($first !== true || $stmt->errno !== 0) {
                throw new RuntimeException('UC-091 quote journal result unavailable');
            }
            if (!is_string($request) || !is_string($hash) || !is_string($json)) {
                throw new DomainException('UC-091 corrupted quote journal record');
            }
            $row = [$request, $hash, $json];
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC-091 incomplete or ambiguous quote journal');
            }
            return $row;
        } finally {
            $stmt->close();
        }
    }
}
