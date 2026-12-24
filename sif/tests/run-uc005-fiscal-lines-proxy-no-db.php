<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
// Exact proxy helpers only, not the HTTP/session/bootstrap path.
$source = file_get_contents(dirname(__DIR__, 2) . '/intranet/app/ajax/alumnes/sifRectificarFactura.php');
$pos = strpos($source, 'function normalizeCorrection(');
if ($pos === false) throw new RuntimeException('Proxy helpers missing');
eval(substr($source, $pos));
$input = ['amount'=>'-12.10','reason'=>'AJUST_IMPORT','mode'=>'DIFERENCIES',
 'reference'=>'UC005-LINES-TEST','operation_description'=>'Ajust explícit',
 'fiscal'=>['import_base'=>'-10.00','taxable_base'=>'-10.00','iva_regim'=>'GENERAL','iva_pct'=>'21.00','iva_import'=>'-2.10','total'=>'-12.10'],
 'fiscal_lines'=>[['concept'=>'Ajust','taxable_base'=>'-10','iva_regim'=>'GENERAL','iva_pct'=>'21.00','iva_import'=>'-2.10','total'=>'-12.10','tax_code'=>'01','tax_regime_key'=>'01','tax_qualification'=>'S1']]];
$pass=0;$fail=0;
function check(bool $ok,string $name):void {global $pass,$fail;echo ($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
$out=normalizeCorrection($input);
check(($out['fiscal_lines']??null)===$input['fiscal_lines'],'lines and decimal representations preserved');
check(($out['operation_description']??null)===$input['operation_description'],'operation description preserved');
$cases=['null'=>null,'empty'=>[],'object'=>['one'=>$input['fiscal_lines'][0]],'too many'=>array_fill(0,101,$input['fiscal_lines'][0]),'scalar line'=>['invalid']];
foreach(['taxable_base','iva_import','total','iva_pct'] as $field) {
 foreach([1.0,'1.000','1e1','1,00',' 1.00',true,[],null] as $i=>$bad) {
  $lines=$input['fiscal_lines'];$lines[0][$field]=$bad;$cases[$field.':'.$i]=$lines;
 }
}
foreach(['aeat_fields','quantity','source_id','unknown'] as $field){$lines=$input['fiscal_lines'];$lines[0][$field]='untrusted';$cases[$field]=$lines;}
foreach($cases as $name=>$lines){$bad=$input;$bad['fiscal_lines']=$lines;try{normalizeCorrection($bad);check(false,'reject '.$name);}catch(RuntimeException $e){check($e->getCode()===422,'reject '.$name);}}
$hundred=$input;$hundred['fiscal_lines']=array_fill(0,100,$input['fiscal_lines'][0]);check(count(normalizeCorrection($hundred)['fiscal_lines']??[])===100,'100 line boundary');
echo "UC005 proxy fiscal lines: $pass passed, $fail failed (helpers only; no DB/HTTP)\n";exit($fail?1:0);
