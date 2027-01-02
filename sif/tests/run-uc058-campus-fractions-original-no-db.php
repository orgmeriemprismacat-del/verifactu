<?php

declare(strict_types=1);

/**
 * UC-058: pure offline checks for the historic course campus states and
 * original encrypted installment continuation URL. No MySQL/SMTP/network.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower((string) getenv('SIF_ENV')), ['preproduction','production'], true)) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CourseCampusMailPolicy;
use Prisma\Sif\Service\CoursePaymentContinuationLink;
use Prisma\Sif\Service\CoursePaymentMailPresentation;
use Prisma\Sif\Service\OriginalPaymentMailTemplate;

// Isolated in-process fixture settings only; no runtime configuration, sockets,
// database or SMTP. The external PRE/PROD guard above remains in force.
foreach ([
    'SIF_ENV'=>'development', 'SIF_AEAT_ENABLED'=>'0', 'SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'0', 'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED'=>'0',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'0', 'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'0', 'SIF_PAYMENT_LINK_REVOCATION_ENABLED'=>'0',
    'SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED'=>'0', 'SIF_PAYER_EVENTS_DEV'=>'0',
    'SIF_PAY_WEB_ROOT'=>dirname(__DIR__).'/private/checkout-release',
] as $key=>$value) putenv($key.'='.$value);

final class CampusMailProbeStmt extends PDOStatement
{
    public function __construct(private array $data, private array $expected) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== $this->expected) {
            throw new RuntimeException('Unapproved source identity or payment-time parameter');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->data; }
    public function errorCode(): ?string { return '00000'; }
    public function fetchColumn(int $column = 0): mixed { return isset($this->data[0]) ? (array_values($this->data[0])[$column] ?? false) : false; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->data[0] ?? false; }
    public function closeCursor(): bool { return true; }
}
final class CampusMailProbeWeb extends PDO
{
    public array $enrollments;
    public array $historic;
    public array $keys;
    public int $reads = 0;
    public string $database = 'web_dev';
    public function __construct(
        array $enrollments,
        array $historic = [['VALOR' => '40|7']],
        array $keys = [['VALOR' => 'mock-strong-web-encryption-key-2026']]
    ) {
        $this->enrollments = $enrollments;
        $this->historic = $historic;
        $this->keys = $keys;
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') throw new RuntimeException('Unexpected WEB query');
        return new CampusMailProbeStmt([['database'=>$this->database]], []);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            throw new RuntimeException('Mail link must never write WEB');
        }
        ++$this->reads;
        if (str_contains($query, 'FROM inscripcions')) {
            if (!str_contains($query, 'NOT EXISTS')
                || !str_contains($query, 'IDPAG = ?') || !str_contains($query, 'FRACCIONAT')
                || !str_contains($query, 'other.ID <> inscripcions.ID')
                || !str_contains($query, 'other.`INSC CURS` IS NULL')
                || !str_contains($query, "other.`INSC CURS` NOT IN ('C', 'X')")) {
                throw new RuntimeException('Missing IDPAG uniqueness in continuation link');
            }
            // Model the correlated NOT EXISTS over all rows of the IDPAG,
            // including SQL NULL semantics, not just the selected target.
            foreach ($this->enrollments as $other) {
                if ((string) ($other['IDPAG'] ?? '') === '77'
                    && (string) ($other['ID'] ?? '') !== '502'
                    && !in_array($other['INSC CURS'] ?? null, ['C', 'X'], true)) {
                    return new CampusMailProbeStmt([], [502, 77]);
                }
            }
            $matching = array_values(array_filter($this->enrollments, static fn(array $row): bool =>
                (string) ($row['ID'] ?? '') === '502' && (string) ($row['IDPAG'] ?? '') === '77'));
            return new CampusMailProbeStmt($matching, [502, 77]);
        }
        if (str_contains($query, 'FROM params') && str_contains($query, 'CURRENT_TIMESTAMP')) {
            return new CampusMailProbeStmt($this->keys, ['keyEncriptar']);
        }
        if (str_contains($query, 'FROM params') && str_contains($query, 'DATAI <= ?')) {
            return new CampusMailProbeStmt($this->historic, [
                'dies-inscriu-cursos', '2026-11-13 20:48:00',
                '2026-11-13 20:48:00', '40|%',
            ]);
        }
        throw new RuntimeException('Unexpected historic mail database read');
    }
}
final class CampusMailProbeSif extends PDO
{
    public array $funds;
    public array $receipts;
    public bool $failMovementRead = false;
    public ?array $payerEvent = null;
    public int $receiptReads = 0;
    public function __construct(?array $funds = null, array $receipts = [['TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'20.00']])
    {
        $this->receipts = $receipts;
        $this->funds = $funds ?? [[
            'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
            'IMPORT' => '20.00',
            'TIPUS_MOVIMENT' => 'CHARGE',
            'ESTAT' => 'CONFIRMED',
        ]];
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(trim($query), 'SELECT ')) throw new RuntimeException('SIF fixture write forbidden');
        if (str_contains($query, 'information_schema.tables')) return new CampusMailProbeStmt([['n'=>0]], []);
        if (str_contains($query, 'FROM course_payer_event')) return new CampusMailProbeStmt($this->payerEvent === null ? [] : [$this->payerEvent], [77,'LINK']);
        if (str_contains($query, 'FROM payment_transaction') && !str_contains($query, 'enrollment_fund_movement')) {
            ++$this->receiptReads;
            if (!str_contains($query, "ESTAT = 'CONFIRMED'")) throw new RuntimeException('Unconfirmed funds read');
            return new CampusMailProbeStmt($this->receipts, [77]);
        }
        if ($this->failMovementRead) throw new RuntimeException('Movement read failure');
        if (!str_contains($query, 'FROM enrollment_fund_movement')
            || !str_contains($query, 'LEFT JOIN payment_transaction')
            || !str_starts_with(trim($query), 'SELECT ')) {
            throw new RuntimeException('Unexpected or writing SIF mail link query');
        }
        return new CampusMailProbeStmt($this->funds, [502, 502]);
    }
}

$checks = 0;
$check = static function (bool $ok, string $name) use (&$checks): void {
    if (!$ok) throw new RuntimeException('UC058 CAMPUS/FRAC FAIL: ' . $name);
    ++$checks;
};
$mustFail = static function (callable $f) use ($check): void {
    try { $f(); } catch (InvalidArgumentException) {
        $check(true, 'unsafe URL rejected'); return;
    }
    throw new RuntimeException('Invalid continuation URL accepted');
};

$payload = [
    'source_type' => 'CURS',
    'ds_order' => '202611139999',
    'idpag' => 77,
    'inscription_id' => 502,
    'course_title' => 'Creació de Materials Pedagògics amb Intel·ligència Artificial',
    'mail_details' => ['start_date' => '2026-12-01', 'end_date' => '2026-12-22'],
    'mail_course_hours' => '40',
    'mail_enrollment_state' => '0',
    'payment_datetime' => '2026-11-13 20:48:00',
    'payment_amount' => '20.00',
    'projected_payment' => '20.00',
    'confirmed_amount' => '20.00',
    'contract_total' => '100.00',
    'remaining_after' => '80.00',
    'payment_status' => 'PARTIALLY_PAID',
    'num_visible' => 'A2026/300',
];
$withDate = static function (string $date, string $state = '0') use ($payload): array {
    $value = $payload;
    $value['payment_datetime'] = $date;
    $value['mail_enrollment_state'] = $state;
    return $value;
};
$check(CourseCampusMailPolicy::classify($withDate('2026-11-13 20:48:00'), 7)['state'] === 'BEFORE_START',
    'payment before course starts: original welcome and activation');
$check(CourseCampusMailPolicy::classify($withDate('2026-12-01 00:00:00'), 7)['state'] === 'STARTED_OPEN',
    'day one of course remains in registration window');
$check(CourseCampusMailPolicy::classify($withDate('2026-12-07 18:00:00'), 7)['state'] === 'STARTED_OPEN',
    'last open-registration day matches original strict window');
$check(CourseCampusMailPolicy::classify($withDate('2026-12-08 08:00:00'), 7)['state'] === 'STARTED_CLOSED',
    'closed after seven days, no original prestart promise');
$check(CourseCampusMailPolicy::classify($withDate('2026-12-22 23:59:59'), 30)['state'] === 'STARTED_OPEN',
    'last course day included in interval');
$check(CourseCampusMailPolicy::classify($withDate('2026-12-23 00:00:00'), 30)['state'] === 'FINISHED',
    'day after course end never promises access');
$check(CourseCampusMailPolicy::classify($withDate('2026-12-07 12:00:00'), null)['state'] === 'STARTED_WINDOW_UNKNOWN',
    'missing historic WEB policy is explicit, never assumed open');
$check(CourseCampusMailPolicy::classify($withDate('2026-11-13 20:48:00'), null)['state'] === 'BEFORE_START',
    'prestart access does not require an enrollment-window policy');
$bad = $payload;
$bad['mail_details']['start_date'] = '2026-02-30';
$check(CourseCampusMailPolicy::classify($bad, 7)['state'] === 'UNKNOWN',
    'invalid course dates cannot authorize a campus promise');

$web = new CampusMailProbeWeb([[
    'ID' => 502, 'IDPAG' => 77, 'A_PAGAR' => '100.00',
    'PAGAMENT' => '20.00', 'INSC CURS' => '0',
    'TIPUS_INSC' => 'I', 'TIPUS_DESC' => '0', 'VALID_DESC' => '1', 'FRACCIONAT'=>'1',
]]);
$sif = new CampusMailProbeSif();
$guardChecks = 0;
$issuer = new CoursePaymentContinuationLink(
    static function (PDO $db, int $insc, int $idpag) use (&$guardChecks): void {
        if ($insc !== 502 || $idpag !== 77) {
            throw new RuntimeException('Wrong course payment source');
        }
        ++$guardChecks;
    }
);
$presenter = new CoursePaymentMailPresentation($issuer);
$prepared = $presenter->enrich($sif, $web, $payload, 'development');
$check(($prepared['campus_context']['state'] ?? null) === 'BEFORE_START',
    'true historical WEB.params registration policy applied to signed payment day');
$url = $prepared['payment_continue_url'] ?? null;
$check(is_string($url)
    && str_starts_with($url, 'https://pay-dev.prisma.cat/pagament/#')
    && !str_contains($url, '?idpag=')
    && $guardChecks === 1, 'eligible installment emits verified PAY-DEV fragment URL after SIF source gate');
$token = (string) parse_url($url, PHP_URL_FRAGMENT);
$key = 'mock-strong-web-encryption-key-2026';
$check(str_starts_with($token, 'ct2.')
    && \CourseCheckoutToken::verifyTransitional($token, 'web_dev', $key) === 77,
    'current DEV transitional locator authenticates the exact frozen IDPAG');
$check($sif->receiptReads === 0, 'native funded enrollment does not need a fallback receipt read');

$mail = OriginalPaymentMailTemplate::course($prepared, 'Pere');
$check(str_contains($mail['html'], 'Pendent de pagar')
    && str_contains($mail['html'], '80,00 €')
    && str_contains($mail['html'], '100,00 €')
    && str_contains($mail['html'], '20 % del curs pagat')
    && str_contains($mail['html'], 'Et recordem l’enllaç per fer els')
    && str_contains($mail['html'], 'https://pay-dev.prisma.cat/pagament/#')
    && str_contains($mail['text'], $url),
    'original installment reminder shows pending amount and live verified link');
$check(str_contains($mail['html'], 'Dos dies laborables')
    && str_contains($mail['html'], 'Feu per primera vegada')
    && str_contains($mail['html'], 'Ja havíeu fet algun curs'),
    'before-start message retains full original campus list');
$check(str_contains($mail['html'], 'A2026/300')
    && str_contains($mail['html'], 'Pendent de pagar'),
    'new link does not alter fiscal invoice or frozen balance');
$oldDev = $prepared;
$oldDev['payment_continue_url'] = 'https://pay-dev.prisma.cat/pagament/#ct1.77.' . str_repeat('a',64);
$check(str_contains(OriginalPaymentMailTemplate::course($oldDev, 'Pere')['html'], $oldDev['payment_continue_url']),
    'previous ct1 format remains compatible in DEV for the exact IDPAG');
foreach ([str_replace('pay-dev.', 'pay.', $url), $url . '?other=1'] as $badDevUrl) {
    $badDev = $prepared; $badDev['payment_continue_url'] = $badDevUrl;
    $mustFail(static fn()=>OriginalPaymentMailTemplate::course($badDev, 'Pere'));
}

// A real received partial payment is proven by the existing receipt worker;
// a missing allocation history is not a reason to suppress its invitation.
$historical = new CampusMailProbeSif([], [['TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'20.00']]);
$historyPrepared = $presenter->enrich($historical, $web, $payload, 'development');
$historyUrl = $historyPrepared['payment_continue_url'] ?? null;
$historyMail = OriginalPaymentMailTemplate::course($historyPrepared, 'Pere');
$check(is_string($historyUrl) && $historical->receiptReads === 1
    && str_contains($historyMail['html'], 'Et recordem l’enllaç per fer els')
    && str_contains($historyMail['html'], 'Continuar el pagament amb targeta')
    && str_contains($historyMail['text'], $historyUrl),
    'transitional historical fractional enrollment without SIF allocations retains original link');
$check(!array_key_exists('payment_continue_url', $payload)
    && $historyPrepared['remaining_after'] === $payload['remaining_after'],
    'transient link does not change frozen fiscal/receipt values');
$partialHistory = $web->enrollments;
$partialHistory[0]['PAGAMENT'] = '40.00';
$check($issuer->issue($historical, new CampusMailProbeWeb($partialHistory), $payload, 'development') !== null,
    'partly migrated enrollment may have WEB funds not yet present in receipt history');

// One payable inscription may reuse an IDPAG of cancelled/closed historic
// rows. Ignore only C/X siblings, not the current inscription or unknown states.
$currentEnrollment = $web->enrollments[0];
$cancelledSibling = array_replace($currentEnrollment, [
    'ID'=>501, 'INSC CURS'=>'C', 'PAGAMENT'=>'0.00', 'FRACCIONAT'=>'0',
]);
$excludedSibling = array_replace($cancelledSibling, ['ID'=>503, 'INSC CURS'=>'X']);
foreach ([[$cancelledSibling], [$excludedSibling], [$cancelledSibling, $excludedSibling]] as $siblings) {
    $reused = new CampusMailProbeWeb(array_merge($siblings, [$currentEnrollment]));
    $check($issuer->issue($sif, $reused, $payload, 'development') !== null,
        'funded enrollment ignores only C/X historical siblings');
    $check($issuer->issue($historical, $reused, $payload, 'development') !== null,
        'historical enrollment ignores only C/X historical siblings');
}
foreach (['0', '1', 'M', 'UNKNOWN', '', null] as $state) {
    $competing = array_replace($cancelledSibling, ['INSC CURS'=>$state]);
    $multiple = new CampusMailProbeWeb([$currentEnrollment, $excludedSibling, $competing]);
    $check($issuer->issue($sif, $multiple, $payload, 'development') === null
        && $issuer->issue($historical, $multiple, $payload, 'development') === null,
        'any non-C/X competing or unknown state still blocks the link');
}
foreach (['C', 'X'] as $state) {
    $inactive = new CampusMailProbeWeb([array_replace($currentEnrollment, ['INSC CURS'=>$state])]);
    $check($issuer->issue($sif, $inactive, $payload, 'development') === null,
        'C/X target itself remains ineligible');
}
$twoFractions = array_replace($payload, [
    'payment_amount'=>'1.00', 'confirmed_amount'=>'2.00', 'projected_payment'=>'2.00',
    'contract_total'=>'60.00', 'remaining_after'=>'58.00',
]);
$twoReceipts = new CampusMailProbeSif([], [
    ['TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'1.00'],
    ['TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'1.00'],
]);
$twoFractionWeb = new CampusMailProbeWeb([
    array_replace($cancelledSibling, ['A_PAGAR'=>'60.00']),
    array_replace($currentEnrollment, ['A_PAGAR'=>'60.00', 'PAGAMENT'=>'2.00']),
]);
$twoFractionMail = OriginalPaymentMailTemplate::course(
    $presenter->enrich($twoReceipts, $twoFractionWeb, $twoFractions, 'development'), 'Pere');
$check(str_contains($twoFractionMail['html'], '58,00 €')
    && str_contains($twoFractionMail['html'], 'Continuar el pagament amb targeta'),
    'two one-euro receipts and one C sibling still render the pending 58-euro continuation');

$notFractional = $web->enrollments; $notFractional[0]['FRACCIONAT'] = '0';
$check($issuer->issue($historical, new CampusMailProbeWeb($notFractional), $payload, 'development') === null,
    'missing SIF allocation is not accepted without original fractional authorization');
$check($issuer->issue(new CampusMailProbeSif([], []), $web, $payload, 'development') === null,
    'no confirmed receipt is never an invented historical payment');
$check($issuer->issue(new CampusMailProbeSif([], [['TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'100.00']]), $web, $payload, 'development') === null,
    'fully paid confirmed IDPAG receipts block stale partial WEB even without allocations');
$check($issuer->issue(new CampusMailProbeSif([], [['TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'40.00']]), $web, $payload, 'development') === null,
    'newer receipts exceeding WEB paid amount block stale link without allocations');
$check($issuer->issue(new CampusMailProbeSif([], [['TIPUS_MOVIMENT'=>'REFUND','IMPORT'=>'20.00']]), $web, $payload, 'development') === null,
    'reversed receipt is not a missing-history fallback');
$broken = new CampusMailProbeSif([]); $broken->failMovementRead = true;
$check($issuer->issue($broken, $web, $payload, 'development') === null && $broken->receiptReads === 0,
    'failed enrollment ledger read never authorizes fallback');
putenv('SIF_AEAT_ENABLED=1');
$check($issuer->issue($historical, $web, $payload, 'development') === null,
    'historical fallback is not available in fiscal mode');
putenv('SIF_AEAT_ENABLED=0');
putenv('SIF_FISCAL_QR_ENABLED=1');
$check($issuer->issue($historical, $web, $payload, 'development') === null,
    'historical fallback is disabled with fiscal QR active');
putenv('SIF_FISCAL_QR_ENABLED=0');
$stale = $historyPrepared; $stale['payment_status'] = 'PAID';
$check(!isset($presenter->enrich($historical, $web, $stale, 'development')['payment_continue_url']),
    'previously enriched link is discarded when eligibility changes');

// PROD fixtures: the earlier AES/HMAC locator and new ci3 native format
// both pass real policy and template; no real environment or SMTP is loaded.
putenv('SIF_ENV=production');
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=1');
putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture;dbname=gestio;charset=utf8mb4');
$prodWeb = new CampusMailProbeWeb([$cancelledSibling, $excludedSibling, $currentEnrollment]);
$prodWeb->database = 'gestio';
$prodLegacy = $issuer->issue($historical, $prodWeb, $payload, 'production');
$check(is_string($prodLegacy) && str_starts_with($prodLegacy, 'https://pay.prisma.cat/pagament/#'),
    'PROD historic missing-allocation case supports legacy continuation URL with active revocation gate');
$encoded = rawurldecode((string) parse_url($prodLegacy, PHP_URL_FRAGMENT));
$decoded = base64_decode($encoded, true);
$iv = substr((string) $decoded, 0, 16);
$mac = substr((string) $decoded, 16, 32);
$cipher = substr((string) $decoded, 48);
$check(is_string($decoded) && strlen($decoded) > 48
    && hash_equals($mac, hash_hmac('sha256', $cipher, $key, true))
    && openssl_decrypt($cipher, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv) === '77',
    'PROD original AES/HMAC URL still identifies exact IDPAG');
foreach (['SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED',
    'SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED'] as $name) putenv($name.'=1');
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET=fixture-only-otp-secret-not-production-2027');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=fixture-only-hmac-not-production-2027');
$prodNative = $presenter->enrich($historical, $prodWeb, $payload, 'production');
$nativeUrl = $prodNative['payment_continue_url'] ?? null;
$nativeMail = OriginalPaymentMailTemplate::course($prodNative, 'Pere');
$check(is_string($nativeUrl) && str_starts_with($nativeUrl, 'https://pay.prisma.cat/pagament/#ci3.')
    && \CourseCheckoutToken::verifyInvitation((string) parse_url($nativeUrl, PHP_URL_FRAGMENT)) === 77
    && str_contains($nativeMail['html'], $nativeUrl)
    && str_contains($nativeMail['text'], $nativeUrl),
    'PROD native opaque ci3 continuation can be rendered for unprojected historic enrollment');
$nativeFunded = $presenter->enrich($sif, $prodWeb, $payload, 'production');
$check(isset($nativeFunded['payment_continue_url'])
    && str_contains(OriginalPaymentMailTemplate::course($nativeFunded, 'Pere')['html'], 'Continuar el pagament amb targeta'),
    'same PROD native path renders a new enrolled payment with a funded SIF ledger');
$rotated = new CampusMailProbeSif([]); $rotated->payerEvent = ['operation'=>'ROTATE'];
$check($issuer->issue($rotated, $prodWeb, $payload, 'production') === null,
    'rotated payer invitation never disclosed through old receipt');
foreach ([
    'https://pay.prisma.cat/pagament/#' . \CourseCheckoutToken::issueInvitation(78),
    str_replace('#ci3.', '#cp3.', $nativeUrl),
    str_replace('#ci3.', '#ct2.', $nativeUrl),
    str_replace('pay.prisma.cat', 'pay-dev.prisma.cat', $nativeUrl),
    preg_replace_callback('/#ci3\.(.)/', static fn(array $m): string =>
        '#ci3.' . ($m[1] === 'A' ? 'B' : 'A'), $nativeUrl),
    $nativeUrl . '?other=1',
] as $badNative) {
    $rejected = $prodNative; $rejected['payment_continue_url'] = $badNative;
    $mustFail(static fn()=>OriginalPaymentMailTemplate::course($rejected, 'Pere'));
}
$oldNative = $prodNative;
$oldNative['payment_continue_url'] = 'https://pay.prisma.cat/pagament/#ci2.77.' . str_repeat('a',64);
$check(str_contains(OriginalPaymentMailTemplate::course($oldNative, 'Pere')['html'], $oldNative['payment_continue_url']),
    'previous ci2 format remains compatible with its exact IDPAG');
$oldNative['payment_continue_url'] = str_replace('#ci2.77.', '#ci2.78.', $oldNative['payment_continue_url']);
$mustFail(static fn()=>OriginalPaymentMailTemplate::course($oldNative, 'Pere'));
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=0');
$check($issuer->issue($historical, $prodWeb, $payload, 'production') === null,
    'PROD original revocation gate remains mandatory even with historical fallback');
foreach (['SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED',
    'SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED'] as $name) putenv($name.'=0');
putenv('SIF_ENV=development');

$alreadyPaid = $web->enrollments;
$alreadyPaid[0]['PAGAMENT'] = '100.00';
$settledWeb = new CampusMailProbeWeb($alreadyPaid);
$settled = $presenter->enrich($sif, $settledWeb, $payload, 'development');
$check(!isset($settled['payment_continue_url'])
    && str_contains(OriginalPaymentMailTemplate::course($settled, 'Pere')['html'],
        'Pendent de pagar'),
    'old partial email retains historical balance but never links a fully paid enrollment');

$revoke = new CoursePaymentContinuationLink(
    static function (PDO $db, int $id, int $idpag): void {
        throw new RuntimeException('Source block has revoked the link');
    }
);
$blocked = (new CoursePaymentMailPresentation($revoke))
    ->enrich($sif, $web, $payload, 'development');
$check(!isset($blocked['payment_continue_url']),
    'SIF source-block denial never emits a payment link');
$check($revoke->issue($historical, $web, $payload, 'development') === null,
    'historical fallback also passes through the source-block guard');
$check($issuer->issue($historical, $settledWeb, $payload, 'development') === null,
    'historical fallback never links a fully paid WEB enrollment');
$check($issuer->issue($historical, new CampusMailProbeWeb([$web->enrollments[0], $web->enrollments[0]]), $payload, 'development') === null,
    'historical fallback cannot identify ambiguous IDPAG enrollment');

$ambiguous = new CampusMailProbeWeb([$web->enrollments[0], $web->enrollments[0]]);
$check($issuer->issue($sif, $ambiguous, $payload, 'development') === null,
    'duplicate or ambiguous enrollment never receives bearer URL');

$alreadySettledSif = new CampusMailProbeSif([[
    'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '100.00',
    'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
]]);
$check($issuer->issue($alreadySettledSif, $web, $payload, 'development') === null,
    'late SIF fully settled ledger prevents stale WEB underpaid link');
$progressedSif = new CampusMailProbeSif([[
    'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '40.00',
    'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
]]);
$check($issuer->issue($progressedSif, $web, $payload, 'development') === null,
    'WEB projection behind later SIF funds never advertises stale pay balance');
$reversedSif = new CampusMailProbeSif([[
    'MOVEMENT_TYPE' => 'TRANSFER_OUT', 'IMPORT' => '20.00',
    'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
]]);
$check($issuer->issue($reversedSif, $web, $payload, 'development') === null,
    'transfers and reversals require SIF reconciliation before issuing a mail bearer link');

$invalidState = $web->enrollments;
$invalidState[0]['INSC CURS'] = 'B';
$check($issuer->issue($sif, new CampusMailProbeWeb($invalidState), $payload, 'development') === null,
    'cancelled course enrollment never receives bearer URL');
$expiredOffer = $web->enrollments;
$expiredOffer[0]['TIPUS_DESC'] = '4'; $expiredOffer[0]['VALID_DESC'] = '2';
$check($issuer->issue($sif, new CampusMailProbeWeb($expiredOffer), $payload, 'development') === null,
    'unsupported USOC discounted enrollment not promoted by ordinary link');

$full = $payload;
$full['payment_status'] = 'PAID'; $full['remaining_after'] = '0.00';
$check($issuer->issue($sif, $web, $full, 'development') === null,
    'fully paid outbox never includes continuation link');
$check($issuer->issue($sif, $web, $payload, 'unknown') === null,
    'unrecognized environment cannot create cross-host payment link');

$preprodFlag = getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED');
try {
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=0');
    $check($issuer->issue($sif, $web, $payload, 'preproduction') === null
        && $issuer->issue($sif, $web, $payload, 'production') === null,
        'PRE/PROD legacy payment URLs unavailable before the official source-revocation cutover');
} finally {
    $preprodFlag === false
        ? putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')
        : putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . $preprodFlag);
}

$fallback = CoursePaymentMailPresentation::withoutWeb($payload);
$check(($fallback['campus_context']['state'] ?? null) === 'BEFORE_START'
    && !array_key_exists('payment_continue_url', $fallback),
    'missing optional WEB policy does not suppress a real receipt or invent a bearer URL');


$startedOpen = $withDate('2026-12-05 10:15:00', '0');
$startedOpen['campus_context'] = CourseCampusMailPolicy::classify($startedOpen, 7);
$openMail = OriginalPaymentMailTemplate::course($startedOpen, 'Pere');
$check(str_contains($openMail['html'], 'En menys de 24 hores laborables'),
    'started-open registration and enrollment 0 must include the independent original 24h notice');

$check(str_contains($openMail['html'], 'heu rebut un correu electrònic')
    && str_contains($openMail['html'], '«Els meus cursos»')
    && !str_contains($openMail['html'], 'Dos dies laborables abans'),
    'course started and enrollment open: historic already-sent credentials with no past prestart promise');

$startedClosed = $withDate('2026-12-12 11:30:00', '0');
$startedClosed['campus_context'] = CourseCampusMailPolicy::classify($startedClosed, 7);
$closedMail = OriginalPaymentMailTemplate::course($startedClosed, 'Pere');
$check(str_contains($closedMail['html'], 'En menys de 24 hores laborables')
    && !str_contains($closedMail['html'], 'Dos dies laborables abans'),
    'course started/registration closed with INSC CURS 0 retains original activation expectation');

$finished = $withDate('2026-12-24 12:00:00', '1');
$finished['campus_context'] = CourseCampusMailPolicy::classify($finished, 7);
$finishedMail = OriginalPaymentMailTemplate::course($finished, 'Pere');
$check(str_contains($finishedMail['html'], 'posa’t en contacte')
    && !str_contains($finishedMail['html'], 'Dos dies laborables')
    && !str_contains($finishedMail['html'], '24 hores laborables'),
    'course finished: neutral help rather than impossible future campus access');

$overlap = new CampusMailProbeWeb([], [
    ['VALOR' => '40|7'], ['VALOR' => '40|14'],
]);
$check(CoursePaymentMailPresentation::historicOpenDays(
    $overlap, '40', '2026-11-13 20:48:00'
) === null, 'ambiguous historical registration configuration never guessed');

$missing = new CampusMailProbeWeb([], []);
$check(CoursePaymentMailPresentation::historicOpenDays(
    $missing, '40', '2026-11-13 20:48:00'
) === null, 'missing historical registration configuration never guessed');

$badUrl = $payload;
$badUrl['payment_continue_url'] = 'https://evil.example/checkout/#token';
$mustFail(static fn () => OriginalPaymentMailTemplate::course($badUrl, 'Pere'));

$manifest = json_decode((string) file_get_contents(
    dirname(__DIR__) . '/config/pay-domain-deployment.json'
), true, 512, JSON_THROW_ON_ERROR);
foreach (['CoursePaymentMailPresentation','CourseCampusMailPolicy','CoursePaymentContinuationLink']
    as $class) {
    $check(count(array_filter($manifest['sifFiles'] ?? [], static fn ($p) =>
        $p === 'src/Service/' . $class . '.php')) === 1,
        $class . ' included exactly once in PAY manifest');
}
$worker = (string) file_get_contents(dirname(__DIR__)
    . '/scripts/process-course-notification-outbox.php');
$check(str_contains($worker, 'CoursePaymentMailPresentation')
    && str_contains($worker, '$mailPresenter->enrich(')
    && str_contains($worker, '$preparedUrl !== $recheckedUrl')
    && str_contains($worker, '$mail->addBCC('),
    'canonical worker prepares and reconfirms the link without changing original archive SMTP');

echo "UC058_CAMPUS_FRAC_CONFIRMATION_PASS: {$checks} (NO DB/SMTP)\n";
