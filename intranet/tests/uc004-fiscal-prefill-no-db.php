<?php
declare(strict_types=1);
require __DIR__.'/../app/Uc004EntityFiscalPrefill.php';
$legacy=['name'=>'Entitat','nif'=>'12345678Z','address'=>'Carrer','cp'=>'08912','city'=>'Badalona'];
$check = static function(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS ".$name.PHP_EOL;
};
$p=Uc004EntityFiscalPrefill::prepare($legacy,null,true);
$check($p['province']==='Barcelona' && $p['country']==='ES' && $p['source']==='POSTCODE_PROPOSAL','legacy proposal');
$p=Uc004EntityFiscalPrefill::prepare($legacy,['province'=>'Girona','country'=>'ES','id_type'=>'NIF'],true);
$check($p['province']==='Girona' && $p['source']==='ENTITY','stored value wins');
$p=Uc004EntityFiscalPrefill::prepare($legacy,['province'=>'','country'=>'FR','id_type'=>'03'],true);
$check($p['province']==='' && $p['country']==='FR' && $p['id_type']==='03','no Spanish inference for foreign party');
$p=Uc004EntityFiscalPrefill::prepare($legacy,null,false);
$check($p['country']==='' && $p['province']==='' && $p['source']==='UNAVAILABLE','unavailable read not misrepresented');
$p=Uc004EntityFiscalPrefill::prepare(array_replace($legacy,['cp'=>'99999']),null,true);
$check($p['country']==='' && $p['province']==='','invalid postal prefix');
$p=Uc004EntityFiscalPrefill::prepare(array_replace($legacy,['cp'=>'01001']),null,true);
$check($p['province']==='Álava','leading zero prefix');
$p=Uc004EntityFiscalPrefill::prepare(array_replace($legacy,['nif'=>'FOREIGN']),null,true);
$check($p['country']==='' && $p['province']==='','foreign document does not imply Spain');
