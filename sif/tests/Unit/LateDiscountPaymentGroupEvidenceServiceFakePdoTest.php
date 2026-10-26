<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    // The cross-database WEB reader is stubbed; the payment reader and
    // group binder are the real implementation under test.
    final class LateDiscountWebEnrollmentEvidenceReader {
        public function inspect(\PDO $db, int $id): array {
            $row = $db->fixtures['enrollment'][0] ?? null;
            if (!is_array($row) || $row['ID'] !== $id) throw new \DomainException('Invalid WEB fixture.');
            $projection = $db->fixtures['projection'] ?? [];
            $approved = isset($projection[0]) && $projection[0]['DECISION'] === 'APPROVED';
            return [
                'id_insc'=>$id, 'idpag'=>$row['IDPAG'],
                'group_enrollment_ids'=>array_column($db->fixtures['members'],'ID'),
                'status'=>$approved ? 'DOCUMENTARY_APPROVAL_RECORDED' : 'REVIEW_REQUIRED',
                'snapshot_fingerprint'=>str_repeat('a',64),
                'reconciliation_complete'=>false,
                'payer_party_key'=>null,
                'available_surplus_cents'=>null,
                'financial_effect_authorized'=>false,
            ];
        }
    }
}

namespace {
foreach (['LateDiscountPaymentScopeReader','LateDiscountPaymentGroupBinding','LateDiscountPaymentGroupEvidenceService'] as $name) {
    require_once dirname(__DIR__, 2) . '/src/Service/' . $name . '.php';
}
use Prisma\Sif\Service\LateDiscountWebEnrollmentEvidenceReader;
use Prisma\Sif\Service\LateDiscountPaymentScopeReader;
use Prisma\Sif\Service\LateDiscountPaymentGroupBinding;
use Prisma\Sif\Service\LateDiscountPaymentGroupEvidenceService;

final class GroupEvidenceDb extends PDO {
    public bool $active = true;
    public array $fixtures = [];
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function prepare(string $sql, array $options=[]): PDOStatement|false {return new GroupEvidenceStatement($this,$sql);}
}
final class GroupEvidenceStatement extends PDOStatement {
    private string $kind;
    public function __construct(private GroupEvidenceDb $db, string $sql) {
        $this->kind = match(true){
            str_contains($sql,'information_schema.TABLES')=>'engines',
            str_contains($sql,'FROM inscripcions WHERE ID = ?')=>'enrollment',
            str_contains($sql,'FROM inscripcions WHERE IDPAG = ?')=>'members',
            str_contains($sql,'FROM discount_documentary_projection')=>'projection',
            str_contains($sql,'FROM payment_transaction WHERE UUID_PAYMENT')=>'payment',
            str_contains($sql,'FROM payment_allocation WHERE UUID_PAYMENT')=>'invoice',
            str_contains($sql,'FROM enrollment_fund_movement WHERE UUID_PAYMENT')=>'fund',
            str_contains($sql,'FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT')=>'reversal',
            default=>throw new RuntimeException('Unexpected SQL '.$sql),
        };
    }
    public function execute(?array $params=null): bool {return is_array($params);}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array|false {return $this->db->fixtures[$this->kind] ?? [];}
}
$web=new GroupEvidenceDb();$sif=new GroupEvidenceDb();
$payment='aaaaaaaa-1111-4222-8333-123456789012';
$invoice='bbbbbbbb-1111-4222-8333-123456789012';
$web->fixtures=[
 'engines'=>[['TABLE_NAME'=>'discount_documentary_projection','ENGINE'=>'InnoDB'],['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB']],
 'enrollment'=>[['ID'=>10,'IDPAG'=>441,'TIPUS_DESC'=>5,'VALID_DESC'=>1,'A_PAGAR'=>'80.00','PAGAMENT'=>'100.00','FACTURA_RELACIONADA'=>null]],
 'members'=>[['ID'=>10],['ID'=>11]],
 'projection'=>[['REQUEST_ID'=>'REQUEST-0001','UUID_VALIDATION'=>'aaaa1111-1111-4222-8333-123456789012','ID_INSC'=>10,'IDPAG'=>441,'ORIGINAL_TYPE'=>5,'ORIGINAL_AMOUNT'=>'100.00','DECISION'=>'APPROVED','TARGET_TYPE'=>5,'BASE_AMOUNT'=>'100.00','TARGET_AMOUNT'=>'80.00','STATE'=>'APPLIED']],
];
$sif->fixtures=[
 'payment'=>[['UUID_PAYMENT'=>$payment,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'100.00','IDPAG'=>441]],
 'invoice'=>[['ID'=>1,'UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>'100.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']],
 'fund'=>[
  ['ID'=>1,'UUID_MOVEMENT'=>'cccccccc-1111-4222-8333-123456789012','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>31,'ID_INSC_DESTI'=>10,'IMPORT'=>'60.00','CURRENCY'=>'EUR'],
  ['ID'=>2,'UUID_MOVEMENT'=>'dddddddd-1111-4222-8333-123456789012','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>32,'ID_INSC_DESTI'=>11,'IMPORT'=>'40.00','CURRENCY'=>'EUR'],
 ],
 'reversal'=>[],
];
$service=new LateDiscountPaymentGroupEvidenceService(
    new LateDiscountWebEnrollmentEvidenceReader(),new LateDiscountPaymentScopeReader(),new LateDiscountPaymentGroupBinding());
$n=0;$ok=static function(bool $good,string $label)use(&$n):void{if(!$good)throw new RuntimeException('FAIL '.$label);$n++;};
$bad=static function(callable $call,string $label)use($ok):void{
 try{$call();}catch(LogicException|DomainException|RuntimeException){$ok(true,$label);return;}
 $ok(false,$label);
};
$a=$service->inspect($web,$sif,10,$payment);
$ok($a['has_approved_documentary_projection']===true,'documentary approval linked');
$ok($a['discount_source_state']==='DOCUMENTARY_APPROVAL_RECORDED','source state');
$ok($a['target_recorded_allocation_cents']===6000,'global charge scoped to enrollment');
$ok($a['group_enrollment_count']===2,'group intact');
$ok($a['status']==='PAYER_IDENTITY_AND_FISCAL_REVIEW','needs payer/fiscal work');
$ok($a['financial_effect_authorized']===false&&$a['payer_party_key']===null,'no payout');
$web->active=false;
$bad(fn()=> $service->inspect($web,$sif,10,$payment),'WEB transaction required');
$web->active=true;$sif->active=false;
$bad(fn()=> $service->inspect($web,$sif,10,$payment),'SIF transaction required');
$sif->active=true;$sif->fixtures['payment'][0]['IDPAG']=442;
$bad(fn()=> $service->inspect($web,$sif,10,$payment),'mismatched IDPAG');
$sif->fixtures['payment'][0]['IDPAG']=441;
$web->fixtures['projection']=[];
$missing=$service->inspect($web,$sif,10,$payment);
$ok($missing['has_approved_documentary_projection']===false,'missing approval still review');
$ok($missing['status']==='COMMERCIAL_APPROVAL_REVIEW','missing approval never looks ready');
echo "UC090 group coordinator: {$n} PASS / 0 FAIL\n";
}
