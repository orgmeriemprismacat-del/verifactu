<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Aeat\RegistrationSnapshot;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\MultiConceptInvoiceDecisionService as Decision;

final class Uc088GroupingNoPdo extends PDO
{
    public function __construct() {}
    public function beginTransaction(): bool { throw new RuntimeException('UC088 reached transaction before grouping rejection'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { throw new RuntimeException('UC088 reached chain PDO before grouping rejection'); }
}

$checks = 0;
$ok = static function (bool $value, string $label) use (&$checks): void {
    if (!$value) throw new RuntimeException('FAIL UC088 composition: ' . $label);
    ++$checks;
};
$reject = static function (callable $run, string $label) use ($ok): void {
    try { $run(); }
    catch (SifException $error) {
        $ok(in_array($error->getCode(), [409, 422], true), $label);
        return;
    }
    throw new RuntimeException('FAIL UC088 accepted: ' . $label);
};
$environment = [
    'SIF_ENV' => 'TEST', 'SIF_ISSUER_NIF' => 'G00000000',
    'SIF_UC087_IDOTRO_ISSUANCE_ENABLED' => null,
    'SIF_ISSUER_ADDRESS' => 'Synthetic address 1', 'SIF_ISSUER_POSTAL_CODE' => '08001',
    'SIF_ISSUER_CITY' => 'Synthetic city', 'SIF_ISSUER_COUNTRY' => 'ES',
];
$previous = [];
foreach ($environment as $key => $value) {
    $previous[$key] = getenv($key);
    putenv($value === null ? $key : $key . '=' . $value);
}
try {
    $billing = ['name' => 'Synthetic recipient', 'nif' => '12345678Z',
        'address' => 'Synthetic address 2', 'cp' => '08001', 'city' => 'Barcelona',
        'province' => 'Barcelona', 'country' => 'ES'];
    $totals = ['import_base' => '0.03', 'taxable_base' => '0.03', 'iva_regim' => 'EXEMPT',
        'exemption_reason' => 'E1', 'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '0.03'];
    // E1 is qualified fixture data, never inferred by the decision service.
    $invoice = ['idempotency_key' => 'uc088-qualified-component', 'series' => 'A',
        'year' => 2026, 'type' => 'F1', 'source_channel' => 'TEST',
        'billing' => $billing, 'totals' => $totals,
        'lines' => [$totals + ['concept' => 'Synthetic course', 'quantity' => '1',
            'unit_price' => '0.03', 'base' => '0.03', 'source_type' => 'INSCRIPCIO', 'source_id' => 1]]];
    $component = ['component_id' => 'course-1', 'issuer' => ['nif' => 'G00000000'], 'invoice' => $invoice];
    $second = $component;
    $second['component_id'] = 'course-2';
    $second['invoice']['lines'][0]['source_id'] = 2;
    $decision = new Decision();
    $plan = $decision->decide([$component, $second]);
    $ok($plan['status'] === 'SINGLE_DOCUMENT_COMPATIBLE', 'same issuer and recipient may compose one document: ' . ($plan['reason'] ?? ''));
    $ok(count($plan['documents']) === 1 && $plan['documents'][0]['total'] === '0.06', 'composition sums exact cents');
    $ok($plan['documents'][0]['component_ids'] === ['course-1', 'course-2'], 'all commercial components remain identified');
    $ok(!isset($plan['ds_order'], $plan['uuid_payment'], $plan['uuid_factura']), 'composition creates no bank or fiscal identity');
    $ok($plan === $decision->decide([$second, $component]), 'input order does not change result');
    $shuffled = $component;
    $shuffled['invoice']['billing'] = array_reverse($shuffled['invoice']['billing'], true);
    $ok($plan === $decision->decide([$shuffled, $second]), 'object key order does not change decision hash');

    $other = $second;
    $other['invoice']['billing']['nif'] = 'B12345678';
    $split = $decision->decide([$component, $other]);
    $ok($split['status'] === 'SEPARATE_DOCUMENTS_REQUIRED' && count($split['documents']) === 2,
        'different recipients require separate documents');
    $other = $second;
    $other['issuer']['nif'] = 'B12345678';
    $split = $decision->decide([$component, $other]);
    $ok($split['status'] === 'SEPARATE_DOCUMENTS_REQUIRED', 'different qualified issuers require separate documents');
    foreach ([
        'operation_date' => '2026-10-25', 'issue_date' => '2026-10-26',
        'uuid_operation' => 'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'fiscal_timing' => 'PREINVOICE_REQUIRED', 'emesa_abans_cobrament' => 1,
        'uc004_invoice_before_payment' => 1,
    ] as $field => $value) {
        $other = $second;
        $other['invoice'][$field] = $value;
        $split = $decision->decide([$component, $other]);
        $ok($split['status'] === 'SEPARATE_DOCUMENTS_REQUIRED', 'different document context must be preserved: ' . $field);
        $ok($split === $decision->decide([$other, $component]), 'document context partition is order independent: ' . $field);
    }

    $taxed = $second;
    $taxed['invoice']['totals']['iva_regim'] = 'TAXABLE';
    unset($taxed['invoice']['totals']['exemption_reason']);
    $taxed['invoice']['lines'][0]['iva_regim'] = 'TAXABLE';
    unset($taxed['invoice']['lines'][0]['exemption_reason']);
    $ok($decision->decide([$component, $taxed])['status'] === 'SINGLE_DOCUMENT_COMPATIBLE',
        'qualified different tax regimes do not invent a legal separation rule');
    $ok($decision->decide([$component, $taxed])['decision_sha256'] !== $plan['decision_sha256'],
        'tax snapshot change alters immutable proposal hash');
    $badTax = $taxed;
    $badTax['invoice']['lines'][0]['iva_regim'] = 'INVENTED';
    $ok($decision->decide([$badTax])['status'] === 'REVIEW', 'unknown fiscal classification cannot enter a compatible plan');
    $details = [];
    for ($index = 1; $index <= 13; ++$index) {
        $detail = $component;
        $detail['component_id'] = 'tax-detail-' . $index;
        $detail['invoice']['lines'][0]['tax_regime_key'] = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
        $details[] = $detail;
    }
    $ok($decision->decide(array_slice($details, 0, 12))['status'] === 'SINGLE_DOCUMENT_COMPATIBLE',
        'twelve qualified fiscal details fit one document');
    $ok($decision->decide($details)['status'] === 'REVIEW',
        'more than twelve combined fiscal details need review despite individually valid components');

    $covered = $component;
    $covered['existing_invoice_uuid'] = 'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $existing = $decision->decide([$covered, $second]);
    $ok(count($existing['existing_documents']) === 1 && count($existing['documents']) === 1,
        'preexisting coverage is preserved outside new issuance');
    $ok($existing['documents'][0]['total'] === '0.03', 'existing invoice amount is never emitted again');
    $ok($decision->decide([$covered])['new_invoice_required'] === false,
        'fully covered scope requires no new invoice');
    $coveredSecond = $second;
    $coveredSecond['existing_invoice_uuid'] = $covered['existing_invoice_uuid'];
    $ok($decision->decide([$covered, $coveredSecond])['status'] === 'REVIEW',
        'same full existing document cannot be counted twice without quantitative reconciliation');

    foreach (['duplicate' => [$component, $component], 'empty' => [], 'associative' => ['x' => $component]] as $label => $bad) {
        $ok($decision->decide($bad)['status'] === 'REVIEW', 'review invalid family ' . $label);
    }
    $bad = $component; unset($bad['issuer']);
    $ok($decision->decide([$bad])['status'] === 'REVIEW', 'missing qualified issuer requires review');
    $bad = $component; $bad['covered_amount'] = '0.01';
    $ok($decision->decide([$bad])['status'] === 'REVIEW', 'partial coverage cannot be guessed by classifier');
    $bad = $component; $bad['invoice']['totals']['total'] = '0.04';
    $ok($decision->decide([$bad])['status'] === 'REVIEW', 'line and header total mismatch requires review');
    $bad = $component; $bad['invoice']['payment'] = ['amount' => '0.03'];
    $ok($decision->decide([$bad])['status'] === 'REVIEW', 'payment command cannot enter invoice composition');
    $bad = $second; $bad['invoice']['billing']['address'] = 'Different frozen address';
    $ok($decision->decide([$component, $bad])['status'] === 'REVIEW', 'same NIF with conflicting fiscal header requires review');
    $foreignA = $component;
    $foreignA['invoice']['billing']['country'] = 'FR';
    $foreignA['invoice']['billing']['id_type'] = 'NIF';
    $foreignB = $second;
    $foreignB['invoice']['billing'] = $foreignA['invoice']['billing'];
    unset($foreignB['invoice']['billing']['province']);
    $ok($decision->decide([$foreignA, $foreignB])['status'] === 'REVIEW'
        && $decision->decide([$foreignB, $foreignA])['status'] === 'REVIEW',
        'optional fiscal header disagreement is order independent');
    $overlapA = $component;
    $overlapA['invoice']['uuid_operation'] = 'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $overlapA['invoice']['lines'][0]['uuid_operation_line'] = 'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $overlapB = $overlapA; $overlapB['component_id'] = 'overlapping-component';
    $ok($decision->decide([$overlapA, $overlapB])['status'] === 'REVIEW',
        'same commercial line in two complete new components cannot silently duplicate coverage');

    $validator = new InvoicePayloadValidator();
    $date = new DateTimeImmutable('2026-10-26T12:00:00+01:00');
    $factory = new FiscalSnapshotFactory();
    $snapshot = $factory->freeze($invoice, 'A2026/000001', $date);
    $db = new Uc088GroupingNoPdo();
    $issuer = new InvoiceService(new TransactionRunner($db), $validator,
        new FiscalSequenceRepository(), new InvoiceRepository(new UuidGenerator(), new HashCalculator()));
    $registration = new RegistrationSnapshot();
    $mutations = [
        'different recipient' => static function (array $p): array { $p['lines'][0]['billing'] = ['nif' => 'B12345678']; return $p; },
        'null recipient' => static function (array $p): array { $p['lines'][0]['billing'] = null; return $p; },
        'different recipient alias' => static function (array $p): array { $p['lines'][0]['fiscal_recipient'] = ['nif' => 'B12345678']; return $p; },
        'null recipient alias' => static function (array $p): array { $p['lines'][0]['billing_recipient'] = null; return $p; },
        'different recipient key' => static function (array $p): array { $p['lines'][0]['recipient_key'] = 'NIF:B12345678'; return $p; },
        'different line issuer' => static function (array $p): array { $p['lines'][0]['issuer'] = ['nif' => 'B12345678']; return $p; },
        'null line issuer' => static function (array $p): array { $p['lines'][0]['issuer'] = null; return $p; },
        'different header issuer' => static function (array $p): array { $p['issuer'] = ['nif' => 'B12345678']; return $p; },
        'different fiscal name' => static function (array $p) use ($billing): array { $p['lines'][0]['billing'] = $billing; $p['lines'][0]['billing']['name'] = 'Other fiscal name'; return $p; },
    ];
    foreach ($mutations as $label => $mutate) {
        $candidate = $mutate($invoice);
        $reject(static fn() => $validator->validate($candidate), 'validator rejects ' . $label);
        $reject(static fn() => $issuer->issueInvoice($candidate), 'issuer rejects before transaction: ' . $label);
        $reject(static fn() => $factory->freeze($candidate, 'A2026/000002', $date), 'direct freeze rejects ' . $label);
        $frozen = $snapshot;
        $frozen['invoice'] = $mutate($snapshot['invoice']);
        $reject(static fn() => $registration->invoice($db, ['LAST_FISCAL_ORDER' => 1], $frozen, $date),
            'prebuilt rejects before PDO: ' . $label);
    }
    $frozen = $snapshot; $frozen['issuer']['nif'] = 'B12345678';
    $reject(static fn() => $registration->invoice($db, ['LAST_FISCAL_ORDER' => 1], $frozen, $date),
        'prebuilt issuer cannot bypass runtime fiscal identity');
    $matching = $invoice;
    $matching['issuer'] = ['nif' => 'G00000000'];
    $matching['lines'][0]['issuer_nif'] = 'G00000000';
    $matching['lines'][0]['billing'] = $billing;
    $matching['lines'][0]['recipient_key'] = 'NIF:12345678Z';
    $ok($validator->validate($matching)['lines'][0]['billing'] === $billing, 'matching explicit identities remain accepted');

    // Source repetition is legitimate for a product and its discount line.
    $repeated = $invoice;
    $repeated['lines'][] = $repeated['lines'][0];
    foreach (['import_base', 'taxable_base', 'total'] as $field) $repeated['totals'][$field] = '0.06';
    $ok(count($validator->validate($repeated)['lines']) === 2, 'source ID repetition is not mistaken for duplicate commercial components');
    $f2 = $invoice; $f2['type'] = 'F2'; $f2['billing']['id_type'] = 'nif';
    $ok($validator->validate($f2)['billing']['id_type'] === 'nif', 'ordinary F2 without line claims retains legacy identifier exception');
    Decision::assertSingleDocument(['type' => 'F2']);
    $ok(true, 'prebuilt simplified billing omission remains compatible');
    echo "UC-088 multiconcept decision and central boundaries: {$checks} PASS (no database/network).\n";
} finally {
    foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
}
