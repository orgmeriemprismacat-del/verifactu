<?php
declare(strict_types=1);
// Query regression over an in-memory synthetic dataset. This is NOT a MySQL,
// live WEB, collation, query-plan, connection, permissions or hosting test.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/CourseDuplicateReader.php';
if (!class_exists(SQLite3::class)) { fwrite(STDERR,"SQLite3 required\n"); exit(2); }
function checkDuplicates(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS $name\n";
}
$db = new SQLite3(':memory:');
$db->enableExceptions(true);
$db->createFunction('CONCAT', static fn(...$args) => in_array(null,$args,true) ? null : implode('', $args));
$db->exec('CREATE TABLE inscripcions (ID INTEGER PRIMARY KEY, `ANY` TEXT, MES TEXT, CURS TEXT, DNI TEXT,
    CORREU TEXT, DATA_INSC TEXT, `INSC CURS` TEXT, A_PAGAR REAL, PAGAMENT REAL, GENERAT INTEGER, COMENTARIS TEXT, usuari TEXT)');
$db->exec('CREATE TABLE informacio (CODI_CURS TEXT, DERIVA TEXT, ESTAT INTEGER)');
$db->exec("INSERT INTO informacio VALUES ('DERIVED','BASE',1),('INACTIVE','BASE',0)");
$insert = $db->prepare('INSERT INTO inscripcions VALUES (?,2026,12,?,?,\'fixture@example.invalid\',?,?,60,?, ?,?,?)');
function addDuplicate(SQLite3Stmt $stmt, int $id, string $course, string $dni, string $date,
    string $state='1', int $generated=0, ?string $marker='', ?string $user=null, ?int $paid=60): void {
    $values = [$id,$course,$dni,$date,$state,$paid,$generated,$marker,$user ?? $dni];
    foreach ($values as $i=>$value) $stmt->bindValue($i+1, $value);
    $stmt->execute()->finalize();
    $stmt->reset();
}
$recent='2026-12-29 10:00:00'; $old='2026-09-01 10:00:00';
addDuplicate($insert,1,'C1','A1',$recent,'0',paid:0);
addDuplicate($insert,2,'C1','A1',$recent);
addDuplicate($insert,3,'C2','B1',$recent);
addDuplicate($insert,4,'C2','B1-old',$old,'1',1);
addDuplicate($insert,5,'DERIVED','D1',$recent);
addDuplicate($insert,6,'BASE','D1',$old,'1',1);
addDuplicate($insert,21,'DERIVED','D1',$old); // DERIVAT takes precedence over DUPLICAT.
addDuplicate($insert,7,'C3','E1',$recent,'1',0,'REVISAT DUPLICAT');
addDuplicate($insert,8,'C3','E1',$recent);
addDuplicate($insert,9,'C4','F1',$recent,'1',0,null);
addDuplicate($insert,10,'C4','F1',$recent);
addDuplicate($insert,11,'C5','',$recent);
addDuplicate($insert,12,'C5','',$old);
addDuplicate($insert,13,'C6','G%',$recent);
addDuplicate($insert,14,'C6','GXYZ',$recent);
addDuplicate($insert,15,'C7','H1',$recent,paid:null);
addDuplicate($insert,16,'C7','H1',$old);
addDuplicate($insert,17,'INACTIVE','D1',$recent);
addDuplicate($insert,18,'C8','I1',$recent,'X');
addDuplicate($insert,19,'C8','I1',$recent);
addDuplicate($insert,20,'C9','J1','2026-11-30 00:00:00');
addDuplicate($insert,22,'C9','J1','2026-11-29 23:59:59');
addDuplicate($insert,23,'C2','B1',$old); // REALITZAT takes priority over DUPLICAT.
addDuplicate($insert,24,'C10','K1-new',$recent,user:'K1');
addDuplicate($insert,25,'C10','K1-old',$old,'1',1);
addDuplicate($insert,26,'C11','U_1',$recent);
addDuplicate($insert,27,'C11','UA1',$recent);
addDuplicate($insert,28,'C12','V!1',$recent);
addDuplicate($insert,29,'C12','V!1-extra',$old);
$original = CourseDuplicateReader::sql();
// SQLite has no MySQL INTERVAL syntax. Freeze only the date expression;
// CONCAT is supplied above. All predicates, ordering and LIMIT/OFFSET are actual SQL.
$sql = str_replace('DATE_SUB(CURDATE(), INTERVAL 30 DAY)', "'2026-11-30'", $original, $replacements);
checkDuplicates($replacements===1, 'fixture adapts only MySQL date expression');
function duplicateRows(SQLite3 $db, string $sql, int $offset=0): array {
    $query=$db->prepare($sql);
    $query->bindValue(1,$offset,SQLITE3_INTEGER);
    $result=$query->execute(); $rows=[];
    while ($row=$result->fetchArray(SQLITE3_ASSOC)) $rows[]=$row;
    $result->finalize(); $query->close();
    return $rows;
}
$rows = duplicateRows($db, $sql);
$reasons = array_column($rows,'motiu','id');
ksort($reasons);
checkDuplicates($reasons === [1=>'DUPLICAT',2=>'DUPLICAT',3=>'REALITZAT',5=>'DERIVAT',15=>'DUPLICAT',
    20=>'DUPLICAT',24=>'REALITZAT',28=>'DUPLICAT'],
    'legacy reasons, precedence, old peer, boundary, marker NULL, states, inactive and wildcard exclusions');
