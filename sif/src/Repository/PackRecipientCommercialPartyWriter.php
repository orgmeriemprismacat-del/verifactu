<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-088: OFF-by-default SIF transaction adapter for prevalidated recipient
 * party commands. There is no public API or Redsys writer calling this class.
 * The CALLER must prove legal fiscal eligibility and hold the locked full
 * commercial operation scope in this same PDO transaction.
 *
 * Not a payment-intent or invoice writer. Fails closed for prior issued or
 * bank-linked operations, conflicting recipient parties and duplicate lines.
 */
final class PackRecipientCommercialPartyWriter
{
    /**
     * @param array<string,mixed> $prepared from PackRecipientCommercialPartyPreparation
     * @param array<string,mixed> $authorization trusted SIF fiscal entitlement record,
     *   not data accepted directly from browser or PAY.
     */
    public function apply(PDO $db, array $prepared, array $authorization): array
    {
        // HARD NO-GO until SIF legal entitlement is actually persisted and
        // checked independently of the caller's authorization array. A flag
        // alone cannot transform an untrusted source label into fiscal proof.
        throw SifException::conflict(
            'UC088 fiscal party writer unavailable until trusted entitlement verification exists'
        );
        if (getenv('SIF_UC088_FISCAL_PARTY_WRITER_ENABLED') !== '1') {
            throw SifException::conflict('UC088 fiscal party writer is disabled');
        }
        if (!$db->inTransaction()) {
            throw SifException::conflict('UC088 fiscal party writer requires enclosing transaction');
        }
        $operation = $prepared['uuid_operation'] ?? null;
        $recipientKey = $prepared['recipient_key'] ?? null;
        $nif = $prepared['recipient']['nif'] ?? null;
        $partyKey = $prepared['party_key'] ?? null;
        $commands = $prepared['commands'] ?? null;
        if (!is_string($operation)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $operation) !== 1
            || !is_string($recipientKey) || !is_string($nif)
            || $recipientKey !== 'NIF:' . $nif
            || preg_match('/^[A-Z0-9]{9}$/D', $nif) !== 1
            || !is_string($partyKey)
            || $partyKey !== 'fiscal-inscription-nif:' . substr(hash('sha256', $recipientKey), 0, 32)
            || !is_int($prepared['idpag'] ?? null)
            || $prepared['idpag'] <= 0
            || !is_array($commands) || !array_is_list($commands) || $commands === []
            || count($commands) > 500) {
            throw SifException::conflict('UC088 fiscal party command is not canonical');
        }
        // Authorization is a separate, server-side decision, with a verified
        // matching SIF entitlement and scope. Mere hashes or PAY confirmation
        // cannot supply the required trusted provenance.
        if (($authorization['source'] ?? null) !== 'SIF_FISCAL_ENTITLEMENT_VERIFIED'
            || ($authorization['uuid_operation'] ?? null) !== $operation
            || ($authorization['recipient_key'] ?? null) !== $recipientKey
            || ($authorization['confirmed_scope_hash'] ?? null)
                !== ($prepared['confirmed_scope_hash'] ?? null)
            || ($authorization['approved_inscription_ids'] ?? null)
                !== array_column($commands, 'id_insc')) {
            throw SifException::conflict('UC088 legal fiscal recipient entitlement not verified');
        }

