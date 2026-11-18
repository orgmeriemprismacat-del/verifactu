<?php
declare(strict_types=1);

// Behavioral PRE/DEV/PROD checks. Synthetic PDO and a captured Mail.php
// delivery callback only: no database connection, SMTP socket or payment.
require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/web/app/inc/PublicContactSubmission.php';
require dirname(__DIR__, 2) . '/web/app/inc/RecipientScopedCheckout.php';
require dirname(__DIR__, 2) . '/web/app/inc/Uc019DeniedWebOfferGuard.php';
require dirname(__DIR__, 2) . '/intranet/app/UC019SecretaryAccess.php';

use Prisma\Sif\Service\CourseLegacyNoticePolicy;
use Prisma\Sif\Service\CoursePaymentLegacySmtpProfile;
use Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile;
use Prisma\Sif\Service\GroupedPaymentAccessOtpService;
use Prisma\Sif\Service\PaymentAccessOtpService;
use Prisma\Sif\Service\RecipientScopedPaymentRuntimePolicy;
use Prisma\Sif\Service\SharedReceiptRuntimePolicy;

final class PreMailDatabase extends PDO
{
    public bool $transaction = false;
    public array $profileTypes = [];
    public function __construct(public string $database) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function getAttribute(int $attribute): mixed { return PDO::ERRMODE_EXCEPTION; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') throw new RuntimeException('Unexpected query');
        return new PreMailStatement($this, true);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT VALOR FROM params')) {
            throw new RuntimeException('Unexpected profile query');
        }
        return new PreMailStatement($this, false);
    }
}
final class PreMailStatement extends PDOStatement
{
    public function __construct(private PreMailDatabase $database, private bool $identity) {}
    public function fetchColumn(int $column = 0): mixed { return $this->database->database; }
    public function execute(?array $params = null): bool
    {
        if (!in_array($params, [['autentificacioPagament'], ['autentificacioSecretaria']], true)) {
            throw new RuntimeException('Unexpected SMTP identity');
        }
        $this->database->profileTypes[] = $params[0];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return [['VALOR' => 'sender@example.test|synthetic-password|PrisMa PRE']];
    }
    public function errorCode(): ?string { return '00000'; }
}

$saved = getenv();
$checks = 0;
$expect = static function (bool $ok, string $case) use (&$checks): void {
    if (!$ok) throw new RuntimeException($case);
    ++$checks;
};
$reject = static function (callable $call, string $case) use ($expect): void {
    try { $call(); }
    catch (Throwable) { $expect(true, $case); return; }
    throw new RuntimeException($case);
};

