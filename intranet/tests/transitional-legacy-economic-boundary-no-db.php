<?php
declare(strict_types=1);
// No constructors, DB, SMTP or private config: the first statement of
// each legacy economic method must reject before any external dependency.
require dirname(__DIR__).'/app/Intranet.php';
putenv('SIF_ENV=development');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
$cases=[
    'guardarDadesPagament_modalsresultatCerca'=>array_fill(0,11,null),
    'efectuarPagament'=>array_fill(0,8,null),
    'sendMsgValidatCurosDescomptes'=>[42,1],
];
foreach ([Intranet::class,IntranetProva::class] as $class) {
    $obj=(new ReflectionClass($class))->newInstanceWithoutConstructor();
    foreach ($cases as $method=>$args) {
        try {$obj->$method(...$args);}
        catch (RuntimeException $e) {
            if ($e->getCode()===409 && $e->getMessage()==='SHARED_PROJECTION_REQUIRES_CANONICAL_SIF') continue;
            throw $e;
        }
        throw new LogicException('Legacy direct economic writer escaped fence: '.$class.'::'.$method);
    }
}
echo "PASS 6 direct INTRA economic entrypoints refuse before any DB/SMTP\n";
