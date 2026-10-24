<?php
declare(strict_types=1);
require __DIR__ . '/../src/autoload.php';
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
use Prisma\Sif\Exception\SifException;

$base=sys_get_temp_dir().'/uc116-content-'.bin2hex(random_bytes(8));
mkdir($base,0700); mkdir($base.'/private',0700); mkdir($base.'/public',0755);
$input=$base.'/synthetic.pdf'; $bytes="%PDF-1.4\nSynthetic proof\n%%EOF\n";
file_put_contents($input,$bytes); $hash=hash('sha256',$bytes); $size=strlen($bytes);
$ref='discount-evidence/12345678-1234-4234-8234-123456789abc.bin';
$storage=new DiscountEvidencePrivateStorage($base.'/private',$base.'/public',1024,['application/pdf']);
$pass=0;$fail=0;
$check=static function(string $name,callable $test) use(&$pass,&$fail):void {
    try {$test();$pass++;echo "PASS $name\n";} catch(Throwable $e){$fail++;echo "FAIL $name: {$e->getMessage()}\n";}
};
$assert=static function(bool $ok):void {if(!$ok)throw new RuntimeException('assertion failed');};
$reject=static function(callable $test) use($assert):void {try{$test();}catch(SifException $e){return;}$assert(false);};
try {
    $storage->putVerified($input,$ref,$hash,$size);
    $check('read exact verified bytes without path',static function()use($storage,$ref,$hash,$size,$bytes,$assert){$r=$storage->readVerified($ref,$hash,$size);$assert($r['bytes']===$bytes&&!isset($r['storage_ref']));});
    $check('read wrong digest rejected',fn()=>$reject(fn()=>$storage->readVerified($ref,str_repeat('a',64),$size)));
    $check('erase wrong digest preserves bytes',static function()use($storage,$ref,$size,$reject,$base,$assert){$reject(fn()=>$storage->eraseVerified($ref,str_repeat('a',64),$size));$assert(is_file($base.'/private/'.$ref));});
    $check('erase path traversal rejected',fn()=>$reject(fn()=>$storage->eraseVerified('../synthetic.pdf',$hash,$size)));
    $check('permissions too broad reject read and erase',static function()use($storage,$ref,$hash,$size,$base,$reject){chmod($base.'/private/'.$ref,0644);try{$reject(fn()=>$storage->readVerified($ref,$hash,$size));$reject(fn()=>$storage->eraseVerified($ref,$hash,$size));}finally{chmod($base.'/private/'.$ref,0600);}});
    $check('symlink cannot read or erase unrelated source',static function()use($storage,$ref,$hash,$size,$base,$input,$reject,$assert){$p=$base.'/private/'.$ref;rename($p,$p.'.saved');symlink($input,$p);try{$reject(fn()=>$storage->readVerified($ref,$hash,$size));$reject(fn()=>$storage->eraseVerified($ref,$hash,$size,true));$assert(is_file($input));}finally{unlink($p);rename($p.'.saved',$p);}});
    $check('erase verifies absence and preserves source',static function()use($storage,$ref,$hash,$size,$base,$input,$assert){$r=$storage->eraseVerified($ref,$hash,$size);$assert($r['already_absent']===false&&!file_exists($base.'/private/'.$ref)&&is_file($input));});
    $check('missing read never recovers bytes',fn()=>$reject(fn()=>$storage->readVerified($ref,$hash,$size)));
    $check('missing erase requires explicit journal recovery',fn()=>$reject(fn()=>$storage->eraseVerified($ref,$hash,$size)));
    $check('journal recovery accepts absence',fn()=>$assert($storage->eraseVerified($ref,$hash,$size,true)['already_absent']===true));
} finally {
    foreach (glob($base.'/private/discount-evidence/*')?:[] as $p)unlink($p);
    if(is_dir($base.'/private/discount-evidence'))rmdir($base.'/private/discount-evidence');
    unlink($input);rmdir($base.'/private');rmdir($base.'/public');rmdir($base);
}
echo "UC116 private content/removal: $pass PASS / $fail FAIL\n";
exit($fail===0?0:1);
