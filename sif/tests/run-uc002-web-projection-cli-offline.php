<?php
declare(strict_types=1);
// Execute the real CLI parser, discovery and inspect code with a SELECT-only
// connection double. No hosting config, credentials, network or database.
$root = sys_get_temp_dir() . '/uc002-projection-cli-' . bin2hex(random_bytes(6));
mkdir($root . '/scripts', 0700, true); mkdir($root . '/src'); mkdir($root . '/config');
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
        return new ReadOnlyProjectionStatement($sql);
    }
}
final class ReadOnlyProjectionStatement extends \PDOStatement {
    private array $params = [];
    public function __construct(private string $sql) {}
    public function execute(?array $params = null): bool { $this->params = $params ?? []; return true; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
        if (str_contains($this->sql, 'LIMIT 101')) {
            if ($this->params[0] !== '') return [];
            $rows = []; for ($i = 1; $i <= 101; ++$i) $rows[] = ['UUID_FACTURA' => sprintf('11111111-1111-4111-8111-%012d', $i)];
            return $rows;
        }
        return [['UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222', 'IMPORT_ASSIGNAT' => '80.00', 'DATA_MOVIMENT' => '2026-10-16']];
    }
}
PHP);
$passed = 0;
$run = static function (array $args) use ($root): array {
    $pipes = [];
    $proc = proc_open(array_merge([PHP_BINARY, $root . '/scripts/recover-uc002-web-payment.php'], $args),
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED' => '0']);
    if (!is_resource($proc)) throw new RuntimeException('Could not start CLI');
    $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($proc), json_decode($stdout, true), $stderr];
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
    foreach ([[], ['invalid'], ['--list', '--apply'], ['--list', '--after='], ['--list', '--after=invalid'], ['11111111-1111-4111-8111-111111111111', '--force']] as $args) {
        [$exit, $json, $stderr] = $run($args);
        $check('invalid CLI contract rejected before config: ' . json_encode($args), $exit === 2 && $json === null && str_contains($stderr, 'Usage:'));
    }
    echo "UC002 projection CLI: $passed passed, 0 failed\n";
} finally {
    foreach (['scripts/recover-uc002-web-payment.php', 'src/autoload.php', 'config/sif.php'] as $file) unlink($root . '/' . $file);
    foreach (['scripts', 'src', 'config'] as $dir) rmdir($root . '/' . $dir);
    rmdir($root);
}
