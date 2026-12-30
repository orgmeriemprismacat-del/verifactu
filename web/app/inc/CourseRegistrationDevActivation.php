<?php
declare(strict_types=1);
require_once __DIR__ . '/WebRuntimeSecrets.php';

/**
 * Safe WEB-DEV activation defaults for UC-014 smoke tests.
 *
 * WEB-DEV (web_dev) defaults to an authoritative enrollment-price guard and a
 * clearly simulated credit preview. Explicit "0" disables either feature.
 * PRE/PROD retain their pre-existing opt-in rule; this code never grants SIF
 * credit application, Redsys cutover or fiscal promo activation.
 */
final class CourseRegistrationDevActivation
{
    public static function authoritativePricing(
        string $environment,
        string $dbName,
        string|false $flag
    ): bool {
        if ($environment === 'development') {
            if ($dbName !== 'web_dev') {
                // Never enable the default on a mislabeled database.
                return false;
            }
            return $flag === false || $flag === '' || $flag === '1';
        }
        return $flag === '1';
    }

    /**
     * Never expose the synthetic amount outside the canonical WEB-DEV
     * environment, database and public virtual host. HTTP_HOST is only
     * an extra presentation gate, not an authentication mechanism.
     */
    public static function trustedCreditSimulationContext(
        string $environment,
        string $dbName,
        string $requestHost
    ): bool {
        return $environment === 'development'
            && $dbName === 'web_dev'
            && strtolower(trim($requestHost)) === 'web-dev.prisma.cat';
    }

    /**
     * PRE is an acceptance environment, not a balance presentation surface.
     * Fail closed if ANY independent PRE marker is present, including a
     * wrongly copied DEV/PROD runtime configuration. No impact on SIF credit.
     */
    private static function isPreproductionCreditUiContext(
        string $environment,
        string $dbName,
        string $requestHost
    ): bool {
        $host = strtolower(trim($requestHost));
        return $environment === 'preproduction'
            || $dbName === 'web_pre'
            || in_array($host, [
                'web-pre.prisma.cat',
                'web-pre.prisma.cat:443',
            ], true);
    }

    public static function simulatedCreditPreview(
        string $environment,
        string|false $flag,
        string $dbName = '',
        string $requestHost = ''
    ): bool {
        if (!self::trustedCreditSimulationContext(
            $environment,
            $dbName,
            $requestHost
        )) {
            return false;
        }
        return $flag === false || $flag === '' || $flag === '1';
    }

    /**
     * Select one presentation policy. The legacy DEV preview flag is only
     * consulted when WEB_CREDIT_BALANCE_MODE is genuinely absent.
     *
     * "real" intentionally does not render through the simulated preview:
     * WEB needs a verified identity and a signed, narrowly scoped SIF reader
     * before the real balance presentation can become operational.
     */
    public static function creditBalanceMode(
        string $environment,
        string|false $newMode,
        string|false $legacyPreviewFlag,
        string $dbName = '',
        string $requestHost = ''
    ): string {
        // The entire credit module stays hidden for WEB-PRE, even if the
        // runtime erroneously requests "simulation" or the future "real" mode.
        if (self::isPreproductionCreditUiContext(
            $environment,
            $dbName,
            $requestHost
        )) {
            return 'off';
        }
        if ($newMode !== false) {
            if ($newMode === 'off') {
                return 'off';
            }
            if ($newMode === 'simulation') {
                return self::trustedCreditSimulationContext(
                    $environment,
                    $dbName,
                    $requestHost
                ) ? 'simulation' : 'off';
            }
            if ($newMode === 'real') {
                return in_array(
                    $environment,
                    ['development', 'preproduction', 'production'],
                    true
                ) ? 'real' : 'off';
            }
            // Explicit empty, whitespace or unrecognized values are OFF.
            // Do not implicitly fall back to fake credit.
            return 'off';
        }

        // Existing DEV setups keep their old behavior until the new setting
        // is explicitly configured; PRE/PROD never inherit a fake balance.
        return self::simulatedCreditPreview(
            $environment,
            $legacyPreviewFlag,
            $dbName,
            $requestHost
        ) ? 'simulation' : 'off';
    }

    public static function creditBalanceModeFromEnvironment(): string
    {
        return self::creditBalanceMode(
            (string) getenv('SIF_ENV'),
            getenv('WEB_CREDIT_BALANCE_MODE'),
            getenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED'),
            (string) WebRuntimeSecrets::databaseValue('WEB_DB_NAME'),
            (string) ($_SERVER['HTTP_HOST'] ?? '')
        );
    }

    /**
     * UC-020a: an explicit Carnet Jove claim always requires server-side
     * entitlement and exact-price validation, even if the general pricing
     * cutover is disabled. Other discounts retain the existing rollout policy.
     * The strict requested discount type is checked again by the price guard.
     */
    public static function parseSubmittedDiscountType(mixed $discountType): ?int
    {
        // Numero preserves raw POST text. Validate before any numeric bind.
        if ((!is_string($discountType) && !is_int($discountType))
            || preg_match('/^(0|[1-9][0-9]{0,2})$/D', (string) $discountType) !== 1) {
            return null;
        }
        return (int) $discountType;
    }

    public static function mustValidateSubmittedDiscount(bool $pricingEnabled, mixed $discountType): bool
    {
        return $pricingEnabled || self::parseSubmittedDiscountType($discountType) === 2;
    }

    /**
     * A promotion may not fall back to client-supplied prices when the
     * authoritative WEB price validator is disabled for an environment.
     * Type validation is performed separately; malformed inputs still fail.
     */
    public static function promoBlockedByPricingRollback(
        bool $pricingEnabled, mixed $uniqueCode, mixed $meetingCode
    ): bool {
        return !$pricingEnabled && ($uniqueCode !== '' || $meetingCode !== '');
    }

    public static function pricingFromEnvironment(): bool
    {
        return self::authoritativePricing(
            (string) getenv('SIF_ENV'),
            (string) WebRuntimeSecrets::databaseValue('WEB_DB_NAME'),
            getenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED')
        );
    }

    public static function previewFromEnvironment(): bool
    {
        return self::creditBalanceModeFromEnvironment() === 'simulation';
    }
}
