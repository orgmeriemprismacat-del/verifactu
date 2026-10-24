<?php
declare(strict_types=1);
require_once __DIR__ . '/../uc130/Domain.php';
require_once __DIR__ . '/../uc130/LegacyCommercialSources.php';

use Prisma\Intranet\Uc130\LegacyCommercialSources;

/** Source-adapter fixture, no network/DB; verifies actual adapter code paths. */
final class Uc130SourcePdo extends PDO
{
    public array $queries = [];
    public static array $unexpectedQueries = [];
    public function __construct(public array $fixtures = []) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        foreach ($this->fixtures as $needle => $rows) {
            if (str_contains($query, $needle)) return new Uc130SourceStatement($rows);
        }
        self::$unexpectedQueries[] = $query;
        throw new RuntimeException('Unexpected SQL: ' . $query);
    }
}
final class Uc130SourceStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
$checks = 0;
$check = static function (bool $ok, string $name) use (&$checks): void {
    ++$checks; if (!$ok) throw new RuntimeException('FAIL ' . $name);
};
$throws = static function (callable $operation, int $status) use ($check): void {
    try { $operation(); $check(false, 'expected status ' . $status); }
    catch (RuntimeException $e) { $check($e->getCode() === $status, $e->getMessage()); }
};
$check(LegacyCommercialSources::cents('75.01') === 7501, 'exact decimal cents');
$check(LegacyCommercialSources::cents('80') === 8000, 'integer euros');
foreach ([80.5, '1e2', '-1', '0.001', '1000000001.00'] as $money) $throws(fn()=>LegacyCommercialSources::cents($money), 503);
$intra = new Uc130SourcePdo(['FROM entitats' => [['ID'=>'1','CIF'=>'B00000001','RAO'=>'Empresa','ID_RESP'=>'7']]]);
$webRows = [
    ['ID'=>'1','NOM'=>'A','COGNOMS'=>'Exemple','ANY'=>'2026','MES'=>'10','CURS'=>'C1','Grup'=>'A','IDPAG'=>'12','A_PAGAR'=>'20.00','INSC CURS'=>'1','DATA_BAIXA'=>null],
    ['ID'=>'2','NOM'=>'B','COGNOMS'=>'Exemple','ANY'=>'2026','MES'=>'10','CURS'=>'C1','Grup'=>'A','IDPAG'=>'13','A_PAGAR'=>'50.00','INSC CURS'=>'1','DATA_BAIXA'=>null],
];
$base = [
    'FROM inscripcions WHERE (BINARY'=> $webRows,
    'FROM curs c'=>[['ID_CURS'=>'202610C1','ANY'=>'2026','MES'=>'10','CURS'=>'C1','ID_PREU'=>'1','HORES'=>'30','ESTAT'=>'1','ANTIBUG'=>'2026-10-24']],
    'FROM preu'=>[['ID'=>'1','IMPORT'=>'100','DATAI'=>'2020-01-01','DATAF'=>null]],
    'FROM descomptes_grup'=>[['ID'=>'1','NUM_ALUMN_MIN'=>'2','NUM_ALUMN_MAX'=>'0','MES'=>'TOTS','CURS'=>'TOTS','PREU'=>'80.00','DATAI'=>'2020-01-01','DATAF'=>null]],
];
$web = new Uc130SourcePdo($base);
$calls = [];
$authorize = static function(string $actor, array $company) use (&$calls): void {
    $calls[] = [$actor,$company['id']];
    if ($actor !== 'secretaria') throw new RuntimeException('denied',403);
};
$source = new LegacyCommercialSources($intra,$web,null,$authorize);
$quote = $source->quote('secretaria','1',[1,2],[]);
$check(count($quote['lines'])===2 && $quote['lines'][0]['candidate_cents']===8000, 'course-specific group tier');
$check($quote['lines'][0]['current_cents']===8000 && $quote['lines'][0]['web_amount_cents']===2000, 'commercial vs WEB pending separate');
$check(strlen($quote['source_hash'])===64, 'source digest');
$agreement=['cents'=>7501,'reason'=>'Acord','actor'=>'gestio','valid_from'=>'2026-01-01','valid_until'=>'2027-01-01'];
$quote = $source->quote('secretaria','1',[1,2],[1=>$agreement]);
$check($quote['lines'][0]['candidate_cents']===7501 && $quote['lines'][0]['suggested_cents']===8000, 'agreement retained with alternative');
$throws(fn()=>$source->quote('other','1',[1,2],[]),403);
$throws(fn()=>$source->quote('secretaria','1',[1,1],[]),422);
$check($source->coverage('secretaria','1',[1,2],false)['state']==='REVIEW','missing SIF fails closed');
$check($source->coverage('secretaria','1',[1,2],true)['state']==='LOCKED','sticky lock');
$throws(fn()=>$source->withConfirmationFence('secretaria','1',[1,2],fn()=>true),503);
$executed = false;
$fenced = new LegacyCommercialSources($intra,$web,null,$authorize,static function($actor,$company,$ids,$operation) use (&$executed) { $executed=true; return $operation(); });
$check($fenced->withConfirmationFence('secretaria','1',[1,2],fn()=>123)===123 && $executed,'owner fence callback encompasses operation');
$bad = $base; $bad['FROM descomptes_grup'][] = ['ID'=>'2','NUM_ALUMN_MIN'=>'2','NUM_ALUMN_MAX'=>'5','MES'=>'10','CURS'=>'C1','PREU'=>'70','DATAI'=>'2020','DATAF'=>null];
$throws(fn()=>(new LegacyCommercialSources($intra,new Uc130SourcePdo($bad),null,$authorize))->quote('secretaria','1',[1,2],[]),503);
$sif = new Uc130SourcePdo([
    'FROM factura f'=>[['UUID_FACTURA'=>'invoice','TOTAL'=>'100.00','ESTAT_FACTURA'=>'ISSUED']],
    'FROM payment_allocation pa'=>[
        ['TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT_ASSIGNAT'=>'0.01'],
        ['TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'CONFIRMED','IMPORT_ASSIGNAT'=>'0.01'],
    ],
    'FROM redsys_notifications'=>[], 'FROM payment_transaction p'=>[],
    'FROM redsys_payment_intent i'=>[], 'FROM redsys_verified_intent_retirement r'=>[],
]);
$coverage=(new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false);
$check($coverage['state']==='LOCKED','one cent receipt remains locked after full refund');
$check(count($coverage['invoices'])===1,'invoice shared by members deduplicated');
$check($coverage['authoritative_balance_cents']===null && !$coverage['balance_verified'],'no fabricated group debt');
$sif->fixtures['FROM payment_allocation pa']=[];
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='REVIEW','invoice alone is review, not paid');
$sif->fixtures['FROM factura f']=[];
$sif->fixtures['FROM redsys_notifications']=[['STATUS'=>'VALIDATED','SIGNATURE_VALID'=>'1','RESPONSE_CODE'=>'0','QUEUE_STATUS'=>'QUEUED']];
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='REVIEW','late callback not claimed unpaid');
$sif->fixtures['FROM redsys_notifications']=[];
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='EDITABLE','complete no-receipt scope');
$intent=['UUID_INTENT'=>'pending','DS_ORDER'=>'0011','IDPAG'=>'999','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'1','SNAPSHOT_JSON'=>'{}','STATUS'=>'PENDING','EXPIRES_AT'=>'2020-01-01 00:00:00'];
$sif->fixtures['FROM redsys_payment_intent i']=[$intent];
$attempt=(new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false);
$check($attempt['state']==='REVIEW' && $attempt['reason']==='PAYMENT_ATTEMPT_PENDING','pending attempt prevents editing but never claims paid');
$sif->fixtures['FROM redsys_payment_intent i'][0]['STATUS']='UNRECOGNIZED';
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='REVIEW','unrecognized attempt status requires review');
$sif->fixtures['FROM redsys_payment_intent i'][0]['STATUS']='CANCELLED';
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='REVIEW','cancelled marker alone not verified revocation');
$sif->fixtures['FROM redsys_verified_intent_retirement r']=[['UUID_INTENT'=>'pending']];
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='EDITABLE','owner verified matching retirement permits editing');
$sif->fixtures['FROM redsys_payment_intent i']=[];
$sif->fixtures['FROM payment_transaction p']=[['UUID_PAYMENT'=>'p','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'1','SNAPSHOT_JSON'=>'{}']];
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='LOCKED','confirmed direct course receipt before invoice');
$sif->fixtures['FROM payment_transaction p']=[['UUID_PAYMENT'=>'p','SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>'12','SNAPSHOT_JSON'=>'{"items":[{"inscription":{"ID":2}}]}']];
$check((new LegacyCommercialSources($intra,$web,$sif,$authorize))->coverage('secretaria','1',[1,2],false)['state']==='LOCKED','group snapshot attributes receipt to actual member');
$payments = (new LegacyCommercialSources($intra,$web,$sif,$authorize))->paymentContext('secretaria','1',[1,2]);
$check($payments['payment_authorized']===false && count($payments['links'])===1,'no new payment link from old WEB amount');
$check($payments['owner_snapshot_verified']===false,'commercial snapshot not silently accepted by owner');
$check(!array_filter(array_merge($web->queries,$intra->queries,$sif->queries),static fn($sql)=>preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE)/i',$sql)), 'source SQL read only');
$ordered=$source->quote('secretaria','1',[1,2],[1=>$agreement]);
$reordered=$source->quote('secretaria','1',[1,2],[1=>array_reverse($agreement,true)]);
$check($ordered['source_hash']===$reordered['source_hash'],'saved JSON object key order does not change authoritative quote hash');
$beforeQueries=count($web->queries);
$fenced->withConfirmationFence('secretaria','1',[1,2],fn()=>$fenced->quote('secretaria','1',[1,2],[]));
$currentQueries=array_slice($web->queries,$beforeQueries);
$check($currentQueries!==[]&&!array_filter($currentQueries,static fn($sql)=>!str_ends_with($sql,' FOR UPDATE')),
    'authoritative WEB reads inside confirmation use current reads, not old MVCC snapshots');
$check(Uc130SourcePdo::$unexpectedQueries===[], 'no unexpected fake SQL silently swallowed by REVIEW');
echo "UC130 sources: $checks PASS\n";
