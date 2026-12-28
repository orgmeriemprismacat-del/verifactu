<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Repository\LegacySummaryRevisionRepository;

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
        $invoice = strtolower($invoice);
        $payment = $payment === null ? null : strtolower($payment);
        $payload = ['version' => 1, 'uuid_factura' => $invoice, 'uuid_payment' => $payment, 'num_visible' => $number,
            'estat_cobrament' => $state, 'relations' => $normalized];
        // Serialize observations and WEB applications for the whole invoice,
        // including retries with a different payment, payload, or relation subset.
        return Cur010SummaryWriteScope::run($sifDb, $webDb, $normalized,
            fn (\Closure $checkpoint): array => $this->locked($sifDb, hash('sha256', 'INVOICE:' . $invoice), function () use ($sifDb, $webDb, $payload, $checkpoint): array {
            for ($pass = 0; $pass < 3; $pass++) {
                $current = $payload;
                try {
                    $current['estat_cobrament'] = $this->assertSource($sifDb, $current);
                } catch (\Throwable $error) {
                    $key = $this->journal->beginAttempt($sifDb, $current);
                    $this->failure($sifDb, $key, $current, $error);
                    throw $error;
                }
                $revision = (new LegacySummaryRevisionRepository())->capture($sifDb,
                    $current['uuid_factura'], $current['num_visible'], $current['estat_cobrament']);
                $current['version'] = 2;
                $current += $revision;
                $key = $this->journal->beginAttempt($sifDb, $current);
                try {
                    $outcomes = $this->verifier->sync($webDb, $current['relations'],
                        $current['uuid_factura'], $current['num_visible'], $current['estat_cobrament'],
                        $revision + ['projection_key' => $key], $checkpoint);
                } catch (\Throwable $error) {
                    $this->failure($sifDb, $key, $current, $error);
                    throw $error;
                }
                // WEB has committed, but source ownership and payment allocation
                // can change on SIF while that independent transaction is running.
                // A current payment-state check alone would falsely acknowledge an
                // invoice whose relation or initiating payment was invalidated.
                try {
                    $stateAfterWebCommit = $this->assertSource($sifDb, $current);
                    $checkpoint();
                } catch (\Throwable $error) {
                    // WEB cannot be rolled back across servers. Persist a safe
                    // retry/review outcome, never a false VERIFIED checkpoint.
                    $this->failure($sifDb, $key, $current, $error);
                    throw $error;
                }
                $this->journal->finish($sifDb, $key, 'VERIFIED', $outcomes, null);
                // If a payment/refund changed the valid SIF state, observe it
                // in a newer revision (bounded; no distributed transaction).
                if ($stateAfterWebCommit === $current['estat_cobrament']) {
                    return ['projection_key' => $key, 'status' => 'VERIFIED', 'relations' => $outcomes,
                        'revision' => $revision['revision'], 'estat_cobrament' => $current['estat_cobrament']];
                }
            }
            throw SifException::unavailable('UC-047 SIF state keeps changing; retry latest observation');
        }));
    }

    public function recover(\PDO $sifDb, \PDO $webDb, string $key): array
    {
        $row = $this->journal->load($sifDb, $key);
        if ($row['STATUS'] === 'REVIEW_REQUIRED') {
            throw SifException::conflict('UC-047 conflict requires a reviewed reopen');
        }
        $p = $row['payload'];
        $this->assertPayload($p);
        $result = $this->project($sifDb, $webDb, $p['relations'], $p['uuid_factura'], $p['num_visible'], $p['estat_cobrament'], $p['uuid_payment']);
        if ($result['projection_key'] !== $key) $this->journal->supersede($sifDb, $key, $result['projection_key']);
        return $result;
    }

    public function reopen(\PDO $sifDb, string $key, string $actor, string $reason): void
    {
        $row = $this->journal->load($sifDb, $key);
        $this->locked($sifDb, hash('sha256', 'INVOICE:' . strtolower($row['payload']['uuid_factura'])), function () use ($sifDb, $key, $actor, $reason): void {
            $this->journal->reopen($sifDb, $key, $actor, $reason);
        });
    }

    public function refresh(\PDO $sifDb, \PDO $webDb, string $invoice, ?string $payment = null): array
    {
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $invoice)) {
            throw SifException::validation('Invalid UC-047 refresh invoice');
        }
        $fiscal = $this->read($sifDb, 'SELECT NUM_VISIBLE, ESTAT_FACTURA, ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = ?',
            [$invoice])->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($fiscal)) throw SifException::notFound('UC-047 refresh invoice not found');
        $sources = $this->read($sifDb, 'SELECT SOURCE_TYPE, SOURCE_ID, FACTURA_RELACIONADA FROM fact_rels WHERE UUID_FACTURA = ?',
            [$invoice])->fetchAll(\PDO::FETCH_ASSOC);
        $relations = array_map(static fn (array $r): array => ['source_type' => $r['SOURCE_TYPE'],
            'source_id' => $r['SOURCE_ID'], 'factura_relacionada' => $r['FACTURA_RELACIONADA']], $sources);
        return $this->project($sifDb, $webDb, $relations, $invoice, (string) $fiscal['NUM_VISIBLE'], (string) $fiscal['ESTAT_COBRAMENT'], $payment);
    }

    private function invoiceState(\PDO $db, array $payload): string
    {
        $invoice = $this->read($db,
            'SELECT NUM_VISIBLE, ESTAT_FACTURA, ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = ?',
            [$payload['uuid_factura']])->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice) || !in_array($invoice['ESTAT_FACTURA'] ?? '', ['ISSUED', 'RECTIFIED'], true)
            || ($invoice['NUM_VISIBLE'] ?? null) !== $payload['num_visible']
            || !in_array($invoice['ESTAT_COBRAMENT'] ?? '',
                ['PENDING', 'PARTIAL', 'PAID', 'OVERPAID', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)) {
            throw SifException::conflict('UC-047 source invoice identity/state is invalid');
        }
        return $invoice['ESTAT_COBRAMENT'];
    }

    private function assertSource(\PDO $db, array $payload): string
    {
        $state = $this->invoiceState($db, $payload);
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
        return $state;
    }

    private function assertPayload(array $p): void
    {
        if (!array_key_exists('uuid_payment', $p) || ($p['uuid_payment'] !== null && !is_string($p['uuid_payment']))
            || !in_array($p['version'] ?? null, [1, 2], true) || !is_array($p['relations'] ?? null)
            || !is_string($p['uuid_factura'] ?? null) || !is_string($p['num_visible'] ?? null)
            || !is_string($p['estat_cobrament'] ?? null)) {
            throw SifException::conflict('Unsupported UC-047 recovery payload');
        }
    }

    private function failure(\PDO $db, string $key, array $payload, \Throwable $error): void
    {
        $status = $error instanceof SifException && in_array($error->getCode(), [409, 422], true)
            ? 'REVIEW_REQUIRED' : 'RETRY';
        $outcomes = array_map(static fn (array $r): array => ['source_type' => $r['source_type'],
            'source_id' => $r['source_id'], 'result' => $status], $payload['relations']);
        $this->journal->finish($db, $key, $status, $outcomes,
            $status === 'RETRY' ? 'DEPENDENCY_UNAVAILABLE' : 'SUMMARY_CONFLICT');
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
