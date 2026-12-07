<?php

declare(strict_types=1);

/**
 * AEAT incident mail policy smoke tests without MySQL, SMTP or AEAT.
 * Run: php sif/tests/run-aeat-incident-email-no-db.php
 * The transactional lifecycle still needs a MySQL 8 + QA SMTP integration run.
 */
$root = dirname(__DIR__);
// Regression: this class previously had an unterminated SQL string and
// could not autoload at all. Validate syntax before loading dependencies.
foreach ([
    $root . '/src/Service/AeatIncidentMailNotifier.php',
    $root . '/src/Service/AeatIncidentMailTemplate.php',
    $root . '/scripts/comvive-aeat-incident-mail.php',
] as $filename) {
    $source = file_get_contents($filename);
    if (!is_string($source)) {
        throw new RuntimeException('AEAT incident PHP source unavailable');
    }
    try {
        token_get_all($source, TOKEN_PARSE);
    } catch (ParseError $exception) {
        throw new RuntimeException(
            'AEAT incident PHP syntax invalid: ' . basename($filename), 0, $exception
        );
    }
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\AeatIncidentMailNotifier;
use Prisma\Sif\Service\AeatIncidentDevMailPolicy;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\OriginalPaymentMailTemplate;

final class AeatMailNoDbPdo extends PDO
{
    public function __construct()
    {
        // No PDO network connection for pure policy tests.
    }
}

$passed = 0;
$failed = 0;
$check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? ++$passed : ++$failed;
};
$throws = static function (callable $call): bool {
    try {
        $call();
        return false;
    } catch (InvalidArgumentException | LogicException) {
        return true;
    }
};

$policyRejects = static function (mixed $mode, mixed $recipient): bool {
    try {
        AeatIncidentDevMailPolicy::testRecipient($mode, $recipient);
        return false;
    } catch (RuntimeException) {
        return true;
    }
};
$check(
    AeatIncidentDevMailPolicy::testRecipient('redirect', 'qa@example.test') === 'qa@example.test'
    && AeatIncidentDevMailPolicy::testRecipient(' REDIRECT ', ' QA@example.test ') === 'QA@example.test',
    'WEB redirect alone authorizes a strict DEV QA recipient, without SIF_DEV inbox'
);
foreach ([
    ['mock', 'qa@example.test'], ['sink', 'qa@example.test'],
    ['off', 'qa@example.test'], ['', 'qa@example.test'],
    [false, 'qa@example.test'], ['redirect', false],
    ['redirect', ''], ['redirect', 'not-an-email'],
    ['redirect', "qa@example.test\n"], ['redirect', "qa@example.test\r"],
    ['redirect', "qa@example.test\0x"],
    ['redirect', str_repeat('a', 248) . '@example.test'],
] as [$mode, $recipient]) {
    $check($policyRejects($mode, $recipient),
        'AEAT WEB QA fails closed for disabled mode, invalid or injected destination');
}

$pdo = new AeatMailNoDbPdo();
$repo = new NotificationOutboxRepository(new UuidGenerator());
$delivery = new NotificationOutboxDeliveryService(new UuidGenerator());
$worker = new AeatIncidentMailNotifier($pdo, $repo, $delivery, null, 'development');

$check($throws(static fn() => new AeatIncidentMailNotifier(
    $pdo, $repo, $delivery, null, 'local'
)), 'fail closed for non-deployment environment');
$check($throws(static fn() => $worker->planBatch(0)), 'reject zero planning batch before DB');
$check($throws(static fn() => $worker->planBatch(101)), 'reject oversized planning batch before DB');
$check($throws(static fn() => $worker->planResolvedBatch(0)),
    'reject zero resolution planning batch before DB');
$check($throws(static fn() => $worker->deliverBatch(0)), 'reject zero sending batch before DB');
$check($throws(static fn() => $worker->deliverBatch(1, true)),
    'real SMTP requires an explicit transport before DB');

