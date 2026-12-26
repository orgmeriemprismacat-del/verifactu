<?php

require_once __DIR__ . '/SifAuthenticatedActor.php';

final class SifLegacyInvoiceMutationGuard
{
    public function __construct(
        private ?SifInternalApiClient $client = null
    ) {
    }

    public function assertLegacyMutationAllowed($user, $legacyInvoiceId): void
    {
        $this->assertProtectionEnabled();

        $this->assertQueryProtectionReady();

        $invoiceId = $this->positiveLegacyId(
            $legacyInvoiceId,
            'Identificador de factura llegat no vàlid'
        );

        [$actorId, $roles] = $this->actor($user);
        $client = $this->client ?? new SifInternalApiClient();

        if ($this->hasSifInvoice(
            $client,
            $actorId,
            $roles,
            [
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_ids' => [$invoiceId],
            ]
        )) {
            $this->blocked();
        }

        $legacyRelation = $this->legacyInvoiceRelation($invoiceId);
        if ($legacyRelation !== null
            && $this->hasSifInvoice(
                $client,
                $actorId,
                $roles,
                ['factura_relacionada' => $legacyRelation]
            )) {
            $this->blocked();
        }
    }

    public function assertLegacyEnrollmentAllowed($user, $enrollmentId): void
    {
        $this->assertProtectionEnabled();

        $this->assertQueryProtectionReady();

        $id = $this->positiveLegacyId(
            $enrollmentId,
            'Identificador d’inscripció no vàlid'
        );

        [$actorId, $roles] = $this->actor($user);
        $client = $this->client ?? new SifInternalApiClient();

        if ($this->hasSifInvoice(
            $client,
            $actorId,
            $roles,
            [
                'source_type' => 'INSCRIPCIO',
                'source_ids' => [$id],
            ]
        )) {
            $this->blocked();
        }

        $relation = $this->legacyEnrollmentRelation($id);
        if ($relation !== null
            && $this->hasSifInvoice(
                $client,
                $actorId,
                $roles,
                ['factura_relacionada' => $relation]
            )) {
            $this->blocked();
        }
    }

    public function assertLegacyRelationAllowed($user, $legacyRelation): void
    {
        $this->assertProtectionEnabled();

        $this->assertQueryProtectionReady();

        $relation = $this->positiveLegacyId(
            $legacyRelation,
            'Factura relacionada llegada no vàlida'
        );

        [$actorId, $roles] = $this->actor($user);
        $client = $this->client ?? new SifInternalApiClient();

        if ($this->hasSifInvoice(
            $client,
            $actorId,
            $roles,
            ['factura_relacionada' => $relation]
        )) {
            $this->blocked();
        }
    }

    /**
     * Decode an untrusted legacy identifier without PHP integer saturation.
     * Leading zeros are accepted to preserve the existing caller contract.
     * This does not change the pending policy for stored legacy link values (#444).
     */
    private function positiveLegacyId(mixed $candidate, string $error): int
    {
        if ((!is_string($candidate) && !is_int($candidate))
            || !ctype_digit((string) $candidate)) {
            throw new InvalidArgumentException($error, 422);
        }

        $digits = ltrim((string) $candidate, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === ''
            || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw new InvalidArgumentException($error, 422);
        }

        return (int) $digits;
    }

    private function hasSifInvoice(
        SifInternalApiClient $client,
        string $actorId,
        array $roles,
        array $criteria
    ): bool {
        $response = $client->searchInvoices($actorId, $roles, $criteria, 5);
        $status = (int) ($response['_http_status'] ?? 0);

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException(
                'No s’ha pogut verificar si la factura ja està governada pel SIF',
                503
            );
        }

        // A nominal HTTP 200 without the expected result contract is NOT
        // proof that the SIF has no invoice for this legacy origin. Every
        // pagination/count field must be present and internally consistent.
        // Fail closed rather than treating an incomplete page as no coverage.
        if (($response['ok'] ?? null) !== true
            || !array_key_exists('results', $response)
            || !is_array($response['results'])
            || !array_is_list($response['results'])
            || !array_key_exists('count', $response)
            || !is_int($response['count'])
            || $response['count'] !== count($response['results'])
            || !array_key_exists('has_more', $response)
            || !is_bool($response['has_more'])
            || ($response['has_more'] === true && $response['results'] === [])
        ) {
            throw new RuntimeException(
                'Resposta de consulta SIF invàlida: cobertura no verificable',
                503
            );
        }

