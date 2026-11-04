<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/PackEnrollmentRequestFingerprint.php';

$passes = 0;
$check = static function (bool $ok, string $what) use (&$passes): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $what);
    ++$passes;
};
$deny = static function (callable $action, string $type) use ($check): void {
    try { $action(); }
    catch (InvalidArgumentException $e) {
        $check($e->getCode() === 422 && $e->getMessage() === $type, $type);
        return;
    }
    $check(false, 'Expected denial ' . $type);
};

// Independent transcription of the old production fingerprint; used for
// scalar golden parity, never for nested arrays that generated "Array" warnings.
$legacyHash = static function (array $request): string {
    $fields = [
        'nom', 'cog', 'dni', 'telf', 'email', 'adreca', 'codiPostal', 'poblacio',
        'perfil', 'perfilAltres', 'titulacio', 'titulacioAltres', 'titulacioSecundaria',
        'titulacioEstudiant', 'tbTitulacio', 'conegut', 'comentaris', 'mailing', 'idPack',
    ];
    $payload = [];
    foreach ($fields as $field) {
        $value = trim((string) ($request[$field] ?? ''));
        $payload[$field] = str_replace(["\r\n", "\r"], "\n", $value);
    }
    ksort($payload);
    return hash('sha256', (string) json_encode(
        $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
    ));
};

$fixtures = [
    [],
    ['nom' => 'Júlia', 'cog' => 'Pérez', 'dni' => '00123456A', 'idPack' => '0042'],
    ['nom' => "  Primer\r\n Segon  ", 'comentaris' => "Línia1\r\nLínia2\rTercera"],
    ['email' => 'a/b@example.test', 'mailing' => 'Yes', 'idPack' => 142],
    ['nom' => true, 'cog' => false, 'idPack' => 33.50],
    ['perfilAltres' => null, 'titulacioAltres' => '', 'mailing' => 'No'],
];
foreach ($fixtures as $i => $fixture) {
    $check(PackEnrollmentRequestFingerprint::hash($fixture) === $legacyHash($fixture),
        'valid scalar fingerprint parity fixture ' . $i);
}
$normalized = PackEnrollmentRequestFingerprint::canonicalPayload($fixtures[1]);
$check(count($normalized) === 19, 'all 19 legacy fields always present');
$check(PackEnrollmentRequestFingerprint::canonicalPayload($fixtures[1]) === $normalized, 'canonicalization is deterministic');
$sortedKeys = array_keys($normalized); sort($sortedKeys);
$check(array_keys($normalized) === $sortedKeys, 'canonical key order');
$check($normalized['nom'] === 'Júlia', 'UTF-8 preserved');
$check($normalized['idPack'] === '0042', 'leading zeros preserved in POST');
$check(PackEnrollmentRequestFingerprint::hash(['nom'=>' A ']) === PackEnrollmentRequestFingerprint::hash(['nom'=>'A']), 'outer spaces ignored');
$check(PackEnrollmentRequestFingerprint::hash(['comentaris'=>"A\r\nB"]) === PackEnrollmentRequestFingerprint::hash(['comentaris'=>"A\nB"]), 'CRLF normalization');
$check(PackEnrollmentRequestFingerprint::hash(['nom'=>'A','idPack'=>'1']) === PackEnrollmentRequestFingerprint::hash(['idPack'=>'1','nom'=>'A']), 'POST field ordering irrelevant');
$check(PackEnrollmentRequestFingerprint::hash(['nom'=>'A','requestId'=>'000']) === PackEnrollmentRequestFingerprint::hash(['nom'=>'A','requestId'=>'111']), 'requestId not part of payload');
$check(PackEnrollmentRequestFingerprint::hash(['nom'=>'A']) !== PackEnrollmentRequestFingerprint::hash(['nom'=>'B']), 'material name difference preserved');
$check(PackEnrollmentRequestFingerprint::hash(['idPack'=>'01']) !== PackEnrollmentRequestFingerprint::hash(['idPack'=>'1']), 'pack identity string remains literal');
$check(PackEnrollmentRequestFingerprint::hash(['nom'=>null]) === PackEnrollmentRequestFingerprint::hash([]), 'null remains absent');

// Deterministic 2,000-case scalar differential test against the exact
// previous production canonicalization. No random seed, DB or network needed.
$seed = 20261018;
$next = static function(int $max) use (&$seed): int {
    $seed = ($seed * 48271) % 2147483647;
    return $seed % ($max + 1);
};
$keys = ['nom','cog','dni','idPack','telf','email','comentaris','perfilAltres','mailing'];
$values = ['', 'A', '  Àngel  ', "B\r\nC", "D\rE", '000001', '100.00', 'Yes', 'a/b@example.test', 123, false, true, null];
for ($case = 0; $case < 2000; ++$case) {
    $request = [];
    for ($j = 0, $n = $next(10); $j < $n; ++$j) {
        $request[$keys[$next(count($keys) - 1)]] = $values[$next(count($values) - 1)];
    }
    $check(PackEnrollmentRequestFingerprint::hash($request) === $legacyHash($request),
        'differential scalar fixture ' . $case);
}

foreach ([
    ['nom' => ['A']], ['nom' => ['B']], ['idPack' => ['42']],
    ['email' => ['a@example.test']], ['perfil' => new stdClass()],
] as $bad) {
    $deny(static fn () => PackEnrollmentRequestFingerprint::hash($bad), 'PACK_REQUEST_FIELD_INVALID');
}
$deny(static fn () => PackEnrollmentRequestFingerprint::hash(['nom' => "\xC3\x28"]),
    'PACK_REQUEST_ENCODING_INVALID');

echo "UC015 PACK request fingerprint: {$passes} PASS / 0 FAIL (no DB)\n";
