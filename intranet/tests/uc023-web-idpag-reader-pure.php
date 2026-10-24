<?php
declare(strict_types=1);

// Pure read-only WEB enrollment IDPAG fixture; no actual mysqli.
require dirname(__DIR__) . '/Uc023WebEnrollmentIdpagReader.php';

final class Uc023IdpagStmt
{
    public int $num_rows;
    private mixed $outId = null;
    private mixed $outIdpag = null;
    public function __construct(private array $rows) { $this->num_rows=count($rows); }
    public function bind_param(string $type, mixed &$id): bool {
        return $type === 'i' && is_int($id) && $id > 0;
    }
    public function execute(): bool {return true;}
    public function store_result(): bool {return true;}
    public function bind_result(mixed &$id, mixed &$idpag): bool {
        $this->outId = &$id; $this->outIdpag = &$idpag; return true;
    }
    public function fetch(): ?bool {
        if ($this->num_rows !== 1) return null;
        $this->outId = $this->rows[0][0];
        $this->outIdpag = $this->rows[0][1];
        return true;
    }
}
final class Uc023IdpagDb
{
    public array $sql=[];
    public function __construct(private array $rows) {}
    public function prepare(string $sql): Uc023IdpagStmt {
        if (preg_match('/^SELECT ID, IDPAG FROM inscripcions WHERE ID = \\? LIMIT 2$/D', $sql) !== 1)
            throw new RuntimeException('Not an exact SELECT-only WEB lookup');
        $this->sql[]=$sql;
        return new Uc023IdpagStmt($this->rows);
    }
}
$reader = new Uc023WebEnrollmentIdpagReader();
$db=new Uc023IdpagDb([[17,90]]);
$result=$reader->lookup($db,17);
if ($result !== ['id_insc'=>17,'idpag'=>90,
  'origin'=>'WEB_ENROLLMENT_READ_ONLY','payment_authorized'=>false]) {
    throw new RuntimeException('WEB IDPAG reader returned untrusted identity');
}
foreach ([
    [[],409],
    [[[17,90],[17,90]],409],
    [[[18,90]],409],
    [[[17,0]],422],
] as [$rows,$status]) {
    try {
        $reader->lookup(new Uc023IdpagDb($rows),17);
        throw new RuntimeException('Ambiguous/invalid WEB enrollment accepted');
    } catch (RuntimeException $e) {
        if ($e->getCode() !== $status) throw $e;
    }
}
foreach ([0,-3,'', 'abc','12.4',true,'99999999999999999999999999'] as $bad) {
    try {
        $reader->lookup(new Uc023IdpagDb([]),$bad);
        throw new RuntimeException('Invalid enrollment id accepted');
    } catch (InvalidArgumentException $e) {
        if ($e->getCode() !== 422) throw $e;
    }
}
echo 'UC023 WEB IDPAG pure reader: safe fixture checks PASS (no DB/HTTP)',PHP_EOL;
