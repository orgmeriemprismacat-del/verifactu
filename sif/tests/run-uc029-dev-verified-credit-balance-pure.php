<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc029DevVerifiedCreditBalanceReader as Reader;
use Prisma\Sif\Exception\SifException;

$pepper = str_repeat('p', 48);
$origin = 'https://campus-dev.example.test';
$claim = [
    'environment' => 'development',
    'campus_origin' => $origin,
    'moodle_user_id' => '42',
    'moodle_username' => 'alumne.prova',
    'course_code' => 'IA_DEV',
];
$binding = [
    'STATE' => 'VERIFIED',
    'HOLDER_NIF_CIF' => '00000000T',
    'VERIFICATION_REF' => 'evidence:uc029-fixture',
    'VERIFIED_AT' => '2026-11-12 11:00:00',
    'REVOKED_AT' => null,
];
$credit = [
    'HOLDER_NIF_CIF' => '00000000T',
    'IMPORT_ORIGINAL' => '35.00',
    'IMPORT_DISPONIBLE' => '35.00',
    'SOURCE_TYPE' => 'DEV_FIXTURE',
    'SOURCE_ID' => 20261112,
    'REVIEW_AFTER' => '2027-12-31',
    'ESTAT' => 'ACTIVE',
];

$ok = 0;
$assert = static function (bool $condition, string $label) use (&$ok): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$ok;
};
$read = static function (
    array $statement,
    array $bindings,
    array $credits,
    string $env = 'development',
    string $schema = 'sif_dev'
) use ($origin, $pepper): array {
    return Reader::read(
        $statement,
        $env,
        $origin,
        $pepper,
        $schema,
        'IA_DEV',
        static function (string $e, string $o, string $uid, string $mac) use ($bindings, $statement, $origin, $pepper): array {
            if ($e !== 'development' || $o !== $origin || $uid !== $statement['moodle_user_id']
                || !hash_equals($mac, hash_hmac('sha256', $statement['moodle_username'], $pepper))) {
                throw new RuntimeException('Unexpected identity scope');
            }
            return $bindings;
        },
        static function (string $holderNif) use ($credits): array {
            if ($holderNif !== '00000000T') throw new RuntimeException('Cross-holder query');
            return $credits;
        },
        '2026-11-12'
    );
};
$denied = static function (callable $call, string $label) use ($assert): void {
    try {
        $call();
    } catch (SifException) {
        $assert(true, $label);
        return;
    }
    throw new RuntimeException('FAIL expected rejection ' . $label);
};

$r = $read($claim, [$binding], [$credit]);
$assert($r['monetary_available_cents'] === 3500, 'SIF fixture amount in exact cents');
$assert($r['promotional_available_cents'] === 0, 'no promotional amount mixed');
$assert($r['eligible_credit_count'] === 1, 'one eligible source');
$assert(!array_key_exists('holder_nif_cif', $r)
    && !array_key_exists('uuid_credit', $r), 'minimal output');

$r = $read($claim, [$binding], [array_replace($credit, ['IMPORT_DISPONIBLE'=>'15.00'])]);
$assert($r['monetary_available_cents'] === 1500, 'partial credit spend observable');
$r = $read($claim, [$binding], [array_replace($credit, ['IMPORT_DISPONIBLE'=>'0.00','ESTAT'=>'USED'])]);
$assert($r['monetary_available_cents'] === 0, 'fully consumed credit hidden');
$r = $read($claim, [$binding], [array_replace($credit, ['REVIEW_AFTER'=>'2026-11-12'])]);
$assert($r['monetary_available_cents'] === 0, 'review due excludes credit');
$r = $read($claim, [$binding], [array_replace($credit, ['SOURCE_TYPE'=>'UNKNOWN'])]);
$assert($r['monetary_available_cents'] === 0, 'unknown provenance excluded');
$r = $read($claim, [$binding], [array_replace($credit, ['SOURCE_ID'=>999])]);
$assert($r['monetary_available_cents'] === 0, 'other fixture excluded');
$r = $read($claim, [$binding], [array_replace($credit, ['ESTAT'=>'REVIEW'])]);
$assert($r['monetary_available_cents'] === 0, 'inactive excluded');
$denied(static fn () => $read($claim, [], [$credit]), 'unbound user rejected');
$denied(static fn () => $read($claim, [array_replace($binding,['STATE'=>'REVOKED'])], [$credit]), 'revoked binding rejected');
$denied(static fn () => $read($claim, [$binding,$binding], [$credit]), 'ambiguous binding rejected');
$denied(static fn () => $read($claim, [array_replace($binding,['HOLDER_NIF_CIF'=>'11111111H'])], [$credit]), 'another owner rejected');
$denied(static fn () => $read($claim, [$binding], [$credit], 'preproduction'), 'PRE rejected');
$denied(static fn () => $read($claim, [$binding], [$credit], 'development','factures'), 'PROD DB rejected');
$denied(static fn () => $read($claim, [$binding], [array_replace($credit,['HOLDER_NIF_CIF'=>'99999999R'])]), 'query leakage rejected');
$denied(static fn () => $read($claim, [$binding], [array_replace($credit,['IMPORT_DISPONIBLE'=>'36.00'])]), 'overavailable rejected');
$denied(static fn () => $read($claim, [$binding], [array_replace($credit,['IMPORT_DISPONIBLE'=>'-0.01'])]), 'negative rejected');
$denied(static fn () => $read($claim, [$binding], [$credit,$credit]), 'duplicate fixture rejected');
$denied(static fn () => $read(array_replace($claim,['environment'=>'production']), [$binding], [$credit]), 'wrong assertion environment rejected');
$denied(static fn () => $read(array_replace($claim,['course_code'=>'OTHER']), [$binding], [$credit]), 'wrong course rejected');

echo "UC029 DEV verified SIF balance: {$ok}/{$ok} PASS\n";
