<?php
declare(strict_types=1);

/**
 * Append-only, private, durable custody for signed historical GRUP notices.
 * No file in this inbox is proof of an enrollment, an invoice or a settled debt.
 */
final class GroupLegacyReviewInbox
{
    public static function store(array $verified, array $query, array $post): array
    {
        $dir = self::privateDirectory();
        $order = (string) ($verified['order'] ?? '');
        $sha = (string) ($verified['payload_sha256'] ?? '');
        $parameters = $post['Ds_MerchantParameters'] ?? null;
        $signature = $post['Ds_Signature'] ?? null;
        if (!preg_match('/^[0-9]{4,12}$/D', $order)
            || !preg_match('/^[a-f0-9]{64}$/D', $sha)
            || !is_int($verified['amount_cents'] ?? null)
            || ($verified['amount_cents'] ?? 0) <= 0
            || !is_string($parameters) || $parameters === ''
            || !is_string($signature) || $signature === ''
            || !hash_equals($sha, hash('sha256', $parameters))) {
            throw new RuntimeException('GROUP_V1_REVIEW_EVIDENCE_INVALID');
        }

        // A valid V1 MAC is the same bank evidence with either Base64 or
        // Base64URL encoding. Preserve the signed parameters verbatim,
        // canonicalize the authenticated signature for replay deduplication.
        $macBytes = base64_decode(strtr($signature, '-_', '+/'), true);
        if (!is_string($macBytes) || strlen($macBytes) !== 32) {
            throw new RuntimeException('GROUP_V1_REVIEW_MAC_INVALID');
        }
        $signature = rtrim(strtr(base64_encode($macBytes), '+/', '-_'), '=');

        // An identical signed notice has a stable name; distinct signed
        // callbacks for one DS_ORDER remain separate and demand reconciliation.
        $name = hash('sha256', 'GRUP_V1|' . $order) . '-' . $sha . '.json';
        $destination = $dir . DIRECTORY_SEPARATOR . $name;
        $unsignedOrder = is_string($query['order'] ?? null) ? $query['order'] : '';
        $claimedIdpag = $query['idPag'] ?? null;
        $claimedIdpag = is_string($claimedIdpag)
            && preg_match('/^[1-9][0-9]{0,11}$/D', $claimedIdpag)
            ? $claimedIdpag : null;
        $document = [
            'schema' => 'GRUP_REDSYS_V1_REVIEW/1',
            'received_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'ds_order' => $order,
            'amount_cents' => $verified['amount_cents'],
            'response_code' => (string) $verified['response_code'],
            'provider_authorized' => (int) $verified['response_code'] <= 99,
            'merchant_code' => (string) $verified['merchant_code'],
            'terminal' => (string) $verified['terminal'],
            'currency' => '978',
            'signature_verified' => true,
            'signature_version' => 'HMAC_SHA256_V1',
            'signed_parameters_sha256' => $sha,
            // Restricted to the private inbox: independent future verification.
            'redsys_signed_parameters' => $parameters,
            'redsys_signature' => $signature,
            'untrusted_query_idpag_claim' => $claimedIdpag,
            'untrusted_query_order_matches' => $unsignedOrder === $order,
            // Do not serialize raw unsigned GET (may contain PII or arrays).
            'untrusted_query_sha256' => hash('sha256',
                ($claimedIdpag ?? '') . '|' . (
                    preg_match('/^[0-9]{4,12}$/D', $unsignedOrder) ? $unsignedOrder : ''
                )),
            'status' => 'REVIEW_REQUIRED',
            'auto_ledger_write' => false,
            'settlement_authorized' => false,
        ];
        $json = json_encode($document, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        // Build a complete fsynced temp file, then publish via atomic hardlink:
        // readers cannot accept an empty or half-written duplicate receipt.
        $temp = @tempnam($dir, 'group-v1-');
        if (!is_string($temp)) {
            throw new RuntimeException('GROUP_V1_REVIEW_TEMP_UNAVAILABLE');
        }
        $handle = false;
        try {
            if (!@chmod($temp, 0600)) {
                throw new RuntimeException('GROUP_V1_REVIEW_FILE_PERMISSIONS');
            }
            $handle = @fopen($temp, 'wb');
            if ($handle === false || !flock($handle, LOCK_EX)) {
                throw new RuntimeException('GROUP_V1_REVIEW_LOCK_UNAVAILABLE');
            }
            $remaining = $json;
            while ($remaining !== '') {
                $bytes = fwrite($handle, $remaining);
                if (!is_int($bytes) || $bytes <= 0) {
                    throw new RuntimeException('GROUP_V1_REVIEW_WRITE_FAILED');
                }
                $remaining = substr($remaining, $bytes);
            }
            if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) {
                throw new RuntimeException('GROUP_V1_REVIEW_FLUSH_FAILED');
            }
            flock($handle, LOCK_UN);
            fclose($handle);
            $handle = false;

            if (@link($temp, $destination)) {
                return ['stored' => true, 'payload_sha256' => $sha];
            }

            // No overwrite; an authenticated repeat may acknowledge only an
            // already complete, semantically identical immutable receipt.
            $existing = @file_get_contents($destination);
            $prior = is_string($existing) ? json_decode($existing, true) : null;
            if (is_array($prior)
                && ($prior['schema'] ?? null) === $document['schema']
                && ($prior['ds_order'] ?? null) === $order
                && ($prior['signed_parameters_sha256'] ?? null) === $sha
                && ($prior['redsys_signed_parameters'] ?? null) === $parameters
                && ($prior['redsys_signature'] ?? null) === $signature
                && ($prior['status'] ?? null) === 'REVIEW_REQUIRED'
                && ($prior['auto_ledger_write'] ?? null) === false) {
                return ['stored' => false, 'payload_sha256' => $sha];
            }
            throw new RuntimeException('GROUP_V1_REVIEW_PERSISTENCE_CONFLICT');
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($temp);
        }
    }

    private static function privateDirectory(): string
    {
        $configured = trim((string) getenv('SIF_GROUP_LEGACY_REVIEW_DIR'));
        if ($configured === '' || !str_starts_with($configured, '/')
            || is_link($configured)) {
            throw new RuntimeException('GROUP_V1_REVIEW_DIR_NOT_CONFIGURED');
        }
        $real = realpath($configured);
        if ($real === false || !is_dir($real) || !is_writable($real)) {
            throw new RuntimeException('GROUP_V1_REVIEW_DIR_UNAVAILABLE');
        }
        $root = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if (($root !== false
            && ($real === $root || str_starts_with($real, $root . DIRECTORY_SEPARATOR)))
            || preg_match('~/(?:htdocs/)?public(?:/|$)~i', $real)) {
            throw new RuntimeException('GROUP_V1_REVIEW_DIR_PUBLIC');
        }
        $mode = fileperms($real);
        if ($mode === false || ($mode & 0077) !== 0) {
            throw new RuntimeException('GROUP_V1_REVIEW_DIR_PERMISSIONS_NOT_PRIVATE');
        }
        return $real;
    }
}
