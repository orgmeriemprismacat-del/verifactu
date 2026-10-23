<?php

declare(strict_types=1);

/**
 * UC-023 / Passar pagaments: server-side intake policy ONLY.
 *
 * Normalises the UI draft for an independent authenticated SIF handoff. It
 * NEVER confirms bank funds, creates a CHARGE, issues an F1, or updates a
 * saved billing entity. These effects belong to their canonical services.
 *
 * A checkbox is an operator's assertion of having checked the bank, not an
 * independently signed bank/provider receipt. The caller must persist a
 * separate, attributed human-review event before treating it as evidence.
 */
final class PassarPagamentsUc023FormPolicy
{
    private const BANKS = ['BBVA', 'CAIXA'];

    public static function normalize(array $draft, array $trusted): array
    {
        if (($trusted['authenticated_internal'] ?? null) !== true
            || ($trusted['can_register_payment'] ?? null) !== true
            || !self::safeText($trusted['actor_id'] ?? null, 120)
            || !self::safeText($trusted['actor_role'] ?? null, 80)) {
            throw new LogicException('UC023 requires an authenticated and authorized operator', 403);
        }

        foreach (['actor_id', 'actor_role', 'verified_by', 'verified_at',
                  'bank_evidence_mac', 'bank_verified', 'bank_provenance'] as $name) {
            if (array_key_exists($name, $draft)) {
                throw new InvalidArgumentException('UC023 cannot accept server-owned bank evidence from a browser', 422);
            }
        }

        $source = $draft['payment_origin'] ?? null;
        if (!is_string($source) || !in_array($source, ['TPV', ...self::BANKS], true)) {
            throw new InvalidArgumentException('Selecciona TPV, BBVA o Caixa', 422);
        }
        $reference = $draft['payment_reference'] ?? null;
        if (!self::safeText($reference, $source === 'TPV' ? 40 : 120)) {
            throw new InvalidArgumentException('Cal una referència del moviment/comanda exacta', 422);
        }
        if ($source === 'TPV'
            && preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $reference) !== 1) {
            throw new InvalidArgumentException('Número de comanda TPV no vàlid', 422);
        }

        $amount = self::money($draft['amount'] ?? null);
        $movementDate = self::movementDate($draft['movement_date'] ?? null);
        $bank = $source === 'TPV' ? null : $source;

        if ($source !== 'TPV' && ($draft['bank_review_confirmed'] ?? null) !== true) {
            throw new InvalidArgumentException('Cal confirmar que has consultat el banc', 422);
        }
        if ($source === 'TPV' && ($draft['bank_review_confirmed'] ?? null) === true) {
            throw new InvalidArgumentException('Una comprovació humana no substitueix Redsys/TPV', 422);
        }

        $issued = $trusted['invoice_already_issued'] ?? null;
        if (!is_bool($issued)) {
            throw new LogicException('Falta la situació fiscal autoritativa', 503);
        }
        // This is only a UI acknowledgement. The actual fiscal snapshot
        // must STILL be reloaded and confirmed by the canonical SIF owner.
        // A bank first-F1 candidate may not be submitted without visible
        // acknowledgment of the proposed fiscal recipient.
        if ($source !== 'TPV' && !$issued
            && ($draft['fiscal_confirmed_in_ui'] ?? null) !== true) {
            throw new InvalidArgumentException('Cal revisar les dades fiscals abans de preparar la primera F1', 422);
        }
        $billingMode = $draft['billing_mode'] ?? 'ORIGINAL';
        if (!in_array($billingMode, ['ORIGINAL', 'SAVED_ENTITY', 'CUSTOM'], true)) {
            throw new InvalidArgumentException('Opció de dades fiscals no vàlida', 422);
        }
        if ($issued && $billingMode !== 'ORIGINAL') {
            throw new LogicException('No es pot canviar el receptor d’una factura ja emesa', 409);
        }

