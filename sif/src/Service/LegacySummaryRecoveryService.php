<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;

/** Resumes only an immutable summary request; never invokes invoice/payment services. */
final class LegacySummaryRecoveryService
{
    public function __construct(
        private LegacySyncPostCommitVerifier $verifier,
        private LegacySummaryProjectionJournal $journal = new LegacySummaryProjectionJournal()
    ) {
    }

    public function project(\PDO $sifDb, \PDO $webDb, array $relations, string $invoice, string $number, string $state, ?string $payment = null): array
    {
        if ($sifDb === $webDb || $sifDb->inTransaction() || $webDb->inTransaction()) {
            throw SifException::conflict('UC-047 recovery requires separate postcommit SIF/WEB sessions');
        }
        foreach ([$invoice, $number, $state] as $identity) {
            if (trim($identity) !== $identity || $identity === '' || strlen($identity) > 120
                || preg_match('/[\x00-\x1F\x7F]/', $identity)) {
                throw SifException::validation('Invalid UC-047 summary identity');
            }
        }
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $invoice)) {
            throw SifException::validation('Invalid UC-047 invoice UUID');
        }
        if ($payment !== null && !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $payment)) {
            throw SifException::validation('Invalid UC-047 payment UUID');
        }
        $normalized = [];
        foreach ($this->verifier->targets($relations) as $target) {
            $normalized[] = ['source_type' => $target['type'], 'source_id' => $target['id'],
                'factura_relacionada' => $target['legacy_invoice']];
        }
        if ($normalized === []) throw SifException::conflict('UC-047 recovery has no summary sources');
        $payload = ['version' => 1, 'uuid_factura' => $invoice, 'uuid_payment' => $payment, 'num_visible' => $number,
            'estat_cobrament' => $state, 'relations' => $normalized];
        $key = $this->journal->key($payload);
        return $this->locked($sifDb, $key, function () use ($sifDb, $webDb, $payload, $key): array {
            // Commit the immutable request before attempting any WEB summary mutation.
            $this->journal->beginAttempt($sifDb, $payload);
            try {
                $this->assertSource($sifDb, $payload);
                $outcomes = $this->verifier->sync($webDb, $payload['relations'],
                    $payload['uuid_factura'], $payload['num_visible'], $payload['estat_cobrament']);
            } catch (\Throwable $error) {
                $status = $error instanceof SifException && in_array($error->getCode(), [409, 422], true)
                    ? 'REVIEW_REQUIRED' : 'RETRY';
                $outcomes = array_map(static fn (array $r): array => [
                    'source_type' => $r['source_type'], 'source_id' => $r['source_id'], 'result' => $status,
                ], $payload['relations']);
                // No raw database messages or credentials are persisted here.
                $this->journal->finish($sifDb, $key, $status, $outcomes,
                    $status === 'RETRY' ? 'DEPENDENCY_UNAVAILABLE' : 'SUMMARY_CONFLICT');
                throw $error;
            }
            // Failure here leaves a recoverable request even if WEB committed.
            // A retry re-reads WEB instead of trusting a stale VERIFIED checkpoint.
            $this->journal->finish($sifDb, $key, 'VERIFIED', $outcomes, null);
            return ['projection_key' => $key, 'status' => 'VERIFIED', 'relations' => $outcomes];
        });
    }

    public function recover(\PDO $sifDb, \PDO $webDb, string $key): array
    {
        $p = $this->journal->load($sifDb, $key)['payload'];
        $this->assertPayload($p);
        return $this->project($sifDb, $webDb, $p['relations'], $p['uuid_factura'], $p['num_visible'], $p['estat_cobrament'], $p['uuid_payment']);
    }

    public function reopen(\PDO $sifDb, string $key, string $actor, string $reason): void
    {
        $this->locked($sifDb, $key, function () use ($sifDb, $key, $actor, $reason): void {
            $this->journal->reopen($sifDb, $key, $actor, $reason);
        });
    }

    private function assertSource(\PDO $db, array $payload): void
    {
        $invoice = $this->read($db,
            'SELECT NUM_VISIBLE, ESTAT_FACTURA, ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = ?',
            [$payload['uuid_factura']])->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice) || !in_array($invoice['ESTAT_FACTURA'] ?? '', ['ISSUED', 'RECTIFIED'], true)
            || ($invoice['NUM_VISIBLE'] ?? null) !== $payload['num_visible']
            || ($invoice['ESTAT_COBRAMENT'] ?? null) !== $payload['estat_cobrament']) {
            throw SifException::conflict('UC-047 source invoice state changed or is not committed');
        }
        if ($payload['uuid_payment'] !== null) {
            $payment = $this->read($db,
                "SELECT pa.UUID_PAYMENT FROM payment_allocation pa
                 INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ? AND pa.UUID_PAYMENT = ? AND pt.ESTAT = 'CONFIRMED' LIMIT 1",
                [$payload['uuid_factura'], $payload['uuid_payment']])->fetchColumn();
            if ($payment !== $payload['uuid_payment']) {
                throw SifException::conflict('UC-047 payment is not confirmed for this invoice');
            }
        }
        $sources = $this->read($db,
            'SELECT SOURCE_TYPE, SOURCE_ID, FACTURA_RELACIONADA FROM fact_rels WHERE UUID_FACTURA = ?',
            [$payload['uuid_factura']])->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($payload['relations'] as $relation) {
            $found = false;
            foreach ($sources as $source) {
                if (($source['SOURCE_TYPE'] ?? null) === $relation['source_type']
                    && (string) ($source['SOURCE_ID'] ?? '') === (string) $relation['source_id']
                    && ($relation['factura_relacionada'] === null
                        || (string) ($source['FACTURA_RELACIONADA'] ?? '') === (string) $relation['factura_relacionada'])) {
                    $found = true;
                    break;
                }
            }
            if (!$found) throw SifException::conflict('UC-047 source relation is not owned by the SIF invoice');
        }
    }

    private function assertPayload(array $p): void
    {
        if (!array_key_exists('uuid_payment', $p) || ($p['uuid_payment'] !== null && !is_string($p['uuid_payment']))
            || ($p['version'] ?? null) !== 1 || !is_array($p['relations'] ?? null)
            || !is_string($p['uuid_factura'] ?? null) || !is_string($p['num_visible'] ?? null)
            || !is_string($p['estat_cobrament'] ?? null)) {
            throw SifException::conflict('Unsupported UC-047 recovery payload');
        }
    }

    private function locked(\PDO $db, string $key, callable $callback): mixed
    {
        if ($db->inTransaction()) throw SifException::conflict('UC-047 recovery cannot join a fiscal transaction');
        if (!preg_match('/^[a-f0-9]{64}$/D', $key)) throw SifException::validation('Invalid UC-047 projection key');
        // MySQL lock names are at most 64 bytes, including the prefix.
        $lock = 'uc047:' . substr($key, 0, 58);
        if ((int) $this->read($db, 'SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn() !== 1) {
            throw SifException::unavailable('UC-047 projection is already being processed');
        }
        try {
            return $callback();
        } finally {
            // Preserve the original operation result if a connection is lost on release.
            try { $this->read($db, 'SELECT RELEASE_LOCK(?)', [$lock]); } catch (\Throwable) {}
        }
    }

    private function read(\PDO $db, string $sql, array $params): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::unavailable('UC-047 SIF source unavailable');
        }
        return $stmt;
    }
}
