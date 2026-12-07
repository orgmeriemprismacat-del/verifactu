<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc019DeliveryFixture.php';

use Prisma\Sif\Service\UsocSecretaryLegacyWriter;
use Prisma\Sif\Service\UsocSecretaryDenialOffer;
use Prisma\Sif\Service\UsocSecretaryNoticeDeliverySource;
use Prisma\Sif\Service\UsocSecretaryPaymentAccessService;
use Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver;
use Prisma\Sif\Exception\SifException;

/** Transaction model exercises the real writer/policy; not a MySQL proof. */
final class DenialWeb extends PDO
{
    public array $row;
    public array $saved = [];
    public array $sql = [];
    public array $tariffs = [['PREU' => '75.00']];
    public array $bases = [['IMPORT' => '100.00']];
    public bool $ap = false;
    public bool $tx = false;
    public bool $loseCas = false;
    public bool $loseResponse = false;
    public bool $insertFails = false;
    public bool $eligibilityFails = false;
    public string $offerEngine = 'InnoDB';
    public string $effect = '';
    public int $writes = 0;
    private array $backup;
    public function __construct(string $model = 'ENTITY_FINANCING') {
        $this->row = ['ID' => 101, 'IDPAG' => 201, 'ANY' => 2026, 'MES' => '10', 'CURS' => 'EX',
            'TIPUS_DESC' => 4, 'VALID_DESC' => 0, 'USOC_PAYMENT_MODEL' => $model, 'ENTITAT' => $model === 'ENTITY_FINANCING' ? 'USOC' : '',
            'A_PAGAR' => '10.00', 'PAGAMENT' => '0.00', 'FACTURA_RELACIONADA' => null, 'GENERAT' => 0,
            'DNI' => 'fixture', 'NOM' => 'Persona', 'COGNOMS' => 'Prova', 'INSC CURS' => '0', 'TIPUS_INSC' => null];
    }
    public function beginTransaction(): bool {$this->backup=[$this->row,$this->saved];$this->tx=true;return true;}
    public function inTransaction(): bool {return $this->tx;}
    public function commit(): bool {$this->tx=false;if($this->loseResponse){$this->loseResponse=false;throw new RuntimeException('LOST_RESPONSE_AFTER_COMMIT');}return true;}
    public function rollBack(): bool {[$this->row,$this->saved]=$this->backup;$this->tx=false;return true;}
    public function query(string $sql, ?int $fetchMode=null, mixed ...$args): PDOStatement|false {
        $this->sql[]=$sql;return new DenialStmt($this,$sql);
    }
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        $this->sql[]=$sql;return new DenialStmt($this,$sql);
    }
}
final class DenialStmt extends PDOStatement
{
    private int $changed=0;
    public function __construct(private DenialWeb $db, private string $sql) {}
    public function execute(?array $p=null): bool {
        if(str_starts_with($this->sql,'INSERT INTO usoc_secretary_denial_offer')){
            if($this->db->insertFails)throw new PDOException('fixture insert unavailable');
            if($this->db->saved)throw new RuntimeException('Duplicate offer insert');
            $this->db->saved=array_combine(['ID_INSC','IDPAG','REQUEST_ID','ORIGINAL_MODEL','ORIGINAL_AMOUNT','COURSE_YEAR','COURSE_MONTH','COURSE_CODE','ID_PREU','TARGET_TYPE','BASE_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT'],$p);
        } elseif(str_starts_with($this->sql,'UPDATE inscripcions')){
            if(!$this->db->loseCas && $this->db->row['VALID_DESC']===0 && $this->db->row['TIPUS_DESC']===4 && $p[3]===$this->db->row['USOC_PAYMENT_MODEL']){
                $this->db->row=array_replace($this->db->row,['VALID_DESC'=>2,'TIPUS_DESC'=>$p[0],'A_PAGAR'=>$p[1],'USOC_PAYMENT_MODEL'=>null,'ENTITAT'=>null]);
                ++$this->db->writes;$this->changed=1;
            }
        }
        return true;
    }
    public function fetchColumn(int $column=0): mixed {return str_contains($this->sql,"TABLE_NAME = 'inscripcions'")?'InnoDB':$this->db->offerEngine;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        if(str_contains($this->sql,'FROM usoc_secretary_denial_offer'))return $this->db->saved?[$this->db->saved]:[];
        if(str_contains($this->sql,'FROM curs'))return [['ID_PREU'=>10,'HORES'=>30]];
        if(str_contains($this->sql,'FROM preu '))return $this->db->bases;
        if(str_contains($this->sql,'FROM descomptes'))return $this->db->tariffs;
        if(str_contains($this->sql,'FROM inscripcions'))return [$this->db->row];
        if(str_contains($this->sql,'FROM commercial_operation'))return $this->db->effect==='commercial_operation'?[['UUID_OPERATION'=>'existing']]:[];
        throw new RuntimeException('Unexpected SELECT '.$this->sql);
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed {
        if(str_contains($this->sql,'WHERE DNI')){
            if($this->db->eligibilityFails)throw new PDOException('eligibility unavailable');
            return $this->db->ap?['ID'=>99]:false;
        }
        foreach(['redsys_payment_intent','usoc_financing_case','commercial_operation','factura_linia'] as $table){
            if(str_contains($this->sql,'FROM '.$table))return $this->db->effect===$table?['ID'=>1]:false;
        }
        throw new RuntimeException('Unexpected fetch');
    }
    public function rowCount(): int {return $this->changed;}
}
$pass=0;
$assert=static function(bool $ok,string $label)use(&$pass):void{if(!$ok)throw new RuntimeException('FAIL '.$label);++$pass;};
$reject=static function(callable $fn,string $label)use($assert):void{try{$fn();}catch(SifException|PDOException $e){$assert(true,$label);return;}throw new RuntimeException('FAIL accepted '.$label);};
$uuid='123e4567-e89b-42d3-a456-426614174000';
$writer=new UsocSecretaryLegacyWriter();$offers=new UsocSecretaryDenialOffer();
foreach (['AFFILIATE_DISCOUNT','ENTITY_FINANCING'] as $model) {
    $db = new DenialWeb($model);
    $db->row['USOC_PAYMENT_MODEL'] = null;
    $db->row['ENTITAT'] = '';
    $db->row['CONEGUT'] = $model === 'ENTITY_FINANCING' ? 'Altres: Curs gratüit USOC' : 'Cercador';
    $result = $writer->apply($db, 101, 2, $uuid);
    $assert($result['denial_offer']['original_model'] === $model, 'legacy denial keeps original route');
    $assert($db->row['A_PAGAR'] === '100.00' && $db->row['USOC_PAYMENT_MODEL'] === null, 'legacy denial pays full ordinary amount');
    $writer->apply($db, 101, 2, $uuid);
    $assert($db->writes === 1, 'legacy denial retry no economic rewrite');
}
foreach(['AFFILIATE_DISCOUNT','ENTITY_FINANCING'] as $model)foreach([false,true] as $ap){
    $db=new DenialWeb($model);$db->ap=$ap;
    $result=$writer->apply($db,101,2,$uuid);$offer=$result['denial_offer'];
    $assert($db->row['TIPUS_DESC']===($ap?1:0)&&$db->row['VALID_DESC']===2,'original denial reclassification');
    $assert($db->row['A_PAGAR']===($ap?'75.00':'100.00'),'full ordinary or AP price');
    $assert($db->row['USOC_PAYMENT_MODEL']===null&&$db->row['ENTITAT']===null,'no active USOC debtor');
    $assert($offer['student_amount']===$offer['net_amount']&&$offer['entity_amount']==='0.00','student assumes all net');
    $assert($db->saved['ORIGINAL_MODEL']===$model&&$db->saved['ORIGINAL_AMOUNT']==='10.00','original classification/price retained');
    $db->bases=[['IMPORT'=>'200.00']];$db->tariffs=[];$db->ap=!$ap;
    $again=$writer->apply($db,101,2,$uuid);
    $assert($db->writes===1&&$again['denial_offer']===$offer,'replay frozen, no catalogue re-evaluation');
    $reject(fn()=>$writer->apply($db,101,2,str_replace('4000','4001',$uuid)),'foreign request blocked');
    $reject(fn()=>$writer->apply($db,101,1,$uuid),'opposite decision blocked');
    $db->row['A_PAGAR']='1.00';$reject(fn()=>$writer->inspect($db,101),'offer amount drift');
}
foreach([['PAGAMENT'=>'0.01'],['FACTURA_RELACIONADA'=>'F-TEST'],['GENERAT'=>1],['DNI'=>'']] as $change){
    $db=new DenialWeb();$db->row=array_replace($db->row,$change);
    $reject(fn()=>$writer->apply($db,101,2,$uuid),'existing effect or missing identity');
    $assert(!$db->tx&&$db->saved===[]&&$db->row['VALID_DESC']===0,'no partial offer or mutation');
}
foreach(['missing AP','ambiguous AP','invalid AP','invalid base','missing base','insert failure','CAS loss','engine','eligibility error'] as $case){
    $db=new DenialWeb();$db->ap=true;
    if($case==='missing AP')$db->tariffs=[];
    if($case==='ambiguous AP')$db->tariffs[]=$db->tariffs[0];
    if($case==='invalid AP')$db->tariffs=[['PREU'=>'120.00']];
    if($case==='invalid base')$db->bases=[['IMPORT'=>'1e2']];
    if($case==='missing base')$db->bases=[];
    if($case==='insert failure')$db->insertFails=true;
    if($case==='CAS loss')$db->loseCas=true;
    if($case==='engine')$db->offerEngine='MyISAM';
    if($case==='eligibility error')$db->eligibilityFails=true;
    $reject(fn()=>$writer->apply($db,101,2,$uuid),$case);
    $assert(!$db->tx&&$db->saved===[]&&$db->row['TIPUS_DESC']===4,'transaction rollback '.$case);
}
$db=new DenialWeb();$db->loseResponse=true;
try{$writer->apply($db,101,2,$uuid);throw new RuntimeException('Missing injected crash');}
catch(RuntimeException $e){$assert($e->getMessage()==='LOST_RESPONSE_AFTER_COMMIT','commit response lost');}
$writer->apply($db,101,2,$uuid);$assert($db->writes===1,'crash recovery without second write');
foreach(['redsys_payment_intent','usoc_financing_case','commercial_operation','factura_linia'] as $table){
    $db=new DenialWeb();$db->effect=$table;
    $reject(fn()=>$offers->assertNoSifEffects($db,101,201),'existing SIF '.$table);
    $assert($db->writes===0,'SIF guard is read only');
}
$offers->assertNoSifEffects(new DenialWeb(),101,201);$assert(true,'no prior SIF effects');
putenv('SIF_ENV=development');putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
putenv('SIF_PAY_WEB_ROOT='.dirname(__DIR__,2).'/web/app');putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET='.str_repeat('fixture-only-',8));
foreach([0,1] as $type)foreach(['AFFILIATE_DISCOUNT','ENTITY_FINANCING'] as $model){
    $db=new Uc019DeliveryFixture($model,2);
    if($type===1){$db->row['TIPUS_DESC']=1;$db->row['A_PAGAR']='75.00';$db->offer['TARGET_TYPE']=1;$db->offer['DISCOUNT_AMOUNT']='25.00';$db->offer['NET_AMOUNT']='75.00';}
    $offer=$offers->validate($db,$db->row,$uuid);
    $plan=(new \Prisma\Sif\Service\UsocSecretaryNotificationPlan())->build(101,201,$model,2,'student@example.test',$uuid,$offer);
    $db->notice['PAYLOAD_JSON']=json_encode($plan['payload']);
    $loaded=(new UsocSecretaryNoticeDeliverySource())->load($db,$db,'fixture');
    $assert($loaded['denial_offer']===$offer&&$db->quoteReads===0,'denial notice uses replacement without USOC quote');
    $access=(new UsocSecretaryPaymentAccessService())->create($db,$db,101);
    $claims=UsocPaymentHandoffToken::verify(substr($access['url'],strlen('https://pay-dev.prisma.cat/pagament/')));
    UsocPaymentHandoffToken::assertEnrollment($claims,$db->row);
    $assert($claims['model']===($type===1?'DENIED_USOC_PRISMA':'DENIED_USOC_ORDINARY'),'denial access bound to target type');
    if($type===1){
        $context=['inscription'=>array_merge($db->row,['DATA_INSC'=>'2025-01-01']), 'course'=>['ID_PREU'=>10,'HORES'=>30,'NOM_CURS'=>'Test']];
        $price=(new LegacyPrismaStudentPriceSnapshotResolver())->resolve($db,$context);
        $assert($price['net_amount']==='75.00'&&$price['discount_amount']==='25.00','AP resolver uses new frozen offer, not original enrollment date');
    }
    $db->row['A_PAGAR']='1.00';
    $reject(fn()=>(new UsocSecretaryNoticeDeliverySource())->load($db,$db,'fixture'),'pre-SMTP price drift');
    $reject(fn()=>(new UsocSecretaryPaymentAccessService())->create($db,$db,101),'access price drift');
}
echo "UC019 denial ordinary/AP transaction, recovery, notice and access: {$pass} PASS / 0 FAIL (PDO model, no MySQL/SMTP)\n";

