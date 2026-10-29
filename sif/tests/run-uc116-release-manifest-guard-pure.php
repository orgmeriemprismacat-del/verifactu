<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Service/Uc116ReleaseManifestGuard.php';
use Prisma\Sif\Service\Uc116ReleaseManifestGuard as G;
$passes=0;
function ok(bool $x,string $label):void{global $passes;if(!$x)throw new RuntimeException('FAIL '.$label);$passes++;}
$all=G::REQUIRED;
ok(count($all)===52 && count($all)===count(array_unique($all)),'52 distinct candidate SIF paths');
$r=G::inspect(['sifFiles'=>$all],fn(string $s):bool=>true);
ok($r['ok'] && $r['required_count']===52,'all included and present');
$r=G::inspect(['sifFiles'=>array_slice($all,2)],fn(string $s):bool=>true);
ok(!$r['ok'] && count($r['missing_manifest'])===2,'missing manifest paths fail');
$r=G::inspect(['sifFiles'=>$all],fn(string $s):bool=>!str_contains($s,'IntegrityInspector'));
ok(!$r['ok'] && count($r['missing_sources'])===1,'branch missing source fails');
$r=G::inspect(['sifFiles'=>[]],fn(string $s):bool=>false);
ok(!$r['ok'] && count($r['missing_manifest'])===52 && count($r['missing_sources'])===52,'empty release fail closed');
foreach([['sifFiles'=>['x','x']],['sifFiles'=>'malformed'],['sifFiles'=>[null]]] as $invalid){
    try{G::inspect($invalid,fn(string $s):bool=>true);throw new RuntimeException('accepted bad manifest');}
    catch(InvalidArgumentException){ok(true,'bad manifest rejected');}
}
echo "UC116 release manifest guard: $passes PASS / 0 FAIL\n";
