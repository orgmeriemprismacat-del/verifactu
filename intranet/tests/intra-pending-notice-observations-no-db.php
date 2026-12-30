<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeObservationPolicy.php';
$p = IntranetPendingNoticeObservationPolicy::class;
$count = 0;
$check = static function (bool $ok, string $name) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    ++$count;
    echo 'PASS ' . $name . PHP_EOL;
};
$reject = static function (callable $fn, int $code, string $name) use ($check): void {
    try { $fn(); } catch (RuntimeException $e) { $check($e->getCode() === $code, $name); return; }
    $check(false, $name);
};
$base = ['id_insc'=>123, 'curs'=>'ABC', 'any'=>2026, 'mes'=>'12', 'version'=>$p::version(null), 'observacions'=>"Línia 1\nLínia 2"];
$check($p::input($base) === $base, 'valid multiline');
$check($p::input(array_replace($base, ['observacions'=>'']))['observacions'] === '', 'clear');
$check($p::version(null) !== $p::version(''), 'NULL distinct');
$check($p::version(' a ') !== $p::version('a'), 'exact whitespace');
$p::assertCurrent(null, $base['version']);
$check(true, 'current token');
$reject(fn()=> $p::assertCurrent('other', $base['version']), 409, 'concurrent update');
foreach ([
    ['id_insc'=>0], ['id_insc'=>true], ['curs'=>'A0'], ['curs'=>'../a'], ['mes'=>''],
    ['any'=>1999], ['version'=>'bad'], ['observacions'=>[]], ['observacions'=>"a\x00b"],
    ['observacions'=>"\xff"], ['observacions'=>str_repeat('a',16385)], ['extra'=>'x'],
] as $i=>$bad) {
    $reject(fn()=> $p::input(array_replace($base,$bad)), 422, 'invalid input ' . $i);
}
$p::assertFits('é', 1, 2);
$check(true, 'multibyte fits');
$reject(fn()=> $p::assertFits('é', 1, 1), 422, 'byte limit');
$reject(fn()=> $p::assertFits('ab', 1, 4), 422, 'character limit');
$check($p::mayWrite(['2'], '1|2'), 'WRITE role matches');
$check(!$p::mayWrite(['2'], '12|3'), 'READ-only/no matching WRITE denied');
$check(!$p::mayWrite(['2'], '02'), 'no loose role matching');
$check(!$p::mayWrite(null, '2'), 'missing roles denied');
echo $count . ' observation policy checks PASS' . PHP_EOL;
