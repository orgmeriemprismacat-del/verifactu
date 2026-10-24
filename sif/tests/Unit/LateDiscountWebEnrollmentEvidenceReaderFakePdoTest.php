<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountWebEnrollmentEvidenceReader.php';

use Prisma\Sif\Service\LateDiscountWebEnrollmentEvidenceReader;

final class Uc090WebPdo extends PDO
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
        if ($this->failPrepare) return false;
        return new Uc090WebStatement($this, $query);
    }
}
final class Uc090WebStatement extends PDOStatement
{
    private string $kind;
    public function __construct(private Uc090WebPdo $db, string $query)
    {
        $this->kind = match (true) {
            str_contains($query, 'information_schema.TABLES') => 'engines',
            str_contains($query, 'FROM inscripcions WHERE ID = ?') => 'enrollment',
            str_contains($query, 'FROM inscripcions WHERE IDPAG = ?') => 'members',
            str_contains($query, 'FROM discount_documentary_projection') => 'projection',
            default => throw new RuntimeException('Unexpected UC090 WEB query.'),
        };
    }
    public function execute(?array $params = null): bool
    {
        if ($this->db->failExecute) return false;
        return $params !== null;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        return $this->db->data[$this->kind] ?? [];
    }
}

$db = new Uc090WebPdo();
$db->data = [
    'engines' => [
        ['TABLE_NAME'=>'discount_documentary_projection','ENGINE'=>'InnoDB'],
        ['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],
    ],
    'enrollment' => [
        ['ID'=>101,'IDPAG'=>500,'TIPUS_DESC'=>5,'VALID_DESC'=>1,
            'A_PAGAR'=>'80.00','PAGAMENT'=>'100.00','FACTURA_RELACIONADA'=>null],
    ],
    'members' => [['ID'=>101]],
    'projection' => [
        ['REQUEST_ID'=>'REQUEST-UC116-000001','UUID_VALIDATION'=>'aaaabbbb-1111-4222-8333-123456789012',
            'ID_INSC'=>101,'IDPAG'=>500,'ORIGINAL_TYPE'=>5,'ORIGINAL_AMOUNT'=>'100.00',
            'DECISION'=>'APPROVED','TARGET_TYPE'=>5,'BASE_AMOUNT'=>'100.00',
            'TARGET_AMOUNT'=>'80.00','STATE'=>'APPLIED'],
    ],
];
$reader = new LateDiscountWebEnrollmentEvidenceReader();
$n = 0;
$pass = static function (bool $good, string $name) use (&$n): void {
    if (!$good) throw new RuntimeException('FAILED: '.$name);
    ++$n;
};
$fail = static function (callable $fn, string $name) use ($pass): void {
    try { $fn(); }
    catch (DomainException|InvalidArgumentException|LogicException|RuntimeException) {
        $pass(true, $name); return;
    }
    $pass(false, $name);
};
$good = $reader->inspect($db, 101);
$pass($good['status']==='DOCUMENTARY_APPROVAL_RECORDED','documentary recorded');
$pass($good['commercial_amount_cents']===8000,'amount exact');
$pass($good['legacy_paid_hint_cents']===10000,'historical payment hint');
$pass($good['documentary_projection']['original_amount_cents']===10000,'original exact');
$pass($good['documentary_projection']['target_amount_cents']===8000,'target exact');
$pass($good['available_surplus_cents']===null && $good['payer_party_key']===null,'payer/refund not inferred');
$pass($good['reconciliation_complete']===false && $good['financial_effect_authorized']===false,'strict no go');
$pass($good['group_enrollment_ids']===[101],'one enrollment');
$pass(strlen($good['snapshot_fingerprint'])===64,'fingerprint');
$pass($reader->inspect($db,101)['snapshot_fingerprint']===$good['snapshot_fingerprint'],'stable read');
$pass(count($db->queries)===8,'four queries each');
$pass(count(array_filter($db->queries,static fn($q)=>str_contains($q,'FOR UPDATE')))===6,'three locked source queries each');

$saved = $db->data;
$db->data['members'][]=['ID'=>102];
$pass($reader->inspect($db,101)['group_enrollment_ids']===[101,102],'shared idpag recognized');
$db->data=$saved;
$db->data['projection']=[];
$pass($reader->inspect($db,101)['status']==='REVIEW_REQUIRED','no approval no entitlement');
$db->data=$saved;
$db->data['enrollment'][0]['TIPUS_DESC']=4;
$pass($reader->inspect($db,101)['status']==='OTHER_DISCOUNT_SOURCE_REVIEW','USOC not inferred');
$db->data=$saved;
$db->data['enrollment'][0]['VALID_DESC']=0;
$pass($reader->inspect($db,101)['status']==='REVIEW_REQUIRED','unvalidated no entitlement');
$db->data=$saved;
$db->data['enrollment'][0]['FACTURA_RELACIONADA']='00000';
$pass($reader->inspect($db,101)['legacy_invoice_relation']===null,'legacy zero means absence');
$db->data['enrollment'][0]['FACTURA_RELACIONADA']='00042';
$pass($reader->inspect($db,101)['legacy_invoice_relation']===42,'legacy leading zero valid');
$db->data=$saved;
$db->data['projection'][0]['STATE']='AWAITING_RECONFIRMATION';
$pass($reader->inspect($db,101)['status']==='REVIEW_REQUIRED','unfinished projection fails closed');
$db->data=$saved;
$db->data['engines'][1]['ENGINE']='MyISAM';
$fail(static fn()=> $reader->inspect($db,101),'MyISAM rejected');
$db->data=$saved;
$db->data['engines']=[$saved['engines'][0]];
$fail(static fn()=> $reader->inspect($db,101),'schema missing rejected');
$db->data=$saved;
$db->data['enrollment'][0]['FACTURA_RELACIONADA']='abc';
$fail(static fn()=> $reader->inspect($db,101),'invalid legacy reference rejected');
$db->data=$saved;
$db->data['enrollment'][0]['IDPAG']=-2;
$fail(static fn()=> $reader->inspect($db,101),'negative idpag rejected');
$db->data=$saved;
$db->data['projection'][0]['IDPAG']=501;
$fail(static fn()=> $reader->inspect($db,101),'approval idpag mismatch');
$db->data=$saved;
$db->data['projection'][0]['TARGET_AMOUNT']='80.001';
$fail(static fn()=> $reader->inspect($db,101),'fractional cents rejected');
$db->data=$saved;
$db->data['projection'][]=$saved['projection'][0];
$fail(static fn()=> $reader->inspect($db,101),'duplicate projection rejected');
$db->data=$saved;
$db->data['members']=[['ID'=>101],['ID'=>101]];
$fail(static fn()=> $reader->inspect($db,101),'duplicate membership rejected');
$db->data=$saved;
$db->data['members']=[['ID'=>100]];
$fail(static fn()=> $reader->inspect($db,101),'not member rejected');
$db->data=$saved;
$db->failPrepare=true;
$fail(static fn()=> $reader->inspect($db,101),'prepare failure');
$db->failPrepare=false;
$db->failExecute=true;
$fail(static fn()=> $reader->inspect($db,101),'execute failure');
$db->failExecute=false;
$db->active=false;
$fail(static fn()=> $reader->inspect($db,101),'transaction required');
$db->active=true;
$fail(static fn()=> $reader->inspect($db,0),'zero id');
echo "UC090 WEB enrollment evidence: {$n} PASS / 0 FAIL\n";
