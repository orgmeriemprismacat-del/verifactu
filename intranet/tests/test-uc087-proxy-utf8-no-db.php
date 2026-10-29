<?php

declare(strict_types=1);

// Real INTRANET validator; no session, DB, HMAC transport or side effects.
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';

$base = ['action'=>'preview','entity_id'=>7,'inscription_ids'=>[11],
    'billing_country'=>'ES','billing_id_type'=>'NIF'];
$passed = 0;
$ok = static function (string $name, callable $test) use (&$passed): void {
    if ($test() !== true) throw new RuntimeException('FAIL '.$name);
    echo "PASS {$name}\n";
    ++$passed;
};
$denied = static function (string $name, array $data) use ($ok): void {
    $ok($name, static function () use ($data): bool {
        try { SifUc004IssueRequestValidator::normalize($data); }
        catch (InvalidArgumentException $e) { return $e->getCode() === 422; }
        return false;
    });
};
$ok('100 accented province characters accepted with php -n', static function () use ($base): bool {
    $province = str_repeat('À', 100);
    $got = SifUc004IssueRequestValidator::normalize($base + ['billing_province'=>$province]);
    return ($got['billing_province']??null) === $province;
});
$denied('101 accented province characters denied', $base + ['billing_province'=>str_repeat('À',101)]);
foreach (["\u{00A0}\u{00A0}", "\u{200B}\u{200B}", "\u{FEFF}\u{FEFF}",
    "Bar\u{202E}celona", "Par\u{FFFE}is", "Par\u{FFFF}is",
    "\xFF", '<x>'] as $n=>$province) {
    $denied('invalid Unicode province '.$n, $base + ['billing_province'=>$province]);
}
$ok('NIF correction kept as separate signed field', static function () use ($base): bool {
    $got=SifUc004IssueRequestValidator::normalize($base+['billing_document'=>'B12345674']);
    return ($got['billing_document']??null)==='B12345674';
});
$ok('foreign ID case and document country retained', static function () use ($base): bool {
    $x=$base;$x['billing_country']='FR';$x['billing_id_type']='03';
    $x['billing_id_country']='DE';$x['billing_document']='pA-1234/7';
    $got=SifUc004IssueRequestValidator::normalize($x);
    return ($got['billing_document']??null)==='pA-1234/7'
        && ($got['billing_id_country']??null)==='DE';
});
foreach ([null,'', "\u{00A0}", "\u{200B}", "a\u{202E}b", '<ID>',
    str_repeat('A',21), "\xFF"] as $i=>$value) {
    $denied('invalid NIF operator document '.$i,$base+['billing_document'=>$value]);
}
$denied('unapproved type 07', array_replace($base,['billing_id_type'=>'07']));
$denied('country format rejected', array_replace($base,['billing_country'=>'ZZZ']));
$ok('ordered canonical selection',static function() use($base):bool {
    $got=SifUc004IssueRequestValidator::normalize(array_replace($base,['inscription_ids'=>[12,11]]));
    return $got['inscription_ids']===[11,12];
});
$ok('raw JSON selection array shape preserved', static function() use($base):bool {
    $body=json_encode($base,JSON_THROW_ON_ERROR);
    SifUc004IssueRequestValidator::assertRawJsonSelectionArray($body);
    return true;
});
$denied('boolean consent cannot bypass typed confirm',array_replace($base,[
    'action'=>'confirm','confirmed_fiscal_snapshot'=>1,
    'expected_fingerprint'=>str_repeat('a',64),
]));
$ok('explicit V2 confirmation remains available',static function() use($base):bool {
    $data=array_replace($base,['action'=>'confirm',
        'confirmed_fiscal_snapshot'=>true,
        'expected_fingerprint'=>str_repeat('a',64),'billing_document'=>'B12345674']);
    $got=SifUc004IssueRequestValidator::normalize($data);
    return $got['confirmed_fiscal_snapshot']===true
        && $got['billing_document']==='B12345674';
});
echo "UC087 real proxy UTF8: {$passed} PASS, 0 FAIL\n";
if ($passed !== 26) exit(1);
