<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ExternalDocumentGrantPolicy;

$policy = new ExternalDocumentGrantPolicy();
$now = new DateTimeImmutable('2026-10-27 09:00:00', new DateTimeZone('UTC'));
$principal = [
    'identity_source' => 'UC102_VERIFIED',
    'identity_verified' => true,
    'identity_binding_current' => true,
    'subject_type' => 'PERSON',
    'subject_id' => 'person-7',
    'identity_binding_id' => 'identity-7-v2',
    'verified_recipient_nif' => '12345678Z',
];
$grant = [
    'STATUS' => 'ACTIVE',
    'REVOKED_AT' => null,
    'SUBJECT_TYPE' => 'PERSON',
    'SUBJECT_ID' => 'person-7',
    'IDENTITY_BINDING_ID' => 'identity-7-v2',
    'FACTURA_DOCUMENT_ID' => 7,
    'UUID_FACTURA' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'RECIPIENT_NIF_HASH' => hash('sha256', '12345678Z'),
    'TOKEN_HASH' => hash('sha256', str_repeat('a', 64)),
    'REPRESENTED_ENTITY_ID' => null,
    'EXPIRES_AT' => '2026-10-27 10:00:00',
];
$pass = 0;
$check = static function (bool $v, string $msg) use (&$pass): void {
    if (!$v) throw new RuntimeException('FAIL: ' . $msg);
    ++$pass;
    echo '[PASS] ' . $msg . PHP_EOL;
};
$allowed = static function (array $p, array $g, int $id = 7, ?string $uuid = null)
    use ($policy, $now): array {
    return $policy->authorize($p, $g, $id, $uuid ?? $g['UUID_FACTURA'], $now);
};
$deny = static function (array $p, array $g, string $name, int $id = 7, ?string $uuid = null)
    use ($allowed, $check): void {
    try {
        $allowed($p, $g, $id, $uuid);
    } catch (SifException $e) {
        $check($e->getCode() === 403, $name);
        return;
    }
    throw new RuntimeException('Unexpected permission: ' . $name);
};
$withMicros = array_replace($grant, ['EXPIRES_AT' => '2026-10-27 10:00:00.000000']);
$check(($allowed($principal, $withMicros)['invoice_scope']['invoices'][$grant['UUID_FACTURA']] ?? null) === 'FULL',
    'MySQL DATETIME(6) expiry ending in zero microseconds accepted');
$withFraction = array_replace($grant, ['EXPIRES_AT' => '2026-10-27 10:00:00.120000']);
$check(($allowed($principal, $withFraction)['invoice_scope']['invoices'][$grant['UUID_FACTURA']] ?? null) === 'FULL',
    'MySQL DATETIME(6) expiry with trailing fractional zeros accepted');
$scope = $allowed($principal, $grant);
$check(($scope['invoice_scope']['invoices'][$grant['UUID_FACTURA']] ?? null) === 'FULL',
    'recipient gets only one exact FULL invoice scope');
$check(!array_key_exists('all', $scope['invoice_scope']),
    'external recipient cannot receive global FULL scope');
$check(($scope['source_channel'] ?? null) === 'EXTERNAL_PORTAL',
    'origin is external, not trusted backoffice');

foreach ([
    ['identity source unknown', ['identity_source' => 'MOODLE_USERNAME'], []],
    ['verification missing', ['identity_verified' => false], []],
    ['identity binding stale', ['identity_binding_current' => false], []],
    ['different person', ['subject_id' => 'other-person'], []],
    ['different verification binding', ['identity_binding_id' => 'old-binding'], []],
    ['participant not invoice recipient', ['subject_id' => 'course-participant'], []],
    ['actor spoofed array', ['subject_id' => ['person-7']], []],
    ['actor email instead canonical ID', ['subject_id' => 'someone@example.org'], []],
    ['expired grant', [], ['EXPIRES_AT' => '2026-10-27 09:00:00']],
    ['revoked grant', [], ['REVOKED_AT' => '2026-10-27 08:00:00']],
    ['revoked state without timestamp', [], ['STATUS' => 'REVOKED']],
    ['missing grant status', [], ['STATUS' => null]],
    ['mismatched subject', [], ['SUBJECT_ID' => 'other-person']],
    ['mismatched immutable identity', [], ['IDENTITY_BINDING_ID' => 'identity-old']],
    ['foreign invoice', [], ['UUID_FACTURA' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb']],
    ['foreign document', [], ['FACTURA_DOCUMENT_ID' => 8]],
    ['person with company binding', [], ['REPRESENTED_ENTITY_ID' => 'company-3']],
    ['invalid expiration', [], ['EXPIRES_AT' => '2026-02-30 00:00:00']],
    ['malformed expiration', [], ['EXPIRES_AT' => 'yesterday']],
] as [$name, $deltaPrincipal, $deltaGrant]) {
    $deny(array_replace($principal, $deltaPrincipal), array_replace($grant, $deltaGrant), $name);
}
$deny($principal, $grant, 'missing document identity', 0);
$deny($principal, $grant, 'empty invoice identity', 7, '');
$companyPrincipal = array_replace($principal, [
    'subject_type' => 'ENTITY_REPRESENTATIVE',
    'subject_id' => 'representative-5',
    'identity_binding_id' => 'binding-5',
    'verified_represented_entity_nif' => '12345678Z',
    'represented_entity_id' => 'entity-8',
    'representation_verified' => true,
    'representation_current' => true,
]);
$companyGrant = array_replace($grant, [
    'SUBJECT_TYPE' => 'ENTITY_REPRESENTATIVE',
    'SUBJECT_ID' => 'representative-5',
    'IDENTITY_BINDING_ID' => 'binding-5',
    'REPRESENTED_ENTITY_ID' => 'entity-8',
]);
$check(($allowed($companyPrincipal, $companyGrant)['invoice_scope']['invoices'][$grant['UUID_FACTURA']] ?? null) === 'FULL',
    'verified current company representative gets exact scoped invoice');
$deny(array_replace($companyPrincipal, ['representation_current' => false]), $companyGrant,
    'representation revoked even when grant active');
$deny(array_replace($companyPrincipal, ['representation_verified' => false]), $companyGrant,
    'representation unverified');
$deny(array_replace($companyPrincipal, ['represented_entity_id' => 'entity-other']), $companyGrant,
    'representative of a different company');
$deny($principal, $companyGrant, 'individual cannot use company grant');
echo "UC-080 external grant policy: {$pass} PASS / 0 FAIL (no DB/network)\n";
