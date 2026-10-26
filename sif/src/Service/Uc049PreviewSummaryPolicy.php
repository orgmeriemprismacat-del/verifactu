<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-049 private preview: deny any unrecognized or unsafe response before a
 * PREVIEW/ALLOWED audit can be committed or HTTP content returned.
 * Not a sender and not proof that a mailbox may receive an invoice PDF.
 */
final class Uc049PreviewSummaryPolicy
{
    public static function assertSafe(array $review): void
    {
        $scope = $review['relation_scope'] ?? null;
        $reason = $review['reason'] ?? null;
        $pairs = [
            'SINGLE_ENROLLMENT_UNVERIFIED' => 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
            'COMPLEX_REVIEW_REQUIRED' => 'COMPLEX_FISCAL_RECEIVER_SCOPE',
        ];
        $evidence = $review['fiscal_contact_evidence'] ?? null;
        $subject = $review['subject_preview'] ?? null;
        $body = $review['text_preview'] ?? null;

        if (($review['document_integrity_verified'] ?? null) !== true
            || !is_string($evidence)
            || !in_array($evidence, [
                'NO_OPERATOR_CONFIRMATION_RECORD',
                'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            ], true)
            || !is_string($scope)
            || !array_key_exists($scope, $pairs)
            || $reason !== $pairs[$scope]
            || !is_string($subject) || $subject === ''
            || strlen($subject) > 180
            || strpbrk($subject, "\r\n\0") !== false
            || preg_match('//u', $subject) !== 1
            || preg_match('/[\\p{C}<>]/u', $subject) === 1
            || !is_string($body) || $body === ''
            || strlen($body) > 1000
            || str_contains($body, "\0")
            || preg_match('//u', $body) !== 1
            || preg_match('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F\\x7F]/', $body) === 1
            || preg_match('/[\\p{Cf}<>]/u', $body) === 1
            || ($review['recipient_authorization'] ?? null) !== 'NOT_PROVEN'
            || ($review['send_allowed'] ?? null) !== false
            || ($review['outbox_queued'] ?? null) !== false
        ) {
            throw SifException::conflict('UC049 preview summary is not authorized for display');
        }
    }
}
