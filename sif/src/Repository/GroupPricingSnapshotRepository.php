<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class GroupPricingSnapshotRepository
{
    public function createOrReuse(
        \PDO $db,
        string $uuidFactura,
        int $idpag,
        array $pricing
    ): array {
        $uuidFactura = strtolower(trim($uuidFactura));
        if ($uuidFactura === '' || $idpag <= 0) {
            throw SifException::validation('Group pricing snapshot requires invoice and IDPAG');
        }

        $normalized = $this->normalize($pricing);
        $existing = $this->findByInvoice($db, $uuidFactura, true);
        if ($existing !== null) {
            $this->assertMatches($existing, $idpag, $normalized);

            return $this->result($existing, true);
        }

        $snapshotJson = json_encode(
            $normalized,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION
            | JSON_THROW_ON_ERROR
        );

        try {
            $db->prepare(
                'INSERT INTO group_pricing_snapshot (
                    UUID_FACTURA, IDPAG, SOURCE_TYPE, ID_PREU,
                    PARTICIPANT_COUNT, TIER_MIN, TIER_MAX,
                    UNIT_BASE_AMOUNT, UNIT_GROUP_AMOUNT,
                    GROUP_CREATED_FROM, GROUP_CREATED_TO,
                    BASE_VALID_FROM, BASE_VALID_TO,
                    TIER_VALID_FROM, TIER_VALID_TO,
                    RULE_HASH, SNAPSHOT_JSON
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $uuidFactura,
                $idpag,
                $normalized['source'],
                $normalized['id_preu'],
                $normalized['participant_count'],
                $normalized['tier_min'],
                $normalized['tier_max'],
                $normalized['unit_base_amount'],
                $normalized['unit_group_amount'],
                $normalized['group_created_from'],
                $normalized['group_created_to'],
                $normalized['base_valid_from'],
                $normalized['base_valid_to'],
                $normalized['tier_valid_from'],
                $normalized['tier_valid_to'],
                $normalized['rule_hash'],
                $snapshotJson,
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByInvoice($db, $uuidFactura, true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertMatches($existing, $idpag, $normalized);

            return $this->result($existing, true);
        }

        $created = $this->findByInvoice($db, $uuidFactura, true);
        if ($created === null) {
            throw new \RuntimeException('Created group pricing snapshot could not be loaded');
        }

        return $this->result($created, false);
    }

    public function findByInvoice(
        \PDO $db,
        string $uuidFactura,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM group_pricing_snapshot WHERE UUID_FACTURA = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([strtolower(trim($uuidFactura))]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function normalize(array $pricing): array
    {
        foreach ([
            'source',
            'id_preu',
            'participant_count',
            'tier_min',
            'unit_base_amount',
            'unit_group_amount',
            'rule_hash',
        ] as $field) {
            if (!array_key_exists($field, $pricing)
                || $pricing[$field] === null
                || $pricing[$field] === ''
            ) {
                throw SifException::validation('Missing group pricing snapshot field ' . $field);
            }
        }

        $source = trim((string) $pricing['source']);
        $idPreu = (int) $pricing['id_preu'];
        $participantCount = (int) $pricing['participant_count'];
        $tierMin = (int) $pricing['tier_min'];
        $tierMax = ($pricing['tier_max'] ?? null) === null
            || (string) ($pricing['tier_max'] ?? '') === ''
                ? null
                : (int) $pricing['tier_max'];
        $base = $this->money($pricing['unit_base_amount']);
        $group = $this->money($pricing['unit_group_amount']);
        $ruleHash = strtolower(trim((string) $pricing['rule_hash']));

        if ($source !== 'descomptes_grup'
            || $idPreu <= 0
            || $participantCount <= 0
            || $tierMin <= 0
            || $participantCount < $tierMin
            || ($tierMax !== null
                && ($tierMax < $tierMin || $participantCount > $tierMax))
            || $this->cents($base) <= 0
            || $this->cents($group) <= 0
            || $this->cents($group) > $this->cents($base)
            || preg_match('/^[a-f0-9]{64}$/D', $ruleHash) !== 1
        ) {
            throw SifException::validation('Invalid group pricing snapshot');
        }

        $normalized = [
            'source' => $source,
            'id_preu' => $idPreu,
            'participant_count' => $participantCount,
            'tier_min' => $tierMin,
            'tier_max' => $tierMax,
            'unit_base_amount' => $base,
            'unit_group_amount' => $group,
            'group_created_from' => $this->optionalDate($pricing['group_created_from'] ?? null),
            'group_created_to' => $this->optionalDate($pricing['group_created_to'] ?? null),
            'base_valid_from' => $this->optionalDate($pricing['base_valid_from'] ?? null),
            'base_valid_to' => $this->optionalDate($pricing['base_valid_to'] ?? null),
            'tier_valid_from' => $this->optionalDate($pricing['tier_valid_from'] ?? null),
            'tier_valid_to' => $this->optionalDate($pricing['tier_valid_to'] ?? null),
        ];

        $hashPayload = $normalized;
        ksort($hashPayload, SORT_STRING);
        $calculatedHash = hash(
            'sha256',
            json_encode(
                $hashPayload,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
            )
        );

        if (!hash_equals($calculatedHash, $ruleHash)) {
            throw SifException::conflict('Group pricing snapshot hash mismatch');
        }

        $normalized['rule_hash'] = $ruleHash;
        ksort($normalized, SORT_STRING);

        return $normalized;
    }

    private function assertMatches(array $existing, int $idpag, array $pricing): void
    {
        $snapshot = json_decode((string) ($existing['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)) {
            throw SifException::conflict('Stored group pricing snapshot is invalid');
        }

        $storedNormalized = $this->normalize($snapshot);
        if ((int) ($existing['IDPAG'] ?? 0) !== $idpag
            || (string) ($existing['RULE_HASH'] ?? '') !== $pricing['rule_hash']
            || $storedNormalized !== $pricing
        ) {
            throw SifException::conflict(
                'Group pricing snapshot invoice already exists with different payload'
            );
        }
    }

    private function result(array $row, bool $reused): array
    {
        return [
            'uuid_factura' => (string) $row['UUID_FACTURA'],
            'idpag' => (int) $row['IDPAG'],
            'id_preu' => (int) $row['ID_PREU'],
            'participant_count' => (int) $row['PARTICIPANT_COUNT'],
            'rule_hash' => (string) $row['RULE_HASH'],
            'idempotency_reused' => $reused,
        ];
    }

    private function money(mixed $value): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid group pricing money value');
        }

        [$euros, $decimal] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros
            . '.'
            . str_pad($decimal, 2, '0');
    }

    private function cents(string $value): int
    {
        [$euros, $decimal] = explode('.', $value, 2);

        return ((int) $euros * 100) + (int) $decimal;
    }

    private function optionalDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}
