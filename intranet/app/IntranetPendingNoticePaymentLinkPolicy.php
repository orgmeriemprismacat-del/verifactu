<?php
declare(strict_types=1);

/**
 * Read-only classification of existing PAY enrollment links.
 *
 * UC-106 currently issues 30-minute, signed fragments on /pagament/#v1...
 * UC-107 issues a non-expiring confirmation V2 capability only after the
 * authorised identity-verification procedure. Neither is automatically
 * acceptable for an unsolicited or delayed course-reminder email.
 *
 * This class does NOT validate HMAC/AES, issue credentials or unlock sending.
 */
final class IntranetPendingNoticePaymentLinkPolicy
{
    public static function inspect(?string $url): array
    {
        if ($url === null || $url === '') {
            return ['kind'=>'MISSING','safe_for_reminder_email'=>false];
        }
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url) === 1 || str_contains($url, chr(92))) {
            return self::invalid();
        }
        $hosts = [
            'development'=>'pay-dev.prisma.cat',
            'preproduction'=>'pay-pre.prisma.cat',
            'production'=>'pay.prisma.cat',
        ];
        $host = $hosts[(string)getenv('SIF_ENV')] ?? null;
        $parts = parse_url($url);
        if ($host === null || !is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || ($parts['host'] ?? null) !== $host
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['query'])
            || !is_string($parts['path'] ?? null)
            || !is_string($parts['fragment'] ?? null)
            || $url !== 'https://' . $host . $parts['path'] . '#' . $parts['fragment']) {
            return self::invalid();
        }

        $fragment = $parts['fragment'];
        if ($parts['path'] === '/pagament/'
            && preg_match('/^v1\.[1-9][0-9]*\.[1-9][0-9]*\.[1-9][0-9]*\.[A-Za-z0-9_-]{43}$/D',
                $fragment) === 1) {
            return [
                'kind'=>'UC106_SHORT_LIVED',
                'safe_for_reminder_email'=>false,
                'maximum_ttl_seconds'=>1800,
                'reason'=>'SHORT_LIVED_CHECKOUT_NOT_FOR_DELAYED_EMAIL',
            ];
        }
        if ($parts['path'] === '/confirmacio/'
            && preg_match('/^uc107v2\.[A-Za-z0-9_-]{39,240}$/D',$fragment) === 1) {
            return [
                'kind'=>'UC107_STAFF_VERIFICATION_REQUIRED',
                'safe_for_reminder_email'=>false,
                'reason'=>'IDENTITY_VERIFICATION_AND_OWNER_SCOPE_REQUIRED',
            ];
        }
        return self::invalid();
    }

    /** No approved durable, access-code-protected course reminder URL exists yet. */
    public static function assertEmailSafe(?string $url): never
    {
        $classification = self::inspect($url);
        throw new RuntimeException(
            match ($classification['kind']) {
                'UC106_SHORT_LIVED' => 'NOTICE_PAYMENT_UC106_TOKEN_TOO_SHORT_FOR_EMAIL',
                'UC107_STAFF_VERIFICATION_REQUIRED' => 'NOTICE_PAYMENT_UC107_NEEDS_VERIFIED_HOLDER',
                'MISSING' => 'NOTICE_PAYMENT_EMAIL_LINK_MISSING',
                default => 'NOTICE_PAYMENT_EMAIL_URL_NOT_APPROVED',
            }, 409
        );
    }

    private static function invalid(): array
    {
        return ['kind'=>'UNRECOGNIZED','safe_for_reminder_email'=>false];
    }
}
