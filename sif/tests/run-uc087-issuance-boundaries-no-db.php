<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Aeat\RegistrationSnapshot;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;

// Real production classes; only PDO is a tripwire, never a simulated success.
final class Uc087NoDatabase extends PDO
{
    public function __construct() {}
    public function beginTransaction(): bool
    {
        throw new RuntimeException('UC087 issueInvoice reached PDO transaction before rejecting recipient');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('UC087 reached PDO before rejecting recipient');
    }
}

$passes = 0;
function uc087BoundaryPass(string $name, bool $condition): void
{
    global $passes;
    if (!$condition) throw new RuntimeException('FAIL UC087 boundary: ' . $name);
    ++$passes;
    echo "PASS UC087 boundary: {$name}\n";
}
function uc087BoundaryReject(string $name, int $code, callable $call): void
{
    try { $call(); }
    catch (SifException $error) {
        uc087BoundaryPass($name, $error->getCode() === $code);
        return;
    }
    throw new RuntimeException('FAIL UC087 accepted recipient: ' . $name);
}

$environment = [
    'SIF_UC087_IDOTRO_ISSUANCE_ENABLED' => null,
    'SIF_ENV' => 'TEST',
    'SIF_ISSUER_ADDRESS' => 'Synthetic address 1',
    'SIF_ISSUER_POSTAL_CODE' => '08001',
    'SIF_ISSUER_CITY' => 'Synthetic city',
    'SIF_ISSUER_COUNTRY' => 'ES',
];
$previous = [];
foreach ($environment as $name => $value) {
    $previous[$name] = getenv($name);
    putenv($value === null ? $name : $name . '=' . $value);
}
try {
    $billing = ['name' => 'Synthetic recipient', 'nif' => '12345678Z',
        'address' => 'Synthetic address 2', 'cp' => '75001', 'city' => 'Paris',
        'province' => 'Paris', 'country' => 'FR', 'id_type' => 'NIF'];
    $totals = ['import_base' => '120.00', 'taxable_base' => '120.00',
        'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
        'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '120.00'];
    // E1 is synthetic fixture data, not a decision on foreign tax treatment.
    $payload = ['idempotency_key' => 'uc087-synthetic-boundaries', 'series' => 'A',
        'type' => 'F1', 'source_channel' => 'TEST', 'billing' => $billing,
        'totals' => $totals, 'lines' => [$totals + ['concept' => 'Synthetic service',
            'quantity' => '1', 'unit_price' => '120.00', 'base' => '120.00']]];
    $validator = new InvoicePayloadValidator();
    $factory = new FiscalSnapshotFactory();
    $date = new DateTimeImmutable('2026-10-16T12:00:00+02:00');
    $db = new Uc087NoDatabase();
    $registration = new RegistrationSnapshot();
    // A full InvoiceService with real production collaborators but a strict
    // PDO beginTransaction tripwire. The synthetic invalid payload must
    // reach HTTP 422 validation BEFORE any attempt to start a transaction.
    $service = new InvoiceService(
        new TransactionRunner($db),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        documentGeneratorVersion: 'uc087-no-db-test-v1'
    );
    $validated = $validator->validate($payload);
    uc087BoundaryPass('NIF abroad survives validator unchanged', $validated['billing'] === $billing);
    $snapshot = $factory->freeze($validated, 'A2026/000001', $date);
    uc087BoundaryPass('frozen billing preserves domicile and explicit type',
        $snapshot['invoice']['billing'] === $billing);

    // ES province is a confirmed operational field, not a country inference.
    // It must be checked even when a direct issuer bypasses the PAY forms.
    $spanish = $payload;
    $spanish['billing']['country'] = 'ES';
    $spanish['billing']['province'] = 'Barcelona';
    $spanishSnapshot = $factory->freeze($spanish, 'A2026/000003', $date);
    uc087BoundaryPass('ES nonblank province survives fiscal freeze',
        $spanishSnapshot['invoice']['billing']['province'] === 'Barcelona');

    // UC087: these same postal errors should now fail at validator intake,
    // before the ordinary issuance transaction/sequence allocation. Frozen
    // and prebuilt invoice paths remain guarded separately below.
    $postalIntakeFailures = [
        'address missing' => ['address', null, true, false],
        'postcode invisible' => ['cp', "\u{00A0}", false, false],
        'city XML-invalid' => ['city', "Par\u{FFFE}is", false, false],
        'country missing' => ['country', null, true, false],
        'ES province missing' => ['province', null, true, true],
        'ES province invisible' => ['province', "\u{00A0}", false, true],
        'FR region XML-invalid' => ['province', "Par\u{FFFE}is", false, false],
    ];
    foreach ($postalIntakeFailures as $label => [$field, $invalidValue, $remove, $es]) {
        $candidate = $es ? $spanish : $payload;
        if ($remove) {
            unset($candidate['billing'][$field]);
        } else {
            $candidate['billing'][$field] = $invalidValue;
        }
        uc087BoundaryReject('validator rejects mandatory postal data before transaction: ' . $label, 422,
            static fn() => $validator->validate($candidate));
        uc087BoundaryReject('issueInvoice rejects mandatory postal data before beginTransaction: ' . $label, 422,
            static fn() => $service->issueInvoice($candidate));
    }
    uc087BoundaryPass('valid ES postcode and province pass pre-transaction postal guard',
        $validator->validate($spanish)['billing']['province'] === 'Barcelona');

    // WEB/PAY now rejects a fiscal recipient name above 120 Unicode
    // characters, matching the immutable AEAT NombreRazon boundary. The
    // declared payer keeps an independent 150-character limit.
    // Verify both ASCII and multibyte lengths in each no-DB issuance gate.
    foreach ([
        'ASCII over 120' => str_repeat('A', 121),
        'multibyte over 120' => str_repeat('É', 121),
    ] as $label => $tooLongName) {
        $candidate = $spanish;
        $candidate['billing']['name'] = $tooLongName;
        uc087BoundaryReject('validator rejects oversized AEAT recipient: ' . $label, 422,
            static fn() => $validator->validate($candidate));
        uc087BoundaryReject('issueInvoice rejects oversized AEAT recipient before beginTransaction: ' . $label, 422,
            static fn() => $service->issueInvoice($candidate));
        uc087BoundaryReject('freeze rejects oversized AEAT recipient: ' . $label, 422,
            static fn() => $factory->freeze($candidate, 'A2026/000096', $date));
        $recordCandidate = $snapshot;
        $recordCandidate['invoice']['billing'] = $candidate['billing'];
        uc087BoundaryReject('registration rejects oversized AEAT recipient before PDO: ' . $label, 422,
            static fn() => $registration->invoice(
                $db, ['LAST_FISCAL_ORDER' => 1], $recordCandidate, $date
            ));
    }
    foreach ([
        'ASCII boundary 120' => str_repeat('A', 120),
        'multibyte boundary 120' => str_repeat('É', 120),
    ] as $label => $maxName) {
        $candidate = $spanish;
        $candidate['billing']['name'] = $maxName;
        uc087BoundaryPass('AEAT recipient name at exactly 120 chars passes input guard: ' . $label,
            $validator->validate($candidate)['billing']['name'] === $maxName);
    }

    // The direct fiscal issuer must reject invisible data even if PAY was
    // bypassed. No non-ASCII real words are rejected by this presence check.
    $presenceFailures = [
        'empty' => '',
        'ASCII whitespace' => " \t ",
        'NBSP' => "\u{00A0}",
        'em space' => "\u{2003}",
        'narrow NBSP' => "\u{202F}",
        'zero width space' => "\u{200B}",
        'BOM format character' => "\u{FEFF}",
        'bidi override' => "\u{202E}",
        'mixed invisible characters' => "\u{00A0}\u{200B} ",
        'invalid UTF-8' => "\xFF",
    ];
    foreach (['name', 'address', 'cp', 'city'] as $field) {
        foreach ($presenceFailures as $label => $badValue) {
            $candidate = $spanish;
            $candidate['billing'][$field] = $badValue;
            uc087BoundaryReject("full fiscal {$field}: {$label}", 422,
                static fn() => $factory->freeze($candidate, 'A2026/000010', $date));
            if ($field === 'name') {
                uc087BoundaryReject("validator fiscal name: {$label}", 422,
                    static fn() => $validator->validate($candidate));
            }
        }
    }
    // A visible name/address can still contain XML 1.0-illegal codepoints.
    // Reject those at validation/freeze, never after an immutable ALTA.
    $xmlInvalidText = [
        'embedded NUL' => "Jo\x00an",
        'embedded U+0001' => "Jo\x01an",
        'embedded vertical tab' => "Jo\x0Ban",
        'embedded U+FFFE' => "Jo\u{FFFE}an",
        'embedded U+FFFF' => "Jo\u{FFFF}an",
        'embedded zero-width' => "Jo\u{200B}an",
        'embedded bidi override' => "Jo\u{202E}an",
        'embedded BOM' => "Jo\u{FEFF}an",
    ];
    foreach (['name', 'address', 'cp', 'city', 'province'] as $field) {
        foreach ($xmlInvalidText as $label => $badValue) {
            $candidate = $spanish;
            $candidate['billing'][$field] = $badValue;
            uc087BoundaryReject("XML-unsafe {$field}: {$label}", 422,
                static fn() => $factory->freeze($candidate, 'A2026/000020', $date));
            if ($field === 'name') {
                uc087BoundaryReject("validator XML-unsafe name: {$label}", 422,
                    static fn() => $validator->validate($candidate));
            }
        }
    }
    $xmlEscapable = $spanish;
    $xmlEscapable['billing']['name'] = 'Société & Associats';
    $xmlEscapable['billing']['address'] = 'Carrer del <Pont>, 2';
    $safeXmlValidated = $validator->validate($xmlEscapable);
    $safeXmlFrozen = $factory->freeze($safeXmlValidated, 'A2026/000021', $date);
    uc087BoundaryPass('XML-escapable recipient text stays frozen unchanged',
        $safeXmlFrozen['invoice']['billing'] === $safeXmlValidated['billing']);

    $accented = $spanish;
    $accented['billing']['name'] = 'Société Côte d’Azur';
    $accented['billing']['address'] = 'Carrer Àngel, 12';
    $accented['billing']['city'] = 'L’Hospitalet de Llobregat';
    $accentedValidated = $validator->validate($accented);
    $accentedFrozen = $factory->freeze($accentedValidated, 'A2026/000011', $date);
    uc087BoundaryPass('real accented recipient fields survive validator and freeze',
        $accentedFrozen['invoice']['billing'] === $accentedValidated['billing']);

    foreach ([
        'absent' => null,
        'empty' => '',
        'ascii spaces' => '   ',
        'unicode nbsp' => "\u{00A0}",
        'unicode em space' => "\u{2003}",
        'unicode narrow nbsp' => "\u{202F}",
        'zero width space' => "\u{200B}",
        'BOM format character' => "\u{FEFF}",
        'bidi override' => "\u{202E}",
        'mixed invisible characters' => "\u{00A0}\u{200B} ",
        'invalid UTF-8' => "\xFF",
    ] as $label => $province) {
        $candidate = $spanish;
        if ($label === 'absent') {
            unset($candidate['billing']['province']);
        } else {
            $candidate['billing']['province'] = $province;
        }
        uc087BoundaryReject('ES province before freeze: ' . $label, 422,
            static fn() => $factory->freeze($candidate, 'A2026/000004', $date));
    }

    $foreignWithoutRegion = $payload;
    $foreignWithoutRegion['billing']['province'] = '';
    $foreignSnapshot = $factory->freeze($foreignWithoutRegion, 'A2026/000005', $date);
    uc087BoundaryPass('non-ES domicile need not invent a Spanish province',
        $foreignSnapshot['invoice']['billing']['country'] === 'FR'
        && $foreignSnapshot['invoice']['billing']['province'] === '');

    // Non-ES province is genuinely optional, but a supplied value cannot
    // contain invisible-only or XML-illegal codepoints in immutable billing.
    foreach ([
        'missing' => null,
        'null' => null,
    ] as $label => $unused) {
        $candidate = $payload;
        if ($label === 'missing') unset($candidate['billing']['province']);
        else $candidate['billing']['province'] = null;
        $frozen = $factory->freeze($candidate, 'A2026/000031', $date);
        uc087BoundaryPass('foreign province optional: '.$label,
            $frozen['invoice']['billing'] === $candidate['billing']);
    }
    foreach ([
        'only NBSP' => "\u{00A0}",
        'zero width only' => "\u{200B}",
        'embedded NUL' => "Par\x00is",
        'embedded U+FFFE' => "Par\u{FFFE}is",
    ] as $label => $illegalProvince) {
        $candidate = $payload;
        $candidate['billing']['province'] = $illegalProvince;
        uc087BoundaryReject('invalid optional foreign province: '.$label, 422,
            static fn() => $factory->freeze($candidate, 'A2026/000032', $date));
    }
    $accentedRegion = $payload;
    $accentedRegion['billing']['province'] = 'Île-de-France';
    $regionSnapshot = $factory->freeze($accentedRegion, 'A2026/000033', $date);
    uc087BoundaryPass('legitimate accented foreign province stays immutable',
        $regionSnapshot['invoice']['billing']['province'] === 'Île-de-France');

    $simplifiedWithoutRegion = $spanish;
    $simplifiedWithoutRegion['type'] = 'F2';
    unset($simplifiedWithoutRegion['billing']['province']);
    $f2Snapshot = $factory->freeze($simplifiedWithoutRegion, 'A2026/000006', $date);
    uc087BoundaryPass('F2 province exception is unchanged',
        $f2Snapshot['invoice']['type'] === 'F2');

    $unclassified = $billing;
    unset($unclassified['id_type']);
    $foreign = $billing;
    $foreign['nif'] = 'pA-1234/7';
    $foreign['id_type'] = '03';
    $foreign['id_country'] = 'FR';
    $badCountry = $billing;
    $badCountry['country'] = 'ZZ';
    $badNif = $billing;
    $badNif['nif'] = 'ABC';
    $cases = [
        'unclassified foreign domicile' => [$unclassified, 422],
        'classified passport with gate OFF' => [$foreign, 409],
        'country absent from XSD' => [$badCountry, 422],
        'unrepresentable NIF' => [$badNif, 422],
    ];
    foreach (["AA\u{FFFE}BB", "AA\u{FFFF}BB", "AA\xC3\x28BB"] as $index => $invalid) {
        $recipient = $foreign;
        $recipient['nif'] = $invalid;
        $cases['XML-invalid document ' . $index] = [$recipient, 422];
    }
    foreach (['F1', 'R1', 'R3', 'R4'] as $type) {
        foreach ($cases as $label => [$recipient, $code]) {
            $candidate = $payload;
            $candidate['type'] = $type;
            $candidate['series'] = $type === 'F1' ? 'A' : 'R';
            $candidate['billing'] = $recipient;
            uc087BoundaryReject("validator {$type}: {$label}", $code,
                static fn() => $validator->validate($candidate));
        }
    } 
    // The AEAT mapper is case-insensitive for the incoming document type,
    // but the PDF compares immutable billing.id_type with the mapped choice
    // exactly. A direct/manual or prebuilt fiscal snapshot must not persist
    // a type that the later document worker would reject.
    foreach (['nif', ' NIF', 'NIF ', 'nIf'] as $badType) {
        $candidate = $payload;
        $candidate['billing']['id_type'] = $badType;
        uc087BoundaryReject('validator rejects noncanonical ID type before transaction: ' . $badType, 422,
            static fn() => $validator->validate($candidate));
        uc087BoundaryReject('issueInvoice rejects noncanonical ID type before beginTransaction: ' . $badType, 422,
            static fn() => $service->issueInvoice($candidate));
        uc087BoundaryReject('freeze rejects noncanonical ID type: ' . $badType, 422,
            static fn() => $factory->freeze($candidate, 'A2026/000099', $date));

        $recordCandidate = $snapshot;
        $recordCandidate['invoice']['billing']['id_type'] = $badType;
        uc087BoundaryReject('registration rejects noncanonical ID type before PDO: ' . $badType, 422,
            static fn() => $registration->invoice(
                $db, ['LAST_FISCAL_ORDER' => 1], $recordCandidate, $date
            ));
    }

    // IDOtro's AEAT mapping trims surrounding ASCII whitespace, while
    // the PDF compares the original immutable document byte-for-byte.
    // This 422 must win over the intentionally OFF issuance gate (409).
    // No environment flag is turned on and PDO is a rejection tripwire.
    foreach ([' pA-1234/7', 'pA-1234/7 ', "pA-1234/7\t"] as $badForeignDocument) {
        $candidate = $payload;
        $candidate['billing']['nif'] = $badForeignDocument;
        $candidate['billing']['id_type'] = '03';
        $candidate['billing']['id_country'] = 'FR';
        uc087BoundaryReject('validator rejects IDOtro whitespace before transaction', 422,
            static fn() => $validator->validate($candidate));
        uc087BoundaryReject('issueInvoice rejects IDOtro whitespace before beginTransaction', 422,
            static fn() => $service->issueInvoice($candidate));
        uc087BoundaryReject('freeze rejects IDOtro document with edge whitespace', 422,
            static fn() => $factory->freeze($candidate, 'A2026/000098', $date));

        $recordCandidate = $snapshot;
        $recordCandidate['invoice']['billing'] = $candidate['billing'];
        uc087BoundaryReject('registration rejects IDOtro document whitespace before PDO', 422,
            static fn() => $registration->invoice(
                $db, ['LAST_FISCAL_ORDER' => 1], $recordCandidate, $date
            ));
    }

    // Existing F2 compatibility is outside the explicit full-recipient
    // classification. The new pre-transaction check must not widen it.
    $simplifiedNonCanonical = $payload;
    $simplifiedNonCanonical['type'] = 'F2';
    $simplifiedNonCanonical['billing']['id_type'] = 'nif';
    uc087BoundaryPass('F2 retains legacy type compatibility at validator',
        $validator->validate($simplifiedNonCanonical)['billing']['id_type'] === 'nif');
    $f2Retained = $factory->freeze($simplifiedNonCanonical, 'A2026/000097', $date);
    uc087BoundaryPass('F2 retains legacy type compatibility at freeze',
        $f2Retained['invoice']['billing']['id_type'] === 'nif');

    // F2 must keep its no-postal/no-typed-identifier exception but its
    // immutable AEAT mapper still limits a supplied NombreRazon to 120.
    // This is distinct from requiring any additional F2 postal information.
    foreach ([
        'F2 ASCII >120' => str_repeat('A', 121),
        'F2 Unicode >120' => str_repeat('É', 121),
    ] as $label => $invalidF2Name) {
        $candidate = $simplifiedNonCanonical;
        $candidate['billing']['name'] = $invalidF2Name;
        uc087BoundaryReject('F2 validator rejects excessive AEAT name: ' . $label, 422,
            static fn() => $validator->validate($candidate));
        uc087BoundaryReject('F2 issueInvoice rejects name before transaction: ' . $label, 422,
            static fn() => $service->issueInvoice($candidate));
        uc087BoundaryReject('F2 freeze rejects excessive AEAT name: ' . $label, 422,
            static fn() => $factory->freeze($candidate, 'A2026/000095', $date));
        $recordCandidate = $f2Retained;
        $recordCandidate['invoice']['billing']['name'] = $invalidF2Name;
        uc087BoundaryReject('F2 registration rejects name before chain PDO: ' . $label, 422,
            static fn() => $registration->invoice(
                $db, ['LAST_FISCAL_ORDER' => 1], $recordCandidate, $date
            ));
    }
    foreach ([
        'F2 ASCII =120' => str_repeat('A', 120),
        'F2 Unicode =120' => str_repeat('É', 120),
    ] as $label => $validF2Name) {
        $candidate = $simplifiedNonCanonical;
        $candidate['billing']['name'] = $validF2Name;
        uc087BoundaryPass('F2 at 120 AEAT chars passes pretransaction validator: ' . $label,
            $validator->validate($candidate)['billing']['name'] === $validF2Name);
        $frozenF2 = $factory->freeze($candidate, 'A2026/000094', $date);
        uc087BoundaryPass('F2 at 120 AEAT chars survives freeze: ' . $label,
            $frozenF2['invoice']['billing']['name'] === $validF2Name);
    }

    // F2 permits a sparse recipient (no full Article 6 postal address).
    // This positive compatibility must survive the AEAT 120-character name
    // preflight. It is not permission to issue foreign IDOtro documents.
    foreach ([
        'F2 sparse ASCII' => 'A',
        'F2 sparse Unicode' => 'É',
    ] as $label => $letter) {
        $sparseF2 = $payload;
        $sparseF2['type'] = 'F2';
        $sparseF2['billing'] = [
            'name' => str_repeat($letter, 120),
            'nif' => '12345678Z',
        ];
        uc087BoundaryPass($label . ' 120 Unicode passes validator without postal address',
            $validator->validate($sparseF2)['billing']['name'] === $sparseF2['billing']['name']);
        $sparseFrozen = $factory->freeze($sparseF2, 'A2026/000093', $date);
        uc087BoundaryPass($label . ' 120 Unicode freezes without postal address',
            $sparseFrozen['invoice']['billing'] === $sparseF2['billing']);

        $sparseF2['billing']['name'] = str_repeat($letter, 121);
        uc087BoundaryReject($label . ' 121 Unicode rejects at validator without postal address', 422,
            static fn() => $validator->validate($sparseF2));
        uc087BoundaryReject($label . ' 121 Unicode rejects before invoice transaction', 422,
            static fn() => $service->issueInvoice($sparseF2));
        uc087BoundaryReject($label . ' 121 Unicode rejects at fiscal freeze', 422,
            static fn() => $factory->freeze($sparseF2, 'A2026/000092', $date));
    }

    // This is the final official AEAT registration edge, not a call to the
    // factory. Caller-supplied/legacy snapshots must still fail BEFORE PDO.
    foreach (['name', 'address', 'cp', 'city', 'country'] as $field) {
        $invalidSnapshot = $snapshot;
        unset($invalidSnapshot['invoice']['billing'][$field]);
        uc087BoundaryReject('registration requires ' . $field . ' before PDO', 422,
            static fn() => $registration->invoice(
                $db, ['LAST_FISCAL_ORDER' => 1], $invalidSnapshot, $date
            ));
    }
    $invalidSnapshot = $snapshot;
    $invalidSnapshot['invoice']['billing']['name'] = "\u{00A0}";
    uc087BoundaryReject('registration rejects invisible name before PDO', 422,
        static fn() => $registration->invoice(
            $db, ['LAST_FISCAL_ORDER' => 1], $invalidSnapshot, $date
        ));
    $invalidSnapshot = $snapshot;
    $invalidSnapshot['invoice']['billing']['address'] = "Carrer\u{FFFE} Test";
    uc087BoundaryReject('registration rejects XML-invalid address before PDO', 422,
        static fn() => $registration->invoice(
            $db, ['LAST_FISCAL_ORDER' => 1], $invalidSnapshot, $date
        ));
    $invalidSnapshot = $snapshot;
    $invalidSnapshot['invoice']['billing']['country'] = 'ES';
    unset($invalidSnapshot['invoice']['billing']['province']);
    uc087BoundaryReject('registration requires ES province before PDO', 422,
        static fn() => $registration->invoice(
            $db, ['LAST_FISCAL_ORDER' => 1], $invalidSnapshot, $date
        ));
    $invalidSnapshot = $snapshot;
    $invalidSnapshot['invoice']['billing']['province'] = "Par\u{FFFE}is";
    uc087BoundaryReject('registration rejects optional non-ES XML-invalid province', 422,
        static fn() => $registration->invoice(
            $db, ['LAST_FISCAL_ORDER' => 1], $invalidSnapshot, $date
        ));
    $missingInvoice = $snapshot;
    unset($missingInvoice['invoice']);
    uc087BoundaryReject('registration requires the immutable invoice snapshot', 422,
        static fn() => $registration->invoice(
            $db, ['LAST_FISCAL_ORDER' => 1], $missingInvoice, $date
        ));
    // Historical F2/unsupported R5 postal exception is unchanged.
    FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration([
        'type' => 'F2', 'billing' => [],
    ]);
    uc087BoundaryPass('F2 postal exception retained at final AEAT edge', true);
    foreach ($cases as $label => [$recipient, $code]) {
        $candidate = $payload;
        $candidate['billing'] = $recipient;
        uc087BoundaryReject('freeze: ' . $label, $code,
            static fn() => $factory->freeze($candidate, 'A2026/000002', $date));
        $recordCandidate = $snapshot;
        $recordCandidate['invoice']['billing'] = $recipient;
        // Nonempty chain would force a database read if the guard moved later.
        uc087BoundaryReject('registration before PDO: ' . $label, $code,
            static fn() => $registration->invoice($db,
                ['LAST_FISCAL_ORDER' => 1], $recordCandidate, $date));
    }
    uc087BoundaryPass('original payload and frozen identity remain immutable',
        $payload['billing'] === $billing && $snapshot['invoice']['billing'] === $billing);
    echo "UC087 issuance boundaries no-DB: {$passes} PASS\n";
} finally {
    foreach ($previous as $name => $value) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
}
