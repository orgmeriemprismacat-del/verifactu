<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountSifLedgerEvidenceReader.php';

use Prisma\Sif\Service\LateDiscountSifLedgerEvidenceReader;

final class LedgerPdo extends PDO
{
    public bool $active = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public array $fixtures = [];
    public array $seenSql = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->seenSql[] = $query;
        if ($this->failPrepare) return false;
        return new LedgerStatement($this, $query);
    }
}
final class LedgerStatement extends PDOStatement
{
    private string $kind;
    public function __construct(private LedgerPdo $db, private string $query)
    {
        $this->kind = match (true) {
            str_contains($query, 'FROM factura_linia fl JOIN factura f') => 'direct',
            str_contains($query, 'FROM fact_rels') => 'relations',
            str_contains($query, 'FROM enrollment_fund_movement') => 'movements',
            str_contains($query, 'FROM factura_linia WHERE UUID_FACTURA') => 'composition',
            str_contains($query, 'FROM payment_allocation pa') => 'allocations',
            default => throw new RuntimeException('Unexpected query: '.$query),
        };
    }
    public function execute(?array $params = null): bool
    {
        if ($this->db->failExecute) return false;
        if ($params === null || $params === []) throw new RuntimeException('Unbound query');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        return $this->db->fixtures[$this->kind] ?? [];
    }
}

