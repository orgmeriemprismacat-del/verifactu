<?php
declare(strict_types=1);
if (!extension_loaded('mysqli')) {class mysqli_stmt {}}
require __DIR__.'/../app/inc/TransitionalLegacyWriterGuard.php';
require __DIR__.'/../app/inc/Cur010WebSharedWriter.php';
function check(bool $ok,string $label):void {if (!$ok) throw new RuntimeException($label);echo "PASS $label\n";}
putenv('SIF_ENV=development');putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
$valid='UPDATE `inscripcions` SET grup=? WHERE ID=?';
check(Cur010WebSharedWriter::policy($valid)===['WEB_ACADEMIC','ENROLLMENT_ID',2],'exact prepared academic scope');
check(Cur010WebSharedWriter::policy('SELECT * FROM inscripcions')===null,'read unaffected');
foreach (['UPDATE inscripcions SET grup=? WHERE IDPAG=?','UPDATE inscripcions SET grup=? WHERE ID=? OR 1=1',
    'UPDATE inscripcions SET PAGAMENT=? WHERE ID=?','UPDATE curs SET ESTAT=? WHERE ID_CURS=?',
    'UPDATE `regal` SET USAT=? WHERE ID=?','DELETE FROM respGrups WHERE IDPAG=?'] as $sql) {
    $rejected=false;try {Cur010WebSharedWriter::policy($sql);}catch(Throwable){$rejected=true;}
    check($rejected,'reject '.$sql);
}
$rejected=false;try {Cur010WebSharedWriter::assertRaw($valid);}catch(Throwable){$rejected=true;}
check($rejected,'raw mutation rejected');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
check(Cur010WebSharedWriter::policy($valid)===null,'existing OFF behavior unchanged');
echo "CUR010 shared WEB policy PASS\n";
