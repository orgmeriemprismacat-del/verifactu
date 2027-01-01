<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Mail\MailConfig;
require_once __DIR__ . '/MailConfig.php';

/**
 * Legacy PrisMa CURS payment SMTP credentials, from WEB.params.
 *
 * Original: original/web/realitzaPagamentAutomatic.php, TIPUS
 * 'autentificacioPagament' between DATAI and DATAF, VALOR
 * containing "smtp-email|password|display-name".
 *
 * This class only reads the original WEB database. Never reveal the raw
 * VALOR, credential fields, query, PDO exception or actual sender in an
 * HTTP/CLI preflight result. Sending and DEV recipient redirection remain
 * the responsibility of the canonical private UC-058 worker.
 */
final class CoursePaymentLegacySmtpProfile
{
    public const SOURCE = 'WEB_PARAMS_AUTENTIFICACIO_PAGAMENT';

    /** Same destination used by SMTP and the durable OTP challenge. */
    public static function deliveryDestination(string $environment, string $recipient, bool $giftOtpProduction = false, bool $courseOtpProduction = false, bool $groupedOtpProduction = false): string
    {
        if ($groupedOtpProduction && ($giftOtpProduction || $courseOtpProduction || $environment !== 'production')) {
            throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
        }
        $destination = match ($environment) {
            'development' => strtolower(trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'))),
            'preproduction' => $recipient,
            'production' => getenv('SIF_ENV') === 'production' && (($groupedOtpProduction && GroupedPaymentAccessOtpService::productionEnabled())
                || ($giftOtpProduction && !$courseOtpProduction && PaymentAccessOtpService::giftEnabled())
                || ($courseOtpProduction && !$giftOtpProduction && PaymentAccessOtpService::courseProductionEnabled()))
                ? $recipient : throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503),
            default => throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503),
        };
        if (filter_var($destination, FILTER_VALIDATE_EMAIL) === false
            || strpbrk($destination, "\r\n\0") !== false) {
            throw new \RuntimeException($environment === 'development'
                ? 'PAYMENT_OTP_DEV_QA_ADDRESS_UNAVAILABLE' : 'PAYMENT_OTP_RECIPIENT_UNAVAILABLE', 503);
        }
        return $destination;
    }

    /**
     * DEV and PRE each read the WEB database belonging to their environment.
     *
     * @return array{host:string,port:int,security:string,username:string,password:string,from_email:string,from_name:string,reply_to:string}
     */
    public function resolve(\PDO $web, string $environment, bool $giftDeniedProduction = false, bool $giftReceiptProduction = false, bool $giftOtpProduction = false, ?string $transitionalScope = null, bool $courseOtpProduction = false, bool $groupedOtpProduction = false): array
    {
        $expectedDatabase = ['development' => 'web_dev', 'preproduction' => 'web_pre'][$environment] ?? null;
        $expectedDatabases = $expectedDatabase === null ? [] : [$expectedDatabase];
        if ($groupedOtpProduction) {
            if ($environment !== 'production' || $courseOtpProduction || $giftOtpProduction
                || $giftReceiptProduction || $giftDeniedProduction || $transitionalScope !== null
                || !GroupedPaymentAccessOtpService::productionEnabled()) {
                throw new \RuntimeException('PAYMENT_OTP_FEATURE_DISABLED', 503);
            }
            $expectedDatabases = [TransitionalBusinessRuntime::schema('web')];
        } elseif ($courseOtpProduction && !$giftOtpProduction && !$giftReceiptProduction && !$giftDeniedProduction
            && $transitionalScope === null && $environment === 'production'
            && PaymentAccessOtpService::courseProductionEnabled()) {
            $expectedDatabases = [TransitionalBusinessRuntime::schema('web')];
        } elseif (!$courseOtpProduction && $giftOtpProduction && !$giftReceiptProduction && !$giftDeniedProduction
            && $environment === 'production' && getenv('SIF_ENV') === 'production'
            && PaymentAccessOtpService::giftEnabled()) {
            $expectedDatabases = [TransitionalBusinessRuntime::schema('web')];
        } elseif (!$courseOtpProduction && !$giftOtpProduction && $giftReceiptProduction && !$giftDeniedProduction && $environment === 'production'
            && getenv('SIF_ENV') === 'production' && PrivatePaymentNotificationWorker::giftSmtpReady()) {
            $expectedDatabases = [TransitionalBusinessRuntime::schema('web')];
        } elseif (!$courseOtpProduction && !$giftOtpProduction && $giftDeniedProduction && !$giftReceiptProduction && $environment === 'production'
            && getenv('SIF_ENV') === 'production' && RedsysDeniedPaymentNoticePolicy::giftSmtpAllowed()) {
            $expectedDatabases = RedsysDeniedPaymentNoticePolicy::webDatabases();
        }
        if ($environment === 'production' && !$courseOtpProduction && !$giftOtpProduction && !$giftReceiptProduction && !$giftDeniedProduction
            && in_array($transitionalScope, ['MANUAL','RECEIPT','LEGACY_COURSE','DENIED'], true)
            && TransitionalCronEnvironment::productionMailReady($transitionalScope)) {
            $expectedDatabases = [TransitionalBusinessRuntime::schema('web')];
        }
        if ($expectedDatabases === []
            || $web->inTransaction()
            || $web->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('Legacy course SMTP source requires independent DEV read');
        }

        // Verify the connection points to the same environment, not another WEB schema
        // with a possibly valid but production-sensitive params table.
        $db = $web->query('SELECT DATABASE()');
        if (!$db instanceof \PDOStatement || !in_array($db->fetchColumn(), $expectedDatabases, true)) {
            throw SifException::conflict('Legacy course SMTP WEB database target invalid');
        }
        $stmt = $web->prepare(
            "SELECT VALOR FROM params
             WHERE TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP
               AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
             LIMIT 2"
        );
        if (!$stmt instanceof \PDOStatement || $stmt->execute(['autentificacioPagament']) !== true) {
            throw SifException::unavailable('Legacy course SMTP profile cannot be read');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1
            || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::conflict('Legacy course SMTP profile missing or overlapping');
        }
        $raw = $rows[0]['VALOR'] ?? null;
        if (!is_string($raw) || strlen($raw) > 1024) {
            throw SifException::conflict('Legacy course SMTP profile malformed');
        }
        $parts = explode('|', $raw);
        if (count($parts) !== 3) {
            throw SifException::conflict('Legacy course SMTP profile malformed');
        }
        $profile = MailConfig::parameterProfile($raw, 'autentificacioPagament');
        if ($profile === null) {
            throw SifException::conflict('Legacy course SMTP profile credentials invalid');
        }
        [$username, $password, $senderName] = $profile;
        $username = strtolower($username);
        return MailConfig::settings($username, $password, $username) + [
            'from_name' => $senderName,
            'reply_to' => $username,
        ];
    }

    /**
     * Safe, read-only diagnostics. Never return the credentials, mailbox or
     * VALOR. A readiness PASS does not prove SMTP connect/send acceptance.
     *
     * @return array{source:string,ready:bool,transport_verified:bool,status_code:string}
     */
    public function inspect(\PDO $web, string $environment): array
    {
        $ready = false;
        $status = 'SOURCE_READ_FAILED';
        try {
            $this->resolve($web, $environment);
            $ready = true;
            $status = 'PROFILE_READY_NO_SMTP_TEST';
        } catch (\Throwable $error) {
            // Only map explicitly known, code-owned constant messages.
            // Never copy PDO exceptions, raw VALOR, addresses or credentials
            // to a diagnostic. These statuses are safe across environments.
            $status = match ($error->getMessage()) {
                'Legacy course SMTP source requires independent DEV read' => 'SOURCE_NOT_DEV_READONLY',
                'Legacy course SMTP WEB database target invalid' => 'SOURCE_NOT_WEB_DEV',
                'Legacy course SMTP profile cannot be read' => 'PROFILE_QUERY_FAILED',
                'Legacy course SMTP profile missing or overlapping' => 'PROFILE_MISSING_OR_MULTIPLE',
                'Legacy course SMTP profile malformed' => 'PROFILE_FORMAT_INVALID',
                'Legacy course SMTP profile credentials invalid' => 'PROFILE_FIELDS_INVALID',
                default => 'SOURCE_READ_FAILED',
            };
        }
        return [
            'source' => self::SOURCE,
            'ready' => $ready,
            'transport_verified' => false,
            'status_code' => $status,
        ];
    }
}
