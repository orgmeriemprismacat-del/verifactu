<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-053 read-model of UC-047's versioned WEB summary.
 * Never treats OBSERVACIONS as the current state once the versioned schema exists.
 * Returns only typed diagnostic codes; no mutation or cross-host atomicity claim.
 */
final class LegacyVersionedSummaryEvidence
{
    public function classify(array $snapshot, array $invoice, string $uuid, string $id): array
    {
        foreach (['web_summary_states', 'web_summary_history_latest', 'sif_summary_revisions', 'sif_summary_projections',
            'sif_summary_projection_items'] as $field) {
            if (!isset($snapshot[$field]) || !is_array($snapshot[$field]) || !array_is_list($snapshot[$field])) {
                return ['SUMMARY_VERSIONED_EVIDENCE_INCOMPLETE'];
            }
        }
        $states = $this->forEnrollment($snapshot['web_summary_states'], $uuid, $id);
        $history = $this->forEnrollment($snapshot['web_summary_history_latest'], $uuid, $id);
        $cursor = array_values(array_filter(
            $snapshot['sif_summary_revisions'],
            static fn (mixed $row): bool => is_array($row)
                && strtolower((string) ($row['uuid_factura'] ?? '')) === $uuid
        ));
        if (count($states) > 1 || count($history) > 1 || count($cursor) > 1) {
            return ['SUMMARY_VERSIONED_AMBIGUOUS'];
        }
        if ($states === []) {
            // Any existing journal means the projection is not demonstrably
            // "never attempted". VERIFIED/SUPERSEDED means lost WEB state;
            // PENDING/RETRY/REVIEW_REQUIRED must use UC-047's own recovery
            // contract instead of letting UC-053 start a second projection.
            $priorAttempt = false;
            foreach ($snapshot['sif_summary_projections'] as $proof) {
                if (!is_array($proof)
                    || strtolower((string) ($proof['uuid_factura'] ?? '')) !== $uuid) continue;
                $priorAttempt = true;
                if (in_array(($proof['status'] ?? null), ['VERIFIED', 'SUPERSEDED'], true)) {
                    return ['SUMMARY_VERSIONED_STATE_LOST'];
                }
            }
            if ($priorAttempt) return ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED'];
            return [$history !== [] ? 'SUMMARY_VERSIONED_STATE_LOST' : 'SUMMARY_VERSIONED_MISSING'];
        }
        if ($history === []) return ['SUMMARY_VERSIONED_HISTORY_MISSING'];
        if ($cursor === []) return ['SUMMARY_VERSIONED_SIF_CURSOR_MISSING'];

        $state = $states[0];
        $historic = $history[0];
        $sif = $cursor[0];
        $stateRevision = $this->revision($state['version_no'] ?? null);
        $historyRevision = $this->revision($historic['version_no'] ?? null);
        $sifRevision = $this->revision($sif['version_no'] ?? null);
        if ($stateRevision === null || $historyRevision === null || $sifRevision === null) {
            return ['SUMMARY_VERSIONED_REVISION_INVALID'];
        }
        $number = $invoice['num_visible'] ?? null;
        $paymentState = $invoice['estat_cobrament'] ?? null;
        if (!is_string($number) || trim($number) === '' || !is_string($paymentState)
            || !in_array($paymentState,
                ['PENDING', 'PARTIAL', 'PAID', 'OVERPAID', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)) {
            return ['SUMMARY_VERSIONED_SIF_STATE_INVALID'];
        }
        try {
            $expectedHash = hash('sha256', json_encode([$number, $paymentState], JSON_THROW_ON_ERROR));
        } catch (\Throwable) {
            return ['SUMMARY_VERSIONED_SIF_STATE_INVALID'];
        }
        foreach ([$state, $historic] as $row) {
            if (!is_string($row['num_visible'] ?? null) || !is_string($row['estat_cobrament'] ?? null)
                || !is_string($row['snapshot_hash'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $row['snapshot_hash'])) {
                return ['SUMMARY_VERSIONED_CORRUPT'];
            }
            // A hash of the SIF state is not independently valid evidence
            // unless it also matches the values stored in the WEB row.
            try {
                $rowHash = hash('sha256', json_encode(
                    [$row['num_visible'], $row['estat_cobrament']], JSON_THROW_ON_ERROR
                ));
            } catch (\Throwable) {
                return ['SUMMARY_VERSIONED_CORRUPT'];
            }
            if (!hash_equals($rowHash, $row['snapshot_hash'])) {
                return ['SUMMARY_VERSIONED_CORRUPT'];
            }
        }
        if (!is_string($state['projection_key'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $state['projection_key'])
            || ($historic['projection_key'] ?? null) !== $state['projection_key']) {
            return ['SUMMARY_VERSIONED_PROJECTION_CORRUPT'];
        }
        if (!is_string($sif['snapshot_hash'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $sif['snapshot_hash'])) {
            return ['SUMMARY_VERSIONED_SIF_CURSOR_CORRUPT'];
        }
        if ($historyRevision !== $stateRevision
            || $historic['num_visible'] !== $state['num_visible']
            || $historic['estat_cobrament'] !== $state['estat_cobrament']
            || !hash_equals($historic['snapshot_hash'], $state['snapshot_hash'])) {
            return ['SUMMARY_VERSIONED_HISTORY_CONFLICT'];
        }
        if (!hash_equals($sif['snapshot_hash'], $expectedHash)) {
            return ['SUMMARY_VERSIONED_SIF_CURSOR_STALE'];
        }
        if ($stateRevision !== $sifRevision) {
            return [$stateRevision < $sifRevision
                ? 'SUMMARY_VERSIONED_STALE'
                : 'SUMMARY_VERSIONED_REVISION_CONFLICT'];
        }
        if (!hash_equals($state['snapshot_hash'], $expectedHash)) {
            return ['SUMMARY_VERSIONED_STATE_CONFLICT'];
        }
        $proofs = array_values(array_filter($snapshot['sif_summary_projections'],
            static fn (mixed $row): bool => is_array($row)
                && ($row['projection_key'] ?? null) === $state['projection_key']
                && strtolower((string) ($row['uuid_factura'] ?? '')) === $uuid));
        if (count($proofs) !== 1) return ['SUMMARY_VERSIONED_PROJECTION_MISSING'];
        if (($proofs[0]['status'] ?? null) !== 'VERIFIED') {
            return ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED'];
        }
        $items = array_values(array_filter($snapshot['sif_summary_projection_items'],
            static fn (mixed $row): bool => is_array($row)
                && ($row['projection_key'] ?? null) === $state['projection_key']
                && ($row['source_type'] ?? null) === 'INSCRIPCIO'
                && (string) ($row['source_id'] ?? '') === $id));
        if ($items === []) return ['SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING'];
        if (count($items) !== 1) return ['SUMMARY_VERSIONED_AMBIGUOUS'];
        if (!in_array(($items[0]['result'] ?? null), ['UPDATED', 'ALREADY_SYNCED'], true)
            || ($items[0]['last_error_code'] ?? null) !== null) {
            return ['SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED'];
        }
        return [];
    }

    private function forEnrollment(array $rows, string $uuid, string $id): array
    {
        return array_values(array_filter($rows, static fn (mixed $row): bool => is_array($row)
            && ($row['source_type'] ?? null) === 'INSCRIPCIO'
            && strtolower((string) ($row['uuid_factura'] ?? '')) === $uuid
            && (string) ($row['source_id'] ?? '') === $id));
    }

    private function revision(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value))
            || !preg_match('/^[1-9][0-9]{0,17}$/D', (string) $value)) {
            return null;
        }
        $revision = (int) $value;
        return $revision > 0 ? $revision : null;
    }
}
