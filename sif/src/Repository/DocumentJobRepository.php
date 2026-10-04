<?php

namespace Prisma\Sif\Repository;

final class DocumentJobRepository
{
    public function claimNext(\PDO $db): ?array
    {
        $stmt = $db->query(
            "SELECT *
             FROM document_job
             WHERE STATUS IN ('PENDING', 'RETRY')
               AND ATTEMPTS < MAX_ATTEMPTS
               AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= NOW())
             ORDER BY ID
             LIMIT 1
             FOR UPDATE"
        );
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $claim = $this->uuidV4();
        $update = $db->prepare(
            "UPDATE document_job
             SET STATUS = 'PROCESSING',
                 ATTEMPTS = ATTEMPTS + 1,
                 LOCKED_AT = NOW(6),
                 CLAIM_TOKEN = ?,
                 LAST_ERROR = NULL
             WHERE ID = ? AND STATUS IN ('PENDING', 'RETRY')"
        );
        $update->execute([$claim, $row['ID']]);
        if ($update->rowCount() !== 1) {
            throw new \RuntimeException('Document job could not be claimed.');
        }

        $row['STATUS'] = 'PROCESSING';
        $row['ATTEMPTS'] = (int) $row['ATTEMPTS'] + 1;
        $row['CLAIM_TOKEN'] = $claim;

        return $row;
    }

    public function complete(
        \PDO $db,
        array $job,
        int $documentId,
        string $storageKey,
        string $outputHash
    ): void {
        $outputHash = strtolower(trim($outputHash));
        if ($documentId < 1 || $storageKey === '' || strlen($storageKey) > 255
            || preg_match('/^[0-9a-f]{64}$/D', $outputHash) !== 1) {
            throw new \InvalidArgumentException('Invalid document job completion metadata.');
        }

        $stmt = $db->prepare(
            "UPDATE document_job
             SET STATUS = 'DONE',
                 FACTURA_DOCUMENT_ID = ?,
                 STORAGE_KEY = ?,
                 OUTPUT_HASH = ?,
                 LAST_ERROR = NULL,
                 LOCKED_AT = NULL,
                 CLAIM_TOKEN = NULL,
                 NEXT_ATTEMPT_AT = NULL,
                 FINISHED_AT = NOW(6)
             WHERE ID = ? AND STATUS = 'PROCESSING' AND CLAIM_TOKEN = ?"
        );
        $stmt->execute([
            $documentId,
            $storageKey,
            $outputHash,
            $job['ID'],
            $this->claimToken($job),
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Document job ownership was lost before completion.');
        }
    }

    public function fail(\PDO $db, array $job, string $error, string $nextAttemptAt): string
    {
        $status = (int) $job['ATTEMPTS'] >= (int) $job['MAX_ATTEMPTS']
            ? 'DEAD_LETTER'
            : 'RETRY';

        $stmt = $db->prepare(
            "UPDATE document_job
             SET STATUS = ?,
                 LAST_ERROR = ?,
                 LOCKED_AT = NULL,
                 CLAIM_TOKEN = NULL,
                 NEXT_ATTEMPT_AT = ?,
                 FINISHED_AT = CASE WHEN ? = 'DEAD_LETTER' THEN NOW(6) ELSE NULL END
             WHERE ID = ? AND STATUS = 'PROCESSING' AND CLAIM_TOKEN = ?"
        );
        $stmt->execute([
            $status,
            mb_substr($error, 0, 2000, 'UTF-8'),
            $status === 'RETRY' ? $nextAttemptAt : null,
            $status,
            $job['ID'],
            $this->claimToken($job),
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Document job ownership was lost before failure handling.');
        }

        return $status;
    }

    public function recoverStale(\PDO $db, string $lockedBefore): int
    {
        $stmt = $db->prepare(
            "UPDATE document_job
             SET STATUS = CASE WHEN ATTEMPTS >= MAX_ATTEMPTS THEN 'DEAD_LETTER' ELSE 'RETRY' END,
                 LAST_ERROR = 'Recovered stale document worker lock',
                 LOCKED_AT = NULL,
                 CLAIM_TOKEN = NULL,
                 NEXT_ATTEMPT_AT = CASE WHEN ATTEMPTS >= MAX_ATTEMPTS THEN NULL ELSE NOW(6) END,
                 FINISHED_AT = CASE WHEN ATTEMPTS >= MAX_ATTEMPTS THEN NOW(6) ELSE FINISHED_AT END
             WHERE STATUS = 'PROCESSING'
               AND LOCKED_AT IS NOT NULL
               AND LOCKED_AT < ?"
        );
        $stmt->execute([$lockedBefore]);

        return $stmt->rowCount();
    }

    public function metrics(\PDO $db): array
    {
        $rows = $db->query(
            "SELECT STATUS, DOCUMENT_TYPE, COUNT(*) AS TOTAL
             FROM document_job
             GROUP BY STATUS, DOCUMENT_TYPE"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['STATUS']][(string) $row['DOCUMENT_TYPE']] = (int) $row['TOTAL'];
        }

        return $result;
    }

    private function claimToken(array $job): string
    {
        $token = trim((string) ($job['CLAIM_TOKEN'] ?? ''));
        if ($token === '') {
            throw new \RuntimeException('Missing document job claim token.');
        }

        return $token;
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
