<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class RedsysSignatureValidator
{
    public function __construct(
        private string $merchantKey,
        private string $expectedMerchantCode = ''
    ) {
        $this->expectedMerchantCode = trim($this->expectedMerchantCode);
    }

    public function decodeAndVerify(array $request, array $context = []): array
    {
        $signatureVersion = $this->field($request, 'Ds_SignatureVersion');
        if (!in_array($signatureVersion, ['HMAC_SHA512_V2', 'HMAC_SHA256_V1'], true)) {
            throw SifException::validation('Unsupported Redsys signature version');
        }

        $merchantParameters = $this->field($request, 'Ds_MerchantParameters');
        $receivedSignature = $this->field($request, 'Ds_Signature');

        if ($merchantParameters === null || $merchantParameters === '') {
            throw SifException::validation('Missing Redsys merchant parameters');
        }
        // The durable journal admits at most 16 KiB of the original signed
        // parameters. Bound untrusted input BEFORE base64/JSON decoding and
        // costly signature derivation so even a valid MAC is never accepted
        // by ingress only to be rejected by signed evidence custody.
        if (strlen($merchantParameters) > 16384) {
            throw SifException::validation('Invalid Redsys merchant parameters');
        }

        if ($receivedSignature === null || $receivedSignature === '') {
            throw SifException::validation('Missing Redsys signature');
        }

        $decoded = $this->decodeMerchantParameters($merchantParameters);
        $expectedSignature = $this->createNotificationSignature(
            $merchantParameters,
            $decoded,
            $signatureVersion
        );

        // Redsys may serialize a valid MAC as standard Base64 or Base64URL.
        // Compare decoded raw MAC bytes, never untrusted textual variants.
        $expectedMac = $this->decodeSignatureBytes($expectedSignature, $signatureVersion);
        $actualMac = $this->decodeSignatureBytes($receivedSignature, $signatureVersion);
        if (!hash_equals($expectedMac, $actualMac)) {
            throw SifException::validation('Invalid Redsys signature');
        }

        return $this->toSifPayload($decoded, $request, $merchantParameters, $signatureVersion);
    }

    private function decodeMerchantParameters(string $merchantParameters): array
    {
        $base64 = strtr($merchantParameters, '-_', '+/');
        $base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);
        $json = base64_decode($base64, true);

        if ($json === false) {
            throw SifException::validation('Invalid Redsys merchant parameters');
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw SifException::validation('Invalid Redsys merchant parameters JSON');
        }

        return $decoded;
    }

    private function createNotificationSignature(
        string $merchantParameters,
        array $decoded,
        string $signatureVersion
    ): string {
        $order = trim((string) $this->field($decoded, 'Ds_Order'));
        if ($order === '' || strlen($order) > 12 || !ctype_alnum($order)) {
            throw SifException::validation('Invalid Redsys order');
        }

        if ($signatureVersion === 'HMAC_SHA512_V2') {
            $key = substr(trim($this->merchantKey), 0, 16);
            if ($key === '') {
                throw SifException::validation('Missing Redsys merchant key');
            }
            if (strlen($key) < 16) {
                $key = str_pad($key, 16, '0', STR_PAD_RIGHT);
            }

            $derived = openssl_encrypt(
                $order,
                'aes-128-cbc',
                $key,
                OPENSSL_RAW_DATA,
                str_repeat("\0", 16)
            );
            if ($derived === false) {
                throw SifException::validation('Could not verify Redsys signature');
            }

            $derivedKey = base64_encode($derived);
            $mac = hash_hmac('sha512', $merchantParameters, $derivedKey, true);

            return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
        }

        $key = base64_decode($this->merchantKey, true);
        if ($key === false || $key === '') {
            throw SifException::validation('Missing Redsys merchant key');
        }

        $derivedKey = $this->encrypt3DesZeroPadded($order, $key);
        $mac = hash_hmac('sha256', $merchantParameters, $derivedKey, true);

        return strtr(base64_encode($mac), '+/', '-_');
    }

    private function encrypt3DesZeroPadded(string $message, string $key): string
    {
        $remainder = strlen($message) % 8;
        if ($remainder !== 0) {
            $message .= str_repeat("\0", 8 - $remainder);
        }

        $encrypted = openssl_encrypt(
            $message,
            'des-ede3-cbc',
            $key,
            OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
            str_repeat("\0", 8)
        );

        if ($encrypted === false) {
            throw SifException::validation('Could not verify Redsys signature');
        }

        return $encrypted;
    }

    private function toSifPayload(
        array $decoded,
        array $request,
        string $merchantParameters,
        string $signatureVersion
    ): array
    {
        $order = $this->field($decoded, 'Ds_Order');
        $amount = $this->field($decoded, 'Ds_Amount');
        $responseCode = trim((string) $this->field($decoded, 'Ds_Response'));
        if ($responseCode === '' || !ctype_digit($responseCode) || strlen($responseCode) > 4) {
            throw SifException::validation('Invalid Redsys response code');
        }

        $transactionType = trim((string) $this->field($decoded, 'Ds_TransactionType'));
        if ($transactionType !== '0') {
            throw SifException::validation('Unexpected Redsys transaction type');
        }

        $merchantCode = trim((string) $this->field($decoded, 'Ds_MerchantCode'));
        if ($this->expectedMerchantCode !== ''
            && ($merchantCode === '' || !hash_equals($this->expectedMerchantCode, $merchantCode))
        ) {
            throw SifException::validation('Unexpected Redsys merchant code');
        }

        $currencyCode = $this->field($decoded, 'Ds_Currency');
        if ($currencyCode !== '978') {
            throw SifException::validation('Unsupported Redsys currency');
        }

        $terminal = $this->field($decoded, 'Ds_Terminal');
        if ($terminal === null || trim($terminal) === '') {
            throw SifException::validation('Missing Redsys terminal');
        }

        return [
            'ds_order' => $order,
            'amount' => $this->normalizeAmount($amount),
            'response_code' => $responseCode,
            'merchant_code' => $merchantCode === '' ? null : $merchantCode,
            'transaction_type' => $transactionType,
            'currency_code' => $currencyCode,
            'currency' => 'EUR',
            'terminal' => $terminal,
            'signature_version' => $signatureVersion,
            'payload_hash' => hash('sha256', $merchantParameters),
            'redsys' => [
                'signature_version' => $signatureVersion,
                'merchant_parameters' => $merchantParameters,
                // A replay with the same MAC in standard Base64 or Base64URL
                // must produce the same immutable evidence snapshot.
                'received_signature' => rtrim(strtr(base64_encode(
                    $this->decodeSignatureBytes(
                        (string) $this->field($request, 'Ds_Signature'),
                        $signatureVersion
                    )
                ), '+/', '-_'), '='),
                'decoded' => $decoded,
            ],
        ];
    }

    private function normalizeAmount(?string $amount): string
    {
        $raw = trim(str_replace(',', '.', (string) $amount));
        if ($raw === '') {
            throw SifException::validation('Invalid Redsys amount');
        }

        // Redsys envia Ds_Amount en la unitat fraccionària mínima (cèntims per EUR).
        if (ctype_digit($raw)) {
            if (strlen($raw) > 12) {
                throw SifException::validation('Invalid Redsys amount');
            }

            return $this->amountFromCents((int) $raw);
        }

        // Compatibilitat defensiva per payloads de proves ja normalitzats.
        if (!preg_match('/^\d{1,10}\.\d{1,2}$/D', $raw)) {
            throw SifException::validation('Invalid Redsys amount');
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return $this->amountFromCents($cents);
    }

    private function amountFromCents(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function decodeSignatureBytes(string $signature, string $version): string
    {
        $signature = str_replace(' ', '+', trim($signature));
        if ($signature === '' || strlen($signature) > 256
            || preg_match('~^[A-Za-z0-9+/_=-]+$~D', $signature) !== 1) {
            throw SifException::validation('Invalid Redsys signature');
        }
        $standard = strtr($signature, '-_', '+/');
        $raw = base64_decode($standard, true);
        $length = $version === 'HMAC_SHA256_V1' ? 32 : 64;
        if (!is_string($raw) || strlen($raw) !== $length
            || !hash_equals(
                rtrim(base64_encode($raw), '='),
                rtrim($standard, '=')
            )
        ) {
            throw SifException::validation('Invalid Redsys signature');
        }
        return $raw;
    }

    private function field(array $values, string $name): ?string
    {
        $upper = strtoupper($name);

        foreach ($values as $key => $value) {
            if (strtoupper((string) $key) !== $upper) {
                continue;
            }

            if ($value === null) {
                return null;
            }

            // MerchantParameters is decoded before checking the MAC. Reject
            // nested JSON values rather than cast them to "Array" and emit a
            // warning for a callback that has not authenticated yet.
            if (!is_scalar($value)) {
                throw SifException::validation('Invalid Redsys field type');
            }

            return (string) $value;
        }

        return null;
    }
}
