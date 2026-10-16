<?php

declare(strict_types=1);

// No real DB, mail or HTTP. CAS/rollback contract for the canonical WEB writer.
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocSecretaryLegacyWriter;

final class SecretarySpyPdo extends PDO
{
    public bool $transaction = false;
    public array $sql = [];
    public array $row;
    public string $engine = 'InnoDB';
    public bool $loseUpdate = false;
    public array $rows = [];
    private array $backup = [];

    public function __construct(string $model = 'AFFILIATE_DISCOUNT')
    {
        $this->row = [
            'ID' => 101, 'TIPUS_DESC' => 4, 'VALID_DESC' => 0,
            'USOC_PAYMENT_MODEL' => $model,
            'ENTITAT' => $model === 'ENTITY_FINANCING' ? 'USOC' : '',
            'NOM' => 'Persona', 'COGNOMS' => 'Exemple',
            'CURS' => 'UC019', 'MES' => '10', 'IDPAG' => 202,
            'INSC CURS' => '0', 'TIPUS_INSC' => null,
        ];
    }

    public function beginTransaction(): bool
    {
        if ($this->transaction) throw new RuntimeException('Nested transaction');
        $this->backup = $this->row;
        $this->transaction = true;
        return true;
    }
    public function inTransaction(): bool { return $this->transaction; }
    public function commit(): bool
    {
        $this->transaction = false;
        return true;
    }
    public function rollBack(): bool
    {
        $this->row = $this->backup;
        $this->transaction = false;
        return true;
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->sql[] = $query;
        if (!str_contains($query, 'information_schema.TABLES')) throw new RuntimeException('Unexpected SQL');
        return new SecretarySpyStatement($this, 'engine');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        if (str_starts_with($query, 'SELECT ID, TIPUS_DESC')) return new SecretarySpyStatement($this, 'select');
        if (str_starts_with($query, 'UPDATE inscripcions')) return new SecretarySpyStatement($this, 'update');
        throw new RuntimeException('Unexpected SQL');
    }
}
final class SecretarySpyStatement extends PDOStatement
{
    private int $changed = 0;
    public function __construct(private SecretarySpyPdo $db, private string $kind) {}
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->kind === 'engine' ? $this->db->engine : false;
    }
    public function execute(?array $params = null): bool
    {
        if ($this->kind === 'update') {
            [$desired, $id, $model] = $params ?? [];
            if (!$this->db->loseUpdate && $id === 101
                && $this->db->row['TIPUS_DESC'] === 4
                && $this->db->row['VALID_DESC'] === 0
                && $this->db->row['USOC_PAYMENT_MODEL'] === $model) {
                $this->db->row['VALID_DESC'] = $desired;
                $this->changed = 1;
            }
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows ?: [$this->db->row];
    }
    public function rowCount(): int { return $this->changed; }
}

$pass = 0;
$expect = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    ++$pass;
};
$reject = static function (callable $test, int $code, string $name) use ($expect): void {
    try {
        $test();
    } catch (SifException $exception) {
        $expect($exception->getCode() === $code, $name);
        return;
    }
    throw new RuntimeException('Accepted invalid secretary action ' . $name);
};
$writer = new UsocSecretaryLegacyWriter();

$aff = new SecretarySpyPdo();
$expect($writer->inspect($aff, 101)['payment_model'] === 'AFFILIATE_DISCOUNT', 'affiliate preview');
$expect(count($aff->sql) === 1, 'preview only SELECT');
$approved = $writer->apply($aff, 101, 1);
$expect($approved['valid_desc'] === 1 && $aff->row['VALID_DESC'] === 1, 'approve WEB');
$expect(!$aff->inTransaction(), 'commit close');
$before = count(array_filter($aff->sql, static fn ($sql): bool => str_starts_with($sql, 'UPDATE ')));
$writer->apply($aff, 101, 1);
$after = count(array_filter($aff->sql, static fn ($sql): bool => str_starts_with($sql, 'UPDATE ')));
$expect($before === $after, 'idempotent replay no rewrite');
$reject(static fn () => $writer->apply($aff, 101, 2), 409, 'opposite decision blocked');
$expect(!$aff->inTransaction(), 'rollback conflict');

$funded = new SecretarySpyPdo('ENTITY_FINANCING');
$approvedFunded = $writer->apply($funded, 101, 1);
$expect($approvedFunded['valid_desc'] === 1, 'approve financed WEB');
$expect($funded->row['USOC_PAYMENT_MODEL'] === 'ENTITY_FINANCING'
    && $funded->row['TIPUS_DESC'] === 4, 'approval preserves commercial contract');
$funded->row['VALID_DESC'] = 0;
$funded->row['ENTITAT'] = '';
$reject(static fn () => $writer->apply($funded, 101, 1), 409, 'unproven entity blocked');

$unset = new SecretarySpyPdo();
$unset->row['USOC_PAYMENT_MODEL'] = null;
$reject(static fn () => $writer->inspect($unset, 101), 409, 'unclassified rejected');
$regular = new SecretarySpyPdo();
$regular->row['TIPUS_DESC'] = 1;
$reject(static fn () => $writer->apply($regular, 101, 1), 409, 'other discount category not mutated');
$multiple = new SecretarySpyPdo();
$multiple->rows = [$multiple->row, $multiple->row];
$reject(static fn () => $writer->inspect($multiple, 101), 409, 'duplicate rows rejected');

$myisam = new SecretarySpyPdo();
$myisam->engine = 'MyISAM';
$reject(static fn () => $writer->assertTransactionalWeb($myisam), 409, 'MyISAM denied');
$expect(!$myisam->inTransaction(), 'not entered WEB transaction');

$race = new SecretarySpyPdo();
$race->loseUpdate = true;
$reject(static fn () => $writer->apply($race, 101, 1), 409, 'lost CAS rejected');
$expect(!$race->inTransaction() && $race->row['VALID_DESC'] === 0, 'race rollback');

$reject(static fn () => $writer->apply(new SecretarySpyPdo(), 101, 0), 422, 'invalid action rejected');
$reject(static fn () => $writer->inspect(new SecretarySpyPdo(), 0), 422, 'invalid identity rejected');
foreach (['D', '2'] as $inactive) {
    $db = new SecretarySpyPdo();$db->row['INSC CURS'] = $inactive;
    $reject(static fn () => $writer->apply($db, 101, 1), 409, 'inactive enrollment rejected');
    $expect($db->row['VALID_DESC'] === 0 && !$db->inTransaction(), 'inactive source unchanged');
}
$db = new SecretarySpyPdo();$db->row['TIPUS_INSC'] = 'T';
$reject(static fn () => $writer->apply($db, 101, 1), 409, 'TALLER cannot enter USOC course validation');
foreach (array_merge($aff->sql, $funded->sql, $race->sql) as $query) {
    $expect(!str_contains($query, 'factura') && !str_contains($query, 'notification_outbox'), 'no fiscal/mail write');
}
echo "UC019 secretary CAS: {$pass} PASS / 0 FAIL\n";
