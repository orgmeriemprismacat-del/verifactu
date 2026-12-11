<?php
declare(strict_types=1);
require_once __DIR__ . '/PackCourseChangePreview.php';

/** Read only via the existing DEV WEB boundary. */
final class PackCourseChangeReader
{
    private static function rows(InvoiceReadDatabaseConnection $web, string $sql, string $types = '', array $params = []): array
    {
        $stmt = $web->prepare($sql);
        try {
            if (($types !== '' && !$stmt->bind_param($types, ...$params))
                || !$stmt->execute() || !($result = $stmt->get_result())) {
                throw new RuntimeException('PACK_READ_UNAVAILABLE', 503);
            }
            try {
                $rows = [];
                while (($row = $result->fetch_assoc()) !== null) {
                    if ($row === false) throw new RuntimeException('PACK_READ_UNAVAILABLE', 503);
                    $rows[] = $row;
                }
                return $rows;
            } finally { $result->free(); }
        } finally { $web->closeStmt(); }
    }

    public static function read(ConnexioWeb $web, int $sourceId, string $dni, int $idpag, mixed $target,
        mixed $feeRequested = false, mixed $responsibility = 'UNSPECIFIED'): array
    {
        if ($idpag < 1 || !is_array($target) || count($target) !== 3
            || (!is_int($target['year'] ?? null) && !is_string($target['year'] ?? null))
            || preg_match('/^[0-9]{4}$/D', (string) ($target['year'] ?? '')) !== 1
            || !is_string($target['month'] ?? null) || !is_string($target['course'] ?? null)
            || $target['month'] === '' || $target['course'] === ''
            || strlen($target['month']) > 32 || strlen($target['course']) > 64
            || trim($target['month']) !== $target['month'] || trim($target['course']) !== $target['course']
            || preg_match('/[\x00-\x1f\x7f]/', $target['month'] . $target['course']) !== 0) {
            throw new RuntimeException('PACK_TARGET_EDITION_REQUIRED', 422);
        }
        $family = self::rows($web,
            'SELECT i.ID,i.DNI,i.IDPAG,i.TIPUS_INSC,i.`INSC CURS` AS ESTAT,
              i.ANY,i.MES,i.CURS,CAST(i.A_PAGAR AS DECIMAL(12,2)) AS A_PAGAR,
              CAST(i.PAGAMENT AS DECIMAL(12,2)) AS PAGAMENT,i.OBSERVACIONS,c.HORES,c.NOM_CURS
             FROM inscripcions i LEFT JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
             WHERE i.IDPAG=? AND NOT (UPPER(i.`INSC CURS`) <=> \'D\')
             ORDER BY i.ID LIMIT 501', 'i', [$idpag]);
        $destination = self::rows($web,
            'SELECT ANY,MES,CURS,HORES,NOM_CURS FROM curs WHERE ANY=? AND MES=? AND CURS=? LIMIT 2',
            'iss', [(int) $target['year'], $target['month'], $target['course']]);
        if (count($destination) !== 1 || (int) $destination[0]['ANY'] !== (int) $target['year']
            || (string) $destination[0]['MES'] !== $target['month']
            || (string) $destination[0]['CURS'] !== $target['course']) {
            throw new RuntimeException('PACK_TARGET_EDITION_AMBIGUOUS', 409);
        }
        $timeRows = self::rows($web, 'SELECT CURRENT_TIMESTAMP AS change_at');
        $at = (string) ($timeRows[0]['change_at'] ?? '');
        if ($at === '') throw new RuntimeException('PACK_REFERENCE_TIME_UNAVAILABLE', 503);
        $tariff = static function(string $type, string $combination) use ($web, $at): array {
            $rows = self::rows($web,
                'SELECT ID,CAST(IMPORT AS DECIMAL(12,2)) AS amount,DATAI,DATAF
                 FROM preu WHERE TIPUS_TARIFA=? AND COMBINACIO_HORES=? AND TARIFA_REFERENCIA=1
                 AND DATAI<=? AND (DATAF IS NULL OR DATAF>=?) ORDER BY ID LIMIT 2',
                'ssss', [$type,$combination,$at,$at]);
            if (count($rows) !== 1) {
                throw new RuntimeException(count($rows) === 0 ? 'PACK_REFERENCE_TARIFF_MISSING' : 'PACK_REFERENCE_TARIFF_AMBIGUOUS', 409);
            }
            return $rows[0] + ['type'=>$type,'combination'=>$combination,'change_at'=>$at];
        };
        $plan = PackCourseChangePreview::plan($family,$sourceId,$dni,$idpag,$destination[0],$tariff);
        $plan = PackCourseChangePreview::withManagementFee($plan, $feeRequested, $responsibility,
            static function(int $hours) use ($at): string {
                require_once __DIR__ . '/ConnexioIntranet.php';
                $intra = new ConnexioIntranet();
                try {
                    $intra->connectarBD();
                    $fees = self::rows($intra,
                        'SELECT CAST(VALOR AS CHAR) AS amount FROM params
                         WHERE PARAM=? AND TIPUS=? AND DATAI<=? AND (DATAF IS NULL OR DATAF>=?) LIMIT 2',
                        'ssss', ['despeses-gestio',(string) $hours,$at,$at]);
                    if (count($fees) !== 1) {
                        throw new RuntimeException('PACK_MANAGEMENT_FEE_TARIFF_REVIEW', 409);
                    }
                    return (string) $fees[0]['amount'];
                } finally { $intra->desconectarBD(); }
            });
        $plan['change_at'] = $at;
        // The reads are not locked; execution must obtain a fresh snapshot.
        $plan['locked_snapshot'] = false;
        return $plan;
    }
}
