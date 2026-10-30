<?php
declare(strict_types=1);

/**
 * UC-128 minimum fiscal address: PAY-side regression without DB, session or network.
 * This regression must PASS on UC-128 PR #945 with the ES province guard; it must FAIL against main without that guard. The real confirmation/CSRF/E2E belong to UC-069/014.
 */
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';

$billing = [
    'name' => 'Escola de prova', 'nif' => 'B12345678',
    'address' => 'Carrer de Prova 10', 'cp' => '08001',
    'city' => 'Barcelona', 'province' => 'Barcelona',
    'country' => 'ES', 'email' => 'factura@example.org',
];
$passed = 0;

function uc128PayCheck(bool $condition, string $description): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('UC128 PAY FAIL: ' . $description);
    }
    $passed++;
}

function uc128PayReject(callable $action, string $description): void
{
    try {
        $action();
    } catch (RuntimeException $e) {
        uc128PayCheck(true, $description);
        return;
    }
    throw new RuntimeException('UC128 PAY accepted invalid data: ' . $description);
}

$received = CourseBillingConfirmation::normalize($billing);
uc128PayCheck($received['province'] === 'Barcelona'
    && $received['country'] === 'ES'
    && $received['name'] === 'Escola de prova', 'Spanish fiscal recipient preserved');

$lowerCountry = CourseBillingConfirmation::normalize(array_replace($billing, ['country' => 'es']));
uc128PayCheck($lowerCountry['country'] === 'ES', 'Country normalized before Spanish province check');

uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => ''])),
    'Spanish province missing'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => '  '])),
    'Spanish province whitespace only'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => null])),
    'Spanish province non-string'
);

foreach (["\u{00A0}", "\u{2003}", "\u{202F}", "\xFF"] as $blankOrMalformed) {
    uc128PayReject(static fn () => CourseBillingConfirmation::normalize(
        array_replace($billing, ['province' => $blankOrMalformed])),
        'Unicode-whitespace or malformed UTF-8 cannot identify an ES province');
}

// Unicode format controls are not visible fiscal text: a single U+200B,
// bidi override or BOM must not satisfy the mandatory province/other fields.
foreach (["\u{200B}", "\u{202E}", "\u{FEFF}"] as $formatOnly) {
    uc128PayReject(static fn () => CourseBillingConfirmation::normalize(
        array_replace($billing, ['province' => $formatOnly])),
        'Invisible-only ES province is not confirmed');
    foreach (['name', 'address', 'cp', 'city'] as $field) {
        uc128PayReject(static fn () => CourseBillingConfirmation::normalize(
            array_replace($billing, [$field => $formatOnly])),
            'Invisible-only mandatory fiscal field ' . $field);
    }
}

// UC-069 category parity: valid Unicode private-use and unassigned codepoints
// are not visible names/addresses even though they are not whitespace/Cf.
foreach (["\u{E000}", "\u{0378}"] as $nonVisible) {
    uc128PayReject(static fn () => CourseBillingConfirmation::normalize(
            array_replace($billing, ['province' => $nonVisible])), 'Reject Unicode category C-only ES province');
    foreach (['name', 'address', 'cp', 'city'] as $field) {
        uc128PayReject(static fn () => CourseBillingConfirmation::normalize(
                array_replace($billing, [$field => $nonVisible])), 'Reject Unicode category C-only ' . $field);
    }
}

foreach (['name', 'address', 'cp', 'city'] as $requiredField) {
    uc128PayReject(static fn () => CourseBillingConfirmation::normalize(
        array_replace($billing, [$requiredField => "\u{00A0}\u{00A0}"])),
        'Whitespace cannot satisfy mandatory ' . $requiredField);
}
$human = array_replace($billing, ['name' => 'Associació Àgora', 'province' => 'Àlaba / Araba']);
uc128PayCheck(CourseBillingConfirmation::normalize($human) === $human,
    'Real accented names and fiscal province are preserved');

// XML maxLength/form maxlength are Unicode code points, not UTF-8 bytes.
$unicodeProvince = str_repeat('À', 100);
$unicodeName = str_repeat('À', 150);
uc128PayCheck(CourseBillingConfirmation::normalize(array_replace($billing,
    ['province' => $unicodeProvince]))['province'] === $unicodeProvince,
    '100 accented province characters are valid despite 200 UTF-8 bytes');
uc128PayReject(static fn () => CourseBillingConfirmation::normalize(array_replace(
    $billing, ['province' => str_repeat('À', 101)])),
    '101 Unicode province characters exceed maxlength');
uc128PayCheck(CourseBillingConfirmation::normalize(array_replace($billing,
    ['name' => $unicodeName]))['name'] === $unicodeName,
    '150 accented recipient-name characters are valid');
uc128PayReject(static fn () => CourseBillingConfirmation::normalize(array_replace(
    $billing, ['name' => str_repeat('À', 151)])),
    '151 Unicode recipient-name characters exceed maxlength');
uc128PayReject(static fn () => CourseBillingConfirmation::normalize(array_replace(
    $billing, ['name' => 'À'])),
    'One two-byte accent is still only one character');
uc128PayCheck(CourseBillingConfirmation::normalize(array_replace($billing,
    ['name' => 'Àè']))['name'] === 'Àè',
    'Two accented name characters satisfy two-character minimum');

// A visible string with an embedded bidi/zero-width control is still unsafe
// to freeze into a fiscal PDF/XML; parity with the UC-069 operator guard.
foreach (["Bar\u{200B}celona", "Bar\u{202E}celona"] as $mixedFormat) {
    foreach (['province', 'name'] as $field) {
        uc128PayReject(static fn () => CourseBillingConfirmation::normalize(
            array_replace($billing, [$field => $mixedFormat])),
            'Embedded Cf in a confirmed fiscal field cannot be accepted');
    }
}

// UC-087 #942 currently gates foreign-document identification separately.
// Do not equate optional foreign province with approval to charge a foreign recipient.
// The foreign postal field rule remains part of a later, classified AEAT path.

$notPostalValidated = CourseBillingConfirmation::normalize(array_replace($billing, [
    'city' => 'Girona', 'cp' => '08001',
]));
uc128PayCheck($notPostalValidated['cp'] === '08001' && $notPostalValidated['city'] === 'Girona',
    'Postal correspondence deliberately deferred; no silent rewrite');

uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['address' => ''])),
    'Missing fiscal address still fails'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['country' => ''])),
    'Server does not silently infer undeclared country'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => 'Bad<script>'])),
    'Unsafe province text is rejected'
);

echo "UC128 PAY minimum fiscal address: {$passed}/53 PASS\n";
