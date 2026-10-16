<?php

declare(strict_types=1);

require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Repository/GroupEnrollmentPricingSnapshotReader.php';
require __DIR__ . '/../../web/inc/GroupEnrollmentPricingSnapshot.php';

use Prisma\Sif\Repository\GroupEnrollmentPricingSnapshotReader;

final class Uc016PriceFakeDb extends PDO
{
    public function __construct(public array $rows) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM group_enrollment_pricing_snapshot')) {
            throw new RuntimeException('Unexpected SQL from group pricing reader');
        }
        return new Uc016PriceFakeStatement($this);
    }
}
final class Uc016PriceFakeStatement extends PDOStatement
{
    public function __construct(private Uc016PriceFakeDb $db) {}
    public function execute(?array $params = null): bool
    {
        $this->idpag = (int) (($params ?? [])[0] ?? 0);
        return true;
    }
    private int $idpag = 0;

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return array_values(array_filter($this->db->rows,
            fn(array $row): bool => (int) ($row['IDPAG'] ?? 0) === $this->idpag));
    }
}

$quote = GroupEnrollmentPricingSnapshot::quote('100.00', '80.00', 3, null, 3);
$rows = [];
foreach ([801,802] as $id) {
    $rows[] = [
        'ID_INSC' => (string) $id, 'IDPAG' => '950',
        'BASE_AMOUNT' => $quote['base'], 'DISCOUNT_AMOUNT' => $quote['discount'],
        'NET_AMOUNT' => $quote['net'], 'DISCOUNT_SOURCE' => 'GROUP_TIER',
        'TIER_MIN' => (string) $quote['tier_min'],
        'TIER_MAX' => null, 'GROUP_SIZE' => (string) $quote['group_size'],
        'SOURCE_SHA256' => GroupEnrollmentPricingSnapshot::fingerprint($id,950,$quote),
    ];
}
$items = [
    ['inscription' => ['ID' => 801, 'A_PAGAR' => '80.00']],
    ['inscription' => ['ID' => 802, 'A_PAGAR' => '80.00']],
];
$reader = new GroupEnrollmentPricingSnapshotReader();
$pass = 0; $fail = 0;
try {
    $enriched = $reader->enrich(new Uc016PriceFakeDb($rows),950,$items);
    if (count($enriched)!==2) throw new RuntimeException('Wrong item count');
    foreach ($enriched as $item) {
        if (($item['inscription']['IMPORT_BASE'] ?? null) !== '100.00'
            || ($item['inscription']['DESC_IMPORT'] ?? null) !== '20.00'
            || ($item['inscription']['DESC_ORIGEN'] ?? null) !== 'GROUP_TIER'
            || ($item['inscription']['DESC_MODE'] ?? null) !== 'AMOUNT') {
            throw new RuntimeException('Frozen base/discount missing');
        }
    }
    $pass++;
} catch(Throwable $e) {$fail++;fwrite(STDERR,"FAIL reader valid: ".$e->getMessage()."\n");}
try {
    $historic=$reader->enrich(new Uc016PriceFakeDb([]),950,$items);
    if ($historic!==$items) throw new RuntimeException('Historic no-snapshot should not invent prices');
    $pass++;
} catch(Throwable $e){$fail++;fwrite(STDERR,"FAIL historical: ".$e->getMessage()."\n");}
$invalid=[
    'one missing price' => function(array &$r,array &$i):void{array_pop($r);},
    'duplicate price' => function(array &$r,array &$i):void{$r[1]['ID_INSC']='801';},
    'changed net after enrollment' => function(array &$r,array &$i):void{$i[1]['inscription']['A_PAGAR']='90.00';},
    'changed base' => function(array &$r,array &$i):void{$r[0]['BASE_AMOUNT']='110.00';},
    'discount mismatches base' => function(array &$r,array &$i):void{$r[0]['DISCOUNT_AMOUNT']='19.99';},
    'subcent invoice discount' => function(array &$r,array &$i):void{$r[0]['DISCOUNT_AMOUNT']='20.001';},
    'float persisted discount' => function(array &$r,array &$i):void{$r[0]['DISCOUNT_AMOUNT']=20.0;},
    'bad source' => function(array &$r,array &$i):void{$r[0]['DISCOUNT_SOURCE']='MANUAL';},
    'bad hash' => function(array &$r,array &$i):void{$r[0]['SOURCE_SHA256']=str_repeat('0',64);},
    'unknown inscription' => function(array &$r,array &$i):void{$i[1]['inscription']['ID']=900;},
    'duplicate item' => function(array &$r,array &$i):void{$i[1]['inscription']['ID']=801;},
    'third decimal net' => function(array &$r,array &$i):void{$r[0]['NET_AMOUNT']='80.005';},
    'base lower than net' => function(array &$r,array &$i):void{$r[0]['BASE_AMOUNT']='79.99';},
    'net is zero' => function(array &$r,array &$i):void{$r[0]['NET_AMOUNT']='0.00';},
    'bad tier min' => function(array &$r,array &$i):void{$r[0]['TIER_MIN']='0';},
    'bad tier max' => function(array &$r,array &$i):void{$r[0]['TIER_MAX']='2';},
    'wrong scope size' => function(array &$r,array &$i):void{$r[0]['GROUP_SIZE']='2';},
    'invalid source-hash type' => function(array &$r,array &$i):void{$r[0]['SOURCE_SHA256']=null;},
    'not canonical group amount' => function(array &$r,array &$i):void{$i[0]['inscription']['A_PAGAR']='80.001';},
];
foreach($invalid as $name=>$mutate){
    $r=$rows;$i=$items;$mutate($r,$i);
    try {$reader->enrich(new Uc016PriceFakeDb($r),950,$i);$fail++;fwrite(STDERR,"FAIL rejected {$name}\n");}
    catch(RuntimeException $e){$pass++;}
}
printf("UC-016 SIF immutable group price read: PASS %d / FAIL %d\n",$pass,$fail);
exit($fail===0?0:1);
