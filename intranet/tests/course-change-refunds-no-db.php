<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangeRefunds.php';
function verifyRefund2007(bool $ok): void { if (!$ok) throw new RuntimeException('Unexpected refund projection'); }
$one=['id'=>7,'case_id'=>'private','reference'=>'R1','label'=>'En curs','open'=>true,'reserved'=>500,'authorized'=>200,'confirmed'=>0];
$view=['enabled'=>true,'items'=>[$one,['id'=>8,'reference'=>'R2']+$one]];
$rows=IntranetCourseChangeRefunds::project($view,7);
verifyRefund2007(count($rows)===1 && !isset($rows[0]['case_id']) && IntranetCourseChangeRefunds::needsReview($rows));
verifyRefund2007(IntranetCourseChangeRefunds::project(['enabled'=>false]+$view,7)===null);
verifyRefund2007(IntranetCourseChangeRefunds::project(['items'=>null]+$view,7)===null);
verifyRefund2007(IntranetCourseChangeRefunds::project($view,9)===[]);
$closed=['open'=>false,'reserved'=>0]+$one;
verifyRefund2007(!IntranetCourseChangeRefunds::needsReview([$closed]));
verifyRefund2007(IntranetCourseChangeRefunds::needsReview([['confirmed'=>200]+$closed]));
verifyRefund2007(IntranetCourseChangeRefunds::needsReview([['confirmed'=>null]+$closed]));
$r=['source'=>['refunds'=>[]],'target'=>['course'=>'A'],'commercial_preview'=>['rule'=>'STANDARD']];
$hash=IntranetCourseChangeRefunds::revision($r);
$r['source']['refunds']=$rows;
verifyRefund2007($hash!==IntranetCourseChangeRefunds::revision($r));
