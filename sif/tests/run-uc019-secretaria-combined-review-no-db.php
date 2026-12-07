<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocSecretaryDenialOffer;

final class Uc019CombinedReviewPdo extends PDO
{
    public array $operation;
    public array $participant = ['PARTY_KEY' => 'student:101', 'PARTY_ROLE' => 'PARTICIPANT', 'NIF_CIF' => 'TEST-ID'];
    public array $source = ['ID' => 101, 'IDPAG' => 201, 'CURS' => 'EX', 'DNI' => 'TEST-ID'];
    public bool $financialEffect = false;
    public array $validations;
    public array $queries = [];
    public function __construct()
    {
        $this->validations = [['UUID_VALIDATION' => 'REVIEW', 'SUBJECT_PARTY_KEY' => 'student:101',
            'STATUS' => 'VALIDATED', 'RULE_VERSION' => 'v1', 'RULE_SNAPSHOT_JSON' => json_encode([
                'origin_program' => 'EX', 'secretary_manual_review_required' => true, 'promotion_eligible' => false])]];
        $this->operation = [
            'UUID_OPERATION' => 'NOVICE-FIXTURE', 'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '101',
            'PRODUCT_TYPE' => 'CURS', 'PRODUCT_CODE' => 'EX', 'OPERATION_TYPE' => 'VALIDATION',
            'CLASSIFICATION' => 'NON_BILLABLE', 'IDEMPOTENCY_KEY' => 'NOVICE|REVIEW|INSCRIPCIO:101',
            'STATUS' => 'REVIEW_COMPLETED', 'UUID_INTENT' => null, 'UUID_PAYMENT' => null, 'UUID_FACTURA' => null,
            'PRICE_SNAPSHOT_JSON' => json_encode([
                'schema' => 'UC111_NONPROMOTIONAL_REVIEW_V1', 'idpag' => 201, 'enrollment_id' => 101,
                'course_code' => 'EX', 'promotion_eligible' => false, 'payment_enabled' => false,
                'fiscal_authorized' => false,
            ]),
        ];
    }
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT ')) throw new RuntimeException('Unexpected side effect');
        $this->queries[] = $query;
        $rows = match (true) {
            str_contains($query, 'FROM discount_validation') => $this->validations,
            str_contains($query, 'FROM commercial_operation_party') => [$this->participant],
            str_contains($query, 'FROM commercial_operation') => [$this->operation],
            str_contains($query, 'FROM inscripcions') => [$this->source],
            str_contains($query, 'FROM redsys_payment_intent') => $this->financialEffect ? [['UUID_INTENT' => 'EXISTING']] : [],
            str_contains($query, 'FROM usoc_financing_case'), str_contains($query, 'FROM factura_linia') => [],
            default => throw new RuntimeException('Unexpected query'),
        };
        return new Uc019CombinedReviewStatement($rows);
    }
}
final class Uc019CombinedReviewStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function errorCode(): ?string { return '00000'; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return $this->rows[0] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}

$pass = 0;
$assert = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$pass;
};
$guard = new UsocSecretaryDenialOffer();
$db = new Uc019CombinedReviewPdo();
$guard->assertNoSifEffects($db, 101, 201, $db);
$assert(true, 'nonfinancial completed novice review can coexist with USOC validation');
$assert(count($db->queries) === 7, 'only source/effect/participant/validation SELECT checks');
foreach (['intent','payment','invoice','wrong participant','payer role','wrong IDPAG','wrong enrollment','unknown purpose','billable','prior financial effect','missing review','wrong review party'] as $case) {
    $db = new Uc019CombinedReviewPdo();
    if ($case === 'intent') $db->operation['UUID_INTENT'] = 'EXISTING';
    if ($case === 'payment') $db->operation['UUID_PAYMENT'] = 'EXISTING';
    if ($case === 'invoice') $db->operation['UUID_FACTURA'] = 'EXISTING';
    if ($case === 'wrong participant') $db->participant['NIF_CIF'] = 'OTHER-ID';
    if ($case === 'payer role') $db->participant['PARTY_ROLE'] = 'PAYER';
    if ($case === 'wrong IDPAG') $db->source['IDPAG'] = 999;
    if ($case === 'wrong enrollment') $db->operation['SOURCE_ID'] = '999';
    if ($case === 'unknown purpose') $db->operation['IDEMPOTENCY_KEY'] = 'CUSTOM|101';
    if ($case === 'billable') $db->operation['CLASSIFICATION'] = 'BILLABLE';
    if ($case === 'prior financial effect') $db->financialEffect = true;
    if ($case === 'missing review') $db->validations = [];
    if ($case === 'wrong review party') $db->validations[0]['SUBJECT_PARTY_KEY'] = 'student:999';
    try { $guard->assertNoSifEffects($db, 101, 201, $db); throw new RuntimeException('FAIL accepted ' . $case); }
    catch (SifException $error) { $assert($error->getCode() === 409, $case . ' requires reconciliation'); }
}
echo "UC019 coexistence with a verified novice review: {$pass} PASS / 0 FAIL (SELECT-only fixtures)\n";

