<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Cross-case custody of exact original-receipt movements in UC090 families.
 *
 * A captured payer allocation is not consent and never credits/refunds funds.
 * The database PRIMARY KEY on UUID_MOVEMENT prevents concurrent claims by
 * distinct discount cases even when both previewed the same source.
 */
final class LateDiscountFamilyPayerLotReservationJournal
{
    public function reserve(\PDO $db, array $intake, string $approvalId, array $allocation): void
    {
        LateDiscountFamilyData::transaction($db);
        $expected = self::expected($intake, $approvalId, $allocation);
        foreach ($expected as $row) {
            LateDiscountFamilyData::write($db,
                'INSERT INTO uc090_family_payer_lot_reservation '
                . '(UUID_MOVEMENT,REQUEST_ID,APPROVAL_ID,ALLOCATION_HASH,LINE_REF,'
                . 'PAYER_PARTY_KEY,RETURN_CENTS,RESERVATION_HASH) VALUES (?,?,?,?,?,?,?,?)',
                array_values($row)
            );
        }
        // A successful insert is not enough: compare the locked, durable
        // original documents before an audit event can be recorded.
        $this->verify($db, $intake, $approvalId, $allocation);
    }

    public function verify(\PDO $db, array $intake, string $approvalId, array $allocation): void
    {
        LateDiscountFamilyData::transaction($db);
        $expected = self::expected($intake, $approvalId, $allocation);
        $rows = LateDiscountFamilyData::rows($db,
            'SELECT UUID_MOVEMENT,REQUEST_ID,APPROVAL_ID,ALLOCATION_HASH,LINE_REF,'
            . 'PAYER_PARTY_KEY,RETURN_CENTS,RESERVATION_HASH '
            . 'FROM uc090_family_payer_lot_reservation WHERE REQUEST_ID=? '
            . 'ORDER BY UUID_MOVEMENT LIMIT 301 FOR UPDATE',
            [$intake['request_id']]
        );
        if (count($expected) !== count($rows)) {
            throw new \DomainException('UC090 owner lot reservation missing or multiplied.');
        }
        $found = [];
        foreach ($rows as $row) {
            $uuid = LateDiscountFamilyData::uuid($row['UUID_MOVEMENT'] ?? null);
            if (isset($found[$uuid]) || !isset($expected[$uuid])) {
                throw new \DomainException('UC090 owner lot reservation has a foreign movement.');
            }
            $found[$uuid] = true;
            $want = $expected[$uuid];
            foreach ($want as $key => $value) {
                if ((string)($row[$key] ?? '') !== (string)$value) {
                    throw new \DomainException('UC090 reserved original-payer lot changed.');
                }
            }
        }
        if (count($found) !== count($expected)) {
            throw new \DomainException('UC090 owner lot reservations incomplete.');
        }
    }

    /** @return array<string,array<string,string|int>> */
    private static function expected(array $intake, string $approvalId, array $allocation): array
    {
        $request = LateDiscountFamilyData::uuid($intake['request_id'] ?? null);
        LateDiscountPayerContext::token($approvalId, 100);
        $hash = LateDiscountFamilyData::hash($allocation['allocation_fingerprint'] ?? null);
        if (($allocation['case_id'] ?? null) !== $approvalId
            || !is_array($allocation['selected_fund_lots'] ?? null)
            || !array_is_list($allocation['selected_fund_lots'])
            || $allocation['selected_fund_lots'] === []
            || count($allocation['selected_fund_lots']) > 300
            || ($allocation['status'] ?? null) !== 'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED'
            || ($allocation['payer_consent_verified'] ?? null) !== false
            || ($allocation['financial_effect_authorized'] ?? null) !== false) {
            throw new \DomainException('UC090 only immutable non-executable owner allocation is reservable.');
        }
        $expected = [];
        foreach ($allocation['selected_fund_lots'] as $lot) {
            if (!is_array($lot)
                || array_keys($lot) !== ['uuid_movement','line_ref','payer_party_key','return_cents']) {
                throw new \DomainException('UC090 source movement reservation has unexpected fields.');
            }
            $uuid = LateDiscountFamilyData::uuid($lot['uuid_movement'] ?? null);
            $line = $lot['line_ref'] ?? null;
            $payer = $lot['payer_party_key'] ?? null;
            $cents = $lot['return_cents'] ?? null;
            if (isset($expected[$uuid])
                || !is_string($line) || strlen($line) > 80
                || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $line) !== 1
                || !is_string($payer)
                || preg_match('/^verified-receipt-[a-f0-9]{64}$/D', $payer) !== 1
                || !is_int($cents) || $cents <= 0 || $cents > 99999999999) {
                throw new \DomainException('UC090 owner reservation source/amount is invalid or duplicated.');
            }
            $row = [
                'UUID_MOVEMENT' => $uuid,
                'REQUEST_ID' => $request,
                'APPROVAL_ID' => $approvalId,
                'ALLOCATION_HASH' => $hash,
                'LINE_REF' => $line,
                'PAYER_PARTY_KEY' => $payer,
                'RETURN_CENTS' => $cents,
            ];
            $row['RESERVATION_HASH'] = LateDiscountFamilyData::digest([
                'version' => 'UC090_OWNER_LOT_RESERVATION_V1',
                'movement' => $uuid, 'request' => $request,
                'approval' => $approvalId, 'allocation' => $hash,
                'line' => $line, 'payer' => $payer, 'cents' => $cents,
            ]);
            $expected[$uuid] = $row;
        }
        ksort($expected, SORT_STRING);
        return $expected;
    }
}
