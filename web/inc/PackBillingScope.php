<?php
declare(strict_types=1);

/** Derived only from an approved, DB-rebuilt PACK checkout. */
final class PackBillingScope
{
    public static function fromApproved(array $approved): array
    {
        $snapshot = $approved['snapshot'] ?? null;
        $items = is_array($snapshot) ? ($snapshot['items'] ?? null) : null;
        if (!is_array($items) || count($items) < 2 || count($items) > 2000) {
            throw new RuntimeException('PACK_BILLING_SCOPE_INVALID');
        }
        $ids = [];
        foreach ($items as $item) {
            $id = $item['inscription']['ID'] ?? null;
            if (!is_int($id) || $id <= 0 || in_array($id, $ids, true)) {
                throw new RuntimeException('PACK_BILLING_SCOPE_INVALID');
            }
            $ids[] = $id;
        }
        sort($ids, SORT_NUMERIC);
        $idpag = $approved['idpag'] ?? null;
        $packId = $approved['pack_id'] ?? null;
        $amount = $approved['payment_amount'] ?? null;
        if (!is_int($idpag) || $idpag <= 0 || !is_int($packId) || $packId <= 0
            || !is_string($amount) || !preg_match('/^[0-9]{1,10}\\.[0-9]{2}$/D', $amount)) {
            throw new RuntimeException('PACK_BILLING_SCOPE_INVALID');
        }
        $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        $result = [
            'amount' => $amount,
            'billing' => $snapshot['billing'],
            'pack_scope' => [
                'idpag' => $idpag,
                'pack_id' => $packId,
                'amount' => $amount,
                'inscription_ids' => $ids,
                'snapshot_sha256' => hash('sha256', $encoded),
            ],
        ];
        if (isset($snapshot['uc088_selection'])) $result['recipient_selection']=$snapshot['uc088_selection'];
        return $result;
    }
}
