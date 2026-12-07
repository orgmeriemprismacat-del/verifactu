<?php

require_once __DIR__.'/../app/Uc108Validation.php';

$tests = [
	['NIF vàlid', Uc108Validation::validarNifNie('12345678Z') === true],
	['NIF amb separadors', Uc108Validation::validarNifNie('12.345.678-Z') === true],
	['NIF lletra incorrecta', Uc108Validation::validarNifNie('12345678A') === false],
	['NIE X vàlid', Uc108Validation::validarNifNie('X1234567L') === true],
	['NIE Y vàlid', Uc108Validation::validarNifNie('Y1234567X') === true],
	['NIE Z vàlid', Uc108Validation::validarNifNie('Z1234567R') === true],
	['Document incomplet', Uc108Validation::validarNifNie('1234') === false],
	['Email TLD llarg', Uc108Validation::validarEmail('persona@example.education') === true],
	['Email invàlid', Uc108Validation::validarEmail('persona@@example.com') === false],
	['Normalització NIF/NIE', Uc108Validation::normalitzarNifNie(' x-1234567-l ') === 'X1234567L'],
];

$valid = [
	'nom' => 'Ada', 'cog' => 'Lovelace', 'dni' => '12345678Z',
	'email' => 'ada@example.org', 'email_conf' => 'ADA@example.org',
	'poblacio' => 'Barcelona', 'conegut' => 'Web',
	'tipus_doc' => 'NIF/NIE', 'url' => '/inscripcions/tastets/mostra',
];
$invalidEmail = $valid; $invalidEmail['email'] = 'bad@@example.org';
$mismatch = $valid; $mismatch['email_conf'] = 'altra@example.org';
$invalidDoc = $valid; $invalidDoc['dni'] = '12345678A';
$passport = $valid; $passport['tipus_doc'] = 'Altres'; $passport['dni'] = 'ABC123';
$shortPassport = $passport; $shortPassport['dni'] = 'AB';
$invalidType = $valid; $invalidType['tipus_doc'] = 'Unknown';
$missing = $valid; unset($missing['email_conf'], $missing['tipus_doc']);
$nonString = $valid; $nonString['nom'] = ['bad'];

$tests = array_merge($tests, [
	['POST valid', Uc108Validation::validarContractePost($valid) === []],
	['Confirmació email requerida', in_array('MISSING_EMAIL_CONF', Uc108Validation::validarContractePost($missing), true)],
	['Tipus document requerit', in_array('MISSING_TIPUS_DOC', Uc108Validation::validarContractePost($missing), true)],
	['Email invàlid rebutjat', in_array('INVALID_EMAIL', Uc108Validation::validarContractePost($invalidEmail), true)],
	['Emails diferents rebutjats', in_array('EMAIL_MISMATCH', Uc108Validation::validarContractePost($mismatch), true)],
	['NIF incorrecte rebutjat', in_array('INVALID_NIF_NIE', Uc108Validation::validarContractePost($invalidDoc), true)],
	['Document alternatiu acceptat', Uc108Validation::validarContractePost($passport) === []],
	['Document alternatiu curt rebutjat', in_array('INVALID_OTHER_DOCUMENT', Uc108Validation::validarContractePost($shortPassport), true)],
	['Tipus desconegut rebutjat', in_array('INVALID_DOCUMENT_TYPE', Uc108Validation::validarContractePost($invalidType), true)],
	['Camp no escalar rebutjat', in_array('MISSING_NOM', Uc108Validation::validarContractePost($nonString), true)],
]);

$errors = [];
foreach ($tests as $test) {
	if (!$test[1])
		$errors[] = $test[0];
}

if (count($errors) > 0) {
	fwrite(STDERR, "UC-108 validation tests FAILED:\n- ".implode("\n- ", $errors)."\n");
	exit(1);
}

echo "UC-108 validation tests OK (".count($tests)." assertions)\n";
exit(0);

?>
