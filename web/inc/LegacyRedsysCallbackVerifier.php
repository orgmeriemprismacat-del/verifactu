<?php
declare(strict_types=1);

/**
 * Redsys legacy V1/V2 callback envelope. Verification is deliberately isolated
 * from WEB, SIF and historical GESTIO database connections.
 *
 * Signed bank data is evidence of an attempt, NOT authority to create a
 * new payment/invoice, revive a cancelled invitation or apply an IDPAG supplied
 * in a legacy GET query string.
 */
final class LegacyRedsysCallbackVerifier
{
    /** @return array<string, mixed> */
    public static function verify(array $post, array $query, string $channel): array
    {
        if (!in_array($channel, ['GROUP', 'GROUP_PACK', 'COURSE', 'GIFT'], true)) {
            throw new RuntimeException('LEGACY_REDSYS_CHANNEL_INVALID');
        }
        $version = $post['Ds_SignatureVersion'] ?? null;
        $encoded = $post['Ds_MerchantParameters'] ?? null;
        $signature = $post['Ds_Signature'] ?? null;
        if (!is_string($version)
            || !in_array($version, ['HMAC_SHA256_V1', 'HMAC_SHA512_V2'], true)
            || !is_string($encoded) || $encoded === '' || strlen($encoded) > 16384
            || !is_string($signature) || $signature === '' || strlen($signature) > 256
        ) {
            throw new RuntimeException('LEGACY_REDSYS_ENVELOPE_INVALID');
        }

        // Strict JSON decoding and unambiguous case-insensitive Redsys names.
        $json = self::decode64($encoded);
        $payload = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($payload) || array_key_exists(0, $payload)) {
            throw new RuntimeException('LEGACY_REDSYS_FIELDS_INVALID');
        }
        $fields = [];
        foreach ($payload as $name => $value) {
            $key = strtolower((string) $name);
            if (isset($fields[$key]) || !is_string($value) && !is_int($value)) {
                throw new RuntimeException('LEGACY_REDSYS_AMBIGUOUS_FIELDS');
            }
            $fields[$key] = (string) $value;
        }
        $order = trim($fields['ds_order'] ?? '');
        $amount = trim($fields['ds_amount'] ?? '');
        $response = trim($fields['ds_response'] ?? '');
        $merchant = trim($fields['ds_merchantcode'] ?? '');
        $terminal = trim($fields['ds_terminal'] ?? '');
        $currency = trim($fields['ds_currency'] ?? '');
        $transactionType = trim($fields['ds_transactiontype'] ?? '');
        if (preg_match('/^[0-9]{4}[a-zA-Z0-9]{0,8}$/D', $order) !== 1
            || preg_match('/^[1-9][0-9]{0,10}$/D', $amount) !== 1
            || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            || $currency !== '978' || $transactionType !== '0'
        ) {
            throw new RuntimeException('LEGACY_REDSYS_SIGNED_VALUES_INVALID');
        }

        $expectedMerchant = trim((string) getenv('REDSYS_MERCHANT_CODE'));
        $expectedTerminal = trim((string) getenv('REDSYS_TERMINAL'));
        if (preg_match('/^[0-9]{8,15}$/D', $expectedMerchant) !== 1
            || preg_match('/^[0-9]{1,3}$/D', $expectedTerminal) !== 1
        ) {
            throw new RuntimeException('LEGACY_REDSYS_MERCHANT_CONFIG_MISSING');
        }

