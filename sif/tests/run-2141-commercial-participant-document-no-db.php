<?php
declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CommercialParticipantDocumentEvidence as Evidence;

$base = ['source'=>'legacy_inscription','source_id'=>77];
$row = ['DNI'=>'AB/123','TIPUS_DOCUMENT'=>'PASSAPORT','PAIS_EMISSOR_DOCUMENT'=>'FR'];
$expected = Evidence::freeze($base, $row, 77);
$assert = static function (bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException('FAIL '.$name);
    echo 'PASS '.$name.PHP_EOL;
};
$reject = static function (callable $call, string $name) use ($assert): void {
    try { $call(); }
    catch (SifException $exception) {
        $assert($exception->getCode() === 409, $name);
        return;
    }
    $assert(false, $name);
};
$encode = static fn(array $v): string => json_encode($v, JSON_THROW_ON_ERROR);
$assert(Evidence::freeze($base, ['DNI'=>'AB/123'], 77) === $base, 'old layout unchanged');
$assert(Evidence::freeze($base, ['DNI'=>'AB/123','TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null], 77) === $base, 'unknown classification unchanged');
$assert($expected['document_identity']['type'] === 'PASSAPORT' && $expected['document_identity']['country'] === 'FR', 'freeze classification');
$assert(!str_contains($encode($expected), 'AB/123'), 'no duplicate raw number in JSON');
Evidence::assertMatches($encode($expected), $expected);
$assert(true, 'exact replay');
$reordered = array_reverse($expected, true);
$reordered['document_identity'] = array_reverse($reordered['document_identity'], true);
Evidence::assertMatches($encode($reordered), $expected);
$assert(true, 'JSON reordered');
foreach (['DNI'=>'AB123','TIPUS_DOCUMENT'=>'DOC_ID_ESTRANGER','PAIS_EMISSOR_DOCUMENT'=>'DE'] as $field=>$value) {
    $changed = Evidence::freeze($base, array_replace($row, [$field=>$value]), 77);
    $reject(static fn()=>Evidence::assertMatches($encode($expected), $changed), 'changed '.$field);
}
$reject(static fn()=>Evidence::assertMatches($encode($expected), Evidence::freeze($base, $row, 78)), 'changed source scope');
$reject(static fn()=>Evidence::assertMatches($encode($base), $expected), 'cannot retrofit historic typed evidence');
$reject(static fn()=>Evidence::assertMatches($encode($expected), $base), 'cannot drop frozen evidence');
$reject(static fn()=>Evidence::assertMatches('null', $expected), 'invalid snapshot');
$reject(static fn()=>Evidence::freeze($base, array_diff_key($row, ['TIPUS_DOCUMENT'=>true]), 77), 'missing classification field');
$reject(static fn()=>Evidence::freeze($base, array_replace($row, ['PAIS_EMISSOR_DOCUMENT'=>null]), 77), 'partial classification');
$reject(static fn()=>Evidence::freeze($base, array_replace($row, ['PAIS_EMISSOR_DOCUMENT'=>'QU']), 77), 'invalid country');
$reject(static fn()=>Evidence::freeze($base, array_replace($row, ['DNI'=>'ab/123']), 77), 'noncanonical typed document');
foreach ([3,20,21,30] as $len) {
    $assert(isset(Evidence::freeze($base, array_replace($row,['DNI'=>str_repeat('A',$len)]),77)['document_identity']), 'participant length '.$len);
}
$reject(static fn()=>Evidence::freeze($base,array_replace($row,['DNI'=>str_repeat('A',31)]),77), 'participant length 31 rejected');
$spanish = ['DNI'=>'00000000T','TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'];
$assert(isset(Evidence::freeze($base,$spanish,77)['document_identity']), 'valid Spanish control');
$reject(static fn()=>Evidence::freeze($base,array_replace($spanish,['DNI'=>'00000000A']),77), 'invalid Spanish control');
$reject(static fn()=>Evidence::freeze($base,array_replace($spanish,['PAIS_EMISSOR_DOCUMENT'=>'FR']),77), 'Spanish issuer mismatch');
