<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Read the original attachment through its canonical validator; never refresh it. */
final class LateDiscountRecordedCoverageSource
{
    public function inspect(\PDO $db, array $grant): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 historical coverage requires a caller-owned transaction.');
        }
        // With approvalReused=true, record() ONLY reuses an existing attachment.
        // A missing attachment raises before collecting or inserting anything.
        $checked = (new LateDiscountPostpaymentCoverageJournal())->record($db, $grant, true);
        if (($checked['reused'] ?? null) !== true
            || ($checked['approval_id'] ?? null) !== ($grant['approval_id'] ?? null)
            || ($checked['status'] ?? null) !== 'SIF_COVERAGE_RECORDED_REVIEW'
            || !is_string($checked['coverage_fingerprint'] ?? null)) {
            throw new \DomainException('UC090 canonical historical coverage was not verified.');
        }
        $q = $db->prepare('SELECT SNAPSHOT_JSON,SNAPSHOT_HASH FROM uc090_postpayment_coverage '
            . 'WHERE APPROVAL_ID=? LIMIT 2 FOR UPDATE');
        if (!$q instanceof \PDOStatement || !$q->execute([$grant['approval_id']])) {
            throw new \RuntimeException('UC090 historical coverage source unavailable.');
        }
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        $json = $rows[0]['SNAPSHOT_JSON'] ?? null;
        if (!is_array($rows) || count($rows) !== 1 || !is_string($json)
            || strlen($json) > 1048576
            || ($rows[0]['SNAPSHOT_HASH'] ?? null) !== hash('sha256', $json)
            || !hash_equals($checked['coverage_fingerprint'], hash('sha256', $json))) {
            throw new \DomainException('UC090 checked historical attachment changed.');
        }
        $snapshot = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($snapshot) || !is_array($snapshot['evidence'] ?? null)) {
            throw new \DomainException('UC090 historical attachment is incomplete.');
        }
        return ['evidence'=>$snapshot['evidence'], 'coverage_fingerprint'=>$checked['coverage_fingerprint']];
    }
}
