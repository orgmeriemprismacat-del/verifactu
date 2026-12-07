<?php

declare(strict_types=1);

/**
 * Offline academic-data continuity witnesses. Never proves real person
 * identity or fiscal approval. php -n web/tests/uc111_jasom_enrollment_facts_fake_mysqli.php
 */
if (class_exists('mysqli', false)) {
    fwrite(STDERR, "Requires php -n\n"); exit(2);
}
final class FactsStmt
{
    public int $num_rows;
    public bool $closed = false;
    private array $refs = [];
    private int $cursor = 0;
    public array $parameters = [];
    public function __construct(private array $plan)
    {
        $this->num_rows = count($plan['rows'] ?? []);
    }
    public function bind_param(string $signature, &...$values): bool
    {
        $this->parameters = ['signature'=>$signature,'values'=>$values];
        return ($this->plan['bind_ok'] ?? true);
    }
    public function execute(): bool { return ($this->plan['execute_ok'] ?? true); }
    public function store_result(): bool { return ($this->plan['store_ok'] ?? true); }
    public function bind_result(&...$references): bool
    {
        foreach ($references as &$item) $this->refs[] = &$item;
        return ($this->plan['result_ok'] ?? true);
    }
    public function fetch(): ?bool
    {
        if (($this->plan['fetch_error'] ?? false) === true) return false;
        if (!isset($this->plan['rows'][$this->cursor])) return null;
        foreach ($this->plan['rows'][$this->cursor++] as $i=>$value)
            $this->refs[$i] = $value;
        return true;
    }
    public function close(): void { $this->closed=true; }
}
// A conditional declaration is registered at runtime. An unconditional fake
// is already visible to class_exists() above and makes this runner always exit.
if (!class_exists('mysqli', false)) {
class mysqli
{
    public array $sql = [];
    public array $statements = [];
    public function __construct(private array $plan) {}
    public function prepare(string $sql): FactsStmt|false
    {
        $this->sql[]=$sql;
        if (($this->plan['prepare_ok'] ?? true) === false) return false;
        return $this->statements[] = new FactsStmt($this->plan);
    }
}
}
require dirname(__DIR__) . '/app/inc/Uc111JasomEnrollmentFacts.php';
$passes=0;
function yes(bool $ok,string $label):void
{
    global $passes;
    if (!$ok) throw new RuntimeException("FAIL ".$label);
    $passes++;
}
function denied(callable $fn,string $label):void
{
    global $passes;
    try { $fn(); }
    catch (RuntimeException $ex) {
        if ($ex->getMessage() !== 'UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED'
            || $ex->getCode() !== 503) throw $ex;
        $passes++;
        return;
    }
    throw new RuntimeException("Accepted ".$label);
}
$row = [
    'ID'=>77, 'IDPAG'=>90, 'CURS'=>'JASOM',
    'ANY'=>2026,'MES'=>'10','USUARI'=>'56788',
    'DNI'=>'X1234567','NOM'=>'Àlex','COGNOMS'=>'Costa',
    'A_PAGAR'=>'90.00','TIPUS_DESC'=>1,'VALID_DESC'=>1,'VALIDAT'=>0,
    'ENROLLMENT_STATUS'=>0,
];
$fields = [
    'ID','IDPAG','CURS','ANY','MES','USUARI','DNI','NOM',
    'COGNOMS','A_PAGAR','TIPUS_DESC','VALID_DESC','VALIDAT','ENROLLMENT_STATUS',
];
$asDb = static fn(array $data):array => array_map(static fn(string $key):mixed=>$data[$key],$fields);
$base=Uc111JasomEnrollmentFacts::fromRow($row,77);
yes($base['idpag']===90,'IDPAG');
yes(preg_match('/^[a-f0-9]{64}$/D',$base['sha256'])===1,'digest');
yes(!str_contains(json_encode($base,JSON_THROW_ON_ERROR),'X1234567'),'no original DNI output');
yes(!str_contains(json_encode($base,JSON_THROW_ON_ERROR),'Àlex'),'no original name output');
yes($base===Uc111JasomEnrollmentFacts::fromRow($row,77),'stable signature');
yes($base===Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['ID'=>'77','IDPAG'=>'90','ANY'=>'2026']),77),'consistent MySQL numeric types');
yes($base===Uc111JasomEnrollmentFacts::fromRow(array_replace($row,[
    'USUARI'=>56788,'TIPUS_DESC'=>'1','VALID_DESC'=>'1','VALIDAT'=>'0','ENROLLMENT_STATUS'=>'0',
]),77),'numeric/string MySQL type parity');
yes(Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['VALID_DESC'=>2]),77)['sha256']!==$base['sha256'],
    'genuine denied-discount state preserved as source witness');