$event = [
    'UUID_OPERATIONAL_EVENT' => '9a01e276-8aae-4504-b348-3250e39dd0f9',
    'UUID_INCIDENT' => '08a28338-0a7f-4b6d-9bba-0e713e3207ab',
    'QUEUE_ID' => 31,
    'NUM_VISIBLE' => 'A2026/002933',
    'TIPUS_INCIDENCIA' => 'AEAT_REJECTED',
    'REASON_CODE' => 'AEAT_REJECTED',
    'RECORDED_AT' => '2026-11-15 19:00:00.000000',
    'UUID_FACTURA' => '546fd60d-1758-4399-96b8-b2241eb288fb',
    'CORRELATION_ID' => 'FISCAL_QUEUE:31',
];
$method = (new ReflectionClass(AeatIncidentMailNotifier::class))
    ->getMethod('messageForOutbox');
$support = $method->invoke($worker, $event, 'SUPORT', 'suport.informatic@prisma.cat');
$check($support['idempotency_key'] ===
    'AEAT_MAIL:9a01e276-8aae-4504-b348-3250e39dd0f9:SUPORT',
    'stable support-only idempotency identity');
$check($support['recipient_hash'] === hash('sha256', 'suport.informatic@prisma.cat'),
    'support mailbox stored only as SHA-256 identity');
$check($throws(static fn() => $method->invoke(
    $worker, $event, 'SECRETARIA', 'secretaria@prisma.cat'
)), 'secretaria cannot be enqueued as a second email');
$check($support['payload']['incident_uuid'] === $event['UUID_INCIDENT']
    && $support['payload']['invoice_number'] === $event['NUM_VISIBLE']
    && $support['payload']['environment'] === 'development',
    'payload correlated with incident and invoice');
$resolutionMethod = (new ReflectionClass(AeatIncidentMailNotifier::class))
    ->getMethod('resolutionOutbox');
$closure = [
    'action_uuid' => '102b9ac4-f79e-4f82-8268-44f81ad37c35',
    'incident_uuid' => $event['UUID_INCIDENT'],
    'invoice_number' => $event['NUM_VISIBLE'],
    'uuid_factura' => $event['UUID_FACTURA'],
    'resolved_at' => '2026-11-15 20:00:00.000000',
    'correlation_id' => 'FISCAL_QUEUE:31',
];
$resolved = $resolutionMethod->invoke($worker, $closure, 'SUPORT', 'suport.informatic@prisma.cat');
$check($resolved['idempotency_key'] ===
    'AEAT_MAIL_RESOLVED:102b9ac4-f79e-4f82-8268-44f81ad37c35:SUPORT'
    && $resolved['template_code'] === 'AEAT_INCIDENT_RESOLVED'
    && $resolved['payload']['incident_uuid'] === $event['UUID_INCIDENT'],
    'resolution notice binds the original incident and unique closure action');
$check($throws(static fn() => $resolutionMethod->invoke(
    $worker, $closure, 'SECRETARIA', 'secretaria@prisma.cat'
)), 'resolution SMTP excludes secretaria');
$check(!str_contains(json_encode($support['payload'], JSON_THROW_ON_ERROR), '@')
    && !str_contains(json_encode($resolved['payload'], JSON_THROW_ON_ERROR), '@'),
    'outbox payload excludes email addresses');

$runner = file_get_contents(dirname(__DIR__) . '/scripts/comvive-aeat-incident-mail.php');
$source = file_get_contents(dirname(__DIR__) . '/src/Service/AeatIncidentMailNotifier.php');
$check(is_string($runner) && str_contains($runner, "getenv('SIF_AEAT_INCIDENT_MAIL_ENABLED') !== '1'")
    && str_contains($runner, "getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'")
    && str_contains($runner, "getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1'"),
    'sender requires explicit environment and SMTP gates');
$devBlockStart = is_string($runner)
    ? strpos($runner, "if (\$environment === 'development') {") : false;
$devBlockEnd = $devBlockStart !== false
    ? strpos($runner, '} else {', $devBlockStart) : false;
$devBlock = $devBlockStart !== false && $devBlockEnd !== false
    ? substr($runner, $devBlockStart, $devBlockEnd - $devBlockStart) : '';
$check($devBlock !== ''
    && str_contains($devBlock, 'ConnectionFactory::makeLegacy($config)')
    && str_contains($devBlock, 'DiscountSecretaryLegacySmtpProfile')
    && str_contains($devBlock, 'AeatIncidentDevMailPolicy::testRecipient')
    && str_contains($devBlock, 'WEB_DEV_SMTP_MODE')
    && str_contains($devBlock, 'WEB_DEV_SMTP_TEST_RECIPIENT')
    && !str_contains($devBlock, 'SIF_DEV_SMTP_TEST_RECIPIENT')
    && !str_contains($devBlock, "getenv('SIF_SMTP_")
    && str_contains($runner, "\$environment !== 'development'")
    && str_contains($runner, "getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1'"),
    'DEV AEAT incident SMTP only uses WEB redirect, global SMTP still gates PRE/PROD');
