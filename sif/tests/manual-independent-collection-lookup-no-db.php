<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualIndependentTpvService;
foreach(['A2026/125','A-2026.125','A2026_001'] as $number){
    if(ManualIndependentTpvService::collectionInvoiceNumber($number)!==$number)throw new RuntimeException('Identity changed');
}
foreach([null,42,'',' A2026/125','A2026/125 ','A2026/%','A2026/*',"A2026/125\n",str_repeat('A',31),['A2026/125']] as $invalid){
    try{ManualIndependentTpvService::collectionInvoiceNumber($invalid);}
    catch(SifException $e){if($e->getCode()===422)continue;throw $e;}
    throw new RuntimeException('Invalid identity accepted');
}
echo "PASS exact invoice number contract (no DB)\n";