yes(Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['MES'=>'A']),77)['sha256']!==$base['sha256'],
    'original two-character edition may be alpha');
yes(Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['NOM'=>str_repeat('É',50)]),77)['sha256']!==$base['sha256'],
    'UTF-8 VARCHAR char length without requiring mbstring');
foreach([0,'0',2147483647,'2147483647'] as $account) {
    $facts=Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['USUARI'=>$account]),77);
    yes($facts['idpag']===90&&$facts['sha256']!==$base['sha256'],'UC087 zero/bounded account is continuity only');
}
yes(Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['USUARI'=>0]),77)
    ===Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['USUARI'=>'0']),77),'zero int/string parity');

foreach ([
    ['DNI'=>'X1234568'],['NOM'=>'Alex'],['COGNOMS'=>'Pérez'],
    ['USUARI'=>'56789'],['A_PAGAR'=>'90.01'],
    ['TIPUS_DESC'=>0],['VALID_DESC'=>0],['MES'=>'11'],
    ['ANY'=>2027],['ENROLLMENT_STATUS'=>1],
] as $delta) {
    $changed=Uc111JasomEnrollmentFacts::fromRow(array_replace($row,$delta),77);
    yes($changed['sha256']!==$base['sha256'],'witness detects academic change');
}
foreach ([
    ['ID'=>78],['ID'=>'077'],['IDPAG'=>0],['IDPAG'=>'090'],
    ['IDPAG'=>90.0],['CURS'=>'CURS'],['VALIDAT'=>1],
    ['VALIDAT'=>2],['VALID_DESC'=>null],['ANY'=>0],
    ['MES'=>''],['MES'=>'   '],['MES'=>'123'],
    ['USUARI'=>null],['USUARI'=>-1],['USUARI'=>'2147483648'],['USUARI'=>'056788'],
    ['USUARI'=>'abc'],['USUARI'=>56788.0],['DNI'=>''],['DNI'=>str_repeat('X',11)],
    ['NOM'=>'  '],['COGNOMS'=>null],['A_PAGAR'=>'90.001'],
    ['A_PAGAR'=>'9e1'],['A_PAGAR'=>90.0],['A_PAGAR'=>'999999999.00'],
    ['TIPUS_DESC'=>null],['TIPUS_DESC'=>'01'],['TIPUS_DESC'=>'1e1'],
    ['TIPUS_DESC'=>true],['TIPUS_DESC'=>100],['TIPUS_DESC'=>-1],
    ['VALID_DESC'=>3],['VALID_DESC'=>false],
    ['ENROLLMENT_STATUS'=>null],['ENROLLMENT_STATUS'=>false],['ENROLLMENT_STATUS'=>2],
    ['NOM'=>str_repeat('É',51)],['COGNOMS'=>str_repeat('É',51)],
] as $delta) {
    denied(static fn()=>Uc111JasomEnrollmentFacts::fromRow(array_replace($row,$delta),77),'invalid academic source');
}
denied(static fn()=>Uc111JasomEnrollmentFacts::fromRow(array_replace($row,['EXTRA'=>'x']),77),'extra data');
denied(static fn()=>Uc111JasomEnrollmentFacts::fromRow(array_diff_key($row,['DNI'=>true]),77),'missing data');
denied(static fn()=>Uc111JasomEnrollmentFacts::fromRow($row,0),'wrong ID');
$db=new mysqli(['rows'=>[$asDb($row)]]);
yes(Uc111JasomEnrollmentFacts::witness($db,77)===$base,'actual SQL reader agrees');
yes(count($db->sql)===1 && str_contains($db->sql[0],'JOIN recent_titulat')
    && str_contains($db->sql[0],'WHERE i.ID=? LIMIT 2'),'source query scoped');
yes($db->statements[0]->parameters['signature']==='i'
    && $db->statements[0]->parameters['values']===[77],'bound exact enrollment');
yes($db->statements[0]->closed===true,'statement always closed');
foreach ([
    ['rows'=>[]],['rows'=>[$asDb($row),$asDb($row)]],
    ['rows'=>[$asDb(array_replace($row,['VALIDAT'=>1]))]],
    ['prepare_ok'=>false],['execute_ok'=>false],['store_ok'=>false],
    ['bind_ok'=>false],['result_ok'=>false],['fetch_error'=>true],
] as $plan) {
    $x=new mysqli($plan);
    denied(static fn()=>Uc111JasomEnrollmentFacts::witness($x,77),'bad database evidence');
    if ($x->statements !== []) yes($x->statements[0]->closed,'failure closes query');
}
echo "UC111 academic-source continuity: {$passes} PASS / 0 FAIL; no real DB or fiscal identity.\n";
