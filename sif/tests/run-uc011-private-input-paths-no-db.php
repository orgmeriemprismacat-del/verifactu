<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard as Guard;

if (PHP_SAPI !== 'cli') exit(2);
$root = sys_get_temp_dir() . '/uc011_private_input_' . bin2hex(random_bytes(8));
$checkout = $root . '/checkout'; $public = $checkout . '/sif/public';
$private = $root . '/private'; $privateOther = $root . '/checkout-sibling';
foreach ([$root, $checkout, $checkout . '/sif', $public, $private, $privateOther] as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0700)) exit(2);
}
file_put_contents($private . '/payload.json', '{"synthetic":true}');
file_put_contents($privateOther . '/source.json', '{"source":"sibling"}');
file_put_contents($checkout . '/in-checkout.json', '{"bad":true}');
file_put_contents($public . '/in-public.json', '{"bad":true}');
$pass = 0; $fail = 0;
$check = static function (string $title, callable $run) use (&$pass,&$fail): void {
    try {$run();$pass++;echo "PASS {$title}\n";}
    catch (Throwable $e) {$fail++;echo "FAIL {$title}: {$e->getMessage()}\n";}
};
$reject = static function(string $path, string $checkout, string $public, int $maxBytes=8388608): void {
    try { Guard::resolvedFile($path, $checkout, $public, $maxBytes); }
    catch (InvalidArgumentException $e) {
        if ($e->getMessage() === 'UC011_PRIVATE_INPUT_REQUIRED') return;
        throw $e;
    }
    throw new RuntimeException('PATH_UNEXPECTEDLY_ACCEPTED');
};
$prune = static function(string $dir) use (&$prune):void {
    if (is_link($dir) || is_file($dir)) {unlink($dir);return;}
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') $prune($dir . '/' . $entry);
    }
    rmdir($dir);
};
try {
    $check('outside-private-file-accepted', static function() use($private,$checkout,$public):void {
        $p=$private.'/payload.json'; if(Guard::resolvedFile($p,$checkout,$public)!==$p)throw new RuntimeException('NOT_RESOLVED');
    });
    $check('checkout-prefix-sibling-is-not-checkout', static function() use($privateOther,$checkout,$public):void {
        $p=$privateOther.'/source.json';if(Guard::resolvedFile($p,$checkout,$public)!==$p)throw new RuntimeException('SIBLING_REJECTED');
    });
    $check('direct-symlink-rejected', static function() use($root,$private,$checkout,$public,$reject):void {
        $alias=$root.'/direct-link';symlink($private.'/payload.json',$alias);
        try {$reject($alias,$checkout,$public);} finally {unlink($alias);}
    });
    $check('symlink-parent-rejected', static function() use($root,$private,$checkout,$public,$reject):void {
        $alias=$root.'/dir-link';symlink($private,$alias);
        try {$reject($alias.'/payload.json',$checkout,$public);} finally {unlink($alias);}
    });
    $check('public-symlink-alias-to-private-rejected', static function() use($private,$checkout,$public,$reject):void {
        $alias=$public.'/source-link';symlink($private.'/payload.json',$alias);
        try {$reject($alias,$checkout,$public);} finally {unlink($alias);}
    });
    $check('checkout-file-rejected', static fn()=> $reject($checkout.'/in-checkout.json',$checkout,$public));
    $check('public-file-rejected', static fn()=> $reject($public.'/in-public.json',$checkout,$public));
    $check('dotdot-traversal-rejected', static fn()=> $reject($checkout.'/../private/payload.json',$checkout,$public));
    $check('dot-component-rejected', static fn()=> $reject($private.'/./payload.json',$checkout,$public));
    $check('double-slash-rejected', static fn()=> $reject($private.'//payload.json',$checkout,$public));
    $check('relative-path-rejected', static fn()=> $reject('private/payload.json',$checkout,$public));
    $check('missing-file-rejected', static fn()=> $reject($private.'/nope.json',$checkout,$public));
    $check('directory-rejected', static fn()=> $reject($private,$checkout,$public));
    $check('over-limit-file-rejected', static fn()=> $reject($private.'/payload.json',$checkout,$public,3));
    $check('zero-length-is-a-readable-source-file', static function()use($private,$checkout,$public):void {
        $p=$private.'/empty.json';file_put_contents($p,'');
        if(Guard::resolvedFile($p,$checkout,$public)!==$p)throw new RuntimeException('EMPTY_ERROR');
    });
    $check('missing-checkout-root-rejected', static fn()=> $reject($private.'/payload.json',$checkout.'/missing',$public));
    $check('bad-max-size-rejected', static fn()=> $reject($private.'/payload.json',$checkout,$public,0));
    $check('json-content-unchanged-by-guard', static function()use($private,$checkout,$public):void {
        $p=$private.'/payload.json';$before=hash_file('sha256',$p);
        Guard::resolvedFile($p,$checkout,$public);
        if(hash_file('sha256',$p)!==$before)throw new RuntimeException('MUTATED');
    });
    $check('safe-reader-returns-the-exact-bytes', static function () use ($private,$checkout,$public):void {
        $bytes=Guard::readBytes($private.'/payload.json',$checkout,$public);
        if($bytes!=='{"synthetic":true}')throw new RuntimeException('WRONG_BYTES');
    });
    $check('safe-reader-rejects-symlink-ancestor', static function () use ($root,$private,$checkout,$public):void {
        $link=$root.'/through-parent';symlink($private,$link);
        try {
            try {Guard::readBytes($link.'/payload.json',$checkout,$public);} 
            catch(InvalidArgumentException $e) {return;}
            throw new RuntimeException('SYMLINK_OPENED');
        } finally {unlink($link);}
    });
    $check('safe-reader-rejects-oversized-bytes', static function () use ($private,$checkout,$public):void {
        try {Guard::readBytes($private.'/payload.json',$checkout,$public,8);} 
        catch(InvalidArgumentException $e) {return;}
        throw new RuntimeException('TOO_LARGE_ACCEPTED');
    });
    $check('safe-reader-rejects-checkout-file', static function () use ($checkout,$public):void {
        try {Guard::readBytes($checkout.'/in-checkout.json',$checkout,$public);} 
        catch(InvalidArgumentException $e) {return;}
        throw new RuntimeException('CHECKOUT_OPENED');
    });
} finally {$prune($root);}
echo json_encode(['suite'=>'UC011_PRIVATE_INPUT_PATHS','passed'=>$pass,'failed'=>$fail,'mysql'=>'NOT_EXECUTED'],JSON_THROW_ON_ERROR),"\n";
exit($pass === 22 && $fail === 0 ? 0 : 1);
