<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * Stages individually reviewed historical evidence, not an authorized card.
 * Never writes the live card namespace, renders, sends, or changes the right.
 * CLI caller is a privileged operator; provenance must be reviewed externally.
 */
final class HistoricalGiftEvidenceRecoveryService
{
    public function __construct(
        private HistoricalGiftEntitlementBackfillService $history,
        private PrivateDocumentWriter $storage,
        private SifAuditEventRepository $audit
    ) {}

    public function recover(
        \PDO $db, \PDO $legacy, int $id, string $kind, string $sha256,
        string $sourceSha256, string $reviewer, bool $apply = false
    ): array {
        if ($id < 1 || $id > 2147483647 || !in_array($kind, ['pdf','personalization'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', $sha256)
            || !preg_match('/^[a-f0-9]{64}$/D', $sourceSha256)
            || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $reviewer)
            || $db->inTransaction()
            || !in_array(getenv('SIF_ENV'), ['development','test','preproduction'], true)
            || ($apply && getenv('SIF_HISTORICAL_GIFT_EVIDENCE_IMPORT_ENABLED') !== '1')) {
            throw SifException::forbidden('Historical evidence recovery unavailable');
        }
        // Re-use the exact payment, legacy identity, and unclaimed-right check.
        $expiry = $this->history->reconcileExpiry($db, $legacy, $id);
        $uuid = $expiry['uuid_entitlement'];
        if (!is_string($uuid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)) {
            throw SifException::conflict('Invalid historical entitlement');
        }
        $lock = 'uc017_card_' . $uuid;
        $stmt = $db->prepare('SELECT GET_LOCK(?,10)');
        if (!$stmt || !$stmt->execute([$lock]) || (string)$stmt->fetchColumn() !== '1') {
            throw SifException::conflict('Gift custody busy');
        }

        try {
            // Revalidate after taking the same per-right custody lock as the
            // normal card publisher. No mutable legacy personalization trusted.
            $current = $this->history->reconcileExpiry($db, $legacy, $id);
            if ($current !== $expiry) {
                throw SifException::conflict('Historical purchase changed');
            }
            $s = $db->prepare("SELECT e.CODE_HASH, e.RULE_SNAPSHOT_JSON, o.UUID_FACTURA, o.UUID_PAYMENT
                FROM commercial_entitlement e JOIN commercial_operation o ON o.UUID_OPERATION=e.ORIGIN_UUID_OPERATION
                WHERE e.UUID_ENTITLEMENT=? AND e.ENTITLEMENT_TYPE='GIFT'
                AND o.SOURCE_TYPE='REGAL' AND o.OPERATION_TYPE='GIFT_PURCHASE' AND o.SOURCE_ID=?");
            if (!$s || !$s->execute([$uuid, (string)$id])) {
                throw SifException::unavailable('Historical identity lookup failed');
            }
            $rows = $s->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1) throw SifException::conflict('Historical identity ambiguous');
            $origin = $rows[0];
            $extension = $kind === 'pdf' ? 'pdf' : 'json';
            // Fixed private inbox path; the caller cannot supply a path or URL.
            $source = $this->storage->readVerifiedIfExists(
                'regal-historic-inbox/' . $id . '/' . $sha256 . '.' . $extension
            );
            if ($source === null || !hash_equals($sha256, $source['hash'])) {
                throw SifException::conflict('Reviewed evidence missing or changed');
            }
            $bytes = $source['contents'];
            if ($kind === 'pdf') {
                // Format screening only; not a claim of PDF safety/authenticity.
                if (!str_starts_with($bytes, '%PDF-') || !str_contains(substr($bytes,-1024), '%%EOF')) {
                    throw SifException::validation('Historical PDF format invalid');
                }
            } else {
                if (strlen($bytes) > 65536) throw SifException::validation('Personalization evidence too large');
                $gift = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
                $rule = json_decode((string)$origin['RULE_SNAPSHOT_JSON'], true, 16, JSON_THROW_ON_ERROR);
                if (!is_array($gift) || !is_array($rule)) throw SifException::validation('Invalid original gift evidence');
                $keys = array_keys($gift);
                sort($keys);
                if ($keys !== ['CCURS','CODI','DEDICATORIA','DESTI','ESTIL','ID','NOM_CURS','ORIGEN']
                    || $gift['ID'] !== $id || (int)($rule['legacy_gift_id'] ?? 0) !== $id
                    || !is_string($gift['CODI']) || !is_string($gift['CCURS'])
                    || !hash_equals((string)$origin['CODE_HASH'], hash('sha256', trim($gift['CODI'])))
                    || strtoupper(trim($gift['CCURS'])) !== ($rule['legacy_course_code'] ?? null)) {
                    throw SifException::conflict('Historical personalization identity mismatch');
                }
                PaidGiftCardService::cardFields($gift);
            }

            // Isolated evidence namespace. No reader of active cards uses it.
            $key = 'targetes-regal-historic/' . $uuid . '/' . $kind . '.' . $extension;
            $manifest = [
                'version'=>1, 'gift_id'=>$id, 'uuid_entitlement'=>$uuid,
                'uuid_factura'=>$origin['UUID_FACTURA'], 'uuid_payment'=>$origin['UUID_PAYMENT'],
                'kind'=>$kind, 'evidence_sha256'=>$sha256, 'source_reference_sha256'=>$sourceSha256,
                'size'=>$source['size'], 'declared_reviewer'=>$reviewer,
                'status'=>'OPERATOR_REVIEWED_EVIDENCE_ONLY',
            ];
            $json = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $manifestHash = hash('sha256',$json);
            $saved = $this->storage->readVerifiedIfExists($key);
            $meta = $this->storage->readVerifiedIfExists($key . '.json');
            if (($saved !== null && !hash_equals($sha256,$saved['hash']))
                || ($meta !== null && !hash_equals($manifestHash,$meta['hash']))
                || ($meta !== null && $saved === null)) {
                throw SifException::conflict('Historical evidence already exists with different identity');
            }
            $correlation = hash('sha256','UC017|HISTORICAL_EVIDENCE|' . $uuid . '|' . $kind);
            $q = $db->prepare("SELECT AFTER_HASH FROM sif_audit_event
                WHERE ACTION='GIFT_HISTORICAL_EVIDENCE_IMPORT' AND RESULT='SUCCEEDED'
                AND RESOURCE_TYPE='GIFT_CARD' AND RESOURCE_ID=? AND CORRELATION_ID=?");
            if (!$q || !$q->execute([$uuid,$correlation])) throw SifException::unavailable('Historical evidence audit unavailable');
            $events = $q->fetchAll(\PDO::FETCH_COLUMN);
            if (count($events)>1 || (count($events)===1
                && (!hash_equals($manifestHash,(string)$events[0]) || $saved===null || $meta===null))) {
                throw SifException::conflict('Historical evidence audit mismatch');
            }
            if ($apply && count($events)===0) {
                // Files first; audit last. An interruption can only leave
                // quarantined bytes, not a document eligible for delivery.
                // Retry requires identical bytes, provenance and reviewer.
                $this->storage->writeVerified($key,$bytes);
                $this->storage->writeVerified($key . '.json',$json);
                $this->audit->append($db,[
                    'request_id'=>(new UuidGenerator())->generate(),'correlation_id'=>$correlation,
                    'action'=>'GIFT_HISTORICAL_EVIDENCE_IMPORT','result'=>'SUCCEEDED',
                    'resource_type'=>'GIFT_CARD','resource_id'=>$uuid,
                    'source_environment'=>strtoupper((string)getenv('SIF_ENV')),
                    'source_channel'=>'CLI','actor_type'=>'SYSTEM',
                    'actor_id'=>'historical-gift-evidence-import',
                    'reason_code'=>'UC017_OPERATOR_REVIEWED_EVIDENCE',
                    'after_hash'=>$manifestHash,
                    'changeset'=>['kind'=>$kind,'evidence_sha256'=>$sha256,
                        'source_reference_sha256'=>$sourceSha256,'declared_reviewer'=>$reviewer],
                ]);
            }
            return [
                'ok'=>true,'gift_id'=>$id,'kind'=>$kind,'read_only'=>!$apply,
                'evidence_sha256'=>$sha256,'size'=>$source['size'],
                'expected_expiry_utc'=>$expiry['expires_at'],'expired'=>$expiry['expired'],
                'expiry_missing'=>$expiry['previous_expiry']===null,
                'audit_present'=>count($events)===1 || $apply,
                'status'=>$apply ? 'QUARANTINED' : 'EVIDENCE_PREVIEW',
                'delivery_authorized'=>false,
            ];
        } finally {
            $s = $db->prepare('SELECT RELEASE_LOCK(?)');
            if ($s) $s->execute([$lock]);
        }
    }
}
