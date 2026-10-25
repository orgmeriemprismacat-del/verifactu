<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Exception\SifException;

/**
 * UC-020b: acknowledge a server-verified price reconfirmation, DURABLY in SIF.
 *
 * WAITING_RECONFIRMATION -> READY_FOR_WEB never changes any WEB enrollment,
 * never marks UC-116 REVIEW DONE and never enables fiscal/payment operations.
 * A separate, coordinated web projector and payment fence are required.
 * No consumer may interpret READY_FOR_WEB as WEB applied or payment enabled.
 */
final class SensitiveDiscountProjectionReconfirmation
{
    /**
     * @param \Closure(string,string,array,string):bool $verifyConsent actor, stable request ID, current proposal, opaque proof
     * @param \Closure(\PDO,array,array,array):bool $verifyFreshQuote db, locked case, operation, proposal
     */
    public function __construct(
        private SensitiveDiscountProjectionJournal $journal,
        private \Closure $verifyConsent,
        private \Closure $verifyFreshQuote
    ) {}

    /**
     * @return array{request_id:string,status:string,idempotency_reused:bool,
     *     web_applied:false,payment_enabled:false}
     */
    public function acknowledge(
        \PDO $db,
        string $actor,
        string $requestId,
        array $freshProposal,
        string $opaqueConfirmation,
        \DateTimeImmutable $now
    ): array {
        if ($db->inTransaction()) {
            throw SifException::conflict('UC020b reconfirmation owns its transaction.');
        }
        if (trim($actor) === '' || strlen($actor) > 100
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId) !== 1
            || strlen($opaqueConfirmation) < 16 || strlen($opaqueConfirmation) > 4096) {
            throw SifException::validation('UC020b reconfirmation identity or proof invalid.');
        }
        // Re-read and revalidate a live, backend-generated quote and the
        // existing immutable work binding. This is safe for exact replays.
        $prepared = $this->journal->prepare($db, $actor, $requestId, $freshProposal, true);
        if (($prepared['idempotency_reused'] ?? false) !== true) {
            // This can only happen if a consumer violates requireExisting;
            // never convert an implicit prepare into a confirmed operation.
            throw SifException::conflict('UC020b confirmation requires an existing projection request.');
        }
        if (($this->verifyConsent)($actor, $requestId, $freshProposal, $opaqueConfirmation) !== true) {
            throw SifException::forbidden('UC020b current authenticated confirmation could not be verified.');
        }
        $proofHash = hash('sha256', $opaqueConfirmation);
        $validation = (string)$freshProposal['uuid_validation'];
        $operationId = (string)$freshProposal['uuid_operation'];

