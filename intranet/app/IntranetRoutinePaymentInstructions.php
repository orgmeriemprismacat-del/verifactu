<?php
declare(strict_types=1);

/**
 * One optional payment section for an existing, trusted staff-email template.
 *
 * Reuses the original "missatgeTextManeresPagar.php" verbatim as source.
 * The caller MUST re-read WEB immediately before enqueueing the message and
 * obtain the recipient-scoped checkout URL from the authorized UC-106 flow.
 * This class never obtains an URL, sends email, or changes any financial data.
 */
final class IntranetRoutinePaymentInstructions
{
    private const MARKER = '<!-- PRISMA_ROUTINE_PAYMENT_BLOCK -->';

    public static function append(
        string $originalHtml,
        array $economic,
        ?string $recipientCheckoutUrl,
        string $courseTitle,
        string $courseCode,
        string $editionMonth
    ): string {
        if (($economic['source'] ?? null) !== 'WEB_INSCRIPCIONS') {
            throw new RuntimeException('NOTICE_PAYMENT_SOURCE_NOT_VERIFIED', 409);
        }
        if (str_contains($originalHtml, self::MARKER)) {
            throw new RuntimeException('NOTICE_PAYMENT_BLOCK_ALREADY_APPENDED', 409);
        }
        if (($economic['status'] ?? null) === 'REVIEW') {
            throw new RuntimeException('NOTICE_PAYMENT_REVIEW_REQUIRED', 409);
        }
        if (($economic['status'] ?? null) === 'COVERED'
            && ($economic['payment_instructions_allowed'] ?? null) === false) {
            return $originalHtml;
        }
        if (($economic['status'] ?? null) !== 'PENDING'
            || ($economic['payment_instructions_allowed'] ?? null) !== true
            || !is_string($economic['amount_due'] ?? null)
            || preg_match('/^[0-9]{1,9}\.[0-9]{2}$/D', $economic['amount_due']) !== 1
            || $economic['amount_due'] === '0.00') {
            throw new RuntimeException('NOTICE_PAYMENT_SCOPE_NOT_VERIFIED', 409);
        }

        self::assertVerifiedCheckoutHost($recipientCheckoutUrl);
        if ($courseTitle === '' || strlen($courseTitle) > 500
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D', $courseCode) !== 1
            || $editionMonth === '' || strlen($editionMonth) > 80) {
            throw new RuntimeException('NOTICE_PAYMENT_COURSE_CONTEXT_INVALID', 422);
        }

        // Isolated inclusion: $missatge comes from the tracked, historical
        // template. No untrusted request data is ever evaluated as PHP/HTML.
        $template = static function (): string {
            $path = dirname(__DIR__) . '/templates/inscripcions/pagaments/missatgeTextManeresPagar.php';
            if (!is_file($path) || is_link($path)) {
                throw new RuntimeException('NOTICE_PAYMENT_TEMPLATE_UNAVAILABLE', 503);
            }
            $missatge = '';
            require $path;
            if (!is_string($missatge) || $missatge === '') {
                throw new RuntimeException('NOTICE_PAYMENT_TEMPLATE_UNAVAILABLE', 503);
            }
            return $missatge;
        };

        $escape = static fn(string $value): string =>
            htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $section = str_replace(
            ['[URL_PAGAMENT]', '[TITOL]', '[CODI_CURS]', '[MES]'],
            [$escape((string)$recipientCheckoutUrl), $escape($courseTitle),
                $escape($courseCode), $escape($editionMonth)],
            $template()
        );
        // External tab: the URL was checked against the current SIF_ENV host.
        $section = str_replace("target='_blank'",
            "target='_blank' rel='noopener noreferrer'", $section);
        if (preg_match('/\[[A-Z_]{2,}\]/', $section) === 1) {
            throw new RuntimeException('NOTICE_PAYMENT_TEMPLATE_UNRESOLVED', 503);
        }
        return $originalHtml . "\n" . self::MARKER . "\n"
            . '<p>Import pendent segons la matrícula: <strong>'
            . $escape($economic['amount_due']) . ' €</strong></p>' . "\n"
            . $section;
    }

    /**
     * Only a host/scheme safety guard. NOT proof of token validity, enrollment,
     * or recipient ownership: the future sender MUST obtain the URL directly
     * from the trusted UC-106 producer and recheck it just before SMTP.
     */
    private static function assertVerifiedCheckoutHost(?string $url): void
    {
        if (!is_string($url) || $url === '' || strlen($url) > 2048
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            throw new RuntimeException('NOTICE_PAYMENT_CHECKOUT_URL_REQUIRED', 409);
        }
        $hosts = [
            'development' => 'pay-dev.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
        ];
        $expected = $hosts[getenv('SIF_ENV') ?: ''] ?? null;
        $parts = parse_url($url);
        if ($expected === null || !is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || ($parts['host'] ?? null) !== $expected
            || !is_string($parts['path'] ?? null)
            || !str_starts_with($parts['path'], '/')
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['fragment'])) {
            throw new RuntimeException('NOTICE_PAYMENT_CHECKOUT_URL_UNTRUSTED', 409);
        }
    }
}
