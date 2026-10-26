<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\PaymentActionEventWriter;

final class PaymentActionGateway
{
    public function __construct(
        private \PDO $db,
        private TransactionRunner $transactions,
        private PaymentActionEventWriter $events
    ) {}

    public function begin(array $auditContext): PaymentActionAttempt
    {
        return PaymentActionAttempt::begin($this->db, $this->events, $auditContext);
    }

    public function run(array $auditContext, callable $operation): mixed
    {
        return $this->runStarted($this->begin($auditContext), $operation);
    }

    /** An existing issuer owns BEGIN/COMMIT and invokes the supplied hook before COMMIT. */
    public function runWithCommitHook(array $auditContext, callable $issuer): mixed
    {
        return $this->runStartedWithCommitHook($this->begin($auditContext), $issuer);
    }

    public function runStartedWithCommitHook(PaymentActionAttempt $attempt, callable $issuer): mixed
    {
        $attempt->claim($this->db);
        try {
            $result = $issuer(static function (\PDO $db, array $result) use ($attempt): void {
                $attempt->complete($db, $result);
            });
            $attempt->committed();
            return $result;
        } catch (\Throwable $exception) {
            $attempt->fail($exception);
            throw $exception;
        }
    }

    /** Finalize a previously requested phase; the business callback owns no commits. */
    public function runStarted(PaymentActionAttempt $attempt, callable $operation): mixed
    {
        $attempt->claim($this->db);
        try {
            $result = $this->transactions->run(function (\PDO $db) use ($attempt, $operation): mixed {
                $result = $operation($db);
                $attempt->complete($db, $result);
                return $result;
            });
            $attempt->committed();
            return $result;
        } catch (\Throwable $exception) {
            $attempt->fail($exception);
            throw $exception;
        }
    }
}
