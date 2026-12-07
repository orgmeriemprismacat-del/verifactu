<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** PAY checkout declaration is operational provenance, never bank ownership proof. */
final class RecipientScopedCheckoutPayerResolver
{
    public function resolve(array $receipt): array
    {
        $provenance = [
            'source' => 'PAY_CHECKOUT_DECLARED', 'protocol' => RecipientScopedReceiptContract::PROTOCOL,
            'order' => $receipt['ds_order'], 'idpag' => $receipt['idpag'],
            'operation' => $receipt['uuid_operation'], 'confirmed_at' => $receipt['billing_confirmed_at'],
            'payer' => $receipt['declared_payer'], 'recipient_key' => $receipt['recipient_key'],
            'inscriptions' => $receipt['selected_inscription_ids'],
        ];
        $evidence = 'PAY_CHECKOUT_SCOPED|SHA256:' . (new PayloadIdempotencyValidator())->calculateHash($provenance);
        $owners = [];
        foreach ($receipt['selected_inscription_ids'] as $id) {
            $owners[$id] = [
                'type' => $receipt['payer']['type'], 'ref' => $receipt['payer']['ref'],
                'ownership_basis' => 'DIRECT', 'evidence_ref' => $evidence,
            ];
        }
        return ['payer' => $receipt['payer'], 'owners' => $owners];
    }

    public function assertReplay(\PDO $db, array $receipt, string $uuidPayment): void
    {
        if (!$db->inTransaction()) throw SifException::conflict('Recipient ownership replay requires locked SIF');
        $stmt = $db->prepare(
            "SELECT m.ID_INSC_DESTI, m.IMPORT, m.UUID_OPERATION, m.CORRELATION_ID,
                    o.UUID_MOVEMENT AS OWNERSHIP_ID, o.SOURCE_TYPE, o.PAYER_TYPE, o.PAYER_REF,
                    o.FUND_OWNER_TYPE, o.FUND_OWNER_REF, o.OWNERSHIP_BASIS, o.EVIDENCE_REF
             FROM enrollment_fund_movement m
             LEFT JOIN shared_receipt_fund_ownership o
               ON o.UUID_MOVEMENT = m.UUID_MOVEMENT AND o.UUID_PAYMENT = m.UUID_PAYMENT
             WHERE m.UUID_PAYMENT = ? AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             ORDER BY m.ID FOR UPDATE"
        );
        $stmt->execute([$uuidPayment]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) throw SifException::conflict('Recipient replay lacks its original enrollment fund lots');
        $expected = $this->resolve($receipt); $actualAmounts = [];
        foreach ($rows as $row) {
            $id = (int) $row['ID_INSC_DESTI']; $owner = $expected['owners'][$id] ?? null;
            if (!is_array($owner) || !is_string($row['OWNERSHIP_ID'] ?? null)
                || $row['SOURCE_TYPE'] !== $receipt['source_type']
                || $row['UUID_OPERATION'] !== $receipt['uuid_operation']
                || $row['CORRELATION_ID'] !== 'REDSYS|' . $receipt['ds_order']
                || $row['PAYER_TYPE'] !== $expected['payer']['type'] || $row['PAYER_REF'] !== $expected['payer']['ref']
                || $row['FUND_OWNER_TYPE'] !== $owner['type'] || $row['FUND_OWNER_REF'] !== $owner['ref']
                || $row['OWNERSHIP_BASIS'] !== 'DIRECT' || $row['EVIDENCE_REF'] !== $owner['evidence_ref']) {
                throw SifException::conflict('Recipient replay money owner differs from its original checkout');
            }
            $actualAmounts[$id] = ($actualAmounts[$id] ?? 0) + RecipientScopedReceiptContract::cents($row['IMPORT']);
        }
        $wanted = [];
        foreach ($receipt['allocations'] as $allocation) {
            $wanted[$allocation['id_insc']] = RecipientScopedReceiptContract::cents($allocation['amount']);
        }
        ksort($actualAmounts, SORT_NUMERIC); ksort($wanted, SORT_NUMERIC);
        if ($actualAmounts !== $wanted) throw SifException::conflict('Recipient replay enrollment amounts changed');
    }
}