        $stmt = $db->prepare(
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, STATUS, UUID_FACTURA,
                    UUID_INTENT, UUID_PAYMENT
               FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE'
        );
        $stmt->execute([$operation]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $idpag = $prepared['idpag'];
        if (!is_array($row) || ($row['SOURCE_TYPE'] ?? null) !== 'PACK_PAYMENT'
            || ($row['SOURCE_ID'] ?? null) === null
            || preg_match('/^IDPAG:' . $idpag . '\|PACK:[1-9][0-9]*$/D',
                (string) $row['SOURCE_ID']) !== 1
            || ($row['STATUS'] ?? null) !== 'READY_FOR_PAYMENT'
            || self::set($row['UUID_FACTURA'] ?? null)
            || self::set($row['UUID_INTENT'] ?? null)
            || self::set($row['UUID_PAYMENT'] ?? null)) {
            throw SifException::conflict('UC088 cannot rewrite an issued or bank-linked PACK operation');
        }

        // A party-role key can have multiple rows historically. Never change
        // one that already has an incompatible confirmed recipient.
        $party = $db->prepare(
            'SELECT PARTY_ROLE, NIF_CIF, NOM_RAO, EMAIL
               FROM commercial_operation_party
              WHERE UUID_OPERATION = ? AND PARTY_KEY = ?
              ORDER BY PARTY_ROLE FOR UPDATE'
        );
        $party->execute([$operation, $partyKey]);
        $existingParties = $party->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($existingParties)) {
            throw SifException::conflict('UC088 cannot lock recipient party state');
        }
        foreach ($existingParties as $entry) {
            if (($entry['PARTY_ROLE'] ?? null) !== 'BILLING_RECIPIENT'
                || ($entry['NIF_CIF'] ?? null) !== $nif
                || ($entry['NOM_RAO'] ?? null) !== ($prepared['recipient']['name'] ?? null)
                || ($entry['EMAIL'] ?? null) !== ($prepared['recipient']['email'] ?? null)) {
                throw SifException::conflict('UC088 conflicting frozen fiscal party');
            }
        }
        if (count($existingParties) > 1) {
            throw SifException::conflict('UC088 duplicated frozen fiscal party');
        }
        $lineIds = [];
        foreach ($commands as $command) {
            $uuid = $command['uuid_line'] ?? null;
            $id = $command['id_insc'] ?? null;
            $net = $command['commercial_net_amount'] ?? null;
            if (!is_string($uuid)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1
                || !is_int($id) || $id <= 0 || isset($lineIds[$id])
                || ($command['party_key'] ?? null) !== $partyKey
                || !is_string($net)
                || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $net) !== 1) {
                throw SifException::conflict('UC088 selected commercial line command is invalid');
            }
            $lineIds[$id] = true;
            $select = $db->prepare(
                'SELECT UUID_LINE, PARTICIPANT_PARTY_KEY, NET_AMOUNT, SNAPSHOT_JSON
                   FROM commercial_operation_line
                  WHERE UUID_OPERATION = ? AND UUID_LINE = ? FOR UPDATE'
            );
            $select->execute([$operation, $uuid]);
            $line = $select->fetch(PDO::FETCH_ASSOC);
            $snapshot = is_array($line)
                ? json_decode((string) ($line['SNAPSHOT_JSON'] ?? ''), true) : null;
            if (!is_array($line) || !is_array($snapshot)
                || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO'
                || ($snapshot['source_id'] ?? null) !== $id
                || (string) ($line['NET_AMOUNT'] ?? '') !== $net) {
                throw SifException::conflict('UC088 selected line does not match frozen price/enrollment');
            }
            // The original legacy payer remains a separate party, but only
            // an unissued/unreserved line may be linked to a selected recipient.
            $currentKey = $line['PARTICIPANT_PARTY_KEY'] ?? null;
            if ($currentKey === $partyKey) {
                continue; // deterministic idempotent retry within approved scope
            }
            if (!is_string($currentKey)
                || !str_starts_with($currentKey, 'legacy-nif-sha256:')) {
                throw SifException::conflict('UC088 selected line already has another fiscal owner');
            }
        }

        if ($existingParties === []) {
            $insert = $db->prepare(
                'INSERT INTO commercial_operation_party
                    (UUID_OPERATION, PARTY_KEY, PARTY_ROLE, LEGACY_PERSON_ID,
                     NIF_CIF, NOM_RAO, EMAIL, PRODUCT_CODE, PRODUCT_EDITION,
                     LINE_AMOUNT, SNAPSHOT_JSON)
                 VALUES (?, ?, ?, NULL, ?, ?, ?, NULL, NULL, NULL, ?)'
            );
            $insert->execute([
                $operation, $partyKey, 'BILLING_RECIPIENT', $nif,
                $prepared['recipient']['name'], $prepared['recipient']['email'],
                json_encode([
                    'source' => 'UC088_FISCAL_RECIPIENT_VERIFIED',
                    'idpag' => $idpag,
                    'confirmed_scope_hash' => $prepared['confirmed_scope_hash'],
                ], JSON_THROW_ON_ERROR)
            ]);
        }
        foreach ($commands as $command) {
            $update = $db->prepare(
                'UPDATE commercial_operation_line
                    SET PARTICIPANT_PARTY_KEY = ?
                  WHERE UUID_OPERATION = ? AND UUID_LINE = ?
                    AND PARTICIPANT_PARTY_KEY LIKE ?'
            );
            $update->execute([
                $partyKey, $operation, $command['uuid_line'], 'legacy-nif-sha256:%'
            ]);
            if ($update->rowCount() > 1) {
                throw SifException::conflict('UC088 unexpected multiple commercial line updates');
            }
        }
        return [
            'uuid_operation' => $operation,
            'party_key' => $partyKey,
            'recipient_key' => $recipientKey,
            'assigned_inscription_ids' => array_keys($lineIds),
        ];
    }

    private static function set(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }
}
