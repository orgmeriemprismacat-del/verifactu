<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$cases=[
    ['pay_disabled','sif/public/api/fact-relations/manage.php','POST',503],
    ['pay_get_denied','sif/public/api/fact-relations/manage.php','GET',405],
    ['proxy_disabled','intranet/public/ajax/sif/sifFactRelations.php','POST',503],
    ['page_disabled','intranet/facturacio-relacions.php','GET',503],
];
$failed=0;
foreach($cases as [$name,$path,$method,$expected]){
    $program='$_SERVER["REQUEST_METHOD"]='.var_export($method,true).';require '.var_export($root.'/'.$path,true).';echo "\\nSTATUS=".http_response_code();';
    $proc=proc_open([PHP_BINARY,'-d','display_errors=1','-r',$program],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,[
            'SIF_RUNTIME_SECRETS_FILE'=>$root.'/sif/tests/uc044-no-private-file.ini']);
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($proc);
    $ok=$code===0 && $err==='' && str_ends_with($out,'STATUS='.$expected)
        && !str_contains($out,'Warning') && !str_contains($out,'SQLSTATE');
    echo ($ok?'[PASS] ':'[FAIL] ').$name.PHP_EOL;
    if(!$ok){$failed++;echo $out.' '.$err.PHP_EOL;}
}
echo json_encode(['suite'=>'UC044_ENTRY_GATES_NO_DB','passed'=>count($cases)-$failed,'failed'=>$failed,
    'http_executed'=>false,'mysql_executed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===0?0:1);
