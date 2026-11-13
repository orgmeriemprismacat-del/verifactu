<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/**
 * UC-016 GRUP: initial signed form travels WEB -> PAY, while the next
 * CSRF-protected billing confirmation and Redsys handoff stay on PAY.
 * Never infer trusted origins from unvalidated browser headers.
 */
final class GroupBillingHandoffPolicy
{
    public static function assertPost(array $server, mixed $confirmationFlag): bool
    {
        if ($confirmationFlag !== null && $confirmationFlag !== '1') {
            throw new RuntimeException('GROUP_BILLING_PHASE_INVALID', 403);
        }
        $confirmed = $confirmationFlag === '1';
        $payOrigin = PrismaPayUrls::base();
        $payHost = parse_url($payOrigin, PHP_URL_HOST);
        $host = $server['HTTP_HOST'] ?? null;
        $origin = $server['HTTP_ORIGIN'] ?? '';
        $site = $server['HTTP_SEC_FETCH_SITE'] ?? '';
        if (($server['REQUEST_METHOD'] ?? null) !== 'POST'
            || !is_string($host) || strtolower($host) !== $payHost
            || !is_string($origin) || !is_string($site)) {
            throw new RuntimeException('GROUP_BILLING_ORIGIN_INVALID', 403);
        }

        // Stage 2 is a PAY page posting back to itself after a CSRF challenge.
        // Missing/opaque Origin is tolerated ONLY when browser Fetch Metadata
        // explicitly identifies same-origin navigation (no cross-site fallback).
        if (($origin === $payOrigin && in_array($site, ['', 'same-origin'], true))
            || (($origin === '' || $origin === 'null') && $site === 'same-origin')) {
            return $confirmed;
        }
        if (!$confirmed) {
            // Stage 1 is a signed WEB form, not a same-origin PAY page.
            // WEB-TEST is intentionally unsupported until an origin is approved.
            try {
                $webOrigin = PrismaPayUrls::webBase();
            } catch (RuntimeException) {
                throw new RuntimeException('GROUP_BILLING_WEB_ORIGIN_UNAVAILABLE', 403);
            }
            if ($origin === $webOrigin && in_array($site, ['', 'same-site'], true)) {
                return false;
            }
        }
        throw new RuntimeException('GROUP_BILLING_ORIGIN_INVALID', 403);
    }

    /** Reject PHP array/boolean inputs before any HMAC, money or DB operation. */
    public static function formString(array $post, string $name, int $maxBytes): string
    {
        $value = $post[$name] ?? null;
        if (!is_string($value) || $value === '' || $maxBytes < 1
            || strlen($value) > $maxBytes) {
            throw new RuntimeException('GROUP_BILLING_FORM_FIELD_INVALID');
        }
        return $value;
    }

    /** Input name "nif" is the editable payer-document field on WEB. */
    public static function declaredPayer(array $post, array $defaultBilling): array
    {
        // The WEB form may leave the initial editable cardholder name blank.
        // Preserve the prior responsible-name preview; confirmation still
        // requires explicit payer review/CSRF on PAY before any SIF intent.
        $rawName = $post['nom-titular'] ?? '';
        // Keep an upper byte-bound while allowing up to 150 UTF-8 scalars;
        // GroupBillingConfirmation::normalizePayer enforces that actual limit.
        if (!is_string($rawName) || strlen($rawName) > 600) {
            throw new RuntimeException('GROUP_BILLING_PAYER_NAME_INVALID');
        }
        $name = trim($rawName);
        $document = self::formString($post, 'nif', 30);
        $defaultName = $defaultBilling['name'] ?? null;
        if ($name === '') {
            if (!is_string($defaultName) || trim($defaultName) === '') {
                throw new RuntimeException('GROUP_BILLING_PAYER_NAME_MISSING');
            }
            $name = trim($defaultName);
        }
        return [
            'name' => $name,
            'document' => $document,
        ];
    }
}
