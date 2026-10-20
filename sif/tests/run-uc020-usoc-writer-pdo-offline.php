<?php

declare(strict_types=1);

// UC-020/019: execute the real secretary writer without MySQL or real SMTP.
// The immutable offer is a controlled stub. Its *real* implementation has a
// separate 64-case regression and is not being claimed as covered here.
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;

    final class UsocSecretaryDenialOffer
    {
        public static int $prepared = 0;
        public static int $stored = 0;
        public static int $validated = 0;
        public static bool $failStore = false;

        public function prepare(\PDO $web, array $row): array
        {
            ++self::$prepared;
            return ['target_type' => 1, 'net_amount' => '90.00'];
        }
        public function store(\PDO $web, array $row, array $offer, string $requestId): void
        {
            ++self::$stored;
            if (self::$failStore) {
                throw SifException::unavailable('Synthetic denial offer unavailable');
            }
        }
        public function validate(\PDO $web, array $row, ?string $requestId = null): array
        {
            ++self::$validated;
            return ['original_model' => 'AFFILIATE_DISCOUNT', 'target_type' => 1];
        }
    }
}

namespace {
    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\UsocSecretaryLegacyWriter;
    use Prisma\Sif\Service\UsocSecretaryDenialOffer;

    require_once __DIR__ . '/../src/Exception/SifException.php';
    require_once __DIR__ . '/../src/Service/UsocSecretaryLegacyWriter.php';

    class Uc020WriterStmt extends \PDOStatement
    {
        public array $bound = [];
        public function __construct(public array $step) {}
        public function execute(?array $params = null): bool
        {
            $this->bound = $params ?? [];
            if (($this->step['execute_throw'] ?? false) === true) {
                throw new \PDOException('PRIVATE_SQL_EXECUTE');
            }
            return ($this->step['execute_false'] ?? false) !== true;
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array|false
        {
            if (($this->step['fetch_throw'] ?? false) === true) {
                throw new \PDOException('PRIVATE_SQL_FETCH');
            }
            if (($this->step['fetch_false'] ?? false) === true) return false;
            return $this->step['rows'] ?? [];
        }
        public function fetchColumn(int $column = 0): mixed
        {
            if (($this->step['column_throw'] ?? false) === true) {
                throw new \PDOException('PRIVATE_SQL_COLUMN');
            }
            return $this->step['engine'] ?? false;
        }
        public function errorCode(): ?string
        {
            if (($this->step['state_throw'] ?? false) === true) {
                throw new \PDOException('PRIVATE_SQL_STATE');
            }
            return array_key_exists('sqlstate', $this->step) ? $this->step['sqlstate'] : '00000';
        }
        public function rowCount(): int
        {
            if (($this->step['count_throw'] ?? false) === true) {
                throw new \PDOException('PRIVATE_SQL_ROWCOUNT');
            }
            return $this->step['affected'] ?? 1;
        }
    }
    class Uc020WriterDb extends \PDO
    {
        public array $sql = [];
        public array $statements = [];
        public int $begins = 0;
        public int $commits = 0;
        public int $rollbacks = 0;
        private int $index = 0;
        private bool $transaction;
        public function __construct(public array $steps = [], public array $txOptions = [])
        {
            $this->transaction = ($txOptions['alreadyOpen'] ?? false) === true;
        }
        public function inTransaction(): bool {return $this->transaction;}
        public function beginTransaction(): bool
        {
            ++$this->begins;
            if ($this->txOptions['beginThrow'] ?? false) throw new \PDOException('PRIVATE_SQL_BEGIN');
            if ($this->txOptions['beginFalse'] ?? false) return false;
            $this->transaction = true;
            return true;
        }
        public function commit(): bool
        {
            ++$this->commits;
            if ($this->txOptions['commitThrow'] ?? false) throw new \PDOException('PRIVATE_SQL_COMMIT');
            if ($this->txOptions['commitFalse'] ?? false) {
                $this->transaction = ($this->txOptions['remainInTxAfterFalseCommit'] ?? true);
                return false;
            }
            $this->transaction = false;
            return true;
        }
        public function rollBack(): bool
        {
            ++$this->rollbacks;
            if ($this->txOptions['rollbackThrow'] ?? false) throw new \PDOException('PRIVATE_SQL_ROLLBACK');
            if ($this->txOptions['rollbackFalse'] ?? false) return false;
            $this->transaction = false;
            return true;
        }
        private function step(string $call, string $sql): \PDOStatement|false
        {
            $this->sql[] = $sql;
            if (!array_key_exists($this->index, $this->steps)) {
                throw new \LogicException('Unexpected SQL after an unavailable stage');
            }
            $config = $this->steps[$this->index++];
            if (($config['call'] ?? $call) !== $call) {
                throw new \LogicException('Incorrect SQL method or ordering');
            }
            if (isset($config['includes']) && !str_contains($sql, $config['includes'])) {
                throw new \LogicException('Unexpected SQL: ' . $call);
            }
            if ($config['prepareThrow'] ?? false) throw new \PDOException('PRIVATE_SQL_PREPARE');
            if ($config['prepareFalse'] ?? false) return false;
            $stmt = new Uc020WriterStmt($config);
            $this->statements[] = $stmt;
            return $stmt;
        }
        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
        {
            return $this->step('query', $query);
        }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            return $this->step('prepare', $query);
        }
    }

