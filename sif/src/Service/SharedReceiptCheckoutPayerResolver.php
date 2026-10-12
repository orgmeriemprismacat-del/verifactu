<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * Operational payer for an online shared Redsys receipt.
 *
 * The PAY declaration is accepted only from a SIF-frozen, server-validated
 * billing confirmation on the signed intent. It is NOT bank/provider proof.
 * No new accounting approval is required for ordinary PAY checkout.
 *
 * Old receipts without a checkout confirmation retain the pre-existing
 * verified-owner adapter; a partially confirmed intent NEVER falls back.
 */
final class SharedReceiptCheckoutPayerResolver
{
    public function resolve(\PDO $db, array $route, array $frozenCoverage): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Shared checkout payer requires the fiscal settlement transaction');
        }
        $dsOrder = (string) ($route['receipt_reference'] ?? '');
        if ($dsOrder === '') {
            throw SifException::validation('Shared checkout payer requires Redsys order');
        }
        $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder, true);
        if (!is_array($intent)) {
            throw SifException::conflict('Missing immutable shared Redsys payer intent');
        }
        $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)) {
            throw SifException::conflict('Shared Redsys payer snapshot is invalid');
        }
        $hasCheckoutConfirmation = array_key_exists('confirmed_billing', $snapshot)
            || array_key_exists('declared_payer', $snapshot)
            || array_key_exists('confirmed_group_scope', $snapshot)
            || array_key_exists('confirmed_pack_scope', $snapshot)
            || array_key_exists('billing_confirmed_at', $snapshot);

        if (!$hasCheckoutConfirmation) {
            // Legacy/alternate workflow remains strictly verified, never
            // fabricated from the invoice recipient or group responsible.
            return (new SharedReceiptVerifiedOwnerResolver())->resolve($db, $route, $frozenCoverage);
        }

        return $this->fromFrozenIntent($intent, $route, $frozenCoverage);
    }

    /**
     * Pure contract for regressions; caller MUST obtain intent under FOR UPDATE
     * inside the same transaction that creates CHARGE + fund allocations.
     */
    public function fromFrozenIntent(array $intent, array $route, array $frozenCoverage): array
    {
        $dsOrder = (string) ($route['receipt_reference'] ?? '');
        $source = (string) ($route['source_type'] ?? '');
        $idpag = $route['idpag'] ?? null;
        $operation = strtolower((string) ($route['uuid_operation'] ?? ''));
        $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!in_array($source, ['PACK', 'GRUP'], true)
            || !is_int($idpag) || $idpag <= 0 || $dsOrder === ''
            || !is_array($snapshot)
            || (string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== $source
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
            || strtolower((string) ($snapshot['operation']['uuid'] ?? '')) !== $operation
            || (int) ($snapshot['payment']['idpag'] ?? 0) !== $idpag
            || $this->cents($snapshot['payment']['amount'] ?? null)
                !== $this->cents($route['receipt_amount'] ?? null)
            || $this->cents($intent['EXPECTED_AMOUNT'] ?? null)
                !== $this->cents($route['receipt_amount'] ?? null)) {
            throw SifException::conflict('Declared checkout payer does not match locked Redsys receipt');
        }

        $scopeName = $source === 'PACK' ? 'confirmed_pack_scope' : 'confirmed_group_scope';
        $scope = $snapshot[$scopeName] ?? null;
        $declared = $snapshot['declared_payer'] ?? null;
        $confirmedAt = $snapshot['billing_confirmed_at'] ?? null;
        if (!is_array($scope) || !is_array($declared)
            || !is_array($snapshot['confirmed_billing'] ?? null)
            || !is_string($confirmedAt)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $confirmedAt) !== 1
            || (int) ($scope['idpag'] ?? 0) !== $idpag
            || $this->cents($scope['amount'] ?? null)
                !== $this->cents($route['receipt_amount'] ?? null)
            || !is_array($scope['inscription_ids'] ?? null)) {
            throw SifException::conflict('Shared checkout payer requires complete frozen fiscal confirmation');
        }

        if ($source === 'PACK'
            && (int) ($scope['pack_id'] ?? 0) !== (int) ($snapshot['pack']['ID_PACK'] ?? 0)) {
            throw SifException::conflict('PACK checkout confirmation targets another pack');
        }

        $expectedIds = [];
        foreach (($snapshot['items'] ?? []) as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)
                || !is_numeric($item['inscription']['ID'] ?? null)
                || !preg_match('/^[1-9][0-9]*$/D', (string) $item['inscription']['ID'])) {
                throw SifException::conflict('Shared checkout lacks authoritative inscription scope');
            }
            $id = (int) $item['inscription']['ID'];
            if ($id <= 0 || isset($expectedIds[$id])) {
                throw SifException::conflict('Shared checkout contains repeated inscriptions');
            }
            $expectedIds[$id] = true;
        }
        if ($expectedIds === [] || count($expectedIds) > 2000) {
            throw SifException::conflict('Shared checkout has invalid inscription count');
        }
        $ids = array_keys($expectedIds);
        sort($ids, SORT_NUMERIC);
        if ($scope['inscription_ids'] !== $ids) {
            throw SifException::conflict('Shared receipt confirmed inscription scope has changed');
        }
        foreach ($frozenCoverage as $line) {
            $id = $line['id_insc'] ?? null;
            if (!is_int($id) || !isset($expectedIds[$id])) {
                throw SifException::conflict('Fund coverage includes an inscription outside checkout confirmation');
            }
        }
        if ($frozenCoverage === []) {
            throw SifException::conflict('Shared receipt has no frozen invoice coverage');
        }

        if (($declared['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
            || !is_string($declared['name'] ?? null)
            || strlen(trim($declared['name'])) < 2
            || !is_string($declared['document'] ?? null)) {
            throw SifException::conflict('Shared receipt payer has no valid PAY origin');
        }
        $document = strtoupper((string) preg_replace('/[\s.\-]/', '', $declared['document']));
        // The existing ledger requires a PERSON/ENTITY distinction. Never
        // guess it for ambiguous or foreign document formats.
        if (preg_match('/^(?:[0-9]{8}[A-Z]|[XYZ][0-9]{7}[A-Z])$/D', $document)) {
            $type = 'PERSON';
        } elseif (preg_match('/^[ABCDEFGHJKLMNPQRSUVW][0-9]{7}[0-9A-J]$/D', $document)) {
            $type = 'ENTITY';
        } else {
            throw SifException::conflict('PAY payer document has no unambiguous person/entity classification');
        }

        $payer = [
            'type' => $type,
            'ref' => 'DOC-SHA256:' . hash('sha256', $document),
        ];
        $provenance = [
            'source' => 'PAY_CHECKOUT_DECLARED',
            'order' => $dsOrder,
            'idpag' => $idpag,
            'operation' => $operation,
            'confirmed_at' => $confirmedAt,
            'payer' => $declared,
            'inscriptions' => $ids,
        ];
        $evidenceRef = 'PAY_CHECKOUT_DECLARED|SHA256:' . hash(
            'sha256',
            json_encode($provenance, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
        $owners = [];
        foreach ($ids as $id) {
            // Operational attribution: one payer of one Redsys receipt,
            // distributed by the SIF's ordered net-coverage planner.
            // DIRECT here records the checkout declaration, NOT bank verification.
            $owners[$id] = [
                'type' => $payer['type'],
                'ref' => $payer['ref'],
                'ownership_basis' => 'DIRECT',
                'evidence_ref' => $evidenceRef,
            ];
        }

        return ['payer' => $payer, 'owners' => $owners];
    }

    /**
     * Lock and audit existing immutable money ownership on a confirmed
     * receipt replay. This is only an integrity check: never redistribute
     * funds or persist a new owner in the replay path.
     *
     * Legacy receipts without PAY checkout confirmation keep their original
     * verified-owner provenance; a partial confirmation never falls back.
     */
    public function assertReplayEvidence(
        \PDO $db,
        array $intent,
        string $uuidOperation,
        string $dsOrder,
        string $uuidPayment,
        string $receiptAmount
    ): void {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Shared replay owner verification requires a locked SIF transaction');
        }
        $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)) {
            throw SifException::conflict('Shared replay intent has an invalid immutable snapshot');
        }
        if (!array_key_exists('declared_payer', $snapshot)
            && !array_key_exists('confirmed_billing', $snapshot)
            && !array_key_exists('confirmed_pack_scope', $snapshot)
            && !array_key_exists('confirmed_group_scope', $snapshot)
            && !array_key_exists('billing_confirmed_at', $snapshot)) {
            return;
        }

        $stmt = $db->prepare(
            "SELECT m.ID_INSC_DESTI, m.UUID_OPERATION, m.CORRELATION_ID,
                    o.SOURCE_TYPE, o.PAYER_TYPE, o.PAYER_REF,
                    o.FUND_OWNER_TYPE, o.FUND_OWNER_REF,
                    o.OWNERSHIP_BASIS, o.EVIDENCE_REF
             FROM enrollment_fund_movement m
             LEFT JOIN shared_receipt_fund_ownership o
               ON o.UUID_MOVEMENT = m.UUID_MOVEMENT
              AND o.UUID_PAYMENT = m.UUID_PAYMENT
             WHERE m.UUID_PAYMENT = ?
               AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             ORDER BY m.ID FOR UPDATE"
        );
        $stmt->execute([$uuidPayment]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $this->assertFrozenReplayOwners(
            $intent,
            [
                'source_type' => (string) ($intent['SOURCE_TYPE'] ?? ''),
                'idpag' => (int) ($intent['IDPAG'] ?? 0),
                'receipt_reference' => $dsOrder,
                'uuid_operation' => strtolower($uuidOperation),
                'receipt_amount' => $receiptAmount,
            ],
            is_array($rows) ? $rows : []
        );
    }

    /**
     * Pure counterpart for unit regressions; verifies EVERY original fund
     * lot against the declared payer and evidence of the exact DS_ORDER.
     *
     * @param list<array<string,mixed>> $rows SIF-locked fund ownership rows
     */
    public function assertFrozenReplayOwners(
        array $intent,
        array $route,
        array $rows
    ): void {
        if ($rows === []) {
            throw SifException::conflict('Shared replay has no persisted enrollment fund evidence');
        }

        $coverage = [];
        foreach ($rows as $row) {
            $id = $row['ID_INSC_DESTI'] ?? null;
            if (!is_int($id) && !(is_string($id)
                && preg_match('/^[1-9][0-9]*$/D', $id) === 1)) {
                throw SifException::conflict('Shared replay fund has no enrolled beneficiary');
            }
            $coverage[] = ['id_insc' => (int) $id];
        }
        $expected = $this->fromFrozenIntent($intent, $route, $coverage);
        $type = (string) $route['source_type'];
        $dsOrder = (string) $route['receipt_reference'];
        $operation = strtolower((string) $route['uuid_operation']);
        foreach ($rows as $row) {
            $id = (int) $row['ID_INSC_DESTI'];
            $owner = $expected['owners'][$id] ?? null;
            if (!is_array($owner)
                || (string) ($row['SOURCE_TYPE'] ?? '') !== $type
                || strtolower((string) ($row['UUID_OPERATION'] ?? '')) !== $operation
                || (string) ($row['CORRELATION_ID'] ?? '') !== 'REDSYS|' . $dsOrder
                || (string) ($row['PAYER_TYPE'] ?? '') !== $expected['payer']['type']
                || (string) ($row['PAYER_REF'] ?? '') !== $expected['payer']['ref']
                || (string) ($row['FUND_OWNER_TYPE'] ?? '') !== $owner['type']
                || (string) ($row['FUND_OWNER_REF'] ?? '') !== $owner['ref']
                || (string) ($row['OWNERSHIP_BASIS'] ?? '') !== $owner['ownership_basis']
                || (string) ($row['EVIDENCE_REF'] ?? '') !== $owner['evidence_ref']) {
                throw SifException::conflict(
                    'Shared replay stored fund owner does not match frozen PAY receipt provenance'
                );
            }
        }
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Invalid exact shared checkout receipt amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
