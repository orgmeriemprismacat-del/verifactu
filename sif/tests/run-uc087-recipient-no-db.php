<?php
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary as Guard;
$bill=['country'=>'ES','nif'=>'12345678Z'];
$passes=0;
function yes(string $case, callable $call, $expected=null):void{global $passes;$v=$call();if($expected!==null && $v!==$expected)throw new RuntimeException($case.' result '.json_encode($v));echo "PASS $case\n";$passes++;}
function reject(string $case, callable $call, int $code):void{global $passes;try{$call();}catch(Prisma\Sif\Exception\SifException $e){if($e->getCode()!==$code)throw new RuntimeException("$case code=".$e->getCode()); echo "PASS $case\n";$passes++;return;}throw new RuntimeException("$case accepted");}
$previousGate = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
try {
yes('domicile ES NIF',fn()=>Guard::toAeatIdentifier($bill),['NIF'=>'12345678Z']);
yes('default ES if omitted',fn()=>Guard::toAeatIdentifier(['nif'=>'12345678Z']),['NIF'=>'12345678Z']);
yes('resident FR Spanish NIF explicitly classified',fn()=>Guard::toAeatIdentifier(['nif'=>'12345678z','country'=>'FR','id_type'=>'NIF']),['NIF'=>'12345678Z']);
reject('resident FR type absent',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'12345678Z']),422);
reject('null country not default',fn()=>Guard::toAeatIdentifier(['country'=>null,'nif'=>'12345678Z']),422);
reject('country invalid',fn()=>Guard::toAeatIdentifier(['country'=>'FRE','nif'=>'12345678Z']),422);
reject('country must be uppercase canonical',fn()=>Guard::toAeatIdentifier(['country'=>'fr','nif'=>'12345678Z','id_type'=>'NIF']),422);
reject('document country must be canonical',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'AA-1','id_type'=>'03','id_country'=>' FR ']),422);
reject('NIF non-9',fn()=>Guard::toAeatIdentifier(['country'=>'ES','nif'=>'ABC1234567']),422);
reject('other type absent id country',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'FA1234567','id_type'=>'03']),422);
reject('foreign with issuer ES blocked',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'FA1234567','id_type'=>'03','id_country'=>'ES']),422);
yes('passport document preserves case and punctuation',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'a-1234/7','id_type'=>'03','id_country'=>'FR']),['IDOtro'=>['CodigoPais'=>'FR','IDType'=>'03','ID'=>'a-1234/7']]);
yes('VAT other country separate residence',fn()=>Guard::toAeatIdentifier(['country'=>'DE','nif'=>'FR12345678901','id_type'=>'02','id_country'=>'FR']),['IDOtro'=>['CodigoPais'=>'FR','IDType'=>'02','ID'=>'FR12345678901']]);
reject('not approved 07',fn()=>Guard::toAeatIdentifier(['country'=>'ES','nif'=>'ABC12345678','id_type'=>'07','id_country'=>'ES']),422);
reject('invalid type',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'ABC12345678','id_type'=>'VAT','id_country'=>'FR']),422);
reject('other too long',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>str_repeat('A',21),'id_type'=>'04','id_country'=>'FR']),422);
reject('other XML injection',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'<ID>','id_type'=>'04','id_country'=>'FR']),422);
reject('NIF mixed with other IDCountry',fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>'12345678Z','id_type'=>'NIF','id_country'=>'FR']),422);
reject('flag OFF fails before issue',fn()=>Guard::assertReadyToIssue(['country'=>'FR','nif'=>'a-1234/7','id_type'=>'03','id_country'=>'FR']),409);
yes('NIF abroad needs no flag',function(){ Guard::assertReadyToIssue(['country'=>'FR','nif'=>'12345678Z','id_type'=>'NIF']);return true;},true);
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1');
yes('gate accepts classified foreign only with flag enabled',function(){Guard::assertReadyToIssue(['country'=>'FR','nif'=>'a-1234/7','id_type'=>'03','id_country'=>'FR']);return true;},true);
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
reject('gate disabled again blocks new issuance',fn()=>Guard::assertReadyToIssue(['country'=>'FR','nif'=>'a-1234/7','id_type'=>'03','id_country'=>'FR']),409);
foreach (["AA\u{FFFE}BB", "AA\u{FFFF}BB", "AA\xC3\x28BB"] as $index => $invalid) {
    reject('XML-invalid document before issuance ' . $index,
        fn()=>Guard::toAeatIdentifier(['country'=>'FR','nif'=>$invalid,'id_type'=>'03','id_country'=>'FR']),422);
}
yes('checkout canonical ES NIF',fn()=>Guard::normalizeForCheckout(['country'=>'es','nif'=>'b-123.45678']),
    ['country'=>'ES','nif'=>'B12345678']);
