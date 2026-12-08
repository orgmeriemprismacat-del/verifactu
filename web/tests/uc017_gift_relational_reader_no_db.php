<?php
declare(strict_types=1);
// Run with php -n (no native mysqli). Exercises the actual production reader
// against a statement double; no SQL server, network or payment is used.
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Run this isolated fixture with php -n.\n");
    exit(2);
}
class mysqli {
    public ?GiftReaderStatementDouble $statement = null;
    public function __construct(private array $rows, private string $failure = '') {}
    public function prepare(string $sql): GiftReaderStatementDouble|false {
        if ($this->failure === 'prepare') return false;
        if (!preg_match('/SELECT\s+(.*?)\s+FROM regal WHERE ID = \? LIMIT 2/s', $sql, $m)) throw new LogicException('unexpected SQL');
        $columns = array_map('trim', explode(',', $m[1]));
        return $this->statement = new GiftReaderStatementDouble($columns, $this->rows, $this->failure);
    }
}
final class GiftReaderStatementDouble {
    public int $num_rows;
    public bool $closed = false;
    private array $refs = [];
    public function __construct(private array $columns, private array $rows, private string $failure) { $this->num_rows = count($rows); }
    public function bind_param(string $type, mixed &$id): bool { return $type === 'i' && $id === 42 && $this->failure !== 'bind'; }
    public function execute(): bool { return $this->failure !== 'execute'; }
    public function store_result(): bool { return $this->failure !== 'store'; }
    public function bind_result(mixed &...$refs): bool {
        if (count($refs) !== count($this->columns)) throw new LogicException('column/binding mismatch');
        $this->refs = &$refs;
        return $this->failure !== 'result';
    }
    public function fetch(): bool {
        if ($this->failure === 'fetch') return false;
        foreach ($this->columns as $i => $column) {
            if (!array_key_exists($column, $this->rows[0])) throw new LogicException('unknown column '.$column);
            $this->refs[$i] = $this->rows[0][$column];
        }
        return true;
    }
    public function close(): void { $this->closed = true; }
}
require getenv('UC017_READER_FIXTURE_PATH') ?: dirname(__DIR__).'/app/inc/GiftBillingScopeReader.php';
$n = 0;
function check(bool $ok): void { global $n; if (!$ok) throw new LogicException('assertion '.($n+1)); ++$n; }
function reject(callable $fn, string $expected): void {
    try { $fn(); } catch (RuntimeException|InvalidArgumentException $e) { check($e->getMessage() === $expected); return; }
    throw new LogicException('expected rejection '.$expected);
}
$row = ['ID'=>42,'IMPORT'=>'150.00','CODI'=>'QA-GIFT','NOM_CURS'=>'Curs QA','NOMC'=>'Comprador QA',
    'NIFC'=>'12345678Z','MAILC'=>'qa@example.invalid','ADRECAC'=>'Carrer 1','POBLEC'=>'Badalona','CPC'=>'08911',
    'FACT_REL'=>null,'PAIS_DOMICILI'=>'ES','PROVINCIAC'=>'Barcelona',
    'TIPUS_DOCUMENT_COMPRADOR'=>'DNI','PAIS_EMISSOR_DOCUMENT_COMPRADOR'=>'ES'];
$db = new mysqli([$row]);
$out = GiftBillingScopeReader::read($db,42);
check($db->statement->closed);
check($out['buyer_address_declared'] === true && GiftBillingScopeReader::supportsDirectBuyerDocument($out['buyer_document']));
check($out['billing'] === ['name'=>'Comprador QA','nif'=>'12345678Z','address'=>'Carrer 1','cp'=>'08911',
    'city'=>'Badalona','province'=>'Barcelona','country'=>'ES','email'=>'qa@example.invalid']);
check($out['gift_scope'] === ['gift_id'=>42,'amount'=>'150.00','code_sha256'=>hash('sha256','QA-GIFT')]);
$old = array_replace($row,['PAIS_DOMICILI'=>null,'PROVINCIAC'=>null,
    'TIPUS_DOCUMENT_COMPRADOR'=>null,'PAIS_EMISSOR_DOCUMENT_COMPRADOR'=>null]);
$out = GiftBillingScopeReader::read(new mysqli([$old]),42);
check(!$out['buyer_address_declared'] && !GiftBillingScopeReader::supportsDirectBuyerDocument($out['buyer_document']));
check($out['billing']['country'] === '' && $out['billing']['province'] === '' && !isset($out['billing']['id_type']));
$foreign = array_replace($row,['NIFC'=>'AB/123','PAIS_DOMICILI'=>'FR','PROVINCIAC'=>'',
    'TIPUS_DOCUMENT_COMPRADOR'=>'PASSAPORT','PAIS_EMISSOR_DOCUMENT_COMPRADOR'=>'FR']);
$out = GiftBillingScopeReader::read(new mysqli([$foreign]),42);
check($out['buyer_address_declared'] && !GiftBillingScopeReader::supportsDirectBuyerDocument($out['buyer_document']));
check(!isset($out['billing']['id_type'],$out['billing']['id_country']));
$out = GiftBillingScopeReader::read(new mysqli([array_replace($foreign,['PAIS_DOMICILI'=>'ES','PROVINCIAC'=>'Barcelona'])]),42);
check(!GiftBillingScopeReader::supportsDirectBuyerDocument($out['buyer_document']) && !isset($out['billing']['id_type']));
foreach (['prepare','bind','execute','store','result','fetch'] as $failure) {
    $db = new mysqli([$row],$failure);
    reject(fn()=>GiftBillingScopeReader::read($db,42),'GIFT_CHECKOUT_QUERY_UNAVAILABLE');
    if ($failure !== 'prepare') check($db->statement->closed);
}
foreach ([[],[$row,$row]] as $rows) {
    $db = new mysqli($rows);
    reject(fn()=>GiftBillingScopeReader::read($db,42),'GIFT_NOT_FOUND_OR_DUPLICATED');
    check($db->statement->closed);
}
foreach ([['FACT_REL'=>17],['ID'=>43],['CODI'=>'']] as $delta) {
    reject(fn()=>GiftBillingScopeReader::read(new mysqli([array_replace($row,$delta)]),42),'GIFT_ALREADY_ISSUED_OR_INVALID');
}
reject(fn()=>GiftBillingScopeReader::read(new mysqli([array_replace($row,['IMPORT'=>'0.00'])]),42),'GIFT_AMOUNT_ZERO');
$out = GiftBillingScopeReader::read(new mysqli([array_replace($row,['PROVINCIAC'=>null])]),42);
check(!$out['buyer_address_declared']);
$out = GiftBillingScopeReader::read(new mysqli([array_replace($row,['PROVINCIAC'=>''])]),42);
check($out['billing']['province'] === '' && !isset($out['billing']['id_type']));
echo "$n assertions PASS (production reader, mysqli double, no DB)\n";
