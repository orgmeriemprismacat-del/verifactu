<?php
declare(strict_types=1);

/**
 * Original staff validation lists, with bounded SELECT-only reads.
 * A listed row never proves a SIF case, document grant, review or payment right.
 * Each existing write handler independently rechecks its current authority.
 */
final class DiscountValidationQueueReader
{
    private const COLUMNS = 'i.ID,i.NOM,i.COGNOMS,i.DNI,i.CORREU,i.TIPUS_DESC,'
        . 'i.`ANY`,i.MES,i.CURS,i.`INSC CURS`';
    private const DISCOUNT_SOURCE = 'SELECT ' . self::COLUMNS
        . ',i.VALID_DESC,i.VALID_DESC,1,CASE WHEN i.VALID_DESC=0 THEN 1 ELSE 0 END '
        . 'FROM inscripcions i ';
    private const NOVICE_SOURCE = 'SELECT ' . self::COLUMNS
        . ',MIN(r.VALIDAT),MAX(r.VALIDAT),COUNT(*),'
        . 'SUM(CASE WHEN r.VALIDAT=0 THEN 1 ELSE 0 END) '
        . 'FROM recent_titulat r INNER JOIN inscripcions i ON i.ID=r.ID_INSC ';
    private const NOVICE_GROUP = ' GROUP BY ' . self::COLUMNS . ' ';
    private string $cursorSecret;

