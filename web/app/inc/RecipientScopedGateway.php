<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/apiRedsys.php');

/** Local cryptographic preflight; never reserves an intent or contacts a bank. */
final class RecipientScopedGateway
{
    public static function assertCryptoReady(string $merchantKey): void
    {
        $decoded = base64_decode($merchantKey, true);
        if (!is_string($decoded) || strlen($decoded) !== 24
            || !function_exists('openssl_encrypt') || !function_exists('openssl_get_cipher_methods')
            || !in_array('des-ede3-cbc', array_map('strtolower', openssl_get_cipher_methods()), true)) {
            throw new RuntimeException('RECIPIENT_GATEWAY_CRYPTO_UNAVAILABLE', 503);
        }
        try {
            $probe = new RedsysAPI();
            $probe->setParameter('DS_MERCHANT_ORDER', '000000000001');
            $probe->setParameter('DS_MERCHANT_AMOUNT', '1');
            $signature = $probe->createMerchantSignature($merchantKey);
            $bytes = is_string($signature) ? base64_decode($signature, true) : false;
            if (!is_string($bytes) || strlen($bytes) !== 32) {
                throw new RuntimeException('RECIPIENT_GATEWAY_CRYPTO_UNAVAILABLE', 503);
            }
        } catch (Throwable $error) {
            throw new RuntimeException('RECIPIENT_GATEWAY_CRYPTO_UNAVAILABLE', 503, $error);
        }
    }
}