        if ($db->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b cannot begin reconfirmation transaction.');
        }
        try {
            $op = $this->one($db,
                'SELECT UUID_OPERATION, STATUS, UUID_INTENT, UUID_PAYMENT, UUID_FACTURA
                 FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE', [$operationId]);
            $case = $this->one($db,
                'SELECT UUID_VALIDATION, UUID_OPERATION, STATUS
                 FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE', [$validation]);
            $reviews = $this->all($db,
                "SELECT STATUS, PAYLOAD_HASH FROM discount_evidence_work
                  WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE",
                [$validation]);
            $work = $this->one($db,
                'SELECT REQUEST_ID, WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE, ACTOR_ID,
                    PAYLOAD_JSON, PAYLOAD_HASH, STATUS
                 FROM discount_evidence_work WHERE REQUEST_ID=? FOR UPDATE', [$requestId]);
            if ($op === null || $op['UUID_OPERATION'] !== $operationId
                || $case === null || $case['UUID_OPERATION'] !== $operationId
                || $case['UUID_VALIDATION'] !== $validation
                || $case['STATUS'] !== $freshProposal['decision']
                || count($reviews) !== 1 || $reviews[0]['STATUS'] !== 'PENDING_PROJECTION'
                || !empty($op['UUID_INTENT']) || !empty($op['UUID_PAYMENT']) || !empty($op['UUID_FACTURA'])
                || $work === null || $work['WORK_KIND'] !== 'PRICE_PROJECTION'
                || $work['UUID_VALIDATION'] !== $validation || $work['ACTOR_ID'] !== $actor) {
                throw SifException::conflict('UC020b reconfirmation binding changed after preflight.');
            }
            $stored = SensitiveDiscountProjectionPayload::decodeVerified(
                $work['PAYLOAD_JSON'] ?? null, $work['PAYLOAD_HASH'] ?? null, (string)$work['STATUS']
            );
            if (($stored['proposal_sha256'] ?? null) !== $freshProposal['proposal_fingerprint']
                || ($stored['review_sha256'] ?? null) !== $reviews[0]['PAYLOAD_HASH']
                || ($stored['actor_sha256'] ?? null) !== hash('sha256', $actor)) {
                throw SifException::conflict('UC020b projection payload no longer matches review and quote.');
            }
            if (($this->verifyFreshQuote)($db,$case,$op,$freshProposal) !== true) {
                throw SifException::unavailable('UC020b latest trusted commercial quote changed.');
            }
            if ($work['STATUS'] === 'READY_FOR_WEB') {
                if (($stored['confirmation_sha256'] ?? null) !== $proofHash) {
                    throw SifException::conflict('UC020b confirmation replay differs from durable proof.');
                }
                SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b confirmation replay commit outcome is uncertain.');
                return self::result($requestId, true);
            }
            if ($work['STATUS'] !== 'WAITING_RECONFIRMATION'
                || array_key_exists('confirmation_sha256', $stored)) {
                throw SifException::conflict('UC020b already processed or inconsistent projection.');
            }
            $stored = SensitiveDiscountProjectionPayload::confirmed($stored, $proofHash, $now);
            $encoding = SensitiveDiscountProjectionPayload::encode(
                $stored, SensitiveDiscountProjectionPayload::READY
            );
            $json=$encoding['json'];
            $nextHash=$encoding['hash'];
            $update=$db->prepare('UPDATE discount_evidence_work
                SET PAYLOAD_JSON=?, PAYLOAD_HASH=?, STATUS=\'READY_FOR_WEB\'
                WHERE REQUEST_ID=? AND WORK_KIND=\'PRICE_PROJECTION\'
                  AND STATUS=\'WAITING_RECONFIRMATION\' AND PAYLOAD_HASH=?');
            if ($update === false) throw SifException::unavailable('UC020b confirmation update unavailable.');
            if ($update->execute([$json,$nextHash,$requestId,$work['PAYLOAD_HASH']]) !== true) {
                throw SifException::unavailable('UC020b confirmation update did not execute.');
            }
            if ($update->rowCount() !== 1) {
                throw SifException::conflict('UC020b projection confirmation concurrently changed.');
            }
            SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b confirmation commit outcome is uncertain.');
            return self::result($requestId,false);
        } catch (\Throwable $e) {
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db);
            throw $e;
        }
    }

    private function one(\PDO $db, string $sql, array $args): ?array
    {
        $s=$db->prepare($sql);
        if ($s===false) throw SifException::unavailable('UC020b confirmation reader unavailable.');
        if ($s->execute($args) !== true) {
            throw SifException::unavailable('UC020b confirmation reader execution failed.');
        }
        $row=$s->fetch(\PDO::FETCH_ASSOC);
        return is_array($row)?$row:null;
    }
    private function all(\PDO $db, string $sql, array $args): array
    {
        $s=$db->prepare($sql);
        if ($s===false) throw SifException::unavailable('UC020b confirmation reader unavailable.');
        if ($s->execute($args) !== true) {
            throw SifException::unavailable('UC020b confirmation reader execution failed.');
        }
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('UC020b confirmation reader fetch failed.');
        }
        return $rows;
    }
    private static function result(string $requestId,bool $reused):array
    {
        return ['request_id'=>$requestId,'status'=>'READY_FOR_WEB',
            'idempotency_reused'=>$reused,'web_applied'=>false,'payment_enabled'=>false];
    }
}
