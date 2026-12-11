<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetDevPresence.php';
foreach ([[null,0,'Visible recentment'],[null,120,'Visible recentment'],[null,121,'Sense senyal recent'],[null,600,'Sense senyal recent'],[null,601,'No detectada'],['2026-12-11 00:00:00',0,'Sessió tancada']] as [$logout,$age,$expected]) {
    if (IntranetDevPresence::status($logout,$age) !== $expected) throw new RuntimeException('Presence status mismatch');
}
foreach ([[null,false],[0,false],['8200',false],[10001,false],[10000,true],[8200,true],[8199,false]] as [$seen,$expected]) {
    if (IntranetDevPresence::sessionFresh($seen,10000) !== $expected) throw new RuntimeException('Session freshness mismatch');
}
$req=['REQUEST_METHOD'=>'GET','SCRIPT_FILENAME'=>'/htdocs/public/registre-accessos.php','HTTP_SEC_FETCH_DEST'=>'document'];
if (!IntranetDevPresence::isNavigation($req,[])) throw new RuntimeException('Document not observed');
if (IntranetDevPresence::isNavigation($req,['fragment'=>'1'])) throw new RuntimeException('Poll incorrectly recorded');
foreach (['iframe','frame'] as $destination) {
    if (!IntranetDevPresence::isNavigation(array_replace($req,['HTTP_SEC_FETCH_DEST'=>$destination]),[])) throw new RuntimeException('Frame document not observed');
}
foreach (['empty','image','script'] as $destination) {
    if (IntranetDevPresence::isNavigation(array_replace($req,['HTTP_SEC_FETCH_DEST'=>$destination]),[])) throw new RuntimeException('Background request incorrectly recorded');
}
if (IntranetDevPresence::isNavigation(array_replace($req,['REQUEST_METHOD'=>'POST']),[])) throw new RuntimeException('POST incorrectly recorded');
if (IntranetDevPresence::isNavigation(array_replace($req,['SCRIPT_FILENAME'=>'/htdocs/public/ajax/query.php']),[])) throw new RuntimeException('AJAX incorrectly recorded');
putenv('INTRA_DEV_PRESENCE_ENABLED=0');
if (IntranetDevPresence::enabled()) throw new RuntimeException('Unexpected activation');
if (IntranetDevPresence::pageTag() !== '' || IntranetDevPresence::pageTag('invalid') !== ''
    || IntranetDevPresence::formPageTag(true) !== '' || IntranetDevPresence::formPageTag(false) !== '') {
    throw new RuntimeException('Disabled monitor emitted script');
}
echo "Presence status cases OK\n";
