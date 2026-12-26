<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/PendingRefundAutomaticIntake.php';

$uuid=static fn(int $i):string=>sprintf('00000000-0000-0000-0000-%012d',$i);
$p=['kind'=>'EXCESS','cents'=>100,'payment'=>$uuid(100)];
$token=str_repeat('a',64);
$ids=[];for($i=1;$i<=21;++$i) $ids[]=$uuid($i);
$existing=[];$calls=[];
$dispatch=static function(array $cmd) use (&$existing,&$calls,$ids,$uuid,$p,$token):array{
    $calls[]=$cmd;
    if ($cmd['action']==='list_direct_requests') {
        $rows=[];
        foreach ($ids as $id) {
            if ($id<=$cmd['after']) continue;
            $rows[]=isset($existing[$id]) ? ['request_id'=>$id,'status'=>'REVIEW_EXISTING','case_id'=>$existing[$id]]
                : ['request_id'=>$id,'status'=>'READY_FOR_REVIEW','preview'=>$p];
        }
        $out=['requests'=>array_slice($rows,0,20)];
        if(count($rows)>20) $out['next_cursor']=$out['requests'][19]['request_id'];
        return $out;
    }
    $id=$cmd['request_id'];
    if ($cmd['action']==='preview_direct_request')
        return ['status'=>'READY_FOR_REVIEW','preview'=>$p,'review_token'=>$token];
    if ($cmd['action']!=='create_direct_request'||$cmd['review_token']!==$token||isset($existing[$id]))
        throw new LogicException('Unexpected mutation');
    $existing[$id]=$uuid(101+count($existing));
    return ['status'=>'INCORPORATED','case_id'=>$existing[$id]];
};
$dry=PendingRefundAutomaticIntake::run($dispatch,false);
if ($dry['eligible']!==21||$dry['incorporated']!==0||count($calls)!==2||$existing)
    throw new LogicException('Dry run mutates');
$apply=PendingRefundAutomaticIntake::run($dispatch,true);
if ($apply['incorporated']!==21||count($existing)!==21)
    throw new LogicException('Incomplete intake');
$again=PendingRefundAutomaticIntake::run($dispatch,true);
if ($again['existing']!==21||$again['incorporated']!==0)
    throw new LogicException('Replay creates new cases');
$writes=0;
try {
    PendingRefundAutomaticIntake::run(static function($cmd) use ($ids,$p,&$writes) {
        if ($cmd['action']!=='list_direct_requests') ++$writes;
        return ['requests'=>[['request_id'=>$ids[0],'status'=>'READY_FOR_REVIEW','preview'=>$p],
            ['request_id'=>$ids[0],'status'=>'READY_FOR_REVIEW','preview'=>$p]]];
    },true);
    throw new LogicException('Invalid page accepted');
} catch (RuntimeException) {}
if ($writes!==0) throw new LogicException('Wrote before validating page');
echo "PASS FAC044 private automatic intake: preview, pagination, replay, invalid page\n";
