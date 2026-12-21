<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/EnrollmentCancellationRouteAuthority.php';
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Authority;
$cases=[
    ['1|2','1','2',[1,2],true],
    ['2','1','2',[1,2],false],
    ['1','1','2',[1,2],false],
    ['1|2','1','2',[1],false],
    ['999','999','999',[],false],
    ['Gestio','Gestio','Gestio',[],false],
    ['1','11','11',[1,11],false],
    ['1','1','1',[1],true],
    [' 1 | 2 ',' 2 ',' 1 ',[1,2],true],
    ['1','','1',[1],false],
];
foreach ($cases as [$roles,$read,$write,$catalog,$expected]) {
    if (Authority::allows($roles,$read,$write,$catalog)!==$expected) throw new RuntimeException('Unexpected route permission');
}
// Synthetic IDs are deliberately arbitrary: no department or role name
// participates in the policy. Either configured role may accredit alone.
$users=['op'=>'121','a'=>'121','b'=>'207','both'=>'121|207','reader'=>'308','revoked'=>'999'];
$acl=['/alumnes/mostrar-alumne/'=>['121|207|308','121|207'],
    '/gestio/devolucions/'=>['207','207']];
$catalog=[121,207,308];
$can=static function(array $plan,array $userRoles,array $sections,array $known):bool {
    $required=Authority::requiredRoutes($plan);
    if ($required===null) return false;
    foreach ($required as [$id,$route]) {
        if (!isset($userRoles[$id],$sections[$route])
            || !Authority::allows($userRoles[$id],$sections[$route][0],$sections[$route][1],$known)) return false;
    }
    return true;
};
$base=['actor_id'=>'op','grants'=>[]];
$tests=0;
foreach (['a'=>true,'b'=>true,'both'=>true,'op'=>true,'reader'=>false,'revoked'=>false,'unknown'=>false] as $id=>$allowed) {
    if ($can($base+['accredited_by'=>$id],$users,$acl,$catalog)!==$allowed)
        throw new RuntimeException('Unexpected accreditation permission');
    $tests++;
}
$plan=$base+['accredited_by'=>'b'];
$restricted=$acl;
$restricted['/alumnes/mostrar-alumne/'][1]='121';
if ($can($plan,$users,$restricted,$catalog)) throw new RuntimeException('Revoked edit accepted');
$tests++;
$withoutView=$acl;
$withoutView['/alumnes/mostrar-alumne/'][0]='121';
if ($can($plan,$users,$withoutView,$catalog)) throw new RuntimeException('Revoked read accepted');
$tests++;
$grant=['actor_id'=>'b','manage'=>true,'decide'=>false];
if (!$can(array_replace($plan,['grants'=>[$grant]]),$users,$acl,$catalog)
    || $can(array_replace($plan,['grants'=>[array_replace($grant,['actor_id'=>'a'])]]),$users,$acl,$catalog))
    throw new RuntimeException('FAC044 grant bypass');
$tests+=2;
foreach ([$base,$base+['accredited_by'=>['a','b']],$base+['accredited_by'=>''],
    array_replace($plan,['grants'=>[$grant,$grant]]),array_replace($plan,['actor_id'=>'reader'])] as $bad) {
    if ($can($bad,$users,$acl,$catalog)) throw new RuntimeException('Malformed or unauthorized plan accepted');
    $tests++;
}
echo "OK cancellation route authority (".(count($cases)+$tests)." cases)\n";
