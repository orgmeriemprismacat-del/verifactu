<?php
declare(strict_types=1);

// Real FIFO scheduler and alert policy with an isolated read-only PDO fake.
// Only the heavyweight cryptographic proof is stubbed. No MySQL or AEAT.
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    final class AeatDefinitiveRejectionContinuationProof {
        public static string $outcome = 'PASS';
        public function assertContinuable(\PDO $db, array $queue): void {
            if (($queue['ID'] ?? null) !== '4') {
                throw SifException::conflict('Only fixture queue 4 can be continued');
            }
            if (self::$outcome === 'INVALID') {
                throw SifException::conflict('Invalid terminal proof');
            }
            if (self::$outcome === 'INFRASTRUCTURE') {
                throw SifException::unavailable('Evidence backend unavailable');
            }
        }
    }
}
namespace {
    require dirname(__DIR__) . '/src/autoload.php';
    use Prisma\Sif\Repository\FiscalQueueSchedulingHead;
    use Prisma\Sif\Service\AeatDefinitiveRejectionContinuationProof;
    use Prisma\Sif\Service\AeatQueueOperationalAlerts;

    final class AeatContinuationStatement extends \PDOStatement {
        private array $params = [];
        private int $offset = 0;
        public function __construct(private string $sql, private array $rows) {}
        public function execute(?array $params = null): bool {
            $this->params = $params ?? [];
            return true;
        }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT,
            int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
            if (str_contains($this->sql, 'SELECT DISTINCT ACTION')) return false;
            if (str_contains($this->sql, "FROM fiscal_queue WHERE STATUS <> 'SENT'")) {
                $after = $this->params[0] ?? 0;
                foreach ($this->rows as $row) {
                    if ((int) $row['ID'] > (int) $after && $row['STATUS'] !== 'SENT') return $row;
                }
            }
            return false;
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
            if (str_contains($this->sql, 'SELECT DISTINCT ACTION')) return [];
            if (str_contains($this->sql, "STATUS = 'DEAD_LETTER'")) {
                return array_values(array_filter($this->rows, static fn($v) =>
                    ($v['STATUS'] ?? null) === 'DEAD_LETTER'));
            }
            return [];
        }
    }
    final class AeatContinuationPdo extends \PDO {
        public array $sql = [];
        public function __construct(public array $rows) {}
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            if (!preg_match('/^\\s*SELECT\\b/i', $query)) throw new \LogicException('Read only');
            $this->sql[] = $query;
            return new AeatContinuationStatement($query, $this->rows);
        }
        public function query(string $query, ?int $fetchMode = null,
            mixed ...$fetchModeArgs): \PDOStatement|false {
            if (!preg_match('/^\\s*SELECT\\b/i', $query)) throw new \LogicException('Read only');
            $this->sql[] = $query;
            $s = new AeatContinuationStatement($query, $this->rows);
            $s->execute();
            return $s;
        }
    }
    $old = [];
    foreach (['SIF_ENV','SIF_AEAT_MODE','SIF_AEAT_VERIFIED_REJECTION_CONTINUE_ENABLED',
        'SIF_UC030_HEAD_REVIEW_ENABLED'] as $name) {
        $old[$name] = getenv($name);
    }
    try {
        putenv('SIF_ENV=development');
        putenv('SIF_AEAT_MODE=test');
        putenv('SIF_UC030_HEAD_REVIEW_ENABLED=0');
        $rows = [
            ['ID' => '4','STATUS' => 'DEAD_LETTER','ATTEMPTS' => '1',
                'IS_DUE' => 1,'LOCKED_AT' => null,'NEXT_RETRY_AT' => null],
            ['ID' => '5','STATUS' => 'PENDING','ATTEMPTS' => '0',
                'IS_DUE' => 1,'LOCKED_AT' => null,'NEXT_RETRY_AT' => null],
            ['ID' => '6','STATUS' => 'PENDING','ATTEMPTS' => '0',
                'IS_DUE' => 1,'LOCKED_AT' => null,'NEXT_RETRY_AT' => null],
        ];
        $db = new AeatContinuationPdo($rows);
        $passed = 0;
        putenv('SIF_AEAT_VERIFIED_REJECTION_CONTINUE_ENABLED=0');
        $scheduler = new FiscalQueueSchedulingHead();
        if (($scheduler->next($db)['ID'] ?? null) !== '4'
            || $scheduler->terminalCounts($db) !==
                ['total' => 1, 'resolved' => 0, 'unresolved' => 1]) {
            throw new \RuntimeException('Disabled continuation must preserve legacy FIFO');
        }
        $passed++;
        putenv('SIF_AEAT_VERIFIED_REJECTION_CONTINUE_ENABLED=1');
        AeatDefinitiveRejectionContinuationProof::$outcome = 'PASS';
        $scheduler = new FiscalQueueSchedulingHead();
        if (($scheduler->next($db)['ID'] ?? null) !== '5') {
            throw new \RuntimeException('Verified rejection must permit next due invoice');
        }
        $metrics = $scheduler->terminalCounts($db);
        if ($metrics !== [
            'total' => 1, 'resolved' => 0, 'unresolved' => 1,
            'continued' => 1, 'blocked' => 0
        ]) throw new \RuntimeException('Continuation must not resolve fiscal incident');
        $passed++;
        $baseMetrics = [
            'counts' => ['PENDING' => 2,'PROCESSING'=>0,'RETRY'=>0,
                'REVIEW'=>0,'SENT'=>0,'DEAD_LETTER'=>1],
            'head' => ['queue_id'=>5,'status'=>'PENDING','attempts'=>0,
                'next_retry_at'=>null,'locked_at'=>null],
            'due'=>2,'stale_locks'=>0,'flow_control_hold'=>false,
            'resolved_terminal'=>0,'unresolved_dead_letter'=>1,
            'continued_terminal'=>1,'blocked_terminal'=>0,
        ];
        if ((new AeatQueueOperationalAlerts())->evaluate($baseMetrics, 1, 100, 3) !== []) {
            throw new \RuntimeException('Continued incident must not block preflight');
        }
        $passed++;
        AeatDefinitiveRejectionContinuationProof::$outcome = 'INVALID';
        $scheduler = new FiscalQueueSchedulingHead();
        if (($scheduler->next($db)['ID'] ?? null) !== '4'
            || $scheduler->terminalCounts($db)['blocked'] !== 1) {
            throw new \RuntimeException('Invalid proof must keep original head');
        }
        $passed++;
        $blockedMetrics = $baseMetrics;
        $blockedMetrics['continued_terminal'] = 0;
        $blockedMetrics['blocked_terminal'] = 1;
        $blockedMetrics['head']['queue_id'] = 4;
        $blockedMetrics['head']['status'] = 'DEAD_LETTER';
        if ((new AeatQueueOperationalAlerts())->evaluate($blockedMetrics, 1, 100, 3)
            !== ['DEAD_LETTER_THRESHOLD']) {
            throw new \RuntimeException('Unproven rejection must alert');
        }
        $passed++;
        $incoherent = $baseMetrics;
        $incoherent['blocked_terminal'] = 1;
        try {
            (new AeatQueueOperationalAlerts())->evaluate($incoherent);
            throw new \RuntimeException('Incoherent terminal counts accepted');
        } catch (\InvalidArgumentException) {}
        $passed++;
        AeatDefinitiveRejectionContinuationProof::$outcome = 'INFRASTRUCTURE';
        try {
            (new FiscalQueueSchedulingHead())->next($db);
            throw new \RuntimeException('Infrastructure fault was hidden');
        } catch (\Prisma\Sif\Exception\SifException $err) {
            if ($err->getCode() === 409) throw $err;
        }
        $passed++;
        echo "AEAT definitive rejection continuation: {$passed} PASS / 0 FAIL; NO DB or SOAP\n";
    } finally {
        foreach ($old as $name => $value) {
            $value === false ? putenv($name) : putenv($name . '=' . $value);
        }
    }
}
