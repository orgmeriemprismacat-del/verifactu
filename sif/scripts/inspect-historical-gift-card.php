<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Service\GiftEntitlementIssuerService;
use Prisma\Sif\Service\HistoricalGiftEntitlementBackfillService;
use Prisma\Sif\Service\PaidGiftCardService;
use Prisma\Sif\Service\PrivateDocumentWriter;

// Single-gift, read-only triage. No rendering, delivery, outbox, or database writes.
// Report contains no bearer code, hash of the code, email, or personalization.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (count($argv) !== 2 || !preg_match('/^--gift-id=([1-9][0-9]{0,9})$/D', $argv[1], $m)
    || (float)$m[1] > 2147483647) {
    fwrite(STDERR, "Usage: php sif/scripts/inspect-historical-gift-card.php --gift-id=123\n");
    exit(1);
}
$id = (int)$m[1];
$config = require dirname(__DIR__) . '/config/sif.php';
if (($config['env'] ?? null) !== getenv('SIF_ENV')
    || !in_array($config['env'] ?? null, ['development','test','preproduction'], true)) {
    fwrite(STDERR, "Historical gift diagnostic is restricted to DEV/TEST/PRE.\n");
    exit(1);
}

try {
    $db = ConnectionFactory::make($config);
    $legacy = ConnectionFactory::makeLegacy($config);
    foreach ([$db, $legacy] as $connection) {
        if ($connection->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Reliable database reads required');
        }
    }
    $repo = new CommercialEntitlementRepository(new UuidGenerator());
    $service = new HistoricalGiftEntitlementBackfillService(
        $repo, new GiftEntitlementIssuerService(new UuidGenerator(), $repo)
    );
    $items = $service->inventory($db, $legacy, $id)['items'];
    if (count($items) !== 1) {
        throw new RuntimeException('Gift missing or ambiguous');
    }
    $item = $items[0];
    $report = [
        'gift_id' => $id,
        'read_only' => true,
        'inventory_status' => $item['status'],
        'validity' => 'REVIEW_REQUIRED',
        'personalization' => 'NOT_ASSESSED',
        'notification' => 'NOT_ASSESSED',
        'historical_evidence' => ['pdf'=>'NOT_ASSESSED','personalization'=>'NOT_ASSESSED'],
        'delivery_authorized' => false,
    ];
    // This diagnostic is not an authorization to restore a used or
    // unproven gift, even when a snapshot happens to be present.
    if (($item['legacy_used'] ?? true) === false
        && in_array($item['status'], ['ENTITLEMENT_PRESENT','GIFT_VALIDITY_REVIEW'], true)) {
        try {
            // No confirmedPurchaseDate: existing service takes the read-only path.
            $expiry = $service->reconcileExpiry($db, $legacy, $id);
            $report['validity'] = $expiry['expired'] ? 'ORIGINAL_TERM_ELAPSED'
                : ($expiry['previous_expiry'] === null ? 'MISSING_EXPIRY_RECONCILABLE' : 'EXPIRY_MATCHES_CHARGE');
            $report['original_purchase_date'] = $expiry['purchase_date'];
            $report['expected_expiry_utc'] = $expiry['expires_at'];
            $report['expiry_write_needed'] = $expiry['previous_expiry'] === null;

            $stmt = $db->prepare("SELECT e.CODE_HASH, e.RULE_SNAPSHOT_JSON, o.UUID_OPERATION,
                o.UUID_FACTURA, o.UUID_PAYMENT, o.SOURCE_ID, i.SOURCE_TYPE AS intent_source,
                i.SOURCE_ID AS intent_source_id, i.SNAPSHOT_JSON
                FROM commercial_entitlement e
                JOIN commercial_operation o ON o.UUID_OPERATION=e.ORIGIN_UUID_OPERATION
                LEFT JOIN redsys_payment_intent i ON i.UUID_INTENT=o.UUID_INTENT
                WHERE e.UUID_ENTITLEMENT=? AND e.ENTITLEMENT_TYPE='GIFT'
                AND o.SOURCE_TYPE='REGAL' AND o.OPERATION_TYPE='GIFT_PURCHASE' AND o.SOURCE_ID=?");
            if (!$stmt->execute([$expiry['uuid_entitlement'], (string)$id])) {
                throw new RuntimeException('Origin read failed');
            }
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) {
                throw new RuntimeException('Origin changed or ambiguous');
            }
            $origin = $rows[0];
            $report['personalization'] = 'MISSING_OR_INVALID_FROZEN_SNAPSHOT';
            $snapshot = json_decode((string)($origin['SNAPSHOT_JSON'] ?? ''), true);
            $rule = json_decode((string)$origin['RULE_SNAPSHOT_JSON'], true);
            $gift = $snapshot['gift'] ?? null;
            if (is_array($gift) && is_array($rule)
                && $origin['intent_source'] === 'REGAL'
                && (string)$origin['intent_source_id'] === (string)$id
                && (string)($gift['ID'] ?? '') === (string)$id
                && (string)($rule['legacy_gift_id'] ?? '') === (string)$id
                && ($snapshot['operation']['uuid'] ?? null) === $origin['UUID_OPERATION']
                && is_string($gift['CODI'] ?? null)
                && hash_equals((string)$origin['CODE_HASH'], hash('sha256', trim($gift['CODI'])))
                && strtoupper(trim((string)($gift['CCURS'] ?? ''))) === ($rule['legacy_course_code'] ?? null)) {
                try {
                    PaidGiftCardService::cardFields($gift);
                    // Structural candidate only: the paid-card service still
                    // must validate the full payment, recipient and custody.
                    $report['personalization'] = 'FROZEN_FIELDS_PRESENT_UNVERIFIED_FOR_DELIVERY';
                } catch (Throwable) {
                    // Missing style/dedication or other original card fields.
                }
            }

            $notice = $db->prepare("SELECT COUNT(*) FROM notification_outbox
                WHERE TEMPLATE_CODE='GIFT_PAYMENT_CONFIRMED' AND RECIPIENT_TYPE='COMPRADOR'
                AND UUID_FACTURA=? AND UUID_PAYMENT=?
                AND JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON,'$.uuid_entitlement'))=?");
            if (!$notice->execute([$origin['UUID_FACTURA'], $origin['UUID_PAYMENT'], $expiry['uuid_entitlement']])) {
                throw new RuntimeException('Notification read failed');
            }
            $n = (int)$notice->fetchColumn();
            $report['notification'] = $n === 1 ? 'ONE_CANDIDATE_UNVERIFIED' : ($n === 0 ? 'MISSING' : 'AMBIGUOUS');
            // Separate from normal card custody. Report only status, not paths,
            // source contents, buyer data or secrets. No inbox dependency.
            try {
                $storage = new PrivateDocumentWriter((string)($config['documents']['root'] ?? ''),20971520,dirname(__DIR__).'/public');
                $uuid = $expiry['uuid_entitlement'];
                if (!is_string($uuid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)) {
                    throw new RuntimeException('Invalid historical identity');
                }
                foreach (['pdf'=>'pdf','personalization'=>'json'] as $kind=>$extension) {
                    $key = 'targetes-regal-historic/' . $uuid . '/' . $kind . '.' . $extension;
                    try {
                        $file = $storage->readVerifiedIfExists($key);
                        $meta = $storage->readVerifiedIfExists($key . '.json');
                        $source = $storage->readVerifiedIfExists($key . '.source');
                        $audit = $db->prepare("SELECT AFTER_HASH FROM sif_audit_event
                            WHERE ACTION='GIFT_HISTORICAL_EVIDENCE_IMPORT' AND RESULT='SUCCEEDED'
                            AND RESOURCE_TYPE='GIFT_CARD' AND RESOURCE_ID=? AND CORRELATION_ID=?");
                        if (!$audit || !$audit->execute([$uuid,hash('sha256','UC017|HISTORICAL_EVIDENCE|' . $uuid . '|' . $kind)])) {
                            throw new RuntimeException('Historical audit unavailable');
                        }
                        $events = $audit->fetchAll(PDO::FETCH_COLUMN);
                        $status = 'REVIEW_REQUIRED';
                        if ($file===null && $meta===null && $source===null && $events===[]) {
                            $status = 'MISSING';
                        } elseif ($meta!==null && $events===[] && ($file===null || $source===null)) {
                            $status = 'PARTIAL_QUARANTINE_REVIEW';
                        } elseif ($file!==null && $meta!==null && $source!==null) {
                            $m = json_decode($meta['contents'],true,16,JSON_THROW_ON_ERROR);
                            if (is_array($m) && ($m['version']??null)===1 && ($m['gift_id']??null)===$id
                                && ($m['uuid_entitlement']??null)===$uuid && ($m['kind']??null)===$kind
                                && ($m['uuid_factura']??null)===$origin['UUID_FACTURA']
                                && ($m['uuid_payment']??null)===$origin['UUID_PAYMENT']
                                && ($m['status']??null)==='OPERATOR_REVIEWED_EVIDENCE_ONLY'
                                && ($m['size']??null)===$file['size'] && ($m['source_size']??null)===$source['size']
                                && hash_equals($file['hash'],(string)($m['evidence_sha256']??''))
                                && hash_equals($source['hash'],(string)($m['source_reference_sha256']??''))) {
                                $status = $events===[] ? 'AWAITING_AUDIT_REVIEW'
                                    : (count($events)===1 && hash_equals($meta['hash'],(string)$events[0])
                                        ? 'QUARANTINED_AUDITED' : 'REVIEW_REQUIRED');
                            }
                        }
                        $report['historical_evidence'][$kind]=$status;
                    } catch (Throwable) {
                        $report['historical_evidence'][$kind]='REVIEW_REQUIRED';
                    }
                }
            } catch (Throwable) {
                $report['historical_evidence']=['pdf'=>'REVIEW_REQUIRED','personalization'=>'REVIEW_REQUIRED'];
            }
        } catch (Throwable) {
            // Never disclose DB errors or sensitive fields, and never let a
            // partial read look like approval to deliver.
            $report['validity'] = 'REVIEW_REQUIRED';
            unset($report['original_purchase_date'], $report['expected_expiry_utc'], $report['expiry_write_needed']);
            $report['personalization'] = 'REVIEW_REQUIRED';
            $report['notification'] = 'REVIEW_REQUIRED';
        }
    } elseif ($item['status'] === 'READY_TO_BACKFILL') {
        $report['validity'] = 'ORDINARY_ENTITLEMENT_BACKFILL_REVIEW';
    }
    echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "Historical gift diagnostic failed; review source evidence privately.\n");
    exit(1);
}
