<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc118GroupCurrentPriceGuard.php';
require_once __DIR__ . '/Uc091GroupTierQuoteReader.php';
require_once __DIR__ . '/Uc091GroupQuotePresentationGate.php';
require_once __DIR__ . '/Uc091GroupTierEnrollmentBridge.php';

/**
 * UC-118 -> UC-091: the displayed WEB group quote has one stable commercial
 * digest. The POST-only enrollment hash is separate, and is verified against
 * group_enrollment_attempts under the SAME enrollment COMMIT.
 *
 * This adapter does not issue IDPAG, email, payment or invoice.
 */
final class Uc118Uc091GroupHandoff
{
    private const SESSION_SLOT = 'uc091_presented_group_quote_v2';

    public static function signingSecret(): string
    {
        $secret = getenv('UC091_GROUP_QUOTE_HMAC_SECRET');
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('UC091_GROUP_HMAC_CONFIG_UNAVAILABLE');
        }
        return $secret;
    }

    /** Authoritative WEB database read, always before any SMTP or reservation. */
    public static function readCurrentQuote(mysqli $db, array $context): array
    {
        self::assertContext($context);
        $quote = Uc091GroupTierQuoteReader::preview(
            $db, $context['course'], $context['year'],
            $context['month'], $context['member_count']
        );
        $quote['group_quoted_snapshot_sha256'] = $context['commercial_sha256'];
        self::assertCommercialIdentity($context, $quote);
        return $quote;
    }

    /** Check the exact cents and tariff ID from the previously shown UC-118 summary. */
    public static function assertCommercialIdentity(array $context, array $quote): void
    {
        self::assertContext($context);
        $edition = $quote['edition'] ?? null;
        $pricing = $quote['pricing'] ?? null;
        $participant = $quote['participant'] ?? null;
        if (!is_array($edition) || !is_array($pricing) || !is_array($participant)
            || ($edition['course_code'] ?? null) !== $context['course']
            || ($edition['year'] ?? null) !== $context['year']
            || ($edition['month'] ?? null) !== $context['month']
            || ($edition['id_preu'] ?? null) !== $context['price_id']
            || ($pricing['id_preu'] ?? null) !== $context['price_id']
            || ($pricing['participant_count'] ?? null) !== $context['member_count']
            || ($pricing['source'] ?? null) !== 'descomptes_grup'
            || ($quote['group_quoted_snapshot_sha256'] ?? null) !== $context['commercial_sha256']
        ) {
            throw new DomainException('UC118_UC091_COMMERCIAL_MISMATCH');
        }
        try {
            $base = Uc118GroupCurrentPriceGuard::cents($context['unit_base']);
            $unit = Uc118GroupCurrentPriceGuard::cents($context['unit_group']);
            $quotedBase = Uc118GroupCurrentPriceGuard::cents($participant['IMPORT_BASE'] ?? null);
            $quotedUnit = Uc118GroupCurrentPriceGuard::cents($participant['TOTAL'] ?? null);
            $sourceBase = Uc118GroupCurrentPriceGuard::cents($pricing['unit_base_amount'] ?? null);
            $sourceUnit = Uc118GroupCurrentPriceGuard::cents($pricing['unit_group_amount'] ?? null);
            $quotedDiscount = Uc118GroupCurrentPriceGuard::cents($participant['DESC_IMPORT'] ?? null);
            $quotedTotal = Uc118GroupCurrentPriceGuard::cents($quote['group_total'] ?? null);
            if ($base <= 0 || $unit <= 0 || $unit > $base
                || $base !== $quotedBase || $unit !== $quotedUnit
                || $sourceBase !== $base || $sourceUnit !== $unit
                || !is_string($pricing['rule_hash'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $pricing['rule_hash']) !== 1
                || $quotedDiscount !== $base - $unit
                || $quotedTotal !== $unit * $context['member_count']
            ) {
                throw new DomainException('UC118_UC091_COMMERCIAL_MISMATCH');
            }
        } catch (RuntimeException $error) {
            throw new DomainException('UC118_UC091_COMMERCIAL_MISMATCH', 0, $error);
        }
    }

    /** A prior GET must have issued the HMAC; no POST may issue its own token. */
    public static function present(array &$session, array $context, array $quote, string $sessionId, int $now): string
    {
        self::assertCommercialIdentity($context, $quote);
        return Uc091GroupQuotePresentationGate::present(
            $session, $quote, $context['request_key'], $sessionId, self::signingSecret(), $now
        );
    }

    /** Verify BEFORE any IDPAG reservation or SMTP; retain only session evidence. */
    public static function verifyPost(
        array $session, array $context, array $quote, mixed $token,
        string $sessionId, int $now
    ): array {
        self::assertCommercialIdentity($context, $quote);
        if (!is_string($token) || strlen($token) > 2048) {
            throw new DomainException('UC118_UC091_PRESENTATION_REQUIRED');
        }
        $secret = self::signingSecret();
        $confirmed = Uc091GroupQuotePresentationGate::verifySubmitted(
            $session, $token, $quote, $context['request_key'],
            $sessionId, $secret, $now
        );
        return [
            'request_key' => $context['request_key'],
            'commercial_sha256' => $context['commercial_sha256'],
            'quote' => $confirmed,
            'presentation_session' => [self::SESSION_SLOT => $session[self::SESSION_SLOT] ?? null],
            'token' => $token,
            'session_id' => $sessionId,
            // Only an in-request local variable. Never serialize this into WEB session.
            'secret' => $secret,
        ];
    }

    /**
     * Caller must already have inserted group_enrollment_attempts and ALL
     * inscripcions in its active REPEATABLE READ InnoDB transaction.
     * Never COMMIT here and never retry after a potentially sent SMTP.
     */
    public static function stageBeforeCommit(
        mysqli $db, mixed $handoff, int $idpag,
        string $requestKey, string $finalPayloadHash, array $insertedIds
    ): string {
        if (!is_array($handoff)
            || !is_string($handoff['request_key'] ?? null)
            || !hash_equals($handoff['request_key'], $requestKey)
            || !is_string($handoff['commercial_sha256'] ?? null)
            || !is_array($handoff['quote'] ?? null)
            || ($handoff['quote']['group_quoted_snapshot_sha256'] ?? null) !== $handoff['commercial_sha256']
            || !is_array($handoff['presentation_session'] ?? null)
            || !is_string($handoff['token'] ?? null)
            || !is_string($handoff['session_id'] ?? null)
            || !is_string($handoff['secret'] ?? null)
            || strlen($handoff['secret']) < 32
            || preg_match('/^[a-f0-9]{64}$/D', $finalPayloadHash) !== 1
            || $idpag <= 0
            || count($insertedIds) < 3
            || count($insertedIds) > 2000
            || !array_is_list($insertedIds)
        ) {
            throw new DomainException('UC118_UC091_HANDOFF_INVALID');
        }
        $quote = $handoff['quote'];
        // This final hash is intentionally NOT signed in the previous GET.
        // The UC-091 journal compares it with the real enrollment attempt.
        $quote['group_payload_sha256'] = $finalPayloadHash;
        return Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary(
            $db, $handoff['presentation_session'], $idpag, $requestKey,
            $quote, $insertedIds, $handoff['token'],
            $handoff['session_id'], $handoff['secret'], time()
        );
    }

    public static function invalidate(array &$session): void
    {
        Uc091GroupQuotePresentationGate::invalidate($session);
    }

    private static function assertContext(array $context): void
    {
        if (!is_string($context['request_key'] ?? null)
            || preg_match('/^[a-f0-9]{32}$/D', $context['request_key']) !== 1
            || !is_string($context['commercial_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $context['commercial_sha256']) !== 1
            || !is_string($context['course'] ?? null)
            || !preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $context['course'])
            || !is_int($context['year'] ?? null)
            || $context['year'] < 2000 || $context['year'] > 2200
            || !is_string($context['month'] ?? null)
            || !preg_match('/^[A-Za-z0-9]{1,2}$/D', $context['month'])
            || !is_int($context['price_id'] ?? null) || $context['price_id'] < 1
            || !is_int($context['member_count'] ?? null)
            || $context['member_count'] < 3 || $context['member_count'] > 2000
            || !is_string($context['unit_base'] ?? null)
            || !is_string($context['unit_group'] ?? null)
        ) {
            throw new DomainException('UC118_UC091_CONTEXT_INVALID');
        }
    }
}