    /** The optional secret is for offline tests, never a request argument. */
    public function __construct(?string $cursorSecret = null)
    {
        if ($cursorSecret === null) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                throw new RuntimeException('DISCOUNT_QUEUE_SESSION_REQUIRED', 401);
            }
            $cursorSecret = $_SESSION['discount_validation_queue_cursor_key'] ?? null;
            if (!is_string($cursorSecret) || preg_match('/^[a-f0-9]{64}$/D', $cursorSecret) !== 1) {
                $cursorSecret = bin2hex(random_bytes(32));
                $_SESSION['discount_validation_queue_cursor_key'] = $cursorSecret;
            }
        }
        if (strlen($cursorSecret) < 32 || strlen($cursorSecret) > 128) {
            throw new InvalidArgumentException('DISCOUNT_QUEUE_CURSOR_KEY_INVALID');
        }
        $this->cursorSecret = $cursorSecret;
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('DISCOUNT_QUEUE_SESSION_REQUIRED', 401);
        }
        $value = $_SESSION['csrf_validacio_pendents'] ?? null;
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            $value = bin2hex(random_bytes(32));
            $_SESSION['csrf_validacio_pendents'] = $value;
        }
        return $value;
    }

    public static function assertCsrf(mixed $supplied): void
    {
        $expected = $_SESSION['csrf_validacio_pendents'] ?? null;
        if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
            || !is_string($supplied) || !hash_equals($expected, $supplied)) {
            throw new RuntimeException('DISCOUNT_QUEUE_CSRF_REQUIRED', 403);
        }
    }

    public static function kind(mixed $raw): string
    {
        if (!is_string($raw) || !in_array($raw, ['discounts', 'novices'], true)) {
            throw new RuntimeException('DISCOUNT_QUEUE_KIND_INVALID', 422);
        }
        return $raw;
    }

    public static function id(mixed $raw): int
    {
        if ((!is_string($raw) && !is_int($raw))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $raw) !== 1
            || (float) $raw > 2147483647) {
            throw new RuntimeException('DISCOUNT_QUEUE_ID_INVALID', 422);
        }
        return (int) $raw;
    }

    /**
     * Capabilities are current endpoint WRITE checks and existing runtime
     * gates. DOCUMENTARY remains a candidate pending verified case/document.
     * @param array{NOVICE?:bool,USOC?:bool,DOCUMENTARY?:bool,CAN_WRITE?:bool,REASONS?:array} $capabilities
     */
    public function pending(
        ConnexioWeb $web, string $kind, mixed $cursor = '', array $capabilities = []
    ): array {
        self::kind($kind);
        $after = $this->decodeCursor($kind, $cursor);
        $params = [];
        $types = '';
        if ($kind === 'discounts') {
            // Original cnsAlumnDescNoValidat: never join a SIF case or limit
            // this list to type 4. Unmigrated documentary rows stay visible.
            $sql = self::DISCOUNT_SOURCE
                . "WHERE i.VALID_DESC=0 AND UPPER(i.`INSC CURS`) IN ('0','1') ";
            if ($after !== null) {
                // Explicit NULL/value pairs preserve MySQL's original
                // ordering, including NULL versus an empty name.
                $sql .= 'AND (i.COGNOMS IS NOT NULL,COALESCE(i.COGNOMS,\'\'),'
                    . 'i.NOM IS NOT NULL,COALESCE(i.NOM,\'\'),'
                    . 'i.TIPUS_DESC IS NOT NULL,COALESCE(i.TIPUS_DESC,0),i.ID)'
                    . ' > (?,?,?,?,?,?,?) ';
                [$surname, $name, $discountType, $id] = $after;
                $params = [$surname === null ? 0 : 1, $surname ?? '',
                    $name === null ? 0 : 1, $name ?? '',
                    $discountType === null ? 0 : 1, $discountType ?? 0, $id];
                $types = 'isisiii';
            }
            $sql .= 'ORDER BY i.COGNOMS,i.NOM,i.TIPUS_DESC,i.ID LIMIT 51';
        } else {
            // Aggregate ALL records before testing pending. A duplicate
            // finalized record must not hide an ambiguous pending decision.
            $sql = self::NOVICE_SOURCE;
            if ($after !== null) {
                $sql .= 'WHERE i.ID>? ';
                $params = [$after[0]];
                $types = 'i';
            }
            $sql .= self::NOVICE_GROUP
                . 'HAVING SUM(CASE WHEN r.VALIDAT=0 THEN 1 ELSE 0 END)>0 '
                . 'ORDER BY i.ID ASC LIMIT 51';
        }
        $rows = $this->execute($web, $sql, $types, $params, 51);
        $hasMore = count($rows) > 50;
        $visible = array_slice($rows, 0, 50);
        return [
            'kind' => $kind,
            'entries' => array_map(fn(array $row): array => $this->present($kind, $row, $capabilities), $visible),
            'has_more' => $hasMore,
            'next_cursor' => $hasMore ? $this->encodeCursor($kind, $visible[count($visible) - 1]) : null,
        ];
    }

    /** Finalized status remains readable for same-request uncertain recovery. */
    public function detail(ConnexioWeb $web, string $kind, int $id, array $capabilities = []): array
    {
        self::kind($kind);
        self::id($id);
        $sql = ($kind === 'discounts' ? self::DISCOUNT_SOURCE : self::NOVICE_SOURCE)
            . 'WHERE i.ID=?'
            . ($kind === 'novices' ? self::NOVICE_GROUP : ' ')
            . 'LIMIT 2';
        $rows = $this->execute($web, $sql, 'i', [$id], 2);
        if ($rows === []) {
            throw new RuntimeException('DISCOUNT_QUEUE_ENTRY_MISSING', 409);
        }
        if (count($rows) !== 1 || self::id($rows[0][0]) !== $id) {
            throw new RuntimeException('DISCOUNT_QUEUE_ENTRY_AMBIGUOUS', 409);
        }
        return $this->present($kind, $rows[0], $capabilities);
    }

    private function execute(
        ConnexioWeb $web, string $sql, string $types, array $parameters, int $maximum
    ): array {
        $stmt = $web->prepare($sql);
        if (($types !== '' && !$stmt->bind_param($types, ...$parameters))
            || !$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('DISCOUNT_QUEUE_READ_FAILED', 503);
        }
        $expected = $stmt->num_rows;
        if (!is_int($expected) || $expected < 0 || $expected > $maximum) {
            throw new RuntimeException('DISCOUNT_QUEUE_RESULT_SIZE_INVALID', 503);
        }
        $id=$name=$surname=$dni=$email=$type=$year=$month=$course=$active=null;
        $minimum=$maximumState=$records=$pending=null;
        if (!$stmt->bind_result($id,$name,$surname,$dni,$email,$type,$year,$month,
            $course,$active,$minimum,$maximumState,$records,$pending)) {
            throw new RuntimeException('DISCOUNT_QUEUE_BIND_FAILED', 503);
        }
        $rows = [];
        while (($fetched = $stmt->fetch()) !== null) {
            if ($fetched !== true || count($rows) >= $expected) {
                throw new RuntimeException('DISCOUNT_QUEUE_FETCH_FAILED', 503);
            }
            $rows[] = [$id,$name,$surname,$dni,$email,$type,$year,$month,
                $course,$active,$minimum,$maximumState,$records,$pending];
        }
        if ($stmt->errno !== 0 || count($rows) !== $expected) {
            throw new RuntimeException('DISCOUNT_QUEUE_READ_INCOMPLETE', 503);
        }
        return $rows;
    }

    private function present(string $kind, array $row, array $capabilities): array
    {
        [$id,$name,$surname,$dni,$email,$type,$year,$month,$course,$active,
            $minimum,$maximum,$records,$pending] = $row;
        $id = self::id($id);
        $discountType = self::discountType($type);
        $count = filter_var($records, FILTER_VALIDATE_INT);
        $pendingCount = filter_var($pending, FILTER_VALIDATE_INT);
        if (!is_int($count) || $count < 1 || !is_int($pendingCount)
            || $pendingCount < 0 || $pendingCount > $count) {
            throw new RuntimeException('DISCOUNT_QUEUE_METADATA_INVALID', 503);
        }
        $unambiguous = $count === 1 && in_array($minimum, [0,1,2,'0','1','2'], true)
            && in_array($maximum, [0,1,2,'0','1','2'], true) && (int) $minimum === (int) $maximum;
        $status = $unambiguous ? (int) $minimum : null;
        $courseText = self::text($course);
        $channel = $kind === 'novices' ? 'NOVICE'
            : ($discountType === 4 ? 'USOC'
                : (in_array($discountType, [5,6,7,8], true) ? 'DOCUMENTARY' : null));
        $reason = match (true) {
            !$unambiguous => 'AMBIGUOUS_RECORD',
            $status !== 0 => 'NOT_PENDING',
            $kind === 'discounts' && !in_array(strtoupper(self::text($active)), ['0','1'], true)
                => 'ENROLLMENT_NOT_ACTIVE',
            $channel === null => 'UNSUPPORTED_DISCOUNT',
            ($capabilities['CAN_WRITE'] ?? null) === false => 'READ_ONLY',
            ($capabilities[$channel] ?? false) !== true => self::unavailableReason($channel, $capabilities),
            default => null,
        };
        return [
            'id_insc' => (string) $id,
            'name' => self::text($name), 'surname' => self::text($surname),
            'dni' => self::text($dni), 'email' => self::text($email),
            'discount_type' => $discountType,
            'course' => $courseText, 'edition' => self::text($year) . '-' . self::text($month),
            'legacy_status' => $status,
            'state' => match ($status) { 0 => 'PENDING', 1 => 'VALIDATED', 2 => 'REJECTED', default => 'REVIEW_REQUIRED' },
            'record_unambiguous' => $unambiguous, 'record_count' => $count,
            'can_start_decision' => $reason === null,
            'decision_channel' => $channel, 'decision_unavailable_reason' => $reason,
        ];
    }

    private static function unavailableReason(string $channel, array $capabilities): string
    {
        $reason = $capabilities['REASONS'][$channel] ?? null;
        // Only bounded public reason codes belong in a pending row. Never
        // publish a gate's exception message or private configuration value.
        return is_string($reason) && in_array($reason, [
            'READ_ONLY', 'ENVIRONMENT_UNAVAILABLE', 'NOVICE_DECISION_DISABLED',
            'NOVICE_CUTOVER_PENDING', 'NOVICE_PRODUCTION_DISABLED', 'USOC_DISABLED',
            'DOCUMENTARY_LOOKUP_DISABLED', 'DOCUMENTARY_REVIEW_DISABLED',
            'DOCUMENTARY_PROJECTION_DISABLED', 'RUNTIME_UNAVAILABLE',
        ], true) ? $reason : 'DECISION_UNAVAILABLE';
    }

    private function encodeCursor(string $kind, array $row): string
    {
        $last = $kind === 'novices' ? [self::id($row[0])]
            : [self::nullableText($row[2]), self::nullableText($row[1]),
                self::discountType($row[5]), self::id($row[0])];
        $json = json_encode(['v' => 1, 'kind' => $kind, 'last' => $last],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $body = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        return $body . '.' . hash_hmac('sha256', 'DISCOUNT_QUEUE|' . $body, $this->cursorSecret);
    }

    private function decodeCursor(string $kind, mixed $raw): ?array
    {
        if ($raw === '' || $raw === null) return null;
        if (!is_string($raw) || strlen($raw) > 4096
            || preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D', $raw, $parts) !== 1
            || !hash_equals(hash_hmac('sha256', 'DISCOUNT_QUEUE|' . $parts[1], $this->cursorSecret), $parts[2])) {
            throw new RuntimeException('DISCOUNT_QUEUE_CURSOR_INVALID', 422);
        }
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        if (!is_string($json) || rtrim(strtr(base64_encode($json), '+/', '-_'), '=') !== $parts[1]) {
            throw new RuntimeException('DISCOUNT_QUEUE_CURSOR_INVALID', 422);
        }
        try { $decoded = json_decode($json, true, 8, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new RuntimeException('DISCOUNT_QUEUE_CURSOR_INVALID', 422); }
        if (!is_array($decoded) || array_keys($decoded) !== ['v','kind','last']
            || $decoded['v'] !== 1 || $decoded['kind'] !== $kind
            || !is_array($decoded['last']) || !array_is_list($decoded['last'])
            || count($decoded['last']) !== ($kind === 'novices' ? 1 : 4)) {
            throw new RuntimeException('DISCOUNT_QUEUE_CURSOR_INVALID', 422);
        }
        $last = $decoded['last'];
        if ($kind === 'novices') {
            self::id($last[0]);
        } else {
            foreach ([0,1] as $index) {
                if ($last[$index] !== null && (!is_string($last[$index]) || strlen($last[$index]) > 512)) {
                    throw new RuntimeException('DISCOUNT_QUEUE_CURSOR_INVALID', 422);
                }
            }
            if ($last[2] !== null && (!is_int($last[2]) || $last[2] < 0 || $last[2] > 2147483647)) {
                throw new RuntimeException('DISCOUNT_QUEUE_CURSOR_INVALID', 422);
            }
            self::id($last[3]);
        }
        return $last;
    }

    private static function discountType(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') return null;
        if ((!is_int($raw) && !is_string($raw))
            || preg_match('/^(0|[1-9][0-9]{0,9})$/D', (string) $raw) !== 1
            || (float) $raw > 2147483647) {
            throw new RuntimeException('DISCOUNT_QUEUE_METADATA_INVALID', 503);
        }
        return (int) $raw;
    }

    private static function nullableText(mixed $raw): ?string
    {
        if ($raw === null) return null;
        if ((!is_string($raw) && !is_int($raw)) || strlen((string) $raw) > 512) {
            throw new RuntimeException('DISCOUNT_QUEUE_METADATA_INVALID', 503);
        }
        return (string) $raw;
    }

    private static function text(mixed $raw): string
    {
        return trim(self::nullableText($raw) ?? '');
    }
}
