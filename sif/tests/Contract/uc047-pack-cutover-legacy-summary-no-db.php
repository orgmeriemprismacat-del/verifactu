<?php

declare(strict_types=1);

// Real LegacySyncService + LegacySyncRepository: only a fake PDO statement.
// No MySQL, F1, CHARGE, payment, queue, Redsys, SMTP or fiscal mutation.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require_once dirname(__DIR__, 2) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Repository/LegacySyncRepository.php';
require dirname(__DIR__, 2) . '/src/Service/LegacySyncService.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncService;

final class Uc047CutoverPdo extends PDO
{
    /** @var list<array{sql:string,params:array}> */
    public array $statements = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc047CutoverStatement($this, $query);
    }
}
final class Uc047CutoverStatement extends PDOStatement
{
    public function __construct(private Uc047CutoverPdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        if (!str_starts_with($this->sql, 'UPDATE inscripcions')
            && !str_starts_with($this->sql, 'UPDATE regal')) {
            throw new RuntimeException('Unexpected DB query in cutover test');
        }
        $this->db->statements[] = ['sql' => $this->sql, 'params' => $params ?? []];
        return true;
    }
}

$old = getenv('SIF_UC047_WEB_WRITE_ENABLED');
$pass = 0;
$check = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('UC047 PACK OFF/ON: ' . $label);
    ++$pass;
};
try {
    $service = new LegacySyncService(new LegacySyncRepository());
    $invoice = '11111111-1111-4111-8111-111111111111';
    $relations = [
        ['source_type' => 'PACK', 'source_id' => 77],
        ['source_type' => 'INSCRIPCIO', 'source_id' => 501, 'factura_relacionada' => 87],
        ['source_type' => 'REGAL', 'source_id' => 15],
        ['source_type' => 'UNKNOWN', 'source_id' => 3],
    ];
    putenv('SIF_UC047_WEB_WRITE_ENABLED=0');
    $off = new Uc047CutoverPdo();
    $result = $service->syncAfterSifSuccess($off, $relations, $invoice, 'A2026/7', 'PAID');
    $check($result === null, 'OFF retains non-versioned legacy result');
    $check(count($off->statements) === 2, 'OFF writes only inscription and gift summary');
    $check(str_contains($off->statements[0]['sql'], 'UPDATE inscripcions'),
        'first legacy writer owns inscription');
    $check($off->statements[0]['params'][0] === 87
        && $off->statements[0]['params'][3] === 501,
        'invoice relation and inscription preserved');
    $check(str_contains($off->statements[1]['sql'], 'UPDATE regal')
        && $off->statements[1]['params'][2] === 15,
        'gift legacy summary remains independent');
    $check(str_contains($off->statements[0]['params'][1], $invoice)
        && str_contains($off->statements[1]['params'][0], $invoice),
        'legacy state markers retain fiscal UUID');

    putenv('SIF_UC047_WEB_WRITE_ENABLED=1');
    $on = new Uc047CutoverPdo();
    $thrown = null;
    try {
        $service->syncAfterSifSuccess($on, $relations, $invoice, 'A2026/7', 'PAID');
    } catch (SifException $exception) {
        $thrown = $exception;
    }
    $check($thrown instanceof SifException && $thrown->getCode() === 409,
        'ON blocks a five-argument bypass of SIF journal');
    $check($on->statements === [], 'ON blocks legacy writes before mutation');

    putenv('SIF_UC047_WEB_WRITE_ENABLED=yes');
    $notEnabled = new Uc047CutoverPdo();
    $service->syncAfterSifSuccess($notEnabled, $relations, $invoice, 'A2026/7', 'PAID');
    $check(count($notEnabled->statements) === 2,
        'noncanonical truthy flag cannot activate versioned projector');
} finally {
    if ($old === false) putenv('SIF_UC047_WEB_WRITE_ENABLED');
    else putenv('SIF_UC047_WEB_WRITE_ENABLED=' . $old);
}

echo "UC047 real legacy summary OFF/ON: $pass PASS / 0 FAIL (no DB)" . PHP_EOL;
exit($pass === 9 ? 0 : 1);
