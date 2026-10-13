<?php
declare(strict_types=1);

/**
 * Private, append-only evidence inbox for Redsys V1 TALLER callbacks.
 *
 * Receiving a signed bank notification is NOT authority to collect an IDPAG,
 * issue an invoice or update the historic WEB ledger: IDPAG came from an
 * unsigned legacy query string. Only authorized reconciliation may settle it.
 */
final class TallerLegacyReviewInbox
{
    /** @return array{stored:bool,receipt_hash:string} */
    public static function store(array $receipt, array $query, array $post): array
    {
        $dir = self::privateDirectory();
        $order = (string) ($receipt['order'] ?? '');
        $amount = $receipt['amount_cents'] ?? null;
        $response = (string) ($receipt['response_code'] ?? '');
        $merchant = (string) ($receipt['merchant_code'] ?? '');
        $terminal = (string) ($receipt['terminal'] ?? '');
        $parameters = $post['Ds_MerchantParameters'] ?? null;
        if (!preg_match('/^[0-9]{4,12}$/D', $order)
            || !is_int($amount) || $amount <= 0
            || !preg_match('/^[0-9]{4}$/D', $response)
            || !preg_match('/^[0-9]{8,15}$/D', $merchant)
            || !preg_match('/^[0-9]{1,3}$/D', $terminal)
            || !is_string($parameters) || $parameters === '' || strlen($parameters) > 16384) {
            throw new RuntimeException('TALLER_REVIEW_INVALID_VERIFIED_RECEIPT');
        }

        // Multiple DISTINCT signed callbacks per DS_ORDER are stored separately.
        // Identical repeated notifications become an idempotent receipt.
        $payloadHash = hash('sha256', $parameters);
        $orderHash = hash('sha256', 'TALLER|' . $order);
        $filename = $orderHash . '-' . $payloadHash . '.json';
        $path = $dir . DIRECTORY_SEPARATOR . $filename;

        $claimedIdpag = $query['idPag'] ?? null;
        $claimedIdpag = is_string($claimedIdpag)
            && preg_match('/^[1-9][0-9]{0,11}$/D', $claimedIdpag)
            ? $claimedIdpag : null;
        $document = [
            'schema' => 'TALLER_REDSYS_V1_REVIEW/1',
            'received_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'ds_order' => $order,
            'amount_cents' => $amount,
            'response_code' => $response,
            'merchant_code' => $merchant,
            'terminal' => $terminal,
            'currency' => '978',
            'signature_verified' => true,
            'signature_version' => 'HMAC_SHA256_V1',
            'signed_parameters_sha256' => $payloadHash,
            'untrusted_query_idpag_claim' => $claimedIdpag,
            'legacy_query_mismatches' => $receipt['query_mismatches'] ?? [],
            'status' => 'REVIEW_REQUIRED',
            'auto_ledger_write' => false,
        ];
        $json = json_encode($document, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        $handle = @fopen($path, 'x');
        if ($handle === false) {
            // No overwrite, including when an identical signed callback arrives
            // concurrently. Never acknowledge a missing/incomplete record.
            if (is_file($path)) {
                $existing = @file_get_contents($path);
                $decoded = is_string($existing) ? json_decode($existing, true) : null;
                if (is_array($decoded)
                    && ($decoded['schema'] ?? null) === $document['schema']
                    && ($decoded['ds_order'] ?? null) === $order
                    && ($decoded['signed_parameters_sha256'] ?? null) === $payloadHash
                    && ($decoded['status'] ?? null) === 'REVIEW_REQUIRED') {
                    return ['stored' => false, 'receipt_hash' => $payloadHash];
                }
            }
            throw new RuntimeException('TALLER_REVIEW_PERSISTENCE_UNAVAILABLE');
        }

        try {
            if (!@chmod($path, 0600)) {
                throw new RuntimeException('TALLER_REVIEW_PERMISSIONS_INVALID');
            }
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('TALLER_REVIEW_LOCK_FAILED');
            }
            $remaining = $json;
            while ($remaining !== '') {
                $written = fwrite($handle, $remaining);
                if (!is_int($written) || $written <= 0) {
                    throw new RuntimeException('TALLER_REVIEW_WRITE_FAILED');
                }
                $remaining = substr($remaining, $written);
            }
            if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) {
                throw new RuntimeException('TALLER_REVIEW_FLUSH_FAILED');
            }
            flock($handle, LOCK_UN);
            fclose($handle);
        } catch (Throwable $failure) {
            fclose($handle);
            @unlink($path);
            throw $failure;
        }

        return ['stored' => true, 'receipt_hash' => $payloadHash];
    }

    private static function privateDirectory(): string
    {
        $configured = trim((string) getenv('SIF_TALLER_LEGACY_REVIEW_DIR'));
        if ($configured === '' || !str_starts_with($configured, '/')) {
            throw new RuntimeException('TALLER_REVIEW_DIR_NOT_CONFIGURED');
        }
        $real = realpath($configured);
        if ($real === false || !is_dir($real) || !is_writable($real)
            || is_link($configured)) {
            throw new RuntimeException('TALLER_REVIEW_DIR_UNAVAILABLE');
        }
        $docroot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if ($docroot !== false
            && ($real === $docroot || str_starts_with($real, $docroot . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('TALLER_REVIEW_DIR_MUST_BE_PRIVATE');
        }
        if (preg_match('~/(?:htdocs/)?public(?:/|$)~i', $real)) {
            throw new RuntimeException('TALLER_REVIEW_DIR_MUST_BE_PRIVATE');
        }
        $permissions = fileperms($real);
        if ($permissions === false || ($permissions & 0077) !== 0) {
            // Only the PHP owner may traverse/list/read stored payment evidence.
            throw new RuntimeException('TALLER_REVIEW_DIR_PERMISSIONS_NOT_PRIVATE');
        }
        return $real;
    }
}
