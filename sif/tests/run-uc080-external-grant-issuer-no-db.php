<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\ExternalDocumentGrantPolicy;
use Prisma\Sif\Service\ExternalDocumentGrantIssuer;
use Prisma\Sif\Service\ExternalDocumentPrincipalResolver;

final class Uc080IssuerPdo extends PDO
{
    public bool $transaction = false;
    public bool $failGrantInsert = false;
    public bool $failAuditInsert = false;
    public bool $failCommit = false;
    public int $mode = PDO::ERRMODE_EXCEPTION;
    public array $staged = [];
    public array $persisted = [];
    public array $document = [];
    public array $invoice = [];
    public array $identity = [];
    public function __construct() {}
    public function getAttribute(int $attribute): mixed
    { return $attribute === PDO::ATTR_ERRMODE ? $this->mode : null; }
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool
    { if ($this->transaction) return false; $this->transaction = true; return true; }
    public function commit(): bool
    {
        if ($this->failCommit) return false;
        array_push($this->persisted, ...$this->staged);
        $this->staged = [];
        $this->transaction = false;
        return true;
    }
    public function rollBack(): bool
    { $this->staged = []; $this->transaction = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { return new Uc080IssuerStmt($this, $query); }
}
final class Uc080IssuerStmt extends PDOStatement
{
    public function __construct(private Uc080IssuerPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_contains($this->sql, 'INSERT INTO fiscal_document_access_grant')) {
            if ($this->db->failGrantInsert) return false;
            $this->db->staged[] = ['GRANT', $params];
        } elseif (str_contains($this->sql, 'INSERT INTO sif_audit_event')) {
            if ($this->db->failAuditInsert) return false;
            $this->db->staged[] = ['AUDIT', $params];
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM factura_documents')) return $this->db->document;
        if (str_contains($this->sql, 'FROM factura WHERE')) return $this->db->invoice;
        return false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return str_contains($this->sql, 'FROM fiscal_document_identity_binding')
            ? $this->db->identity : [];
    }
}
$db = new Uc080IssuerPdo();
$db->document = [
    'ID'=>7, 'UUID_FACTURA'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'TIPUS'=>'PDF', 'ESTAT'=>'READY',
];
$db->invoice = [
    'UUID_FACTURA'=>$db->document['UUID_FACTURA'],
    'BILLING_NIF_CIF'=>'12345678Z',
];
$operator = ['actor_id'=>'staff-4','roles'=>['FACTURACIO'],'source_channel'=>'INTERNAL_API'];
$principal = [
    'identity_source'=>'UC102_VERIFIED','identity_verified'=>true,
    'identity_binding_current'=>true,'subject_type'=>'PERSON',
    'subject_id'=>'person-7','identity_binding_id'=>'person-7-v2',
    'verified_recipient_nif'=>'12345678Z',
];
$db->identity = [['IDENTITY_BINDING_ID'=>'person-7-v2','SUBJECT_TYPE'=>'PERSON',
    'SUBJECT_ID'=>'person-7','VERIFIED_RECIPIENT_NIF'=>'12345678Z',
    'REPRESENTED_ENTITY_ID'=>null,'VERIFIED_REPRESENTED_ENTITY_NIF'=>null]];
$make = static fn(bool $enabled = true) => new ExternalDocumentGrantIssuer(
    $db, new DocumentAccessRepository(), new InvoiceReadRepository(),
    new ExternalDocumentGrantPolicy(), new ExternalDocumentPrincipalResolver(), new SifAuditEventRepository(), new UuidGenerator(),
    ['FACTURACIO'], 'TEST', $enabled
);
$pass = 0;
$check = static function (bool $v,string $msg) use (&$pass): void {
    if (!$v) throw new RuntimeException('FAIL '.$msg);
    ++$pass; echo '[PASS] '.$msg.PHP_EOL;
};
$expect = static function (callable $cb,int $code,string $name) use ($check): void {
    try { $cb(); } catch (SifException $e) {
        $check($e->getCode() === $code,$name); return;
    }
    throw new RuntimeException('Unexpected issue: '.$name);
};
$expect(static fn()=>$make(false)->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,600,'evidence-7'),503,
    'issuer OFF by default blocks grant');
