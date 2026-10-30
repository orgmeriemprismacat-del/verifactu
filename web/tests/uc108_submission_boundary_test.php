<?php
require_once __DIR__ . '/../app/Uc108Validation.php';
require_once __DIR__ . '/../app/Uc108SubmissionBoundary.php';

$base = [
    'nom' => '  Ada  ', 'cog' => 'Lovelace',
    'dni' => '12.345.678-Z', 'tipus_doc' => 'NIF/NIE',
    'email' => 'ada@example.org', 'email_conf' => 'ADA@example.org',
    'poblacio' => 'Barcelona', 'conegut' => 'Web',
    'url' => '/tastets/tastet-neuro',
    'codiCurs' => 'TN1', 'comentaris' => ' Prova ', 'mailing' => '0',
];
$parse = fn(array $p, string $method = 'POST') => Uc108SubmissionBoundary::parse($method, $p);
$has = fn(array $r, string $code) => in_array($code, $r['errors'], true);
$ok = $parse($base);
$tests = [
    ['accepta POST complet', $ok['valid'] === true],
    ['retorna ruta de tastet', $ok['command']['tastetRoute'] === '/tastets/tastet-neuro'],
    ['conserva codi només com a declaració', $ok['command']['claimedCourseCode'] === 'TN1'],
    ['normalitza NIF sense tocar origen', $ok['command']['document'] === '12345678Z' && $base['dni'] === '12.345.678-Z'],
    ['retalla nom i comentaris', $ok['command']['nom'] === 'Ada' && $ok['command']['comentaris'] === 'Prova'],
    ['ignora selector mailing del client', !array_key_exists('mailing', $ok['command'])],
    ['rebutja GET', $has($parse($base, 'GET'), 'METHOD_NOT_ALLOWED')],
    ['rebutja PUT', $has($parse($base, 'PUT'), 'METHOD_NOT_ALLOWED')],
    ['rebutja URL absoluta', $has($parse(array_replace($base, ['url' => 'https://example.org/tastets/a'])), 'INVALID_ROUTE')],
    ['rebutja path traversal', $has($parse(array_replace($base, ['url' => '/tastets/../admin'])), 'INVALID_ROUTE')],
    ['rebutja query string', $has($parse(array_replace($base, ['url' => '/tastets/a?x=1'])), 'INVALID_ROUTE')],
    ['rebutja ruta d’altre cas', $has($parse(array_replace($base, ['url' => '/inscripcions/cursos/a'])), 'INVALID_ROUTE')],
    ['rebutja la ruta de pàgina completa no enviada pel JS', $has($parse(array_replace($base, ['url' => '/inscripcions/tastets/tastet-neuro'])), 'INVALID_ROUTE')],
    ['rebutja slug amb separador codificat', $has($parse(array_replace($base, ['url' => '/tastets/a%2Fadmin'])), 'INVALID_ROUTE')],
    ['rebutja slug de longitud excessiva', $has($parse(array_replace($base, ['url' => '/tastets/' . str_repeat('a', 101)])), 'INVALID_ROUTE')],
    ['rebutja email sense confirmació', $has($parse(array_diff_key($base, ['email_conf' => true])), 'MISSING_EMAIL_CONF')],
    ['rebutja tipus doc absent', $has($parse(array_diff_key($base, ['tipus_doc' => true])), 'MISSING_TIPUS_DOC')],
    ['rebutja NIF incorrecte', $has($parse(array_replace($base, ['dni' => '12345678A'])), 'INVALID_NIF_NIE')],
    ['rebutja comentaris com array', $has($parse(array_replace($base, ['comentaris' => ['injectat']])), 'INVALID_COMENTARIS')],
    ['rebutja codi curs com array', $has($parse(array_replace($base, ['codiCurs' => ['TN1']])), 'INVALID_CODICURS')],
    ['rebutja document no escalar', $has($parse(array_replace($base, ['dni' => ['x']])), 'MISSING_DNI')],
    ['accepta passaport alternatiu', $parse(array_replace($base, ['tipus_doc' => 'Altres', 'dni' => 'AB123']))['valid'] === true],
    ['accepta codi absent per resolució server-side', $parse(array_diff_key($base, ['codiCurs' => true]))['valid'] === true],
    ['accepta slash final', $parse(array_replace($base, ['url' => '/tastets/tastet-neuro/']))['valid'] === true],
];
$errors = [];
foreach ($tests as [$label, $pass]) { if (!$pass) { $errors[] = $label; } }
if ($errors) { fwrite(STDERR, "FAIL: " . implode(', ', $errors) . "\n"); exit(1); }
echo 'UC-108 submission boundary: ' . count($tests) . '/' . count($tests) . " OK\n";
