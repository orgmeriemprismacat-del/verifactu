<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';

/**
 * One read-only WEB enrollment, using the existing environment-selected
 * database account. No cross-person data is returned to the browser.
 */
final class IntranetPendingNoticeWebReader
{
    public static function forEnrollment(int $idInsc): array
    {
        if ($idInsc <= 0) {
            throw new RuntimeException('INTRA_NOTICE_ENROLLMENT_ID_INVALID', 422);
        }
        $db = new ConnexioWeb();
        try {
            $db->connectarBD();
            $stmt = $db->prepare(
                'SELECT i.ID, i.A_PAGAR, i.PAGAMENT, i.IDPAG, i.TIPUS_INSC, i.`INSC CURS`, i.ENTITAT '
                . 'FROM inscripcions i INNER JOIN curs c ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES '
                . "WHERE i.ID=? AND i.`INSC CURS`='0' AND c.ESTAT='P' AND c.CURS NOT LIKE '%0%' LIMIT 2"
            );
            $stmt->bind_param('i', $idInsc);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('INTRA_NOTICE_ENROLLMENT_NOT_UNIQUE_OR_MISSING', 404);
            }
            $stmt->bind_result($id, $amountDue, $paid, $idpag, $kind, $academic, $entity);
            if (!$stmt->fetch()) {
                throw new RuntimeException('INTRA_NOTICE_WEB_READ_FAILED', 503);
            }
            $db->closeStmt();

            $shared = false;
            if (is_scalar($idpag) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $idpag) === 1
                && (float) $idpag <= 2147483647) {
                $stmt = $db->prepare('SELECT ID FROM inscripcions WHERE IDPAG = ? LIMIT 2');
                $stmt->bind_param('i', $idpag);
                $stmt->execute();
                $stmt->store_result();
                $stmt->bind_result($otherId);
                $count = 0;
                while ($stmt->fetch()) {
                    $count++;
                    if ((int) $otherId !== $idInsc) $shared = true;
                }
                if ($count !== 1) $shared = true;
                $db->closeStmt();
            }

            return [
                'ID' => (int) $id,
                'A_PAGAR' => $amountDue,
                'PAGAMENT' => $paid,
                'IDPAG' => $idpag,
                'TIPUS_INSC' => $kind,
                'ENTITAT' => $entity,
                'INSC CURS' => $academic,
                'idpag_shared' => $shared,
            ];
        } finally {
            $db->desconectarBD();
        }
    }
}
