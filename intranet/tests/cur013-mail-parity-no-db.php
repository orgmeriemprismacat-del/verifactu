<?php
declare(strict_types=1);
// Golden fixture captured from the checked-in original templates, with fictitious data.
// No DB, mailer construction, email sends, or environment flags.
require_once __DIR__.'/../app/IntranetPendingCourseMailComposer.php';

$fixture=json_decode(file_get_contents(__DIR__.'/cur013-mail-parity-fixtures.json'),true,512,JSON_THROW_ON_ERROR);
$signature=[$fixture['signature_name'],$fixture['signature_department']];
$cases=[];
foreach ($fixture['cases'] as $case) {
    [$subject,$body]=IntranetPendingCourseMailComposer::composeGeneral(
        $case['course'],$case['type'],$case['person'],$case['course']['deadline']);
    $signed=IntranetPendingCourseMailComposer::signedHtml($body,$signature);
    if ($subject!==$case['subject'] || hash('sha256',$body)!==$case['expected_body_sha256']
        || $signed!==$body.$fixture['legacy_signature']) {
        throw new LogicException('CUR013 original mail rendering drift: '.$case['id']);
    }
    $cases[]=['id'=>$case['id'],'reference_body'=>$case['reference_body'],'actual_signed'=>$signed];
}
if (count($cases)!==10) throw new LogicException('CUR013 visual case coverage');
if (in_array('--render-json',$_SERVER['argv']??[],true)) {
    echo json_encode(['legacy_signature'=>$fixture['legacy_signature'],'cases'=>$cases],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} else {
    echo "CUR013 original subject/body/signature 10/10 PASS\n";
}
