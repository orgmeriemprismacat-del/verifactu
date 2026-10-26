<?php
declare(strict_types=1);
// Execute the real CLI parser, discovery and inspect code with a SELECT-only
// connection double. No hosting config, credentials, network or database.
$root = sys_get_temp_dir() . '/uc002-projection-cli-' . bin2hex(random_bytes(6));
mkdir($root . '/scripts', 0700, true); mkdir($root . '/src'); mkdir($root . '/config');
mkdir($root . '/src/Domain');
foreach (['ExactSqlDecimal.php', 'StrictMoneyCents.php'] as $moneyFile) {
    copy(dirname(__DIR__) . '/src/Domain/' . $moneyFile, $root . '/src/Domain/' . $moneyFile);
}
copy(dirname(__DIR__) . '/scripts/recover-uc002-web-payment.php', $root . '/scripts/recover-uc002-web-payment.php');
file_put_contents($root . '/config/sif.php', '<?php return [];');
file_put_contents($root . '/src/autoload.php', <<<'PHP'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory { public static function make(array $config): \PDO { return new ReadOnlyProjectionPdo(); } }
final class ReadOnlyProjectionPdo extends \PDO {
    public function __construct() {}
    public function prepare(string $sql, array $options = []): \PDOStatement|false {
        if (!str_starts_with($sql, 'SELECT') || !str_contains($sql, "pt.ESTAT = 'CONFIRMED'")
            || !str_contains($sql, "pt.SOURCE_CHANNEL = 'INTRANET'")) throw new \LogicException('Unexpected SQL');
        if (str_contains($sql, 'SELECT DISTINCT pa.UUID_FACTURA') &&
            (!str_contains($sql, "pa.TIPUS_ASSIGNACIO = 'INVOICE_PAYMENT'")
            || substr_count($sql, 'NOT EXISTS') !== 2
            || !str_contains($sql, 'pa.IMPORT_ASSIGNAT = pt.IMPORT')
            || !str_contains($sql, 'COUNT(*) FROM payment_allocation payment_count')
            || !str_contains($sql, 'payment_count.UUID_PAYMENT = pt.UUID_PAYMENT') )) throw new \LogicException('Discovery leaks foreign receipts');
        if (str_contains($sql, 'PAYMENT_ALLOCATION_COUNT') &&
            (!str_contains($sql, 'NONORDINARY_INVOICE_COUNT')
            || !str_contains($sql, 'pa.TIPUS_ASSIGNACIO'))) throw new \LogicException('Scope query is incomplete');
        return new ReadOnlyProjectionStatement($sql);
    }
}
final class ReadOnlyProjectionStatement extends \PDOStatement {
    private array $params = [];
    public function __construct(private string $sql) {}
    public function execute(?array $params = null): bool { $this->params = $params ?? []; return true; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
        if (str_contains($this->sql, 'SELECT DISTINCT pa.UUID_FACTURA')) {
            if ($this->params[0] !== '' || in_array(getenv('UC002_RECOVERY_CASE'), ['mixed_discovery', 'duplicated_discovery', 'partial_discovery'], true)) return [];
            $rows = []; for ($i = 1; $i <= 101; ++$i) $rows[] = ['UUID_FACTURA' => sprintf('11111111-1111-4111-8111-%012d', $i)];
            return $rows;
        }
        $row = [
            'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
            'IMPORT_ASSIGNAT' => '80.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
            'PAYMENT_TOTAL' => '80.00', 'PAYMENT_ALLOCATION_COUNT' => '1',
            'NONORDINARY_INVOICE_COUNT' => '0', 'DATA_MOVIMENT' => '2026-10-16',
        ];
        $scenario = getenv('UC002_RECOVERY_CASE') ?: 'ordinary';
        if ($scenario === 'missing') return [];
        if ($scenario === 'oversized') return array_fill(0, 101, $row);
        if ($scenario === 'installment') $row['TIPUS_ASSIGNACIO'] = 'INSTALLMENT_PAYMENT';
        if ($scenario === 'missing_type') unset($row['TIPUS_ASSIGNACIO']);
        if ($scenario === 'shared') $row['PAYMENT_ALLOCATION_COUNT'] = '2';
        if ($scenario === 'mixed_invoice') $row['NONORDINARY_INVOICE_COUNT'] = '1';
        if ($scenario === 'wrong_total') $row['PAYMENT_TOTAL'] = '80.01';
        if ($scenario === 'invalid_uuid') $row['UUID_PAYMENT'] = 'not-a-uuid';
        return [$row];
    }
}
// Use actual strict decimal implementations, backed by a minimal exception stub.
namespace Prisma\Sif\Exception;
final class SifException extends \RuntimeException {
    public static function conflict(string $message): self { return new self($message, 409); }
    public static function validation(string $message): self { return new self($message, 422); }
}
require __DIR__ . '/Domain/ExactSqlDecimal.php';
require __DIR__ . '/Domain/StrictMoneyCents.php';
// The test seam records an attempted writer without making a WEB connection.
namespace Prisma\Sif\Service;
final class Uc002WebPaymentProjectionRuntime {
    public static function writerConfig(array $config): array {
        file_put_contents((string) getenv('UC002_RECOVERY_WRITER_MARKER'), 'writer_attempted');
        throw new \RuntimeException('Synthetic WEB writer must never be opened');
    }
}
PHP);
$passed = 0;
$run = static function (array $args, string $scenario = 'ordinary', string $enabled = '0') use ($root): array {
    $marker = $root . '/writer.marker';
    if (is_file($marker)) unlink($marker);
    $pipes = [];
    $proc = proc_open(array_merge([PHP_BINARY, $root . '/scripts/recover-uc002-web-payment.php'], $args),
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, [
            'SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED' => $enabled,
            'UC002_RECOVERY_CASE' => $scenario,
            'UC002_RECOVERY_WRITER_MARKER' => $marker,
        ]);
    if (!is_resource($proc)) throw new RuntimeException('Could not start CLI');
    $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($proc), json_decode($stdout, true), $stderr, is_file($marker)];
};
$check = static function (string $label, bool $ok) use (&$passed): void { if (!$ok) throw new RuntimeException($label); ++$passed; echo "PASS $label\n"; };
try {
    [$exit, $json] = $run(['--list']);
    $check('lost-ack discovery is bounded to 100 plus explicit next cursor', $exit === 0 && count($json['invoices']) === 100 && $json['has_more'] === true && $json['next_after'] === $json['invoices'][99]['UUID_FACTURA']);
    $check('discovery is not reported as verified projection', $json['projection_verified'] === false && $json['status'] === 'INSPECT_ONLY');
    [$exit, $json] = $run(['--list', '--after=11111111-1111-4111-8111-000000000100']);
    $check('pagination passes the cursor and terminates explicitly', $exit === 0 && $json['invoices'] === [] && $json['has_more'] === false && $json['next_after'] === null);
    [$exit, $json] = $run(['11111111-1111-4111-8111-111111111111']);
    $check('default invoice command only inspects committed source receipt', $exit === 0 && count($json['confirmed_receipts']) === 1 && $json['projection_verified'] === false && $json['retry_payment'] === false);
    [$exit, $json] = $run(['11111111-1111-4111-8111-111111111111', '--apply']);
    $check('apply cannot bypass disabled runtime', $exit === 1 && $json['status'] === 'PENDING_OR_REVIEW' && $json['retry_payment'] === false);
    [$exit, $json] = $run(['--list'], 'mixed_discovery');
    $check('mixed installment or shared receipt is not listed as ordinary recovery',
        $exit === 0 && $json['invoices'] === [] && $json['has_more'] === false);
    foreach (['duplicated_discovery', 'partial_discovery'] as $case) {
        [$exit, $json, $stderr, $opened] = $run(['--list'], $case);
        $check('discovery excludes mismatched receipt or duplicate invoice allocation: ' . $case,
            $exit === 0 && $json['invoices'] === [] && !$opened);
    }
    foreach (['installment', 'missing_type', 'shared', 'mixed_invoice', 'wrong_total', 'invalid_uuid', 'missing', 'oversized'] as $scenario) {
        [$exit, $json, $stderr, $opened] = $run(
            ['11111111-1111-4111-8111-111111111111', '--apply'], $scenario, '1');
        $check('unsafe or missing original receipt fails closed before WEB writer: ' . $scenario,
            $exit === 1 && $json['status'] === 'PENDING_OR_REVIEW'
            && $json['retry_payment'] === false && $opened === false);
    }
    [$exit, $json, $stderr, $opened] = $run(
        ['11111111-1111-4111-8111-111111111111', '--apply'], 'ordinary', '1');
    $check('valid confirmed ordinary receipt is eligible for guarded writer path',
        $exit === 1 && $opened === true && $json['retry_payment'] === false);
    foreach ([[], ['invalid'], ['--list', '--apply'], ['--list', '--after='], ['--list', '--after=invalid'], ['11111111-1111-4111-8111-111111111111', '--force']] as $args) {
        [$exit, $json, $stderr] = $run($args);
        $check('invalid CLI contract rejected before config: ' . json_encode($args), $exit === 2 && $json === null && str_contains($stderr, 'Usage:'));
    }
    echo "UC002 projection CLI: $passed passed, 0 failed\n";
} finally {
    foreach (['scripts/recover-uc002-web-payment.php', 'src/autoload.php', 'config/sif.php'] as $file) unlink($root . '/' . $file);
    if (is_file($root . '/writer.marker')) unlink($root . '/writer.marker');
    foreach (['ExactSqlDecimal.php', 'StrictMoneyCents.php'] as $moneyFile) unlink($root . '/src/Domain/' . $moneyFile);
    rmdir($root . '/src/Domain');
    foreach (['scripts', 'src', 'config'] as $dir) rmdir($root . '/' . $dir);
    rmdir($root);
}
