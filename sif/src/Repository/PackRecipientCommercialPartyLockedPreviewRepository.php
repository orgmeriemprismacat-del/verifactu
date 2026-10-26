<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientCommercialPartyMutationGuard;
use Prisma\Sif\Service\PackRecipientCommercialPartyReferenceGuard;

/**
 * UC-088: read-only transactional preparation. This verifies rows from SIF,
 * not browser projections. No INSERT/UPDATE, invoice, DS_ORDER or bank action.
 *
 * Caller must own transaction. The returned preview is not a checkout
 * confirmation: the writer must validate authenticated PAY confirmation and
 * repeat reads/CAS inside one transaction before any mutation (DEC-UC088-02).
 */
final class PackRecipientCommercialPartyLockedPreviewRepository
{
    /** @param array<string,mixed> $prepared output of pure command preparation */
    public function inspectLocked(PDO $db, array $prepared): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('UC088 commercial party preview requires SIF transaction');
        }
        $operation = $prepared['uuid_operation'] ?? null;
        $idpag = $prepared['idpag'] ?? null;
        $partyKey = $prepared['party_key'] ?? null;
        if (!is_string($operation)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $operation) !== 1
            || !is_int($idpag) || $idpag <= 0
            || !is_string($partyKey)
            || preg_match('/^fiscal-inscription-nif:[a-f0-9]{32}$/D', $partyKey) !== 1) {
            throw SifException::validation('UC088 preview has invalid frozen operation key');
        }

        // Lock the operation before related rows. Never use PAY's recipient map.
        $operationRows = $this->read($db,
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, STATUS, CURRENCY,
                    CLASSIFICATION, UUID_INTENT, UUID_PAYMENT, UUID_FACTURA
               FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE',
            [$operation]);
        if (count($operationRows) !== 1) {
            throw SifException::conflict('UC088 commercial operation is not unique');
        }
        // An in-flight bank intent may not be linked to the operation yet.
        foreach ([
            ["SELECT UUID_INTENT FROM redsys_payment_intent
                WHERE IDPAG = ? AND SOURCE_TYPE = 'PACK'
                ORDER BY UUID_INTENT LIMIT 1 FOR UPDATE", [$idpag]],
            ['SELECT DS_ORDER FROM redsys_notifications
                WHERE IDPAG = ? ORDER BY DS_ORDER LIMIT 1 FOR UPDATE', [$idpag]],
            ['SELECT UUID_PAYMENT FROM payment_transaction
                WHERE IDPAG = ? ORDER BY UUID_PAYMENT LIMIT 1 FOR UPDATE', [$idpag]],
            ["SELECT UUID_FACTURA FROM fact_rels
                WHERE SOURCE_TYPE = 'PACK' AND IDPAG = ?
                ORDER BY UUID_FACTURA LIMIT 1 FOR UPDATE", [$idpag]],
        ] as [$sql, $parameters]) {
            if ($this->read($db, $sql, $parameters) !== []) {
                throw SifException::conflict('UC088 fiscal party mutation requires history-aware reconciliation');
            }
        }
        $lines = $this->read($db,
            'SELECT UUID_LINE, NET_AMOUNT, PARTICIPANT_PARTY_KEY, SNAPSHOT_JSON
               FROM commercial_operation_line WHERE UUID_OPERATION = ?
               ORDER BY ORDRE FOR UPDATE', [$operation]);
        if (count($lines) < 2 || count($lines) > 500) {
            throw SifException::conflict('UC088 commercial family incomplete');
        }
        // No linked F1 may be silently moved to another fiscal recipient.
        if ($this->read($db,
            'SELECT l.FACTURA_LINE_ID FROM operation_line_invoice_link l
               JOIN commercial_operation_line c ON c.UUID_LINE = l.UUID_LINE
              WHERE c.UUID_OPERATION = ?
              ORDER BY l.FACTURA_LINE_ID LIMIT 1 FOR UPDATE', [$operation]) !== []) {
            throw SifException::conflict('UC088 prior invoice linkage requires review');
        }
        $party = $this->read($db,
            'SELECT PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO, EMAIL, SNAPSHOT_JSON
               FROM commercial_operation_party
              WHERE UUID_OPERATION = ? AND PARTY_KEY = ?
              ORDER BY PARTY_ROLE FOR UPDATE', [$operation, $partyKey]);

        // Validate the REFERENCES of every commercial line, including
        // unselected lines, against actual locked SIF party rows. A legacy
        // PAYER marker is NOT a fiscal recipient, but must still refer to a
        // real PAYER; a BILLING_RECIPIENT marker must refer to the matching
        // frozen recipient identity. Never trust key prefixes alone.
        $allParties = $this->read($db,
            'SELECT UUID_OPERATION, PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO
               FROM commercial_operation_party
              WHERE UUID_OPERATION = ?
              ORDER BY PARTY_KEY, PARTY_ROLE FOR UPDATE', [$operation]);
        PackRecipientCommercialPartyReferenceGuard::assertComplete(
            $operation, $lines, $allParties
        );

        // Always inspect the complete SIF family, not only selected rows.
        foreach ($lines as $line) {
            $raw = $line['SNAPSHOT_JSON'] ?? null;
            $snapshot = is_string($raw) ? json_decode($raw, true) : null;
            $id = is_array($snapshot) ? ($snapshot['source_id'] ?? null) : null;
            if (!is_int($id) || $id <= 0) {
                throw SifException::conflict('UC088 missing frozen commercial enrollment');
            }
            foreach ([
                ["SELECT UUID_FACTURA FROM factura_linia
                    WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
                    ORDER BY ID LIMIT 1 FOR UPDATE", [$id]],
                ["SELECT UUID_FACTURA FROM fact_rels
                    WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
                    ORDER BY ID LIMIT 1 FOR UPDATE", [$id]],
            ] as [$sql, $args]) {
                if ($this->read($db, $sql, $args) !== []) {
                    throw SifException::conflict('UC088 historical invoice cannot be silently rebound');
                }
            }
        }

        return PackRecipientCommercialPartyMutationGuard::inspect(
            $prepared, $operationRows[0], $lines, $party
        );
    }

    /** @return list<array<string,mixed>> */
    private function read(PDO $db, string $sql, array $params): array
    {
        $query = $db->prepare($sql);
        if ($query === false || !$query->execute($params)) {
            throw SifException::conflict('UC088 SIF locked read failed');
        }
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::conflict('UC088 SIF locked rows unavailable');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw SifException::conflict('UC088 SIF locked row malformed');
            }
        }
        return $rows;
    }
}
