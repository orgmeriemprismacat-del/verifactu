<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use PDO;
use Prisma\Sif\Service\RefundRegistrationWorkflow;
use Prisma\Sif\Tests\Support\Assert;

final class RefundRegistrationProjectionConnectionTest
{
    public function testRequiresExactOwningConnectionAndActiveTransaction(): void
    {
        $owner = new RefundRegistrationProjectionConnectionPdo();
        $foreign = new RefundRegistrationProjectionConnectionPdo();
        $workflow = new RefundRegistrationWorkflow($owner, ['refund_registration' => ['transitional_only' => true]]);

        Assert::same(false, $workflow->usesTransitionalProjectionConnection($owner));
        $owner->beginTransaction();
        $foreign->beginTransaction();
        Assert::same(true, $workflow->usesTransitionalProjectionConnection($owner));
        Assert::same(false, $workflow->usesTransitionalProjectionConnection($foreign));
        Assert::same(true, $owner->inTransaction());
        Assert::same(true, $foreign->inTransaction());
        $owner->commit();
        Assert::same(false, $workflow->usesTransitionalProjectionConnection($owner));
        $owner->beginTransaction();
        Assert::same(true, $workflow->usesTransitionalProjectionConnection($owner));
        $owner->rollBack();
        Assert::same(false, $workflow->usesTransitionalProjectionConnection($owner));
        $foreign->rollBack();
    }

    public function testPublicPreparationRejectsSilentConnectionBeforeDependenciesOrQueries(): void
    {
        $owner = new RefundRegistrationProjectionConnectionPdo();
        $workflow = new RefundRegistrationWorkflow($owner, ['refund_registration' => ['transitional_only' => true]]);
        $id = str_repeat('a', 64);
        $failure = Assert::throws(\LogicException::class, fn () => $workflow->prepareSettledTransitionalProjection($id, []));
        Assert::same('Projection preparation requires owning SIF transaction', $failure->getMessage());
        $owner->beginTransaction();
        foreach ([PDO::ERRMODE_SILENT, PDO::ERRMODE_WARNING] as $mode) {
            $owner->errorMode = $mode;
            $failure = Assert::throws(\LogicException::class, fn () => $workflow->prepareSettledTransitionalProjection($id, []));
            Assert::same('Projection preparation requires owning transitional SIF transaction in exception mode', $failure->getMessage());
            Assert::same(true, $owner->inTransaction());
        }
        $owner->rollBack();
    }

    public function testRequiresExplicitTransitionalModeAndExceptionMode(): void
    {
        $owner = new RefundRegistrationProjectionConnectionPdo();
        $owner->beginTransaction();
        foreach ([[], ['refund_registration' => []],
            ['refund_registration' => ['transitional_only' => false]],
            ['refund_registration' => ['transitional_only' => 1]],
            ['refund_registration' => ['transitional_only' => 'true']]] as $config) {
            $workflow = new RefundRegistrationWorkflow($owner, $config);
            Assert::same(false, $workflow->usesTransitionalProjectionConnection($owner));
        }

        $workflow = new RefundRegistrationWorkflow($owner, ['refund_registration' => ['transitional_only' => true]]);
        foreach ([PDO::ERRMODE_SILENT, PDO::ERRMODE_WARNING] as $mode) {
            $owner->errorMode = $mode;
            Assert::same(false, $workflow->usesTransitionalProjectionConnection($owner));
        }
        $owner->errorMode = PDO::ERRMODE_EXCEPTION;
        Assert::same(true, $workflow->usesTransitionalProjectionConnection($owner));
        Assert::same(true, $owner->inTransaction());
        $owner->rollBack();
    }
}

/** Connection-only PDO double: any attempt to execute SQL fails. */
final class RefundRegistrationProjectionConnectionPdo extends PDO
{
    private bool $active = false;
    public int $errorMode = PDO::ERRMODE_EXCEPTION;

    public function __construct() {}
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function commit(): bool { $this->active = false; return true; }
    public function rollBack(): bool { $this->active = false; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function getAttribute(int $attribute): mixed
    {
        if ($attribute !== PDO::ATTR_ERRMODE) throw new \LogicException('Unexpected PDO attribute');
        return $this->errorMode;
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        throw new \LogicException('Connection attestation must not execute SQL');
    }
    public function exec(string $statement): int|false
    {
        throw new \LogicException('Connection attestation must not execute SQL');
    }
}
