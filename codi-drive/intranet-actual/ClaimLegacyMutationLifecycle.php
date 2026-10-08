<?php

require_once __DIR__ . '/SifAuthenticatedActor.php';
require_once __DIR__ . '/SifInternalDebtClaimClient.php';

final class ClaimLegacyMutationLifecycle
{
    public function __construct(
        private ?SifInternalDebtClaimClient $client = null
    ) {
        $this->client ??= new SifInternalDebtClaimClient();
    }

    public function prepare(
        $user,
        int $idInsc,
        string $stage,
        string $requestId,
        array $context = []
    ): array {
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

        $requestId = strtolower(trim($requestId));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $requestId
        ) !== 1) {
            throw new RuntimeException(
                'Identificador idempotent de reclamació no vàlid.',
                422
            );
        }

        $stage = strtoupper(trim($stage));
        if (!in_array(
            $stage,
            ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'],
            true
        )) {
            throw new RuntimeException(
                'Fase de reclamació no vàlida.',
                422
            );
        }

        $idempotencyKey = 'UC012|LEGACY|'
            . $stage
            . '|INSC:' . $idInsc
            . '|REQ:' . $requestId;

        $response = $this->client->prepareNotice(
            $actorId,
            $roles,
            $idInsc,
            $stage,
            $idempotencyKey,
            $context
        );

        $this->assertSuccessfulResponse(
            $response,
            'No s’ha pogut preparar la reclamació al SIF.'
        );

        return $response;
    }

    public function complete(
        $user,
        string $uuidEvent,
        bool $accepted,
        array $result
    ): array {
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

        $response = $this->client->completeNotice(
            $actorId,
            $roles,
            $uuidEvent,
            $accepted,
            $result
        );

        $this->assertSuccessfulResponse(
            $response,
            'No s’ha pogut completar la reclamació al SIF.'
        );

        return $response;
    }

    private function assertSuccessfulResponse(
        array $response,
        string $fallback
    ): void {
        $status = (int) ($response['_http_status'] ?? 0);
        if ($status >= 200
            && $status < 300
            && ($response['ok'] ?? false) === true
        ) {
            return;
        }

        $message = trim((string) ($response['error'] ?? ''));
        $status = $status >= 400 && $status <= 599 ? $status : 502;

        throw new RuntimeException(
            $message !== '' ? 'SIF: ' . $message : $fallback,
            $status
        );
    }
}
