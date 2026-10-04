<?php

namespace Prisma\Sif\Aeat;

/**
 * Fail-closed environment routing for AEAT VERI*FACTU.
 *
 * PREPRODUCTION may only call AEAT external-test endpoints.
 * PRODUCTION may only call AEAT production endpoints and additionally requires
 * an explicit release gate in runtime configuration.
 */
final class AeatEnvironmentPolicy
{
    public const TEST_ENDPOINTS = [
        'https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP',
        'https://prewww10.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP',
    ];

    public const PRODUCTION_ENDPOINTS = [
        'https://www1.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP',
        'https://www10.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP',
    ];

    public const TEST_QR_BASE = 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR';
    public const PRODUCTION_QR_BASE = 'https://www2.agenciatributaria.gob.es/wlpl/TIKE-CONT/ValidarQR';

    public function assertSubmissionAllowed(string $environment, string $endpoint, mixed $releaseGate): void
    {
        $env = $this->normalize($environment);
        $endpoint = trim($endpoint);

        if ($env === 'PREPRODUCTION') {
            if (!in_array($endpoint, self::TEST_ENDPOINTS, true)) {
                throw new \InvalidArgumentException(
                    'PREPRODUCTION may only use an AEAT external-test VERI*FACTU endpoint.'
                );
            }
            return;
        }

        if ($env === 'PRODUCTION') {
            if (!in_array($endpoint, self::PRODUCTION_ENDPOINTS, true)) {
                throw new \InvalidArgumentException(
                    'PRODUCTION may only use an AEAT production VERI*FACTU endpoint.'
                );
            }
            if (!$this->releaseApproved($releaseGate)) {
                throw new \RuntimeException(
                    'AEAT production submission is blocked until the release gate is explicitly APPROVED.'
                );
            }
            return;
        }

        throw new \RuntimeException(
            'Real AEAT submission is only enabled in PREPRODUCTION or PRODUCTION.'
        );
    }

    public function endpointAllowed(string $environment, string $endpoint, mixed $releaseGate): bool
    {
        try {
            $this->assertSubmissionAllowed($environment, $endpoint, $releaseGate);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function qrBaseUrl(string $environment): string
    {
        return match ($this->normalize($environment)) {
            'PREPRODUCTION' => self::TEST_QR_BASE,
            'PRODUCTION' => self::PRODUCTION_QR_BASE,
            default => throw new \RuntimeException(
                'AEAT QR URL is only generated for PREPRODUCTION or PRODUCTION.'
            ),
        };
    }

    public function normalize(string $environment): string
    {
        return match (strtoupper(trim($environment))) {
            'PREPROD', 'PREPRODUCTION' => 'PREPRODUCTION',
            'PROD', 'PRODUCTION' => 'PRODUCTION',
            'TEST', 'TESTING' => 'TEST',
            default => 'DEVELOPMENT',
        };
    }

    private function releaseApproved(mixed $value): bool
    {
        return strtoupper(trim((string) $value)) === 'APPROVED';
    }
}
