<?php
declare(strict_types=1);
namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $message): self { return new self($message, 409); }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/Uc002ManualReceiptAliasConsistency.php';
    use Prisma\Sif\Service\Uc002ManualReceiptAliasConsistency as Guard;
    use Prisma\Sif\Exception\SifException;

    final class AliasFakePdo extends \PDO {
        public bool $active = true;
        public bool $failPrepare = false;
        public bool $failExecute = false;
        public array $rows = [];
        public array $queries = [];
        public function __construct() {}
        public function inTransaction(): bool { return $this->active; }
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            if (!str_starts_with(trim($query), 'SELECT ') || !str_contains($query,'FOR UPDATE')
                || !str_contains($query,'WHERE UUID_PAYMENT = ?') || !str_contains($query,'LIMIT 51')) {
                throw new \RuntimeException('Unsafe or unbounded alias SQL');
            }
            return $this->failPrepare ? false : new AliasFakeStmt($this, $query);
        }
    }
    final class AliasFakeStmt extends \PDOStatement {
        public function __construct(private AliasFakePdo $db, private string $sql) {}
        public function execute(?array $params = null): bool {
            $this->db->queries[] = [$this->sql, $params];
            if ($params !== ['payment-01']) throw new \RuntimeException('Wrong payment identity');
            return !$this->db->failExecute;
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
            if ($mode !== \PDO::FETCH_ASSOC) throw new \RuntimeException('Unexpected row mode');
            return $this->db->rows;
        }
    }
    $base = ['reference'=>'BANK-A','provider_ref'=>'PSP-A','ds_order'=>null];
    $row = static fn(string $type,string $value): array =>
        ['RECEIPT_TYPE'=>$type,'RECEIPT_VALUE'=>$value];
    $cases = [
        'new alias with no existing claims' => [[], [], true],
        'provider-only original accepts first bank alias' => [[$row('PROVIDER_REF','PSP-A')], [], true],
        'same claimed bank alias is idempotent' => [[$row('BANK_REFERENCE','BANK-A')], [], true],
        'second different bank alias rejected' => [[$row('BANK_REFERENCE','BANK-Z')], [], false],
        'second different provider alias rejected' => [[$row('PROVIDER_REF','PSP-Z')], [], false],
        'second DS order rejected' => [[$row('DS_ORDER','ORDER-X')], ['ds_order'=>'ORDER-Y'], false],
        'original DS order stays accepted' => [[$row('DS_ORDER','ORDER-X')], ['ds_order'=>'ORDER-X'], true],
        'historical BANK_REF same value accepted' => [[$row('BANK_REF','BANK-A')], [], true],
        'historical BANK_REF different value rejected' => [[$row('BANK_REF','BANK-B')], [], false],
        'two duplicate same bank values tolerated' => [[$row('BANK_REFERENCE','BANK-A'),$row('BANK_REF','BANK-A')], [], true],
        'conflicting historical aliases fail closed' => [[$row('BANK_REFERENCE','BANK-A'),$row('BANK_REF','BANK-B')], [], false],
        'unknown legacy alias type fails closed' => [[$row('OTHER_TYPE','BANK-A')], [], false],
        'nontext historical value fails closed' => [[['RECEIPT_TYPE'=>'BANK_REFERENCE','RECEIPT_VALUE'=>42]], [], false],
        'empty historical value fails closed' => [[$row('BANK_REFERENCE','')], [], false],
        'incoming alias list injection rejected' => [[], ['provider_ref'=>['PSP-A']], false],
        'incoming blank whitespace identifier rejected' => [[], ['provider_ref'=>'   '], false],
        'existing claims for another type do not block new alias' => [[$row('DS_ORDER','ORDER-X')], [], true],
        'missing incoming reference with provider only' => [[$row('PROVIDER_REF','PSP-A')], ['reference'=>''], true],
        'fully matching three identifiers' => [[$row('BANK_REFERENCE','BANK-A'),$row('PROVIDER_REF','PSP-A'),$row('DS_ORDER','ORDER-X')], ['ds_order'=>'ORDER-X'], true],
        'oversized alias history rejected' => [array_fill(0,51,$row('PROVIDER_REF','PSP-A')), [], false],
    ];
    $passed = 0;
    foreach ($cases as $name => [$rows,$overrides,$allow]) {
        $pdo = new AliasFakePdo();
        $pdo->rows = $rows;
        try { Guard::assert($pdo,array_replace($base,$overrides),'payment-01'); $accepted = true; }
        catch (SifException $exception) {
            if ($exception->getCode() !== 409) throw $exception;
            $accepted = false;
        }
        if ($accepted !== $allow || count($pdo->queries) !== 1) {
            fwrite(STDERR,"FAIL $name\n"); exit(1);
        }
        ++$passed;
    }
    foreach (['no transaction','missing payment uuid','prepare failure','execute failure'] as $failure) {
        $pdo = new AliasFakePdo();
        if ($failure === 'no transaction') $pdo->active = false;
        if ($failure === 'prepare failure') $pdo->failPrepare = true;
        if ($failure === 'execute failure') $pdo->failExecute = true;
        try {
            Guard::assert($pdo,$base,$failure === 'missing payment uuid' ? '' : 'payment-01');
            fwrite(STDERR,"FAIL $failure\n"); exit(1);
        } catch (SifException $exception) {
            if ($exception->getCode() !== 409) throw $exception;
        }
        if (in_array($failure,['no transaction','missing payment uuid'],true) && $pdo->queries !== []) {
            throw new \RuntimeException('Unexpected SELECT before validation');
        }
        ++$passed;
    }
    echo "UC002 receipt alias consistency: $passed/".(count($cases)+4)." PASS\n";
}
