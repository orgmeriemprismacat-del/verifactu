<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\RedsysPackWorkerAcceptanceGate as Gate;
use Prisma\Sif\Tests\Support\Assert;

final class RedsysPackWorkerAcceptanceGateTest
{
    private const DS_ORDER = '123456789012';

    public function testAcceptsCanonicalOrderAndRejectsUnsafeValues(): void
    {
        foreach (['123456789012', '1234abc', '1234'] as $valid) {
            Assert::same(true, Gate::validDsOrder($valid));
        }
        foreach (['', '123', 'abc1234', '1234;rm', '1234/5', '1234567890123', ' 1234'] as $invalid) {
            Assert::same(false, Gate::validDsOrder($invalid));
        }
    }

    public function testFullySuccessfulTargetedWorkerIsAccepted(): void
    {
        Assert::same(false, in_array(false, Gate::workerChecks($this->ok(), self::DS_ORDER, 0), true));
    }

    public function testRejectsUnrelatedOrUntargetedWorker(): void
    {
        foreach ([['targeted' => false], ['ds_order' => '123456789013'], ['targeted' => null]] as $mutations) {
            Assert::same(true, in_array(false, Gate::workerChecks(array_replace($this->ok(), $mutations), self::DS_ORDER, 0), true));
        }
    }

    public function testRejectsZeroOrMultipleClaimsAndUnprocessed(): void
    {
        foreach ([['claimed' => 0], ['claimed' => 2], ['processed' => 0], ['processed' => 2]] as $mutations) {
            Assert::same(true, in_array(false, Gate::workerChecks(array_replace($this->ok(), $mutations), self::DS_ORDER, 0), true));
        }
    }

    public function testRejectsRetriesAndIncidents(): void
    {
        foreach ([['retried' => 1], ['incidents' => 1], ['retried' => null]] as $mutations) {
            Assert::same(true, in_array(false, Gate::workerChecks(array_replace($this->ok(), $mutations), self::DS_ORDER, 0), true));
        }
    }

    public function testRejectsTruthyStringsAndMissingCounters(): void
    {
        foreach ([['processed' => '1'], ['claimed' => '1'], ['ok' => 1], ['claimed' => null]] as $mutations) {
            Assert::same(true, in_array(false, Gate::workerChecks(array_replace($this->ok(), $mutations), self::DS_ORDER, 0), true));
        }
    }

    public function testRejectsFailureStatusEvenWithSuccessCounters(): void
    {
        Assert::same(true, in_array(false, Gate::workerChecks($this->ok(), self::DS_ORDER, 1), true));
        Assert::same(true, in_array(false, Gate::workerChecks(array_replace($this->ok(), ['ok' => false]), self::DS_ORDER, 0), true));
    }

    public function testCommentOnlyCliIsRejectedBeforeAnyWorker(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'uc015-cli-');
        if ($path === false) {
            Assert::fail('Could not create temporary CLI source');
        }
        try {
            file_put_contents($path, "<?php\n// '--ds-order=' runOneForDsOrder(\necho 'not targeted';\n");
            Assert::same(false, Gate::hasTargetedCliImplementation($path));
        } finally {
            @unlink($path);
        }
    }

    public function testQuotedMethodNameDoesNotProveTargetedInvocation(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'uc015-cli-');
        if ($path === false) {
            Assert::fail('Could not create temporary CLI source');
        }
        try {
            file_put_contents($path, <<<'PHP'
<?php
$targeted = str_starts_with($argument, '--ds-order=');
$description = 'runOneForDsOrder(';
echo 'No targeted worker is called';
PHP
            );
            Assert::same(false, Gate::hasTargetedCliImplementation($path));
        } finally {
            @unlink($path);
        }
    }

    public function testActiveTargetedCliTokensAreAccepted(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'uc015-cli-');
        if ($path === false) {
            Assert::fail('Could not create temporary CLI source');
        }
        try {
            file_put_contents($path, <<<'PHP'
<?php
$targeted = str_starts_with($argument, '--ds-order=');
if ($targeted) {
    $worker->runOneForDsOrder($db, $dsOrder, $workerId, new DateTimeImmutable());
}
PHP
            );
            Assert::same(true, Gate::hasTargetedCliImplementation($path));
        } finally {
            @unlink($path);
        }
    }

    public function testMissingWorkerScriptIsFailClosed(): void
    {
        Assert::same(false, Gate::supportsTargetedWorker(__DIR__ . '/never-present-uc015-worker.php'));
    }

    private function ok(): array
    {
        return ['ok' => true, 'targeted' => true, 'ds_order' => self::DS_ORDER,
            'claimed' => 1, 'processed' => 1, 'retried' => 0, 'incidents' => 0];
    }
}
