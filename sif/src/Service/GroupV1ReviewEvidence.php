<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Reads only a private, already-custodied GRUP V1 notice. Neither a signed
 * notification nor an unsigned legacy URL proves bank settlement or IDPAG.
 */
final class GroupV1ReviewEvidence
{
    public static function load(string $directory, string $order, string $payloadHash): array
    {
        if (!preg_match('/^[0-9]{4,12}$/D', $order)
            || !preg_match('/^[a-f0-9]{64}$/D', $payloadHash)) {
            throw new \RuntimeException('GROUP_V1_REFERENCE_INVALID');
        }
        if ($directory === '' || !str_starts_with($directory, '/') || is_link($directory)) {
            throw new \RuntimeException('GROUP_V1_PRIVATE_DIRECTORY_REQUIRED');
        }
        $root = realpath($directory);
        $rootMode = $root !== false ? @fileperms($root) : false;
        if ($root === false || !is_dir($root) || $rootMode === false
            || ($rootMode & 0077) !== 0
            || preg_match('~/(?:htdocs/)?public(?:/|$)~i', $root)) {
            throw new \RuntimeException('GROUP_V1_PRIVATE_DIRECTORY_UNAVAILABLE');
        }
        $docroot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if ($docroot !== false && ($root === $docroot
            || str_starts_with($root, $docroot . DIRECTORY_SEPARATOR))) {
            throw new \RuntimeException('GROUP_V1_PUBLIC_DIRECTORY_FORBIDDEN');
        }
        $basename = hash('sha256', 'GRUP_V1|' . $order) . '-' . $payloadHash . '.json';
        $file = $root . DIRECTORY_SEPARATOR . $basename;
        $size = @filesize($file);
        $mode = @fileperms($file);
        if (is_link($file) || !is_file($file) || !is_int($size) || $size < 10
            || $size > 32768 || $mode === false || ($mode & 0077) !== 0) {
            throw new \RuntimeException('GROUP_V1_PRIVATE_RECEIPT_UNAVAILABLE');
        }
        $bytes = @file_get_contents($file);
        if (!is_string($bytes) || strlen($bytes) !== $size) {
            throw new \RuntimeException('GROUP_V1_PRIVATE_RECEIPT_READ_FAILED');
        }
        $record = json_decode($bytes, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($record)
            || ($record['schema'] ?? null) !== 'GRUP_REDSYS_V1_REVIEW/1'
            || ($record['status'] ?? null) !== 'REVIEW_REQUIRED'
            || ($record['auto_ledger_write'] ?? null) !== false
            || ($record['settlement_authorized'] ?? null) !== false
            || ($record['signature_verified'] ?? null) !== true
            || ($record['signature_version'] ?? null) !== 'HMAC_SHA256_V1'
            || ($record['ds_order'] ?? null) !== $order
            || ($record['signed_parameters_sha256'] ?? null) !== $payloadHash) {
            throw new \RuntimeException('GROUP_V1_RECEIPT_INTEGRITY_INVALID');
        }
        return $record;
    }

    public static function reverify(array $record, string $merchantKey, string $merchantCode, string $terminal): array
    {
        $parameters = $record['redsys_signed_parameters'] ?? null;
        $signature = $record['redsys_signature'] ?? null;
        if (!is_string($parameters) || $parameters === '' || strlen($parameters) > 16384
            || !is_string($signature) || $signature === '' || strlen($signature) > 256
            || ($record['signed_parameters_sha256'] ?? null) !== hash('sha256', $parameters)
            || !preg_match('/^[0-9]{8,15}$/D', $merchantCode)
            || !preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw new \RuntimeException('GROUP_V1_RECEIPT_SIGNED_FIELDS_INVALID');
        }
        $validator = new RedsysSignatureValidator($merchantKey, $merchantCode);
        $signed = $validator->decodeAndVerify([
            'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
            'Ds_MerchantParameters' => $parameters,
            'Ds_Signature' => $signature,
        ]);
        if (($signed['signature_version'] ?? null) !== 'HMAC_SHA256_V1'
            || ($signed['transaction_type'] ?? null) !== '0'
            || ($signed['currency'] ?? null) !== 'EUR'
            || (string) ($signed['terminal'] ?? '') === ''
            || (int) $signed['terminal'] !== (int) $terminal
            || ($signed['ds_order'] ?? null) !== ($record['ds_order'] ?? null)
            || ($signed['response_code'] ?? null) !== ($record['response_code'] ?? null)
            || ($signed['merchant_code'] ?? null) !== ($record['merchant_code'] ?? null)
            || (int) ($signed['terminal'] ?? 0) !== (int) ($record['terminal'] ?? -1)
            || ($record['currency'] ?? null) !== '978'
            || ($record['provider_authorized'] ?? null)
                !== ((int) $signed['response_code'] <= 99)
            || self::cents((string) ($signed['amount'] ?? '')) !== ($record['amount_cents'] ?? null)) {
            throw new \RuntimeException('GROUP_V1_RECEIPT_REVERIFICATION_MISMATCH');
        }
        return [
            'order' => (string) $signed['ds_order'],
            'terminal' => (string) $signed['terminal'],
            'amount_cents' => self::cents((string) $signed['amount']),
            'response_code' => (string) $signed['response_code'],
            'payload_hash' => hash('sha256', $parameters),
            'provider_authorized_response' => (int) $signed['response_code'] <= 99,
        ];
    }

    public static function cents(string $money): int
    {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $money)) {
            throw new \RuntimeException('GROUP_V1_EXACT_MONEY_INVALID');
        }
        [$whole, $fraction] = explode('.', $money);
        return (int) $whole * 100 + (int) $fraction;
    }
}
