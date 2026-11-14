<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Driver-free UC-063 -> callback identity boundary. Negative cases call the
 * real public consumer and must roll back before notification/queue access.
 * The happy case tests only the pure comparator, not callback settlement.
 */
final class RedsysCallbackIntentIdentityUnitTest
{
    public function testMatchingIdentityPassesPureCheck(): void
    {
        $this->compare($this->intent(), $this->payload());
    }

    public function testDifferentCaseIsRejectedBeforeNotification(): void
    {
        $intent = $this->intent();
        $intent['DS_ORDER'] = '0630race0001';
        $this->assertRejectedBeforeNotification($intent);
    }

    public function testDifferentOrderIsRejectedBeforeNotification(): void
    {
        $intent = $this->intent();
        $intent['DS_ORDER'] = '0630Other001';
        $this->assertRejectedBeforeNotification($intent);
    }

    public function testMissingStoredOrderIsRejectedBeforeNotification(): void
    {
        $intent = $this->intent();
        unset($intent['DS_ORDER']);
        $this->assertRejectedBeforeNotification($intent);
    }

    public function testAmountMismatchStillRejected(): void
    {
        $intent = $this->intent();
        $intent['EXPECTED_AMOUNT'] = '12.31';
        $this->assertRejectedBeforeNotification($intent);
    }

    public function testCurrencyMismatchStillRejected(): void
    {
        $intent = $this->intent();
        $intent['CURRENCY'] = 'USD';
        $this->assertRejectedBeforeNotification($intent);
    }

    public function testTerminalMismatchStillRejected(): void
    {
        $intent = $this->intent();
        $intent['TERMINAL'] = '2';
        $this->assertRejectedBeforeNotification($intent);
    }

    public function testRedsys024MatchesFrozenTerminal24(): void
    {
        foreach ([['24', '024'], ['024', '24'], ['001', '1'], ['1', '001'], ['24', '24']] as [$stored, $signed]) {
            $intent = $this->intent();
            $intent['TERMINAL'] = $stored;
            $payload = $this->payload();
            $payload['terminal'] = $signed;
            $this->compare($intent, $payload);
        }
    }

    public function testDifferentOrMalformedTerminalsStillRejectBeforeNotification(): void
    {
        foreach ([
            ['24', '025'],
            ['024', '25'],
            ['001', '002'],
            ['24', '0024'],
            ['24', '024 '],
            ['24', '24x'],
            ['24', '000'],
            ['000', '0'],
        ] as [$stored, $signed]) {
            $intent = $this->intent();
            $intent['TERMINAL'] = $stored;
            $payload = $this->payload();
            $payload['terminal'] = $signed;
            $this->assertRejectedBeforeNotification($intent, $payload);
        }
    }

    public function testRedsys9754RemainsErrorAndNeverAuthorizesByResponseCode(): void
    {
        $reflection = new \ReflectionClass(RedsysCallbackService::class);
        $service = $reflection->newInstanceWithoutConstructor();
        Assert::same('ERROR', $reflection->getMethod('statusForResponseCode')->invoke($service, '9754'));
        Assert::same('VALIDATED', $reflection->getMethod('statusForResponseCode')->invoke($service, '0000'));
    }

    private function assertRejectedBeforeNotification(array $intent, ?array $payload = null): void
    {
        $db = new Uc063CallbackIdentityPdo($intent);
        $reflection = new \ReflectionClass(RedsysCallbackService::class);
        $service = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('intents')->setValue($service, new RedsysPaymentIntentRepository());
        // All downstream typed repositories deliberately remain uninitialized.
        // Reaching one produces Error, never the required SifException 422.
        $signed = $payload ?? $this->payload();
        $error = Assert::throws(SifException::class, function () use ($service, $db, $signed): void {
            $service->receiveAuthorizedCallback($db, $signed);
        }, 422);
        Assert::same('Redsys callback does not match payment intent', $error->getMessage());
        Assert::same(1, $db->reads);
        Assert::same(1, $db->rollbacks);
        Assert::same(false, $db->inTransaction());
    }

    private function compare(array $intent, array $payload): void
    {
        $reflection = new \ReflectionClass(RedsysCallbackService::class);
        $service = $reflection->newInstanceWithoutConstructor();
        $reflection->getMethod('assertMatchesIntent')->invoke($service, $intent, $payload);
    }

    private function intent(): array
    {
        return ['DS_ORDER' => '0630Race0001', 'EXPECTED_AMOUNT' => '12.30',
            'CURRENCY' => 'EUR', 'TERMINAL' => '1'];
    }

    private function payload(): array
    {
        return ['ds_order' => '0630Race0001', 'amount' => '12.30',
            'currency' => 'EUR', 'terminal' => '1', 'response_code' => '0000'];
    }
}

final class Uc063CallbackIdentityPdo extends \PDO
{
    public int $reads = 0;
    public int $rollbacks = 0;
    private bool $active = false;

    public function __construct(public array $intent) {}

    public function beginTransaction(): bool
    {
        $this->active = true;
        return true;
    }

    public function inTransaction(): bool { return $this->active; }

    public function rollBack(): bool
    {
        $this->active = false;
        $this->rollbacks++;
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        Assert::same('SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ? FOR UPDATE', $query);
        $this->reads++;
        return new Uc063CallbackIdentityStatement($this->intent);
    }
}

final class Uc063CallbackIdentityStatement extends \PDOStatement
{
    public function __construct(private array $intent) {}

    public function execute(?array $params = null): bool
    {
        Assert::same(['0630Race0001'], $params);
        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->intent;
    }
}
