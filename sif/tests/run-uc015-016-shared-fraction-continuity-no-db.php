<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;
use Prisma\Sif\Service\SharedCheckoutFiscalRecipientPreflightGuard as Guard;
use Prisma\Sif\Service\SharedSifReceiptRoutePreparationService as Routing;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;

function same(mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected result: ' . var_export($actual, true));
}
function rejected(callable $run): void {
    try { $run(); } catch (SifException $e) { return; }
    throw new RuntimeException('Expected fail closed');
}
final class CheckoutStatement extends PDOStatement {
    public array $params = [];
    public function __construct(private mixed $result, private bool $executeOk = true, private string $state = '00000') {}
    public function execute(?array $params = null): bool { $this->params = $params ?? []; return $this->executeOk; }
    public function fetchColumn(int $column = 0): mixed { return $this->result; }
    public function errorCode(): ?string { return $this->state; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return is_array($this->result) ? $this->result : []; }
}
final class CheckoutDb extends PDO {
    public string $sql = '';
    public function __construct(public CheckoutStatement $stmt, private bool $active = true) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false { $this->sql = $query; return $this->stmt; }
}
$repo = new RedsysPaymentIntentRepository();
foreach (['PACK','GRUP'] as $kind) {
    $db = new CheckoutDb(new CheckoutStatement(1));
    same(true, $repo->hasUnsettledValidatedByIdpag($db, $kind, 42));
    same([$kind, 42], $db->stmt->params);
    same(true, str_contains($db->sql, 'FOR UPDATE'));
    same(false, str_contains($db->sql, 'i.SOURCE_ID ='));
    same(true, str_contains($db->sql, "p.ESTAT <=> 'CONFIRMED'"));
    same(true, str_contains($db->sql, 'p.IMPORT <=> i.EXPECTED_AMOUNT'));
    same(true, str_contains($db->sql, "p.METODE <=> 'REDSYS'"));
    $db = new CheckoutDb(new CheckoutStatement(false));
    same(false, $repo->hasUnsettledValidatedByIdpag($db, $kind, 42));
    rejected(fn() => $repo->hasUnsettledValidatedByIdpag(new CheckoutDb(new CheckoutStatement(false,false)), $kind, 42));
    rejected(fn() => $repo->hasUnsettledValidatedByIdpag(new CheckoutDb(new CheckoutStatement(false,true,'HY000')), $kind, 42));
    $db = new CheckoutDb(new CheckoutStatement([['SOURCE_ID'=>'old-state']]));
    same([['SOURCE_ID'=>'old-state']], $repo->findUnnotifiedByIdpag($db,$kind,42,true,true));
    same([$kind,42],$db->stmt->params);
    same(true,str_contains($db->sql,'redsys_verified_intent_retirement'));
    echo "PASS: $kind IDPAG-wide pending and validated receipt lookup / SQL errors\n";
}
rejected(fn()=>$repo->hasUnsettledValidatedByIdpag(new CheckoutDb(new CheckoutStatement(1),false),'GRUP',42));
rejected(fn()=>$repo->hasUnsettledValidatedByIdpag(new CheckoutDb(new CheckoutStatement(1)),'CURS',42));
$operation = ['SOURCE_TYPE'=>'GRUP_INVOICE','SOURCE_ID'=>'IDPAG:42','CLASSIFICATION_REASON'=>'RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION'];
same(42,Guard::scopedDirectGroupIdpag($operation));
foreach (['SOURCE_TYPE'=>'PACK_PAYMENT','SOURCE_ID'=>'IDPAG:42|PACK:1','CLASSIFICATION_REASON'=>'OTHER'] as $key=>$value) {
    same(null,Guard::scopedDirectGroupIdpag(array_replace($operation,[$key=>$value])));
}
$billing=['nif'=>'12345678Z','name'=>'Nom de prova'];
$identity=SharedInstallmentCommercialCoverageRepository::billingIdentity($billing);
$recipient=$identity['recipient_key'];
$uuid='11111111-1111-4111-8111-111111111111';
$fiscal=['uuid_operation'=>$uuid,'source_type'=>'GRUP','recipient_key'=>$recipient,'contract_total'=>'150.00','paid_before'=>'50.00',
 'issued_coverage'=>[['uuid_factura'=>$uuid,'issue_order'=>1,'covered_amount'=>'150.00','allocated_before'=>'50.00']]];
$participants=[['id_insc'=>1,'recipient_key'=>$recipient],['id_insc'=>2,'recipient_key'=>$recipient]];
$locked=['recipient_scoped_direct'=>true,'recipient_identity'=>$identity,'recipient_key'=>$recipient,'fiscal'=>$fiscal,'participants'=>$participants];
Guard::assertScopedGroupCompatible($locked,$billing,$recipient);
same([$participants,$recipient],Routing::scopedGroupParticipants($locked,$fiscal));
$plan=(new ConfirmedReceiptInvoiceRoutingPolicy())->plan('150.00','50.00','40.00',$fiscal['issued_coverage'],42,'TEST_ONLY');
same(null,$plan['new_invoice_amount']);
same([['uuid_factura'=>$uuid,'amount'=>'40.00']],$plan['invoice_allocations']);
rejected(fn()=>Guard::assertScopedGroupCompatible($locked,['nif'=>'12345678Z','name'=>'Altre nom'],$recipient));
rejected(fn()=>Guard::assertScopedGroupCompatible(array_replace($locked,['recipient_scoped_direct'=>false]),$billing,$recipient));
rejected(fn()=>Guard::assertScopedGroupCompatible(array_replace($locked,['fiscal'=>array_replace($fiscal,['contract_total'=>'160.00'])]),$billing,$recipient));
rejected(fn()=>Routing::scopedGroupParticipants($locked,array_replace($fiscal,['paid_before'=>'60.00'])));
rejected(fn()=>Routing::scopedGroupParticipants(array_replace($locked,['participants'=>[$participants[0],$participants[0]]]),$fiscal));
echo "PASS: original recipient-scoped group full F1, allocation without reissue, identity and participant drift rejected\n";
$funds=new SharedReceiptFundCoverageRepository();
$db=new CheckoutDb(new CheckoutStatement(false));
$funds->assertPriorCoverageForCheckout($db,$uuid,['uuid_operation'=>$uuid,'issued_coverage'=>[]]);
same('',$db->sql);
rejected(fn()=>$funds->assertPriorCoverageForCheckout($db,$uuid,['uuid_operation'=>'different','issued_coverage'=>[]]));
rejected(fn()=>$funds->assertPriorCoverageForCheckout(new CheckoutDb(new CheckoutStatement(false),false),$uuid,['uuid_operation'=>$uuid,'issued_coverage'=>[]]));
echo "PASS: checkout fund preflight requires correct transaction, first receipt without prior F1 allowed\n";
echo "Unit/policy only: no database, payment, or bank callback performed.\n";
