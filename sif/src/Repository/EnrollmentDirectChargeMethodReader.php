<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

/**
 * #2005: positive evidence of direct, confirmed charges attributed to a
 * particular WEB enrollment. Internal SIF reader only, not an API or a
 * current-balance calculation. Missing rows do not prove legacy-only status.
 */
final class EnrollmentDirectChargeMethodReader
{
    public const MAX_BATCH = 500;

    /** @return array{sql:string,params:list<int>} */
    public static function plan(array $enrollmentIds): array
    {
        if (!array_is_list($enrollmentIds) || count($enrollmentIds) > self::MAX_BATCH) {
            throw new \InvalidArgumentException('Invalid enrollment batch');
        }
        foreach ($enrollmentIds as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new \InvalidArgumentException('Invalid enrollment identifier');
            }
        }
        $ids = array_values(array_unique($enrollmentIds, SORT_REGULAR));
        if ($ids === []) return ['sql' => '', 'params' => []];

        // Never expand a shared IDPAG or an invoice to all participants.
        // EXTERNAL_ALLOCATION is the destination-specific movement written by
        // the course, installment and group allocation services. An origin
        // charge backing a later compensation is not a new direct charge.
        $sql = "SELECT DISTINCT m.ID_INSC_DESTI AS enrollment_id, p.METODE AS method
            FROM enrollment_fund_movement m
            INNER JOIN payment_transaction p ON p.UUID_PAYMENT = m.UUID_PAYMENT
            WHERE m.ID_INSC_DESTI IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
              AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
              AND m.IMPORT > 0
              AND p.TIPUS_MOVIMENT = 'CHARGE'
              AND p.ESTAT = 'CONFIRMED'
              AND p.IMPORT > 0
            ORDER BY m.ID_INSC_DESTI, p.METODE";

        return ['sql' => $sql, 'params' => $ids];
    }

    /** @return list<array{enrollment_id:int,method:string}> */
    public function read(\PDO $db, array $enrollmentIds): array
    {
        $plan = self::plan($enrollmentIds);
        if ($plan['params'] === []) return [];
        $stmt = $db->prepare($plan['sql']);
        if (!$stmt instanceof \PDOStatement) {
            throw new \RuntimeException('Enrollment charge method read unavailable');
        }
        try {
            foreach ($plan['params'] as $index => $id) {
                if (!$stmt->bindValue($index + 1, $id, \PDO::PARAM_INT)) {
                    throw new \RuntimeException('Enrollment charge method read unavailable');
                }
            }
            if (!$stmt->execute()) {
                throw new \RuntimeException('Enrollment charge method read unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($stmt->errorCode() !== '00000') {
                throw new \RuntimeException('Enrollment charge method read incomplete');
            }
            return self::validateRows($rows, $plan['params']);
        } finally {
            $stmt->closeCursor();
        }
    }

    /** Validate results before they can cross an internal read boundary. */
    public static function validateRows(array $rows, array $ids): array
    {
        $allowed = array_fill_keys($ids, true);
        $seen = [];
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) throw new \RuntimeException('Invalid charge method evidence');
            $raw = $row['enrollment_id'] ?? null;
            $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $method = $row['method'] ?? null;
            if ($id === false || (!is_int($raw) && !is_string($raw)) || !isset($allowed[$id])
                || !is_string($method) || $method === '' || strlen($method) > 30
                || preg_match('/^[A-Z][A-Z0-9_]*$/D', $method) !== 1) {
                throw new \RuntimeException('Invalid charge method evidence');
            }
            if (isset($seen[$id][$method])) continue;
            $seen[$id][$method] = true;
            $result[] = ['enrollment_id' => $id, 'method' => $method];
        }
        return $result;
    }
}
