<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\UsocSecretaryLegacyWriter;
use Prisma\Sif\Exception\SifException;
final class Uc019QueuePdo extends PDO
{
    public array $rows = [];
    public array $params = [];
    public string $sql = '';
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT ')) throw new RuntimeException('Queue attempted write');
        $this->sql = $query;
        return new Uc019QueueStmt($this);
    }
}
final class Uc019QueueStmt extends PDOStatement
{
    public function __construct(private Uc019QueuePdo $db) {}
    public function execute(?array $params = null): bool { $this->db->params = $params; return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->db->rows; }
}
$passed = 0;
$assert = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$db = new Uc019QueuePdo();$writer = new UsocSecretaryLegacyWriter();
$result = $writer->pending($db);
$assert($result === ['entries' => [], 'has_more' => false, 'next_after_id' => 0], 'empty queue');
foreach (range(101, 126) as $id) $db->rows[] = ['ID' => (string) $id, 'NOM' => 'Prova', 'COGNOMS' => 'Persona',
    'CURS' => 'EX', 'MES' => '10', 'USOC_PAYMENT_MODEL' => $id % 2 ? 'AFFILIATE_DISCOUNT' : 'ENTITY_FINANCING',
    'CORREU' => 'never-return@example.test'];
$result = $writer->pending($db, 100);
$assert(count($result['entries']) === 25 && $result['has_more'] && $result['next_after_id'] === 125, 'bounded pagination');
$assert($db->params === [100], 'bound cursor');
$assert(!str_contains(json_encode($result), 'never-return'), 'no contact data in result');
$assert(str_contains($db->sql, 'LIMIT 26') && str_contains($db->sql, 'VALID_DESC = 0')
    && str_contains($db->sql, 'TIPUS_DESC = 4') && str_contains($db->sql, "TIPUS_INSC <> 'T'"), 'pending USOC scope');
foreach ([['ID' => '100'], ['ID' => 'bad'], ['USOC_PAYMENT_MODEL' => 'OTHER']] as $bad) {
    $db->rows = [array_replace($db->rows[0], $bad)];
    try { $writer->pending($db, 100); throw new RuntimeException('Invalid queue row accepted'); }
    catch (SifException $error) { $assert($error->getCode() === 409, 'invalid queue source'); }
}
try { $writer->pending($db, -1); throw new RuntimeException('Invalid cursor accepted'); }
catch (SifException $error) { $assert($error->getCode() === 422, 'negative cursor'); }
echo "UC019 pending queue: {$passed} PASS / 0 FAIL (PDO fixture)\n";
