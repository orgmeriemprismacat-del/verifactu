<?php
declare(strict_types=1);

/**
 * Verifies the Redsys V1 signature BEFORE any legacy callback side effects.
 * The GET IDPAG is NOT signed; this does not make the old callback SIF-safe.
 */
final class TallerLegacyCallbackVerifier
{
    /** @return array{order: string, amount_cents: int, amount_euros: string} */
    public static function verify(array $post, array $query, string $key, string $merchantCode, string $terminal): array
    {
        if ($key === '' || !preg_match('/^[0-9]{8,15}$/D', $merchantCode)
            || !preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw new RuntimeException('TALLER_REDSYS_KEY_NOT_CONFIGURED');
        }
        if (($post['Ds_SignatureVersion'] ?? null) !== 'HMAC_SHA256_V1') {
            throw new RuntimeException('TALLER_REDSYS_VERSION_INVALID');
        }
        $parameters = $post['Ds_MerchantParameters'] ?? null;
        $signature = $post['Ds_Signature'] ?? null;
        if (!is_string($parameters) || $parameters === '' || strlen($parameters) > 16384
            || !is_string($signature) || strlen($signature) > 256) {
            throw new RuntimeException('TALLER_REDSYS_PAYLOAD_INVALID');
        }

        $redsys = new RedsysAPI();
        $redsys->decodeMerchantParameters($parameters);
        $expected = $redsys->createMerchantSignatureNotif($key, $parameters);
        $providedBytes = base64_decode(strtr($signature, '-_', '+/'), true);
        $expectedBytes = base64_decode(strtr($expected, '-_', '+/'), true);
        if (!is_string($providedBytes) || !is_string($expectedBytes)
            || !hash_equals($expectedBytes, $providedBytes)) {
            throw new RuntimeException('TALLER_REDSYS_SIGNATURE_INVALID');
        }

        $order = (string) $redsys->getParameter('Ds_Order');
        $signedAmount = (string) $redsys->getParameter('Ds_Amount');
        $response = (string) $redsys->getParameter('Ds_Response');
        $signedMerchantCode = (string) $redsys->getParameter('Ds_MerchantCode');
        $signedTerminal = (string) $redsys->getParameter('Ds_Terminal');
        $signedCurrency = (string) $redsys->getParameter('Ds_Currency');
        if (!hash_equals($merchantCode, $signedMerchantCode)
            || !preg_match('/^[0-9]{1,3}$/D', $signedTerminal)
            || (int) $signedTerminal !== (int) $terminal
            || $signedCurrency !== '978') {
            throw new RuntimeException('TALLER_REDSYS_MERCHANT_IDENTITY_MISMATCH');
        }

        if (!preg_match('/^[0-9]{4,12}$/D', $order)
            || !preg_match('/^[0-9]{1,9}$/D', $signedAmount)
            || !preg_match('/^[0-9]{4}$/D', $response)) {
            throw new RuntimeException('TALLER_REDSYS_SIGNED_FIELDS_INVALID');
        }
        // Query-string values are never signed by Redsys. Flag discrepancies
        // for review but do NOT lose an authentic historic bank receipt.
        $queryMismatches = [];
        if (($query['order'] ?? null) !== $order) {
            $queryMismatches[] = 'TALLER_REDSYS_QUERY_ORDER_MISMATCH';
        }
        if (!is_string($query['idPag'] ?? null)
            || !preg_match('/^[1-9][0-9]{0,11}$/D', $query['idPag'])) {
            $queryMismatches[] = 'TALLER_REDSYS_QUERY_IDPAG_INVALID';
        }
        try {
            if (!is_string($query['import'] ?? null)
                || TallerLegacyAmountGuard::cents($query['import']) !== (int) $signedAmount
            ) {
                $queryMismatches[] = 'TALLER_REDSYS_AMOUNT_MISMATCH';
            }
        } catch (Throwable $ignored) {
            $queryMismatches[] = 'TALLER_REDSYS_AMOUNT_MISMATCH';
        }
        $signedCents = (int) $signedAmount;
        return [
            'order' => $order,
            'amount_cents' => $signedCents,
            'amount_euros' => TallerLegacyAmountGuard::euros($signedCents),
            'query_mismatches' => $queryMismatches,
            'response_code' => $response,
            'merchant_code' => $signedMerchantCode,
            'terminal' => $signedTerminal,
        ];
    }
}