checkDuplicates((int)$rows[0]['pendent']===0 && (int)$rows[1]['pendent']===1, 'stable same-date ID ordering and unpaid row');
$row15 = array_column($rows,null,'id')[15];
checkDuplicates($row15['pagament']===null && (int)$row15['pendent']===1 &&
    ($row15['a_pagar'] - $row15['pagament']) > 0, 'legacy NULL payment arithmetic; raw WEB value preserved');
// Independently replay the original per-candidate lookup sequence from
// original/intranet/Intranet.php. Only date syntax is adapted.
// Omit the explicitly hardened empty/wildcard identity cases.
function legacyExists(SQLite3 $db, string $sql, array $params): bool {
    $stmt = $db->prepare($sql);
    foreach ($params as $i=>$value) $stmt->bindValue($i+1, $value);
    $res = $stmt->execute();
    $exists = $res->fetchArray(SQLITE3_ASSOC) !== false;
    $res->finalize(); $stmt->close();
    return $exists;
}
$candidates = $db->query("SELECT ID, CURS, DNI, usuari FROM inscripcions
    WHERE DATA_INSC >= '2026-11-30' AND (`INSC CURS`='0' OR `INSC CURS`='1')
    AND COMENTARIS NOT LIKE '%REVISAT DUPLICAT%' ORDER BY DNI,CURS,DATA_INSC DESC");
$legacy = [];
while ($i = $candidates->fetchArray(SQLITE3_ASSOC)) {
    if (in_array((int)$i['ID'],[11,12,13,14,26,27],true)) continue;
    $completed = 'SELECT `ANY`, MES FROM inscripcions WHERE CURS=? AND DNI LIKE ? AND GENERAT=1 AND ID != ?';
    $prefix = $i['usuari'].'%';
    if (legacyExists($db,$completed,[$i['CURS'],$prefix,$i['ID']])) {
        $legacy[$i['ID']]='REALITZAT'; continue;
    }
    $stmt = $db->prepare('SELECT DERIVA FROM informacio WHERE CODI_CURS=? AND ESTAT=1');
    $stmt->bindValue(1,$i['CURS']);
    $res=$stmt->execute(); $derived=$res->fetchArray(SQLITE3_ASSOC);
    $res->finalize(); $stmt->close();
    if ($derived!==false && $derived['DERIVA']!==null && $derived['DERIVA']!=='' &&
        legacyExists($db,$completed,[$derived['DERIVA'],$prefix,$i['ID']])) {
        $legacy[$i['ID']]='DERIVAT'; continue;
    }
    if (legacyExists($db,"SELECT `ANY`, MES FROM inscripcions WHERE CURS=? AND DNI LIKE ?
        AND (`INSC CURS`='0' OR `INSC CURS`='1') AND COMENTARIS NOT LIKE '%REVISAT DUPLICAT%' AND ID != ?",
        [$i['CURS'],$i['DNI'].'%',$i['ID']])) $legacy[$i['ID']]='DUPLICAT';
}
$candidates->finalize(); ksort($legacy);
checkDuplicates($legacy === $reasons, 'independent original lookup parity for valid identities');
for ($id=100;$id<153;$id++) addDuplicate($insert,$id,'CPAGE','ZZ-PAGE',$recent);
$first=duplicateRows($db,$sql);
$second=duplicateRows($db,$sql,50);
checkDuplicates(count($first)===51 && count($second)===11, '50+1 sentinel and next page');
checkDuplicates($first[50]['id']===$second[0]['id'] && count(array_intersect(array_column(array_slice($first,0,50),'id'),array_column($second,'id')))===0,
    'stable pagination without duplicate displayed rows');
echo "NOT VERIFIED: MySQL, hosting, HTTP, ACL, actual datasets and query plan\n";
