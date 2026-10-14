<?php
declare(strict_types=1);

/**
 * Append-only evidence custody for pre-cutover Redsys notifications.
 *
 * Receipt persistence is NOT a payment allocation, invoice creation, nor
 * cancellation/revocation override. The operator must reconcile to the SIF
 * canonical ledger (and, where needed, historic GESTIO evidence) by DS_ORDER.
 */
final class LegacyRedsysReviewInbox
{
    /** @return array{stored:bool,receipt_hash:string} */
    public static function store(array $verified, array $post, array $query): array
    {
        $directory = self::privateDirectory();
        $channel = (string) ($verified['channel'] ?? '');
        $order = (string) ($verified['ds_order'] ?? '');
        $hash = (string) ($verified['parameters_hash'] ?? '');
        if (!in_array($channel, ['GROUP', 'GROUP_PACK', 'COURSE', 'GIFT'], true)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || !is_string($post['Ds_MerchantParameters'] ?? null)
            || !hash_equals($hash, hash('sha256', $post['Ds_MerchantParameters']))
            || !is_string($post['Ds_Signature'] ?? null)
        ) {
            throw new RuntimeException('LEGACY_REDSYS_RECEIPT_INVALID');
        }
        // The verifier has authenticated this MAC. Normalize only its
        // representation; signed MerchantParameters bytes stay untouched.
        $rawMac = base64_decode(strtr((string) $post['Ds_Signature'], '-_', '+/'), true);
        if (!is_string($rawMac) || !in_array(strlen($rawMac), [32, 64], true)) {
            throw new RuntimeException('LEGACY_REDSYS_RECEIPT_MAC_INVALID');
        }
        $stableSignature = rtrim(strtr(base64_encode($rawMac), '+/', '-_'), '=');
        $receiptHash = hash('sha256', $channel . '|' . $order . '|' . $hash);
        $filename = $receiptHash . '.json';
        $destination = $directory . DIRECTORY_SEPARATOR . $filename;
        $claimedIdpag = $query['idPag'] ?? null;
        if (!is_string($claimedIdpag) || preg_match('/^[1-9][0-9]{0,11}$/D', $claimedIdpag) !== 1) {
            $claimedIdpag = null;
        }
        $document = [
            'schema' => 'PRISMA_LEGACY_REDSYS_RECEIPT/1',
            'recorded_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'channel' => $channel,
            'ds_order' => $order,
            'amount_cents' => $verified['amount_cents'],
            'amount' => $verified['amount'],
            'response_code' => $verified['response_code'],
            'authorized' => $verified['authorized'],
            'merchant_code' => $verified['merchant_code'],
            'terminal' => $verified['terminal'],
            'currency' => $verified['currency'],
            'signature_version' => $verified['signature_version'],
            'signed_parameters_sha256' => $hash,
            'merchant_context_sha256' => $verified['merchant_context_hash'],
            // Encrypted/private evidence for authorized offline verification.
            'signed_merchant_parameters' => $post['Ds_MerchantParameters'],
            'received_signature' => $stableSignature,
            'untrusted_query_idpag_claim' => $claimedIdpag,
            'untrusted_query_type_claim' => in_array($query['tipusInsc'] ?? null, ['G', 'P'], true)
                ? $query['tipusInsc'] : null,
            'legacy_query_mismatches' => $verified['legacy_query_mismatches'] ?? [],
            'status' => 'REVIEW_REQUIRED',
            'reconciliation_key' => 'REDSYS|' . $order,
            'auto_payment_write' => false,
            'auto_invoice_write' => false,
            'auto_web_balance_write' => false,
            // Expired or revoked attempts must still have their signed bank
            // receipt preserved; no callback ever revives an invitation.
            'expiry_revocation_policy' => 'PRESERVE_RECEIPT_NO_AUTOMATIC_SETTLEMENT',
        ];
        $data = json_encode($document, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        // Write a complete private temp file first; publish it atomically via
        // hard link. Same callback across processes cannot publish twice.
        $temporary = tempnam($directory, '.receipt-');
        if ($temporary === false) {
            throw new RuntimeException('LEGACY_REDSYS_CUSTODY_TEMP_UNAVAILABLE');
        }
        $handle = null;
        try {
            if (!chmod($temporary, 0600)) {
                throw new RuntimeException('LEGACY_REDSYS_CUSTODY_PERMISSIONS');
            }
            $handle = fopen($temporary, 'wb');
            if ($handle === false || !flock($handle, LOCK_EX)) {
                throw new RuntimeException('LEGACY_REDSYS_CUSTODY_LOCK_FAILED');
            }
            $remaining = $data;
            while ($remaining !== '') {
                $written = fwrite($handle, $remaining);
                if (!is_int($written) || $written <= 0) {
                    throw new RuntimeException('LEGACY_REDSYS_CUSTODY_WRITE_FAILED');
                }
                $remaining = substr($remaining, $written);
            }
            if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) {
                throw new RuntimeException('LEGACY_REDSYS_CUSTODY_FLUSH_FAILED');
            }
            flock($handle, LOCK_UN);
            fclose($handle);
            $handle = null;

            if (!@link($temporary, $destination)) {
                // A parallel replay may have won. Only ACK verified complete
                // identical evidence, not a partial file or hostile collision.
                $old = @file_get_contents($destination);
                $existing = is_string($old) ? json_decode($old, true) : null;
                if (!is_array($existing)
                    || ($existing['schema'] ?? null) !== $document['schema']
                    || ($existing['channel'] ?? null) !== $channel
                    || ($existing['ds_order'] ?? null) !== $order
                    || ($existing['signed_parameters_sha256'] ?? null) !== $hash
                    || ($existing['signed_merchant_parameters'] ?? null) !== $post['Ds_MerchantParameters']
                    || ($existing['received_signature'] ?? null) !== $stableSignature
                    || ($existing['status'] ?? null) !== 'REVIEW_REQUIRED'
                ) {
                    throw new RuntimeException('LEGACY_REDSYS_CUSTODY_CONFLICT');
                }
                return ['stored' => false, 'receipt_hash' => $receiptHash];
            }
            return ['stored' => true, 'receipt_hash' => $receiptHash];
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($temporary);
        }
    }

    public static function privateDirectory(): string
    {
        $configured = trim((string) getenv('SIF_REDSYS_LEGACY_REVIEW_DIR'));
        if ($configured === '' || !str_starts_with($configured, '/')
            || is_link($configured)) {
            throw new RuntimeException('LEGACY_REDSYS_REVIEW_DIR_NOT_CONFIGURED');
        }
        $real = realpath($configured);
        if ($real === false || !is_dir($real) || !is_writable($real)) {
            throw new RuntimeException('LEGACY_REDSYS_REVIEW_DIR_UNAVAILABLE');
        }
        $docroot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if ($docroot !== false
            && ($docroot === $real || str_starts_with($real, $docroot . DIRECTORY_SEPARATOR))
        ) {
            throw new RuntimeException('LEGACY_REDSYS_REVIEW_DIR_PUBLIC');
        }
        if (preg_match('~/(?:htdocs/)?public(?:/|$)~i', $real)) {
            throw new RuntimeException('LEGACY_REDSYS_REVIEW_DIR_PUBLIC');
        }
        $permissions = fileperms($real);
        if ($permissions === false || ($permissions & 0077) !== 0) {
            throw new RuntimeException('LEGACY_REDSYS_REVIEW_DIR_NOT_PRIVATE');
        }
        return $real;
    }
}
