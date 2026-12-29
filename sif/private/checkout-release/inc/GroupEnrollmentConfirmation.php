<?php

declare(strict_types=1);

require_once __DIR__ . '/Uc118GroupConfirmationTokenV2.php';

/**
 * Signed academic scope, confirmed against the exact committed RETURN_TOKEN.
 * A separately authorized POST can derive an independent PAY invitation;
 * the academic token never directly enters checkout.
 */
final class GroupEnrollmentConfirmation
{
    public static function validEnvelope(string $token): bool
    {
        if (Uc118GroupConfirmationTokenV2::validEnvelope($token)) return true;
        // Legacy V1 links remain read-only and bound to exact journal bytes.
        if ($token === '' || strlen($token) > 512
            || preg_match('#^[A-Za-z0-9+/]+={0,2}$#D', $token) !== 1) return false;
        $raw = base64_decode($token, true);
        return is_string($raw) && base64_encode($raw) === $token
            && strlen($raw) >= 64 && (strlen($raw) - 48) % 16 === 0;
    }

    public static function read(mysqli|WebReadOnlySession $db, string $token): array
    {
        return self::readScope($db, $token)['academic'];
    }

    /** Internal scope for trusted server actions; never serialize the group id. */
    public static function readScope(mysqli|WebReadOnlySession $db, string $token): array
    {
        if (!self::validEnvelope($token)) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');

        // V1 authenticates ciphertext but not its IV. Never decrypt it here.
        // Only the exact bearer committed with enrollment authorizes this read.
        $stmt = $db->prepare(
            'SELECT REQUEST_KEY, PAYLOAD_SHA256, IDPAG, RETURN_TOKEN
               FROM group_enrollment_attempts
              WHERE BINARY RETURN_TOKEN = BINARY ? LIMIT 2'
        );
        if (!$stmt) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
        try {
            if (!$stmt->bind_param('s', $token) || !$stmt->execute() || !$stmt->store_result()
                || (string) $stmt->num_rows !== '1'
                || !$stmt->bind_result($requestKey, $payloadHash, $idpag, $issuedToken)
                || $stmt->fetch() !== true || $stmt->fetch() !== null || $stmt->errno !== 0
                || !is_string($requestKey) || preg_match('/^[a-f0-9]{32}$/D', $requestKey) !== 1
                || !is_string($payloadHash) || preg_match('/^[a-f0-9]{64}$/D', $payloadHash) !== 1
                || !is_string($issuedToken) || !hash_equals($issuedToken, $token)
            ) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
            $groupId = self::positiveInt($idpag);
        } finally {
            $stmt->close();
        }

        // Prove the single GRUP record committed with this journal, without
        // selecting contact data or treating it as a fiscal recipient.
        $responsible = $db->prepare('SELECT IDPAG, CORREU FROM respGrups WHERE IDPAG = ? LIMIT 2');
        if (!$responsible) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
        try {
            if (!$responsible->bind_param('i', $groupId) || !$responsible->execute()
                || !$responsible->store_result() || (string) $responsible->num_rows !== '1'
                || !$responsible->bind_result($responsibleGroupId, $responsibleEmail)
                || $responsible->fetch() !== true || $responsible->fetch() !== null
                || $responsible->errno !== 0 || self::positiveInt($responsibleGroupId) !== $groupId
            ) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
        } finally {
            $responsible->close();
        }

        // Read every sibling, including inactive ones: an IDPAG shared with a
        // different product must never select a convenient GRUP subset.
        $members = $db->prepare(
            'SELECT ID, TIPUS_INSC, `INSC CURS`, CURS, ANY, MES
               FROM inscripcions WHERE IDPAG = ? ORDER BY ID'
        );
        if (!$members) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
        try {
            if (!$members->bind_param('i', $groupId) || !$members->execute()
                || !$members->store_result()
                || !$members->bind_result($id, $kind, $state, $course, $year, $edition)
            ) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
            $count = self::positiveInt($members->num_rows);
            $seen = [];
            $academic = null;
            $participants = 0;
            for ($position = 0; $position < $count; ++$position) {
                if ($members->fetch() !== true) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
                $memberId = self::positiveInt($id);
                $current = [(string) $course, (string) $year, (string) $edition];
                if ($kind !== 'G' || isset($seen[$memberId])
                    || $current[0] === '' || strlen($current[0]) > 100
                    || preg_match('/^[0-9]{4}$/D', $current[1]) !== 1
                    || $current[2] === '' || strlen($current[2]) > 50
                    || ($academic !== null && $academic !== $current)
                ) throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
                $seen[$memberId] = true;
                $academic = $current;
                if (in_array((string) $state, ['0', '1', 'M'], true)) ++$participants;
            }
            if ($members->fetch() !== null || $members->errno !== 0 || $participants < 1) {
                throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
            }
        } finally {
            $members->close();
        }
        // CURS holds a code, not the title shown in the course catalog.
        $courseCode = strtoupper($academic[0]);
        $courseTitle = 'Codi del curs: ' . $courseCode;
        $titleStmt = $db->prepare(
            'SELECT TITOL FROM informacio WHERE CODI_CURS = ? AND ESTAT = 1 LIMIT 2'
        );
        if ($titleStmt) {
            try {
                if ($titleStmt->bind_param('s', $courseCode) && $titleStmt->execute()
                    && $titleStmt->store_result() && $titleStmt->num_rows === 1
                    && $titleStmt->bind_result($rawTitle) && $titleStmt->fetch() === true
                    && is_string($rawTitle)) {
                    $plain = trim(html_entity_decode(strip_tags($rawTitle), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($plain !== '' && strlen($plain) <= 250) {
                        $courseTitle = $plain;
                    }
                }
            } finally {
                $titleStmt->close();
            }
        }

        // Date details are optional: never invent dates for a historic edition.
        $courseDates = null;
        $editionStmt = $db->prepare(
            'SELECT DATAI, DATAF FROM curs WHERE CURS = ? AND ANY = ? AND MES = ? LIMIT 2'
        );
        if ($editionStmt) {
            try {
                if ($editionStmt->bind_param('sss', $courseCode, $academic[1], $academic[2])
                    && $editionStmt->execute() && $editionStmt->store_result()
                    && $editionStmt->num_rows === 1
                    && $editionStmt->bind_result($dateFrom, $dateTo)
                    && $editionStmt->fetch() === true) {
                    $start = is_string($dateFrom) ? substr($dateFrom, 0, 10) : '';
                    $end = is_string($dateTo) ? substr($dateTo, 0, 10) : '';
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $start)
                        && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $end)) {
                        $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
                        $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
                        if ($startDate !== false && $endDate !== false
                            && $startDate->format('Y-m-d') === $start
                            && $endDate->format('Y-m-d') === $end
                            && $endDate >= $startDate) {
                            $courseDates = 'Del ' . $startDate->format('d/m/Y')
                                . ' al ' . $endDate->format('d/m/Y');
                        }
                    }
                }
            } finally {
                $editionStmt->close();
            }
        }
        $maskedEmail = null;
        if (is_string($responsibleEmail)
            && filter_var($responsibleEmail, FILTER_VALIDATE_EMAIL) !== false) {
            [$local, $domain] = explode('@', $responsibleEmail, 2);
            $maskedEmail = substr($local, 0, 3) . '***@' . $domain;
        }
        return [
            'idpag' => $groupId,
            'academic' => [
                'course' => $courseTitle, 'course_code' => $courseCode,
                'year' => $academic[1], 'edition' => $academic[2],
                'participants' => $participants, 'dates' => $courseDates,
                'contact_masked' => $maskedEmail,
            ],
        ];
    }

    private static function positiveInt(mixed $value): int
    {
        $raw = (string) $value;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1 || (string) (int) $raw !== $raw) {
            throw new RuntimeException('GROUP_CONFIRMATION_UNAVAILABLE');
        }
        return (int) $raw;
    }
}