        return $response['results'] !== [];
    }

    private function legacyInvoiceRelation(int $invoiceId): ?int
    {
        return $this->legacyRelation(
            'SELECT factura_relacionada FROM factures WHERE ID = ? LIMIT 1',
            $invoiceId,
            true
        );
    }

    private function legacyEnrollmentRelation(int $enrollmentId): ?int
    {
        // Same legacy null/zero/empty semantics as factures.factura_relacionada;
        // the initial SIF origin lookup is still mandatory.
        return $this->legacyRelation(
            'SELECT FACTURA_RELACIONADA FROM inscripcions WHERE ID = ? LIMIT 1',
            $enrollmentId
        );
    }

    private function legacyRelation(string $sql, int $id, bool $historical = false): ?int
    {
        // Invoice rows belong to historical GESTIO; enrollment rows to WEB.
        // Never interpret an unavailable historical source as no SIF coverage.
        if ($historical) {
            if (!class_exists('ConnexioGestio', false)) require_once __DIR__ . '/ConnexioGestio.php';
            $connection = new ConnexioGestio();
        } else {
            if (!class_exists('ConnexioWeb', false)) require_once __DIR__ . '/ConnexioWeb.php';
            $connection = new ConnexioWeb();
        }

        try {
            $connection->connectarBD();
            $stmt = $connection->prepare($sql);
            try {
                // MySQLi can return false without throwing when strict reporting
                // is not enabled. A failed read is never proof of no SIF link.
                if ($stmt->bind_param('i', $id) !== true
                    || $stmt->execute() !== true
                    || $stmt->store_result() !== true) {
                    throw new RuntimeException('No s’ha pogut verificar la relació llegada', 503);
                }

                $rows = $stmt->num_rows;
                if (!is_int($rows) || $rows < 0 || $rows > 1) {
                    throw new RuntimeException('Resultat de relació llegada invàlid', 503);
                }
                if ($rows === 0) {
                    return null;
                }

                if ($stmt->bind_result($relation) !== true || $stmt->fetch() !== true) {
                    throw new RuntimeException('No s’ha pogut recuperar la relació llegada', 503);
                }

                return self::legacyRelatedInvoiceId($relation);
            } finally {
                $connection->closeStmt();
            }
        } finally {
            if (isset($connection->connexio)
                && $connection->connexio instanceof mysqli) {
                $connection->desconectarBD();
            }
        }
    }

    /**
     * DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02:
     * NULL / empty / numeric zero = no related invoice and unpaid in legacy.
     * Any other non-positive, non-decimal or overflowing stored value is
     * INVALID DATA (503); a failed read is never proof of no SIF coverage.
     *
     * A positive relation is an ID, not proof of payment. The caller has
     * already queried SIF coverage by source before this read.
     */
    private static function legacyRelatedInvoiceId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ((!is_int($value) && !is_string($value))
            || !ctype_digit((string) $value)) {
            throw new RuntimeException('Relació de factura llegada invàlida', 503);
        }

        // Leading zeros do not change a valid numeric representation.
        $digits = ltrim((string) $value, '0');
        if ($digits === '') {
            return null;
        }
        $limit = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new RuntimeException('Relació de factura llegada fora de rang', 503);
        }

        return (int) $digits;
    }

    private function assertQueryProtectionReady(): void
    {
        if (!filter_var(
            getenv('SIF_UC007_QUERY_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        )) {
            throw new RuntimeException(
                'La protecció de factures SIF està activada però la consulta UC-007 està desactivada',
                503
            );
        }
    }

    private function blocked(): never
    {
        throw new RuntimeException(
            'Factura governada pel SIF: el flux llegat està bloquejat',
            409
        );
    }

    private function actor($user): array
    {
        return SifAuthenticatedActor::fromUser($user);
    }

    /**
     * A guard invocation must never be a no-op when the rollout flag is absent.
     * Legacy mutation endpoints must explicitly opt into SIF query protection;
     * any other state is non-authoritative and blocks the write.
     */
    private function assertProtectionEnabled(): void
    {
        $suffix=match(getenv('SIF_ENV')){'preproduction'=>'PRE','production'=>'PROD',default=>null};
        if($suffix!==null && (getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1')) {
            throw new RuntimeException('Mutació econòmica llegada bloquejada: utilitza el flux SIF autoritzat', 409);
        }

        if (!$this->enabled()) {
            throw new RuntimeException(
                'La protecció de mutacions llegades SIF no està habilitada',
                503
            );
        }
    }

    private function enabled(): bool
    {
        return filter_var(
            getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );
    }
}
