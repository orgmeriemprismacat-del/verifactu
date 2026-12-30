<?php
declare(strict_types=1);

/** CUR-011: WEB-only, read-only recovery of the original daily duplicate check. */
final class CourseDuplicateReader
{
    public const ROUTE = '/cursos/previ-inici-cursos/duplicats/';
    public const PAGE_SIZE = 50;

    public static function pageNumber(mixed $raw): int
    {
        if (!is_string($raw) || preg_match('/^[1-9][0-9]{0,5}$/D', $raw) !== 1) {
            throw new RuntimeException('DUPLICATES_PAGE_INVALID', 404);
        }
        return (int) $raw;
    }

    /**
     * Preserve the original 30-day, state 0/1 and REVISAT DUPLICAT rules
     * (including historical NULL exclusion), identity prefix and precedence.
     * Escape stored LIKE metacharacters and never match an empty identity.
     * The historical first active DERIVA lookup was unordered; do not silently
     * establish a new equivalence policy for an ambiguous catalog.
     * One SELECT replaces the legacy per-row connection/query loop.
     */
    public static function sql(): string
    {
        return <<<'SQL'
SELECT q.id,q.any_curs,q.mes,q.curs,q.dni,q.correu,q.data_insc,
       q.estat,q.a_pagar,q.pagament,q.pendent,q.motiu
FROM (
    SELECT i.ID AS id,i.`ANY` AS any_curs,i.MES AS mes,i.CURS AS curs,
           i.DNI AS dni,i.CORREU AS correu,i.DATA_INSC AS data_insc,
           i.`INSC CURS` AS estat,i.A_PAGAR AS a_pagar,i.PAGAMENT AS pagament,
           CASE WHEN i.A_PAGAR > COALESCE(i.PAGAMENT, 0) THEN 1 ELSE 0 END AS pendent,
           CASE
             WHEN COALESCE(i.usuari,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.CURS=i.CURS AND p.GENERAT=1
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.usuari,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'REALITZAT'
             WHEN COALESCE(i.usuari,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.GENERAT=1
                   AND p.CURS=(SELECT d.DERIVA FROM informacio d
                               WHERE d.CODI_CURS=i.CURS AND d.ESTAT=1 LIMIT 1)
                   AND p.CURS <> ''
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.usuari,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'DERIVAT'
             WHEN COALESCE(i.DNI,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.CURS=i.CURS
                   AND p.`INSC CURS` IN ('0','1')
                   AND p.COMENTARIS NOT LIKE '%REVISAT DUPLICAT%'
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.DNI,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'DUPLICAT'
             ELSE NULL
           END AS motiu
    FROM inscripcions i
    WHERE i.DATA_INSC >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND i.`INSC CURS` IN ('0','1')
      AND i.COMENTARIS NOT LIKE '%REVISAT DUPLICAT%'
) q
WHERE q.motiu IS NOT NULL
ORDER BY q.dni,q.curs,q.data_insc DESC,q.id DESC
LIMIT 51 OFFSET ?
SQL;
    }

    /** @return array{rows:array,has_more:bool} */
    public static function read(ConnexioWeb $web, int $page): array
    {
        if ($page < 1 || $page > 999999) {
            throw new RuntimeException('DUPLICATES_PAGE_INVALID', 404);
        }
        $offset = ($page - 1) * self::PAGE_SIZE;
        try {
            $stmt = $web->prepare(self::sql());
            if (!$stmt->bind_param('i', $offset) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('DUPLICATES_READ_FAILED', 503);
            }
            $count = $stmt->num_rows;
            if (!is_int($count) || $count < 0 || $count > 51) {
                throw new RuntimeException('DUPLICATES_RESULT_INVALID', 503);
            }
            if (!$stmt->bind_result($id,$year,$month,$course,$dni,$email,$date,$state,$price,$paid,$pending,$reason)) {
                throw new RuntimeException('DUPLICATES_BIND_FAILED', 503);
            }
            $rows = [];
            while (($ok = $stmt->fetch()) !== null) {
                if ($ok !== true || count($rows) >= $count) {
                    throw new RuntimeException('DUPLICATES_FETCH_FAILED', 503);
                }
                $rows[] = compact('id','year','month','course','dni','email','date','state','price','paid','pending','reason');
            }
            if ($stmt->errno !== 0 || count($rows) !== $count) {
                throw new RuntimeException('DUPLICATES_READ_INCOMPLETE', 503);
            }
            return ['rows'=>array_slice($rows, 0, self::PAGE_SIZE),'has_more'=>$count > self::PAGE_SIZE];
        } finally {
            $web->closeStmt();
        }
    }
}
