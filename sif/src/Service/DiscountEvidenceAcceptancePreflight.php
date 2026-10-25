<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Read-only SIF checkpoint before a previously denied WEB offer can be accepted. */
final class DiscountEvidenceAcceptancePreflight
{
    public function check(\PDO $db, int $idInsc, int $idpag, string $validation, string $reviewRequest, string $partyKey): array
    {
        if ($db->inTransaction()) throw new \LogicException('UC116 preflight must own its read transaction.');
        if ($idInsc < 1 || $idpag < 1
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $validation) !== 1
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $reviewRequest) !== 1
            || preg_match('/^legacy-dni-sha256:[a-f0-9]{64}$/D', $partyKey) !== 1) {
            throw SifException::validation('UC116 acceptance scope invalid.');
        }
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT v.STATUS AS VALIDATION_STATUS, v.SUBJECT_PARTY_KEY, v.DISCOUNT_TYPE, v.RULE_SNAPSHOT_JSON, v.VALIDATED_AT, v.VALIDATED_BY, '
                . 'o.SOURCE_TYPE, o.SOURCE_ID, o.CLASSIFICATION, o.UUID_INTENT, o.UUID_FACTURA, '
                . 'w.STATUS AS WORK_STATUS, w.REQUEST_ID AS WORK_REQUEST, '
                . 'd.UUID_EVIDENCE, d.STORAGE_STATUS, d.CONTENT_HASH, d.DELETED_AT, d.DELETION_PROOF_HASH, '
                . 'p.PARTY_KEY FROM discount_validation v '
                . 'JOIN commercial_operation o ON o.UUID_OPERATION = v.UUID_OPERATION '
                . 'JOIN discount_evidence_work w ON w.UUID_VALIDATION = v.UUID_VALIDATION '
                . " AND w.WORK_KIND = 'REVIEW' "
                . 'JOIN discount_evidence d ON d.UUID_EVIDENCE = w.UUID_EVIDENCE AND d.UUID_VALIDATION = v.UUID_VALIDATION '
                . 'JOIN commercial_operation_party p ON p.UUID_OPERATION = o.UUID_OPERATION '
                . " AND p.PARTY_ROLE = 'PARTICIPANT' "
                . 'WHERE v.UUID_VALIDATION = ? LIMIT 3 FOR UPDATE');
            $stmt->execute([$validation]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1) throw SifException::conflict('UC116 review not unique.');
            $row = $rows[0];
            // Custody READY must still have live bytes and no deletion marker;
            // DELETED is valid only after a durable physical-deletion proof.
            // This is independent of the commercial decision itself.
            $status = (string) ($row['STORAGE_STATUS'] ?? '');
            $contentHash = (string) ($row['CONTENT_HASH'] ?? '');
            $deletedAt = $row['DELETED_AT'] ?? null;
            $proof = $row['DELETION_PROOF_HASH'] ?? null;
            if (!preg_match('/^[a-f0-9]{64}$/D', $contentHash)
                || ($status === 'READY'
                    && ($deletedAt !== null || $proof !== null))
                || ($status === 'DELETED'
                    && ((!is_string($deletedAt) || trim($deletedAt) === '')
                        || !is_string($proof)
                        || preg_match('/^[a-f0-9]{64}$/D', $proof) !== 1))) {
                throw SifException::conflict('UC116 documentary custody proof is inconsistent.');
            }
            if ($status === 'DELETED') {
                // A string that looks like a SHA-256 is not an erasure proof:
                // bind the marker to the exact durable ERASURE/DONE journal.
                $uuidEvidence = (string) ($row['UUID_EVIDENCE'] ?? '');
                $erasure = $db->prepare(
                    "SELECT REQUEST_ID,STATUS,PAYLOAD_HASH,COMPLETED_AT "
                    . "FROM discount_evidence_work "
                    . "WHERE WORK_KIND='ERASURE' AND UUID_VALIDATION=? "
                    . "AND UUID_EVIDENCE=? LIMIT 2 FOR UPDATE"
                );
                $erasure->execute([$validation, $uuidEvidence]);
                $erased = $erasure->fetchAll(\PDO::FETCH_ASSOC);
                if (count($erased) !== 1
                    || ($erased[0]['STATUS'] ?? null) !== 'DONE'
                    || ($erased[0]['REQUEST_ID'] ?? null) !== 'uc116-erase:' . $uuidEvidence
                    || !preg_match('/^[a-f0-9]{64}$/D', (string) ($erased[0]['PAYLOAD_HASH'] ?? ''))
                    || ($erased[0]['COMPLETED_AT'] ?? null) !== $deletedAt) {
                    throw SifException::conflict('UC116 deleted evidence lacks a completed matching erasure journal.');
                }
                $expected = hash('sha256', json_encode([
                    'request' => $erased[0]['REQUEST_ID'],
                    'binding_hash' => $erased[0]['PAYLOAD_HASH'],
                    'absent_at' => $deletedAt,
                ], JSON_THROW_ON_ERROR));
                if (!hash_equals($expected, $proof)) {
                    throw SifException::conflict('UC116 physical erasure proof does not match its durable journal.');
                }
            }
            // A decision cannot be accepted while an unreviewed newer proof
            // or another active version competes with the selected evidence.
            // The historical deleted version is valid only with no live copy
            // remaining in this validation case.
            $versions = $db->prepare(
                'SELECT COUNT(*) FROM discount_evidence '
                . 'WHERE UUID_VALIDATION=? AND DELETED_AT IS NULL'
            );
            $versions->execute([$validation]);
            $active = $versions->fetchColumn();
            if (!is_int($active) && (!is_string($active) || !ctype_digit($active))) {
                throw SifException::conflict('UC116 active evidence count is unavailable.');
            }
            if ((int) $active !== ($status === 'READY' ? 1 : 0)) {
                throw SifException::conflict('UC116 evidence versions require reconciliation.');
            }
            if ($row['VALIDATION_STATUS'] !== 'REJECTED'
                || !in_array((string)($row['STORAGE_STATUS']??''),['READY','DELETED'],true)
                || empty($row['VALIDATED_AT']) || empty($row['VALIDATED_BY'])
                || $row['WORK_STATUS'] !== 'AWAITING_RECONFIRMATION'
                || $row['WORK_REQUEST'] !== $reviewRequest
                || $row['SOURCE_TYPE'] !== 'UC116_DOC'
                || (string) $row['SOURCE_ID'] !== (string) $idInsc
                || $row['CLASSIFICATION'] !== 'NON_BILLABLE'
                || (string) ($row['UUID_INTENT'] ?? '') !== ''
                || (string) ($row['UUID_FACTURA'] ?? '') !== ''
                || !in_array((string) $row['DISCOUNT_TYPE'], ['5','6','7','8'], true)
                || !hash_equals($partyKey, (string) $row['SUBJECT_PARTY_KEY'])
                || !hash_equals($partyKey, (string) $row['PARTY_KEY'])) {
                throw SifException::conflict('UC116 rejected documentary decision no longer matches.');
            }
            $source = json_decode((string)($row['RULE_SNAPSHOT_JSON']??''),true);
            if(!is_array($source)||($source['idpag']??null)!==$idpag||($source['document_only']??null)!==true)
                throw SifException::conflict('UC116 document-only original IDPAG drifted.');
            foreach ([
                ["SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG = ? LIMIT 1", [$idpag]],
                ["SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_ID = ? AND SOURCE_TYPE IN ('CURS','INSCRIPCIO','USOC_ALUMNE','USOC_ENTITAT') LIMIT 1", [(string)$idInsc]],
                ["SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? LIMIT 1", [(string)$idInsc]],
            ] as [$sql,$args]) {
                $q = $db->prepare($sql);$q->execute($args);
                if ($q->fetch(\PDO::FETCH_ASSOC) !== false) throw SifException::conflict('UC116 fiscal or payment effects require reconciliation.');
            }
            $db->commit();
            return ['eligible' => true, 'decision' => 'REJECTED', 'projection_status' => 'AWAITING_RECONFIRMATION'];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
