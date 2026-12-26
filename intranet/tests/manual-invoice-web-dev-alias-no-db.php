<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetLegacyDatabaseConfig.php';
$method=new ReflectionMethod(IntranetLegacyDatabaseConfig::class,'sameDevWebDsn');
$settings=['name'=>'web_dev','host'=>'localhost','port'=>3306];
foreach ([
 ['mysql:host=localhost;dbname=web_dev;charset=utf8mb4',true],
 ['mysql:host=localhost;port=3306;dbname=web_dev',true],
 ['mysql:host=localhost;dbname=sif_dev',false],
 ['mysql:host=localhost;dbname=intra_dev',false],
 ['mysql:host=localhost;dbname=web_pre',false],
 ['mysql:host=other;dbname=web_dev',false],
 ['mysql:host=localhost;port=3307;dbname=web_dev',false],
 ['mysql:host=localhost;dbname=web_dev;dbname=sif_dev',false],
 ['mysql:host=localhost;dbname=web_dev;unix_socket=/tmp/mysql.sock',false],
 ['',false],
] as [$dsn,$expected]){
 if($method->invoke(null,$dsn,$settings)!==$expected)throw new RuntimeException('Unexpected WEB alias classification');
}
echo "Manual invoice DEV WEB DSN alias boundary: PASS\n";
