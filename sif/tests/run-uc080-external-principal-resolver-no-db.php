<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ExternalDocumentPrincipalResolver;

final class Uc080IdentityPdo extends PDO {
    public array $rows = [];
    public array $bound = [];
    public bool $transacting = false;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public int $errorMode = PDO::ERRMODE_EXCEPTION;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transacting; }
    public function getAttribute(int $attribute): mixed {
        return $attribute === PDO::ATTR_ERRMODE ? $this->errorMode : null;
    }
    public function prepare(string $sql, array $options = []): PDOStatement|false {
        if ($this->failPrepare) return false;
        return new Uc080IdentityStatement($this, $sql);
    }
}
final class Uc080IdentityStatement extends PDOStatement {
    public function __construct(private Uc080IdentityPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $this->db->bound = $params ?? [];
        return !$this->db->failExecute;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        return $this->db->rows;
    }
}
$p = new ExternalDocumentPrincipalResolver();
$db = new Uc080IdentityPdo();
$db->rows = [[
    'IDENTITY_BINDING_ID'=>'binding-1', 'SUBJECT_TYPE'=>'PERSON', 'SUBJECT_ID'=>'person-1',
    'VERIFIED_RECIPIENT_NIF'=>'12345678Z', 'REPRESENTED_ENTITY_ID'=>null,
    'VERIFIED_REPRESENTED_ENTITY_NIF'=>null,
]];
$pass=0;
$check=static function(bool $ok, string $msg) use (&$pass):void{
    if(!$ok) throw new RuntimeException('[FAIL] '.$msg);
    $pass++; echo '[PASS] '.$msg.PHP_EOL;
};
$call=static fn()=> $p->resolve($db, 'MOODLE', 'https://campus.example.test', '123');
$deny=static function(callable $f,int $code,string $name)use($check):void{
    try {$f();}catch(SifException $e){$check($e->getCode()===$code,$name);return;}
    throw new RuntimeException('[FAIL] Expected rejection '.$name);
};
$a=$call();
$check(($a['identity_source']??null)==='UC102_VERIFIED' && $a['subject_id']==='person-1',
    'current verified fiscal identity resolved');
$check($db->bound===['MOODLE','https://campus.example.test','123',null,null],
    'principal query binds HMAC-derived campus id and origin');
$db->rows=[];
$deny($call,403,'unknown Moodle account denies fiscal access');
$db->rows=[
    ['IDENTITY_BINDING_ID'=>'binding-1','SUBJECT_TYPE'=>'PERSON','SUBJECT_ID'=>'person-1','VERIFIED_RECIPIENT_NIF'=>'12345678Z','REPRESENTED_ENTITY_ID'=>null],
    ['IDENTITY_BINDING_ID'=>'binding-2','SUBJECT_TYPE'=>'PERSON','SUBJECT_ID'=>'person-2','VERIFIED_RECIPIENT_NIF'=>'87654321X','REPRESENTED_ENTITY_ID'=>null]
];
$deny($call,403,'duplicate active fiscal identity bindings fail closed');
$db->rows = [[
    'IDENTITY_BINDING_ID'=>'binding-3', 'SUBJECT_TYPE'=>'ENTITY_REPRESENTATIVE',
    'SUBJECT_ID'=>'representative-3','VERIFIED_RECIPIENT_NIF'=>null,
    'REPRESENTED_ENTITY_ID'=>'entity-3','VERIFIED_REPRESENTED_ENTITY_NIF'=>'B12345678'
]];
$actor=$call();
$check(($actor['representation_current']??false)===true
    && $actor['verified_represented_entity_nif']==='B12345678',
    'live current company representation retrieved privately');
$db->rows[0]['VERIFIED_REPRESENTED_ENTITY_NIF']=null;
$deny($call,403,'company without verified fiscal NIF denied');
$db->failExecute=true;
$deny($call,503,'failed SQL execute cannot confirm identity');
$db->failExecute=false;
$db->failPrepare=true;
$deny($call,503,'failed SQL prepare cannot confirm identity');
$db->failPrepare=false;
$db->transacting=true;
$deny($call,503,'caller-owned transaction cannot confirm identity');
$db->transacting=false;
$db->errorMode=PDO::ERRMODE_SILENT;
$deny($call,503,'silent SQL cannot confirm identity');
$db->errorMode=PDO::ERRMODE_EXCEPTION;
$deny(static fn()=> $p->resolve($db,'MOODLE','https://campus.example.test','not-number'),403,
    'client-chosen usernames are not campus account ids');
$deny(static fn()=> $p->resolve($db,'OTHER','https://campus.example.test','123'),403,
    'unknown identity provider denied');
echo "UC-080 verified fiscal identity resolver: {$pass}/{$pass} PASS (fake PDO)\n";
