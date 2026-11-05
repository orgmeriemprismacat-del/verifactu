<?php

declare(strict_types=1);

/**
 * Read-only boundary for the JASOM novice secretary decision in the WEB DB.
 *
 * The legacy writer Intranet::sendMsgValidatCurosProfessorNovell() updates
 * recent_titulat.VALIDAT through ConnexioWeb, whose configuration is
 * parametres-connexio-web.php, NOT parametres-connexio-intranet.php.
 *
 * Deployment must supply the private config alongside the intranet app.
 * This class never sends mail, changes a decision or projects to SIF.
 */
final class LegacyNoviceValidationLookup
{
    public function status(int $idInsc): int
    {
        if ($idInsc <= 0) {
            throw new InvalidArgumentException('Invalid enrollment id');
        }

        $configPath = dirname(__DIR__) . '/parametres-connexio-web.php';
        if (!is_file($configPath)) {
            throw new RuntimeException('Legacy web database configuration is unavailable');
        }

        require $configPath;
        if (!isset($servidor, $usuari, $pw, $bbdd)) {
            throw new RuntimeException('Legacy web database configuration is incomplete');
        }

        $db = new mysqli($servidor, $usuari, $pw, $bbdd);
        try {
            if ($db->connect_errno || !$db->set_charset('utf8mb4')) {
                throw new RuntimeException('Could not establish a trusted UTF-8 WEB connection');
            }
            $stmt = $db->prepare(
                "SELECT r.VALIDAT
                 FROM recent_titulat r
                 JOIN inscripcions i ON i.ID = r.ID_INSC
                 WHERE r.ID_INSC = ? AND i.CURS = 'JASOM'
                 LIMIT 2"
            );
            if ($stmt === false) {
                throw new RuntimeException('Could not prepare novice validation lookup');
            }

            try {
                if (!$stmt->bind_param('i', $idInsc) || !$stmt->execute()) {
                    throw new RuntimeException('Could not execute novice validation lookup');
                }

                if (!$stmt->store_result()) {
                    throw new RuntimeException('Could not buffer JASOM novice validation status');
                }
                if ($stmt->num_rows !== 1) {
                    throw new RuntimeException('A single JASOM novice validation row is required');
                }

                if (!$stmt->bind_result($status) || $stmt->fetch() !== true) {
                    throw new RuntimeException('Could not read JASOM novice validation status');
                }

                if (!in_array($status, [0, 1, 2, '0', '1', '2'], true)) {
                    throw new RuntimeException('Invalid novice validation status');
                }
                return (int) $status;
            } finally {
                $stmt->close();
            }
        } finally {
            $db->close();
        }
    }
}
