<?php
declare(strict_types=1);
require_once __DIR__.'/../app/StudentCountReader.php';
require_once __DIR__.'/../app/StudentCountView.php';
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Test failed'); }
$a=StudentCountReader::index([['usuari'=>'001','CORREU'=>'a@example.test'],['usuari'=>'2','CORREU'=>'b@example.test']]);
$b=StudentCountReader::index([['username'=>'1','email'=>'x@example.test'],['username'=>'2','email'=>'b@example.test']]);
$d=StudentCountReader::difference($a,$b);
check($d['missing'][0]['username']==='001' && $d['extra'][0]['username']==='1');
check(StudentCountReader::difference($a,$b,false)['extra']===[]);
check(StudentCountReader::difference($a,$a)===['missing'=>[],'extra'=>[]]);
check(StudentCountReader::filters('2026','tots',['years'=>['2026'],'months'=>['GEN']])===['2026','tots']);
try { StudentCountReader::filters(['2026'],'tots',['years'=>['2026'],'months'=>[]]); throw new LogicException('accepted invalid filter'); } catch (RuntimeException $e) {check($e->getCode()===422);}
try { StudentCountReader::index([['usuari'=>'a','CORREU'=>'x'],['usuari'=>'a','CORREU'=>'y']]); throw new LogicException('accepted conflicting identity'); } catch (RuntimeException $e) {check($e->getCode()===409);}
$html=StudentCountView::results(['checked'=>1,'issues'=>['<script>'],'courses'=>[['label'=>'<b>','missing'=>[['username'=>'<img>','email'=>'<x>']],'extra'=>[]]],'open'=>[]]);
check(!str_contains($html,'<script>') && !str_contains($html,'<img>') && str_contains($html,'&lt;img&gt;'));
echo "student_count_read_test OK\n";
