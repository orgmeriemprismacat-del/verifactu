<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Intranet.php';
require_once __DIR__.'/../app/StudentCountView.php';
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Test failed'); }
$a=Intranet::studentCountIndex([['usuari'=>'001','CORREU'=>'a@example.test'],['usuari'=>'2','CORREU'=>'b@example.test']]);
$b=Intranet::studentCountIndex([['username'=>'1','email'=>'x@example.test'],['username'=>'2','email'=>'b@example.test']]);
$d=Intranet::studentCountDifference($a,$b);
check($d['missing'][0]['username']==='001' && $d['extra'][0]['username']==='1');
check(Intranet::studentCountDifference($a,$b,false)['extra']===[]);
check(Intranet::studentCountDifference($a,$a)===['missing'=>[],'extra'=>[]]);
check(Intranet::studentCountFilters('2026','tots',['years'=>['2026'],'months'=>['GEN']])===['2026','tots']);
try { Intranet::studentCountFilters(['2026'],'tots',['years'=>['2026'],'months'=>[]]); throw new LogicException('accepted invalid filter'); } catch (RuntimeException $e) {check($e->getCode()===422);}
try { Intranet::studentCountIndex([['usuari'=>'a','CORREU'=>'x'],['usuari'=>'a','CORREU'=>'y']]); throw new LogicException('accepted conflicting identity'); } catch (RuntimeException $e) {check($e->getCode()===409);}
$html=StudentCountView::results(['checked'=>1,'issues'=>['<script>'],'courses'=>[['label'=>'<b>','missing'=>[['username'=>'<img>','email'=>'<x>']],'extra'=>[]]],'open'=>[]]);
check(!str_contains($html,'<script>') && !str_contains($html,'<img>') && str_contains($html,'&lt;img&gt;'));
$empty=StudentCountView::results(['checked'=>0,'checked_by_section'=>['courses'=>0,'open'=>0],'issues'=>[],'courses'=>[],'open'=>[]]);
check(str_contains($empty,'No s’ha completat cap comparació'));
$columns=StudentCountView::results(['checked'=>1,'checked_by_section'=>['courses'=>1,'open'=>0],'issues'=>[],'courses'=>[['label'=>'2026ABCGEN1','course'=>'ABC','month'=>'GEN','classroom'=>'1','missing'=>[['username'=>'1','email'=>'x']],'extra'=>[]]],'open'=>[]]);
check(str_contains($columns,'<th>MES</th><th>AULA</th>') && str_contains($columns,'<td>ABC</td><td>GEN</td><td>1</td>'));
echo "student_count_read_test OK\n";
