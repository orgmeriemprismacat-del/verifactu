<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/sif/src/autoload.php';
require dirname(__DIR__) . '/CourseCheckoutToken.php';
require dirname(__DIR__) . '/inc/CourseBillingConfirmation.php';

use Prisma\Sif\Service\CourseBillingConfirmationPolicy as SifPolicy;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;

final class Uc087CheckoutNoIoPdo extends PDO {
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        throw new RuntimeException('Unexpected database access before UC087 rejection');
    }
}

ob_start();
$passes = 0;
function uc087Check(bool $condition, string $label): void {
    global $passes;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passes;
}
function uc087Reject(callable $call, int $code): void {
    try { $call(); } catch (RuntimeException $e) {
        uc087Check($e->getCode() === $code, 'rejection code ' . $code); return;
    }
    throw new RuntimeException('Unsafe fiscal confirmation accepted');
}
$previous = [];
foreach (['SIF_UC087_IDOTRO_ISSUANCE_ENABLED', 'UC014_COURSE_CHECKOUT_HMAC_SECRET'] as $key) {
    $previous[$key] = getenv($key);
}
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=uc087-synthetic-secret-at-least-thirty-two-characters');
try {
    foreach (['FiscalRecipientIdentificationBoundary.php' => 'Service',
              'AeatRecipientCountryCatalog.php' => 'Aeat', 'SifException.php' => 'Exception'] as $file => $dir) {
        uc087Check(hash_file('sha256', dirname(__DIR__) . '/inc/uc087/' . $file)
            === hash_file('sha256', dirname(__DIR__, 2) . '/sif/src/' . $dir . '/' . $file),
            'exact shared source ' . $file);
    }
    $base = ['name' => 'Synthetic recipient', 'nif' => 'B12345678',
        'address' => 'Synthetic address 1', 'cp' => '08001', 'city' => 'Barcelona',
        'province' => 'Barcelona', 'country' => 'ES', 'email' => 'fiscal@example.invalid'];
    $payer = ['name' => 'Synthetic payer', 'document' => '12345678Z', 'source' => 'PAY_CHECKOUT_DECLARED'];
    $signed = static fn(array $billing): array => ['billing' => $billing,
        'payer' => $payer, 'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z')];
    uc087Check(CourseBillingConfirmation::normalize($base) === $base, 'ordinary payload unchanged');
    $abroad = $base;
    $abroad['country'] = 'FR'; $abroad['id_type'] = 'NIF';
    $abroad['nif'] = 'b-123.45678';
    $web = CourseBillingConfirmation::normalize($abroad);
    $sif = SifPolicy::normalize($signed($web));
    uc087Check($web === $sif['billing'] && $web['nif'] === 'B12345678'
        && $web['country'] === 'FR' && ($web['id_type'] ?? null) === 'NIF', 'NIF abroad survives both boundaries');
    $missing = $abroad; unset($missing['id_type']);
    uc087Reject(static fn() => CourseBillingConfirmation::normalize($missing), 422);
    uc087Reject(static fn() => SifPolicy::normalize($signed($missing)), 422);
    $intent = (new ReflectionClass(RedsysCoursePaymentIntentService::class))->newInstanceWithoutConstructor();
    $noIo = new Uc087CheckoutNoIoPdo();
    uc087Reject(static fn() => $intent->createForPayCheckout($noIo, $noIo,
        ['idpag' => 777, 'billing_confirmation' => $signed($missing)]), 422);
    // UC-087: AEAT NombreRazon is 120 Unicode characters. The recipient
    // limit applies before signing an intent, not to the declared payer.
    foreach (['ASCII' => 'A', 'Unicode' => 'É'] as $label => $letter) {
        $validName = $base;
        $validName['name'] = str_repeat($letter, 120);
        $validWebName = CourseBillingConfirmation::normalize($validName);
        uc087Check($validWebName['name'] === $validName['name'], $label . ' fiscal name 120 accepted by WEB');
        $validSifName = SifPolicy::normalize($signed($validWebName));
        uc087Check($validSifName['billing']['name'] === $validName['name']
            && $validSifName['payer'] === $payer, $label . ' fiscal name 120 accepted by SIF with payer unchanged');
        $invalidName = $validName;
        $invalidName['name'] = str_repeat($letter, 121);
        uc087Reject(static fn() => CourseBillingConfirmation::normalize($invalidName), 0);
        uc087Reject(static fn() => SifPolicy::normalize($signed($invalidName)), 422);
        uc087Reject(static fn() => $intent->createForPayCheckout($noIo, $noIo,
            ['idpag' => 777, 'billing_confirmation' => $signed($invalidName)]), 422);
    }

    $invalidCountry = $abroad; $invalidCountry['country'] = 'ZZ';
    uc087Reject(static fn() => CourseBillingConfirmation::normalize($invalidCountry), 422);
    uc087Reject(static fn() => SifPolicy::normalize($signed($invalidCountry)), 422);
    foreach (['02','03','04','05','06'] as $type) {
        $other = $base + ['id_type' => $type, 'id_country' => 'FR'];
        $other['nif'] = 'éa-12/7'; $other['country'] = 'DE';
        uc087Reject(static fn() => CourseBillingConfirmation::normalize($other), 409);
        uc087Reject(static fn() => SifPolicy::normalize($signed($other)), 409);
        putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1'); // Synthetic process only.
        $webOther = CourseBillingConfirmation::normalize($other);
        $sifOther = SifPolicy::normalize($signed($webOther));
        uc087Check($webOther === $sifOther['billing'] && $webOther['nif'] === 'éa-12/7'
            && $webOther['country'] === 'DE' && $webOther['id_country'] === 'FR', 'typed document roundtrip ' . $type);
        putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
    }
    uc087Reject(static fn() => $intent->createForPayCheckout($noIo, $noIo,
        ['idpag' => 777, 'billing_confirmation' => $signed($other)]), 409);
    // The same shared guard must fail before WEB nonce, PAY confirmation and
    // SIF intent, even with a locally simulated international gate ON.
    foreach ([
        'NBSP' => "\u{00A0}",
        'EM SPACE' => "\u{2003}",
        'NARROW NBSP' => "\u{202F}",
        'mixed whites' => " \u{00A0}\u{2003} ",
    ] as $label => $blank) {
        $invisible = $other;
        $invisible['nif'] = $blank;
        putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1');
        uc087Reject(static fn() => CourseBillingConfirmation::normalize($invisible), 422);
        uc087Reject(static fn() => SifPolicy::normalize($signed($invisible)), 422);
        uc087Reject(static fn() => $intent->createForPayCheckout($noIo, $noIo,
            ['idpag' => 777, 'billing_confirmation' => $signed($invisible)]), 422);
        putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
    }

    // Protect the WEB and SIF boundaries against Unicode format-control
    // spoofing (ZWSP/BOM/bidi) even when a visible document has other letters.
    foreach ([
        'ZERO WIDTH SPACE' => "\u{200B}",
        'BOM' => "\u{FEFF}",
        'RLO' => "\u{202E}",
        'WORD JOINER' => "\u{2060}",
        'embedded bidi' => "a\u{202E}b-123",
    ] as $label => $formatDocument) {
        $spoof = $other;
        $spoof['nif'] = $formatDocument;
        putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1');
        uc087Reject(static fn() => CourseBillingConfirmation::normalize($spoof), 422);
        uc087Reject(static fn() => SifPolicy::normalize($signed($spoof)), 422);
        uc087Reject(static fn() => $intent->createForPayCheckout($noIo, $noIo,
            ['idpag' => 777, 'billing_confirmation' => $signed($spoof)]), 422);
        putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
    }
    // UC087: do not accept an XML-illegal printable recipient into a signed
    // PAY/SIF confirmation and defer its failure until after payment.
    foreach (['name', 'address', 'cp', 'city', 'province'] as $field) {
        foreach ([
            'U+FFFE embedded' => "A\u{FFFE}B",
            'U+FFFF embedded' => "A\u{FFFF}B",
            'NUL embedded' => "A\x00B",
        ] as $label => $invalidText) {
            $invalidBilling = $base;
            $invalidBilling[$field] = $invalidText;
            uc087Reject(static fn() =>
                CourseBillingConfirmation::normalize($invalidBilling), 0);
            uc087Reject(static fn() =>
                SifPolicy::normalize($signed($invalidBilling)), 422);
        }
    }
    $safeAccent = $base;
    $safeAccent['name'] = 'Société & Associats';
    $safeAccent['address'] = 'Carrer Àngel 12';
    $safeAccent['city'] = 'L’Hospitalet';
    $safeWeb = CourseBillingConfirmation::normalize($safeAccent);
    $safeSif = SifPolicy::normalize($signed($safeWeb));
    uc087Check($safeWeb === $safeSif['billing'], 'XML-legal Unicode fiscal text survives WEB and SIF');

    $frozen = ['confirmed_billing' => $web, 'declared_payer' => $payer];
    SifPolicy::assertSameFrozen($frozen, $signed($web));
    uc087Check(true, 'same classified snapshot reuses unchanged');
    $changed = $web; $changed['id_type'] = '03'; $changed['id_country'] = 'FR';
    uc087Reject(static fn() => SifPolicy::assertSameFrozen($frozen, $signed($changed)), 409);
    $html = FiscalRecipientIdentification::fieldsHtml(['id_country' => '"><img src=x onerror=alert(1)>']);
    uc087Check(str_contains($html, 'billing_id_type') && str_contains($html, 'billing_id_country')
        && !str_contains($html, '<script') && !str_contains($html, '<img') && str_contains($html, '&lt;img'),
        'CSP-safe controls escape retained values');

    $token = CourseCheckoutToken::issue(777, 88);
    $approved = ['idpag' => '777', 'enrollment_id' => 88, 'payment_amount' => '70.00'];
    $csrf = CourseBillingConfirmation::begin($approved, $token, $payer);
    $confirmed = CourseBillingConfirmation::confirm($approved, $token, $csrf, $abroad);
    $resolved = CourseBillingConfirmation::requireConfirmed($approved, $token, $confirmed['nonce']);
    uc087Check($resolved['billing'] === $web, 'real session nonce preserves classified NIF abroad');
    $csrf = CourseBillingConfirmation::begin($approved, $token, $payer);
    uc087Reject(static fn() => CourseBillingConfirmation::confirm($approved, $token, $csrf, $other), 409);
    uc087Reject(static fn() => CourseBillingConfirmation::requireConfirmed($approved, $token, str_repeat('a',64)), 0);
    echo "UC087 checkout identity: {$passes} PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    ob_end_flush();
}
