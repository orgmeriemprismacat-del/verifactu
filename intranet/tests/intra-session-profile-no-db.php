<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Text.php';
require_once __DIR__.'/../app/Usuari.php';
require_once __DIR__.'/../app/SifAuthenticatedActor.php';
require_once __DIR__.'/../app/IntranetCancellationCommand.php';
require_once __DIR__.'/../app/IntranetCancellationOperator.php';

$checks=0;
$assert=static function(bool $condition,string $message)use(&$checks):void {
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
};
$signature=new ReflectionMethod(IntranetCancellationCommand::class,'operatorSignature');
$operator=new Usuari();
$operator->setUsuari('test-operator');
$operator->setHashPass('test-only-container');
$operator=SifAuthenticatedActor::fromSerializedSession(serialize($operator));
$assert($operator->getNom()===null && $operator->getCognom()===null && $operator->getDepart()===null,'Login principal must reproduce the minimal session shape.');
$operator->replaceRols('3|5|3');
$operator->setMenuExt('1');
$operator->replaceProfile('Nom','Cognoms','Departament');
$operator=SifAuthenticatedActor::fromSerializedSession(serialize($operator));
$assert($signature->invoke(null,$operator)===['author'=>'Nom Cognoms','department'=>'Departament'],'Baixa must use the profile hydrated during revalidation.');
$assert(IntranetCancellationOperator::individual($operator)===['author'=>'Nom Cognoms','department'=>'Departament'],'The current individual cancellation reader must consume the refreshed profile without an extra DB read.');
$assert(SifAuthenticatedActor::fromUser($operator)===['test-operator',['3','5']],'Profile refresh must not change the actor or roles.');
$assert($operator->getHashPass()->get()==='test-only-container' && $operator->getMenuExt()==='1','Profile refresh must not change the credential or menu.');
$operator->replaceProfile('Nom actualitzat',null,'');
$assert($signature->invoke(null,$operator)===['author'=>'Nom actualitzat','department'=>''],'Removed fields must not retain old names or department.');
$assert(IntranetCancellationOperator::individual($operator)===['author'=>'Nom actualitzat','department'=>''],'Individual cancellation must use the current profile after refresh.');
$assert($operator->getCognom()===null && $operator->getDepart()===null,'Removed fields must be null.');
$operator->replaceProfile('', 'Cognom únic', '  ');
$assert($signature->invoke(null,$operator)===['author'=>'Cognom únic','department'=>''],'A real surname alone is valid.');
$operator->replaceProfile('  ',null,null);
$assert($operator->getNom()===null && $operator->getCognom()===null,'Missing name must not fall back to previous profile.');
try {
    $signature->invoke(null,$operator);
    throw new LogicException('A missing name must not generate a fictitious signature.');
} catch (IntranetCancellationValidation $error) {
    $assert($error->getCode()===409,'Missing actual name must remain blocked.');
}
$assert(SifAuthenticatedActor::fromUser($operator)===['test-operator',['3','5']],'Missing display metadata does not change principal.');

$bootstrap=file_get_contents(__DIR__.'/../app/inc/comprovarSessio.php');
$assert(is_string($bootstrap),'Missing real bootstrap.');
$assert(str_contains($bootstrap,'SELECT PASSWORD, ROLS, MENU_EXT, NOM, COGNOMS, DEPARTAMENT FROM usuaris WHERE USUARI = ?'),'Profile must come from the same parameterized account query.');
$assert(str_contains($bootstrap,'$query->bind_result($storedCredential, $currentRoles, $menuExt, $currentName, $currentSurname, $currentDepartment);'),'All profile fields must be fetched.');
$ordered=[
    'if ($query->num_rows !== 1)',
    '$intraSessionStage = \'SESSION_CREDENTIAL_MATCH\';',
    '$intraSessionStage = \'SESSION_CREDENTIAL_INTEGRITY\';',
    '$sessionUser->replaceRols(',
    '$sessionUser->replaceProfile($currentName, $currentSurname, $currentDepartment);',
    '$_SESSION[\'usuari\'] = serialize($sessionUser);',
    '$configOk = true;',
];
$offset=0;
foreach($ordered as $needle){
    $position=strpos($bootstrap,$needle,$offset);
    $assert($position!==false,'Revalidation/write order changed: '.$needle);
    $offset=$position+strlen($needle);
}
echo 'OK '.$checks." session profile / cancellation signature checks (no DB, no HTTP)\n";
