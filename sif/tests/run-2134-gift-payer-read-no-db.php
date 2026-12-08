<?php
declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GiftPurchaseCommercialStager;

final class GiftPayerReadFailurePdo extends PDO
{
    public function __construct(private string $failure) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, "PARTY_ROLE = 'PAYER' FOR UPDATE")) {
            throw new RuntimeException('Unexpected query');
        }
        return $this->failure === 'prepare' ? false : new GiftPayerReadFailureStatement($this->failure);
    }
}

final class GiftPayerReadFailureStatement extends PDOStatement
{
    public function __construct(private string $failure) {}
    public function execute(?array $params = null): bool
    {
        return $this->failure !== 'execute';
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->failure !== 'fetch') {
            throw new RuntimeException('Unexpected fetch after failed execute');
        }
        return [];
    }
    public function errorCode(): ?string
    {
        return 'HY000';
    }
}

// Exercise the exact locked PAYER read without touching repositories, DB or
// payment side effects. An uninitialized stager deliberately detects any
// attempt to continue to the party repository after a failed read.
$class = new ReflectionClass(GiftPurchaseCommercialStager::class);
$stager = $class->newInstanceWithoutConstructor();
$method = $class->getMethod('ensurePayer');
foreach (['prepare', 'execute', 'fetch'] as $failure) {
    try {
        $method->invoke($stager, new GiftPayerReadFailurePdo($failure),
            'operation-test', 'key-test', 'Payer Test', 'AB/123', '',
            '120.00', 77, 'pay_checkout_declared', 'legacy-key-test');
        throw new RuntimeException('FAIL: missing rejection for ' . $failure);
    } catch (SifException $exception) {
        if ($exception->getCode() !== 503) {
            throw $exception;
        }
        echo 'PASS: ' . $failure . ' fails closed' . PHP_EOL;
    }
}
