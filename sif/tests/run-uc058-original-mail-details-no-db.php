<?php

declare(strict_types=1);

/**
 * UC-058: preserve the original academic email content from immutable
 * PAY/SIF checkout snapshots. Pure PHPUnit-free regression, no DB/SMTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower((string) getenv('SIF_ENV')), ['preproduction', 'production'], true)) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

// Only DEV has an approved WEB catalogue host for this no-network fixture.
putenv('SIF_ENV=development');

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\OriginalPaymentMailSnapshot;
use Prisma\Sif\Service\OriginalPaymentMailTemplate;
use Prisma\Sif\Service\GroupPaymentNotificationService;

final class MailDetailsFakePdo extends PDO
{
    public function __construct(public ?array $row) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM notification_outbox')
            || !str_contains($query, 'WHERE IDEMPOTENCY_KEY = ?')) {
            throw new RuntimeException('Unexpected mail snapshot query');
        }
        return new MailDetailsFakeStatement($this->row);
    }
}

final class MailDetailsFakeStatement extends PDOStatement
{
    public function __construct(private ?array $row) {}
    public function execute(?array $params = null): bool { return $params === ['TEST|MAIL|001']; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->row === null ? [] : [$this->row];
    }
    public function errorCode(): ?string { return '00000'; }
}

$checks = 0;
$check = static function (bool $condition, string $reason) use (&$checks): void {
    if (!$condition) throw new RuntimeException('Original payment academic mail failed: ' . $reason);
    ++$checks;
};
$mustReject = static function (callable $action) use ($check): void {
    try { $action(); }
    catch (InvalidArgumentException) { $check(true, 'malformed frozen details denied'); return; }
    throw new RuntimeException('Invalid frozen academic details were rendered');
};

$courseDetails = OriginalPaymentMailSnapshot::course([
    'NOM_CURS' => 'Didàctica inclusiva', 'DATAI' => '2026-11-02',
    'DATAF' => '2027-02-14 00:00:00',
]);
$check($courseDetails === [
    'start_date' => '2026-11-02', 'end_date' => '2027-02-14',
], 'ISO course date freeze from confirmed checkout');
$check(OriginalPaymentMailSnapshot::course([
    'DATAI' => '2026-02-30', 'DATAF' => '2026-04-15',
]) === [], 'impossible date not claimed as a real academic edition');

$courseMail = OriginalPaymentMailTemplate::course([
    'source_type' => 'CURS',
    'course_title' => 'Didàctica inclusiva',
    'ds_order' => '202600000001',
    'payment_amount' => '50.00',
    'num_visible' => 'A2026/002930',
    'payment_status' => 'PAID',
    'mail_details' => $courseDetails,
], 'Marta');
$check(str_contains($courseMail['html'], '2 de novembre del 2026')
    && str_contains($courseMail['html'], '14 de febrer del 2027')
    && str_contains($courseMail['html'], 'Benvolgut/da Marta')
    && str_contains($courseMail['text'], 'A2026/002930'),
    'CURS title, exact start/end dates, buyer name and fiscal reference');

$packDetails = OriginalPaymentMailSnapshot::pack([
    ['course' => ['NOM_CURS' => 'Neuroeducació', 'DATAI' => '2026-11-02', 'DATAF' => '2026-12-20']],
    ['course' => ['NOM_CURS' => 'Altes capacitats', 'DATAI' => '2027-01-10', 'DATAF' => '2027-03-15']],
]);
$check(count($packDetails['courses'] ?? []) === 2
    && $packDetails['courses'][0]['title'] === 'Neuroeducació'
    && $packDetails['courses'][1]['end_date'] === '2027-03-15',
    'PACK freezes all item courses and their edition dates');
$richPackItems = [
    ['course' => [
        'NOM_CURS' => 'Neuroeducació', 'DATAI' => '2026-11-02',
        'DATAF' => '2026-12-20', 'HORES' => 30,
        'COURSE_URL_PATH' => '/formacio/neuroeducacio/',
    ], 'inscription' => ['INSC CURS' => '0']],
    ['course' => [
        'NOM_CURS' => 'Altes capacitats', 'DATAI' => '2027-01-10',
        'DATAF' => '2027-03-15', 'HORES' => 30,
        'COURSE_URL_PATH' => '/formacio/altes-capacitats/',
    ], 'inscription' => ['INSC CURS' => '0']],
];
$richPack = OriginalPaymentMailSnapshot::packPresentation($richPackItems);
$check(OriginalPaymentMailSnapshot::pack($richPackItems) === $packDetails
    && OriginalPaymentMailSnapshot::samePackAcademicScope($packDetails, $richPack)
    && ($richPack['courses'][0]['hours'] ?? null) === '30'
    && ($richPack['courses'][0]['course_path'] ?? null) === '/formacio/neuroeducacio/'
    && ($richPack['courses'][0]['enrollment_state'] ?? null) === '0',
    'PACK presentation adds signed hours/link/state without mutating immutable outbox shape');
$unsafePack = OriginalPaymentMailSnapshot::packPresentation([
    ['course' => [
        'NOM_CURS' => 'Seguretat', 'DATAI' => '2026-12-01',
        'DATAF' => '2026-12-20', 'HORES' => '30',
        'COURSE_URL_PATH' => 'javascript:alert(1)',
    ]],
]);
$check(!isset($unsafePack['courses'][0]['course_path']),
    'PACK presentation rejects a nonlocal course link');
$check(!OriginalPaymentMailSnapshot::samePackAcademicScope(
    $packDetails, ['courses' => [
        ['title' => 'Altre curs', 'start_date' => '2026-11-02',
            'end_date' => '2026-12-20'],
        $richPack['courses'][1],
    ]]
), 'PACK refuses mismatched persisted editions during in-memory enrichment');

$packMail = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack psicopedagògic',
    'ds_order' => '202600000002',
    'mail_details' => $richPack,
], 'Júlia', '125.00', ['A2026/10']);
$check(str_contains($packMail['html'], 'Neuroeducació')
    && str_contains($packMail['html'], 'https://web-dev.prisma.cat/formacio/neuroeducacio/')
    && str_contains($packMail['html'], '30 hores de durada')
    && str_contains($packMail['html'], 'color:#496baa')
    && str_contains($packMail['html'], 'Altes capacitats')
    && str_contains($packMail['html'], '20 de desembre del 2026')
    && str_contains($packMail['html'], '10 de gener del 2027')
    && str_contains($packMail['html'], 'Benvolgut/da Júlia')
    && str_contains($packMail['text'], '202600000002'),
    'PACK reproduces course list, start/end, buyer name and order');
$check(OriginalPaymentMailSnapshot::pack([
    ['course' => ['NOM_CURS' => 'A', 'DATAI' => '2026-12-01', 'DATAF' => '2026-12-05']],
    ['course' => []],
]) === [], 'PACK never claims a partial list is the whole pack');

$startedPack = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack iniciat', 'ds_order' => '202600000120',
    'payment_datetime' => '2026-11-17 09:49:00',
    'mail_contact_name' => 'Carme', 'mail_invoice_attached' => true,
    'mail_details' => ['courses' => [
        ['title' => 'Curs començat', 'start_date' => '2026-11-02',
         'end_date' => '2026-12-20', 'hours' => '30',
         'enrollment_state' => '0'],
    ]],
], '', '135.00', ['A2026/2928']);
$check(str_contains($startedPack['html'], 'Benvolgut/da Carme')
    && str_contains($startedPack['html'], 'heu rebut un correu')
    && str_contains($startedPack['html'], 'En menys de 24 hores laborables')
    && !str_contains($startedPack['html'], 'Dos dies laborables abans')
    && str_contains($startedPack['html'], 'T’adjuntem la factura corresponent')
    && strpos($startedPack['html'], 'Resultat') < strpos($startedPack['html'], 'Data i hora'),
    'PACK started first course restores 24h access and singular invoice attachment');
$futurePack = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack futur', 'ds_order' => '202600000121',
    'payment_datetime' => '2026-11-17 09:49:00',
    'mail_details' => ['courses' => [
        ['title' => 'Curs futur', 'start_date' => '2026-12-01',
         'end_date' => '2027-01-12', 'hours' => '30',
         'enrollment_state' => '0'],
    ]],
], 'Carme', '135.00', []);
$check(str_contains($futurePack['html'], 'rebreu un correu')
    && str_contains($futurePack['html'], 'Dos dies laborables abans')
    && !str_contains($futurePack['html'], 'En menys de 24 hores laborables'),
    'PACK future first course uses future credentials and reading access');
$multipleInvoices = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack multifracció', 'ds_order' => '202600000122',
    'payment_datetime' => '2026-11-17 09:49:00',
    'mail_invoice_attached' => true,
    'mail_details' => ['courses' => [
        ['title' => 'Curs', 'start_date' => '2026-12-01', 'end_date' => '2027-01-12'],
    ]],
], 'Carme', '135.00', ['A2026/2928','A2026/2929']);
$check(str_contains($multipleInvoices['html'], 'T’adjuntem les factures corresponents')
    && !str_contains($multipleInvoices['html'], 'T’adjuntem la factura corresponent'),
    'PACK multiple verified invoices retain plural wording');
$noPdfClaim = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack sense PDF', 'ds_order' => '202600000123',
    'mail_invoice_attached' => false,
], 'Carme', '135.00', ['A2026/2928']);
$check(!str_contains($noPdfClaim['html'], 'T’adjuntem')
    && str_contains($noPdfClaim['html'], 'La factura relacionada'),
    'PACK never claims a missing PDF is attached');

$unknownFirstCourse = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack incomplet', 'ds_order' => '202600000124',
    'payment_datetime' => '2026-11-17 09:49:00',
    'mail_details' => ['courses' => [
        ['title' => 'Curs sense calendari', 'enrollment_state' => '0'],
        ['title' => 'Curs amb calendari', 'start_date' => '2026-12-01',
         'end_date' => '2027-01-12', 'enrollment_state' => '0'],
    ]],
], 'Carme', '135.00', []);
$check(!str_contains($unknownFirstCourse['html'], 'En menys de 24 hores laborables')
    && !str_contains($unknownFirstCourse['html'], 'Dos dies laborables abans'),
    'PACK does not invent access from an incomplete first-course calendar');

putenv('SIF_ENV=test');
$noTestHost = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack test', 'ds_order' => '202600000125',
    'mail_details' => ['courses' => [
        ['title' => 'Curs test', 'start_date' => '2026-12-01',
         'end_date' => '2027-01-12', 'course_path' => '/formacio/neuroeducacio/'],
    ]],
], 'Carme', '135.00', []);
putenv('SIF_ENV=development');
$check(!str_contains($noTestHost['html'], 'href="https://www.prisma.cat/formacio/')
    && !str_contains($noTestHost['html'], 'href="https://web-dev.prisma.cat/formacio/'),
    'PACK does not link a TEST notification to a different WEB environment');

$groupItems = [
    ['course' => ['NOM_CURS' => 'Aprenentatge cooperatiu',
        'DATAI' => '2027-02-01', 'DATAF' => '2027-03-01']],
    ['course' => ['NOM_CURS' => 'Aprenentatge cooperatiu',
        'DATAI' => '2027-02-01', 'DATAF' => '2027-03-01']],
];
$groupDetails = OriginalPaymentMailSnapshot::group($groupItems);
$check(($groupDetails['course_title'] ?? '') === 'Aprenentatge cooperatiu'
    && $groupDetails['end_date'] === '2027-03-01',
    'GRUP freezes only common course edition across members');
// Real GROUP producer: the additional academic text must be part of the
// immutable receipt-only payload without including participant identities.
$groupSnapshot = [
    'payment' => ['idpag' => 880],
    'responsible' => ['CORREU' => 'responsable@example.invalid'],
    'items' => [
        ['inscription' => ['ID' => 15], 'course' => $groupItems[0]['course']],
        ['inscription' => ['ID' => 16], 'course' => $groupItems[1]['course']],
    ],
];
$groupSnapshot['confirmed_group_scope'] = [
    'idpag' => 880, 'inscription_ids' => [15, 16],
];
$paymentId = '11111111-1111-4111-8111-111111111111';
$invoiceId = '22222222-2222-4222-8222-222222222222';
$notice = GroupPaymentNotificationService::buildMessage(
    '202600000007', $groupSnapshot,
    ['uuid_payment' => $paymentId, 'invoice_allocations' => [
        ['uuid_factura' => $invoiceId, 'amount' => '75.00'],
    ]],
    ['UUID_PAYMENT' => $paymentId, 'DS_ORDER' => '202600000007',
        'IDPAG' => 880, 'ESTAT' => 'CONFIRMED',
        'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '75.00'],
    [$invoiceId => ['NUM_VISIBLE' => 'A2026/002938', 'ESTAT_FACTURA' => 'ISSUED']]
);
$check(($notice['payload']['mail_details'] ?? null) === $groupDetails
    && $notice['recipient_type'] === 'RESPONSABLE_GRUP'
    && $notice['uuid_factura'] === null
    && !isset($notice['payload']['participant_names']),
    'real GROUP producer freezes course name/dates but retains receipt-only privacy');

$groupMail = OriginalPaymentMailTemplate::group([
    'ds_order' => '202600000003',
    'receipt_amount' => '75.00',
    'mail_details' => $groupDetails,
    'invoice_allocations' => [
        ['num_visible' => 'NEVER-LEAK-PARTICIPANT-INVOICE'],
    ],
], 'Núria');
$check(str_contains($groupMail['subject'], 'Aprenentatge cooperatiu')
    && str_contains($groupMail['html'], 'Benvolgut/da Núria')
    && str_contains($groupMail['html'], '1 de febrer del 2027')
    && str_contains($groupMail['text'], '75.00 EUR')
    && !str_contains($groupMail['html'], 'NEVER-LEAK-PARTICIPANT-INVOICE')
    && !str_contains($groupMail['text'], 'NEVER-LEAK-PARTICIPANT-INVOICE'),
    'GRUP original subject, named responsible and no participant invoice disclosure');
$changed = $groupItems;
$changed[1]['course']['NOM_CURS'] = 'Un altre curs';
$check(OriginalPaymentMailSnapshot::group($changed) === [],
    'GRUP never labels a mixed course receipt as one edition');

$historic = OriginalPaymentMailTemplate::group([
    'ds_order' => '202600000004',
    'receipt_amount' => '70.00',
], '');
$check($historic['subject'] === 'Confirmació matrícula grup | 202600000004'
    && !str_contains($historic['html'], 'de febrer de 2027'),
    'pre-existing notifications render without fabricated new dates');
$mustReject(static fn () => OriginalPaymentMailTemplate::group([
    'ds_order' => '202600000005', 'receipt_amount' => '70.00',
    'mail_details' => ['course_title' => 'Curs',
        'start_date' => '2027-02-30', 'end_date' => '2027-03-15'],
], 'Responsable'));

$unsafe = OriginalPaymentMailTemplate::pack([
    'pack_title' => 'Pack segur', 'ds_order' => '202600000006',
    'mail_details' => ['courses' => [['title' => '<img src=x onerror=alert(1)>']]],
], '', '50.00', []);
$check(!str_contains($unsafe['html'], '<img src=x')
    && str_contains($unsafe['html'], '&lt;img src=x'),
    'frozen pack course titles are HTML escaped');

$repo = new NotificationOutboxRepository(new UuidGenerator());
$message = [
    'idempotency_key' => 'TEST|MAIL|001',
    'payload' => ['ds_order' => '202600000001', 'mail_details' => $courseDetails],
];
$legacy = new MailDetailsFakePdo([
    'PAYLOAD_JSON' => json_encode(['ds_order' => '202600000001'], JSON_THROW_ON_ERROR),
]);
$result = OriginalPaymentMailSnapshot::preserveLegacyPayload($legacy, $repo, $message);
$check(!array_key_exists('mail_details', $result['payload'])
    && array_key_exists('mail_details', $message['payload']),
    'legacy outbox replay retains its pre-upgrade immutable payload shape');
$new = new MailDetailsFakePdo([
    'PAYLOAD_JSON' => json_encode($message['payload'], JSON_THROW_ON_ERROR),
]);
$check(OriginalPaymentMailSnapshot::preserveLegacyPayload($new, $repo, $message) === $message,
    'new outbox replay preserves its frozen academic details');
$check(OriginalPaymentMailSnapshot::preserveLegacyPayload(
    new MailDetailsFakePdo(null), $repo, $message
) === $message, 'first successful enqueue includes new frozen academic details');

$root = dirname(__DIR__);
$source = static fn (string $relative): string =>
    (string) file_get_contents($root . '/' . $relative);
$courseProducer = $source('src/Service/CoursePaymentNotificationService.php');
$packProducer = $source('src/Service/PackPaymentNotificationService.php');
$groupProducer = $source('src/Service/GroupPaymentNotificationService.php');
$composer = $source('src/Service/NotificationMailComposer.php');
$transport = $source('src/Service/NotificationPhpMailerTransport.php');
$courseWorker = $source('scripts/process-course-notification-outbox.php');
$check(str_contains($courseProducer, 'OriginalPaymentMailSnapshot::course')
    && str_contains($packProducer, 'OriginalPaymentMailSnapshot::pack')
    && str_contains($groupProducer, 'OriginalPaymentMailSnapshot::group')
    && str_contains($packProducer, 'preserveLegacyPayload')
    && str_contains($groupProducer, 'preserveLegacyPayload'),
    'all three producers freeze verified academic data with replay protection');
$check(str_contains($composer, 'SELECT CORREU, IDPAG, NOM FROM inscripcions')
    && str_contains($composer, 'SELECT CORREU, NOM FROM respGrups')
    && str_contains($composer, 'OriginalPaymentMailTemplate::group($payload, $recipientName)')
    && str_contains($composer, '$payload, $recipientName, (string) $payment'),
    'PACK and GRUP get personalized name only from verified WEB contact');
$check(str_contains($courseWorker, "if (\$deliveryEnv === 'development')")
    && str_contains($courseWorker, '$mail->addAddress($devRecipient')
    && str_contains($transport, "=== 'development'")
    && str_contains($transport, "['dev_test_recipient']"),
    'SIF DEV always redirects main payment recipient to QA, not direct payer');
$manifest = json_decode($source('config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$check(count(array_filter($manifest['sifFiles'] ?? [], static fn ($path): bool =>
    $path === 'src/Service/OriginalPaymentMailSnapshot.php')) === 1,
    'new helper included exactly once in PAY deployment manifest');

echo "UC058_ORIGINAL_ACADEMIC_MAIL_DETAILS_PASS: {$checks} (NO DB/SMTP)\n";
