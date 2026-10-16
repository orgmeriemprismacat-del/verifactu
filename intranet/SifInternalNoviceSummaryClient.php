<?php

declare(strict_types=1);

require_once __DIR__ . '/SifInternalIncidentClient.php';

/** UC-111 read-only PAY bridge with strict same-environment HTTPS/HMAC. */
final class SifInternalNoviceSummaryClient
{
    private SifInternalIncidentClient $transport;

    public function __construct()
    {
        $url = trim((string) (getenv('SIF_INTERNAL_NOVICE_PROMOTION_SUMMARY_URL') ?: ''));
        $this->transport = new SifInternalIncidentClient(
            $url, '/api/novice-promotion/summary.php'
        );
    }

    public function byIdentity(string $actorId, array $roles, string $identity): array
    {
        $identity = trim($identity);
        if ($identity === '' || strlen($identity) > 30
            || preg_match('/^[[:alnum:]. _-]+$/uD', $identity) !== 1) {
            throw new InvalidArgumentException('Invalid identity for private SIF lookup.', 422);
        }

        $reply = $this->transport->request($actorId, $roles, [
            'action' => 'summary_by_identity',
            'identity' => $identity,
        ]);
        if (($reply['_http_status'] ?? null) !== 200
            || ($reply['ok'] ?? null) !== true
            || !is_array($reply['rights'] ?? null)) {
            throw new RuntimeException('SIF promotion summary lookup unavailable.', 503);
        }
        return $reply['rights'];
    }
}
