<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/Service/LateDiscountCommercialPayerEvidenceReader.php';

use Prisma\Sif\Service\LateDiscountCommercialPayerEvidenceReader;

final class Uc090PayerDb extends PDO
{
    public array $data = [];
    public bool $active = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public array $queries = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        return $this->failPrepare ? false : new Uc090PayerStmt($this, $query);
    }
}
final class Uc090PayerStmt extends PDOStatement
{
    private string $kind;
    public function __construct(private Uc090PayerDb $db, string $sql)
    {
        $this->kind = match (true) {
            str_contains($sql, 'FROM payment_transaction') => 'payment',
            str_contains($sql, 'FROM commercial_operation WHERE') => 'operation',
            str_contains($sql, 'FROM commercial_operation_party') => 'parties',
            str_contains($sql, 'FROM payment_link') => 'links',
            str_contains($sql, 'FROM redsys_payment_intent') => 'intent',
            default => throw new RuntimeException('Unexpected SQL'),
        };
    }
    public function execute(?array $params = null): bool { return $params !== null && !$this->db->failExecute; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        return $this->db->data[$this->kind] ?? [];
    }
}
$payment = 'aaaaaaaa-1111-4222-8333-123456789012';
$operation = 'bbbbbbbb-1111-4222-8333-123456789012';
$intent = 'cccccccc-1111-4222-8333-123456789012';
$base = [
    'payment' => [['UUID_PAYMENT'=>$payment, 'TIPUS_MOVIMENT'=>'CHARGE', 'ESTAT'=>'CONFIRMED', 'IDPAG'=>441, 'DS_ORDER'=>'202610251234']],
    'operation' => [['UUID_OPERATION'=>$operation, 'UUID_PAYMENT'=>$payment, 'UUID_INTENT'=>$intent, 'SOURCE_TYPE'=>'GRUP_INVOICE', 'SOURCE_ID'=>'441', 'CURRENCY'=>'EUR']],
    'parties' => [['PARTY_KEY'=>'COMPANY:ABC']],
    'links' => [['PAYER_PARTY_KEY'=>'COMPANY:ABC']],
    'intent' => [['UUID_INTENT'=>$intent, 'DS_ORDER'=>'202610251234', 'IDPAG'=>441, 'CURRENCY'=>'EUR']],
];
$db = new Uc090PayerDb(); $db->data=$base;
$reader = new LateDiscountCommercialPayerEvidenceReader();
$n=0;
$ok = static function(bool $value, string $label) use (&$n): void {
    if (!$value) throw new RuntimeException('FAIL: '.$label);
    ++$n;
};
$deny = static function(callable $action, string $label) use ($ok): void {
    try { $action(); }
    catch (DomainException|InvalidArgumentException|LogicException|RuntimeException) {
        $ok(true, $label); return;
    }
    $ok(false, $label);
};
$a=$reader->inspect($db,$payment,$operation);
$ok($a['status']==='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED','commercial payer is declared only');
$ok($a['declared_payer_party_key']==='COMPANY:ABC','commercial payer present');
$ok($a['payer_party_key']===null,'bank payer never inferred');
$ok($a['bank_payer_verified']===false,'bank not verified');
$ok($a['available_surplus_cents']===null,'no candidate balance');
$ok($a['reconciliation_complete']===false,'no money reconciliation');
$ok($a['financial_effect_authorized']===false,'not authorized');
$ok($a['commercial_payer_count']===1 && $a['payment_link_count']===1,'counts');
$ok(strlen($a['snapshot_fingerprint'])===64,'hash');
$ok($a['snapshot_fingerprint']===$reader->inspect($db,$payment,$operation)['snapshot_fingerprint'],'stable fingerprint');
$ok(count(array_filter($db->queries,static fn($s)=>str_contains($s,'FOR UPDATE')))===10,'all five queries locked twice');
$db->data=$base;$db->data['operation'][0]['UUID_PAYMENT']=null;
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYMENT_OPERATION_LINK_REVIEW','missing operation link');
$db->data=$base;$db->data['operation'][0]['UUID_PAYMENT']='dddddddd-1111-4222-8333-123456789012';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'operation linked other payment');
$db->data=$base;$db->data['parties']=[];
$ok($reader->inspect($db,$payment,$operation)['status']==='COMMERCIAL_PAYER_REVIEW','missing PAYER role');
$db->data=$base;$db->data['parties'][]=['PARTY_KEY'=>'INDIVIDUAL:XYZ'];
$ok($reader->inspect($db,$payment,$operation)['status']==='COMMERCIAL_PAYER_REVIEW','multiple PAYER role');
$db->data=$base;$db->data['parties'][]=['PARTY_KEY'=>'COMPANY:ABC'];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'duplicate PAYER key');
$db->data=$base;$db->data['links']=[];
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYER_LINK_PROVENANCE_REVIEW','missing link');
$db->data=$base;$db->data['links'][0]['PAYER_PARTY_KEY']='INDIVIDUAL:XYZ';
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYER_LINK_PROVENANCE_REVIEW','link mismatch');
$db->data=$base;$db->data['links'][]=['PAYER_PARTY_KEY'=>null];
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYER_LINK_PROVENANCE_REVIEW','unbound link');
$db->data=$base;$db->data['intent'][0]['IDPAG']=442;
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','intent IDPAG changed');
$db->data=$base;$db->data['intent'][0]['DS_ORDER']='OTHER';
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','intent DS_ORDER changed');
$db->data=$base;$db->data['intent']=[];
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','missing intent');
$db->data=$base;$db->data['operation'][0]['UUID_INTENT']=null;
$ok($reader->inspect($db,$payment,$operation)['status']==='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED','manual payment without intent');
$db->data=$base;$db->data['payment'][0]['ESTAT']='PENDING';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'pending charge rejected');
$db->data=$base;$db->data['payment'][0]['TIPUS_MOVIMENT']='REFUND';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'refund is not charge');
$db->data=$base;$db->data['operation'][0]['CURRENCY']='USD';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'invalid operation currency');
$db->data=$base;$db->data['links']=array_fill(0,51,$base['links'][0]);
$deny(fn()=> $reader->inspect($db,$payment,$operation),'bounded links');
$db->data=$base;$db->data['payment']=[];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'missing payment');
$db->data=$base;$db->failPrepare=true;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'PDO prepare false');
$db->failPrepare=false;$db->failExecute=true;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'PDO execute false');
$db->failExecute=false;$db->active=false;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'transaction required');
$db->active=true;
$deny(fn()=> $reader->inspect($db,'not-uuid',$operation),'payment UUID invalid');
$deny(fn()=> $reader->inspect($db,$payment,'not-uuid'),'operation UUID invalid');
echo "UC090 commercial payer evidence: {$n} PASS / 0 FAIL\n";
