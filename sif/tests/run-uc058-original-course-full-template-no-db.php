<?php

declare(strict_types=1);

/**
 * UC-058 regression: original course confirmation from signed immutable PAY
 * snapshots + verified Redsys payment date, while keeping fiscal PDF number.
 * All PDO objects are in-memory read-only doubles; no MySQL, SMTP or HTTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['production','preproduction'], true)) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CoursePaymentMailEvidence;
use Prisma\Sif\Service\OriginalPaymentMailTemplate;
use Prisma\Sif\Exception\SifException;

final class OriginalCourseMailProbeStatement extends PDOStatement
{
    public function __construct(private array $rows, private array $expectedParams) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== $this->expectedParams) {
            throw new RuntimeException('Unapproved original mail source lookup');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->rows[0] ?? false;
    }
    public function errorCode(): ?string { return '00000'; }
}
final class OriginalCourseMailProbePdo extends PDO
{
    public int $reads = 0;
    public function __construct(private array $rows, private string $order, private string $uuid) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->reads;
        if (str_contains($query, 'FROM redsys_payment_intent')) {
            return new OriginalCourseMailProbeStatement(
                $this->rows['intent'] ?? [], [$this->order]
            );
        }
        if (str_contains($query, 'FROM payment_transaction')) {
            return new OriginalCourseMailProbeStatement(
                $this->rows['charge'] ?? [], [$this->uuid]
            );
        }
        if (str_contains($query, 'FROM redsys_notifications')) {
            return new OriginalCourseMailProbeStatement(
                $this->rows['notification'] ?? [], [$this->order, $this->order]
            );
        }
        throw new RuntimeException('Original course mail MUST ONLY READ verified SIF tables');
    }
}
$checks = 0;
$check = static function (bool $correct, string $message) use (&$checks): void {
    if (!$correct) throw new RuntimeException('UC058 ORIGINAL COURSE MAIL: ' . $message);
    ++$checks;
};
$mustReject = static function (callable $action) use (&$checks): void {
    try { $action(); }
    catch (SifException) { ++$checks; return; }
    throw new RuntimeException('Unverified payment facts unexpectedly reached mail renderer');
};
$dsOrder = '202611139999';
$uuid = '11111111-1111-4111-8111-111111111111';
$idpag = 991;
$inscriptionId = 808;
$email = 'pagador@example.test';
$title = 'Creació de Materials Pedagògics amb Intel·ligència Artificial';

$intentSnapshot = [
    'inscription' => ['ID' => $inscriptionId, 'IDPAG' => $idpag],
    'payment' => ['idpag' => $idpag],
    'course' => [
        'NOM_CURS' => $title,
        'DATAI' => '2026-12-01',
        'DATAF' => '2026-12-22',
    ],
    'confirmed_billing' => ['name' => 'Maria', 'email' => $email, 'nif' => 'B12345678'],
    'declared_payer' => [
        'name' => 'Maria', 'document' => '00000000T',
        'source' => 'PAY_CHECKOUT_DECLARED',
    ],
];
$bankFields = [
    'Ds_Order' => $dsOrder,
    'Ds_Date' => '13/11/2026',
    'Ds_Hour' => '20:48',
];
$encoded = base64_encode(json_encode($bankFields, JSON_THROW_ON_ERROR));
$rows = [
    'intent' => [[
        'IDPAG' => $idpag,
        'SOURCE_TYPE' => 'CURS',
        'SOURCE_ID' => $inscriptionId,
        'SNAPSHOT_JSON' => json_encode($intentSnapshot, JSON_THROW_ON_ERROR),
    ]],
    'charge' => [[
        'UUID_PAYMENT' => $uuid, 'DS_ORDER' => $dsOrder,
        'IDPAG' => $idpag, 'TIPUS_MOVIMENT' => 'CHARGE',
        'METODE' => 'REDSYS', 'ESTAT' => 'CONFIRMED',
        'IMPORT' => '79.00', 'DATA_MOVIMENT' => '2026-11-13 20:48:00',
    ]],
    'notification' => [[
        'DS_ORDER' => $dsOrder, 'IDPAG' => $idpag,
        'STATUS' => 'VALIDATED', 'SIGNATURE_VALID' => 1,
        'RAW_PAYLOAD_JSON' => json_encode(
            ['redsys' => ['merchant_parameters' => $encoded]], JSON_THROW_ON_ERROR
        ),
        'PAYLOAD_HASH' => hash('sha256', $encoded),
    ]],
];
$outbox = ['UUID_PAYMENT' => $uuid, 'CORRELATION_ID' => 'REDSYS|' . $dsOrder];
$payload = [
    'source_type' => 'CURS',
    'ds_order' => $dsOrder,
    'idpag' => $idpag,
    'inscription_id' => $inscriptionId,
    'course_title' => $title,
    'payment_amount' => '79.00',
    'confirmed_amount' => '79.00',
    'projected_payment' => '79.00',
    'contract_total' => '79.00',
    'remaining_after' => '0.00',
    'payment_status' => 'PAID',
    'num_visible' => 'A2026/002930',
    // Historical PENDING outbox: the earlier renderer omitted mail_details.
];
$resolve = static function (array $sources, ?array $frozen = null) use (
    $dsOrder, $uuid, $outbox, $email, $payload
): array {
    $frozen ??= $payload;
    $db = new OriginalCourseMailProbePdo($sources, $dsOrder, $uuid);
    return (new CoursePaymentMailEvidence())->forConfirmed(
        $db, $outbox, $frozen, $email
    );
};

$context = $resolve($rows);
$check(($context['mail_details']['start_date'] ?? null) === '2026-12-01'
    && ($context['mail_details']['end_date'] ?? null) === '2026-12-22',
    'historic pending notice recovers original academic dates without outbox mutation');
$check(($context['payment_datetime'] ?? null) === '2026-11-13 20:48:00'
    && ($context['mail_contact_email'] ?? null) === $email
    && ($context['mail_payer_document'] ?? null) === '00000000T'
    && !isset($payload['payment_datetime'])
    && !isset($payload['mail_details']),
    'real signed Redsys time and contact only in transient render context');

$mail = OriginalPaymentMailTemplate::course($context, 'Maria');
$html = $mail['html'];
$text = $mail['text'];
$check(str_contains($html, '<strong>1 de desembre del 2026</strong>')
    && str_contains($html, '<strong>22 de desembre del 2026</strong>')
    && str_contains($html, 'Hem rebut correctament el pagament de la matrícula del curs')
    && str_contains($html, $title),
    'intro matches original wording with frozen edition start and end dates');
$check(str_contains($html, '<strong>Data i hora:</strong>'),
    'payment timestamp label is present');
$check(str_contains($html, '13/11/2026 20:48:00')
    && str_contains($html, 'Factura')
    && str_contains($html, 'A2026/002930')
    && str_contains($text, '13/11/2026 20:48:00')
    && str_contains($text, 'A2026/002930'),
    'original order box has payment date/hour AND added fiscal invoice');
$check(str_contains($html, 'Correu electrònic')
    && str_contains($html, '<strong>Concepte:</strong> 00000000T | ' . $title)
    && !str_contains($html, '<strong>Concepte:</strong> B12345678')
    && str_contains($html, $email)
    && str_contains($html, 'N. de comanda')
    && str_contains($html, 'Resultat'),
    'original order fields, frozen payer document and verified billing address');
$check(str_contains($html, 'Estat del pagament de la matrícula')
    && str_contains($html, 'Preu total')
    && str_contains($html, 'Ja pagat')
    && str_contains($html, 'Pendent de pagar')
    && str_contains($html, '100 % del curs pagat')
    && !str_contains(substr($html, 0, strpos($html, 'background:#e8ecf5')), 'A data d’aquest cobrament')
    && str_contains($text, 'Import d’aquest cobrament:'),
    'full course payment and balance only inside the original blue box');
$check(str_contains($mail['subject'], 'Confirmació matrícula ')
    && str_contains($mail['subject'], $title)
    && str_contains($mail['subject'], $dsOrder)
    && str_contains($mail['subject'], '13/11/2026'),
    'original subject contains title, DS_ORDER and real bank date');
$check(substr_count($html, '<li ') === 2
    && str_contains($html, 'Feu per primera vegada un curs amb nosaltres')
    && str_contains($html, 'Ja havíeu fet algun curs amb nosaltres')
    && str_contains($html, 'login/forgot_password.php'),
    'restores original campus first-time/returning student list');
$check(str_contains($html, 'Dos dies laborables abans de la data')
    && str_contains($html, 'visualitzar el material de lectura')
    && str_contains($html, '<strong>usuari</strong>')
    && str_contains($html, '<strong>contrasenya</strong>')
    && str_contains($html, '«Els meus cursos»')
    && str_contains($html, 'calendari del primer curs')
    && str_contains($html, '<strong>1 de desembre del 2026</strong>'),
    'restores complete two-working-days/access/course-start instructions');
$check(!str_contains($html, 'Si és el teu primer curs amb nosaltres, rebràs'),
    'generic replacement sentence no longer supplants original campus block');

$latest = $resolve($rows);
$check($latest === $context && $payload !== $context,
    'repeated postclaim evaluation is deterministic and does not mutate the outbox');

$tampered = $payload;
$tampered['mail_details'] = ['start_date' => '2026-12-02', 'end_date' => '2026-12-22'];
$mustReject(static fn () => $resolve($rows, $tampered));
$bad = $rows;
$bad['charge'][0]['DATA_MOVIMENT'] = '2026-11-13 21:00:00';
$mustReject(static fn () => $resolve($bad));
$bad = $rows;
$bad['notification'][0]['PAYLOAD_HASH'] = str_repeat('a', 64);
$mustReject(static fn () => $resolve($bad));
$bad = $rows;
$bad['intent'][0]['SNAPSHOT_JSON'] = json_encode(
    array_replace_recursive($intentSnapshot, [
        'course' => ['NOM_CURS' => 'Un altre curs'],
    ]), JSON_THROW_ON_ERROR
);
$mustReject(static fn () => $resolve($bad));
$bad = $rows;
$bad['charge'][0]['ESTAT'] = 'REJECTED';
$mustReject(static fn () => $resolve($bad));

// A historic signed checkout without declared_payer cannot authorize a
// guessed academic or fiscal DNI in the payment concept.
$withoutPayer = $intentSnapshot;
unset($withoutPayer['declared_payer']);
$historicPayer = $rows;
$historicPayer['intent'][0]['SNAPSHOT_JSON'] = json_encode(
    $withoutPayer, JSON_THROW_ON_ERROR
);
$generic = $resolve($historicPayer);
$genericMail = OriginalPaymentMailTemplate::course($generic, 'Maria');
$check(!isset($generic['mail_payer_document'])
    && str_contains($genericMail['html'], '<strong>Concepte:</strong> Matrícula del curs ')
    && !str_contains($genericMail['html'], 'B12345678 | '),
    'historical intent without payer does not invent the fiscal/academic DNI');
$invalidPayer = $rows;
$badSnapshot = $intentSnapshot;
$badSnapshot['declared_payer']['document'] = '<script>';
$invalidPayer['intent'][0]['SNAPSHOT_JSON'] = json_encode(
    $badSnapshot, JSON_THROW_ON_ERROR
);
$mustReject(static fn () => $resolve($invalidPayer));
$badSnapshot['declared_payer']['document'] = '00000000T';
$badSnapshot['declared_payer']['source'] = 'WEB_EDITABLE';
$invalidPayer['intent'][0]['SNAPSHOT_JSON'] = json_encode(
    $badSnapshot, JSON_THROW_ON_ERROR
);
$mustReject(static fn () => $resolve($invalidPayer));

// A historical PAID/ACCEPTED receipt may have no academic DATAI/DATAF
// in the original SIF intent. Date absence must not suppress a verified
// receipt; never fabricate the course period or future campus promises.
$withoutDates = $intentSnapshot;
unset($withoutDates['course']['DATAI'], $withoutDates['course']['DATAF']);
$historic = $rows;
$historic['intent'][0]['SNAPSHOT_JSON'] = json_encode(
    $withoutDates, JSON_THROW_ON_ERROR
);
$noDatesContext = $resolve($historic);
$check(($noDatesContext['mail_details'] ?? null) === []
    && ($noDatesContext['payment_datetime'] ?? null) === '2026-11-13 20:48:00'
    && ($noDatesContext['mail_contact_email'] ?? null) === $email,
    'historic paid receipt without edition dates retains verified bank time and payer');
$noDatesMail = OriginalPaymentMailTemplate::course($noDatesContext, 'Maria');
$check(str_contains($noDatesMail['html'], 'Hem rebut correctament el pagament')
    && str_contains($noDatesMail['html'], $title)
    && str_contains($noDatesMail['html'], 'A2026/002930')
    && str_contains($noDatesMail['html'], '13/11/2026 20:48:00')
    && !str_contains($noDatesMail['html'], '1 de desembre del 2026')
    && !str_contains($noDatesMail['html'], 'Dos dies laborables abans')
    && str_contains($noDatesMail['html'], 'dubtes sobre l’accés al campus virtual'),
    'missing edition dates cannot block factual payment mail or invent access dates');
$staleDates = $payload;
$staleDates['mail_details'] = [
    'start_date' => '2026-12-01', 'end_date' => '2026-12-22',
];
$mustReject(static fn () => $resolve($historic, $staleDates));

// Real PAY-DEV A2026/002932–33 shape: DATAI exists, DATAF is ABSENT.
// Having a start date alone is insufficient to assert a course period or
// the two-working-days campus activation promise. Fiscal mail still works.
$startOnly = $intentSnapshot;
unset($startOnly['course']['DATAF']);
$startOnlySources = $rows;
$startOnlySources['intent'][0]['SNAPSHOT_JSON'] = json_encode(
    $startOnly, JSON_THROW_ON_ERROR
);
$startOnlyContext = $resolve($startOnlySources);
$check(($startOnlyContext['mail_details'] ?? null) === []
    && ($startOnlyContext['payment_datetime'] ?? null) === '2026-11-13 20:48:00'
    && ($startOnlyContext['mail_contact_email'] ?? null) === $email,
    'DATAI without DATAF retains verifiable payment details but not a complete course period');
$startOnlyMail = OriginalPaymentMailTemplate::course($startOnlyContext, 'Maria');
$check(str_contains($startOnlyMail['html'], 'Hem rebut correctament el pagament')
    && str_contains($startOnlyMail['html'], 'A2026/002930')
    && str_contains($startOnlyMail['html'], '13/11/2026 20:48:00')
    && !str_contains($startOnlyMail['html'], 'que es realitza del dia')
    && !str_contains($startOnlyMail['html'], 'Dos dies laborables abans')
    && str_contains($startOnlyMail['html'], 'dubtes sobre l’accés al campus virtual'),
    'DATAI-only historic snapshot cannot invent an end date or future campus instructions');
$mustReject(static fn () => $resolve($startOnlySources, $staleDates));

$late = $context;
$late['payment_datetime'] = '2026-12-10 09:00:00';
$lateMail = OriginalPaymentMailTemplate::course($late, 'Maria');
$check(!str_contains($lateMail['html'], 'Dos dies laborables abans')
    && !str_contains($lateMail['html'], 'no estarà plenament actiu')
    && str_contains($lateMail['html'], 'Els meus cursos'),
    'past-start payment never sends incorrect future campus activation notice');

$srcRoot = dirname(__DIR__);
$worker = (string) file_get_contents($srcRoot . '/scripts/process-course-notification-outbox.php');
$manifest = json_decode((string) file_get_contents(
    $srcRoot . '/config/pay-domain-deployment.json'
), true, 512, JSON_THROW_ON_ERROR);
$check(str_contains($worker, 'CoursePaymentMailEvidence')
    && str_contains($worker, '$latestMailPayload !== $mailPayload')
    && count(array_filter($manifest['sifFiles'] ?? [], static fn ($file) =>
        $file === 'src/Service/CoursePaymentMailEvidence.php')) === 1,
    'PAY manifest and pre/postclaim read-only evidence gate are wired');

echo "UC058_ORIGINAL_COURSE_FULL_TEMPLATE_PASS: {$checks} (NO MYSQL/SMTP)\n";
