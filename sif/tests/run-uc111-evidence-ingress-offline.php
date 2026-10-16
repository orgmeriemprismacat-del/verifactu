<?php

declare(strict_types=1);

/**
 * Pure, offline UC-111 A111-02 intake boundary assertions.
 * No real MySQL, uploads, SMTP, filesystem writes, network or migrations.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NovicePromotionEvidenceIngress;

final class Uc111EvidenceStatement extends PDOStatement
{
    public function __construct(private array $rows)
    {
    }
    public function execute(?array $params = null): bool
    {
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}
final class Uc111EvidenceDb extends PDO
{
    public function __construct(private array $rows)
    {
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc111EvidenceStatement($this->rows);
    }
}

$success = 0;
$assert = static function (bool $ok) use (&$success): void {
    if (!$ok) throw new RuntimeException('UC111 evidence offline assertion failed: #' . ($success + 1));
    $success++;
};
$refuse = static function (callable $fn) use ($assert): void {
    try {
        $fn();
    } catch (SifException $e) {
        $assert($e->getCode() === 409 || $e->getCode() === 422);
        return;
    }
    throw new RuntimeException('UC111 evidence invalid data accepted');
};
$payload = [
    'action' => 'submit_novice_qualification',
    'source' => 'WEB_AUTHORIZED_UPLOAD',
    'id_insc' => 10,
    'canonical_party_key' => 'student:stable:10',
    'mime_type' => 'application/pdf',
    'evidence_base64' => base64_encode('%PDF-1.7 fixture'),
];
$envelope = NovicePromotionEvidenceIngress::decodeEnvelope($payload, 1024);
$assert($envelope['bytes'] === '%PDF-1.7 fixture');
$assert($envelope['id_insc'] === 10);
$assert($envelope['canonical_party_key'] === 'student:stable:10');
foreach ([
    ['id_insc' => 10.5], ['id_insc' => '10'], ['id_insc' => 0],
    ['canonical_party_key' => ''], ['canonical_party_key' => 'student / 10'],
    ['mime_type' => 'text/html'], ['evidence_base64' => ''],
    ['evidence_base64' => 'Z g=='], ['evidence_base64' => 'YWJj='],
    ['evidence_base64' => base64_encode(str_repeat('a', 1025))],
    ['source' => 'BROWSER'], ['action' => 'other'],
] as $change) {
    $refuse(static fn (): array => NovicePromotionEvidenceIngress::decodeEnvelope(array_replace($payload, $change), 1024));
}
$refuse(static fn (): array => NovicePromotionEvidenceIngress::decodeEnvelope($payload, 0));
$refuse(static fn (): array => NovicePromotionEvidenceIngress::decodeEnvelope($payload, NovicePromotionEvidenceIngress::HARD_MAX_BYTES + 1));
$operation = [
    'UUID_OPERATION' => 'op-v4',
    'OP_STATUS' => 'PENDING_VALIDATION',
    'SOURCE_ID' => '10',
    'UUID_VALIDATION' => 'validation-v4',
    'VALIDATION_STATUS' => 'PENDING',
    'SUBJECT_PARTY_KEY' => 'student:stable:10',
    'PARTY_KEY' => 'student:stable:10',
    'NIF_CIF' => '12345678Z',
];
$web = ['CURS' => 'JASOM', 'DNI' => '12345678Z', 'VALIDAT' => '0'];
$assert(NovicePromotionEvidenceIngress::requirePendingAssociation(
    new Uc111EvidenceDb([$operation]), new Uc111EvidenceDb([$web]), 10, 'student:stable:10'
) === 'validation-v4');
foreach ([
    [['OP_STATUS' => 'READY_FOR_PAYMENT'], []],
    [['VALIDATION_STATUS' => 'VALIDATED'], []],
    [['PARTY_KEY' => 'another'], []],
    [['SUBJECT_PARTY_KEY' => 'another'], []],
    [['SOURCE_ID' => '11'], []],
    [[], ['VALIDAT' => 1]],
    [[], ['VALIDAT' => null]],
    [[], ['VALIDAT' => '00']],
    [[], ['VALIDAT' => '0e0']],
    [[], ['DNI' => 'different']],
] as [$opChange, $webChange]) {
    $refuse(static fn (): string => NovicePromotionEvidenceIngress::requirePendingAssociation(
        new Uc111EvidenceDb([array_replace($operation, $opChange)]),
        new Uc111EvidenceDb([array_replace($web, $webChange)]),
        10, 'student:stable:10'
    ));
}
$refuse(static fn (): string => NovicePromotionEvidenceIngress::requirePendingAssociation(
    new Uc111EvidenceDb([]), new Uc111EvidenceDb([$web]), 10, 'student:stable:10'
));
$refuse(static fn (): string => NovicePromotionEvidenceIngress::requirePendingAssociation(
    new Uc111EvidenceDb([$operation, $operation]), new Uc111EvidenceDb([$web]), 10, 'student:stable:10'
));
$refuse(static fn (): string => NovicePromotionEvidenceIngress::requirePendingAssociation(
    new Uc111EvidenceDb([$operation]), new Uc111EvidenceDb([$web, $web]), 10, 'student:stable:10'
));

// Endpoint must refuse POST before config/secrets/DB when OFF.
$_SERVER['REQUEST_METHOD'] = 'POST';
putenv('SIF_NOVICE_EVIDENCE_INGRESS_ENABLED=0');
http_response_code(200);
ob_start();
include dirname(__DIR__) . '/public/api/novice-promotion/evidence.php';
$answer = json_decode((string) ob_get_clean(), true);
$assert(http_response_code() === 503);
$assert(($answer['error'] ?? '') === 'UC111_EVIDENCE_DISABLED');
$assert(($answer['ok'] ?? true) === false);

echo "UC111 private evidence ingress offline: {$success} PASS / 0 FAIL; no DB, SMTP, PHP upload or network\n";
