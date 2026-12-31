<?php
declare(strict_types=1);
define('PRISMA_WEB_PHASE2_LIBRARY',true);
require_once dirname(__DIR__).'/web-prod-phase2-prepare-cron.php';
function p2(bool $ok):void{if(!$ok)throw new RuntimeException('phase2 assertion');}
$spec=['pk'=>['ID'],'cols'=>['ID','DNI','IDPAG','FACTURA_RELACIONADA','antibug']];
$src=['ID'=>'15','DNI'=>'12345678Z','IDPAG'=>'33','FACTURA_RELACIONADA'=>'109','antibug'=>'2026-01-01 00:00:00'];
$defaults=['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null,'PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];
$prod=$src+$defaults;$dev=$prod;$dev['TIPUS_DOCUMENT']='DNI';$dev['PAIS_EMISSOR_DOCUMENT']='ES';
$dev['PAIS_DOMICILI']='ES';$dev['USOC_PAYMENT_MODEL']='ENTITY_FINANCING';
$owner=MigrationInitialSource::digest($src,$spec['cols']);
$x=MigrationWebProdPhase2::document($src,$dev,$prod,$owner,$spec);
p2($x['status']==='DOCUMENT_FIELDS_CANDIDATE'&&$x['after']===['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']);
p2($x['proof']==='ORIGINAL_CHECKSUM_AND_DEV'&&count($x['review'])===2&&!str_contains(json_encode($x),'12345678Z'));
p2(!isset($x['after']['PAIS_DOMICILI'])&&!isset($x['after']['USOC_PAYMENT_MODEL']));
p2(MigrationWebProdPhase2::document($src,null,$prod,$owner,$spec)['status']==='DEV_MISSING');
p2(MigrationWebProdPhase2::document($src,$dev,$prod,null,$spec)['status']==='PROD_ORIGIN_REVIEW');
$bad=$prod;$bad['antibug']='different';p2(MigrationWebProdPhase2::document($src,$dev,$bad,$owner,$spec)['status']==='PROD_ORIGIN_REVIEW');
$bad=$dev;$bad['FACTURA_RELACIONADA']='110';p2(MigrationWebProdPhase2::document($src,$bad,$prod,$owner,$spec)['status']==='DEV_IDENTITY_REVIEW');
$bad=$dev;$bad['TIPUS_DOCUMENT']='NIE';p2(MigrationWebProdPhase2::document($src,$bad,$prod,$owner,$spec)['status']==='DEV_DOCUMENT_CONFLICT');
$bad=$prod;$bad['PAIS_EMISSOR_DOCUMENT']='FR';p2(MigrationWebProdPhase2::document($src,$dev,$bad,$owner,$spec)['status']==='PROD_DOCUMENT_CONFLICT');
$filled=array_replace($prod,$x['after']);p2(MigrationWebProdPhase2::document($src,$dev,$filled,$owner,$spec)['status']==='ALREADY_PRESENT');
$bad=$src;$bad['DNI']='12345678A';$dest=$bad+$defaults;p2(MigrationWebProdPhase2::document($bad,$dest,$dest,MigrationInitialSource::digest($bad,$spec['cols']),$spec)['status']==='DOCUMENT_NOT_INFERABLE');
p2(MigrationWebProdPhase2::document($src,$prod,$prod,$owner,$spec)['proof']==='ORIGINAL_CHECKSUM');
p2(MigrationWebProdPhase2::projectionStatus([['K'=>'1']],[],['K'])==='MISSING_PROD_PROOF_REQUIRED');
p2(MigrationWebProdPhase2::projectionStatus([['K'=>'1']],[['K'=>'1']],['K'])==='SAME_COMPARED_VALUES_NOT_CERTIFIED');
p2(MigrationWebProdPhase2::projectionStatus([['K'=>'1']],[['K'=>'2']],['K'])==='PROD_DIFFERENT_REVIEW');
p2(MigrationWebProdPhase2::projectionStatus([['K'=>'1'],['K'=>'1']],[],['K'])==='AMBIGUOUS_NATURAL_KEY');
p2(!isset(MigrationWebProdPhase2::HISTORY['fact_rels'])&&!isset(MigrationWebProdPhase2::HISTORY['web_sif_resource_link']));
p2(count(MigrationWebProdPhase2::policies())===22);
// Execution identity and reader identity are intentionally different domains.
$identity=['db'=>'web','server'=>'12345678-1234-1234-1234-123456789abc','account'=>'reader@example'];
$ep=MigrationWebProdPhase2::executionPin($identity,'web');
p2($ep===MigrationInitialSource::hash(['schema'=>'web','server'=>$identity['server'],'account'=>$identity['account']]));
$rp=hash('sha256',json_encode([['host'=>'db','port'=>'3306','db'=>'web','account'=>$identity['account']]],JSON_THROW_ON_ERROR));
p2($ep!==$rp);
MigrationWebProdPhase2::verifyProdPins($ep,$ep,$rp,$rp);
MigrationWebProdPhase2::verifyProdPins($ep,$ep,'',$rp);
foreach([
    [[$ep,$ep,$ep,$rp],'PHASE2_PROD_READER_PIN'],
    [[$ep,$rp,$rp,$rp],'PHASE2_PROD_EXECUTION_PIN'],
    [[$ep,$ep,'not-a-pin',$rp],'PHASE2_PROD_PIN_FORMAT'],
] as [$args,$code]){
    try{MigrationWebProdPhase2::verifyProdPins(...$args);p2(false);}
    catch(DomainException $e){p2($e->getMessage()===$code);}
}
try{MigrationWebProdPhase2::executionPin($identity,'web_prisma');p2(false);}
catch(DomainException $e){p2($e->getMessage()==='PHASE2_PROD_IDENTITY');}
$tmp=sys_get_temp_dir().'/web-phase2-boot-'.bin2hex(random_bytes(5));
try{
    MigrationWebProdPhase2::bootDir($tmp);
    MigrationWebProdPhase2::bootReport($tmp,'ERROR','GESTIO_CONFIG','PHASE2_GESTIO_CONFIG_MISSING','test-phase2-run');
    $b=json_decode(file_get_contents($tmp.'/boot-report.json'),true,64,JSON_THROW_ON_ERROR);
    p2($b['status']==='ERROR'&&$b['stage']==='GESTIO_CONFIG'&&$b['code']==='PHASE2_GESTIO_CONFIG_MISSING'&&$b['go']==='NO_GO');
    p2((fileperms($tmp.'/boot-report.json')&0777)===0600);
}finally{
    if(is_file($tmp.'/boot-report.json'))unlink($tmp.'/boot-report.json');
    if(is_dir($tmp))rmdir($tmp);
}
echo "WEB PROD PHASE2 PASS\n";
