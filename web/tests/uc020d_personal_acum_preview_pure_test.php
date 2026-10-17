<?php
declare(strict_types=1);

// Exact production preview helper and synthetic identity only.
// No HTTP, database, email, payment, ledger, SIF or flags changed on hosting.
require dirname(__DIR__) . '/inc/PersonalPromotionPreview.php';
$row = [
    'DNI'=>'SYNTHETIC-A', 'MES'=>'OCT', 'CURS'=>'CURS', 'PERCENTATGE'=>10,
    'USED'=>0, 'DATAI'=>'2026-10-16 00:00:00',
    'DATAF'=>'2026-10-18 00:00:00', 'TIPUS_CALC'=>0,
    'PREU'=>'0.00', 'PREU_FIX'=>'0.00', 'ACUM'=>1, 'VALID_NOW'=>1,
];
$keys = [
    'WEB_COURSE_STACKED_PROMOTION_ENABLED',
    'WEB_COURSE_TEMPORAL_PROMOTION_ENABLED',
    'WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED',
];
$originals = array_map(static fn($key)=>getenv($key), $keys);
$count=0;
$check=static function(bool $yes,string $label)use(&$count):void {
    if(!$yes)throw new RuntimeException('FAIL '.$label);
    ++$count;
};
$preview=static function(array $r, string $doc='SYNTHETIC-A'):string {
    return PersonalPromotionPreview::render($r,$doc,'CURS','30','OCT');
};
$set=static function(array $values)use($keys):void {
    foreach($keys as $index=>$key)putenv($key.'='.(string)($values[$index]??'0'));
};
try {
    $set(['0','0','0']);
    $check($preview($row)==='0','all flags OFF hides ACUM1');
    $set(['1','0','0']);
    $check($preview($row)==='0','stacked alone is insufficient');
    $set(['1','1','0']);
    $check($preview($row)==='0','fiscal bridge missing blocks preview');
    $set(['0','1','1']);
    $check($preview($row)==='0','stacked flag missing blocks preview');
    $set(['1','0','1']);
    $check($preview($row)==='0','temporal flag missing blocks preview');
    $set(['1','1','1']);
    $result=$preview($row);
    $check($result!=='0','fully gated ACUM1 preview allowed');
    $parts=explode('|',$result);
    $check(count($parts)===11 && $parts[10]==='1','exact 11-field contract with ACUM1');
    $check($parts[3]==='' && !str_contains($result,'SYNTHETIC-A'),
        'buyer ID never disclosed in preview');
    $check($parts[6]==='10' && $parts[7]==='0','percentage and mode read from source');
    $check($preview($row,'SYNTHETIC-B')==='0','other holder is refused');
    $check($preview(array_replace($row,['USED'=>1]))==='0','already used is refused');
    $check($preview(array_replace($row,['VALID_NOW'=>0]))==='0',
        'MySQL time verdict is required');
    $check($preview(array_replace($row,['ACUM'=>'01']))==='0',
        'malformed ACUM is never coerced to one');
    $check($preview(array_replace($row,['ACUM'=>2]))==='0',
        'unsupported ACUM is refused');
    $set(['0','0','0']);
    $nonStack=$preview(array_replace($row,['ACUM'=>0]));
    $check($nonStack!=='0' && explode('|',$nonStack)[10]==='0',
        'ACUM0 keeps the legacy privacy-safe preview with stacked OFF');
    $set(['1','1','1']);
    $holderless=$preview(array_replace($row,['DNI'=>'']), '');
    $check($holderless!=='0' && explode('|',$holderless)[3]==='',
        'unbound promotional code still never discloses an identity');
} finally {
    foreach($keys as $i=>$key) {
        if($originals[$i]===false)putenv($key);
        else putenv($key.'='.$originals[$i]);
    }
}
echo "UC020dPersonalAcumPreview: {$count} PASS (pure PHP, no HTTP/DB)\n";
