<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DebtClaimFac028Authorization as Authorization;
use Prisma\Sif\Service\DebtClaimDefaulterSource as Source;
use Prisma\Sif\Service\DebtClaimLifecycleService as Lifecycle;

function check(bool $valid,string $label): void {
    if (!$valid) throw new RuntimeException($label);
}
function reject(array $signed,mixed $current,mixed $read,mixed $edit): void {
    try { Authorization::allowedRoles($signed,$current,$read,$edit); }
    catch (SifException $error) { check($error->getCode()===403,'ACL rejection status'); return; }
    throw new RuntimeException('Unexpected ACL authorization');
}

check(Authorization::allowedRoles([12,'31'],'12|31','12','31')===['31'],'separate read and edit');
check(Authorization::allowedRoles(['12',12,'12'],'|12|','|12|','|12|')===['12'],'numeric role preserves string');
check(Authorization::allowedRoles(['manager'],'MANAGER','MANAGER','MANAGER')===['MANAGER'],'named role normalization');
reject(['12'],'12','12','31');      // read-only
reject(['31'],'31','12','31');      // edit without read
reject(['12','31'],'12','12','31'); // revoked edit role
reject(['12'],'31','12','12');     // stale signed role
reject(['12'],'12','12',null);     // missing edit ACL
reject(['12'],'12',null,'12');     // missing read ACL
reject(['12'],null,'12','12');     // missing account roles
reject(['12'],'12','12','*');      // no wildcard grant
reject(['12'],'12|31','12','312'); // no substring match
reject([['12']],'12','12','12');   // malformed signed roles

$reflection=new ReflectionClass(Lifecycle::class);
$service=$reflection->newInstanceWithoutConstructor();
$reflection->getProperty('manageRoles')->setValue($service,['12']);
check($reflection->getMethod('primaryRole')->invoke($service,['roles'=>[12,'31']])==='12','strict string-return numeric role audit');
check($reflection->getMethod('roles')->invoke($service,[12,'12','31'])===['12','31'],'stable numeric role list');

foreach ([null,'','I','R'] as $type) check(Source::legacyCourseType($type),'legacy course alias');
foreach (['P','G','PACK','GRUP','i',0] as $type) check(!Source::legacyCourseType($type),'not legacy course alias');
echo "FAC028 ACL and legacy role regression PASS (no database)\n";
