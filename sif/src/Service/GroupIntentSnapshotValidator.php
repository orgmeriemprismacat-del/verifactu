<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class GroupIntentSnapshotValidator
{
    public function validate(array $snapshot, ?int $idpag, string $sourceId, string $expectedAmount): void
    {
        $hasUc091Evidence = false;
        foreach (array_keys($snapshot) as $key) {
            if (is_string($key) && str_starts_with($key, 'uc091_')) {
                $hasUc091Evidence = true;
                break;
            }
        }
        if (str_starts_with($sourceId, 'IDPAG:') || $hasUc091Evidence) {
            $this->validateUc091Fraction($snapshot, $idpag, $sourceId, $expectedAmount);
            return;
        }
        // Preserve the historical, numeric full-obligation contract for
        // existing callers. UC091 cannot downgrade itself to that contract.
        $this->validateWholeSnapshot($snapshot, $idpag, $sourceId, $expectedAmount);
    }

    private function validateWholeSnapshot(array $snapshot, ?int $idpag, string $sourceId, string $expectedAmount): void
    {
        if ($idpag === null) {
            throw SifException::validation('Redsys group payment intent requires IDPAG');
        }

        if (!ctype_digit($sourceId) || (int) $sourceId !== $idpag) {
            throw SifException::validation('Redsys group snapshot source does not match IDPAG');
        }

        $payment = $snapshot['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::validation('Redsys group snapshot requires payment data');
        }

        $paymentIdpag = $payment['idpag'] ?? $payment['IDPAG'] ?? null;
        if (!is_numeric($paymentIdpag) || (int) $paymentIdpag !== $idpag) {
            throw SifException::validation('Redsys group snapshot payment IDPAG mismatch');
        }

        $paymentAmount = $payment['amount'] ?? $payment['IMPORT'] ?? null;
        if ($this->amount($this->cents($paymentAmount, 'Invalid Redsys group snapshot payment amount')) !== $expectedAmount) {
            throw SifException::conflict('Redsys group snapshot payment amount does not match expected amount');
        }

        $responsible = $snapshot['responsible'] ?? null;
        $items = $snapshot['items'] ?? null;
        if (!is_array($responsible) || !is_array($items) || $items === []) {
            throw SifException::validation('Redsys group snapshot requires responsible and participant items');
        }

        $responsibleName = trim((string) ($responsible['NOM'] ?? $responsible['nom'] ?? ''));
        $responsibleNif = trim((string) ($responsible['DNI'] ?? $responsible['dni'] ?? $responsible['nif'] ?? ''));
        if ($responsibleName === '' || $responsibleNif === '') {
            throw SifException::validation('Redsys group snapshot responsible identity is incomplete');
        }

        $pricing = $snapshot['pricing'] ?? null;
        if (!is_array($pricing)) {
            throw SifException::validation('Redsys group snapshot requires frozen pricing');
        }

        $pricingSource = trim((string) ($pricing['source'] ?? ''));
        $pricingId = (int) ($pricing['id_preu'] ?? 0);
        $pricingCount = (int) ($pricing['participant_count'] ?? 0);
        $tierMin = (int) ($pricing['tier_min'] ?? 0);
        $tierMaxRaw = $pricing['tier_max'] ?? null;
        $tierMax = ($tierMaxRaw === null || $tierMaxRaw === '') ? null : (int) $tierMaxRaw;
        $pricingHash = strtolower(trim((string) ($pricing['rule_hash'] ?? '')));
        $unitBaseCents = $this->cents(
            $pricing['unit_base_amount'] ?? null,
            'Invalid Redsys group frozen base price'
        );
        $unitGroupCents = $this->cents(
            $pricing['unit_group_amount'] ?? null,
            'Invalid Redsys group frozen tier price'
        );

        if ($pricingSource !== 'descomptes_grup'
            || $pricingId <= 0
            || $pricingCount !== count($items)
            || $tierMin <= 0
            || $pricingCount < $tierMin
            || ($tierMax !== null && $pricingCount > $tierMax)
            || $unitBaseCents <= 0
            || $unitGroupCents <= 0
            || $unitGroupCents > $unitBaseCents
            || preg_match('/^[a-f0-9]{64}$/D', $pricingHash) !== 1
        ) {
            throw SifException::validation('Invalid Redsys group frozen pricing');
        }

        $pricingHashPayload = $pricing;
        unset($pricingHashPayload['rule_hash']);
        ksort($pricingHashPayload, SORT_STRING);
        $expectedPricingHash = hash(
            'sha256',
            json_encode(
                $pricingHashPayload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            )
        );
        if (!hash_equals($expectedPricingHash, $pricingHash)) {
            throw SifException::conflict('Redsys group frozen pricing hash mismatch');
        }

        $seen = [];
        $sumCents = 0;

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw SifException::validation('Invalid Redsys group snapshot item ' . $index);
            }

            $inscription = $item['inscription'] ?? null;
            $course = $item['course'] ?? null;
            if (!is_array($inscription) || !is_array($course)) {
                throw SifException::validation('Redsys group snapshot item requires inscription and course');
            }

            $inscriptionId = $inscription['ID'] ?? $inscription['id'] ?? null;
            if (!is_numeric($inscriptionId) || (int) $inscriptionId <= 0) {
                throw SifException::validation('Invalid Redsys group inscription ID');
            }
            $inscriptionId = (int) $inscriptionId;
            if (isset($seen[$inscriptionId])) {
                throw SifException::validation('Duplicated Redsys group inscription ID');
            }
            $seen[$inscriptionId] = true;

            $itemIdpag = $inscription['IDPAG'] ?? $inscription['idpag'] ?? $idpag;
            if (!is_numeric($itemIdpag) || (int) $itemIdpag !== $idpag) {
                throw SifException::validation('Redsys group snapshot item IDPAG mismatch');
            }

            foreach (['ANY', 'MES', 'NOM'] as $field) {
                if (!array_key_exists($field, $inscription) || $inscription[$field] === '' || $inscription[$field] === null) {
                    throw SifException::validation('Missing Redsys group inscription field ' . $field);
                }
            }

            $courseTitle = $course['NOM_CURS'] ?? $course['TITOL'] ?? $course['title'] ?? null;
            if (!is_string($courseTitle) || trim($courseTitle) === '') {
                throw SifException::validation('Redsys group snapshot course title is required');
            }
            $courseIdPreu = (int) ($course['ID_PREU'] ?? $course['id_preu'] ?? 0);
            if ($courseIdPreu !== $pricingId) {
                throw SifException::conflict('Redsys group snapshot course price source mismatch');
            }

            $total = $inscription['TOTAL'] ?? $inscription['total'] ?? $inscription['A_PAGAR'] ?? $inscription['a_pagar'] ?? null;
            $totalCents = $this->cents($total, 'Invalid Redsys group snapshot line total');
            if ($totalCents <= 0) {
                throw SifException::validation('Invalid Redsys group snapshot line total');
            }
            if ($totalCents !== $unitGroupCents) {
                throw SifException::conflict('Redsys group snapshot line total differs from frozen tier');
            }

            $base = $inscription['IMPORT_BASE'] ?? $inscription['import_base'] ?? $inscription['BASE'] ?? $inscription['base'] ?? null;
            $discount = $inscription['DESC_IMPORT'] ?? $inscription['discount_amount'] ?? $inscription['DESCOMPTE'] ?? $inscription['descompte'] ?? null;
            if ($base === null || $base === '' || $discount === null || $discount === '') {
                throw SifException::validation('Redsys group snapshot requires frozen line pricing');
            }

            $baseCents = $this->cents($base, 'Invalid Redsys group snapshot line base');
            $discountCents = $this->cents($discount, 'Invalid Redsys group snapshot line discount');
            if ($baseCents !== $unitBaseCents
                || $discountCents < 0
                || $baseCents - $discountCents !== $totalCents
            ) {
                throw SifException::conflict('Redsys group snapshot line amounts are inconsistent');
            }

            $sumCents += $totalCents;
        }

        if ($this->amount($sumCents) !== $expectedAmount) {
            throw SifException::conflict('Redsys group snapshot total does not match expected amount');
        }
    }

    /** Structural bank boundary; it does not itself acquire SIF or WEB locks. */
    private function validateUc091Fraction(array $snapshot, ?int $idpag, string $sourceId, string $expectedAmount): void
    {
        if ($idpag === null || $idpag <= 0
            || preg_match('/^IDPAG:([1-9][0-9]*)\|PAID_BEFORE:(0|[1-9][0-9]*)$/D', $sourceId, $parts) !== 1
            || $parts[1] !== (string) $idpag
            || (string) (int) $parts[2] !== $parts[2]
            || ($snapshot['uc091_payment_source_id'] ?? null) !== $sourceId) {
            throw SifException::validation('UC091 bank event does not match the current locked group fraction');
        }
        foreach (['uc091_accepted_quote_sha256', 'uc091_group_payload_sha256',
            'uc091_group_quoted_snapshot_sha256', 'uc091_acceptance_token_sha256'] as $field) {
            if (!is_string($snapshot[$field] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $snapshot[$field]) !== 1) {
                throw SifException::validation('UC091 bank snapshot lacks complete accepted quote evidence');
            }
        }
        $payment = $snapshot['payment'] ?? null;
        $items = $snapshot['items'] ?? null;
        $pricing = $snapshot['pricing'] ?? null;
        if (!is_array($payment) || !is_array($items) || !array_is_list($items)
            || count($items) < 3 || count($items) > 500 || !is_array($pricing)
            || $this->canonicalId($payment['idpag'] ?? null) !== $idpag
            || !is_int($pricing['id_preu'] ?? null) || $pricing['id_preu'] <= 0
            || !is_int($pricing['participant_count'] ?? null)
            || $pricing['participant_count'] !== count($items)
            || !is_int($pricing['tier_min'] ?? null) || $pricing['tier_min'] <= 0
            || !array_key_exists('tier_max', $pricing)
            || ($pricing['tier_max'] !== null && !is_int($pricing['tier_max']))
            || !is_string($pricing['rule_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $pricing['rule_hash']) !== 1) {
            throw SifException::validation('UC091 bank snapshot has invalid group or tariff scope');
        }
        $original = $this->canonicalCents($snapshot['uc091_commercial_total'] ?? null);
        try{$debt = Uc091GroupInvoicePayloadVerifier::effectiveDebt($snapshot);}
        catch(\DomainException $e){throw SifException::validation($e->getMessage());}
        $total = $debt===null ? $original : array_sum(array_column($debt,'cap'));
        $paid = $this->canonicalCents($payment['paid_before'] ?? null);
        $requested = $this->canonicalCents($expectedAmount);
        if (($debt!==null && array_sum(array_column($debt,'paid')) !== $paid) || $total <= 0 || $paid !== (int) $parts[2] || $paid >= $total
            || $requested <= 0 || $requested > $total - $paid
            || ($payment['amount'] ?? null) !== $expectedAmount
            || $this->canonicalCents($payment['total'] ?? null) !== $total
            || $this->canonicalCents($payment['pending_before'] ?? null) !== $total - $paid) {
            throw SifException::conflict('UC091 bank amount or pending balance differs from locked evidence');
        }
        $this->canonicalCents($pricing['unit_base_amount'] ?? null);
        $this->canonicalCents($pricing['unit_group_amount'] ?? null);
        $edition = null;
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)
                || !is_array($item['course'] ?? null)) {
                throw SifException::validation('UC091 bank snapshot has an invalid member');
            }
            $i = $item['inscription'];
            $this->canonicalId($i['ID'] ?? null);
            if ($this->canonicalId($i['IDPAG'] ?? null) !== $idpag
                || $this->canonicalId($item['course']['ID_PREU'] ?? null) !== $pricing['id_preu']
                || ($i['TIPUS_INSC'] ?? null) !== 'G'
                || !in_array((string) ($i['INSC CURS'] ?? ''), ['0','1','M'], true)
                || !is_string($i['CURS'] ?? null)
                || preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $i['CURS']) !== 1
                || (!is_string($i['ANY'] ?? null) && !is_int($i['ANY'] ?? null))
                || preg_match('/^(20[0-9]{2}|21[0-9]{2})$/D', (string) $i['ANY']) !== 1
                || !is_string($i['MES'] ?? null)
                || preg_match('/^[A-Za-z0-9]{1,2}$/D', $i['MES']) !== 1) {
                throw SifException::validation('UC091 bank member changed group or academic edition');
            }
            $current = [$i['CURS'], (string) $i['ANY'], $i['MES']];
            if ($edition !== null && $edition !== $current) {
                throw SifException::conflict('UC091 bank snapshot mixes academic editions');
            }
            $edition = $current;
            foreach (['IMPORT_BASE','DESC_IMPORT','TOTAL','A_PAGAR'] as $field) {
                $this->canonicalCents($i[$field] ?? null);
            }
            if ($i['A_PAGAR'] !== $i['TOTAL']) {
                throw SifException::conflict('UC091 bank member obligation differs from accepted price');
            }
        }
        // Reuse the existing complete group pricing/member validator. The
        // original snapshot and the requested fraction remain unchanged.
        $whole = $snapshot;
        $whole['payment']['amount'] = $snapshot['uc091_commercial_total'];
        $this->validateWholeSnapshot($whole, $idpag, (string) $idpag, $snapshot['uc091_commercial_total']);
    }

    private function canonicalId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || (string) (int) $value !== (string) $value) {
            throw SifException::validation('UC091 bank snapshot has a noncanonical identifier');
        }
        return (int) $value;
    }

    private function canonicalCents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation('UC091 bank snapshot must use exact canonical cents');
        }
        return $this->cents($value, 'UC091 invalid bank amount');
    }

    private function cents(mixed $value, string $message): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation($message);
        }

        $negative = str_starts_with($raw, '-');
        $normalized = ltrim($raw, '-');
        [$euros, $decimals] = array_pad(explode('.', $normalized, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

