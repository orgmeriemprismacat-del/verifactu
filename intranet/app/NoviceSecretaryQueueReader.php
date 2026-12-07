<?php
declare(strict_types=1);

/** Read-only novice queue. No document paths, identity documents or payment rights. */
final class NoviceSecretaryQueueReader
{
    private const SELECT = 'SELECT i.ID, i.`ANY`, i.MES, i.NOM, i.COGNOMS, i.CURS, '
        . 'MIN(r.VALIDAT), MAX(r.VALIDAT), COUNT(*) '
        . 'FROM recent_titulat r INNER JOIN inscripcions i ON i.ID = r.ID_INSC ';
    private const GROUP = ' GROUP BY i.ID, i.`ANY`, i.MES, i.NOM, i.COGNOMS, i.CURS ';

    public static function id(mixed $raw, bool $allowZero = false): int
    {
        if ((!is_string($raw) && !is_int($raw))
            || preg_match('/^(0|[1-9][0-9]{0,9})$/D', (string) $raw) !== 1
            || (float) $raw > 2147483647 || (int) $raw < ($allowZero ? 0 : 1)) {
            throw new RuntimeException('UC111_QUEUE_ID_INVALID', 422);
        }
        return (int) $raw;
    }

    /** @return array{entries:array,has_more:bool,next_after:?string} */
    public function pending(ConnexioWeb $web, int $after = 0): array
    {
        self::id($after, true);
        $stmt = $web->prepare(self::SELECT . 'WHERE i.ID > ?'
            . self::GROUP . 'HAVING SUM(CASE WHEN r.VALIDAT = 0 THEN 1 ELSE 0 END) > 0 '
            . 'ORDER BY i.ID ASC LIMIT 51');
        $rows = $this->execute($stmt, $after, 51);
        $hasMore = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        return ['entries' => $rows, 'has_more' => $hasMore,
            'next_after' => $hasMore ? end($rows)['id_insc'] : null];
    }

    /** Include a finalized WEB row so an uncertain SIF phase can be recovered. */
    public function detail(ConnexioWeb $web, int $id): array
    {
        self::id($id);
        $stmt = $web->prepare(self::SELECT . 'WHERE i.ID = ?'
            . self::GROUP . 'LIMIT 2');
        $rows = $this->execute($stmt, $id, 2);
        if (count($rows) !== 1) {
            throw new RuntimeException('UC111_QUEUE_ENTRY_MISSING_OR_AMBIGUOUS', 409);
        }
        return $rows[0];
    }

    private function execute(object $stmt, int $id, int $maximum): array
    {
        if (!$stmt->bind_param('i', $id) || !$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('UC111_QUEUE_READ_FAILED', 503);
        }
        $expected = $stmt->num_rows;
        if (!is_int($expected) || $expected < 0 || $expected > $maximum) {
            throw new RuntimeException('UC111_QUEUE_RESULT_SIZE_INVALID', 503);
        }
        $idInsc=$year=$month=$name=$surname=$course=$minimum=$maximumState=$records=null;
        if (!$stmt->bind_result($idInsc,$year,$month,$name,$surname,$course,$minimum,$maximumState,$records)) {
            throw new RuntimeException('UC111_QUEUE_BIND_FAILED', 503);
        }
        $rows = [];
        while (($fetched = $stmt->fetch()) !== null) {
            if ($fetched !== true || count($rows) >= $expected) {
                throw new RuntimeException('UC111_QUEUE_FETCH_FAILED', 503);
            }
            $entryId = self::id($idInsc);
            $unambiguous = in_array($records, [1, '1'], true)
                && in_array($minimum, [0,1,2,'0','1','2'], true)
                && in_array($maximumState, [0,1,2,'0','1','2'], true)
                && (int) $minimum === (int) $maximumState;
            $status = $unambiguous ? (int) $minimum : null;
            $rows[] = [
                'id_insc' => (string) $entryId,
                'name' => trim(self::text($name) . ' ' . self::text($surname)),
                'course' => self::text($course),
                'edition' => self::text($year) . '-' . self::text($month),
                'legacy_status' => $status,
                'state' => match ($status) { 0 => 'PENDING', 1 => 'VALIDATED', 2 => 'REJECTED', default => 'REVIEW_REQUIRED' },
                'record_unambiguous' => $unambiguous,
                'can_start_decision' => $unambiguous && $status === 0,
            ];
        }
        if ($stmt->errno !== 0 || count($rows) !== $expected) {
            throw new RuntimeException('UC111_QUEUE_READ_INCOMPLETE', 503);
        }
        return $rows;
    }

    private static function text(mixed $raw): string
    {
        if ($raw === null) return '';
        if (!is_string($raw) && !is_int($raw)) {
            throw new RuntimeException('UC111_QUEUE_METADATA_INVALID', 503);
        }
        return trim(substr((string) $raw, 0, 512));
    }
}
