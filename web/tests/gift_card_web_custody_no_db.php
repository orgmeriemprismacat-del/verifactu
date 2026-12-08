<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/WebGiftCardReservationCustody.php';
use Prisma\Sif\Service\WebGiftCardReservationCustody as Store;

function ok(bool $v, string $msg): void { if (!$v) throw new RuntimeException($msg); }
function rejects(callable $fn): void { try { $fn(); } catch (Throwable $e) { return; } throw new RuntimeException('Expected rejection'); }
$base = sys_get_temp_dir() . '/gift-web-qa-' . bin2hex(random_bytes(8));
mkdir($base, 0700); mkdir($base . '/public',0700); mkdir($base . '/pay-public',0700); mkdir($base . '/cards',0700);
putenv('SIF_ENV=development'); putenv('SIF_GIFT_WEB_CARD_ROOT=' . $base . '/cards'); putenv('SIF_GIFT_WEB_PUBLIC_ROOT=' . $base . '/public');
try {
    $web = new Store($base . '/public'); $pay = new Store($base . '/pay-public');
    $fields = Store::fields(['CCURS'=>'C1','NOM_CURS'=>'Educació','ESTIL'=>2,'DESTI'=>'Ada','DEDICATORIA'=>'Felicitats','ORIGEN'=>'Maria','CODI'=>'TEST-CODE']);
    $calls = 0;
    $render = static function(array $f) use (&$calls): string { $calls++; return "%PDF-1.4\nsynthetic " . $f['code'] . "\n%%EOF\n"; };
    ok($pay->read(1,$fields) === null, 'No PDF before preparation');
    ok($web->prepare(1,$fields,$render,false) === null && $calls === 0, 'No replay creation');
    rejects(fn()=> $web->prepare(2,$fields,static function(): string { throw new RuntimeException('render unavailable'); },true));
    ok($pay->read(2,$fields) === null, 'Failed first render is not payable');
    $recoveryCalls = 0;
    $recover = static function(array $f) use (&$recoveryCalls): string {
        $recoveryCalls++; return "%PDF-1.4\nrecovered " . $f['code'] . "\n%%EOF\n";
    };
    $wrongFields = $fields; $wrongFields['recipient'] = 'Changed';
    rejects(fn()=> $web->prepare(2,$wrongFields,$recover,false));
    ok($recoveryCalls === 0, 'No recovery with altered personalization');
    $recovered = $web->prepare(2,$fields,$recover,false);
    ok($recoveryCalls === 1 && $pay->read(2,$fields,$recovered['proof'])['hash'] === $recovered['hash'], 'Retry initial failed render');
    unlink($base . '/cards/development-gift-2/card.pdf');
    unlink($base . '/cards/development-gift-2/metadata.json');
    rmdir($base . '/cards/development-gift-2');
    rejects(fn()=> $web->prepare(2,$fields,$recover,false));
    ok($recoveryCalls === 1, 'Published card lost: never regenerate');
    $first = $web->prepare(1,$fields,$render,true);
    $second = $web->prepare(1,$fields,$render,false);
    ok($calls === 1 && $first['bytes'] === $second['bytes'], 'Immutable replay');
    ok($pay->read(1,$fields,$first['proof'])['hash'] === $first['hash'], 'PAY reads pinned original');
    $reordered = $first['proof']; ksort($reordered);
    ok($pay->read(1,$fields,$reordered)['hash'] === $first['hash'], 'MySQL reordered JSON proof');
    $changed = $fields; $changed['recipient']='Other';
    rejects(fn()=> $pay->read(1,$changed,$first['proof']));
    $wrong = $first['proof']; $wrong['pdf_sha256']=str_repeat('0',64);
    rejects(fn()=> $pay->read(1,$fields,$wrong));
    $seal = $base . '/cards/development-gift-1.sealed';
    $sealBytes = file_get_contents($seal);
    unlink($seal);
    rejects(fn()=> $pay->read(1,$fields,$first['proof']));
    rejects(fn()=> $web->prepare(1,$fields,$render,false));
    ok($calls === 1, 'Missing seal must not authorize delivery or regeneration');
    file_put_contents($seal,$sealBytes); chmod($seal,0600);
    $pdf = $base . '/cards/development-gift-1/card.pdf';
    file_put_contents($pdf, "%PDF-1.4\ncorrupt\n%%EOF\n");
    rejects(fn()=> $pay->read(1,$fields,$first['proof']));
    putenv('SIF_GIFT_WEB_CARD_ROOT=' . $base . '/public');
    rejects(fn()=>new Store($base . '/pay-public'));
    echo "WEB gift custody synthetic checks PASS\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) { if($item->isDir()&&!$item->isLink()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($base);
}
