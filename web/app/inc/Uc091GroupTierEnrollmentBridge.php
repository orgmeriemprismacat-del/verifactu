<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc091GroupTierQuoteReader.php');
require_once PrismaWebLayout::path('inc/Uc091GroupTierQuoteSeal.php');
require_once PrismaWebLayout::path('inc/Uc091GroupTierQuoteJournal.php');
require_once PrismaWebLayout::path('inc/Uc091GroupQuoteAcceptance.php');
require_once PrismaWebLayout::path('inc/Uc091GroupQuotePresentationGate.php');

/**
 * Integration seam for the UC-118 owner, not a standalone HTTP endpoint.
 *
 * Precondition: the owner has already authenticated the form and obtained the
 * initial quote from the WEB server (never from POST); the authoritative
 * member insertions and group_enrollment_attempts are in the SAME open
 * REPEATABLE READ InnoDB transaction. Invoke before COMMIT, after inserts.
 */
final class Uc091GroupTierEnrollmentBridge
{
    /**
     * Strict WEB integration entrypoint: a previous server-rendered summary
     * must have been bound to this session before POST. The GET quote carries
     * group_quoted_snapshot_sha256 (UC118 groupQuotedSnapshotHash); POST may
     * additionally carry its DIFFERENT final enrollment PAYLOAD_SHA256.
     * Those two hashes must never be substituted for each other.
     *
     * Call after authoritative members and enrollment journal INSERT and
     * before their single COMMIT, with CSRF/actor validated by the controller.
     */
    public static function stageFromConfirmedSummary(
        mysqli $db,
        array $serverPresentationSession,
        int $idpag,
        string $requestKey,
        array $currentServerQuote,
        array $actualPersistedMemberIds,
        string $acceptanceToken,
        string $authenticatedSessionId,
        string $hmacSecret,
        int $now,
        ?ConnexioBBDDSTMT $transactionOwner = null
    ): string {
        $confirmedQuote = Uc091GroupQuotePresentationGate::verifySubmitted(
            $serverPresentationSession, $acceptanceToken,
            $currentServerQuote, $requestKey,
            $authenticatedSessionId, $hmacSecret, $now
        );
        if (!is_string($confirmedQuote['group_payload_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D',
                $confirmedQuote['group_payload_sha256']) !== 1) {
            throw new DomainException('UC091 final enrollment hash is missing after display');
        }
        return self::stageAccepted(
            $db, $idpag, $requestKey, $confirmedQuote,
            $actualPersistedMemberIds, $acceptanceToken,
            $authenticatedSessionId, $hmacSecret, $now, $transactionOwner
        );
    }

    public static function stageAccepted(
        mysqli $db,
        int $idpag,
        string $requestKey,
        array $originalServerQuote,
        array $actualPersistedMemberIds,
        string $acceptanceToken,
        string $authenticatedSessionId,
        string $hmacSecret,
        int $now,
        ?ConnexioBBDDSTMT $transactionOwner = null
    ): string {
        $edition = $originalServerQuote['edition'] ?? null;
        if (!is_array($edition) || !is_string($edition['course_code'] ?? null)
            || !is_int($edition['year'] ?? null)
            || !is_string($edition['month'] ?? null)
            || count($actualPersistedMemberIds) < 3
            || !is_string($originalServerQuote['group_quoted_snapshot_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D',
                $originalServerQuote['group_quoted_snapshot_sha256']) !== 1
            || !is_string($originalServerQuote['group_payload_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D',
                $originalServerQuote['group_payload_sha256']) !== 1) {
            throw new InvalidArgumentException('UC-091 cannot stage incomplete group offer');
        }

        // This must be a token actually returned from an authenticated
        // explicit quote confirmation handler. The caller must still prove
        // session/CSRF/actor and show the amounts; an issued token alone
        // is not evidence of legal consent or a financial transaction.
        Uc091GroupQuoteAcceptance::verify(
            $acceptanceToken, $originalServerQuote, $requestKey,
            $authenticatedSessionId, $hmacSecret, $now
        );

        // Compare against freshly locked authoritative WEB tables; never
        // reconstruct or accept a replacement from browser-supplied amounts.
        $fresh = Uc091GroupTierQuoteReader::preview(
            $db, $edition['course_code'], $edition['year'], $edition['month'],
            count($actualPersistedMemberIds), true, $transactionOwner
        );
        $original = Uc091GroupTierQuoteSeal::seal(
            $originalServerQuote, $actualPersistedMemberIds
        );
        Uc091GroupTierQuoteSeal::assertCurrentMatches(
            $original, $fresh, $actualPersistedMemberIds
        );

        // Locks and verifies the committed-intent REQUEST_KEY + IDPAG and
        // member rows, then inserts the immutable initial quote into the
        // caller's existing transaction. NO outer COMMIT or automatic retry.
        return Uc091GroupTierQuoteJournal::stageInitial(
            $db, $idpag, $requestKey, $original,
            $acceptanceToken, $authenticatedSessionId, $hmacSecret, $now,
            $transactionOwner
        );
    }
}