$n=0;
$check = static function (bool $condition,string $name) use (&$n): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$name);
    ++$n;
};
$reject = static function (callable $run,string $name) use ($check): void {
    try { $run(); }
    catch (RuntimeException|DomainException|InvalidArgumentException|LogicException $e) {
        $check(true,$name); return;
    }
    $check(false,$name);
};
$id='aabbccdd-1111-4222-8333-123456789012';
$payment='10203040-1111-4222-8333-123456789012';
$db=new LedgerPdo();
$db->fixtures=[
    'direct'=>[['LINE_ID'=>40,'UUID_FACTURA'=>$id,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>201,'LINE_TOTAL'=>'80.00','ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID','ESTAT_AEAT'=>'PENDING']],
    'relations'=>[['ID'=>1,'UUID_FACTURA'=>$id,'ID_FACTURA_LINIA'=>40,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>201,'RELATION_TYPE'=>'ORIGIN']],
    'movements'=>[['ID'=>11,'UUID_MOVEMENT'=>'abcdefab-1111-4222-8333-123456789012','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$id,'ID_FACTURA_LINIA'=>40,'ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>201,'IMPORT'=>'100.00','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null]],
    'composition'=>[['ID'=>40,'UUID_FACTURA'=>$id,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>201,'TOTAL'=>'80.00'],['ID'=>41,'UUID_FACTURA'=>$id,'SOURCE_TYPE'=>null,'SOURCE_ID'=>null,'TOTAL'=>'-20.00']],
    'allocations'=>[['ID'=>17,'UUID_FACTURA'=>$id,'UUID_PAYMENT'=>$payment,'IMPORT_ASSIGNAT'=>'100.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','TIPUS_MOVIMENT'=>'CHARGE','PAYMENT_STATUS'=>'CONFIRMED','PAYMENT_AMOUNT'=>'100.00']],
];
$reader=new LateDiscountSifLedgerEvidenceReader();
$got=$reader->inspect($db,201);
$check($got['status']==='REVIEW_REQUIRED','read is review-only');
$check($got['invoice_count']===1,'one invoice');
$check($got['payment_count']===1,'one payment');
$check($got['reconciliation_complete']===false,'not complete');
$check($got['available_surplus_cents']===null,'no invented surplus');
$check($got['payer_party_key']===null,'invoice recipient is not payer');
$check($got['financial_effect_authorized']===false,'no monetary authority');
$check($got['has_shared_invoice']===false,'single enrollment');
$check($got['has_ambiguous_relation']===false,'line-linked relation');
$check(strlen($got['snapshot_fingerprint'])===64,'hash fingerprint');
$check($got['snapshot_fingerprint']===$reader->inspect($db,201)['snapshot_fingerprint'],'stable read fingerprint');
$check(count($db->seenSql)>=10,'reads actually prepared');
$check(count(array_filter($db->seenSql,static fn($s)=>str_contains($s,'FOR UPDATE')))===count($db->seenSql),'all queries locked');
$check($got['original_charge_payment_uuids']===[$payment],'first original charge exposed');
$check($got['registered_refund_payment_uuids']===[] && $got['compensation_payment_uuids']===[],'no fictitious refund or credit');
$check($got['has_multi_charge_scope']===false,'single charge correctly labeled');
$check($got['unmatched_fund_payment_uuids']===[],'all fund sources anchored in fixture');
$secondPayment='aabbccdd-2222-4222-8333-123456789012';
$base=$db->fixtures;
$db->fixtures['allocations'][]=$base['allocations'][0];
$db->fixtures['allocations'][1]['UUID_PAYMENT']=$secondPayment;
$db->fixtures['allocations'][1]['ID']=18;
$multi=$reader->inspect($db,201);
$check($multi['payment_count']===2 && $multi['has_multi_charge_scope']===true,'two original charges require full scope review');
$check(count($multi['original_charge_payment_uuids'])===2 && $multi['available_surplus_cents']===null,'multi-charge never grants surplus');
$db->fixtures=$base;
$db->fixtures['allocations'][]=$base['allocations'][0];
$db->fixtures['allocations'][1]['UUID_PAYMENT']=$secondPayment;
$db->fixtures['allocations'][1]['TIPUS_MOVIMENT']='REFUND';
$refund=$reader->inspect($db,201);
$check($refund['has_multi_charge_scope']===false && $refund['registered_refund_payment_uuids']===[$secondPayment],'refund is not second CHARGE');
$db->fixtures['allocations'][1]['UUID_PAYMENT']=$payment;
$reject(static fn()=> $reader->inspect($db,201),'same payment cannot be both CHARGE and REFUND');
$db->fixtures=$base;
$db->fixtures['allocations'][0]['PAYMENT_STATUS']='PENDING';
$check($reader->inspect($db,201)['has_unconfirmed_payment_sources']===true,'pending payment evidence explicitly flagged');
$db->fixtures=$base;
$db->fixtures['allocations'][0]['TIPUS_MOVIMENT']='UNKNOWN_LEDGER_KIND';
$check($reader->inspect($db,201)['has_unclassified_payment_sources']===true,'unknown movement kind requires review');
$db->fixtures=$base;
$db->fixtures['movements'][0]['UUID_PAYMENT']=$secondPayment;
$check($reader->inspect($db,201)['unmatched_fund_payment_uuids']===[$secondPayment],'fund source outside invoice allocations flagged');
$db->fixtures=$base;
$db->fixtures['allocations'][0]['PAYMENT_STATUS']='bad status';
$reject(static fn()=> $reader->inspect($db,201),'malformed payment status rejected');
$db->fixtures=$base;
$copy=$db->fixtures;
$db->fixtures['composition'][]=['ID'=>42,'UUID_FACTURA'=>$id,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>999,'TOTAL'=>'50.00'];
$check($reader->inspect($db,201)['has_shared_invoice']===true,'shared invoice detected');
$db->fixtures=$copy;
$db->fixtures['composition'][]=['ID'=>43,'UUID_FACTURA'=>$id,'SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>999,'TOTAL'=>'50.00'];
$check($reader->inspect($db,201)['has_shared_invoice']===true,'non-INSCRIPCIO source still triggers shared review');
$db->fixtures=$copy;
$db->fixtures['relations'][0]['ID_FACTURA_LINIA']=null;
$check($reader->inspect($db,201)['has_ambiguous_relation']===true,'unanchored historical relation');
$db->fixtures=$copy;
$db->fixtures['direct'][0]['SOURCE_ID']=999;
$reject(static fn()=> $reader->inspect($db,201),'mismatched direct source');
$db->fixtures=$copy;
$db->fixtures['direct'][0]['UUID_FACTURA']='invalid';
$reject(static fn()=> $reader->inspect($db,201),'invalid invoice UUID');
$db->fixtures=$copy;
$db->fixtures['allocations'][0]['UUID_FACTURA']='eeeeeeee-1111-4222-8333-123456789012';
$reject(static fn()=> $reader->inspect($db,201),'cross-invoice allocation');
$db->fixtures=$copy;
$db->fixtures['direct']=array_fill(0,301,$copy['direct'][0]);
$reject(static fn()=> $reader->inspect($db,201),'bounded direct fetch');
$db->fixtures=$copy;
$db->active=false;
$reject(static fn()=> $reader->inspect($db,201),'transaction required');
$db->active=true;
$reject(static fn()=> $reader->inspect($db,0),'invalid enrollment ID');
$db->failPrepare=true;
$reject(static fn()=> $reader->inspect($db,201),'failed prepare denies read');
$db->failPrepare=false;
$db->failExecute=true;
$reject(static fn()=> $reader->inspect($db,201),'failed execute denies read');
$db->failExecute=false;
$db->fixtures=['direct'=>[],'relations'=>[],'movements'=>[],'composition'=>[],'allocations'=>[]];
$empty=$reader->inspect($db,201);
$check($empty['invoice_count']===0 && $empty['reconciliation_complete']===false,'no evidence cannot mean no debts');
echo "UC090 SIF ledger evidence reader: {$n} PASS / 0 FAIL\n";
