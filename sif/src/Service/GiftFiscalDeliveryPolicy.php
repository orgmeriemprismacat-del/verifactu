<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * #2039: server-owned authorization for an automatic, fiscal-only REGAL
 * notice. PAY HMAC evidence is provenance, not UC069 or mailbox ownership.
 * No HTTP/user input may select this policy. Production additionally needs
 * its own private switch and the canonical REGAL SMTP infrastructure.
 */
final class GiftFiscalDeliveryPolicy
{
    public const POLICY_ENV = 'SIF_GIFT_FISCAL_DELIVERY_POLICY';
    public const PRODUCTION_ENV = 'SIF_GIFT_FISCAL_DELIVERY_ALLOW_PRODUCTION';

    public static function flagsReady(): bool
    {
        $environment = getenv('SIF_ENV');
        if (getenv(self::POLICY_ENV) !== GiftFiscalDeliveryPlanner::POLICY
            || !in_array($environment, ['development','preproduction','production'], true)) {
            return false;
        }
        foreach (['SIF_POSTPAYMENT_GIFT_SMTP_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED',
            'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_SMTP_ENABLED'] as $name) {
            if (getenv($name) !== '1') return false;
        }
        if ($environment !== 'development' && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') {
            return false;
        }
        if ($environment === 'production' && getenv(self::PRODUCTION_ENV) !== '1') return false;
        if ($environment === 'development') {
            $qa = getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
            if (!is_string($qa) || !filter_var($qa,FILTER_VALIDATE_EMAIL)
                || preg_match('/[\x00-\x1F\x7F]/',$qa) === 1
                || self::isInternalArchive($qa)) return false;
        }
        return true;
    }

    public static function enabled(): bool
    {
        // The shared REGAL gate remains authoritative. PROD stays closed
        // until the #2148 cron/transport/profile support is reconciled.
        return self::flagsReady() && PrivatePaymentNotificationWorker::giftSmtpReady();
    }

    /** Validate the actual PDO target, not a DSN string or an HTTP field. */
    public static function assertRuntime(\PDO $db): void
    {
        if (!self::enabled() || $db->inTransaction()
            || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::unavailable('REGAL fiscal delivery authorization unavailable');
        }
        Uc049InvoiceMailScope::assertEnvironment(Uc049InvoiceMailScope::FISCAL,true);
        $expected = match (getenv('SIF_ENV')) {
            'development'=>'sif_dev',
            'preproduction'=>'sif_pre',
            'production'=>'factures',
            default=>null,
        };
        $stmt = $db->query('SELECT DATABASE()');
        if ($expected === null || !$stmt instanceof \PDOStatement || $stmt->fetchColumn() !== $expected) {
            throw SifException::conflict('REGAL fiscal delivery database mismatch');
        }
    }

    public static function isInternalArchive(string $address): bool
    {
        return in_array(strtolower(trim($address)), [
            PaymentResguardCopyPolicy::RECIPIENT, 'resguard.gestio@prisma.cat'
        ], true);
    }
}
