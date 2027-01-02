<?php
declare(strict_types=1);
// Only ephemeral SQLite fixtures. No production config, writer, or flag.
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualLinkedCollectionCommand;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION];
$db=method_exists(PDO::class,'connect')?PDO::connect('sqlite::memory:',null,null,$options):new PDO('sqlite::memory:',null,null,$options);
if(method_exists($db,'createFunction'))$db->createFunction('DATABASE',static fn():string=>'web_dev',0);
else $db->sqliteCreateFunction('DATABASE',static fn():string=>'web_dev',0);
$db->exec('CREATE TABLE inscripcions (ID INTEGER PRIMARY KEY,IDPAG INTEGER,TIPUS_INSC TEXT,`INSC CURS` TEXT,A_PAGAR DECIMAL(10,2),PAGAMENT DECIMAL(10,2),FACTURA_RELACIONADA TEXT)');
$db->exec("INSERT INTO inscripcions VALUES(1,101,'I','0',60,0,NULL),(2,101,'I','C',60,0,NULL),(3,101,'I','X',60,0,NULL)");
$root=dirname(__DIR__);
$files=[
    'src/Service/ManualWorkspaceUc023Guard.php',
    'src/Service/ManualLinkedCollectionCommand.php',
    'src/Service/Uc023ManualCommercialSnapshotProducer.php',
    'public/api/students/economics.php',
    'src/Service/CourseCancellationIngressFence.php',
    'src/Service/ManualHistoricalReceiptFamily.php',
    'src/Service/ManualWorkspaceHistoricalFiscalCommand.php',
    'src/Service/ManualWorkspaceHistoricalReceiptCommand.php',
];
$predicate="(`INSC CURS` IS NULL OR `INSC CURS` NOT IN ('C','X') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),'') NOT IN ('','0'))";
$cases=[
    ['C',0,null,[1]],['X',0,'0',[1]],['X',0,'',[1]],['0',0,null,[1,2]],
    ['1',0,null,[1,2]],['M',0,null,[1,2]],['D',0,null,[1,2]], [null,0,null,[1,2]],
    ['C',1,null,[1,2]],['X',0,'F-EXISTING',[1,2]],['C',null,null,[1,2]],
];
$count=0;
foreach($files as $file){
    $source=str_replace("\\'","'",file_get_contents($root.'/'.$file));
    check(preg_match('/'.preg_quote($predicate,'/').'/',$source,$m)===1,'actual scope predicate missing: '.$file);
    $query=$db->prepare('SELECT ID FROM inscripcions WHERE IDPAG=? AND '.$m[0].' ORDER BY ID');
    foreach($cases as [$state,$paid,$ref,$expected]){
        $db->prepare('UPDATE inscripcions SET `INSC CURS`=?,PAGAMENT=?,FACTURA_RELACIONADA=? WHERE ID=2')->execute([$state,$paid,$ref]);
        $query->execute([101]);check(array_map('intval',$query->fetchAll(PDO::FETCH_COLUMN))===$expected,$file.' '.json_encode([$state,$paid,$ref]));$count++;
    }
}
$environment=getenv('SIF_ENV');putenv('SIF_ENV=development'); // isolated interpreter; no flags
try{
    $owner=new ManualLinkedCollectionCommand();
    $payload=['idpag'=>101,'manual_linked_scope'=>['id_insc'=>1,'net'=>'60.00','paid'=>'0.00']];
    foreach($cases as [$state,$paid,$ref,$expected]){
        $db->prepare('UPDATE inscripcions SET `INSC CURS`=?,PAGAMENT=?,FACTURA_RELACIONADA=? WHERE ID=2')->execute([$state,$paid,$ref]);
        $admitted=true;
        try{$owner->assertWeb($db,$payload);}catch(SifException $e){if($e->getCode()!==409)throw $e;$admitted=false;}
        check($admitted===($expected===[1]),'real collection guard '.json_encode([$state,$paid,$ref]));$count++;
    }
    $db->exec("UPDATE inscripcions SET `INSC CURS`='C',PAGAMENT=0,FACTURA_RELACIONADA=NULL WHERE ID=2");
    $db->exec("UPDATE inscripcions SET `INSC CURS`='X' WHERE ID=1");
    try{$owner->assertWeb($db,$payload);throw new RuntimeException('Cancelled anchor accepted');}catch(SifException $e){check($e->getCode()===409,'cancelled anchor conflict');$count++;}
}finally{putenv($environment===false?'SIF_ENV':'SIF_ENV='.$environment);}
echo "Manual CURS C/X SQL and actual collection boundary: $count PASS\n";
