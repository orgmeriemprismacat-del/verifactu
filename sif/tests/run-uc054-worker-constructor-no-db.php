<?php

declare(strict_types=1);

// Direct consumers must reject invalid policy before any lock, DB write or SOAP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\SerialWorker;
use Prisma\Sif\Contract\AeatTransport;

final class Uc054ConstructorPdo extends PDO
{
    public int $calls = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->calls;
        throw new LogicException('Constructor must not access DB');
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        ++$this->calls;
        throw new LogicException('Constructor must not access DB');
    }
    public function exec(string $statement): int|false
    {
        ++$this->calls;
        throw new LogicException('Constructor must not write DB');
    }
}
$transport = new class implements AeatTransport {
    public function send(array $fiscalPayload): array { throw new LogicException('Constructor must not send'); }
};
$cases = [
    ['zero attempts', 0, 60, 3600, false],
    ['negative attempts', -1, 60, 3600, false],
    ['zero base retry', 3, 0, 3600, false],
    ['negative base retry', 3, -1, 3600, false],
    ['zero cap', 3, 60, 0, false],
    ['inverted retry', 3, 61, 60, false],
    ['defaults', 3, 60, 3600, true],
    ['minimum policy', 1, 1, 1, true],
    ['equal base and cap', 3, 60, 60, true],
    ['large valid integers', PHP_INT_MAX, 1, PHP_INT_MAX, true],
];
$failed = 0;
foreach ($cases as [$name, $attempts, $base, $cap, $valid]) {
    $db = new Uc054ConstructorPdo();
    try {
        $accepted = false;
        try {
            new SerialWorker($db, $transport, $attempts, $base, $cap);
            $accepted = true;
        } catch (InvalidArgumentException) {}
        if ($accepted !== $valid || $db->calls !== 0) {
            throw new RuntimeException('Constructor accepted invalid policy or accessed DB');
        }
        echo '[PASS] UC054 direct worker ' . $name . PHP_EOL;
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, '[FAIL] UC054 direct worker ' . $name . ': ' . $error->getMessage() . PHP_EOL);
    }
}
exit($failed === 0 ? 0 : 1);
