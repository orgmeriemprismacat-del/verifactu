<?php

declare(strict_types=1);

/**
 * The REAL NovicePromotionGrantReconciler against scripted PDO and a
 * deliberately inert grant double. No DB, entitlement, SMTP or HTTP effects.
 * Run with php (PDO enabled); never with php -n.
 */
namespace Prisma\Sif\Service {
    final class NovicePromotionGrantService
    {
        public int $calls = 0;
        public function issueForOperation(\PDO $db, string $uuid): array
        {
            ++$this->calls;
            return ['idempotency_reused' => false];
        }
    }
}

namespace {
    require __DIR__ . '/../src/autoload.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\NovicePromotionGrantReconciler;
    use Prisma\Sif\Service\NovicePromotionGrantService;

    final class Uc111GrantCandidateStatement extends PDOStatement
    {
        public function __construct(private array $rows, private string $sqlState = '00000') {}
        public function errorCode(): ?string { return $this->sqlState; }
        public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
        {
            return $param === 1 && $type === PDO::PARAM_INT && is_int($value);
        }
        public function execute(?array $params = null): bool { return true; }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if ($mode !== PDO::FETCH_COLUMN) throw new RuntimeException('Invalid read mode');
            return $this->rows;
        }
    }
    final class Uc111GrantCandidateDb extends PDO
    {
        public int $queries = 0;
        public function __construct(private array $rows, private string $sqlState = '00000') {}
        public function inTransaction(): bool { return false; }
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            ++$this->queries;
            if (!str_contains($query, "validation.DISCOUNT_TYPE = 'NOVICE_TEACHER'")
                || !str_contains($query, "invoice.ESTAT_COBRAMENT = 'PAID'")) {
                throw new RuntimeException('Candidate SELECT contract changed');
            }
            return new Uc111GrantCandidateStatement($this->rows, $this->sqlState);
        }
    }

    $passed = 0;
    $check = static function (bool $ok, string $label) use (&$passed): void {
        if (!$ok) throw new RuntimeException('FAIL: ' . $label);
        ++$passed;
    };
    $uuidA = 'a1111111-1111-4111-a111-111111111111';
    $uuidB = '22222222-2222-4222-8222-222222222222';
    $method = new ReflectionMethod(NovicePromotionGrantReconciler::class, 'requireCandidateRows');
    $check($method->invoke(null, [], 2) === [], 'empty valid rowset');
    $check($method->invoke(null, [$uuidA, $uuidB], 2) === [$uuidA, $uuidB], 'two unique canonical operations');
    foreach ([
        [[$uuidA, $uuidA], 409],
        [[strtoupper($uuidA)], 409],
        [['not-a-uuid'], 409],
        [[null], 409],
        [[1], 409],
        [[false], 409],
        [['11111111-1111-1111-8111-111111111111'], 409],
        [['11111111-1111-4111-7111-111111111111'], 409],
        [["{$uuidA} "], 409],
        [[0 => $uuidA, 2 => $uuidB], 503],
        [[$uuidA, $uuidB, $uuidA], 503],
        [false, 503],
        [null, 503],
        ['unexpected', 503],
    ] as $i => [$rows, $expectedCode]) {
        try {
            $method->invoke(null, $rows, 2);
            throw new LogicException('Bad candidates accepted: ' . $i);
        } catch (SifException $error) {
            $check($error->getCode() === $expectedCode, 'reject malformed source ' . $i);
        }
    }
    foreach ([[$uuidA,$uuidA], [strtoupper($uuidA)], [null], [$uuidA,$uuidB,$uuidA]] as $i => $rows) {
        $grant = new NovicePromotionGrantService();
        $db = new Uc111GrantCandidateDb($rows);
        try {
            (new NovicePromotionGrantReconciler($grant))->run($db, 2);
            throw new LogicException('Issued for untrusted source ' . $i);
        } catch (SifException $error) {
            $check(in_array($error->getCode(), [409,503], true), 'real runner denied ' . $i);
            $check($grant->calls === 0 && $db->queries === 1, 'no grant before complete preflight ' . $i);
        }
    }
    // PDO ERRMODE_SILENT: a plausible [] or UUID list plus SQLSTATE
    // HY000 or a SQL warning must never be processed as success/IDLE.
    foreach ([[], [$uuidA], [$uuidA, $uuidB]] as $i => $candidateRows) {
        foreach (['HY000', '01000'] as $sqlState) {
            $grant = new NovicePromotionGrantService();
            $db = new Uc111GrantCandidateDb($candidateRows, $sqlState);
            try {
                (new NovicePromotionGrantReconciler($grant))->run($db, 2);
                throw new LogicException('Silent fetch error accepted: ' . $i . '/' . $sqlState);
            } catch (SifException $error) {
                $check($error->getCode() === 503, 'silent PDO error rejected ' . $i . '/' . $sqlState);
                $check($grant->calls === 0 && $db->queries === 1,
                    'no rights issued on untrusted fetch ' . $i . '/' . $sqlState);
            }
        }
    }
    $grant = new NovicePromotionGrantService();
    $result = (new NovicePromotionGrantReconciler($grant))->run(new Uc111GrantCandidateDb([$uuidA,$uuidB]), 2);
    $check($result['candidates'] === 2 && $result['issued'] === 2 && $result['errors'] === 0
        && $grant->calls === 2, 'valid rowset reaches inert grant double once per operation');
    echo "UC111 grant candidate preflight: {$passed} PASS / 0 FAIL; no DB/SMTP/entitlement.\n";
}
