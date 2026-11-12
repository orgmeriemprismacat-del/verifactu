<?php
declare(strict_types=1);

/** JASOM read using the same environment-pinned WEB reader as the intranet. */
final class LegacyNoviceValidationLookup
{
    public function status(int $idInsc): int
    {
        if ($idInsc <= 0 || $idInsc > 2147483647) {
            throw new InvalidArgumentException('Invalid enrollment id', 422);
        }
        require_once __DIR__ . '/ConnexioWeb.php';
        $db = new ConnexioWeb();
        try {
            $db->connectarBD();
            $stmt = $db->prepare(
                "SELECT r.VALIDAT FROM recent_titulat r
                 JOIN inscripcions i ON i.ID = r.ID_INSC
                 WHERE r.ID_INSC = ? AND i.CURS = 'JASOM' LIMIT 2"
            );
            if (!$stmt->bind_param('i', $idInsc) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('UC111_WEB_READ_UNAVAILABLE', 503);
            }
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('UC111_JASOM_ROW_MISSING_OR_AMBIGUOUS', 409);
            }
            if (!$stmt->bind_result($status) || $stmt->fetch() !== true
                || !in_array($status, [0,1,2,'0','1','2'], true)) {
                throw new RuntimeException('UC111_JASOM_STATE_INVALID', 409);
            }
            $observed = (int) $status;
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC111_WEB_READ_INCOMPLETE', 503);
            }
            return $observed;
        } finally {
            $db->desconectarBD();
        }
    }
}
