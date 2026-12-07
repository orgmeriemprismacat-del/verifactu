<?php

require_once __DIR__ . '/SifInternalIncidentClient.php';

final class SifInternalNovicePromotionClient
{
    private SifInternalIncidentClient $client;

    public function __construct()
    {
        $url = trim((string) (getenv('SIF_INTERNAL_NOVICE_PROMOTION_URL') ?: ''));
        $signedPath = trim((string) (
            getenv('SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH')
                ?: '/api/novice-promotion/manage.php'
        ));

        if ($signedPath !== '/api/novice-promotion/manage.php') {
            throw new RuntimeException('UC-111 signed API path must be canonical.');
        }
        // Reuse strict HTTPS, exact host/env and no-redirect request delivery.
        $this->client = new SifInternalIncidentClient($url, $signedPath);
    }

    /** Durably bind the decision to the authenticated actor before WEB writes. */
    public function beginDecision(
        string $actorId,
        array $roles,
        string $requestId,
        int $idInsc,
        int $desiredValidat
    ): array {
        return $this->client->request($actorId, $roles, [
            'action' => 'begin_decision',
            'request_id' => trim($requestId),
            'id_insc' => $idInsc,
            'desired_validat' => $desiredValidat,
        ]);
    }

    public function projectDecision(
        string $actorId,
        array $roles,
        string $requestId,
        int $idInsc
    ): array {
        return $this->client->request($actorId, $roles, [
            'action' => 'project_decision',
            'request_id' => trim($requestId),
            'id_insc' => $idInsc,
        ]);
    }

    public function reviewEvidence(string $actorId,array $roles,int $idInsc): array
    {
        return $this->client->request($actorId,$roles,[
            'action'=>'review_evidence','id_insc'=>$idInsc,
        ]);
    }

    public function paymentAccess(string $actorId,array $roles,int $idInsc): array
    {
        return $this->client->request($actorId,$roles,[
            'action'=>'payment_access','id_insc'=>$idInsc,
        ]);
    }
}
