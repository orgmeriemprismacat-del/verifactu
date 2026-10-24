<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088 — pure final collision guard before a FUTURE authorized SIF writer.
 *
 * Receives a whole locked operation/party/line projection from a SIF adapter.
 * This class does NOT attest that those locks/rows are authentic, that the
 * fiscal recipient is legally entitled, or that PAY has bank authority.
 * A future writer must prove all of that independently, inside a transaction,
 * and use CAS updates on the exact locked rows.
 *
 * This function returns DATA, never SQL, DS_ORDER, UUID_PAYMENT or an invoice.
 */
final class PackRecipientCommercialPartyMutationGuard
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';
    private const MONEY = '/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D';

    /**
     * @param array<string,mixed> $prepared Exact pure party commands
     * @param array<string,mixed> $operation One locked commercial_operation row
     * @param list<array<string,mixed>> $lines Complete locked operation line family
     * @param list<array<string,mixed>> $parties Complete locked parties for the recipient key
     * @return array{uuid_operation:string,recipient_key:string,party_key:string,
     *   action:string,bind_lines:list<array{uuid_line:string,from_party_key:string,
     *   to_party_key:string}>,selected_ids:list<int>,untouched_ids:list<int>}
     */
    public static function inspect(
        array $prepared,
        array $operation,
        array $lines,
        array $parties
    ): array {
        $operationId = $prepared['uuid_operation'] ?? null;
        $idpag = $prepared['idpag'] ?? null;
        $key = $prepared['recipient_key'] ?? null;
        $partyKey = $prepared['party_key'] ?? null;
        $nif = $prepared['recipient']['nif'] ?? null;
        $name = $prepared['recipient']['name'] ?? null;
        $email = $prepared['recipient']['email'] ?? null;
        $hash = $prepared['confirmed_scope_hash'] ?? null;
        $commands = $prepared['commands'] ?? null;
        $receiptAmount = $prepared['receipt_amount'] ?? null;
        $untouched = $prepared['unselected_inscriptions'] ?? null;
        if (!is_string($operationId) || preg_match(self::UUID, $operationId) !== 1
            || !is_int($idpag) || $idpag < 1
            || !is_string($key) || !preg_match('/^NIF:[A-Z0-9]{9}$/D', $key)
            || !is_string($nif) || $key !== 'NIF:' . $nif
            || !is_string($partyKey)
            || $partyKey !== 'fiscal-inscription-nif:' . substr(hash('sha256', $key), 0, 32)
            || !FiscalTextXmlGuard::hasMeaningfulXmlCharacters($name)
            || (int) preg_match_all('/./us', $name) > 120
            || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
            || !is_string($receiptAmount) || !preg_match(self::MONEY, $receiptAmount)
            || $receiptAmount === '0.00'
            || !is_array($commands) || !array_is_list($commands)
            || $commands === [] || count($commands) > 500
            || !is_array($untouched) || !array_is_list($untouched)
            || !array_is_list($lines) || count($lines) < 2 || count($lines) > 500
            || !array_is_list($parties) || count($parties) > 1) {
            throw SifException::validation('Invalid fiscal recipient mutation preview');
        }
        if (($operation['UUID_OPERATION'] ?? null) !== $operationId
            || ($operation['SOURCE_TYPE'] ?? null) !== 'PACK_PAYMENT'
            || ($operation['STATUS'] ?? null) !== 'READY_FOR_PAYMENT'
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || ($operation['CLASSIFICATION'] ?? null) !== 'BILLABLE'
            || !is_string($operation['SOURCE_ID'] ?? null)
            || preg_match('/^IDPAG:' . $idpag . '\|PACK:[1-9][0-9]*$/D', $operation['SOURCE_ID']) !== 1) {
            throw SifException::conflict('Fiscal party command differs from locked PACK operation');
        }
        foreach (['UUID_INTENT','UUID_PAYMENT','UUID_FACTURA'] as $field) {
            if (($operation[$field] ?? null) !== null
                && ($operation[$field] ?? null) !== '') {
                throw SifException::conflict('Cannot bind fiscal receiver on bank-linked or issued PACK');
            }
        }
        $byId = [];
        $byUuid = [];
        foreach ($lines as $line) {
            $uuid = $line['UUID_LINE'] ?? null;
            $snapshotRaw = $line['SNAPSHOT_JSON'] ?? null;
            if (!is_string($uuid) || preg_match(self::UUID, $uuid) !== 1
                || !is_string($snapshotRaw)
                || !is_string($line['NET_AMOUNT'] ?? null)
                || preg_match(self::MONEY, $line['NET_AMOUNT']) !== 1
                || !is_string($line['PARTICIPANT_PARTY_KEY'] ?? null)
                || $line['PARTICIPANT_PARTY_KEY'] === '' || isset($byUuid[$uuid])) {
                throw SifException::conflict('Incomplete locked commercial line or fiscal owner');
            }
            try {
                $snapshot = json_decode($snapshotRaw, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict('Malformed frozen commercial line');
            }
            $id = is_array($snapshot) ? ($snapshot['source_id'] ?? null) : null;
            if (!is_int($id) || $id < 1 || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO'
                || isset($byId[$id])) {
                throw SifException::conflict('Duplicate or missing immutable enrollment identity');
            }
            $byUuid[$uuid] = $id;
            $byId[$id] = $line;
        }

        $selected = [];
        $bind = [];
        $already = 0;
        $allocatedCents = 0;
        foreach ($commands as $command) {
            $id = $command['id_insc'] ?? null;
            $uuid = $command['uuid_line'] ?? null;
            $net = $command['commercial_net_amount'] ?? null;
            $allocation = $command['receipt_allocation'] ?? null;
            if (!is_int($id) || $id < 1 || isset($selected[$id])
                || !is_string($uuid) || !isset($byUuid[$uuid]) || $byUuid[$uuid] !== $id
                || ($command['party_key'] ?? null) !== $partyKey
                || !is_string($net) || !preg_match(self::MONEY, $net)
                || !is_string($allocation) || !preg_match(self::MONEY, $allocation)
                || $allocation === '0.00' || !isset($byId[$id])
                || $byId[$id]['NET_AMOUNT'] !== $net
                || self::cents($allocation) > self::cents($net)) {
                throw SifException::conflict('Selected fiscal binding changes immutable price or line');
            }
            $selected[$id] = true;
            $allocatedCents += self::cents($allocation);
            $current = $byId[$id]['PARTICIPANT_PARTY_KEY'];
            if ($current === $partyKey) {
                ++$already;
            } elseif (str_starts_with($current, 'legacy-nif-sha256:')) {
                $bind[] = [
                    'uuid_line' => $uuid, 'from_party_key' => $current,
                    'to_party_key' => $partyKey,
                ];
            } else {
                throw SifException::conflict('Selected enrollment has a conflicting existing fiscal owner');
            }
        }
        if ($allocatedCents !== self::cents($receiptAmount)) {
            throw SifException::conflict('Fiscal recipient party selected allocations differ from exact receipt');
        }
        if ($already !== 0 && $bind !== []) {
            throw SifException::conflict('Partially applied fiscal binding needs operator reconciliation');
        }
        $unselectedIds = [];
        foreach ($untouched as $id) {
            if (!is_int($id) || $id < 1 || isset($unselectedIds[$id])
                || !isset($byId[$id]) || isset($selected[$id])) {
                throw SifException::conflict('Unselected fiscal family membership is inconsistent');
            }
            $unselectedIds[$id] = true;
        }
        if (count($selected) + count($unselectedIds) !== count($byId)) {
            throw SifException::conflict('Fiscal binding omitted a commercial enrollment');
        }
        $selectedIds = array_keys($selected);
        $untouchedIds = array_keys($unselectedIds);
        sort($selectedIds, SORT_NUMERIC);
        sort($untouchedIds, SORT_NUMERIC);
        if ($selectedIds !== array_column($commands, 'id_insc')
            || $untouchedIds !== $untouched) {
            throw SifException::conflict('Fiscal binding membership is not canonical');
        }
        if ($parties !== []) {
            $p = $parties[0];
            $snapshotRaw = $p['SNAPSHOT_JSON'] ?? null;
            $stored = is_string($snapshotRaw) ? json_decode($snapshotRaw, true) : null;
            if (($p['PARTY_ROLE'] ?? null) !== 'BILLING_RECIPIENT'
                || ($p['PARTY_KEY'] ?? null) !== $partyKey
                || ($p['NIF_CIF'] ?? null) !== $nif
                || ($p['NOM_RAO'] ?? null) !== $name
                || ($p['EMAIL'] ?? null) !== $email
                || !is_array($stored)
                || ($stored['confirmed_scope_hash'] ?? null) !== $hash) {
                throw SifException::conflict('Existing fiscal party differs from frozen recipient');
            }
        }
        if ($already > 0 && $parties === []) {
            throw SifException::conflict('Selected enrollment references missing fiscal party');
        }
        return [
            'uuid_operation' => $operationId,
            'recipient_key' => $key,
            'party_key' => $partyKey,
            'action' => $already > 0 ? 'ALREADY_BOUND'
                : ($parties === [] ? 'INSERT_PARTY_AND_LINK' : 'LINK_TO_EXISTING_PARTY'),
            'bind_lines' => $bind,
            'selected_ids' => $selectedIds,
            'untouched_ids' => $untouchedIds,
        ];
    }

    private static function cents(string $amount): int
    {
        [$euros, $fraction] = explode('.', $amount, 2);
        return (int) $euros * 100 + (int) $fraction;
    }
}
