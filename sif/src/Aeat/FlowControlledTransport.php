<?php

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Contract\AeatTransport;

/** Used under SerialWorker's DB advisory lock, including throughout network I/O. */
final class FlowControlledTransport implements AeatTransport
{
    public function __construct(private \PDO $db, private AeatTransport $transport) {}

    public function send(array $fiscalPayload): array
    {
        // Persist an operational HOLD before network I/O. If the process dies
        // or the response-dependent wait cannot be saved, a later worker must
        // NEVER fall back to the outdated 60-second deadline.
        // The normal response path replaces this HOLD with the AEAT deadline.
        $this->holdUntilDeadlineIsKnown();

        try {
            $result = $this->transport->send($fiscalPayload);
        } catch (\Throwable $error) {
            // A failed/uncertain delivery still needs a full wait after it finishes.
            try {
                $this->delay(60);
            } catch (\Throwable) {
                // Preserve the original transport outcome. The caller decides
                // RETRY vs REVIEW according to the transport exception type.
            }
            throw $error;
        }

        // Once the wrapped transport has returned, a remote result is known.
        // Operational flow-control anomalies must never turn that result into
        // a retry of the same fiscal record.
        $response = $result['response'] ?? null;
        $wait = is_array($response) ? ($response['flow_wait_seconds'] ?? 60) : 60;
        if (!is_int($wait) || $wait < 0 || $wait > 999999) {
            $wait = 60;
            if (is_array($response)) {
                $result['response']['requires_review'] = true;
                $result['response']['flow_control_warning'] = 'INVALID_FLOW_WAIT';
            }
        }

        try {
            $this->delay(max(60, $wait));
        } catch (\Throwable) {
            // The durable pre-send HOLD remains in force. Preserve the terminal
            // remote result; recovery is an explicit operational action, NOT
            // a resend or an automatic release of the flow-control gate.
            if (is_array($result['response'] ?? null)) {
                $result['response']['requires_review'] = true;
                $result['response']['flow_control_warning'] = 'FLOW_WAIT_PERSIST_FAILED';
            }
        }

        return $result;
    }

    private function holdUntilDeadlineIsKnown(): void
    {
        // MySQL DATETIME sentinel: requires an explicit operational recovery
        // if the worker dies before it can persist the real deadline.
        $stmt = $this->db->prepare(
            "UPDATE aeat_worker_state SET NEXT_SEND_AT = '9999-12-31 23:59:59' WHERE ID = 1"
        );
        $stmt->execute();
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('AEAT flow-control HOLD not persisted; refusing HTTP.');
        }
    }

    private function delay(int $seconds): void
    {
        $stmt = $this->db->prepare(
            'UPDATE aeat_worker_state SET NEXT_SEND_AT = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE ID = 1'
        );
        $stmt->execute([$seconds]);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Invalid AEAT worker state update.');
        }
    }
}
