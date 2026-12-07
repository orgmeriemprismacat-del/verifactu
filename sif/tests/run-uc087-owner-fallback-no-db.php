<?php

declare(strict_types=1);

// Isolated SIF recipient policy with REAL classes, deliberately no autoload:
// this process simulates a deployed UC069 without the optional UC087 guard.
// No database, HTTP, flags, imports or fiscal writes.
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/InvoiceBeforePaymentRecipientInput.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentRecipientInput as Recipient;

if (class_exists('Prisma\\Sif\\Service\\FiscalRecipientIdentificationBoundary', false)) {
    throw new RuntimeException('UC087 fallback test must not load core guard');
}
$passed = 0;
$pass = static function (string $name, bool $condition) use (&$passed): void {
    if (!$condition) throw new RuntimeException("FAIL: {$name}");
    ++$passed;
    echo "PASS {$name}\n";
};
$denied = static function (string $name, callable $call, int $status) use ($pass): void {
    try {
        $call();
    } catch (SifException $e) {
        $pass($name, $e->getCode() === $status);
        return;
    }
    throw new RuntimeException("FAIL accepted: {$name}");
};
$base = ['billing' => ['country' => 'ES', 'nif' => 'B12345678'],
    'uc004_context' => ['billing_country_source' => 'OPERATOR_DECLARED']];
Recipient::assertConfirmed($base);
$pass('legacy ES NIF does not require optional UC087', true);
$explicit = $base;
$explicit['billing']['id_type'] = 'NIF';
$explicit['uc004_context']['billing_id_type_source'] = 'OPERATOR_DECLARED';
Recipient::assertConfirmed($explicit);
$pass('explicit existing ES NIF remains compatible', true);

$replacement = $explicit;
$replacement['billing']['nif'] = 'B12345674';
$replacement['uc004_context']['billing_document_source'] = 'OPERATOR_DECLARED';
$denied('new ES document requires installed canonical guard',
    static fn() => Recipient::assertConfirmed($replacement), 409);
$missingType = $replacement;
unset($missingType['billing']['id_type'], $missingType['uc004_context']['billing_id_type_source']);
$denied('even implicit ES/NIF document replacement remains blocked',
    static fn() => Recipient::assertConfirmed($missingType), 409);
$badOrigin = $replacement;
$badOrigin['uc004_context']['billing_document_source'] = 'LEGACY';
$denied('forged document source rejected before fallback',
    static fn() => Recipient::assertConfirmed($badOrigin), 422);
$badOrigin['uc004_context']['billing_document_source'] = null;
$denied('null document provenance rejected',
    static fn() => Recipient::assertConfirmed($badOrigin), 422);
$noSource = $explicit;
unset($noSource['uc004_context']['billing_country_source']);
$denied('missing confirmed fiscal country source denied',
    static fn() => Recipient::assertConfirmed($noSource), 422);
$wrongTypeSource = $explicit;
unset($wrongTypeSource['uc004_context']['billing_id_type_source']);
$denied('unconfirmed document type denied',
    static fn() => Recipient::assertConfirmed($wrongTypeSource), 422);
$foreign = $explicit;
$foreign['billing']['country'] = 'FR';
$denied('foreign postal country without canonical guard denied',
    static fn() => Recipient::assertConfirmed($foreign), 409);
$other = $explicit;
$other['billing']['id_type'] = '03';
$other['billing']['id_country'] = 'DE';
$other['uc004_context']['billing_id_country_source'] = 'OPERATOR_DECLARED';
$denied('IDOtro without canonical guard denied',
    static fn() => Recipient::assertConfirmed($other), 409);
$otherNoCountrySource = $other;
unset($otherNoCountrySource['uc004_context']['billing_id_country_source']);
$denied('other document country must have provenance',
    static fn() => Recipient::assertConfirmed($otherNoCountrySource), 422);

$normal = Recipient::normalize(['billing_country' => 'es',
    'billing_id_type' => 'nif', 'billing_document' => 'B12345674']);
$pass('explicit NIF preserved during normalisation',
    $normal['billing_document'] === 'B12345674' && $normal['billing_id_type'] === 'NIF');
$foreignNorm = Recipient::normalize(['billing_country' => 'fr',
    'billing_id_type' => '03', 'billing_id_country' => 'de',
    'billing_document' => 'pA-1234/7']);
$pass('foreign document case and issuer country preserved',
    $foreignNorm['billing_document'] === 'pA-1234/7'
    && $foreignNorm['billing_id_country'] === 'DE');
foreach ([null, '', "\u{00A0}", "\u{200B}", "a\u{202E}b", "\xFF",
    '<ID>', str_repeat('x', 21)] as $i => $invalid) {
    $denied('invalid document denied in parser '.$i,
        static fn() => Recipient::normalize(['billing_country'=>'FR',
            'billing_id_type'=>'03', 'billing_id_country'=>'DE',
            'billing_document'=>$invalid]), 422);
}
$denied('NIF cannot accept passport syntax', static fn() =>
    Recipient::normalize(['billing_country'=>'ES', 'billing_id_type'=>'NIF',
        'billing_document'=>'pA-1234/7']), 422);
$denied('type 07 not implicitly activated', static fn() =>
    Recipient::normalize(['billing_country'=>'FR', 'billing_id_type'=>'07',
        'billing_document'=>'pA-1234/7']), 422);

// Even the historical ES/NIF compatibility fallback must enforce the AEAT
// nine-character structural requirement before an invoice can be issued.
foreach ([
    'too short' => 'ABC',
    'too long' => 'B123456789',
    'punctuation' => 'B12-345678',
    'zero-width spoof' => "B12\u{200B}45678",
    'non-string' => ['B12345678'],
] as $label => $value) {
    $invalidLegacy = $base;
    $invalidLegacy['billing']['nif'] = $value;
    $denied('legacy ES NIF invalid shape: ' . $label,
        static fn() => Recipient::assertConfirmed($invalidLegacy), 422);
}
echo "UC087 recipient fallback: {$passed} PASS, 0 FAIL\n";
if ($passed !== 28) exit(1);
