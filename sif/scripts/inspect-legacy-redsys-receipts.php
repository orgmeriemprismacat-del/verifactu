<?php
declare(strict_types=1);

/**
 * Offline, READ-ONLY SIF reconciliation of archived Redsys V1/V2 callbacks.
 *
 * Run with finance review access and SELECT-only SIF credentials:
 *   SIF_REDSYS_LEGACY_REVIEW_DIR=/absolute/private/dir php sif/scripts/inspect-legacy-redsys-receipts.php
 *
 * No payment, invoice, WEB balance, notification or invoice relationship is
 * ever inserted/updated. REVIEW_* outcomes require authorized follow-up in
 * the canonical payment workflow, not execution of old WEB PHP.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\RedsysSignatureValidator;

try {
    $directory = trim((string) getenv('SIF_REDSYS_LEGACY_REVIEW_DIR'));
    $real = $directory === '' ? false : realpath($directory);
    if ($real === false || $directory[0] !== '/' || is_link($directory)
        || !is_dir($real) || ($p = fileperms($real)) === false
        || ($p & 0077) !== 0 || preg_match('~/(?:htdocs/)?public(?:/|$)~i', $real)) {
        throw new RuntimeException('Private evidence directory unavailable');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $merchant = trim((string) ($config['redsys']['merchant_code'] ?? ''));
    if ($merchant === '') throw new RuntimeException('Redsys merchant identity not configured');

    $keys = array_values(array_unique(array_filter([
        trim((string) ($config['redsys']['merchant_key'] ?? '')),
        trim((string) getenv('REDSYS_LEGACY_MERCHANT_KEY')),
    ], static fn (string $key): bool => $key !== '')));
    if ($keys === []) throw new RuntimeException('Redsys verification key unavailable');

    $notifications = $db->prepare(
        'SELECT IMPORT, RESPONSE_CODE, SIGNATURE_VALID, STATUS FROM redsys_notifications WHERE DS_ORDER = ?'
    );
    $payments = $db->prepare(
        'SELECT UUID_PAYMENT, IMPORT, ESTAT, TIPUS_MOVIMENT FROM payment_transaction WHERE DS_ORDER = ?'
    );
    $allocations = $db->prepare(
        'SELECT UUID_FACTURA, IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT = ?'
    );
    $relations = $db->prepare(
        'SELECT DISTINCT UUID_FACTURA FROM fact_rels WHERE DS_ORDER = ?'
    );

    $results = [];
    $seenOrders = [];
    foreach (glob($real . '/*.json') ?: [] as $path) {
        if (is_link($path) || filesize($path) > 25000 || (fileperms($path) & 0077) !== 0) {
            throw new RuntimeException('Unsafe evidence file');
        }
        $doc = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($doc) || ($doc['status'] ?? null) !== 'REVIEW_REQUIRED') {
            throw new RuntimeException('Unknown legacy receipt format');
        }
        $schema = $doc['schema'] ?? null;
        $historicalGroup = $schema === 'GRUP_REDSYS_V1_REVIEW/1';
        if (!$historicalGroup && $schema !== 'PRISMA_LEGACY_REDSYS_RECEIPT/1') {
            throw new RuntimeException('Unsupported historical signed receipt schema');
        }
        if ($historicalGroup) {
            if (($doc['auto_ledger_write'] ?? null) !== false
                || ($doc['settlement_authorized'] ?? null) !== false) {
                throw new RuntimeException('Legacy GRUP receipt has unsafe settlement state');
            }
        } elseif (($doc['auto_payment_write'] ?? null) !== false
            || ($doc['auto_invoice_write'] ?? null) !== false) {
            throw new RuntimeException('Legacy receipt has unsafe settlement state');
        }
        $order = (string) ($doc['ds_order'] ?? '');
        $encoded = (string) ($historicalGroup
            ? ($doc['redsys_signed_parameters'] ?? '')
            : ($doc['signed_merchant_parameters'] ?? ''));
        $signature = (string) ($historicalGroup
            ? ($doc['redsys_signature'] ?? '')
            : ($doc['received_signature'] ?? ''));
        $version = (string) ($doc['signature_version'] ?? '');
        $channel = $historicalGroup ? 'GRUP_V1' : (string) ($doc['channel'] ?? '');
        $signedHash = hash('sha256', $encoded);
        $expectedFilename = $historicalGroup
            ? hash('sha256', 'GRUP_V1|' . $order) . '-' . $signedHash
            : hash('sha256', $channel . '|' . $order . '|' . $signedHash);
        if (!in_array($channel, ['GROUP','GROUP_PACK','COURSE','GIFT','GRUP_V1'], true)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !hash_equals((string) ($doc['signed_parameters_sha256'] ?? ''), $signedHash)
            || !hash_equals(basename($path, '.json'), $expectedFilename)) {
            throw new RuntimeException('Evidence checksum or identity mismatch');
        }
        $verificationKeys = $keys;
        $verificationMerchant = $merchant;
        if ($historicalGroup) {
            // GRUP's historical key was present in source control. A matching
            // MAC is NOT independent proof of actual bank settlement.
            $oldKey = trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_KEY'));
            $verificationKeys = $oldKey === '' ? [] : [$oldKey];
            $verificationMerchant = trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_MERCHANT_CODE'));
        }
        // Reverify the original MAC, even though WEB verified on receipt.
        $authenticated = null;
        foreach ($verificationKeys as $key) {
            try {
                $authenticated = (new RedsysSignatureValidator($key, $verificationMerchant))
                    ->decodeAndVerify([
                        'Ds_SignatureVersion' => $version,
                        'Ds_MerchantParameters' => $encoded,
                        'Ds_Signature' => $signature,
                    ]);
                break;
            } catch (Throwable $ignored) {}
        }
        if ($authenticated === null
            || !hash_equals($order, (string) ($authenticated['ds_order'] ?? ''))
            || ($historicalGroup
                ? (int) ($doc['amount_cents'] ?? -1) !== (int) str_replace('.', '', (string) ($authenticated['amount'] ?? ''))
                : !hash_equals((string) ($doc['amount'] ?? ''), (string) ($authenticated['amount'] ?? '')))
            || !hash_equals((string) ($doc['response_code'] ?? ''), (string) ($authenticated['response_code'] ?? ''))
        ) {
            $results[] = [
                'ds_order' => $order, 'channel' => $channel, 'status' => 'REVIEW_SIGNATURE',
                'may_auto_post' => false,
            ];
            continue;
        }

        $expected = (string) $authenticated['amount'];
        $response = (int) $authenticated['response_code'];
        $fingerprint = $expected . '|' . ($response <= 99 ? 'AUTHORIZED' : 'DECLINED');
        if (isset($seenOrders[$order]) && $seenOrders[$order] !== $fingerprint) {
            $results[] = [
                'ds_order' => $order, 'channel' => $channel,
                'status' => 'CONFLICT_MULTIPLE_SIGNED_OUTCOMES', 'may_auto_post' => false,
            ];
            continue;
        }
        $seenOrders[$order] = $fingerprint;

        $notifications->execute([$order]);
        $notifs = $notifications->fetchAll(PDO::FETCH_ASSOC);
        $payments->execute([$order]);
        $rows = $payments->fetchAll(PDO::FETCH_ASSOC);
        $relations->execute([$order]);
        $invoices = $relations->fetchAll(PDO::FETCH_COLUMN);

        $status = 'REVIEW_SIGNED_NOT_REGISTERED';
        if ($response > 99) {
            $status = $rows === [] ? 'DECLINED_NO_PAYMENT_EXPECTED' : 'CONFLICT_DECLINED_WITH_PAYMENT';
        } elseif (count($rows) > 1) {
            $status = 'CONFLICT_DUPLICATE_SIF_PAYMENTS';
        } elseif (count($rows) === 1) {
            $payment = $rows[0];
            if ((string) $payment['IMPORT'] !== $expected) {
                $status = 'CONFLICT_PAYMENT_AMOUNT';
            } elseif ((string) $payment['ESTAT'] !== 'CONFIRMED') {
                $status = 'REVIEW_PAYMENT_NOT_CONFIRMED';
            } elseif (strtoupper((string) $payment['TIPUS_MOVIMENT']) !== 'CHARGE') {
                $status = 'CONFLICT_PAYMENT_TYPE';
            } else {
                $allocations->execute([(string) $payment['UUID_PAYMENT']]);
                $applied = $allocations->fetchAll(PDO::FETCH_ASSOC);
                $allocated = 0;
                foreach ($applied as $allocation) {
                    $money = (string) $allocation['IMPORT_ASSIGNAT'];
                    if (!preg_match('/^\d{1,10}\.\d{2}$/D', $money)) {
                        throw new RuntimeException('Unexpected SIF allocation precision');
                    }
                    [$euros, $cents] = explode('.', $money);
                    $allocated += (int) $euros * 100 + (int) $cents;
                }
                $status = $allocated === (int) $doc['amount_cents'] && $applied !== []
                    ? 'MATCHED_EXISTING_PAYMENT_AND_ALLOCATION'
                    : 'REVIEW_PAYMENT_ALLOCATION';
            }
        } elseif ($invoices !== []) {
            $status = 'REVIEW_EXISTING_INVOICE_NO_SIF_PAYMENT';
        } elseif ($notifs !== []) {
            $status = 'REVIEW_EXISTING_SIF_NOTIFICATION_NO_PAYMENT';
        }
        foreach ($notifs as $n) {
            if ((int) ($n['SIGNATURE_VALID'] ?? 0) !== 1
                || (string) $n['IMPORT'] !== $expected) {
                $status = 'CONFLICT_SIF_NOTIFICATION';
                break;
            }
        }

        $comparisonStatus = $status;
        if ($historicalGroup) {
            $status = 'REVIEW_BANK_CONFIRMATION_REQUIRED';
        }
        $results[] = [
            'ds_order' => $order, 'channel' => $channel,
            'status' => $status,
            'sif_comparison_status' => $comparisonStatus,
            'historical_key_not_independent_bank_proof' => $historicalGroup,
            'sif_payments' => count($rows),
            'sif_notifications' => count($notifs),
            'sif_invoice_relations' => count($invoices),
            'may_auto_post' => false,
        ];
    }
    echo json_encode([
        'ok' => true,
        'mode' => 'READ_ONLY_NO_SETTLEMENT',
        'rows' => $results,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Legacy receipt inspection failed. No financial writes performed.\n");
    exit(1);
}
