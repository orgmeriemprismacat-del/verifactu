<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only proof of immediate and transitive money provenance.
 * UUID_FACTURA identifies an invoice, NOT the real bank account owner.
 * This validator never authorizes refunds; settlement and payer identity
 * require independent evidence.
 */
final class MoneyTrailGraphPolicy
{
    public function inspect(array $movements, array $edges): array
    {
        $nodes = [];
        $issues = [];
        $reversed = [];
        foreach ($movements as $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid money provenance node');
            }
            $id = strtolower(trim((string) ($row['UUID_MOVEMENT'] ?? '')));
            if ($id === '' || isset($nodes[$id])) {
                throw SifException::validation('Missing or duplicate fund movement UUID');
            }
            $row['_amount_cents'] = $this->cents($row['IMPORT'] ?? null);
            $row['_type'] = strtoupper(trim((string) ($row['MOVEMENT_TYPE'] ?? '')));
            $row['_currency'] = strtoupper(trim((string) ($row['CURRENCY'] ?? '')));
            if ($row['_amount_cents'] <= 0 || $row['_currency'] === '') {
                throw SifException::validation('Invalid money provenance node amount or currency');
            }
            $nodes[$id] = $row;
            if ($row['_type'] === 'REVERSAL') {
                $target = strtolower(trim((string) ($row['REVERSES_UUID_MOVEMENT'] ?? '')));
                if ($target === '') {
                    $issues[] = 'REVERSAL_WITHOUT_TARGET';
                } elseif (isset($reversed[$target])) {
                    $issues[] = 'MULTIPLE_REVERSALS_OF_MOVEMENT';
                } else {
                    $reversed[$target] = true;
                }
            }
        }

        // A reversal is not evidence of a bank reversal: this ledger operation
        // can only reverse an existing earlier INTERNAL_TRANSFER of the same
        // quantity/currency. Otherwise a forged reversal could hide consumed
        // funds from the graph.
        foreach ($nodes as $reversal) {
            if ($reversal['_type'] !== 'REVERSAL') {
                continue;
            }
            $targetId = strtolower(trim((string) ($reversal['REVERSES_UUID_MOVEMENT'] ?? '')));
            if ($targetId === '') {
                continue; // Already classified above.
            }
            $target = $nodes[$targetId] ?? null;
            if ($target === null) {
                $issues[] = 'REVERSAL_TARGET_NOT_FOUND';
                continue;
            }
            if ($target['_type'] !== 'INTERNAL_TRANSFER') {
                $issues[] = 'REVERSAL_INVALID_TARGET_TYPE';
            }
            if ($target['_amount_cents'] !== $reversal['_amount_cents']
                || $target['_currency'] !== $reversal['_currency']
            ) {
                $issues[] = 'REVERSAL_AMOUNT_OR_CURRENCY_MISMATCH';
            }
            if ((int) ($reversal['ID'] ?? 0) <= (int) ($target['ID'] ?? 0)) {
                $issues[] = 'REVERSAL_NOT_AFTER_TARGET';
            }
            if (isset($reversed[$targetId])) {
                // Only valid reversals may neutralize the consumer's edges.
                if ($target['_type'] !== 'INTERNAL_TRANSFER'
                    || $target['_amount_cents'] !== $reversal['_amount_cents']
                    || $target['_currency'] !== $reversal['_currency']
                    || (int) ($reversal['ID'] ?? 0) <= (int) ($target['ID'] ?? 0)
                ) {
                    unset($reversed[$targetId]);
                }
            }
        }

        $consumers = ['INTERNAL_TRANSFER', 'REFUND_EXIT', 'CREDIT_CREATE', 'NON_RETURN_EXIT'];
        $sourceTypes = ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION', 'INTERNAL_TRANSFER'];
        $byConsumer = [];
        $consumedBySource = [];
        foreach ($edges as $edge) {
            if (!is_array($edge)) {
                throw SifException::validation('Invalid money provenance edge');
            }
            $from = strtolower(trim((string) ($edge['UUID_SOURCE_MOVEMENT'] ?? '')));
            $to = strtolower(trim((string) ($edge['UUID_MOVEMENT'] ?? '')));
            $amount = $this->cents($edge['IMPORT'] ?? null);
            if ($from === '' || $to === '' || $amount <= 0) {
                throw SifException::validation('Invalid money provenance reference or amount');
            }
            if (!isset($nodes[$to]) || !isset($nodes[$from])) {
                $issues[] = 'PROVENANCE_NODE_MISSING';
                continue;
            }
            if (isset($reversed[$to])) {
                continue; // A reversed consumption no longer consumes that lot.
            }
            $source = $nodes[$from];
            $consumer = $nodes[$to];
            if ($from === $to) {
                $issues[] = 'PROVENANCE_SELF_REFERENCE';
                continue;
            }
            if (!in_array($source['_type'], $sourceTypes, true)
                || !in_array($consumer['_type'], $consumers, true)
                || isset($reversed[$from])
            ) {
                $issues[] = 'PROVENANCE_ILLEGAL_SOURCE_OR_CONSUMER';
            }
            if ($source['_currency'] !== $consumer['_currency']) {
                $issues[] = 'PROVENANCE_CURRENCY_MISMATCH';
            }
            if ((int) ($source['ID'] ?? 0) <= 0
                || (int) ($consumer['ID'] ?? 0) <= 0
                || (int) $source['ID'] >= (int) $consumer['ID']
            ) {
                $issues[] = 'PROVENANCE_NOT_PRIOR_TO_CONSUMPTION';
            }
            if ((int) ($consumer['ID_INSC_ORIGEN'] ?? 0) <= 0
                || (int) ($consumer['ID_INSC_ORIGEN'] ?? 0)
                    !== (int) ($source['ID_INSC_DESTI'] ?? 0)
            ) {
                $issues[] = 'PROVENANCE_ENROLLMENT_MISMATCH';
            }
            $byConsumer[$to][$from] = ($byConsumer[$to][$from] ?? 0) + $amount;
            $consumedBySource[$from] = ($consumedBySource[$from] ?? 0) + $amount;
        }

