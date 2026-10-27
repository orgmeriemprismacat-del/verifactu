<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-102/126 server-side principal resolution for fiscal document access.
 * This is the ONLY adapter permitted to set UC102_VERIFIED fields for UC080.
 * Upstream identity comes from authenticated campus session over HMAC; the
 * fiscal identity/representation is always reloaded from a private SIF table.
 * An unverified Moodle username alone is never a fiscal recipient.
 */
final class ExternalDocumentPrincipalResolver
{
    public function resolve(
        \PDO $db,
        string $provider,
        string $origin,
        string $providerSubjectId,
        ?string $identityBindingId = null
    ): array {
        if ($db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $db->inTransaction()) {
            throw SifException::unavailable('Fiscal identity lookup requires strict PDO');
        }
        if ($provider !== 'MOODLE'
            || preg_match('/^https:\/\/[a-z0-9.-]{3,150}$/D', $origin) !== 1
            || preg_match('/^[1-9][0-9]{0,18}$/D', $providerSubjectId) !== 1) {
            throw SifException::forbidden('Fiscal identity not verified');
        }
        if ($identityBindingId !== null && !$this->validIdentifier($identityBindingId)) {
            throw SifException::forbidden('Fiscal identity binding invalid');
        }
        $stmt = $db->prepare(
            "SELECT IDENTITY_BINDING_ID, SUBJECT_TYPE, SUBJECT_ID,
                    VERIFIED_RECIPIENT_NIF, REPRESENTED_ENTITY_ID,
                    VERIFIED_REPRESENTED_ENTITY_NIF
             FROM fiscal_document_identity_binding
             WHERE PROVIDER = ? AND PROVIDER_ORIGIN = ?
               AND PROVIDER_SUBJECT_ID = ?
               AND STATUS = 'VERIFIED' AND REVOKED_AT IS NULL
               AND VALID_UNTIL > UTC_TIMESTAMP(6)
               AND (? IS NULL OR IDENTITY_BINDING_ID = ?)
             LIMIT 2"
        );
        if ($stmt === false || !$stmt->execute([
            $provider, $origin, $providerSubjectId, $identityBindingId, $identityBindingId
        ])) {
            throw SifException::unavailable('Fiscal identity lookup failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        // Zero and duplicate active bindings both fail closed; never choose
        // an arbitrary person or company from conflicting identity records.
        if (!is_array($rows) || count($rows) !== 1) {
            throw SifException::forbidden('Fiscal identity not verified');
        }
        $row = $rows[0];
        $type = $row['SUBJECT_TYPE'] ?? null;
        $id = $row['SUBJECT_ID'] ?? null;
        $binding = $row['IDENTITY_BINDING_ID'] ?? null;
        if (!in_array($type, ['PERSON', 'ENTITY_REPRESENTATIVE'], true)
            || !$this->validIdentifier($id) || !$this->validIdentifier($binding)) {
            throw SifException::forbidden('Fiscal identity not verified');
        }

        $verified = [
            'identity_source' => 'UC102_VERIFIED',
            'identity_verified' => true,
            'identity_binding_current' => true,
            'identity_binding_id' => $binding,
            'subject_type' => $type,
            'subject_id' => $id,
        ];
        if ($type === 'ENTITY_REPRESENTATIVE') {
            if (!$this->validIdentifier($row['REPRESENTED_ENTITY_ID'] ?? null)
                || !$this->validNif($row['VERIFIED_REPRESENTED_ENTITY_NIF'] ?? null)) {
                throw SifException::forbidden('Fiscal representation not verified');
            }
            $verified['representation_verified'] = true;
            $verified['representation_current'] = true;
            $verified['represented_entity_id'] = $row['REPRESENTED_ENTITY_ID'];
            $verified['verified_represented_entity_nif'] = $row['VERIFIED_REPRESENTED_ENTITY_NIF'];
        } else {
            if (!$this->validNif($row['VERIFIED_RECIPIENT_NIF'] ?? null)
                || ($row['REPRESENTED_ENTITY_ID'] ?? null) !== null) {
                throw SifException::forbidden('Fiscal identity not verified');
            }
            $verified['verified_recipient_nif'] = $row['VERIFIED_RECIPIENT_NIF'];
        }
        return $verified;
    }

    private function validIdentifier(mixed $value): bool
    {
        return is_string($value) && strlen($value) >= 1 && strlen($value) <= 120
            && preg_match('/^[A-Za-z0-9._:-]+$/D', $value) === 1;
    }

    private function validNif(mixed $value): bool
    {
        return is_string($value) && strlen($value) >= 5 && strlen($value) <= 20
            && preg_match('/^[A-Za-z0-9-]+$/D', $value) === 1;
    }
}
