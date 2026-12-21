<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/inc/TransitionalCourseLegacyGuard.php';
function check(bool $ok):void {if (!$ok) throw new LogicException('Unexpected CURS legacy cutover policy');}
foreach (['development','preproduction','production','test'] as $env) {
    putenv('SIF_ENV='.$env);
    foreach (['0','1'] as $flag) {
        putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV='.$flag);
        $required=$env==='development'&&$flag==='1';
        foreach ([false,true] as $cutover) foreach ([false,true] as $drain) {
            check(TransitionalCourseLegacyGuard::permitsCheckout($cutover,$drain)===(!$required||($cutover&&$drain)));
            $status=$cutover&&$drain?410:((!$cutover&&$drain)||$required?503:null);
            check(TransitionalCourseLegacyGuard::callbackStatus($cutover,$drain)===$status);
        }
    }
}
$root=dirname(__DIR__,2);
$mirror=$root.'/sif/private/checkout-release/';
$manifest=json_decode(file_get_contents($mirror.'release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
$hashes=array_column($manifest['files'],'sha256','path');
foreach ([
    'PagamentCursAutomatic.php'=>'web/app/PagamentCursAutomatic.php',
    'pagina_efectuar_pagament_automatic.php'=>'web/public/pagina_efectuar_pagament_automatic.php',
    'realitzaPagamentAutomatic.php'=>'web/public/realitzaPagamentAutomatic.php',
    'inc/TransitionalCourseLegacyGuard.php'=>'web/app/inc/TransitionalCourseLegacyGuard.php',
] as $dest=>$source) check(hash_file('sha256',$root.'/'.$source)===$hashes[$dest]
        && hash_file('sha256',$mirror.$dest)===$hashes[$dest]);
echo "PASS 32 DEV/PRE/PROD/TEST cutover combinations and 4 PAY mirror digests\n";
