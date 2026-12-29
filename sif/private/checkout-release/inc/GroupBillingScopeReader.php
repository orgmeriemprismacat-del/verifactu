<?php

declare(strict_types=1);

/** Read PAY group members and fiscal defaults from the authoritative legacy DB. */
final class GroupBillingScopeReader
{
    /**
     * PAY receives HTTP POST strings, never identifiers normalized from
     * arrays, floats, whitespace, prefixes or scientific notation.
     * This is shared by PACK/GRUP before opening any DB or bank intent.
     */
    public static function canonicalIdpag(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^[1-9][0-9]*$/D', $value) !== 1
            || (string) (int) $value !== $value) {
            throw new RuntimeException('GROUPED_PAYMENT_IDPAG_INVALID');
        }
        return (int) $value;
    }

    /**
     * Preserve the exact three browser POST strings until their dedicated
     * money and HMAC/nonce validators run. Array/boolean/numeric input must
     * never be cast to a string (PHP warning and ambiguous identity).
     * This is transport validation only, never a fiscal decision.
     *
     * @return array{amount:string,checkout_token:string,billing_nonce:string}
     */
    public static function groupFormFields(mixed $amount, mixed $checkoutToken, mixed $billingNonce): array
    {
        foreach ([
            'amount' => [$amount, 32],
            'checkout_token' => [$checkoutToken, 256],
            'billing_nonce' => [$billingNonce, 128],
        ] as [$value, $maxLength]) {
            if (!is_string($value) || $value === '' || strlen($value) > $maxLength) {
                throw new RuntimeException('GROUP_PAYMENT_FORM_INVALID');
            }
        }
        return [
            'amount' => $amount,
            'checkout_token' => $checkoutToken,
            'billing_nonce' => $billingNonce,
        ];
    }

    /**
     * The shared checkout may only render a bank form after exactly one
     * previously validated SIF intent, matching the locked P/G preflight.
     * This does NOT validate the SIF intent payload itself, which is checked
     * by the signed client before calling this final local consistency gate.
     */
    public static function assertPreparedIntent(mixed $type, mixed $pack, mixed $group): void
    {
        $hasPack = is_array($pack);
        $hasGroup = is_array($group);
        if (($type !== 'P' && $type !== 'G')
            || $hasPack === $hasGroup
            || ($type === 'P' && !$hasPack)
            || ($type === 'G' && !$hasGroup)) {
            throw new RuntimeException('GROUPED_PAYMENT_INTENT_UNVERIFIED');
        }
    }

    /**
     * Cross-check fields echoed by the signed SIF GROUP intent. Never cast
     * a JSON float, bool, array or noncanonical numeric string into an IDPAG.
     * Exact monetary balance/source-ID evidence is checked separately by the
     * signed SIF intent client and RedsysGroupIntentSourceIdGuard.
     */
    public static function groupIntentEchoMatches(
        array $intent,
        int $expectedIdpag,
        string $expectedAmount,
        string $expectedTerminal
    ): bool {
        $actualId = $intent['idpag'] ?? null;
        if ($expectedIdpag < 1 || $expectedAmount === '' || $expectedTerminal === '') {
            return false;
        }
        if (is_int($actualId)) {
            if ($actualId !== $expectedIdpag) return false;
        } elseif (is_string($actualId)) {
            // Future JSON encoders may emit the same canonical ID as a string.
            // The existing SIF returns an integer; both must compare exactly.
            if ($actualId !== (string) $expectedIdpag) return false;
        } else {
            return false;
        }
        $order = $intent['ds_order'] ?? null;
        $uuid = $intent['uuid_intent'] ?? null;
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuid) !== 1) {
            return false;
        }
        foreach ([
            'source_type' => 'GRUP',
            'expected_amount' => $expectedAmount,
            'amount' => $expectedAmount,
            'currency' => 'EUR',
            'terminal' => $expectedTerminal,
            'status' => 'PENDING',
        ] as $field => $expected) {
            if (!is_string($intent[$field] ?? null) || $intent[$field] !== $expected) {
                return false;
            }
        }
        // The signed client authenticates transport and the SIF balances.
        // Independently require a render-safe billing shape before HTML:
        // casting an array from SIF 'email' would otherwise emit a warning
        // after the intent has already been reserved. Empty/missing optional
        // email is unchanged; name and NIF must remain real strings.
        $billing = $intent['billing'] ?? null;
        if (!is_array($billing)
            || !is_string($billing['name'] ?? null)
            || trim($billing['name']) === ''
            || !is_string($billing['nif'] ?? null)
            || trim($billing['nif']) === ''
            || (array_key_exists('email', $billing)
                && !is_string($billing['email']))) {
            return false;
        }
        return true;
    }

    /**
     * Full bounded classification of active inscriptions for one IDPAG.
     * Exactly one distinct type, G or P, must be read successfully.
     * A partial/error result must not permit a new Redsys intent.
     */
    public static function activePaymentType(mysqli|WebReadOnlySession $db, int $idpag): string
    {
        if ($idpag < 1) throw new RuntimeException('GROUPED_PAYMENT_IDPAG_INVALID');

        $stmt = $db->prepare(
            "SELECT TIPUS_INSC
               FROM inscripcions
              WHERE IDPAG=?
                AND (`INSC CURS`='0' OR `INSC CURS`='1' OR `INSC CURS`='M')
              GROUP BY TIPUS_INSC LIMIT 2"
        );
        if (!$stmt) throw new RuntimeException('PAYMENT_GROUP_TYPE_UNAVAILABLE');
        try {
            if (!$stmt->bind_param('i', $idpag)
                || !$stmt->execute()
                || !$stmt->store_result()
                || $stmt->num_rows !== 1
                || !$stmt->bind_result($type)
                || $stmt->fetch() !== true
                || !in_array($type, ['G', 'P'], true)) {
                throw new RuntimeException('PAYMENT_GROUP_TYPE_UNAVAILABLE');
            }
            return $type;
        } finally {
            $stmt->close();
        }
    }
    /** Read-only exact active-member totals, including a fully paid group. */
    public static function readBalance(mysqli|WebReadOnlySession $db, int $idpag): array
    {
        if ($idpag < 1) throw new RuntimeException('GROUP_PAYMENT_INVALID');
        $stmt = $db->prepare(
            "SELECT ID, TIPUS_INSC, A_PAGAR, PAGAMENT
               FROM inscripcions
              WHERE IDPAG = ? AND \x60INSC CURS\x60 IN ('0','1','M')
              ORDER BY ID LIMIT 2001"
        );
        if (!$stmt) throw new RuntimeException('GROUP_PAYMENT_QUERY_UNAVAILABLE');
        $ids = [];
        $totalCents = 0;
        $paidCents = 0;
        try {
            if (!$stmt->bind_param('i', $idpag)
                || !$stmt->execute()
                || !$stmt->store_result()
                || !$stmt->bind_result($id, $kind, $aPagar, $paid)) {
                throw new RuntimeException('GROUP_PAYMENT_QUERY_UNAVAILABLE');
            }
            // The SELECT is capped at 2001 scalar rows. Buffering this small,
            // bounded result lets us detect both fetch(false) SQL errors and
            // fetch(null) before all expected rows (including truncation).
            $expectedRows = (int) $stmt->num_rows;
            if ($expectedRows < 1 || $expectedRows > 2000) {
                throw new RuntimeException('GROUP_PAYMENT_SCOPE_NOT_AVAILABLE');
            }
            $fetchedRows = 0;
            while (true) {
                $fetched = $stmt->fetch();
                if ($fetched === null) break;
                if ($fetched !== true) {
                    throw new RuntimeException('GROUP_PAYMENT_FETCH_FAILED');
                }
                ++$fetchedRows;
                $rawId = (string) $id;
                if ($kind !== 'G' || !preg_match('/^[1-9][0-9]*$/D', $rawId)
                    || (string) (int) $rawId !== $rawId
                    || isset($ids[(int) $rawId]) || count($ids) >= 2000) {
                    throw new RuntimeException('GROUP_PAYMENT_SCOPE_NOT_AVAILABLE');
                }
                $ids[(int) $rawId] = true;
                // An aggregate can look payable even if one enrolment is already
                // over-collected. Block that legacy inconsistency before checkout;
                // neither another enrolment's debt nor a new Redsys intent fixes it.
                [$lineTotalCents, $linePaidCents] = self::participantBalance(
                    (string) $aPagar, (string) $paid
                );
                $totalCents = self::add($totalCents, $lineTotalCents);
                $paidCents = self::add($paidCents, $linePaidCents);
            }
            if ($fetchedRows !== $expectedRows) {
                throw new RuntimeException('GROUP_PAYMENT_FETCH_FAILED');
            }
        } finally {
            $stmt->close(); // Also release the cursor on validation/SQL errors.
        }
        if ($ids === [] || $totalCents <= 0 || $paidCents > $totalCents) {
            throw new RuntimeException('GROUP_PAYMENT_SCOPE_NOT_AVAILABLE');
        }
        $ordered = array_keys($ids);
        sort($ordered, SORT_NUMERIC);
        return ['ids' => $ordered, 'total' => self::money($totalCents),
            'paid' => self::money($paidCents), 'pending' => self::money($totalCents - $paidCents)];
    }

    public static function read(mysqli|WebReadOnlySession $db, int $idpag, string $amount): array
    {
        if ($idpag < 1 || !preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount)) {
            throw new RuntimeException('GROUP_PAYMENT_INVALID');
        }
        $balance = self::readBalance($db, $idpag);
        $pendingCents = self::cents($balance['pending']);
        if ($pendingCents <= 0) throw new RuntimeException('GROUP_PAYMENT_SCOPE_NOT_AVAILABLE');
        $amountCents = self::cents($amount);
        if ($amountCents <= 0 || $amountCents > $pendingCents) {
            throw new RuntimeException('GROUP_PAYMENT_AMOUNT_NOT_AVAILABLE');
        }

        $responsible = $db->prepare(
            'SELECT NOM, COGNOMS, DNI, CORREU, ADRECA, Codi_Postal, Poblacio
               FROM respGrups WHERE IDPAG = ? LIMIT 2'
        );
        if (!$responsible) throw new RuntimeException('GROUP_BILLING_QUERY_UNAVAILABLE');
        try {
            if (!$responsible->bind_param('i', $idpag)
                || !$responsible->execute()
                || !$responsible->store_result()) {
                throw new RuntimeException('GROUP_BILLING_QUERY_UNAVAILABLE');
            }
            if ($responsible->num_rows !== 1) {
                throw new RuntimeException('GROUP_BILLING_RESPONSIBLE_NOT_AVAILABLE');
            }
            if (!$responsible->bind_result($name, $surname, $nif, $email, $address, $postcode, $city)
                || $responsible->fetch() !== true) {
                throw new RuntimeException('GROUP_BILLING_RESPONSIBLE_NOT_AVAILABLE');
            }
        } finally {
            $responsible->close();
        }
        $ordered = $balance['ids'];
        return [
            'group_scope' => [
                'idpag' => $idpag,
                'amount' => $amount,
                'inscription_ids' => $ordered,
            ],
            'billing' => [
                'name' => trim((string) $name . ' ' . (string) $surname),
                'nif' => (string) $nif,
                'address' => (string) $address,
                'cp' => (string) $postcode,
                'city' => (string) $city,
                'province' => '',
                'country' => 'ES',
                'email' => (string) $email,
            ],
            'amount' => $amount,
            'pending' => $balance['pending'],
        ];
    }

    /** @return array{0:int,1:int} Non-negative, internally consistent cents. */
    private static function participantBalance(string $total, string $paid): array
    {
        $totalCents = self::cents($total);
        $paidCents = self::cents($paid);
        if ($paidCents > $totalCents) {
            throw new RuntimeException('GROUP_PAYMENT_PARTICIPANT_BALANCE_INVALID');
        }
        return [$totalCents, $paidCents];
    }

    private static function cents(string $value): int
    {
        $value = trim(str_replace(',', '.', $value));
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
            throw new RuntimeException('GROUP_PAYMENT_MONEY_INVALID');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        if ($cents < 0 || $cents > PHP_INT_MAX - 100) {
            throw new RuntimeException('GROUP_PAYMENT_MONEY_OVERFLOW');
        }
        return $cents;
    }

    private static function add(int $left, int $right): int
    {
        if ($right > PHP_INT_MAX - $left) throw new RuntimeException('GROUP_PAYMENT_TOTAL_OVERFLOW');
        return $left + $right;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
