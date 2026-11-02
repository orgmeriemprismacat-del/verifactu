<?php
declare(strict_types=1);

/**
 * Verifies historical GRUP Redsys V1 notices, without conferring authority to
 * mutate a WEB enrollment or a SIF invoice. Legacy GET fields are NOT signed.
 */
final class GroupLegacyCallbackVerifier
{
    public static function verify(
        array $post,
        string $merchantKey,
        string $merchantCode,
        string $terminal
    ): array {
        if (!preg_match('/^[0-9]{8,15}$/D', $merchantCode)
            || !preg_match('/^[0-9]{1,3}$/D', $terminal)
            || !is_string(base64_decode($merchantKey, true))
            || strlen((string) base64_decode($merchantKey, true)) < 16) {
            throw new RuntimeException('GROUP_V1_CONFIGURATION_INVALID');
        }
        if (($post['Ds_SignatureVersion'] ?? null) !== 'HMAC_SHA256_V1') {
            throw new RuntimeException('GROUP_V1_VERSION_INVALID');
        }
        $parameters = $post['Ds_MerchantParameters'] ?? null;
        $signature = $post['Ds_Signature'] ?? null;
        if (!is_string($parameters) || $parameters === '' || strlen($parameters) > 16384
            || !is_string($signature) || $signature === '' || strlen($signature) > 256
            || preg_match('~^[A-Za-z0-9+/_=-]+$~D', $parameters) !== 1) {
            throw new RuntimeException('GROUP_V1_PAYLOAD_INVALID');
        }

        $redsys = new RedsysAPI();
        $expected = $redsys->createMerchantSignatureNotif($merchantKey, $parameters);
        $actualMac = base64_decode(strtr($signature, '-_', '+/'), true);
        $expectedMac = base64_decode(strtr($expected, '-_', '+/'), true);
        if (!is_string($actualMac) || !is_string($expectedMac)
            || strlen($actualMac) !== 32 || !hash_equals($expectedMac, $actualMac)) {
            throw new RuntimeException('GROUP_V1_SIGNATURE_INVALID');
        }

        // Parse only AFTER authentication; signed fields are the sole source.
        $raw = base64_decode(strtr($parameters, '-_', '+/'), true);
        $values = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($values)) {
            throw new RuntimeException('GROUP_V1_SIGNED_JSON_INVALID');
        }
        $fields = [];
        foreach ($values as $name => $value) {
            if (!is_string($name) || (!is_string($value) && !is_int($value))) {
                continue;
            }
            $key = strtolower($name);
            if (isset($fields[$key]) && $fields[$key] !== (string) $value) {
                throw new RuntimeException('GROUP_V1_DUPLICATE_SIGNED_FIELD');
            }
            $fields[$key] = (string) $value;
        }
        $get = static fn (string $field): string => $fields[strtolower($field)] ?? '';
        $order = $get('Ds_Order');
        $amount = $get('Ds_Amount');
        $response = $get('Ds_Response');
        $signedCode = $get('Ds_MerchantCode');
        $signedTerminal = $get('Ds_Terminal');
        if (!preg_match('/^[0-9]{4,12}$/D', $order)
            || !preg_match('/^[0-9]{1,12}$/D', $amount)
            || (int) $amount <= 0
            || !preg_match('/^[0-9]{4}$/D', $response)
            || !hash_equals($merchantCode, $signedCode)
            || !preg_match('/^[0-9]{1,3}$/D', $signedTerminal)
            || (int) $signedTerminal !== (int) $terminal
            || $get('Ds_Currency') !== '978'
            || $get('Ds_TransactionType') !== '0') {
            throw new RuntimeException('GROUP_V1_SIGNED_CONTRACT_INVALID');
        }

        return [
            'order' => $order,
            'amount_cents' => (int) $amount,
            'response_code' => $response,
            'merchant_code' => $signedCode,
            'terminal' => $signedTerminal,
            'currency' => '978',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_sha256' => hash('sha256', $parameters),
        ];
    }
}
