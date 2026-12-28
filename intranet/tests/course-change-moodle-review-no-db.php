<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeMoodle.php';

function checkMoodleReview(bool $ok):void {
    if (!$ok) throw new RuntimeException('Unexpected Moodle review scope');
}
$eligible=new ReflectionMethod(IntranetCourseChangeMoodle::class,'reviewEligible');
$matches=new ReflectionMethod(IntranetCourseChangeMoodle::class,'reviewScopeMatches');
$source=['id'=>7,'year'=>2027,'month'=>'02','course'=>'FIXTURE','group'=>'A',
    'state'=>'1','kind'=>'I','shared_idpag'=>false,'gift_relation'=>false,'idpag_present'=>true,
    'original_context'=>['event'=>false],'academic_review'=>['open_classroom'=>true]];
$scope=['ID'=>7,'DNI'=>'FIXTURE','ANY'=>2027,'MES'=>'02','CURS'=>'FIXTURE','Grup'=>'A','state'=>'1',
    'PERENNE'=>'1','usuari'=>'123','TIPUS_INSC'=>'I','IDPAG'=>11,'conflict'=>false,'shared'=>false,'gift'=>false];
checkMoodleReview($eligible->invoke(null,$source));
checkMoodleReview($matches->invoke(null,$scope,$source,'FIXTURE'));
foreach ([['state'=>'0'],['kind'=>'P'],['shared_idpag'=>true],['gift_relation'=>null],['idpag_present'=>false],
    ['original_context'=>['event'=>true]],['academic_review'=>['open_classroom'=>null]],['change_progress'=>'PAID_DESTINATION_STAGED'],
    ['context_unavailable'=>true]] as $patch)
    checkMoodleReview(!$eligible->invoke(null,array_replace($source,$patch)));
foreach ([['ID'=>8],['DNI'=>'OTHER'],['ANY'=>2026],['MES'=>'03'],['CURS'=>'OTHER'],['Grup'=>'B'],
    ['state'=>'X'],['PERENNE'=>'0'],['TIPUS_INSC'=>'P'],['IDPAG'=>0],['usuari'=>''],['usuari'=>'01'],['conflict'=>true],['shared'=>true],['gift'=>true]] as $patch)
    checkMoodleReview(!$matches->invoke(null,array_replace($scope,$patch),$source,'FIXTURE'));
checkMoodleReview(IntranetCourseChangeMoodle::classrooms($scope)===['2027FIXTURE02A','FIXTURE']);
echo "PASS UC071 Moodle read scope, identity and room mapping (no DB)\n";
