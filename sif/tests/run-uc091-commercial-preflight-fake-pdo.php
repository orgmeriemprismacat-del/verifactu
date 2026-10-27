<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {http_response_code(404); exit;}
require_once dirname(__DIR__).'/src/Service/Uc091FrozenGroupQuoteContract.php';
require_once dirname(__DIR__).'/src/Service/Uc091FrozenGroupSnapshotEnricher.php';
require_once dirname(__DIR__).'/src/Repository/Uc091FrozenGroupQuoteReader.php';
require_once dirname(__DIR__).'/src/Service/Uc091GroupCommercialPreflight.php';
require_once dirname(__DIR__).'/src/Service/Uc091GroupInvoicePayloadVerifier.php';
use Prisma\Sif\Service\Uc091GroupCommercialPreflight;
final class SyntheticStmt extends PDOStatement {
    private int $i=0;
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return $params===null||$params===[77];}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[$this->i++]??false;}
    public function errorCode():?string{return '00000';}
}
final class SyntheticWebDb extends PDO {
    public bool $active=true;
    public bool $instrumented=true;
    public string $isolation='REPEATABLE READ';
    public array $snapshots=[];
    public array $members=[];
    public array $queries=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        if(str_contains($query,'events_transactions_current'))return new SyntheticStmt($this->instrumented?[[
            'STATE'=>$this->active?'ACTIVE':'COMMITTED','ISOLATION_LEVEL'=>$this->isolation]]:[]);
        if(str_contains($query,'uc091_group_quote_snapshot'))return new SyntheticStmt($this->snapshots);
        if(str_contains($query,'FROM inscripcions'))return new SyntheticStmt($this->members);
        throw new RuntimeException('Unexpected SQL');
    }
}
function fixture():array {
    $p=['source'=>'descomptes_grup','id_preu'=>33,'participant_count'=>3,'tier_min'=>3,'tier_max'=>4,
        'unit_base_amount'=>'120.00','unit_group_amount'=>'100.00',
        'base_valid_from'=>'2026-01-01 00:00:00','base_valid_to'=>null,
        'tier_valid_from'=>'2026-01-01 00:00:00','tier_valid_to'=>null];
    $ordered=$p;ksort($ordered,SORT_STRING);
    $p['rule_hash']=hash('sha256',json_encode($ordered,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $q=['edition'=>['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33],'pricing'=>$p,
        'participant'=>['IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
        'group_total'=>'300.00','inscription_ids'=>[101,102,103],
        'quoted_at'=>'2026-10-24 15:00:00','group_payload_sha256'=>str_repeat('f',64), 'group_quoted_snapshot_sha256' => str_repeat('c',64)];
    $ordered=$q;ksort($ordered,SORT_STRING);
    $q['snapshot_sha256']=hash('sha256',json_encode($ordered,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $json=json_encode($q,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $key=str_repeat('a',32);
    $db=new SyntheticWebDb();
    $db->snapshots=[['REQUEST_KEY'=>$key,'SNAPSHOT_SHA256'=>hash('sha256','77|'.$key.'|'.$json),
        'SNAPSHOT_JSON'=>$json,'ACCEPTANCE_TOKEN_SHA256'=>str_repeat('a',64),
        'PAYLOAD_SHA256'=>str_repeat('f',64)]];
    $db->members=array_map(static fn(int $id):array=>['ID'=>$id,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,
        'MES'=>'10','TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'100.00','ID_PREU'=>33],[101,102,103]);
    $legacy=['responsible'=>['NOM'=>'Responsable','DNI'=>'TEST'],
        'payment'=>['idpag'=>77,'amount'=>'75.00'],
        'items'=>array_map(static fn(int $id):array=>['inscription'=>[
            'ID'=>$id,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,'MES'=>'10','TIPUS_INSC'=>'G',
            'INSC CURS'=>'0','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00','NOM'=>'Alumne'],
            'course'=>['NOM_CURS'=>'Curs prova']],[101,102,103])];
    return [$db,$legacy];
}
$passed=0;$failures=[];
$test=static function(string $name,callable $fn)use(&$passed,&$failures):void{
    try{$fn();$passed++;}catch(Throwable $e){$failures[]=$name.': '.$e::class.': '.$e->getMessage();}
};
$deny=static function(callable $fn):void{
    try{$fn();}catch(DomainException $e){return;}
    throw new RuntimeException('Expected fail closed');
};
$prepare=static fn(SyntheticWebDb $db,array $legacy,string $charge='75.00',string $paid='0.00')
    =>Uc091GroupCommercialPreflight::prepare($db,$legacy,77,$charge,$paid);
$test('full-preflight-read-and-enrich',static function()use($prepare){
    [$db,$legacy]=fixture();$out=$prepare($db,$legacy);
    if($out['uc091_commercial_total']!=='300.00'||$out['payment']['amount']!=='75.00'
        ||$out['items'][0]['inscription']['IMPORT_BASE']!=='120.00'
        ||$out['items'][0]['inscription']['DESC_IMPORT']!=='20.00')throw new RuntimeException('Commercial values lost');
    if(count($db->queries)!==3||!str_contains($db->queries[1],'FOR SHARE')
        ||!str_contains($db->queries[2],'FOR SHARE'))throw new RuntimeException('Missing trusted DB reads');
});
$test('idpag-fraction-identity-not-full-invoice',static function()use($prepare){
    [$db,$legacy]=fixture();$out=$prepare($db,$legacy);
    if($out['uc091_payment_source_id']!=='IDPAG:77|PAID_BEFORE:0')throw new RuntimeException('Wrong source ID');
});
$tests=[
 'no-transaction'=>static function(&$db,&$l){$db->active=false;},
 'no-performance-schema'=>static function(&$db,&$l){$db->instrumented=false;},
 'read-committed'=>static function(&$db,&$l){$db->isolation='READ COMMITTED';},
 'missing-quote'=>static function(&$db,&$l){$db->snapshots=[];},
 'missing-audit'=>static function(&$db,&$l){unset($db->snapshots[0]['ACCEPTANCE_TOKEN_SHA256']);},
 'tampered-quote'=>static function(&$db,&$l){$db->snapshots[0]['SNAPSHOT_JSON']='{}';},
 'tampered-group'=>static function(&$db,&$l){$db->snapshots[0]['PAYLOAD_SHA256']=str_repeat('0',64);},
 'membership-changed'=>static function(&$db,&$l){$db->members[2]['ID']=104;},
 'tariff-code-changed'=>static function(&$db,&$l){$db->members[2]['ID_PREU']=34;},
 'real-A-PAGAR-changed'=>static function(&$db,&$l){$db->members[1]['A_PAGAR']='99.99';},
 'legacy-A-PAGAR-changed'=>static function(&$db,&$l){$l['items'][1]['inscription']['A_PAGAR']='90.00';},
 'legacy-alias-disagrees'=>static function(&$db,&$l){$l['items'][1]['inscription']['IMPORT_BASE']='90.00';},
 'legacy-extra-enrollment'=>static function(&$db,&$l){$l['items'][]=$l['items'][0];$l['items'][3]['inscription']['ID']=104;},
 'wrong-payment-operation'=>static function(&$db,&$l){$l['payment']['idpag']=78;},
];
foreach($tests as $name=>$mut){
    $test('deny-'.$name,static function()use($mut,$prepare,$deny){[$db,$legacy]=fixture();$mut($db,$legacy);
        $deny(static fn()=>$prepare($db,$legacy));});
}
$test('accept-next-fraction-with-authoritative-sif-coverage',static function()use($prepare){[$db,$legacy]=fixture();
    $result=$prepare($db,$legacy,'75.00','100.00');
    if($result['uc091_payment_source_id']!=='IDPAG:77|PAID_BEFORE:10000')throw new RuntimeException('SIF coverage ignored');});
$test('deny-charge-exceeds-locked-sif-pending',static function()use($prepare,$deny){[$db,$legacy]=fixture();
    $deny(static fn()=>$prepare($db,$legacy,'75.00','275.00'));});
$test('deny-noncanonical-amount',static function()use($prepare,$deny){[$db,$legacy]=fixture();
    $deny(static fn()=>$prepare($db,$legacy,'75.005'));});
$builder = static function(array $verified):array {
    $lines=[];
    $relations=[['source_type'=>'GRUP','source_id'=>77,'idpag'=>77]];
    foreach($verified['items'] as $item) {
        $relations[]=['source_type'=>'INSCRIPCIO','source_id'=>$item['inscription']['ID'],'idpag'=>77];
        $line=$item['inscription'];
        $lines[]=[
            'source_type'=>'INSCRIPCIO','source_id'=>$line['ID'],
            'unit_price'=>$line['IMPORT_BASE'],
            'import_base'=>$line['IMPORT_BASE'],
            'discount_amount'=>$line['DESC_IMPORT'],
            'taxable_base'=>$line['TOTAL'],'total'=>$line['TOTAL']
        ];
    }
    return ['source_type'=>'GRUP','lines'=>$lines,'relations'=>$relations,
        'totals'=>['import_base'=>'360.00','discount'=>'60.00','total'=>'300.00']];
};
$test('commercial-preview-exact-price-without-fake-paid-before',static function()use($builder){
    [$db,$legacy]=fixture();
    $result=Uc091GroupCommercialPreflight::previewAndBuild(
        $db,$legacy,77,'75.00',$builder
    );
    if($result['snapshot']['items'][0]['inscription']['IMPORT_BASE']!=='120.00'
        ||$result['snapshot']['items'][0]['inscription']['DESC_IMPORT']!=='20.00'
        ||$result['invoice_payload']['totals']['total']!=='300.00'
        ||array_key_exists('uc091_payment_source_id',$result['snapshot'])
        ||array_key_exists('paid_before',$result['snapshot']['payment'])) {
        throw new RuntimeException('Commercial stage invented a bank amount or dropped frozen discounts');
    }
});
$test('commercial-preview-denies-changed-member',static function()use($builder,$deny){
    [$db,$legacy]=fixture();$db->members[2]['ID']=104;
    $deny(static fn()=>Uc091GroupCommercialPreflight::previewAndBuild(
        $db,$legacy,77,'75.00',$builder
    ));
});
$test('commercial-preview-denies-tampered-quote',static function()use($builder,$deny){
    [$db,$legacy]=fixture();$db->snapshots[0]['SNAPSHOT_SHA256']=str_repeat('0',64);
    $deny(static fn()=>Uc091GroupCommercialPreflight::previewAndBuild(
        $db,$legacy,77,'75.00',$builder
    ));
});
$test('commercial-preview-needs-active-web-transaction',static function()use($builder,$deny){
    [$db,$legacy]=fixture();$db->active=false;
    $deny(static fn()=>Uc091GroupCommercialPreflight::previewAndBuild(
        $db,$legacy,77,'75.00',$builder
    ));
});
$test('prepare-and-build-verified-shape',static function()use($builder){
    [$db,$legacy]=fixture();$calls=0;
    $result=Uc091GroupCommercialPreflight::prepareAndBuild($db,$legacy,77,'75.00','0.00',
        static function(array $s)use($builder,&$calls):array{$calls++;return $builder($s);});
    if($calls!==1 || $result['invoice_payload']['totals']['total']!=='300.00'
        ||$result['snapshot']['payment']['amount']!=='75.00') throw new RuntimeException('Builder not verified exactly once');
});
$test('prepare-and-build-subsequent-fraction',static function()use($builder){
    [$db,$legacy]=fixture();$legacy['payment']['amount']='225.00';
    $result=Uc091GroupCommercialPreflight::prepareAndBuild($db,$legacy,77,'225.00','75.00',$builder);
    if($result['snapshot']['uc091_payment_source_id']!=='IDPAG:77|PAID_BEFORE:7500')
        throw new RuntimeException('Wrong pending event');
});
$test('prepare-and-build-deny-false-invoice-total',static function()use($builder,$deny){
    [$db,$legacy]=fixture();
    $deny(static fn()=>Uc091GroupCommercialPreflight::prepareAndBuild($db,$legacy,77,'75.00','0.00',
        static function(array $s)use($builder){$p=$builder($s);$p['totals']['total']='75.00';return $p;}));
});
$test('prepare-and-build-deny-missing-invoice-line',static function()use($builder,$deny){
    [$db,$legacy]=fixture();
    $deny(static fn()=>Uc091GroupCommercialPreflight::prepareAndBuild($db,$legacy,77,'75.00','0.00',
        static function(array $s)use($builder){$p=$builder($s);array_pop($p['lines']);return $p;}));
});
$test('prepare-and-build-deny-cross-group-fiscal-relation',static function()use($builder,$deny){
    [$db,$legacy]=fixture();
    $deny(static fn()=>Uc091GroupCommercialPreflight::prepareAndBuild($db,$legacy,77,'75.00','0.00',
        static function(array $s)use($builder){$p=$builder($s);$p['relations'][2]['idpag']=78;return $p;}));
});
$test('prepare-and-build-deny-unlisted-member-fiscal-relation',static function()use($builder,$deny){
    [$db,$legacy]=fixture();
    $deny(static fn()=>Uc091GroupCommercialPreflight::prepareAndBuild($db,$legacy,77,'75.00','0.00',
        static function(array $s)use($builder){$p=$builder($s);$p['relations'][2]['source_id']=999;return $p;}));
});
$test('prepare-and-build-deny-nonarray-payload',static function()use($deny){
    [$db,$legacy]=fixture();
    $deny(static fn()=>Uc091GroupCommercialPreflight::prepareAndBuild($db,$legacy,77,'75.00','0.00',
        static fn(array $s)=>null));
});
echo json_encode(['scope'=>'UC091_FULL_SERVER_ONLY_WEB_QUOTE_PREFLIGHT_FAKE_PDO',
    'passed'=>$passed,'failed'=>count($failures),'failures'=>$failures,
    'mysql'=>'NOT_EXECUTED','redsys'=>'NOT_EXECUTED'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),PHP_EOL;
exit($failures===[]?0:1);