        foreach ($nodes as $id => $node) {
            if (isset($reversed[$id])) {
                continue;
            }
            if (in_array($node['_type'], $consumers, true)) {
                $sum = array_sum($byConsumer[$id] ?? []);
                if ($sum !== $node['_amount_cents']) {
                    $issues[] = 'CONSUMPTION_NOT_FULLY_BACKED';
                }
            }
            if (($consumedBySource[$id] ?? 0) > $node['_amount_cents']) {
                $issues[] = 'SOURCE_OVERCONSUMED';
            }
        }

        // Read-only lineage for every derived movement, not just refunds.
        // These identifiers show which original installment lots are reachable
        // through the recorded transfer/credit/refund graph. They DO NOT prove
        // bank settlement, payer identity or the share of a mixed lot.
        $originLotsByMovement = [];
        foreach ($nodes as $id => $node) {
            if (!in_array($node['_type'], $consumers, true) || isset($reversed[$id])) {
                continue;
            }
            $rootIds = [];
            $this->roots($id, $nodes, $byConsumer, $rootIds, [], $issues);
            $lots = [];
            foreach (array_keys($rootIds) as $rootId) {
                $root = $nodes[$rootId];
                $isCharge = $root['_type'] === 'EXTERNAL_ALLOCATION';
                $lots[] = [
                    'source_movement_uuid' => $rootId,
                    'source_kind' => $root['_type'],
                    'original_payment_uuid' => $isCharge
                        ? (string) ($root['UUID_PAYMENT'] ?? '')
                        : null,
                    'original_invoice_uuid' => (string) ($root['UUID_FACTURA'] ?? ''),
                    'original_enrollment_id' => (int) ($root['ID_INSC_DESTI'] ?? 0),
                ];
            }
            usort($lots, static fn (array $a, array $b): int =>
                strcmp($a['source_movement_uuid'], $b['source_movement_uuid'])
            );
            $originLotsByMovement[$id] = $lots;
        }

        $rootsByRefund = [];
        foreach ($nodes as $id => $node) {
            if ($node['_type'] !== 'REFUND_EXIT' || isset($reversed[$id])) {
                continue;
            }
            $rootUuids = [];
            $this->roots($id, $nodes, $byConsumer, $rootUuids, [], $issues);
            $rootsByRefund[$id] = array_values(array_unique(array_keys($rootUuids)));
            sort($rootsByRefund[$id], SORT_STRING);
            if (count($rootsByRefund[$id]) > 1) {
                // The DAG identifies possible payment lots, but the current
                // CONSUMES edges do not prove which cents of a *partial*
                // transfer originate from each root when lots were mixed.
                $issues[] = 'REFUND_MULTI_ROOT_LOT_OWNER_REQUIRES_PROOF';
            }
            $claimedInvoice = strtolower(trim((string) ($node['UUID_FACTURA'] ?? '')));
            if ($claimedInvoice === '') {
                $issues[] = 'REFUND_MISSING_INVOICE_REFERENCE';
            }
            foreach ($rootsByRefund[$id] as $rootId) {
                $root = $nodes[$rootId];
                if ($root['_type'] === 'COMPENSATION_ALLOCATION') {
                    $issues[] = 'REFUND_CREDIT_OR_GIFT_OWNER_NOT_VERIFIED';
                    continue;
                }
                $rootInvoice = strtolower(trim((string) ($root['UUID_FACTURA'] ?? '')));
                if ($claimedInvoice !== '' && $rootInvoice !== $claimedInvoice) {
                    $issues[] = 'REFUND_CONSUMES_OTHER_INVOICE_FUNDS';
                }
                if (trim((string) ($root['UUID_PAYMENT'] ?? '')) === '') {
                    $issues[] = 'ROOT_WITHOUT_PAYMENT_ID';
                }
            }
        }

        $issues = array_values(array_unique($issues));
        sort($issues, SORT_STRING);
        return [
            'classification' => $issues === [] ? 'GRAPH_AMOUNTS_ONLY' : 'REVIEW_REQUIRED',
            'issues' => $issues,
            'nodes_examined' => count($nodes),
            'edges_examined' => count($edges),
            'refund_source_movement_uuids' => $rootsByRefund,
            'origin_lots_by_movement' => $originLotsByMovement,
            'payer_identity_verified' => false,
            'bank_settlement_verified' => false,
            'complete_database_scope_verified' => false,
        ];
    }

    private function roots(
        string $id,
        array $nodes,
        array $byConsumer,
        array &$roots,
        array $visiting,
        array &$issues
    ): void {
        if (isset($visiting[$id])) {
            $issues[] = 'PROVENANCE_CYCLE';
            return;
        }
        $visiting[$id] = true;
        $sources = array_keys($byConsumer[$id] ?? []);
        if ($sources === []) {
            if (isset($nodes[$id]) && in_array(
                $nodes[$id]['_type'],
                ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION'],
                true
            )) {
                $roots[$id] = true;
            } else {
                $issues[] = 'CONSUMPTION_WITHOUT_ROOT';
            }
            return;
        }
        foreach ($sources as $sourceId) {
            $this->roots($sourceId, $nodes, $byConsumer, $roots, $visiting, $issues);
        }
    }

    private function cents(mixed $value): int
    {
        $raw = trim((string) $value);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid monetary amount in provenance graph');
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($fraction, 2, '0');
    }
}
