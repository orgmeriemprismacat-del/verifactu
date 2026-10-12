<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-006/015/016/021: pure, fail-closed preview of PERSON -> SCHOOL debt
 * assumption for a complete GRUP family. NOT an executor or fiscal approval.
 *
 * The caller MUST read/reconcile the whole family under SIF locks, including
 * fiscal corrections, transfers, credits, refunds, callbacks and linked PAY
 * authorizations. Nothing here revokes links, changes debt or creates CHARGE.
 * Neither PAY browser fields nor legacy PAGAMENT are authoritative inputs.
 */
final class GroupSchoolPayerTakeoverPolicy
{
    /**
     * @param array<string,mixed> $locked Backend-only, fully reconciled snapshot
     * @param array<string,mixed> $authorization Trusted administrative decision
     * @return array<string,mixed> Immutable proposal (never payable on its own)
     */
    public function prepare(array $locked, array $authorization): array
    {
        $operation = $this->uuid($locked['uuid_operation'] ?? null);
        $idpag = $locked['idpag'] ?? null;
        if (($locked['source_type'] ?? null) !== 'GRUP'
            || !is_int($idpag) || $idpag < 1
            || ($locked['currency'] ?? null) !== 'EUR'
            || ($locked['scope_locked'] ?? null) !== true
            || ($locked['full_family_reconciled'] ?? null) !== true
            || ($locked['link_intents_locked'] ?? null) !== true
            || ($locked['pending_callback_count'] ?? null) !== 0
            || ($locked['review_item_count'] ?? null) !== 0
        ) {
            throw SifException::conflict('School takeover requires a locked and reconciled GRUP family');
        }

        // Monetary equality alone does not prove the same historical
        // invoice/payment family. The trusted SIF reader seals UUIDs and
        // allocation/intent identities in this hash.
        $familyHash = $locked['family_identity_hash'] ?? null;
        if (!is_string($familyHash)
            || preg_match('/^[0-9a-f]{64}$/D', $familyHash) !== 1) {
            throw SifException::conflict('Missing authoritative SIF fiscal/payment family fingerprint');
        }

        $schoolRef = $this->identifier($authorization['school_party_ref'] ?? null, 120);
        $actor = $this->identifier($authorization['authorized_actor'] ?? null, 120);
        $authorityRef = $this->identifier($authorization['authorization_ref'] ?? null, 120);
        $evidence = $authorization['evidence_sha256'] ?? null;
        $version = $authorization['decision_version'] ?? null;
        $taxRecipient = $authorization['tax_recipient_resolution'] ?? null;
        if (($authorization['scope'] ?? null) !== 'ALL_UNPAID'
            || !is_int($version) || $version < 1
            || !is_string($evidence) || preg_match('/^[0-9a-f]{64}$/D', $evidence) !== 1
            || !in_array($taxRecipient, ['PRESERVE_ORIGINAL', 'SCHOOL_AFTER_FISCAL_REVIEW', 'SCHOOL_NEW'], true)
        ) {
            throw SifException::validation('School payer decision requires full-scope authorization and explicit fiscal recipient');
        }

        $items = $locked['enrollments'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 2000
            || array_keys($items) !== range(0, count($items) - 1)) {
            throw SifException::conflict('School takeover requires every enrollment in canonical fiscal scope');
        }
        $seen = [];
        $participants = [];
        $totalOutstanding = 0;
        $historicCollected = 0;
        $needsFiscalReview = $taxRecipient === 'SCHOOL_AFTER_FISCAL_REVIEW';
        foreach ($items as $row) {
            if (!is_array($row)) {
                throw SifException::conflict('Invalid enrollment in school takeover family');
            }
            $id = $row['id_insc'] ?? null;
            $fiscal = $row['fiscal_state'] ?? null;
            if (!is_int($id) || $id < 1 || isset($seen[$id])
                || ($row['lifecycle_state'] ?? null) !== 'RECONCILED'
                || ($row['fund_ownership_state'] ?? null) !== 'RECONCILED'
                || !in_array($fiscal, ['NOT_ISSUED', 'ISSUED_PERSON', 'ISSUED_SCHOOL', 'ISSUED_EXISTING'], true)
                || !in_array(($row['link_state'] ?? null), ['NONE', 'REVOCABLE_LOCKED'], true)) {
                throw SifException::conflict('Unreconciled enrollment, duplicate ID, live callback or unrevocable link');
            }
            $seen[$id] = true;
            $obligation = $this->cents($row['effective_obligation'] ?? null);
            $funded = $this->cents($row['effective_funding'] ?? null);
            $collected = $this->cents($row['historic_confirmed_charges'] ?? null);
            if ($funded > $obligation) {
                // Funding may include verified credits or transfers, not just
                // historic CHARGE; the SIF source must reconcile it.
                // Refunds do not automatically recreate debt.
                throw SifException::conflict('School takeover has invalid net debt or historic funds');
            }
            $pending = $obligation - $funded;
            $totalOutstanding += $pending;
            $historicCollected += $collected;
            if (in_array($fiscal, ['ISSUED_PERSON', 'ISSUED_EXISTING'], true)
                && $taxRecipient !== 'PRESERVE_ORIGINAL') {
                $needsFiscalReview = true;
            }
            if ($fiscal === 'ISSUED_SCHOOL'
                && $taxRecipient === 'SCHOOL_NEW') {
                throw SifException::conflict('School invoice already exists: cannot issue it again');
            }
            $participants[] = [
                'id_insc' => $id,
                'outstanding' => $this->money($pending),
                'historic_confirmed_charges' => $this->money($collected),
                'fiscal_state' => $fiscal,
                'existing_links' => $row['link_state'],
            ];
        }
        if ($totalOutstanding <= 0) {
            throw SifException::conflict('School takeover is forbidden without an outstanding obligation');
        }

        usort($participants, static fn (array $a, array $b): int =>
            $a['id_insc'] <=> $b['id_insc']
        );
        $canonical = [
            'uuid_operation' => $operation,
            'idpag' => $idpag,
            'family_identity_hash' => $familyHash,
            'school_party_ref' => $schoolRef,
            'authorization_ref' => $authorityRef,
            'authorized_actor' => $actor,
            'decision_version' => $version,
            'evidence_sha256' => $evidence,
            'tax_recipient_resolution' => $taxRecipient,
            'participants' => $participants,
            'total_outstanding' => $this->money($totalOutstanding),
            'historic_confirmed_charges' => $this->money($historicCollected),
            'requires_fiscal_review' => $needsFiscalReview,
        ];
        return $canonical + [
            // A preview is NEVER a payment-link or a committed payer change.
            'status' => $needsFiscalReview
                ? 'PENDING_FISCAL_REVIEW' : 'PENDING_ATOMIC_EXECUTION',
            'snapshot_sha256' => hash('sha256', json_encode(
                $canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            )),
        ];
    }

    public function assertSameSnapshot(array $saved, array $current): void
    {
        $a = $saved['snapshot_sha256'] ?? null;
        $b = $current['snapshot_sha256'] ?? null;
        if (!is_string($a) || !is_string($b) || strlen($a) !== 64
            || strlen($b) !== 64 || !hash_equals($a, $b)) {
            throw SifException::conflict('School payer authorization is stale: recompute entire locked family');
        }
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('School takeover requires exact nonnegative EUR cents');
        }
        [$euros, $decimals] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function uuid(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $value) !== 1) {
            throw SifException::validation('Invalid original GRUP economic operation');
        }
        return strtolower($value);
    }

    private function identifier(mixed $raw, int $max): string
    {
        if (!is_string($raw) || trim($raw) === ''
            || strlen(trim($raw)) > $max) {
            throw SifException::validation('Missing trusted school takeover authorization identity');
        }
        return trim($raw);
    }
}
