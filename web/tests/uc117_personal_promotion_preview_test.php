<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/PersonalPromotionPreview.php';
$base = ['DNI'=>'DOC-A','MES'=>'10','CURS'=>'CURS','PERCENTATGE'=>20,'USED'=>0,
 'DATAI'=>'2026-10-15 10:00:00','DATAF'=>'2026-10-17 23:59:59',
 'TIPUS_CALC'=>0,'PREU'=>'0.00','PREU_FIX'=>'0.00','ACUM'=>0,'VALID_NOW'=>1];
$now = new DateTimeImmutable('2026-10-16 12:00:00', new DateTimeZone('Europe/Madrid'));
$cases = [
 ['valid', $base, 'DOC-A','CURS','10',true],
 ['other holder',$base,'DOC-B','CURS','10',false],
 ['missing holder',$base,'','CURS','10',false],
 ['other course',$base,'DOC-A','OTHER','10',false],
 ['other edition',$base,'DOC-A','CURS','11',false],
 ['used',array_replace($base,['USED'=>1]),'DOC-A','CURS','10',false],
 ['single accumulated coupon',array_replace($base,['ACUM'=>1]),'DOC-A','CURS','10',true],
 ['ACUM invalid 2',array_replace($base,['ACUM'=>2]),'DOC-A','CURS','10',false],
 ['ACUM invalid negative',array_replace($base,['ACUM'=>'-1']),'DOC-A','CURS','10',false],
 ['ACUM 1 valid amount',array_replace($base,['ACUM'=>1,'TIPUS_CALC'=>1,'PREU'=>'5.25']),'DOC-A','CURS','10',true],
 ['ACUM 1 valid fixed final price',array_replace($base,['ACUM'=>1,'TIPUS_CALC'=>2,'PREU_FIX'=>'50.00']),'DOC-A','CURS','10',true],
 ['expired',array_replace($base,['DATAF'=>'2026-10-15 23:59:59','VALID_NOW'=>0]),'DOC-A','CURS','10',false],
 ['future',array_replace($base,['DATAI'=>'2026-10-17 10:00:00','VALID_NOW'=>0]),'DOC-A','CURS','10',false],
 ['bad percentage',array_replace($base,['PERCENTATGE'=>120]),'DOC-A','CURS','10',false],
 ['holderless',array_replace($base,['DNI'=>'']),'','CURS','10',true],
 ['bad amount',array_replace($base,['TIPUS_CALC'=>2,'PREU_FIX'=>'invalid']),'DOC-A','CURS','10',false],
 ['nonnumeric USED',array_replace($base,['USED'=>'invalid']),'DOC-A','CURS','10',false],
 ['nonnumeric ACUM',array_replace($base,['ACUM'=>'invalid']),'DOC-A','CURS','10',false],
 ['nonnumeric mode',array_replace($base,['TIPUS_CALC'=>'invalid']),'DOC-A','CURS','10',false],
 ['nonnumeric percent',array_replace($base,['PERCENTATGE'=>'20units']),'DOC-A','CURS','10',false],
 ['bad fixed delimiter',array_replace($base,['TIPUS_CALC'=>2,'PREU_FIX'=>'1|DOC-A']),'DOC-A','CURS','10',false],
 ['bad inactive amount sanitized',array_replace($base,['PREU'=>'private|DOC-A']),'DOC-A','CURS','10',true],
 ['valid fixed',array_replace($base,['TIPUS_CALC'=>2,'PREU_FIX'=>'50.00']),'DOC-A','CURS','10',true],
 ['valid amount',array_replace($base,['TIPUS_CALC'=>1,'PREU'=>'5.25']),'DOC-A','CURS','10',true],
 ['missing DB verdict',array_diff_key($base,['VALID_NOW'=>true]),'DOC-A','CURS','10',false],
 ['malformed DB verdict',array_replace($base,['VALID_NOW'=>'1garbage']),'DOC-A','CURS','10',false],
 ['null DB verdict',array_replace($base,['VALID_NOW'=>null]),'DOC-A','CURS','10',false],
 ['false DB verdict',array_replace($base,['VALID_NOW'=>false]),'DOC-A','CURS','10',false],
 ['DB UTC future despite Madrid date',array_replace($base,['DATAI'=>'2026-10-16 11:30:00','VALID_NOW'=>0]),'DOC-A','CURS','10',false],
 ['DB valid despite PHP zone',array_replace($base,['DATAI'=>'2026-10-16 12:30:00','VALID_NOW'=>'1']),'DOC-A','CURS','10',true],
 ['zero reduction',array_replace($base,['TIPUS_CALC'=>1,'PREU'=>'0.00']),'DOC-A','CURS','10',false]
];
foreach ($cases as [$name,$row,$holder,$course,$edition,$expected]) {
 $response=PersonalPromotionPreview::render($row,$holder,$course,'30',$edition,$now);
 $fields = $response === '0' ? [] : explode('|', $response);
 if (($response !== '0') !== $expected
     || str_contains($response, 'DOC-A')
     || ($expected && (count($fields) !== 11 || $fields[3] !== ''
         || $fields[10] !== (string) $row['ACUM']))) {
  throw new RuntimeException('Failed: '.$name);
 }
}
echo 'PASS '.count($cases)." checks\n";