$check(is_string($runner)
    && str_contains($runner, "\$phase = 'SMTP_SOURCE'")
    && str_contains($runner, "\$phase = 'SIF_DATABASE'")
    && str_contains($runner, "\$phase = 'SMTP_TRANSPORT'")
    && str_contains($runner, 'AEAT_INCIDENT_MAIL_WORKER_BLOCKED_CHECK_PRIVATE_EVIDENCE phase=')
    && str_contains($runner, 'match ($error->getMessage())')
    && !str_contains($runner, 'fwrite(STDERR, $error->getMessage())')
    && !str_contains($runner, 'echo $error->getMessage()'),
    'cron failures reveal bounded phases and exact safe error codes only');
$check(is_string($source)
    && str_contains($source, "->claim(\$this->db, \$uuid)")
    && str_contains($source, "'AMBIGUOUS_REVIEW'")
    && !str_contains($source, 'mail('),
    'claimed delivery preserves uncertain SMTP without PHP mail fallback');
$check(is_string($source)
    && str_contains($source, 'AEAT_OPERATIONAL_ALERT')
    && str_contains($source, 'AFTER_HASH')
    && str_contains($source, "'FISCAL_QUEUE'"),
    'committed AEAT event and hash are the projection source');
$check(is_string($source)
    && str_contains($source, "IncidentActionRepository::hasIntactPayload")
    && str_contains($source, "AND i.ESTAT = 'RESOLVED'")
    && str_contains($source, "AEAT_INCIDENT_RESOLVED"),
    'resolution projection requires journal integrity and current closed state');

// Both templates MUST share the existing corporate signature, without
// copying or simplifying the social icons and legal notice for AEAT.
$signature = OriginalPaymentMailTemplate::corporateSignatureHtml();
$signatureText = OriginalPaymentMailTemplate::corporateSignatureText();
$footerMethod = new ReflectionMethod(AeatIncidentMailNotifier::class, 'withCorporateSignature');
$rendered = $footerMethod->invoke(null, "Avís operatiu <script>alert(1)</script> & revisió.");
$check(str_contains($rendered['html'], $signature)
    && substr_count($rendered['html'], '/img/social/firma/') === 5
    && str_contains($rendered['html'], 'RGPD')
    && str_contains($rendered['html'], 'atencio.usuari@formacio.prisma.cat')
    && str_contains($rendered['html'], 'Salutacions ben cordials,'),
    'HTML corporate signature, five social icons and legal notice match original mail');
$check(str_ends_with($rendered['text'], $signatureText)
    && str_contains($rendered['text'], 'Salutacions ben cordials,')
    && str_contains($rendered['text'], 'www.prisma.cat'),
    'plain text alternative retains the original company contact signature');
$check(str_contains($rendered['html'], '&lt;script&gt;')
    && !str_contains($rendered['html'], '<script>'),
    'incident details remain HTML escaped before the corporate footer');
$check(str_contains($rendered['html'], 'background:#e8ecf5')
    && str_contains($rendered['html'], 'Incidència AEAT detectada')
    && str_contains($rendered['text'], 'Avís operatiu'),
    'reusable PrisMa blue box has readable HTML and plain text');
$description = (new ReflectionClass(AeatIncidentMailNotifier::class))
    ->getMethod('safeIncidentDescription');
$check(str_contains($description->invoke(null, 'AEAT_REJECTED', '1239'), 'NIF')
    && !str_contains($description->invoke(null, 'AEAT_REJECTED', '1239'), '12345678'),
    'AEAT 1239 has a privacy-safe explanation without exposing fiscal identity');
$check(is_string($source)
    && str_contains($source, "JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON, '$.role')) = 'SUPORT'")
    && !str_contains($source, "'SECRETARIA' => 'secretaria@prisma.cat'"),
    'legacy Secretaria pending emails cannot be dispatched');
$check(substr_count($source, 'self::withCorporateSignature($body)') === 2,
    'incident and resolution renderers both apply the same corporate signature');

echo "$passed passed, $failed failed" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
