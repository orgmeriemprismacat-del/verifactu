<?php

declare(strict_types=1);

// Real UC004 INTRANET and SIF validators, no HTTP/HMAC/DB/secrets.
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';
require dirname(__DIR__, 2) . '/sif/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/sif/src/Service/InvoiceBeforePaymentProvinceInput.php';
require dirname(__DIR__, 2) . '/sif/src/Service/InvoiceBeforePaymentRecipientInput.php';
require dirname(__DIR__, 2) . '/sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator as SifInput;
$base=['action'=>'preview','entity_id'=>7,'inscription_ids'=>[11],
    'billing_country'=>'ES','billing_id_type'=>'NIF','observations'=>''];
$passed=0;
$pass=static function(string $name, callable $run)use(&$passed):void{
    if($run()!==true)throw new RuntimeException('FAIL '.$name);
    echo "PASS {$name}\n";++$passed;
};
$roundtrip=static function(array $input)use($pass):array{
    $proxy=SifUc004IssueRequestValidator::normalize($input);
    $wire=$proxy;
    $wire['contract_version']='UC004-V2';
    $sif=SifInput::normalize($wire);
    foreach(['billing_country','billing_id_type','billing_id_country',
        'billing_document','billing_province'] as $field){
        if(array_key_exists($field,$proxy)){
            if(($sif['context'][$field]??null)!==$proxy[$field])
                throw new RuntimeException('INTRA/SIF changed '.$field);
        }elseif(array_key_exists($field,$sif['context'])){
            throw new RuntimeException('SIF invented '.$field);
        }
    }
    if($proxy['action']!==$sif['action']
        || $proxy['inscription_ids']!==$sif['inscription_ids']
        || $proxy['entity_id']!==$sif['entity_id']
        || $proxy['expected_fingerprint']!==$sif['expected_fingerprint'])
        throw new RuntimeException('INTRA/SIF changed signed scope or action');
    return [$proxy,$sif];
};
$pass('plain ES fiscal preview unchanged',static function()use($base,$roundtrip):bool{
    [$proxy,$sif]=$roundtrip($base);return !isset($sif['context']['billing_document']);
});
$pass('explicit corrected ES number survives both validators',static function()use($base,$roundtrip):bool{
    [$proxy,$sif]=$roundtrip($base+['billing_document'=>'B12345674']);
    return $sif['context']['billing_document']==='B12345674';
});
$pass('foreign NIF domicile independent of document country',static function()use($base,$roundtrip):bool{
    $input=array_replace($base,['billing_country'=>'FR','billing_document'=>'12345678Z']);
    [$proxy,$sif]=$roundtrip($input);return !isset($sif['context']['billing_id_country']);
});
$pass('IDOtro case preserved across both parsers',static function()use($base,$roundtrip):bool{
    $input=array_replace($base,['billing_country'=>'FR','billing_id_type'=>'03',
        'billing_id_country'=>'DE','billing_document'=>'pA-1234/7']);
    [$proxy,$sif]=$roundtrip($input);return $sif['context']['billing_document']==='pA-1234/7';
});
$pass('100-char multibyte province survives both parsers',static function()use($base,$roundtrip):bool{
    $input=$base+['billing_province'=>str_repeat('À',100)];
    [$proxy,$sif]=$roundtrip($input);return $sif['context']['billing_province']===str_repeat('À',100);
});
$pass('corrected NIF stays in accepted V2 confirmation',static function()use($base,$roundtrip):bool{
    $input=array_replace($base,['action'=>'confirm','confirmed_fiscal_snapshot'=>true,
        'expected_fingerprint'=>str_repeat('A',64),'billing_document'=>'B12345674']);
    [$proxy,$sif]=$roundtrip($input);
    return $proxy['confirmed_fiscal_snapshot']===true
        && $sif['expected_fingerprint']===str_repeat('a',64);
});
$pass('SIF explicitly rejects corrected document sent using V1',static function()use($base):bool{
    $wire=array_replace($base,['contract_version'=>'UC004-V1','billing_document'=>'B12345674']);
    try{SifInput::normalize($wire);}catch(SifException $e){return $e->getCode()===422;}
    return false;
});
$pass('SIF rejects V1 fiscal confirmation even without corrected document',static function()use($base):bool{
    $wire=array_replace($base,['contract_version'=>'UC004-V1','action'=>'confirm',
        'confirmed_fiscal_snapshot'=>true,'expected_fingerprint'=>str_repeat('a',64)]);
    try{SifInput::normalize($wire);}catch(SifException $e){return $e->getCode()===422;}
    return false;
});
foreach([null,"\u{200B}",'<ID>',str_repeat('A',21)] as $index=>$invalid){
    $pass('both sides reject invalid corrected ID '.$index,static function()use($base,$invalid):bool{
        $data=$base+['billing_document'=>$invalid];
        $proxyReject=false;$sifReject=false;
        try{SifUc004IssueRequestValidator::normalize($data);}catch(InvalidArgumentException $e){$proxyReject=$e->getCode()===422;}
        try{SifInput::normalize($data+['contract_version'=>'UC004-V2']);}catch(SifException $e){$sifReject=$e->getCode()===422;}
        return $proxyReject&&$sifReject;
    });
}
if($passed!==12)throw new RuntimeException('UC087 dual-parser fixture count changed');
echo "UC087 proxy/SIF classified document parity: {$passed}/12 PASS\n";
