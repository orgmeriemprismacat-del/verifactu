<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetEducationReportsWriter.php';
require_once __DIR__.'/../app/IntranetEducationReportsView.php';
function cur026Check(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); }
function cur026Denied(callable $fn,int $code): void {
    try { $fn(); } catch (RuntimeException $e) { cur026Check((int)$e->getCode()===$code,'wrong code'); return; }
    throw new RuntimeException('expected rejection');
}
$k=['year'=>2026,'month'=>'09','course'=>'CAT','gtaf'=>'GTAF1'];
cur026Check(IntranetEducationReports::key($k)===$k,'key');
cur026Denied(fn()=>IntranetEducationReports::key(array_replace($k,['month'=>'../'])),422);
cur026Denied(fn()=>IntranetEducationReports::key(array_replace($k,['course'=>'%'])),422);
cur026Check(IntranetEducationReports::markerContains('X|Y|',['Y','Z']),'group marker');
cur026Check(!IntranetEducationReports::markerContains('XY|',['Y']),'exact');
cur026Check(!IntranetEducationReports::markerContains('',['Y']),'empty');
cur026Denied(fn()=>IntranetEducationReports::markerContains('X|Y',['Y']),503);
$old=[['id'=>'CAT-A','classroom'=>'A','gtaf'=>'GTAF1','valued'=>null,'days'=>21],['id'=>'CAT-B','classroom'=>'B','gtaf'=>'GTAF2','valued'=>null,'days'=>30]];
$new=[['id'=>1,'classroom'=>'A','gtaf'=>'GTAF1','valued'=>null],['id'=>2,'classroom'=>'B','gtaf'=>'GTAF2','valued'=>null]];
$course=['id'=>'CAT','valued'=>null];
$p=IntranetEducationReportsWriter::plan($k,$old,$course,$new);
cur026Check(count($p['target'])===1&&!$p['complete'],'other GTAF stays pending');
$old[1]['valued']='2026-11-01';
cur026Check(IntranetEducationReportsWriter::plan($k,$old,$course,$new)['complete'],'last GTAF');
$new[0]['gtaf']='OTHER';
cur026Denied(fn()=>IntranetEducationReportsWriter::plan($k,$old,$course,$new),409);
$new[0]['gtaf']='GTAF1'; $old[0]['days']=20;
cur026Denied(fn()=>IntranetEducationReportsWriter::plan($k,$old,$course,$new),409);
$old[0]['days']=21; $old[0]['valued']='2026-11-02'; $new[0]['valued']='2026-11-02';
cur026Check(IntranetEducationReportsWriter::plan($k,$old,$course,$new)['target']===[],'idempotent');
$html=IntranetEducationReportsView::render(['groups'=>[['key'=>$k,'rows'=>[['title'=>'<script>alert(1)</script>']],'eligible'=>true,'marker'=>false,'no_tutor'=>false]],'more'=>true],1,false,'token');
cur026Check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'escaped output');
cur026Check(!str_contains($html,'data-select')&&!str_contains($html,'data-generated'),'read only');
cur026Check(str_contains($html,'?pagina=2'),'pagination');
echo "CUR-026 pure scope, marker, plan and view tests OK\n";
