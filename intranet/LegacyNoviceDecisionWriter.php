<?php

declare(strict_types=1);

/**
 * UC-111 A111-03: inert, mail-free secretary decision mutation in WEB legacy DB.
 *
 * Call ONLY with a dedicated mysqli connection from ConnexioWeb after
 * authenticating the secretary, authorizing the enrollment and binding the
 * requestId/actor/payload in a durable coordinator.
 *
 * This writer owns ONE legacy DB transaction. It does not project SIF,
 * send emails, create payment rights or implement cross-DB atomicity.
 */
final class LegacyNoviceDecisionWriter
{
    /**
     * @return array{status:'UPDATED'|'REUSED',legacy_status:int}
     */
    public function apply(mysqli $webDb, int $idInsc, int $verificat): array
    {
        if ($idInsc < 1 || !in_array($verificat, [0, 1], true)) {
            throw new InvalidArgumentException('Invalid JASOM enrollment or secretary decision.');
        }

        $desired = $verificat === 1 ? 1 : 2;

        if ($webDb->begin_transaction() !== true) {
            throw new RuntimeException('Cannot begin secretary decision transaction.');
        }

        try {
            $stmt = $webDb->prepare(
                "SELECT r.VALIDAT
                 FROM recent_titulat r
                 INNER JOIN inscripcions i ON i.ID = r.ID_INSC
                 WHERE r.ID_INSC = ? AND i.CURS = 'JASOM'
                 LIMIT 2 FOR UPDATE"
            );
            if ($stmt === false) {
                throw new RuntimeException('Cannot lock JASOM novice validation record.');
            }

            try {
                if (!$stmt->bind_param('i', $idInsc) || !$stmt->execute()) {
                    throw new RuntimeException('Cannot query JASOM novice decision.');
                }

                if (!$stmt->store_result()) {
                    throw new RuntimeException('Cannot buffer locked JASOM novice decision.');
                }
                if ($stmt->num_rows !== 1) {
                    throw new DomainException('Exactly one JASOM novice validation row is required.', 409);
                }

                if (!$stmt->bind_result($current) || $stmt->fetch() !== true) {
                    throw new RuntimeException('Cannot read locked novice decision.');
                }
            } finally {
                $stmt->close();
            }

            // mysqli can return native integers or canonical decimal strings.
            // Validate before casting: NULL, booleans and corrupt strings are
            // not pending decisions and must not become successful replays.
            if (!in_array($current, [0, 1, 2, '0', '1', '2'], true)) {
                throw new DomainException('Invalid legacy novice decision state.', 409);
            }
            $current = (int) $current;

            if ($current === $desired) {
                if (!$webDb->commit()) {
                    throw new RuntimeException('Cannot commit repeated JASOM decision.');
                }
                return ['status' => 'REUSED', 'legacy_status' => $desired];
            }

            if ($current !== 0) {
                throw new DomainException('JASOM novice decision already finalized differently.', 409);
            }

            $update = $webDb->prepare(
                'UPDATE recent_titulat
                 SET VALIDAT = ?
                 WHERE ID_INSC = ? AND VALIDAT = 0'
            );
            if ($update === false) {
                throw new RuntimeException('Cannot prepare JASOM novice decision update.');
            }

            try {
                if (!$update->bind_param('ii', $desired, $idInsc)) {
                    throw new RuntimeException('Cannot bind JASOM decision update.');
                }
                if (!$update->execute() || $update->affected_rows !== 1) {
                    throw new DomainException('JASOM decision changed concurrently.', 409);
                }
            } finally {
                $update->close();
            }

            if (!$webDb->commit()) {
                throw new RuntimeException('Cannot commit JASOM novice decision.');
            }

            return ['status' => 'UPDATED', 'legacy_status' => $desired];
        } catch (Throwable $error) {
            $webDb->rollback();
            throw $error;
        }
    }
}