    function uc020WriterEnrollment(int $status = 0, int $discountType = 4): array
    {
        return [
            'ID' => '200', 'NOM' => 'Alumne', 'COGNOMS' => 'Prova',
            'CURS' => 'ABC', 'MES' => '10', 'IDPAG' => '900', 'ANY' => '2026',
            'DNI' => 'DOC_SYNTHETIC', 'A_PAGAR' => $status === 2 ? '90.00' : '120.00',
            'PAGAMENT' => '0.00', 'FACTURA_RELACIONADA' => null,
            'GENERAT' => 0, 'INSC CURS' => '0', 'TIPUS_INSC' => null,
            'TIPUS_DESC' => (string) $discountType, 'VALID_DESC' => (string) $status,
            'USOC_PAYMENT_MODEL' => $status === 2 ? null : 'AFFILIATE_DISCOUNT',
            'ENTITAT' => null,
        ];
    }
    function uc020WriterQueueRow(int $id): array
    {
        return ['ID' => $id, 'NOM' => 'A', 'COGNOMS' => 'B', 'CURS' => 'C',
            'MES' => '10', 'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT'];
    }
    function uc020WriterApprovalSteps(int $before = 0, array $mutate = []): array
    {
        $st = [
            ['call' => 'query', 'includes' => "TABLE_NAME = 'inscripcions'", 'engine' => 'InnoDB'],
            ['call' => 'prepare', 'includes' => 'FROM inscripcions WHERE ID = ?',
                'rows' => [uc020WriterEnrollment($before, $before === 2 ? 1 : 4)]],
        ];
        if ($before === 0) {
            $st[] = ['call' => 'prepare', 'includes' => 'UPDATE inscripcions', 'affected' => 1];
            $st[] = ['call' => 'prepare', 'includes' => 'FROM inscripcions WHERE ID = ?',
                'rows' => [uc020WriterEnrollment(1, 4)]];
        }
        foreach ($mutate as $i => $props) $st[$i] = array_replace($st[$i], $props);
        return $st;
    }
    function uc020WriterDeniedSteps(array $mutate = []): array
    {
        $st = [
            ['call' => 'query', 'includes' => "TABLE_NAME = 'inscripcions'", 'engine' => 'InnoDB'],
            ['call' => 'prepare', 'includes' => 'FROM inscripcions WHERE ID = ?', 'rows' => [uc020WriterEnrollment()]],
            ['call' => 'query', 'includes' => "TABLE_NAME = 'usoc_secretary_denial_offer'", 'engine' => 'InnoDB'],
            ['call' => 'prepare', 'includes' => 'FROM inscripcions WHERE ID = ?', 'rows' => [uc020WriterEnrollment()]],
            ['call' => 'prepare', 'includes' => 'UPDATE inscripcions', 'affected' => 1],
            ['call' => 'prepare', 'includes' => 'FROM inscripcions WHERE ID = ?', 'rows' => [uc020WriterEnrollment(2, 1)]],
        ];
        foreach ($mutate as $i => $props) $st[$i] = array_replace($st[$i], $props);
        return $st;
    }
    function uc020WriterThrows(callable $call, int $code): bool
    {
        try {$call(); return false;}
        catch (\Throwable $error) {
            return $error instanceof SifException && $error->getCode() === $code
                && !str_contains($error->getMessage(), 'PRIVATE_SQL');
        }
    }
    $passed = 0; $failed = 0;
    function uc020WriterCheck(string $name, bool $okay): void
    {
        global $passed, $failed;
        echo ($okay ? 'PASS ' : 'FAIL ') . $name . "\n";
        $okay ? ++$passed : ++$failed;
    }