        // Always resolve original or saved fiscal identity from trusted
        // server-side sources. Browser values are never an accepted snapshot.
        $billing = ['mode' => $billingMode, 'requires_fiscal_confirmation' => !$issued];
        if ($billingMode === 'SAVED_ENTITY') {
            $billing['entity_id'] = self::positiveId($draft['billing_entity_id'] ?? null);
            $billing['requires_entity_reload'] = true;
        } elseif ($billingMode === 'CUSTOM') {
            $custom = $draft['billing_custom'] ?? null;
            if (!is_array($custom)) {
                throw new InvalidArgumentException('Calen les dades fiscals alternatives', 422);
            }
            $billing['proposal'] = self::customFiscalCandidate($custom);
            $billing['requires_entity_reload'] = false;
        } else {
            $billing['requires_entity_reload'] = false;
        }

        $receipt = [
            'origin' => $source,
            'amount' => $amount,
            'movement_date' => $movementDate,
            'reference' => $reference,
            'method' => $source === 'TPV' ? 'REDSYS' : 'TRANSFERENCIA',
            'bank' => $bank,
            'ds_order' => $source === 'TPV' ? $reference : null,
            'bank_reference' => $source === 'TPV' ? null : $reference,
        ];
        return [
            'route' => $source === 'TPV' ? 'RECONCILE_TPV' : 'RECORD_HUMAN_BANK_REVIEW',
            'receipt' => $receipt,
            'billing' => $billing,
            'review' => [
                'kind' => $source === 'TPV' ? 'TPV_PROVIDER_RECONCILIATION_REQUIRED'
                    : 'HUMAN_BANK_CHECK_ASSERTED_NOT_PROVIDER_ATTESTED',
                'actor_id' => $trusted['actor_id'],
                'actor_role' => $trusted['actor_role'],
                'requires_durable_server_record' => $source !== 'TPV',
            ],
            'creates_payment' => false,
            'creates_invoice' => false,
        ];
    }

    private static function customFiscalCandidate(array $data): array
    {
        $result = [];
        foreach (['name' => 160, 'nif' => 32, 'address' => 200,
                  'city' => 100, 'province' => 100] as $field => $max) {
            if (!self::safeText($data[$field] ?? null, $max)) {
                throw new InvalidArgumentException("Falta una dada fiscal vàlida: {$field}", 422);
            }
            $result[$field] = $data[$field];
        }
        $country = $data['country'] ?? 'ES';
        if (!is_string($country) || preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            throw new InvalidArgumentException('País fiscal no vàlid', 422);
        }
        $result['country'] = $country;
        $cp = $data['cp'] ?? null;
        if ($cp !== null && $cp !== '' && !self::safeText($cp, 20)) {
            throw new InvalidArgumentException('Codi postal fiscal no vàlid', 422);
        }
        $result['cp'] = $cp === '' ? null : $cp;
        // Candidate ONLY. InvoicePayloadValidator / UC069 confirmation and
        // fiscal ID verification still decide whether any F1 can be issued.
        return $result;
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException('Identificador d’entitat no vàlid', 422);
        }
        $raw = (string) $value;
        $max = (string) PHP_INT_MAX;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)) {
            throw new InvalidArgumentException('Identificador d’entitat no vàlid', 422);
        }
        return (int) $raw;
    }

    private static function money(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw new InvalidArgumentException('Import no vàlid en cèntims exactes', 422);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        if ($cents < 1) {
            throw new InvalidArgumentException('Import del cobrament ha de ser positiu', 422);
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function movementDate(mixed $date): string
    {
        if (!is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) {
            throw new InvalidArgumentException('Data del moviment no vàlida', 422);
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Europe/Madrid'));
        if (!$day instanceof DateTimeImmutable || $day->format('Y-m-d') !== $date
            || $day > new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid'))) {
            throw new InvalidArgumentException('Data del moviment futura o inexistent', 422);
        }
        return $date;
    }

    private static function safeText(mixed $value, int $max): bool
    {
        return is_string($value) && $value !== '' && trim($value) === $value
            && strlen($value) <= $max
            && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
    }
}
