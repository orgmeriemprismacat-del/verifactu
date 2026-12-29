<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/inc/WebReadOnlySession.php';
require dirname(__DIR__).'/app/ConnexioBBDD_PreparedStatment.php';

function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function denied(callable $fn, string $label): void {
    try { $fn(); } catch (RuntimeException|LogicException $e) { return; }
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
$allowed = [
    'SELECT ID FROM amigable WHERE URL=?',
    'SELECT TITLE, AUTHOR, DESCRIPCIO FROM meta WHERE ID=?',
    'SELECT LINK FROM canonica WHERE ID=?',
    "SELECT i.ID, COALESCE(SUM(p.PAGAMENT),0) FROM inscripcions i LEFT JOIN inscripcions p ON p.IDPAG=i.IDPAG WHERE i.`INSC CURS` IN ('0','1','M') GROUP BY i.ID",
    'SELECT DATE_FORMAT(CURRENT_TIMESTAMP(), \'%Y-%m-%d %H:%i:%s\')',
    "SELECT 'a; INTO OUTFILE -- text' AS label",
    "SELECT COUNT(*) FROM curs WHERE DATAI<=CURRENT_DATE AND ESTAT<>'0'",
    'SELECT * FROM (SELECT ID FROM curs) AS c',
    'SELECT CASE WHEN COUNT(*)=0 THEN 1 ELSE 0 END FROM curs',
];
$blocked = [
    'UPDATE inscripcions SET PAGAMENT=1',
    'INSERT INTO inscripcions (ID) VALUES (1)',
    'DELETE FROM factura WHERE ID=1',
    'CALL issue_invoice()',
    'SET SESSION TRANSACTION READ WRITE',
    'COMMIT',
    'SELECT 1; UPDATE inscripcions SET PAGAMENT=1',
    "SELECT 1 INTO OUTFILE '/tmp/file'",
    "SELECT 1 INTO DUMPFILE '/tmp/file'",
    'SELECT @x:=1',
    'SELECT 1 INTO @x',
    'SELECT * FROM inscripcions FOR UPDATE',
    'SELECT * FROM inscripcions FOR SHARE',
    'SELECT * FROM inscripcions LOCK IN SHARE MODE',
    'SELECT /*!50000 GET_LOCK(?,5) */ 1',
    'SELECT /*+ SET_VAR(optimizer_switch=1) */ 1',
    'SELECT GET_LOCK(?,5)',
    'SELECT RELEASE_LOCK(?)',
    'SELECT LOAD_FILE(?)',
    'SELECT private_function()',
    'SELECT otherdb.ABS(1)',
    'SELECT * FROM otherdb.inscripcions',
    'SELECT * FROM curs, otherdb.inscripcions',
    'SELECT * FROM `otherdb`.`inscripcions`',
    'SELECT * FROM curs JOIN otherdb.inscripcions ON 1=1',
    'SELECT * FROM (SELECT * FROM otherdb.inscripcions) x',
    'SELECT `private_function`()',
    "SELECT 'abc\\' INTO OUTFILE 'x'",
    'SELECT 1 -- comment',
    'SELECT 1 # comment',
];
foreach ($allowed as $query) WebReadOnlySession::assertSelect($query);
foreach ($blocked as $query) denied(static fn()=>WebReadOnlySession::assertSelect($query), $query);
foreach (['query','multi_query','commit','rollback','begin_transaction','real_query','change_user'] as $method) {
    check(!method_exists(WebReadOnlySession::class,$method),'Native connection API leaked: '.$method);
}
check(!method_exists(WebReadOnlyStatement::class,'prepare'),'Reprepare must not be possible');
check((new ReflectionClass(WebReadOnlySession::class))->getConstructor()->isPrivate(),'Reader requires verified open');
putenv('SIF_ENV=test');
putenv('WEB_DB_NAME=sif_legacy_test');
putenv('WEB_DB_HOST=localhost');
putenv('WEB_DB_USER=test');
putenv('WEB_DB_PASSWORD=test');
$reader = new ConnexioBBDDSTMT('READ_ONLY');
foreach (['lastInsertId','beginTransaction','commitTransaction','rollbackTransaction','reserveIdPag','releaseIdPag'] as $method) {
    denied(static fn()=>$reader->$method(), $method);
}
denied(static fn()=>$reader->reserveNamedLock('x'), 'reserveNamedLock');
denied(static fn()=>$reader->releaseNamedLock('x'), 'releaseNamedLock');
denied(static fn()=>$reader->prepare('SELECT 1'), 'reader not connected');
$root=dirname(__DIR__,2);
foreach ([
    'web/app/inc/buscarMetaTagsStmt.php','web/app/inc/buscarMetaTagsStmtCursos.php',
    'web/app/inc/buscarPaginaStmt.php','web/app/Curs.php','web/app/Pack.php',
    'web/app/DescompteGrup.php','web/app/inc/PublicPrismaSummary.php',
    'web/public/ajax/mostrar_footer_2.php','web/public/ajax/enviamentPubli.php',
    'web/public/ajax/mostrar_confirmacio_inscripcio_grup.php',
] as $path) check(str_contains(file_get_contents($root.'/'.$path),"new ConnexioBBDDSTMT('READ_ONLY')"),$path);
foreach (['enviarInscripcio.php','enviarInscripcioPack.php','enviarInscripcioAfiliat.php','enviarInscripcioTaller.php'] as $file) {
    $source=file_get_contents($root.'/web/public/ajax/'.$file);
    check(str_contains($source,"new ConnexioBBDDSTMT('ENROLLMENT')"),'Enrollment writer changed: '.$file);
}
echo 'PASS '.count($allowed).' permitted SELECTs, '.count($blocked)." rejected SQL shapes, writer/reader API and routing contracts (offline)\n";
