<?php
declare(strict_types=1);

/**
 * #2007: original course-change modal context. This is historical WEB
 * evidence only, not a count of approved changes or authority over funds.
 * Call only after exact enrollment ID and DNI have been verified.
 */
final class IntranetTransitionalCourseChangeContext
{
    private static function prepare(LegacyConnexioWeb $db, string $sql): mysqli_stmt
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('Context original no disponible', 503);
        }
        return $stmt;
    }

    public static function read(LegacyConnexioWeb $db, array $source, string $dni, ?string $invoice): array
    {
        $days = null;
        $stmt = self::prepare($db, "SELECT DATEDIFF(CURRENT_DATE, c.DATAI), DATEDIFF(i.DATA_BAIXA, c.DATAI)
            FROM inscripcions i INNER JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
            WHERE i.ID=? AND BINARY i.DNI=BINARY ? LIMIT 2");
        try {
            if (!$stmt->bind_param('is', $source['id'], $dni) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Context original no disponible', 503);
            }
            if ($stmt->num_rows === 1) {
                if (!$stmt->bind_result($elapsed, $atCancellation) || $stmt->fetch() !== true) {
                    throw new RuntimeException('Lectura del context incompleta', 503);
                }
                // Original modal displays days at cancellation, else elapsed since start (min 0).
                $days = $atCancellation !== null ? (int) $atCancellation
                    : ($elapsed === null ? null : max(0, (int) $elapsed));
            }
        } finally {
            $stmt->close();
        }

        // Match the original same-course/same-related-invoice history; for
        // pre-2015 rows it used the presence of a payment date. A missing
        // relation must not join unrelated empty invoice references.
        if ($invoice !== null && (trim($invoice) === '' || trim($invoice) === '0')) $invoice = null;
        $stmt = self::prepare($db, "SELECT i.ID, i.DNI, i.ANY, i.MES, i.DATA_INSC, i.PAGAMENT,
            i.OBSERVACIONS, i.`DATA PAG`, i.MOTIU_BAIXA, c.DATAI,
            DATEDIFF(i.DATA_BAIXA,i.DATA_INSC), DATEDIFF(i.DATA_BAIXA,c.DATAI)
            FROM inscripcions i INNER JOIN curs c ON c.ANY=i.ANY AND c.CURS=i.CURS AND c.MES=i.MES
            WHERE BINARY i.DNI=BINARY ? AND BINARY i.CURS=BINARY ? AND i.ID!=?
              AND UPPER(i.`INSC CURS`)!='D'
              AND ((i.ANY>=2015 AND ? IS NOT NULL AND ?!='' AND BINARY i.FACTURA_RELACIONADA=BINARY ?)
                OR (i.ANY<2015 AND i.`DATA PAG` IS NOT NULL))
            ORDER BY i.ANY DESC, i.MES DESC, i.ID DESC LIMIT 101");
        try {
            if (!$stmt->bind_param('ssisss', $dni, $source['course'], $source['id'], $invoice, $invoice, $invoice)
                || !$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($id, $foundDni, $year, $month, $enrolled, $paid,
                    $notes, $paymentDate, $reason, $start, $daysFromEnrollment, $daysFromStart)) {
                throw new RuntimeException('Històric de canvi no disponible', 503);
            }
            if ($stmt->num_rows > 100) {
                return ['days_elapsed' => $days, 'history_status' => 'REVIEW', 'history' => []];
            }
            $rows = [];
            $seen = [];
            while (($ok = $stmt->fetch()) === true) {
                if ((string) $foundDni !== $dni || isset($seen[(int) $id])) {
                    return ['days_elapsed' => $days, 'history_status' => 'REVIEW', 'history' => []];
                }
                $seen[(int) $id] = true;
                $rowDays = null;
                if ($enrolled !== null && $start !== null) {
                    $rowDays = (string) $enrolled > (string) $start
                        ? ($daysFromEnrollment === null ? null : (int) $daysFromEnrollment)
                        : ($daysFromStart === null ? null : max(0, (int) $daysFromStart));
                }
                $rows[] = [
                    'year' => (string) $year,
                    'month' => (string) $month,
                    'enrolled_at' => $enrolled === null ? null : (string) $enrolled,
                    'days' => $rowDays,
                    'paid_projection' => $paid === null ? null : (string) $paid,
                    'payment_date' => $paymentDate === null || (string) $paymentDate === '0000-00-00 00:00:00'
                        ? null : (string) $paymentDate,
                    'observations' => $notes === null ? null : (string) $notes,
                    'reason' => $reason === null ? null : (string) $reason,
                ];
            }
            if ($ok === false || count($rows) !== (int) $stmt->num_rows) {
                throw new RuntimeException('Lectura de l’històric incompleta', 503);
            }
            return [
                'days_elapsed' => $days,
                'history_status' => $invoice === null || trim($invoice) === '' || $invoice === '0'
                    ? 'NO_VERIFIED_RELATION' : 'LEGACY_MATCH_ONLY',
                'history' => $rows,
            ];
        } finally {
            $stmt->close();
        }
    }
}
