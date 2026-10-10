<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

final class RectificationQueuePreflightContractTest
{
    private function workerSource(): string
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/src/Service/FiscalQueueProcessor.php'
        );
        if (!is_string($source)) {
            Assert::fail('UC-005 AEAT worker source is missing');
        }
        return $source;
    }

    public function testGuardRunsBeforeSubmissionAttemptAndTransport(): void
    {
        $worker = $this->workerSource();
        $guardPos = strpos($worker, '$this->rectificationSourceGuard->assertSendable(');
        $attemptPos = strpos($worker, '$this->attempts->begin(');
        $transportPos = strpos($worker, '$this->transport->send(');

        if ($guardPos === false || $attemptPos === false || $transportPos === false
            || !($guardPos < $attemptPos && $attemptPos < $transportPos)
        ) {
            Assert::fail('UC-005 AEAT original guard must precede attempt evidence and HTTP send');
        }
    }

    public function testTechnicalPreflightFailureIsNotMislabelledAsAeatRejection(): void
    {
        $worker = $this->workerSource();
        Assert::stringContainsString(
            'catch (SifException $exception)',
            $worker
        );
        Assert::stringContainsString(
            "'UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE'",
            $worker
        );
        Assert::stringContainsString(
            "'UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED'",
            $worker
        );
    }

    public function testBlockedSourceUsesReviewHoldWithNoAttempt(): void
    {
        $worker = $this->workerSource();
        Assert::stringContainsString(
            "'UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED'",
            $worker
        );
        Assert::stringContainsString(
            "'queue_status' => 'REVIEW'",
            $worker
        );
    }
}