$expect(static fn()=>$make()->issue(array_replace($operator,['roles'=>['ALUMNE']]),'https://campus.prisma.cat','5','person-7-v2',7,600,'evidence-7'),403,
    'unapproved operator role rejected');
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,59,'evidence-7'),403,
    'short TTL rejected');
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,86401,'evidence-7'),403,
    'long TTL rejected');
$db->identity[0]['VERIFIED_RECIPIENT_NIF']='00000000X';
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,600,'evidence-7'),403,
    'nonrecipient verified fiscal identity cannot get another invoice');
$db->identity[0]['VERIFIED_RECIPIENT_NIF']='12345678Z';
$result = $make()->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,600,'evidence-7');
$check(strlen($result['token'])===64 && ctype_xdigit($result['token']),
    '256-bit bearer generated once after commit');
$check(count($db->persisted)===2 && $db->persisted[0][0]==='GRANT'
    && $db->persisted[1][0]==='AUDIT','grant and audit committed together');
$check($db->persisted[0][1][1]===hash('sha256',$result['token'])
    && !in_array($result['token'],$db->persisted[0][1],true),
    'only token hash persisted; bearer not logged');
$company = array_replace($principal, [
    'subject_type'=>'ENTITY_REPRESENTATIVE',
    'subject_id'=>'representative-11',
    'identity_binding_id'=>'binding-11',
    'represented_entity_id'=>'entity-10',
    'representation_verified'=>true,
    'representation_current'=>true,
    'verified_represented_entity_nif'=>'12345678Z',
]);
$db->identity = [['IDENTITY_BINDING_ID'=>'binding-11',
    'SUBJECT_TYPE'=>'ENTITY_REPRESENTATIVE','SUBJECT_ID'=>'representative-11',
    'VERIFIED_RECIPIENT_NIF'=>null,'REPRESENTED_ENTITY_ID'=>'entity-10',
    'VERIFIED_REPRESENTED_ENTITY_NIF'=>'12345678Z']];
$companyResult = $make()->issue($operator,'https://campus.prisma.cat','5','binding-11',7,600,'evidence-company-1');
$check(strlen($companyResult['token']) === 64,
    'current verified company representative may receive receiver-bound grant');
$db->identity = [];
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','binding-11',7,600,'evidence-company-2'),403,
    'revoked or absent company identity cannot issue a new document grant');
$db->identity = [['IDENTITY_BINDING_ID'=>'binding-11',
    'SUBJECT_TYPE'=>'ENTITY_REPRESENTATIVE','SUBJECT_ID'=>'representative-11',
    'VERIFIED_RECIPIENT_NIF'=>null,'REPRESENTED_ENTITY_ID'=>'entity-10',
    'VERIFIED_REPRESENTED_ENTITY_NIF'=>'OTHER-CIF']];
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','binding-11',7,600,'evidence-company-3'),403,
    'another company fiscal receiver cannot obtain document');
$db->identity = [['IDENTITY_BINDING_ID'=>'person-7-v2','SUBJECT_TYPE'=>'PERSON',
    'SUBJECT_ID'=>'person-7','VERIFIED_RECIPIENT_NIF'=>'12345678Z',
    'REPRESENTED_ENTITY_ID'=>null,'VERIFIED_REPRESENTED_ENTITY_NIF'=>null]];
$db->persisted=[];
$db->failGrantInsert=true;
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,600,'evidence-8'),503,
    'grant INSERT failure rolls back');
$check(!$db->inTransaction() && $db->staged===[] && $db->persisted===[],
    'no partial grant/audit after grant failure');
$db->failGrantInsert=false;
$db->failAuditInsert=true;
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,600,'evidence-9'),503,
    'audit INSERT failure rolls back grant');
$check(!$db->inTransaction() && $db->staged===[] && $db->persisted===[],
    'uncommitted grant never leaves database');
$db->failAuditInsert=false;
$db->failCommit=true;
$expect(static fn()=>$make()->issue($operator,'https://campus.prisma.cat','5','person-7-v2',7,600,'evidence-10'),503,
    'COMMIT=false means never return bearer');
$check(!$db->inTransaction() && $db->staged===[] && $db->persisted===[],
    'failed commit rolls back staged writes');
echo "UC-080 external grant issuer atomicity: {$pass} PASS / 0 FAIL (fake PDO)\n";