try {
    putenv('SIF_ENV=preproduction');
    foreach (['SIF_PAYMENT_ACCESS_OTP_ENABLED', 'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
        'SIF_SHARED_RECEIPT_ATOMIC_ENABLED', 'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED',
        'SIF_UC019_SECRETARIA_DEV_ENABLED', 'SIF_REDSYS_COURSE_CUTOVER_ENABLED',
        'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED', 'WEB_CONTACT_FORM_ENABLED'] as $key) {
        putenv($key . '=1');
    }
    putenv('SIF_DEV_SMTP_TEST_RECIPIENT=ignored-invalid-qa');
    putenv('WEB_DEV_SMTP_TEST_RECIPIENT=ignored-invalid-qa');
    putenv('WEB_DEV_SMTP_MODE=mock');
    $_SERVER['HTTP_HOST'] = 'web-pre.prisma.cat';

    $expect(PaymentAccessOtpService::enabled(), 'CURS OTP available in PRE');
    $expect(GroupedPaymentAccessOtpService::enabled(), 'PACK/GRUP OTP available in PRE');
    $expect((new SharedReceiptRuntimePolicy())->enabled(), 'shared settlement PRE flag honored');
    $expect((new RecipientScopedPaymentRuntimePolicy())->enabled(), 'recipient policy PRE flag honored');
    $expect(RecipientScopedCheckout::enabled(), 'WEB and SIF recipient gates agree in PRE');
    UC019SecretaryAccess::assertEnabled();
    Uc019DeniedWebOfferGuard::assertDevSifRoute();
    $expect(true, 'USOC PRE still requires its cutover gates');

    foreach (['sif', 'web', 'intra'] as $channel) {
        $expect(SharedReceiptRuntimePolicy::matchesDatabase($channel . '_pre', $channel), 'correct PRE database');
        foreach ([$channel . '_dev', $channel . '_test', $channel . '_pre_shadow'] as $wrong) {
            $expect(!SharedReceiptRuntimePolicy::matchesDatabase($wrong, $channel), 'cross-environment database rejected');
        }
    }
    $expect(!SharedReceiptRuntimePolicy::matchesDatabase('factures'), 'production fiscal database rejected');
    $sif = new PreMailDatabase('sif_pre');
    $web = new PreMailDatabase('web_pre');
    foreach ([PaymentAccessOtpService::class, GroupedPaymentAccessOtpService::class] as $service) {
        new $service($sif, $web, []);
        foreach (['sif_dev', 'factures'] as $wrong) {
            $reject(fn () => new $service(new PreMailDatabase($wrong), $web, []), 'OTP rejects foreign SIF connection');
        }
        foreach (['web_dev', 'gestio'] as $wrong) {
            $reject(fn () => new $service($sif, new PreMailDatabase($wrong), []), 'OTP rejects foreign WEB connection');
        }
    }
    foreach ([new CoursePaymentLegacySmtpProfile(), new DiscountSecretaryLegacySmtpProfile()] as $profile) {
        $resolved = $profile->resolve($web, 'preproduction');
        $expect($resolved['username'] === 'sender@example.test', 'PRE resolves its own original SMTP profile');
        foreach (['web_dev', 'gestio', 'web_pre_shadow'] as $wrong) {
            $reject(fn () => $profile->resolve(new PreMailDatabase($wrong), 'preproduction'), 'SMTP profile rejects foreign WEB schema');
        }
        $reject(fn () => $profile->resolve($web, 'production'), 'PRE profile cannot enable production');
    }
    $expect($web->profileTypes === ['autentificacioPagament', 'autentificacioSecretaria'], 'payment and secretary SMTP identities preserved');
    $expect(CoursePaymentLegacySmtpProfile::deliveryDestination('preproduction', 'contact@example.test')
        === 'contact@example.test', 'PRE OTP destination is its authorized contact, not the QA setting');
    $reject(fn () => CoursePaymentLegacySmtpProfile::deliveryDestination('preproduction', "contact@example.test\r\nBcc: bad@example.test"), 'OTP rejects recipient injection');
    $reject(fn () => CoursePaymentLegacySmtpProfile::deliveryDestination('production', 'contact@example.test'), 'OTP PRE destination policy does not enable production');

    putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
    $expect(!CourseLegacyNoticePolicy::smtpRecipientPolicyReady(), 'PRE send still requires its explicit runtime authorization');
    putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');
    $expect(CourseLegacyNoticePolicy::smtpRecipientPolicyReady(), 'PRE authorization does not require QA');

    $expect(PublicContactSubmission::available(), 'contact form PRE accepts its own host without QA');
    $data = ['name'=>'Visitant Prova', 'email'=>'visitor@example.test',
        'telf'=>'123456789', 'message'=>'Consulta <script>escaped</script>'];
    $captured = [];
    $delivery = static function (string $to, string $subject, string $html, string $headers) use (&$captured): bool {
        $captured[] = compact('to', 'subject', 'html', 'headers');
        return true;
    };
    $expect(PublicContactSubmission::dispatch($data, $delivery) === 'TRANSPORT_ACCEPTED', 'PRE capture uses actual delivery path');
    $expect(count($captured) === 2, 'one confirmation and one internal message');
    $expect($captured[0]['to'] === 'visitor@example.test', 'PRE confirmation goes to visitor');
    $expect($captured[1]['to'] === 'secretaria@prisma.cat', 'PRE internal notice goes to Secretariat');
    $expect(str_contains($captured[0]['headers'], 'Reply-To: secretaria@prisma.cat'), 'PRE confirmation Reply-To preserved');
    $expect(str_contains($captured[1]['headers'], 'Reply-To: visitor@example.test'), 'PRE internal Reply-To preserved');
    foreach ($captured as $message) {
        $expect(!str_contains($message['headers'], 'ignored-invalid-qa'), 'QA never leaks into PRE headers');
        $expect(!str_contains($message['html'], 'Prova WEB-DEV'), 'PRE does not claim QA redirection');
        $expect(!str_contains($message['html'], '<script>'), 'PRE retains HTML escaping');
    }
    require_once dirname(__DIR__, 2) . '/intranet/app/IntranetIdentityEnvironment.php';
    $pins = parse_ini_file(dirname(__DIR__, 2) . '/intranet/config/preproduction.runtime.example.ini', false, INI_SCANNER_RAW);
    $expect($pins['SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256']
        === IntranetIdentityEnvironment::sourceDigest(), 'PRE identity template pins the reviewed source bytes');
    $private = tempnam(sys_get_temp_dir(), 'pre-intra-config-');
    $template = (string)file_get_contents(dirname(__DIR__, 2) . '/intranet/config/preproduction.runtime.example.ini');
    $template = str_replace(['<pre-web-mysql-host>','<pre-intra-mysql-host>',
        '<pre-web-reader>','<pre-intra-reader>',
        '<independent-pre-web-reader-password>','<independent-pre-intra-reader-password>'],
        ['web-db.example.test','intra-db.example.test','web-reader','intra-reader',
            'synthetic-web-password','synthetic-intra-password'], $template);
    file_put_contents($private, $template); chmod($private,0600);
    try {
        $expect(IntranetRuntimeEnvironment::load($private), 'PRE private INTRANET loader accepts prepared identity keys');
        $expect(IntranetIdentityEnvironment::configuration('SIF_LEGACY_DB')['database'] === 'web_pre', 'INTRANET PRE reads WEB PRE');
        $expect(IntranetIdentityEnvironment::configuration('SIF_LEGACY_INTRANET_DB')['database'] === 'intra_pre', 'INTRANET PRE uses its own identity database');
        $dsn = getenv('SIF_LEGACY_DB_DSN');
        putenv('SIF_LEGACY_DB_DSN=mysql:host=web-db.example.test;dbname=gestio;charset=utf8mb4');
        $reject(fn () => IntranetIdentityEnvironment::configuration('SIF_LEGACY_DB'), 'PRE identity rejects production WEB schema');
        putenv('SIF_LEGACY_DB_DSN=' . $dsn);
    } finally { unlink($private); }
    $_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
    $expect(!PublicContactSubmission::available(), 'PRE form rejects DEV host');

    putenv('SIF_ENV=development');
    $expect(!CourseLegacyNoticePolicy::smtpRecipientPolicyReady(), 'DEV never uses the PRE mail exception');
    putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
    putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
    putenv('WEB_DEV_SMTP_MODE=redirect');
    $expect(CourseLegacyNoticePolicy::smtpRecipientPolicyReady(), 'DEV continues to require matching QA policy');
    $expect(CoursePaymentLegacySmtpProfile::deliveryDestination('development', 'contact@example.test')
        === 'qa@example.test', 'DEV OTP destination remains QA');
    $captured = [];
    $expect(PublicContactSubmission::dispatch($data, $delivery) === 'TEST_TRANSPORT_ACCEPTED', 'DEV retains redirected transport');
    $expect(array_column($captured, 'to') === ['qa@example.test', 'qa@example.test'], 'DEV recipients remain QA');

    putenv('SIF_ENV=production');
    $expect(!PaymentAccessOtpService::enabled() && !GroupedPaymentAccessOtpService::enabled(), 'PRE support does not enable production OTP');
    $expect(!(new SharedReceiptRuntimePolicy())->enabled() && !RecipientScopedCheckout::enabled(), 'PRE support does not enable production settlement');
    $expect(!PublicContactSubmission::available(), 'PRE support does not enable production contact form');
    $reject(fn () => UC019SecretaryAccess::assertEnabled(), 'USOC production remains gated');
    echo "PRE_RUNTIME_MAIL_OK {$checks} checks; synthetic PDO and captured delivery only\n";
} finally {
    foreach (array_keys(getenv()) as $key) {
        if (preg_match('/^(?:SIF_|WEB_)/', $key) && !array_key_exists($key, $saved)) putenv($key);
    }
    foreach ($saved as $key => $value) {
        if (preg_match('/^(?:SIF_|WEB_)/', $key)) putenv($key . '=' . $value);
    }
}
