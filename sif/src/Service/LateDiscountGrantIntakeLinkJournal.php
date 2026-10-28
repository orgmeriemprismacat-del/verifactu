<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 immutable 1:1 provenance: pending Secretariat request -> independently
 * approved commercial grant. Does not authorize fiscal or monetary effects.
 *
 * The caller must keep the canonical enrollment lock and this insert together
 * with approval + coverage in one SIF transaction. Never backfill an older
 * grant automatically after a lost ACK.
 */
final class LateDiscountGrantIntakeLinkJournal
{
    public function record(\PDO $db, array $intake, array $approval, bool $approvalReused): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 grant intake binding requires caller-owned transaction.');
        }
        $request = self::token($intake['request_id'] ?? null, 36);
        $approvalId = self::token($approval['approval_id'] ?? null, 100);
        $source = $intake['source_ref'] ?? null;
        $sourceHash = $intake['source_fingerprint'] ?? null;
        $approvalHash = $approval['snapshot_fingerprint'] ?? null;
        if (!is_string($source)
            || preg_match('/^UC090\.REQUEST\.[a-f0-9]{64}$/D', $source) !== 1
            || !self::sha($sourceHash) || !self::sha($approvalHash)
            || ($intake['status'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW'
            || ($intake['commercial_approval_granted'] ?? null) !== false
            || ($intake['fiscal_effect_authorized'] ?? null) !== false
            || ($intake['financial_effect_authorized'] ?? null) !== false
            || ($approval['status'] ?? null) !== 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($approval['source_ref'] ?? null) !== $source
            || ($approval['id_insc'] ?? null) !== ($intake['id_insc'] ?? null)
            || ($approval['uuid_payment'] ?? null) !== ($intake['uuid_payment'] ?? null)
            || ($approval['fiscal_effect_authorized'] ?? null) !== false
            || ($approval['financial_effect_authorized'] ?? null) !== false) {
            throw new \DomainException('UC090 grant cannot be bound to unverified/mismatched intake.');
        }

        $existing = $this->one($db,
            'SELECT APPROVAL_ID,REQUEST_ID,INTAKE_SOURCE_HASH,APPROVAL_SNAPSHOT_HASH,STATUS '
            . 'FROM uc090_grant_intake_link WHERE APPROVAL_ID=? LIMIT 2 FOR UPDATE', [$approvalId]);
        if ($existing !== null) {
            if (($existing['APPROVAL_ID'] ?? null) !== $approvalId
                || ($existing['REQUEST_ID'] ?? null) !== $request
                || !hash_equals((string)($existing['INTAKE_SOURCE_HASH'] ?? ''), $sourceHash)
                || !hash_equals((string)($existing['APPROVAL_SNAPSHOT_HASH'] ?? ''), $approvalHash)
                || ($existing['STATUS'] ?? null) !== 'BOUND_PENDING_FISCAL') {
                throw new \DomainException('UC090 immutable intake grant link changed on replay.');
            }
            return self::result($approvalId, $request, $sourceHash, true);
        }
        if ($approvalReused) {
            throw new \DomainException('UC090 legacy grant has no intake link; explicit review needed.');
        }
        $collision = $this->one($db,
            'SELECT APPROVAL_ID FROM uc090_grant_intake_link '
            . 'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE', [$request]);
        if ($collision !== null) {
            throw new \DomainException('UC090 intake is already bound to another grant.');
        }
        $stmt = $db->prepare('INSERT INTO uc090_grant_intake_link '
            . '(APPROVAL_ID,REQUEST_ID,INTAKE_SOURCE_HASH,APPROVAL_SNAPSHOT_HASH,STATUS) '
            . "VALUES (?,?,?,?,'BOUND_PENDING_FISCAL')");
        if (!$stmt instanceof \PDOStatement
            || !$stmt->execute([$approvalId,$request,$sourceHash,$approvalHash])
            || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('UC090 immutable intake grant link was not persisted.');
        }
        return self::result($approvalId, $request, $sourceHash, false);
    }

    /**
     * Read-only revalidation for downstream fiscal/settlement consumers.
     * Never backfill a grant that was not linked in the original commit.
     */
    public function inspect(\PDO $db, array $intake, array $approval): array
    {
        return $this->record($db, $intake, $approval, true);
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('UC090 intake grant link evidence is unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new \DomainException('UC090 grant intake link is ambiguous.');
        }
        return $rows[0] ?? null;
    }

    private static function result(string $approval, string $request, string $sourceHash, bool $reused): array
    {
        return [
            'approval_id' => $approval,
            'intake_request_id' => $request,
            'intake_source_hash' => $sourceHash,
            'status' => 'BOUND_PENDING_FISCAL',
            'reused' => $reused,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    private static function token(mixed $value, int $max): string
    {
        if (!is_string($value) || strlen($value) < 8 || strlen($value) > $max
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 invalid grant/intake identifier.');
        }
        return $value;
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value) === 1;
    }
}
