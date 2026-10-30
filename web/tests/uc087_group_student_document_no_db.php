<?php
declare(strict_types=1);
// PREPARED ONLY. Native execution deferred; no connection or environment access.
require_once dirname(__DIR__) . '/app/DescompteGrup.php';

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new LogicException($label);
    ++$checks;
};
$group = new DescompteGrup('desktop');
$group->afegirDadesAlumne('Nom','Cognom',' ab.cd/12-34 ','600000000',
    'student@example.test','Address','08001','City','Profile','Degree','Comment','PASSAPORT','fr');
$property = new ReflectionProperty(DescompteGrup::class, 'dadesGrup');
$rows = $property->getValue($group);
$check(count($rows[0]) === 13, 'Document metadata appended to unchanged legacy row');
$check($rows[0][2] === 'AB.CD/12-34' && $rows[0][10] === 'Comment'
    && $rows[0][11] === 'PASSAPORT' && $rows[0][12] === 'FR',
    'Staging canonicalizes only document and appended metadata');
$doc = Uc087GroupStudentDocument::fromParticipant($rows[0]);
$check($doc === ['type'=>'PASSAPORT','country'=>'FR','number'=>'AB.CD/12-34'],
    'Final participant validation agrees with staged payload');
$check(count(Uc087GroupStudentDocument::map([$rows[0],$rows[0]])) === 1,
    'Exact repeated number remains for original UC107 duplicate-batch guard');
foreach ([
    array_slice($rows[0], 0, 11), // Historical untyped session is replay-only.
    array_replace($rows[0], [11=>'NIE']),
    array_replace($rows[0], [12=>'ZZ']),
    array_replace($rows[0], [2=>str_repeat('A',31)]),
    array_replace($rows[0], [2=>'ab.cd/12-34']),
] as $row) {
    try {
        Uc087GroupStudentDocument::fromParticipant($row);
        throw new LogicException('Missing/invalid/changed typed metadata accepted');
    } catch (InvalidArgumentException $error) {
        $check(str_starts_with($error->getMessage(),'UC087_'), 'New enrollment refuses old or invalid document');
    }
}
foreach ([[11=>'DOC_ID_ESTRANGER'],[12=>'DE']] as $change) {
    try {
        Uc087GroupStudentDocument::map([$rows[0],array_replace($rows[0],$change)]);
        throw new LogicException('Same-number conflicting metadata overwrote map');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION',
            'Cross-type/country collision fails before locks/effects');
    }
}
$group->afegirDadesAlumne('Other','Student','Z1234567R','600000000',
    'other@example.test','Address','08001','City','Profile','Degree','', 'NIE','ES');
$rows = $property->getValue($group);
$check(count(Uc087GroupStudentDocument::map($rows)) === 2, 'Distinct participants retain their own document classification');
// Unconnected native mysqli (or a minimal type stub) proves the map refuses
// missing/mismatched identities before reaching any SQL method.
if (!class_exists('mysqli', false)) { class mysqli {} }
final class Uc087GroupMapFakeMysqli extends mysqli
{
    public function __construct() {} // Deliberately never opens a connection.
}
$db = new Uc087GroupMapFakeMysqli();
$map = Uc087GroupStudentDocument::map($rows);
$store = new Uc107MysqliEnrollmentMutexStore($db, null, $map);
try {
    $store->hasMatchingEnrollment(['dni'=>'UNLISTED']);
    throw new LogicException('Missing typed group identity reached SQL');
} catch (RuntimeException $error) {
    $check($error->getMessage() === 'UC087_TYPED_IDENTITY_MAP_MISSING', 'Unknown number cannot use an untyped group lookup');
}
try {
    new Uc107MysqliEnrollmentMutexStore($db, null, ['WRONG_KEY'=>$doc]);
    throw new LogicException('Mismatched document map accepted');
} catch (InvalidArgumentException $error) {
    $check($error->getMessage() === 'UC087_TYPED_IDENTITY_MAP_INVALID', 'Map keys must equal the canonical document number');
}
$single = new Uc107MysqliEnrollmentMutexStore($db, $doc);
try {
    $single->hasMatchingEnrollment(['dni'=>'DIFFERENT']);
    throw new LogicException('Single document mismatched lookup reached SQL');
} catch (RuntimeException $error) {
    $check($error->getMessage() === 'UC087_TYPED_IDENTITY_NUMBER_CHANGED', 'Typed number must equal lookup number before SQL');
}
$source = file_get_contents(dirname(__DIR__) . '/app/DescompteGrup.php');
$replayAt = strpos($source, 'if ($completedGroupToken !== null)');
$schemaAt = strpos($source, 'Uc087EnrollmentSchemaGuard::assertReady(');
$locksAt = strpos($source, '$uc107GroupBatch = Uc107EnrollmentBatchScope::begin(');
$reserveAt = strpos($source, '$idPag = $connexio->reserveIdPag();');
$check($replayAt !== false && $schemaAt > $replayAt && $locksAt > $schemaAt && $reserveAt > $locksAt,
    'Original proven replay precedes new typed schema and academic-lock path');
$check(str_contains($source, 'DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, ADRECA'),
    'Student document metadata is part of atomic enrollment INSERT');
echo "UC087 GRUP academic document: $checks PASS / 0 FAIL\n";
