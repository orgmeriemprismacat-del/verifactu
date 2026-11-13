<?php

declare(strict_types=1);

/**
 * UC-058 original-style payment email presentation, no DB/SMTP/HTTP.
 * Invoice attachment, AEAT and payment checks remain in the existing workers.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PrismaPaymentEmailTemplate as Template;

$checks = 0;
$ok = static function (bool $condition, string $description) use (&$checks): void {
    if (!$condition) {
        throw new \RuntimeException('FAIL: ' . $description);
    }
    ++$checks;
};

$course = Template::compose(
    'Marta <script>alert(1)</script>',
    'Hem rebut correctament el pagament de la matrícula del curs ',
    'Neuroeducació <img src=x onerror=alert(1)>',
    ' que es realitza del dia 01/11/2026 al dia 30/11/2026.',
    [
        'N. de comanda' => '123456789012',
        'Concepte' => 'Neuroeducació',
        'Correu electrònic' => 'fiscal@example.test',
        'Import' => Template::euros('45.50'),
        'Resultat' => 'Acceptat',
        'Factura' => 'A2026/000123',
    ],
    ['Adjunt trobaràs la factura A2026/000123 en PDF.'],
    true
);
$ok(str_contains($course['html'], 'background-color:#e8ecf5')
    && str_contains($course['html'], 'border:1px solid #D7DEEE')
    && str_contains($course['html'], '#496baa'),
    'original blue payment box and brand colour retained');
$ok(str_contains($course['html'], 'Benvolgut/da Marta')
    && str_contains($course['html'], 'Departament de Formació')
    && str_contains($course['html'], 'www.prisma.cat'),
    'original greeting and corporate signature restored');
$ok(str_contains($course['html'], '&lt;script&gt;')
    && str_contains($course['html'], '&lt;img src=x onerror=alert(1)&gt;')
    && !str_contains($course['html'], '<script>')
    && !str_contains($course['html'], '<img src=x'),
    'all user/content fields escaped in HTML');
$ok(str_contains($course['html'], 'A2026/000123')
    && str_contains($course['html'], '45,50 €')
    && str_contains($course['html'], 'fiscal@example.test'),
    'frozen fiscal payment data is readable');
$ok(str_contains($course['html'], 'campus.prisma.cat/login/forgot_password.php')
    && str_contains($course['text'], 'A2026/000123')
    && str_contains($course['text'], '123456789012'),
    'campus guidance and plain-text receipt are present');

$group = Template::compose(
    '',
    'Hem rebut correctament el pagament de la inscripció de ',
    'grup',
    '.',
    ['N. de comanda' => '123456789013', 'Import' => '100,00 €'],
    ['Les factures individuals només es faciliten pels canals autoritzats.'],
    false
);
$ok(str_contains($group['html'], 'Benvolgut/da,')
    && !str_contains($group['html'], 'campus.prisma.cat'),
    'group receipt has generic greeting and no academic instructions');
$ok(!str_contains($group['html'], 'A2026/000123')
    && !str_contains($group['html'], 'fiscal@example.test'),
    'group does not inherit another recipient or invoice');
$ok(Template::validDate('2026-11-13') === '13/11/2026'
    && Template::validDate('2026-02-29') === null
    && Template::validDate('not-a-date') === null,
    'only valid frozen course dates are displayed');
$ok(Template::euros('0.00') === '0,00 €'
    && Template::euros('100') === '100,00 €',
    'canonical decimal presentation preserved');
try {
    Template::euros('1e10');
    throw new \RuntimeException('Scientific notation was accepted');
} catch (\InvalidArgumentException) {
    $ok(true, 'noncanonical money rejected');
}
$subject = Template::courseSubject("Curs\r\nB", '123456789012');
$ok($subject === 'Confirmació matrícula Curs B | 123456789012',
    'original-style subject is safe for SMTP headers');

$courseWorker = (string) file_get_contents(dirname(__DIR__) . '/scripts/process-course-notification-outbox.php');
$packComposer = (string) file_get_contents(dirname(__DIR__) . '/src/Service/NotificationMailComposer.php');
$scopedComposer = (string) file_get_contents(dirname(__DIR__) . '/src/Service/RecipientScopedReceiptMailComposer.php');
$producer = (string) file_get_contents(dirname(__DIR__) . '/src/Service/CoursePaymentNotificationService.php');
$ok(str_contains($courseWorker, 'PrismaPaymentEmailTemplate::compose(')
    && str_contains($courseWorker, 'CoursePaymentFiscalMailAttachment')
    && str_contains($courseWorker, 'assertConfirmedCourseReceipt('),
    'course presentation is wired after existing bank and fiscal checks');
$ok(str_contains($packComposer, 'PrismaPaymentEmailTemplate::compose(')
    && str_contains($packComposer, 'GROUP_RECEIPT_CONFIRMED')
    && str_contains($packComposer, 'GroupReceiptMailPolicy'),
    'pack/group use original-style presentation without removing payment guards');
$ok(str_contains($scopedComposer, 'PrismaPaymentEmailTemplate::compose(')
    && str_contains($scopedComposer, 'RecipientScopedReceiptEvidence')
    && str_contains($scopedComposer, 'PrivateDocumentStore'),
    'recipient-scoped mail retains verified fiscal document ownership');
$ok(str_contains($producer, "['course_start_date']")
    && str_contains($producer, 'array_key_exists($dateKey, $storedPayload)'),
    'new frozen dates are optional and existing outbox replays remain unchanged');

$manifest = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$ok(is_array($manifest)
    && in_array('src/Service/PrismaPaymentEmailTemplate.php', $manifest['sifFiles'] ?? [], true),
    'new mail template included in PAY release manifest');

echo "UC058 original payment confirmation presentation: {$checks} PASS; no DB/SMTP\n";
