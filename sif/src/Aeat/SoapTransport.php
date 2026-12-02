<?php

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Exception\AeatDeliveryUncertainException;
use Prisma\Sif\Exception\AeatNotSentException;

/** SOAP 1.1 over cURL/mTLS. No network access in construction or preview. */
final class SoapTransport implements AeatTransport
{
    public const TEST_ENDPOINT = 'https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP';
    public const PRODUCTION_ENDPOINT = 'https://www1.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP';
    public const PROD_ENDPOINT = self::PRODUCTION_ENDPOINT;

    private string $targetEnvironment;

    public function __construct(
        private ClientCertificate $certificate,
        private EvidenceStore $evidence,
        private string $endpoint = self::TEST_ENDPOINT,
        private ?string $caFile = null,
        private ?AeatReleaseGate $releaseGate = null
    ) {
        if ($endpoint === self::TEST_ENDPOINT) {
            $this->targetEnvironment = 'test';
            return;
        }

        if ($endpoint === self::PRODUCTION_ENDPOINT) {
            if ($releaseGate === null) {
                throw new \InvalidArgumentException(
                    'AEAT production endpoint requires an explicit release gate.'
                );
            }
            $releaseGate->assertProductionAllowed(self::PRODUCTION_ENDPOINT);
            $this->targetEnvironment = 'production';
            return;
        }

        throw new \InvalidArgumentException('Unsupported AEAT VERI*FACTU endpoint.');
    }

    /**
     * Target context used by the fiscal submission-attempt ledger.
     * This is metadata only; authorization is rechecked inside send().
     *
     * @return array{environment:string, release_id:?string}
     */
    public function submissionLedgerContext(): array
    {
        return [
            'environment' => $this->targetEnvironment === 'production' ? 'production' : 'preproduction',
            'release_id' => $this->targetEnvironment === 'production'
                ? $this->releaseGate?->releaseId()
                : null,
        ];
    }

    public function send(array $fiscalPayload): array
    {
        if (!\Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()) {
            throw new AeatNotSentException('AEAT_SEND_DISABLED');
        }
        $remoteStarted = false;
        try {
            if ($this->targetEnvironment === 'production') {
                if ($this->releaseGate === null) {
                    throw new \RuntimeException('AEAT production release gate is unavailable.');
                }
                // Re-check at delivery time so revoking the release file stops a
                // transport instance that was constructed while the gate was open.
                $this->releaseGate->assertProductionAllowed(self::PRODUCTION_ENDPOINT);
            }

            $snapshot = $fiscalPayload['aeat'] ?? null;
            if (!is_array($snapshot)) {
                throw new \RuntimeException('Legacy/internal payload cannot be sent to AEAT.');
            }

            $attemptContext = $fiscalPayload['_sif_submission_attempt'] ?? null;
            if (!is_array($attemptContext)) {
                throw new \RuntimeException(
                    'AEAT transport requires a preassigned submission attempt context.'
                );
            }
            $attemptUuid = strtolower(trim((string) ($attemptContext['uuid_attempt'] ?? '')));
            $evidenceId = trim((string) ($attemptContext['evidence_id'] ?? ''));
            if (preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
                $attemptUuid
            ) !== 1 || preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{24}$/D', $evidenceId) !== 1) {
                throw new \RuntimeException('AEAT submission attempt context is invalid.');
            }

            $request = (new XmlCodec())->request($snapshot);
            $certificateInfo = $this->certificate->inspect();
            if (!extension_loaded('curl')) {
                throw new \RuntimeException('AEAT transport requires cURL.');
            }
            $attempt = $this->evidence->beginWithId($evidenceId, $request, [
                'created_at_utc' => gmdate('c'),
                'environment' => $this->targetEnvironment === 'production' ? 'production' : 'preproduction',
                'aeat_transport_mode' => $this->targetEnvironment,
                'release_id' => $this->targetEnvironment === 'production'
                    ? $this->releaseGate?->releaseId()
                    : null,
                'endpoint' => $this->endpoint,
                'fiscal_order' => $fiscalPayload['fiscal_order'] ?? null,
                'uuid_factura' => $fiscalPayload['uuid_factura'] ?? null,
                'submission_attempt_uuid' => $attemptUuid,
                'record_hash' => $snapshot['record']['Huella'],
                'certificate' => $certificateInfo,
            ]);
            $curl = curl_init($this->endpoint);
            $raw = '';
            $options = [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $request,
                CURLOPT_HTTPHEADER => ['Content-Type: text/xml; charset=utf-8', 'SOAPAction: ""'],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 45,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$raw): int {
                    if (strlen($raw) + strlen($chunk) > 8 * 1024 * 1024) {
                        return 0;
                    }
                    $raw .= $chunk;
                    return strlen($chunk);
                },
            ] + $this->certificate->curlOptions();
            if ($this->caFile !== null) {
                $options[CURLOPT_CAINFO] = $this->caFile;
            }
            try {
                curl_setopt_array($curl, $options);
                $remoteStarted = true;
                $ok = curl_exec($curl);
                $http = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                $errno = curl_errno($curl);
                $responseSha256 = hash('sha256', $raw);
                try {
                    $this->evidence->response($attempt, $raw, $http);
                } catch (\Throwable $error) {
                    throw new AeatDeliveryUncertainException(
                        'AEAT response evidence could not be persisted; evidence=' . $attempt,
                        0,
                        $error,
                        $attempt,
                        $responseSha256,
                        $http
                    );
                }
                if ($ok === false || $http !== 200) {
                    try {
                        $this->evidence->failure($attempt, 'CURL_' . $errno . '_HTTP_' . $http);
                    } catch (\Throwable) {
                        // The protected request/response attempt id still identifies the uncertain delivery.
                    }
                    throw new AeatDeliveryUncertainException(
                        'AEAT delivery uncertain; evidence=' . $attempt,
                        0,
                        null,
                        $attempt,
                        $responseSha256,
                        $http
                    );
                }
                try {
                    $result = (new ResponseParser())->parse($raw, $snapshot);
                } catch (\Throwable $error) {
                    try {
                        $this->evidence->failure($attempt, 'INVALID_SOAP_RESPONSE');
                    } catch (\Throwable) {
                        // Preserve the original parsing failure as the cause of the uncertain outcome.
                    }
                    throw new AeatDeliveryUncertainException(
                        'AEAT response requires review; evidence=' . $attempt,
                        0,
                        $error,
                        $attempt,
                        $responseSha256,
                        $http
                    );
                }
                $result['request_xml'] = $request;
                $result['response']['evidence_id'] = $attempt;
                $result['response']['evidence_http_status'] = $http;
                $result['response']['response_sha256'] = $responseSha256;
                return $result;
            } finally {
                curl_close($curl);
            }
        } catch (AeatDeliveryUncertainException $error) {
            throw $error;
        } catch (\Throwable $error) {
            if (!$remoteStarted) {
                throw new AeatNotSentException($error->getMessage(), 0, $error);
            }
            throw new AeatDeliveryUncertainException('AEAT delivery outcome is uncertain', 0, $error);
        }
    }
}
