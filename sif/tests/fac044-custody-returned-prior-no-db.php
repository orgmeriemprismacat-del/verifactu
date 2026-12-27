<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\RedsysCustodyReturnedPriorGraph as G;
$roots=['a'=>7000,'b'=>5000];
$exits=['x'=>3000,'y'=>1000];
$edges=[['root'=>'a','exit'=>'x','cents'=>2000],['root'=>'b','exit'=>'x','cents'=>1000],['root'=>'a','exit'=>'y','cents'=>1000]];
if(G::net($roots,$exits,$edges)!==8000)throw new RuntimeException('Incorrect net');
$bad=[
    [$roots,$exits,[...$edges,$edges[0]]],
    [$roots,$exits,array_slice($edges,0,2)],
    [$roots,$exits,[...$edges,['root'=>'z','exit'=>'x','cents'=>2000]]],
    [['a'=>2000,'b'=>5000],$exits,$edges],
    [$roots,['x'=>2500,'y'=>1000],$edges],
    [$roots,$exits,[...$edges,['root'=>'a','exit'=>'z','cents'=>1]]],
    [$roots,$exits,[array_replace($edges[0],['cents'=>-2000]),$edges[1],$edges[2]]],
];
foreach($bad as [$r,$x,$e]){
    try{G::net($r,$x,$e);throw new RuntimeException('Unsafe prior graph accepted');}
    catch(DomainException $expected){}
}
echo "PASS 8 direct returned prior graph checks\n";
