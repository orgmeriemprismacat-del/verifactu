<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-080 external recipient boundary. This class never authenticates a user
 * or issues a grant: its caller must supply a fresh, server-verified UC-102
 * principal with UC-126 representation evidence where applicable.
 *
 * It never trusts an email, payment ID, enrollment ID, invoice UUID or the
 * possession of a grant token as sufficient proof of fiscal ownership.
 */
final class ExternalDocumentGrantPolicy
{
    /**
     * @param array<string,mixed> $principal Server-authenticated identity.
     * @param array<string,mixed> $grant Persistent scoped grant, not user input.
     * @return array<string,mixed> Strict invoice-specific FULL scope.
     */
    public function authorize(
        array $principal,
        array $grant,
        int $documentId,
        string $invoiceUuid,
        \DateTimeImmutable $now
    ): array {
        // The portal must use a separately authenticated and CURRENT identity
        // resolver. A bare Moodle username or an enrollment relationship is
        // not a UC-102 verified identity. Missing proof denies by default.
        if (($principal['identity_source'] ?? null) !== 'UC102_VERIFIED'
            || ($principal['identity_verified'] ?? null) !== true
            || ($principal['identity_binding_current'] ?? null) !== true) {
            $this->deny();
        }

        $type = $principal['subject_type'] ?? null;
        $subject = $principal['subject_id'] ?? null;
        $binding = $principal['identity_binding_id'] ?? null;
        if (!is_string($type) || !in_array($type, ['PERSON', 'ENTITY_REPRESENTATIVE'], true)
            || !$this->safeId($subject) || !$this->safeId($binding)) {
            $this->deny();
        }

        // The grant record is bound to one canonical subject, verification
        // receipt, fiscal invoice and document. In particular, a participant
        // in a company-funded enrollment does NOT receive its company invoice.
        if ($documentId <= 0 || $invoiceUuid === '' || ($grant['STATUS'] ?? null) !== 'ACTIVE'
            || ($grant['REVOKED_AT'] ?? null) !== null
            || ($grant['SUBJECT_TYPE'] ?? null) !== $type
            || ($grant['SUBJECT_ID'] ?? null) !== $subject
            || ($grant['IDENTITY_BINDING_ID'] ?? null) !== $binding
            || (int) ($grant['FACTURA_DOCUMENT_ID'] ?? 0) !== $documentId
            || !is_string($grant['UUID_FACTURA'] ?? null)
            || !hash_equals(strtolower($invoiceUuid), strtolower($grant['UUID_FACTURA']))) {
            $this->deny();
        }

        // Recipient identity cannot silently change while a grant remains
        // active; tie the grant to the frozen fiscal recipient without storing
        // personal tax numbers inside this access table.
        $nif = $type === 'PERSON'
            ? ($principal['verified_recipient_nif'] ?? null)
            : ($principal['verified_represented_entity_nif'] ?? null);
        $expectedHash = $grant['RECIPIENT_NIF_HASH'] ?? null;
        if (!is_string($nif) || trim($nif) === ''
            || !is_string($expectedHash)
            || preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1
            || !hash_equals($expectedHash, hash('sha256', strtoupper(trim($nif))))) {
            $this->deny();
        }

        // REPRESENTATION is a live decision, not an old email/contact record.
        // Revocation of the company relationship must immediately deny new
        // requests, even if the opaque grant remains unexpired.
        if ($type === 'ENTITY_REPRESENTATIVE') {
            if (($principal['representation_verified'] ?? null) !== true
                || ($principal['representation_current'] ?? null) !== true
                || !$this->safeId($principal['represented_entity_id'] ?? null)
                || ($principal['represented_entity_id'] ?? null) !== ($grant['REPRESENTED_ENTITY_ID'] ?? null)) {
                $this->deny();
            }
        } elseif (($grant['REPRESENTED_ENTITY_ID'] ?? null) !== null) {
            $this->deny();
        }

        $expires = $grant['EXPIRES_AT'] ?? null;
        if (!is_string($expires) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D', $expires) !== 1) {
            $this->deny();
        }
        try {
            $expiry = new \DateTimeImmutable($expires, new \DateTimeZone('UTC'));
            // PHP accepts some invalid calendar dates by normalizing them.
            // Only the exact persisted UTC timestamp is an acceptable grant.
            $parts = explode('.', $expires, 2);
            $canonical = $parts[0] . '.' . str_pad($parts[1] ?? '0', 6, '0');
            if ($expiry->format('Y-m-d H:i:s.u') !== $canonical) {
                $this->deny();
            }
        } catch (\Exception $e) {
            $this->deny();
        }
        if ($now->setTimezone(new \DateTimeZone('UTC')) >= $expiry) {
            $this->deny();
        }

        // The SIF policy remains the final gate: it still checks PDF-only,
        // invoice UUID binding and FULL. Never set all=true for an external
        // principal; a grant authorizes exactly one invoice.
        return [
            'actor_type' => $type,
            'actor_id' => $subject,
            'source_channel' => 'EXTERNAL_PORTAL',
            'invoice_scope' => ['invoices' => [$invoiceUuid => 'FULL']],
            'invoice_scope_source' => 'UC080_DOCUMENT_GRANT',
            'token_fingerprint' => $grant['TOKEN_HASH'] ?? null,
        ];
    }

    private function safeId(mixed $id): bool
    {
        return is_string($id) && $id !== '' && strlen($id) <= 120
            && preg_match('/^[A-Za-z0-9._:-]+$/D', $id) === 1;
    }

    private function deny(): never
    {
        throw SifException::forbidden('Fiscal document access denied');
    }
}
