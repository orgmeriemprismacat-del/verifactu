<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentActionEventRepositoryTest
{
    public function testRequestedEventCannotBeTerminal(): void
    {
        $repository = new PaymentActionEventRepository(new UuidGenerator());
        $pdo = new class extends \PDO {
            public function __construct()
            {
            }
        };

        Assert::throws(SifException::class, static function () use ($repository, $pdo): void {
            $repository->append($pdo, self::event(['result' => 'REQUESTED', 'is_terminal' => true]));
        });
    }

    public function testTerminalResultIsRequiredForNonRequestedEvent(): void
    {
        $repository = new PaymentActionEventRepository(new UuidGenerator());
        $pdo = new class extends \PDO {
            public function __construct()
            {
            }
        };

        Assert::throws(SifException::class, static function () use ($repository, $pdo): void {
            $repository->append($pdo, self::event(['result' => 'SUCCEEDED', 'is_terminal' => false]));
        });
    }

    public function testUnknownResultIsRejectedBeforeDatabaseWrite(): void
    {
        $repository = new PaymentActionEventRepository(new UuidGenerator());
        $pdo = new class extends \PDO {
            public function __construct()
            {
            }
        };

        Assert::throws(SifException::class, static function () use ($repository, $pdo): void {
            $repository->append($pdo, self::event(['result' => 'DONE', 'is_terminal' => true]));
        });
    }

    public function testUnknownActionIsRejectedBeforeDatabaseWrite(): void
    {
        $repository = new PaymentActionEventRepository(new UuidGenerator());
        $pdo = new class extends \PDO {
            public function __construct()
            {
            }
        };

        Assert::throws(SifException::class, static function () use ($repository, $pdo): void {
            $repository->append($pdo, self::event(['action' => 'REGISTER_PAYMENT']));
        });
    }

    public function testPersistedFieldLengthsFailClosedBeforeDatabaseWrite(): void
    {
        $repository = new PaymentActionEventRepository(new UuidGenerator());
        $pdo = new class extends \PDO {
            public function __construct()
            {
            }
        };

        foreach ([
            'request_id' => 121,
            'correlation_id' => 121,
            'uuid_payment' => 37,
            'payment_idempotency_key' => 121,
            'causation_id' => 121,
            'actor_id' => 121,
            'actor_role' => 81,
            'reason_code' => 81,
            'error_code' => 81,
        ] as $field => $length) {
            Assert::throws(SifException::class, static function () use ($repository, $pdo, $field, $length): void {
                $repository->append($pdo, self::event([$field => str_repeat('X', $length)]));
            });
        }
    }

    public function testStorageBoundariesAcceptUnicodeCharactersAndTrimmedValues(): void
    {
        $repository = new PaymentActionEventRepository(new UuidGenerator());
        $pdo = new PaymentActionBoundaryPdo();
        $repository->append($pdo, self::event([
            'request_id' => '  ' . str_repeat('à', 120) . '  ',
            'correlation_id' => str_repeat('C', 120),
            'uuid_payment' => str_repeat('P', 36),
            'payment_idempotency_key' => str_repeat('K', 120),
            'causation_id' => str_repeat('T', 120),
            'actor_id' => str_repeat('A', 120),
            'actor_role' => str_repeat('R', 80),
            'reason_code' => str_repeat('N', 80),
            'error_code' => str_repeat('E', 80),
        ]));
        Assert::same(1, count($pdo->writes));
        $values = $pdo->writes[0];
        foreach ([1 => 36, 2 => 120, 3 => 120, 4 => 120, 5 => 120,
                  12 => 120, 13 => 80, 14 => 80, 18 => 80] as $index => $limit) {
            Assert::same($limit, mb_strlen($values[$index], 'UTF-8'));
        }
        Assert::same(str_repeat('à', 120), $values[3]);
    }

    public function testUnicodeOverflowIsRejectedBeforeDatabaseWrite(): void
    {
        $repository = new PaymentActionEventRepository(new UuidGenerator());
        $pdo = new PaymentActionBoundaryPdo();
        $error = Assert::throws(SifException::class, static function () use ($repository, $pdo): void {
            $repository->append($pdo, self::event(['request_id' => str_repeat('à', 121)]));
        });
        Assert::stringContainsString('request_id', $error->getMessage());
        Assert::same([], $pdo->writes);
    }

    public function testSilentDatabaseFailuresNeverReturnAnEventUuid(): void
    {
        foreach ([true, false] as $failPrepare) {
            $db = new class($failPrepare) extends \PDO {
                public function __construct(private bool $failPrepare) {}
                public function prepare(string $query, array $options = []): \PDOStatement|false
                {
                    if ($this->failPrepare) { return false; }
                    return new class extends \PDOStatement {
                        public function __construct() {}
                        public function execute(?array $params = null): bool { return false; }
                    };
                }
            };
            $repository = new PaymentActionEventRepository(new UuidGenerator());
            Assert::throws(\RuntimeException::class, static fn () => $repository->append($db, self::event([])));
        }
    }

    private static function event(array $overrides): array
    {
        return array_merge([
            'request_id' => 'req-1',
            'correlation_id' => 'corr-1',
            'action' => 'CREATE',
            'result' => 'REQUESTED',
            'is_terminal' => false,
            'source_environment' => 'TEST',
            'source_channel' => 'SIF_API',
            'actor_type' => 'HUMAN',
            'occurred_at' => '2026-09-15 12:00:00.000000',
        ], $overrides);
    }
}

// Records the repository's actual prepared values without a connection or SQL.
final class PaymentActionBoundaryPdo extends \PDO
{
    public array $writes = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new class($this) extends \PDOStatement {
            public function __construct(private PaymentActionBoundaryPdo $owner) {}
            public function execute(?array $params = null): bool
            {
                $this->owner->writes[] = $params;
                return true;
            }
        };
    }
}
