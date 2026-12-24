<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Exception\AeatDeliveryUncertainException;
use Prisma\Sif\Exception\AeatNotSentException;

/**
 * One HTTP/SOAP transmission for 1..20 records.
 *
 * The caller MUST durably preassign one attempt and one distinct evidence ID
 * PER record before calling send(). This class never updates fiscal status.
 * It archives the exact same envelope/response under every attempt ID so
 * the old evidence reader can still verify a single invoice's attempt.
 *
 * Not wired into the cron until atomic queue/attempt handoff is complete.
 */
final class BatchSoapTransport
{
    private string $environment;

    public function __construct(
        private ClientCertificate $certificate,
        private EvidenceStore $evidence,
        private string $endpoint = SoapTransport::TEST_ENDPOINT,
        private ?string $caFile = null,
        private ?AeatReleaseGate $releaseGate = null
    ) {
        $this->environment = match ($endpoint) {
            SoapTransport::TEST_ENDPOINT => 'test',
            SoapTransport::PRODUCTION_ENDPOINT => 'production',
            default => throw new \InvalidArgumentException('Unsupported AEAT batch endpoint.'),
        };
        if ($this->environment === 'production') {
            if ($this->releaseGate === null) {
                throw new \InvalidArgumentException('AEAT batch production requires release gate.');
            }
            $this->releaseGate->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT);
        }
    }

    /**
     * @param array<int, array{fiscal_order:int, aeat:array}> $items
     * @param array<int, array{uuid_attempt:string,evidence_id:string}> $attempts
     * @return array{flow_wait_seconds:int,estado_envio:string,request_xml:string,lines:array<int,array>}
     */
    public function send(array $items, array $attempts, ?string $expectedEnvelopeXml = null): array
    {
        if (!\Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()) {
            throw new AeatNotSentException('AEAT_SEND_DISABLED');
        }
        (new BatchTwentyPolicy())->assertEnvelope($items);
        if (!array_is_list($attempts) || count($attempts) !== count($items)) {
            throw new AeatNotSentException('AEAT batch attempts must match every fiscal record.');
        }
        $known = [];
        foreach ($attempts as $entry) {
            $uuid = strtolower((string) ($entry['uuid_attempt'] ?? ''));
            $evidenceId = (string) ($entry['evidence_id'] ?? '');
            if (preg_match(
                '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',
                $uuid
            ) !== 1 || preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{24}$/D', $evidenceId) !== 1
                || isset($known[$uuid]) || isset($known[$evidenceId])) {
                throw new AeatNotSentException('AEAT batch attempts are invalid or reused.');
            }
            $known[$uuid] = true;
            $known[$evidenceId] = true;
        }

        $remoteStarted = false;
        $primaryEvidence = (string) $attempts[0]['evidence_id'];
        try {
            if ($this->environment === 'production') {
                $this->releaseGate->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT);
            }
            $request = (new BatchXmlCodec())->request($items);
            if ($expectedEnvelopeXml === null
                || !hash_equals(hash('sha256', $expectedEnvelopeXml), hash('sha256', $request))) {
                // Do not transmit if a journaled attempt points to different
                // envelope bytes from the exact batch being sent.
                throw new \RuntimeException('AEAT batch envelope differs from durable attempt.');
            }
            $certificateInfo = $this->certificate->inspect();
            if (!extension_loaded('curl')) {
                throw new \RuntimeException('AEAT batch cURL unavailable.');
            }
            // Do not transmit until ALL 20 (or fewer) private request bundles
            // are durably written with their preassigned independent IDs.
            foreach ($items as $index => $item) {
                $context = $attempts[$index];
                $this->evidence->beginWithId($context['evidence_id'], $request, [
                    'created_at_utc' => gmdate('c'),
                    'environment' => $this->environment === 'production' ? 'production' : 'preproduction',
                    'aeat_transport_mode' => $this->environment,
                    'release_id' => $this->environment === 'production'
                        ? $this->releaseGate?->releaseId() : null,
                    'endpoint' => $this->endpoint,
                    'batch_size' => count($items),
                    'batch_index' => $index,
                    'fiscal_order' => $item['fiscal_order'],
                    'submission_attempt_uuid' => strtolower($context['uuid_attempt']),
                    'record_hash' => $item['aeat']['record']['Huella'],
                    'certificate' => $certificateInfo,
                ]);
            }

            $curl = curl_init($this->endpoint);
            if ($curl === false) {
                throw new \RuntimeException('AEAT batch cURL handle unavailable.');
            }
            $raw = '';
            try {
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
                if (!curl_setopt_array($curl, $options)) {
                    throw new \RuntimeException('AEAT batch cURL options unavailable.');
                }
                $remoteStarted = true;
                $ok = curl_exec($curl);
                $http = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                $errno = curl_errno($curl);
                $responseHash = hash('sha256', $raw);

                // Every member needs the same immutable HTTP response evidence.
                // A write failure after remote I/O makes the WHOLE batch
                // uncertain: do not automatically resend any member.
                foreach ($attempts as $entry) {
                    $this->evidence->response($entry['evidence_id'], $raw, $http);
                }
                if ($ok === false || $http !== 200) {
                    throw new AeatDeliveryUncertainException(
                        'AEAT batch delivery result uncertain.',
                        0, null, $primaryEvidence, $responseHash, $http
                    );
                }
                $parsed = (new BatchResponseParser())->parse($raw, $items);
                foreach ($parsed['lines'] as $index => &$line) {
                    $line['response']['evidence_id'] = $attempts[$index]['evidence_id'];
                    $line['response']['evidence_http_status'] = $http;
                    $line['response']['response_sha256'] = $responseHash;
                }
                unset($line);
                return [
                    'flow_wait_seconds' => $parsed['flow_wait_seconds'],
                    'estado_envio' => $parsed['estado_envio'],
                    'request_xml' => $request,
                    'lines' => $parsed['lines'],
                ];
            } finally {
                curl_close($curl);
            }
        } catch (AeatDeliveryUncertainException $exception) {
            throw $exception;
        } catch (\Throwable $error) {
            if (!$remoteStarted) {
                throw new AeatNotSentException('AEAT batch definitely not transmitted.', 0, $error);
            }
            throw new AeatDeliveryUncertainException(
                'AEAT batch outcome requires evidence reconciliation.',
                0, $error, $primaryEvidence
            );
        }
    }
}
