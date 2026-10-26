<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountPendingReceiptIntegrity;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/SensitiveDiscountPendingReceiptIntegrity.php';

const REQUEST_SHA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

function fixture(string $type = '5'): array
{
    $enrollment = [
        'DNI' => '12345678Z', 'CURS' => 'COURSE_A',
        'ANY' => 2026, 'MES' => 'O1', 'TIPUS_DESC' => $type,
        'IDPAG'=>901,'NOM' => 'Protected Person', 'CORREU' => 'private@example.com',
    ];
    // The independent source of this formula is WEB Uc107EnrollmentMutex.
    $academic = 'uc107:reg:' . substr(hash('sha256', json_encode(
        ['web_dev', '12345678Z', 'COURSE_A', 2026, 'O1'],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    )), 0, 54);
    // This order and encoding match UC020bPendingEnrollmentWriter.
    $quote = hash('sha256', json_encode([
        'academic_lock' => $academic,
        'request_hash' => REQUEST_SHA,
        'course' => 'COURSE_A',
        'year' => 2026,
        'edition' => 'O1',
        'type' => (int)$type,
        'gross' => '100.00',
        'net' => '80.00','idpag'=>901,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    return [$enrollment, [
        'REQUEST_HASH' => REQUEST_SHA,
        'ACADEMIC_KEY' => $academic,
        'QUOTE_FINGERPRINT' => $quote,
    ]];
}

$passed=0; $failed=0;
function check(bool $value, string $label): void
{
    global $passed,$failed;
    if ($value) {++$passed;echo "[PASS] $label\n";}
    else {++$failed;fwrite(STDERR,"[FAIL] $label\n");}
}
function blocks(callable $fn, string $label): void
{
    try {$fn();check(false,$label);}
    catch (SifException $e) {check($e->getCode()===409,$label);}
    catch (Throwable $e) {check(false,$label.' unexpected '.$e::class);}
}
[$e,$r]=fixture();
$verified=SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00');
check($verified['academic_key']===$r['ACADEMIC_KEY'],'academic key matches WEB UC107 exact serialization');
check($verified['quote_fingerprint']===$r['QUOTE_FINGERPRINT'],'quote fingerprint matches WEB canonical JSON');
check(count($verified)===2,'only two opaque hashes returned');
check(!str_contains(json_encode($verified),'private@example.com'),'no personal email exposed');
check(!str_contains(json_encode($verified),'Protected Person'),'no beneficiary name exposed');
check($verified===SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'replay fingerprint deterministic');
foreach(['5','6','7','8'] as $category){
    [$subject,$receipt]=fixture($category);
    check(SensitiveDiscountPendingReceiptIntegrity::assertMatches(
        REQUEST_SHA,$subject,$receipt,'100.00','80.00')['quote_fingerprint']===$receipt['QUOTE_FINGERPRINT'],
        'category '.$category.' retains exact byte-compatible quote');
}
[$e,$r]=fixture();$r['ACADEMIC_KEY']='uc107:reg:'.str_repeat('f',54);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'altered academic key rejected');
[$e,$r]=fixture();$r['QUOTE_FINGERPRINT']=str_repeat('b',64);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'well-formed but altered quote hash rejected');
[$e,$r]=fixture();$r['REQUEST_HASH']=str_repeat('b',64);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'foreign request hash rejected');
foreach([
    ['DNI','87654321Z'],['CURS','COURSE_B'],['ANY',2027],['MES','O2'],
    ['TIPUS_DESC','8'],['DNI','12345678z'],['DNI','12345678Ž'],
    ['CURS','course_a'],['MES','O123'],['ANY',2026.5],['TIPUS_DESC',4],
] as [$key,$value]){
    [$e,$r]=fixture();$e[$key]=$value;
    blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),
        'invalid or changed enrollment '.$key.' rejected');
}
foreach([['99.99','80.00'],['100.00','79.99'],['100.000','80.00'],
    ['100.00',80.0],['100.00','0.00'],['100.00','-1.00']] as [$gross,$net]){
    [$e,$r]=fixture();
    blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,(string)$gross,(string)$net),
        'drifting or invalid money rejected: '.$gross.'/'.$net);
}
[$e,$r]=fixture();unset($r['QUOTE_FINGERPRINT']);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'missing quote checksum rejected');
[$e,$r]=fixture();unset($e['DNI']);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'missing identity rejected');
[$e,$r]=fixture();
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches('bad',$e,$r,'100.00','80.00'),'malformed request hash rejected');
echo "UC020b pending receipt integrity: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
