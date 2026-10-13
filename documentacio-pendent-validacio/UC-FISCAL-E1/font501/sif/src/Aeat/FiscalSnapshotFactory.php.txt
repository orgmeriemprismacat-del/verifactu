<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Exception\SifException;

/**
 * Freezes the complete fiscal input before any AEAT field is generated.
 *
 * Commercial flows may provide business/tax data, but they must never provide
 * native AEAT field trees. Runtime issuer/system identity is copied into this
 * snapshot once and then treated as immutable evidence.
 */
final class FiscalSnapshotFactory
{
    public function freeze(
        array $payload,
        string $invoiceNumber,
        \DateTimeImmutable $issuedAt
    ): array {
        foreach (['aeat_fields', 'aeat_header', 'aeat'] as $forbidden) {
            if (array_key_exists($forbidden, $payload)) {
                throw SifException::validation(
                    'Caller-supplied AEAT structures are forbidden; the central fiscal mapper owns them'
                );
            }
        }

        $identity = $this->runtimeIdentity();

        $snapshot = [
            'version' => 1,
            'invoice' => [
                'number' => $invoiceNumber,
                'type' => (string) $payload['type'],
                'issued_at' => $issuedAt->format(\DateTimeInterface::ATOM),
                'operation_date' => $payload['operation_date'] ?? null,
                'description' => $payload['operation_description']
                    ?? $payload['description']
                    ?? null,
                'billing' => $payload['billing'],
                'totals' => $payload['totals'],
                'lines' => $payload['lines'],
                'rectification' => $payload['rectification'] ?? null,
                'source_channel' => (string) $payload['source_channel'],
                'source_type' => $this->sourceType($payload),
            ],
            'issuer' => $identity['issuer'],
            'system' => $identity['system'],
        ];

        $commercialTax = $this->commercialTaxEvidence($payload);
        if ($commercialTax !== null) {
            $snapshot['commercial_tax'] = $commercialTax;
        }

        return $snapshot;
    }

    private function commercialTaxEvidence(array $payload): ?array
    {
        $snapshot = $payload['commercial_tax_snapshot'] ?? null;
        if ($snapshot === null) {
            return null;
        }
        if (!is_array($snapshot) || $snapshot === []) {
            throw SifException::validation('Commercial tax evidence must be a non-empty object');
        }

        $uuidOperation = strtolower(trim((string) ($payload['uuid_operation'] ?? '')));
        $sha256 = strtolower(trim((string) ($payload['commercial_tax_snapshot_sha256'] ?? '')));
        if ($uuidOperation === '' || preg_match('/^[0-9a-f-]{36}$/D', $uuidOperation) !== 1) {
            throw SifException::validation('Commercial tax evidence requires a valid operation UUID');
        }
        if (preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1) {
            throw SifException::validation('Commercial tax evidence requires a valid snapshot hash');
        }

        return [
            'uuid_operation' => $uuidOperation,
            'snapshot_sha256' => $sha256,
            'snapshot' => $snapshot,
        ];
    }

    private function runtimeIdentity(): array
    {
        $qualified = in_array(
            strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT'))),
            ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'],
            true
        );

        $issuerNif = $this->runtimeValue(
            'SIF_ISSUER_NIF',
            'G00000000',
            $qualified
        );
        $issuerName = $this->runtimeValue(
            'SIF_ISSUER_NAME',
            'Associacio PrisMa',
            $qualified
        );
        if ($qualified && strtoupper($issuerNif) === 'G00000000') {
            throw SifException::validation(
                'Placeholder issuer NIF is forbidden in qualified AEAT environments'
            );
        }
        $systemName = $this->runtimeValue(
            'SIF_AEAT_SYSTEM_NAME',
            'SIF PrisMa',
            $qualified
        );
        $systemId = $this->runtimeValue(
            'SIF_AEAT_SYSTEM_ID',
            'PM',
            $qualified
        );
        $systemVersion = $this->runtimeValue(
            'SIF_AEAT_SYSTEM_VERSION',
            'dev',
            $qualified
        );
        $installationId = $this->runtimeValue(
            'SIF_AEAT_INSTALLATION_ID',
            'LOCAL',
            $qualified
        );

        $producerNif = trim((string) (getenv('SIF_AEAT_SYSTEM_PRODUCER_NIF') ?: $issuerNif));
        $producerName = trim((string) (getenv('SIF_AEAT_SYSTEM_PRODUCER_NAME') ?: $issuerName));

        if ($producerNif === '' || $producerName === '') {
            throw SifException::validation('Missing AEAT system producer identity');
        }

        return [
            'issuer' => [
                'name' => $issuerName,
                'nif' => strtoupper($issuerNif),
            ],
            'system' => [
                'producer_name' => $producerName,
                'producer_nif' => strtoupper($producerNif),
                'name' => $systemName,
                'id' => $systemId,
                'version' => $systemVersion,
                'installation_id' => $installationId,
            ],
        ];
    }

    private function runtimeValue(string $name, string $developmentDefault, bool $required): string
    {
        $value = trim((string) (getenv($name) ?: ''));

        if ($value !== '') {
            return $value;
        }

        if ($required) {
            throw SifException::validation("Missing required AEAT runtime setting {$name}");
        }

        return $developmentDefault;
    }

    private function sourceType(array $payload): string
    {
        $value = trim((string) ($payload['source_type'] ?? ''));
        if ($value !== '') {
            return strtoupper($value);
        }

        $firstLine = $payload['lines'][0] ?? null;
        if (is_array($firstLine)) {
            $value = trim((string) ($firstLine['source_type'] ?? ''));
            if ($value !== '') {
                return strtoupper($value);
            }
        }

        $firstRelation = $payload['relations'][0] ?? null;
        if (is_array($firstRelation)) {
            $value = trim((string) ($firstRelation['source_type'] ?? ''));
            if ($value !== '') {
                return strtoupper($value);
            }
        }

        return 'INVOICE';
    }
}