yes('checkout NIF abroad explicit',fn()=>Guard::normalizeForCheckout(['country'=>'fr','nif'=>'12345678z','id_type'=>'nif','id_country'=>'']),
    ['country'=>'FR','nif'=>'12345678Z','id_type'=>'NIF']);
reject('checkout foreign type absent',fn()=>Guard::normalizeForCheckout(['country'=>'FR','nif'=>'12345678Z']),422);
reject('checkout empty foreign type is not inferred',fn()=>Guard::normalizeForCheckout(['country'=>'FR','nif'=>'12345678Z','id_type'=>'']),422);
reject('checkout malformed metadata',fn()=>Guard::normalizeForCheckout(['country'=>'ES','nif'=>'12345678Z','id_type'=>null]),422);
reject('checkout IDOtro OFF before intent',fn()=>Guard::normalizeForCheckout(['country'=>'FR','nif'=>'pA-1234/7','id_type'=>'03','id_country'=>'FR']),409);
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1');
yes('checkout preserves foreign ID case',fn()=>Guard::normalizeForCheckout(['country'=>'de','nif'=>' pA-1234/7 ','id_type'=>'03','id_country'=>'fr']),
    ['country'=>'DE','nif'=>'pA-1234/7','id_type'=>'03','id_country'=>'FR']);
// Regression: a Unicode-only-whitespace identifier must never reach the
// IDOtro gate or a fiscal freeze, even if explicitly enabled in this process.
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1');
foreach ([
    'NBSP' => "\u{00A0}",
    'EM SPACE' => "\u{2003}",
    'NARROW NBSP' => "\u{202F}",
    'mixed whites' => " \u{00A0}\u{2003} ",
    'ASCII whitespace' => " \t ",
] as $label => $emptyDocument) {
    $other = ['country' => 'FR', 'nif' => $emptyDocument,
        'id_type' => '03', 'id_country' => 'FR'];
    reject('IDOtro Unicode-empty ' . $label,
        fn() => Guard::toAeatIdentifier($other), 422);
    reject('checkout IDOtro Unicode-empty ' . $label,
        fn() => Guard::normalizeForCheckout($other), 422);
    reject('issuer IDOtro Unicode-empty ' . $label,
        fn() => Guard::assertReadyToIssue($other), 422);
    reject('NIF Unicode-empty ' . $label,
        fn() => Guard::toAeatIdentifier([
            'country' => 'ES', 'nif' => $emptyDocument, 'id_type' => 'NIF'
        ]), 422);
}
// Invisible Unicode formatting is not a legitimate document code. XML's
// permitted code-point ranges alone do not protect against bidi spoofing.
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1');
foreach ([
    'ZERO WIDTH SPACE' => "\u{200B}",
    'BOM' => "\u{FEFF}",
    'RIGHT-TO-LEFT OVERRIDE' => "\u{202E}",
    'WORD JOINER' => "\u{2060}",
    'embedded bidi override' => "a\u{202E}b-123",
] as $label => $formatDocument) {
    $spoof = ['country' => 'FR', 'nif' => $formatDocument,
        'id_type' => '03', 'id_country' => 'FR'];
    reject('format control document: ' . $label,
        fn() => Guard::toAeatIdentifier($spoof), 422);
    reject('checkout format control: ' . $label,
        fn() => Guard::normalizeForCheckout($spoof), 422);
    reject('issuance format control: ' . $label,
        fn() => Guard::assertReadyToIssue($spoof), 422);
}
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
echo "UC087 no-DB {$passes} PASS\n";
} finally {
    putenv($previousGate === false ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
        : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $previousGate);
}
