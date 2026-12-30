<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PendingCourseNoticeHistory.php';
require_once __DIR__.'/../app/IntranetPendingCourseMailComposer.php';

function historyAssert(bool $ok,string $label): void {
    if (!$ok) throw new LogicException($label);
    echo "PASS $label\n";
}
$root=sys_get_temp_dir().'/history-qa-'.bin2hex(random_bytes(6));
mkdir($root,0700);
$edition=['ANY'=>'2099','MES'=>'01','CURS'=>'ABC'];
$file=$root.'/fitxers/observacions-cursos-pendents-2099-01-ABC.txt';
$alias=$root.'/fitxers/observacions-cursos-pendents-2099-1-ABC.txt';
$data="19_###_Confirmaci\xF3 d\x92inter\xE8s\r\n_||_20_###_Resposta UTF-8: català_||_19_###_Segona_||_21_###__||_23_###__||_23_###_Nova_||_24_###_Confirmaci\xF3 d\x92inter\xE8s\r\n_||_";
try {
    historyAssert(PendingCourseNoticeHistory::inspect($edition,$root)['status']==='directory_missing','missing directory');
    mkdir($root.'/fitxers',0700);
    historyAssert(PendingCourseNoticeHistory::inspect($edition,$root)['status']==='file_missing','missing edition');
    file_put_contents($file,$data);
    $views=PendingCourseNoticeHistory::views($edition,[19,20,21,22,23,24],$root);
    historyAssert($views[19]['text']==='Segona' && $views[24]['text']==="Confirmació d’interès\r\n" && $views[23]['text']==='Nova' && $views[19]['state']==='LEGACY'
        && $views[20]['text']==='Resposta UTF-8: català' && $views[21]['text']==='' && $views[22]['state']==='NONE',
        'CUR012 mixed historic notes, last match and blank');
    $inspect=PendingCourseNoticeHistory::inspect($edition,$root);
    historyAssert($inspect===['status'=>'valid','responses'=>[19=>true,20=>true,21=>false,23=>false,24=>true]],
        'CUR013 only exact boolean indicators');
    historyAssert(IntranetPendingCourseMailComposer::generalVariant('students',['PAGAMENT'=>'0','ENTITAT'=>'','legacy_response'=>$inspect['responses'][19]])==='two',
        'historic reply selects two alternatives');
    historyAssert(PendingCourseNoticeHistory::responses(['MES'=>1]+$edition,$root)===$inspect['responses']
        && PendingCourseNoticeHistory::responses(['MES'=>2]+$edition,$root)===[],'numeric month alias, different edition excluded');
    file_put_contents($alias,$data);
    historyAssert(PendingCourseNoticeHistory::responses($edition,$root)===$inspect['responses'],'identical spelling aliases accepted');
    file_put_contents($alias,'19_###_Conflict_||_');
    historyAssert(PendingCourseNoticeHistory::views($edition,[19],$root)===null
        && PendingCourseNoticeHistory::inspect($edition,$root)['status']==='invalid','conflicting aliases fail closed');
    unlink($alias);
    $draft=str_repeat('a',64);
    $saved=PendingCourseNoticeHistory::record($edition,19,$views[19]['version'],'Resposta nova',$draft,'qa',$root);
    historyAssert(file_get_contents($file)===$data
        && PendingCourseNoticeHistory::views($edition,[19],$root)[19]['text']==='Resposta nova'
        && PendingCourseNoticeHistory::inspect($edition,$root)['status']==='journal_valid',
        'historical bytes unchanged, journal takes priority');
    file_put_contents($file,"19_###_Invalid\x81_||_");
    historyAssert(PendingCourseNoticeHistory::inspect($edition,$root)['status']==='invalid','undefined legacy byte denied');
    file_put_contents($file,"19_###_Invalid\x00_||_");
    historyAssert(PendingCourseNoticeHistory::inspect($edition,$root)['status']==='invalid','binary control denied');
    file_put_contents($file,'19_###_Truncated');
    historyAssert(PendingCourseNoticeHistory::inspect($edition,$root)['status']==='invalid','missing record terminator denied');
} finally {
    foreach(glob($root.'/cur012-responses/*')?:[] as $p) unlink($p);
    if(is_dir($root.'/cur012-responses')) rmdir($root.'/cur012-responses');
    foreach(glob($root.'/fitxers/*')?:[] as $p) unlink($p);
    if(is_dir($root.'/fitxers')) rmdir($root.'/fitxers');
    rmdir($root);
}
echo "CUR012 CUR013 HISTORICAL PASS\n";