        // Use V1 historical key only from a private environment variable.
        // Never embed a historic/rotated key in the source or a document root.
        $keys = [
            trim((string) getenv('REDSYS_MERCHANT_KEY')),
            trim((string) getenv('REDSYS_LEGACY_MERCHANT_KEY')),
        ];
        $providedMac = self::decode64($signature);
        $expectedLength = $version === 'HMAC_SHA256_V1' ? 32 : 64;
        if (strlen($providedMac) !== $expectedLength) {
            throw new RuntimeException('LEGACY_REDSYS_SIGNATURE_INVALID');
        }
        $matched = false;
        $configured = false;
        foreach (array_unique($keys) as $key) {
            if ($key === '') {
                continue;
            }
            $configured = true;
            // A retired key may have a different format than the active key:
            // one invalid candidate must not discard a bank notification
            // authenticated with the other configured key.
            try {
                $api = new RedsysAPI();
                $expected = $api->createMerchantSignatureNotifForVersion($key, $encoded, $version);
                $computed = self::decode64($expected);
                $matched = (strlen($computed) === $expectedLength
                    && hash_equals($computed, $providedMac)) || $matched;
            } catch (Throwable $invalidCandidateKey) {
                continue;
            }
        }
        if (!$configured) {
            throw new RuntimeException('LEGACY_REDSYS_KEY_NOT_CONFIGURED');
        }
        if (!$matched) {
            throw new RuntimeException('LEGACY_REDSYS_SIGNATURE_INVALID');
        }
        if (!hash_equals($expectedMerchant, $merchant)
            || preg_match('/^[0-9]{1,3}$/D', $terminal) !== 1
            || (int) $terminal !== (int) $expectedTerminal
        ) {
            throw new RuntimeException('LEGACY_REDSYS_MERCHANT_IDENTITY_MISMATCH');
        }

        // Legacy GET fields are UNSIGNED. Even when a query parameter has
        // been tampered with, an authentic bank receipt must not be lost.
        // Archive signed truth and FLAG the disputed query for reconciliation;
        // never apply its IDPAG, amount or order to a financial ledger.
        $queryMismatches = [];
        if (isset($query['order'])
            && (!is_string($query['order']) || !hash_equals($order, $query['order']))
        ) {
            $queryMismatches[] = 'QUERY_ORDER';
        }
        if (isset($query['import'])) {
            try {
                if (!is_string($query['import'])
                    || self::decimalCents($query['import']) !== (int) $amount
                ) {
                    $queryMismatches[] = 'QUERY_AMOUNT';
                }
            } catch (Throwable $error) {
                $queryMismatches[] = 'QUERY_AMOUNT';
            }
        }
        if (isset($query['idPag'])
            && (!is_string($query['idPag'])
                || preg_match('/^[1-9][0-9]{0,11}$/D', $query['idPag']) !== 1)
        ) {
            $queryMismatches[] = 'QUERY_IDPAG';
        }
        if ($channel === 'GROUP_PACK' && isset($query['tipusInsc'])
            && !in_array($query['tipusInsc'], ['G', 'P'], true)
        ) {
            $queryMismatches[] = 'QUERY_CHANNEL';
        }

        return [
            'channel' => $channel,
            'legacy_query_mismatches' => $queryMismatches,
            'ds_order' => $order,
            'amount_cents' => (int) $amount,
            'amount' => intdiv((int) $amount, 100) . '.'
                . str_pad((string) ((int) $amount % 100), 2, '0', STR_PAD_LEFT),
            'response_code' => $response,
            'authorized' => (int) $response <= 99,
            'merchant_code' => $merchant,
            'terminal' => $terminal,
            'currency' => $currency,
            'signature_version' => $version,
            'parameters_hash' => hash('sha256', $encoded),
            'merchant_context_hash' => hash('sha256', $fields['ds_merchantdata'] ?? ''),
        ];
    }

    private static function decode64(string $text): string
    {
        if ($text === '' || !preg_match('~^[A-Za-z0-9+/_=-]+$~D', $text)) {
            throw new RuntimeException('LEGACY_REDSYS_BASE64_INVALID');
        }
        $normalized = strtr($text, '-_', '+/');
        $raw = base64_decode($normalized, true);
        if (!is_string($raw) || rtrim(base64_encode($raw), '=') !== rtrim($normalized, '=')) {
            throw new RuntimeException('LEGACY_REDSYS_BASE64_INVALID');
        }
        return $raw;
    }

    private static function decimalCents(string $input): int
    {
        if (preg_match('/^[0-9]{1,8}(?:[.,][0-9]{1,2})?$/D', $input) !== 1) {
            throw new RuntimeException('LEGACY_REDSYS_QUERY_MONEY_INVALID');
        }
        $parts = preg_split('/[.,]/', $input);
        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }
}
