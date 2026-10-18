<?php

declare(strict_types=1);

// Exact source classes from INTRANET and SIF; no database, HTTP or flags.
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';
require dirname(__DIR__, 2) . '/sif/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/sif/src/Service/InvoiceBeforePaymentProvinceInput.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentProvinceInput;

$base=['action'=>'preview','entity_id'=>7,'inscription_ids'=>[11],
    'billing_country'=>'ES','billing_id_type'=>'NIF'];
$values=[
    ['Barcelona',true], ['  Girona  ',true], ['Àlava',true],
    [str_repeat('À',100),true], [str_repeat('À',101),false],
    [str_repeat('A',100),true], [str_repeat('A',101),false],
    ['A',false], ['',false], ['  ',false],
    ["\u{00A0}\u{00A0}",false], ["\u{200B}\u{200B}",false],
    ["\u{FEFF}\u{FEFF}",false], ["Bar\u{202E}celona",false],
    ["Par\u{FFFE}is",false], ["Par\u{FFFF}is",false],
    ["\xFF",false], ["Carrer\nBarcelona",false],
    ['<script>',false], [null,false], [true,false],
    [[],false], [123,false], ['ÀÁ',true],
];
$passed=0;
foreach($values as $index=>[$input,$expected]){
    $proxyStatus=null;$sifStatus=null;
    try {
        $got=SifUc004IssueRequestValidator::normalize(array_replace($base,['billing_province'=>$input]));
        $proxyStatus=['valid',$got['billing_province']];
    } catch (InvalidArgumentException $e){$proxyStatus=['invalid',$e->getCode()];}
    try {
        $got=InvoiceBeforePaymentProvinceInput::normalize($input);
        $sifStatus=['valid',$got];
    } catch (SifException $e){$sifStatus=['invalid',$e->getCode()];}
    if ($proxyStatus!==$sifStatus || ($proxyStatus[0]==='valid')!==$expected
        || ($proxyStatus[0]==='invalid' && $proxyStatus[1]!==422)) {
        throw new RuntimeException('UC087 province divergence at fixture '.$index
            .' INTRA='.json_encode($proxyStatus).' SIF='.json_encode($sifStatus));
    }
    ++$passed;
    echo "PASS province parity fixture {$index}\n";
}
if ($passed!==24) throw new RuntimeException('Province parity fixture count changed');
echo "UC087 province INTRANET/SIF parity: {$passed}/24 PASS\n";
