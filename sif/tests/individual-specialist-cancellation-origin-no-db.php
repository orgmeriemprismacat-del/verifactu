<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationSpecialistFac044 as Owner;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('contract failed');}
$b=['owner'=>'PACK','enrollment_id'=>17,'edition_id'=>'2026:12:CURS','actor'=>'a'];
$role='OWNER-'.str_repeat('a',64);
$key=Owner::individualOriginKey($b,$role);
check(str_starts_with($key,'BAIXA_SPECIALIST:'));
check($key!==Owner::originKey($b,$role));
check($key===Owner::individualOriginKey(array_replace($b,['actor'=>'b']),$role));
check($key!==Owner::individualOriginKey(array_replace($b,['enrollment_id'=>18]),$role));
check($key!==Owner::individualOriginKey(array_replace($b,['owner'=>'GRUP']),$role));
check($key!==Owner::individualOriginKey($b,'OWNER-'.str_repeat('b',64)));
try{Owner::individualOriginKey(array_replace($b,['owner'=>'REGAL']),$role);throw new RuntimeException('accepted unsupported owner');}
catch(DomainException $e){}
echo "Individual specialist origin isolation: PASS\n";
