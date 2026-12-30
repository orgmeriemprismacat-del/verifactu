<?php
declare(strict_types=1);
// El hash i les operacions es llegeixen del mateix descriptor, una vegada per rang.
function verifiedRange(string $file,string $expected,int $start,int $limit):array{
    guard($start>=1&&$limit>=1&&$limit<=500,'RANGE');
    $f=fopen($file,'rb');
    guard($f!==false&&flock($f,LOCK_SH|LOCK_NB),'PLAN_BUSY');
    try{
        $hash=hash_init('sha256');$n=0;$selected=[];
        while(($line=fgets($f))!==false){
            ++$n;hash_update($hash,$line);
            guard(trim($line)!=='','EMPTY_PLAN_LINE');
            if($n<$start||$n-$start>=$limit)continue;
            $job=json_decode($line,true,128,JSON_THROW_ON_ERROR);
            guard(is_array($job)&&preg_match('/^[a-f0-9]{64}$/D',$job['id']??''),'JOB_ID');
            $selected[$n]=$job;
        }
        guard(feof($f)&&hash_equals($expected,hash_final($hash)),'PLAN_HASH');
        guard($selected!==[],'EMPTY_RANGE');
        return $selected;
    }finally{fclose($f);}
}
