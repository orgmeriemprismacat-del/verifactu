<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/CourseOutcomeReader.php';
require_once dirname(__DIR__).'/app/CourseOutcomeWriter.php';
$checks=0;
function check(bool $ok):void{global $checks;if(!$ok)throw new RuntimeException('FAIL '.($checks+1));$checks++;}
$opts=['any'=>['2026'],'mes'=>['12'],'hores'=>['30']];
check(CourseOutcomeReader::filters(['any'=>'2026','mes'=>'12','hores'=>'30','estat'=>'superat'],$opts)===['2026','12','30','superat']);
foreach([['any'=>[]],['estat'=>'x'],['hores'=>'999']] as $bad){
 try{CourseOutcomeReader::filters($bad+['any'=>'2026','mes'=>'12','hores'=>'30','estat'=>'superat'],$opts);throw new LogicException('Expected rejection');}
 catch(RuntimeException $e){check($e->getCode()===422);}
}
check(CourseOutcomeWriter::canChange('superat','failed'));
check(CourseOutcomeWriter::canChange('no-superat','passed'));
check(!CourseOutcomeWriter::canChange('superat','unknown'));
check(!CourseOutcomeWriter::canChange('no-superat','failed'));
check(str_contains(CourseOutcomeReader::GUARD,'FACT_REL'));
check(CourseOutcomeWriter::canCorrect(['GENERAT'=>0,'OBS_CERT'=>null]));
check(!CourseOutcomeWriter::canCorrect(['GENERAT'=>1,'OBS_CERT'=>null]));
check(!CourseOutcomeWriter::canCorrect(['GENERAT'=>2,'OBS_CERT'=>'']));
check(!CourseOutcomeWriter::canCorrect(['GENERAT'=>0,'OBS_CERT'=>'19/12/2026 (D)']));
check(!CourseOutcomeWriter::canCorrect(['OBS_CERT'=>null]));
check(str_contains(CourseOutcomeWriter::UNISSUED_GUARD,'i.GENERAT=0'));
$writer=file_get_contents(dirname(__DIR__).'/app/CourseOutcomeWriter.php');
check(strpos($writer,"'UNKNOWN'")<strpos($writer,'UPDATE inscripcions'));
check(str_contains($writer,'BINARY i.DNI=BINARY ?'));
check(str_contains($writer,"'APPLIED':'CONFLICT'"));
putenv('SIF_ENV=production');check(!CourseOutcomeWriter::enabled());
echo "$checks PASS\n";