    $writer = new UsocSecretaryLegacyWriter();
    $db = new Uc020WriterDb([['includes' => 'LIMIT 26', 'rows' => []]]);
    $queue = $writer->pending($db, 0);
    uc020WriterCheck('pending-genuine-empty', $queue['entries'] === []
        && $queue['has_more'] === false && $db->statements[0]->bound === [0]);
    $db = new Uc020WriterDb([['rows' => array_map('uc020WriterQueueRow', range(1, 26))]]);
    $queue = $writer->pending($db);
    uc020WriterCheck('pending-paginated-25', count($queue['entries']) === 25
        && $queue['has_more'] === true && $queue['next_after_id'] === 25);
    uc020WriterCheck('pending-invalid-cursor', uc020WriterThrows(fn() => $writer->pending(new Uc020WriterDb(), -1), 422));
    foreach (['prepareFalse', 'prepareThrow', 'execute_false', 'execute_throw', 'fetch_false', 'fetch_throw'] as $fault) {
        $db = new Uc020WriterDb([[$fault => true]]);
        uc020WriterCheck('pending-' . $fault . '-503', uc020WriterThrows(fn() => $writer->pending($db), 503));
    }
    foreach (['prepareFalse', 'prepareThrow', 'execute_false', 'execute_throw', 'fetch_false', 'fetch_throw'] as $fault) {
        $db = new Uc020WriterDb([[$fault => true]]);
        uc020WriterCheck('inspect-' . $fault . '-503', uc020WriterThrows(fn() => $writer->inspect($db, 200), 503));
    }
    $db = new Uc020WriterDb([['rows' => [uc020WriterEnrollment()]]]);
    $info = $writer->inspect($db, 200);
    uc020WriterCheck('inspect-legitimate-source', $info['valid_desc'] === 0
        && $info['idpag'] === 900 && $db->statements[0]->bound === [200]);
    uc020WriterCheck('inspect-absent-conflict', uc020WriterThrows(
        fn() => $writer->inspect(new Uc020WriterDb([['rows' => []]]), 200), 409));

    foreach (['queryFalse' => ['prepareFalse' => true], 'queryThrow' => ['prepareThrow' => true],
        'fetchError' => ['engine' => false, 'sqlstate' => 'HY000'],
        'fetchUnknown' => ['engine' => false, 'sqlstate' => null],
        'fetchThrow' => ['column_throw' => true]] as $label => $failure) {
        $db = new Uc020WriterDb([array_replace(['call' => 'query'], $failure)]);
        uc020WriterCheck('engine-' . $label . '-503', uc020WriterThrows(fn() => $writer->assertTransactionalWeb($db), 503));
    }
    uc020WriterCheck('engine-real-non-innodb-conflict', uc020WriterThrows(
        fn() => $writer->assertTransactionalWeb(new Uc020WriterDb([['call' => 'query', 'engine' => 'MyISAM']])), 409));
    $writer->assertTransactionalWeb(new Uc020WriterDb([['call' => 'query', 'engine' => 'InnoDB']]));
    uc020WriterCheck('engine-transactional-accepted', true);

    $db = new Uc020WriterDb(uc020WriterApprovalSteps());
    $approved = $writer->apply($db, 200, 1);
    uc020WriterCheck('approval-success-committed', $approved['valid_desc'] === 1
        && $db->begins === 1 && $db->commits === 1 && $db->rollbacks === 0
        && $db->statements[2]->bound === [1, 200, 'AFFILIATE_DISCOUNT']
        && str_contains($db->sql[1], 'FOR UPDATE'));
    $db = new Uc020WriterDb(uc020WriterApprovalSteps(1));
    $replay = $writer->apply($db, 200, 1);
    uc020WriterCheck('approval-replay-no-update', $replay['valid_desc'] === 1
        && count($db->sql) === 2 && $db->commits === 1);
    uc020WriterCheck('invalid-desired-status-422', uc020WriterThrows(
        fn() => $writer->apply(new Uc020WriterDb([]), 200, 3), 422));
    uc020WriterCheck('unexpected-open-tx-conflict', uc020WriterThrows(
        fn() => $writer->apply(new Uc020WriterDb([], ['alreadyOpen' => true]), 200, 1), 409));

