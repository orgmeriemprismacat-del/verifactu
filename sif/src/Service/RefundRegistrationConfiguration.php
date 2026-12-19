<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Separate opt-in configuration; loading it does not activate existing flags. */
final class RefundRegistrationConfiguration
{
    public static function fromEnvironment(array $base): array
    {
        $keys = [];
        $keyError = false;
        $keyFile = (string) (getenv('SIF_REFUND_EVIDENCE_PUBLIC_KEYS_FILE') ?: '');
        if ($keyFile !== '') {
            try {
                RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname($keyFile));
                $keys = json_decode(RefundRegistrationEvidenceSource::readPrivateFile($keyFile, 65536), true, 16, JSON_THROW_ON_ERROR);
                if (!is_array($keys) || array_is_list($keys)) throw new \RuntimeException('Invalid key map');
            } catch (\Throwable) {
                // Defer the fail-closed error until the audited operation.
                $keys = []; $keyError = true;
            }
        }
        $roles = static fn (string $name): array => array_values(array_unique(array_filter(array_map(
            static fn (string $role): string => strtoupper(trim($role)), explode(',', (string) (getenv($name) ?: ''))
        ))));
        $base['refund_registration'] = [
            'enabled' => getenv('SIF_REFUND_REGISTRATION_ENABLED') === '1',
            // Restriction only: does not enable UC028 or authorize real refunds.
            'transitional_only' => getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY') === '1',
            'write_roles' => $roles('SIF_REFUND_REGISTRATION_WRITE_ROLES'),
            'read_roles' => $roles('SIF_REFUND_REGISTRATION_READ_ROLES'),
            'evidence_import_enabled' => getenv('SIF_REFUND_EVIDENCE_IMPORT_ENABLED') === '1',
            'evidence_import_actor' => (string) (getenv('SIF_REFUND_EVIDENCE_IMPORT_ACTOR') ?: ''),
            'evidence_http_import_enabled' => getenv('SIF_REFUND_EVIDENCE_HTTP_IMPORT_ENABLED') === '1',
            'evidence_http_import_actor' => (string) (getenv('SIF_REFUND_EVIDENCE_HTTP_IMPORT_ACTOR') ?: ''),
            'evidence_staging_dir' => (string) (getenv('SIF_REFUND_EVIDENCE_STAGING_DIR') ?: ''),
            'private_evidence_dir' => (string) (getenv('SIF_REFUND_EVIDENCE_DIR') ?: ''),
            'evidence_keys' => $keys,
            'evidence_configuration_error' => $keyError,
            'preview_ttl_seconds' => 1800,
            'notification_contacts_file' => (string) (getenv('SIF_REFUND_NOTIFICATION_CONTACTS_FILE') ?: ''),
        ];
        return $base;
    }
}
