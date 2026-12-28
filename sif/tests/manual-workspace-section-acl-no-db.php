<?php
declare(strict_types=1);
require_once __DIR__.'/../src/autoload.php';
require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Service/ManualWorkspaceSectionAcl.php';
require_once __DIR__.'/../src/Service/ManualIndependentInvoiceResguardMailComposer.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualWorkspaceSectionAcl;
use Prisma\Sif\Service\ManualIndependentInvoiceResguardMailComposer;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
check(ManualWorkspaceSectionAcl::matchRoles(['78'],'78','78','78')===['78'],'configured ACL permits role 78');
check(ManualWorkspaceSectionAcl::matchRoles([0,'78'],'0|78|','0|','78|')===['78'],'view + edit; retains actual edit role');
foreach([
    [['78'],'2','78','78'],
    [['2'],'2','78','2'],
    [['2'],'2','2','78'],
    [['78'],'78','78',''],
    [['SUPERADMIN'],'78','78','78'],
] as $input){
    try{ManualWorkspaceSectionAcl::matchRoles(...$input);throw new RuntimeException('expected rejection');}
    catch(SifException $e){check($e->getCode()===403,'ACL fail closed');}
}
$draft=ManualIndependentInvoiceResguardMailComposer::draftPreviews(
    ['totals'=>['total'=>'12.34'],'billing'=>['email'=>'responsable@example.invalid'],'lines'=>[['concept'=>'Servei <prova>','total'=>'12.34']]],
    'Servei <prova>',true
);
check($draft['copy']==='resguard.gestio@formacio.prisma.cat','archive preview');
check($draft['CONTACT']['to']==='responsable@example.invalid','fiscal contact');
check(str_contains($draft['GESTIO']['html'],'Servei &lt;prova&gt;'),'HTML escaping');
check(str_contains($draft['GESTIO']['html'],'Import pendent de pagament'),'pending state');
check(str_contains($draft['GESTIO']['html'],'Pendent d’emissió'),'no fiscal number');
echo "PASS manual workspace ACL and canonical mail preview (no DB)\n";