    foreach (['beginFalse', 'beginThrow'] as $fault) {
        $db = new Uc020WriterDb([['call' => 'query', 'engine' => 'InnoDB']], [$fault => true]);
        uc020WriterCheck($fault . '-503-without-query', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
            && $db->begins === 1 && $db->commits === 0 && count($db->sql) === 1);
    }
    foreach (['commitFalse', 'commitThrow'] as $fault) {
        $db = new Uc020WriterDb(uc020WriterApprovalSteps(), [$fault => true]);
        uc020WriterCheck($fault . '-503-no-success', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
            && $db->commits === 1 && $db->rollbacks === 1);
    }
    $db = new Uc020WriterDb(uc020WriterApprovalSteps(), ['commitFalse' => true, 'remainInTxAfterFalseCommit' => false]);
    uc020WriterCheck('ambiguous-commit-with-closed-tx-503', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
        && $db->commits === 1 && $db->rollbacks === 0);
    foreach (['prepareFalse', 'execute_false', 'prepareThrow', 'execute_throw'] as $fault) {
        $db = new Uc020WriterDb(uc020WriterApprovalSteps(0, [2 => [$fault => true]]));
        uc020WriterCheck('update-' . $fault . '-503-rollback', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
            && $db->rollbacks === 1 && $db->commits === 0);
    }
    foreach ([-1, 0, 2] as $affected) {
        $db = new Uc020WriterDb(uc020WriterApprovalSteps(0, [2 => ['affected' => $affected]]));
        $code = $affected < 0 ? 503 : 409;
        uc020WriterCheck('affected-' . $affected . '-' . $code, uc020WriterThrows(fn() => $writer->apply($db, 200, 1), $code)
            && $db->rollbacks === 1 && $db->commits === 0);
    }
    $db = new Uc020WriterDb(uc020WriterApprovalSteps(0, [2 => ['count_throw' => true]]));
    uc020WriterCheck('affected-exception-503', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
        && $db->rollbacks === 1);
    $db = new Uc020WriterDb(uc020WriterApprovalSteps(0, [3 => ['fetch_false' => true]]));
    uc020WriterCheck('post-update-read-false-rolls-back', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
        && $db->rollbacks === 1 && $db->commits === 0);
    $db = new Uc020WriterDb(uc020WriterApprovalSteps(0, [2 => ['execute_false' => true]]), ['rollbackFalse' => true]);
    uc020WriterCheck('rollback-false-requires-reconciliation', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
        && $db->rollbacks === 1);
    $db = new Uc020WriterDb(uc020WriterApprovalSteps(0, [2 => ['execute_false' => true]]), ['rollbackThrow' => true]);
    uc020WriterCheck('rollback-throws-requires-reconciliation', uc020WriterThrows(fn() => $writer->apply($db, 200, 1), 503)
        && $db->rollbacks === 1);

    UsocSecretaryDenialOffer::$prepared = UsocSecretaryDenialOffer::$stored = UsocSecretaryDenialOffer::$validated = 0;
    $db = new Uc020WriterDb(uc020WriterDeniedSteps());
    $denied = $writer->apply($db, 200, 2, 'request-uuid');
    uc020WriterCheck('denial-approved-single-commit', $denied['valid_desc'] === 2
        && $denied['payment_model'] === 'AFFILIATE_DISCOUNT'
        && UsocSecretaryDenialOffer::$prepared === 1 && UsocSecretaryDenialOffer::$stored === 1
        && $db->begins === 1 && $db->commits === 1 && $db->rollbacks === 0
        && $db->statements[4]->bound === [1, '90.00', 200, 'AFFILIATE_DISCOUNT']);
    $db = new Uc020WriterDb(uc020WriterDeniedSteps([2 => ['engine' => false, 'sqlstate' => 'HY000']]));
    uc020WriterCheck('denial-offer-engine-fails-503-rollback', uc020WriterThrows(fn() => $writer->apply($db, 200, 2), 503)
        && $db->rollbacks === 1 && UsocSecretaryDenialOffer::$stored === 1);
    UsocSecretaryDenialOffer::$failStore = true;
    $db = new Uc020WriterDb(uc020WriterDeniedSteps());
    uc020WriterCheck('denial-offer-store-failed-no-update', uc020WriterThrows(fn() => $writer->apply($db, 200, 2), 503)
        && $db->rollbacks === 1 && $db->commits === 0 && count($db->sql) === 4);
    UsocSecretaryDenialOffer::$failStore = false;

    printf("UC-020 USOC secretary writer: %d PASS / %d FAIL\n", $passed, $failed);
    exit($failed > 0 ? 1 : 0);
}
