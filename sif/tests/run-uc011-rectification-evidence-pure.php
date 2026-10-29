<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalRectificationEvidence as R;
$passed=0;$failures=[];
function check(string $name,callable $fn,bool $reject=false):void{
    global $passed,$failures;
    try{$fn();if($reject){$failures[]=$name.':ACCEPTED';return;}$passed++;}
    catch(SifException $e){if($reject&&$e->getCode()===422){$passed++;return;}$failures[]=$name.':ERROR_'.$e->getCode().'_'.$e->getMessage();}
    catch(Throwable $e){$failures[]=$name.':THROW_'.get_class($e).'_'.$e->getMessage();}
}
$one=function(int $id,string $uuid,string $number,string $ref){return [
  'original_link_verified'=>true, 'original_legacy_id'=>$id,'original_uuid_factura'=>$uuid,
  'original_num_visible'=>$number, 'review_reference'=>$ref,
];};
$a=$one(9123,'11111111-2222-3333-4444-555555555555','A2024/101','REV-SOURCE-9123-CANONICAL');
$b=$one(9125,'22222222-3333-4444-5555-666666666666','A2024/102','REV-SOURCE-9125-CANONICAL');
$review=['original_link_verified'=>true,'mode_verified'=>true,'reason_verified'=>true,
    'mode'=>'DIFERENCIES','reason'=>'RETORN_PARCIAL','originals'=>[$b,$a]];
check('valid-multi',fn()=>R::prepare(['rectification'=>$review],9124));
$good=R::prepare(['rectification'=>$review],9124);
check('sorted',function()use($good){if($good['originals'][0]['original_legacy_id']!==9123)throw new RuntimeException('not sorted');});
check('strict-prepared',fn()=>R::assertPrepared($good,9124));
$op=$review;$op['originals']=[$a,$b];
check('order-invariant',function()use($good,$op){if($good!==R::prepare(['rectification'=>$op],9124))throw new RuntimeException('changed');});
$bad=$review;$bad['originals']=[$a,$a];check('reject-identical-parent',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals'][0]['review_reference']=$a['review_reference'];check('reject-duplicate-evidence',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals'][0]['original_legacy_id']=9123;check('reject-duplicate-origin-id',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals'][1]['original_num_visible']='A0000/1';check('reject-year-zero',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals'][0]['original_uuid_factura']='bad';check('reject-uuid',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['mode']='NA';check('reject-unknown-mode',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['reason']='';check('reject-unknown-reason',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals'][0]['original_link_verified']=false;check('reject-unreviewed-parent',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals']=[ $a ];check('reject-single-item-group',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$good;$bad['originals']=array_reverse($bad['originals']);check('reject-unsorted-prepared',fn()=>R::assertPrepared($bad,9124),true);
$bad=$good;$bad['originals'][0]['mode']='SUBSTITUCIO';check('reject-mixed-modes',fn()=>R::assertPrepared($bad,9124),true);
$bad=$good;$bad['originals'][0]['reason']='ANOTHER_REASON';check('reject-mixed-reason',fn()=>R::assertPrepared($bad,9124),true);
$bad=$review;$bad['originals'][0]['original_num_visible']='D2024/9';check('reject-D-missing-approval',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals'][0]['original_num_visible']='D2024/9';$bad['originals'][0]['archive_alias_audit_verified']=true;$bad['originals'][0]['archive_alias_decision']='DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';check('valid-D-with-approval',fn()=>R::prepare(['rectification'=>$bad],9124));
$bad=$good;$bad['originals'][0]['review_reference_sha256']='bad';check('reject-injected-hash',fn()=>R::assertPrepared($bad,9124),true);
check('reject-child-zero',fn()=>R::assertPrepared($good,0),true);
$bad=$review;$bad['originals'][0]['original_num_visible']='A2024/2147483648';check('reject-int-overflow',fn()=>R::prepare(['rectification'=>$bad],9124),true);
$bad=$review;$bad['originals'][0]['original_num_visible']='A2024/01';check('leading-zero-accepted',fn()=>R::prepare(['rectification'=>$bad],9124));
// Legacy single-parent contract still accepted.
$single=array_merge($a,['mode'=>'DIFERENCIES','reason'=>'RETORN_PARCIAL','mode_verified'=>true,'reason_verified'=>true]);
check('single-original-preserved',fn()=>R::prepare(['rectification'=>$single],9124));
$single['original_num_visible']='A2024/0';check('single-zero-sequence-rejected',fn()=>R::prepare(['rectification'=>$single],9124),true);
echo json_encode(['passed'=>$passed,'failed'=>count($failures),'failures'=>$failures],JSON_PRETTY_PRINT)."\n";
exit($failures===[] && $passed===24?0:1);
