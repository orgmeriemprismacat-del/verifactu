<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Mail\MailConfig;
use Prisma\Sif\Database\ConnectionFactory;
require_once __DIR__ . '/MailConfig.php';

/** Read the original dated WEB mail identity for each code-owned circuit.
 * No global SMTP account, fallback database, delivery or queue mutation. */
final class WorkerSmtpProfile
{
    private const PROFILES = [
        'COURSE_PAYMENT'=>'autentificacioPagament',
        'PAYMENT'=>'autentificacioPagament',
        'INVOICE'=>'autentificacioPagament',
        'MANUAL_RECEIPT'=>'autentificacioPagament',
        'COURSE_CHANGE'=>'autentificacioSecretaria',
        'CANCELLATION'=>'autentificacioSecretaria',
        'LATE_DISCOUNT'=>'autentificacioSecretaria',
        'REFUND_RECEIPT'=>'autentificacioGestio',
        'REFUND_INTERNAL'=>'autentificacioGestio',
        'DEBT_CLAIM'=>'autentificacioGestio',
        'WORKER_ALERT'=>'autentificacioSecretaria',
        'AEAT_INCIDENT'=>'autentificacioSecretaria',
    ];

    public static function profileKey(string $circuit): string
    {
        return self::PROFILES[$circuit] ?? throw new \RuntimeException('SMTP_CIRCUIT_UNKNOWN');
    }

    public static function workerProfileKeys(): array
    {
        return array_values(array_unique(self::PROFILES));
    }

    public static function profileKeys(): array
    {
        return array_merge(self::workerProfileKeys(), [
            'autentificacioInscripcio', 'autentificacioInscripcioCopiaInscripcionsFormacio',
        ]);
    }

    public static function genericPaymentRole(string $template): string
    {
        return match ($template) {
            'PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED', 'GROUP_RECEIPT_CONFIRMED',
            'RECIPIENT_SCOPED_RECEIPT_CONFIRMED', 'GIFT_PAYMENT_CONFIRMED',
            GiftPaymentResguard::CODE, GiftCardRecoveryService::RESEND => 'PAYMENT',
            'UC049_DEV_INVOICE_QA', 'UC049_FISCAL_INVOICE' => 'INVOICE',
            'COURSE_CHANGE_CONFIRMED' => 'COURSE_CHANGE',
            default => throw new \RuntimeException('SMTP_TEMPLATE_UNKNOWN'),
        };
    }

    /** Values only, from the bounded dated SELECT; never expose credentials in a report. */
    public static function settingsFromRows(array $rows, string $key): array
    {
        if (!in_array($key, self::profileKeys(), true)) throw new \RuntimeException('SMTP_PROFILE_UNKNOWN');
        if (count($rows) === 0) throw new \RuntimeException('PROFILE_NOT_FOUND');
        if (count($rows) !== 1) throw new \RuntimeException('MULTIPLE_ACTIVE_PROFILES');
        $raw = $rows[0] ?? null;
        if (!is_string($raw)) throw new \RuntimeException('PROFILE_INVALID');
        // Secretaria's existing SIF resolver, like Gestio, supports either
        // approved provider; WEB inscription identity rules remain unchanged.
        $profile = in_array($key, ['autentificacioGestio','autentificacioSecretaria'], true)
            ? MailConfig::normalizeSmtpProfile($raw)
            : MailConfig::parameterProfile($raw, $key);
        if ($profile === null) throw new \RuntimeException('PROFILE_INVALID');
        [$username, $password, $name] = $profile;
        $username = strtolower($username);
        $smtp = MailConfig::settings($username, $password, $username) + [
            'from_name'=>$name, 'reply_to'=>$username,
        ];
        if (!NotificationPhpMailerTransport::smtpConfigurationValid($smtp))
            throw new \RuntimeException('PROFILE_INVALID');
        return $smtp;
    }

    public static function profileStatus(array $rows, string $key): string
    {
        try {
            self::settingsFromRows($rows, $key);
            return 'READY';
        } catch (\Throwable $error) {
            return self::safeStatus($error);
        }
    }

    private static function safeStatus(\Throwable $error): string
    {
        return in_array($error->getMessage(), [
            'SMTP_CIRCUIT_UNKNOWN','SMTP_TEMPLATE_UNKNOWN','SMTP_PROFILE_UNKNOWN',
            'WEB_RUNTIME_MISMATCH','WEB_READER_INVALID','PROFILE_NOT_FOUND',
            'MULTIPLE_ACTIVE_PROFILES','PROFILE_INVALID','PROFILE_QUERY_FAILED',
            'CRON_WEB_READER_CONTEXT','CRON_WEB_READER_CONFIG','CRON_WEB_READER_CONNECTION','CRON_WEB_READER_READ_ONLY',
        ], true) ? $error->getMessage() : 'SOURCE_READ_FAILED';
    }

    public static function resolve(array $config, string $circuit, ?\PDO $web = null): array
    {
        $key = self::profileKey($circuit);
        $env = $config['env'] ?? null;
        if (!in_array($env, ['development','preproduction','production'], true) || $env !== getenv('SIF_ENV'))
            throw new \RuntimeException('WEB_RUNTIME_MISMATCH');
        require_once dirname(__DIR__, 2) . '/config/SifDatabaseCredentialBoundary.php';
        try {
            $expected = \SifDatabaseCredentialBoundary::configuredDatabase($config, 'legacy_db');
            if ($expected !== \SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db'))
                throw new \RuntimeException('WEB_RUNTIME_MISMATCH');
            $web ??= ConnectionFactory::cronWebReaderContext()
                ? ConnectionFactory::makeCronWebReader($config) : ConnectionFactory::makeLegacy($config);
            if ($web->inTransaction() || $web->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
                || $web->query('SELECT DATABASE()')->fetchColumn() !== $expected)
                throw new \RuntimeException('WEB_READER_INVALID');
            $stmt = $web->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2');
            if (!$stmt instanceof \PDOStatement || !$stmt->execute([$key]))
                throw new \RuntimeException('PROFILE_QUERY_FAILED');
            $rows = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            if (!in_array($stmt->errorCode(), ['00000','02000'], true))
                throw new \RuntimeException('PROFILE_QUERY_FAILED');
            return self::settingsFromRows($rows, $key) + [
                'env'=>$env, 'dev_test_recipient'=>$env === 'development'
                    ? (string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT') : '',
                'timeout_seconds'=>15,
            ];
        } catch (\Throwable $error) {
            throw new \RuntimeException(self::safeStatus($error));
        }
    }

    public static function inspect(array $config, string $circuit): array
    {
        try {
            self::resolve($config, $circuit);
            return ['ready'=>true,'status_code'=>'PROFILE_READY_NO_SMTP_TEST','transport_verified'=>false];
        } catch (\Throwable $error) {
            return ['ready'=>false,'status_code'=>self::safeStatus($error),'transport_verified'=>false];
        }
    }

    public static function transport(array $config, string $circuit, ?\PDO $web = null): NotificationMailTransportInterface
    {
        return new NotificationPhpMailerTransport(self::resolve($config, $circuit, $web));
    }
}
