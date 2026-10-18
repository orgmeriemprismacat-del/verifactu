<?php

declare(strict_types=1);

/**
 * UC-002 canonical replacement for the economic part of modalConsultaInformacio.
 *
 * Read-only: never trusts A_PAGAR/PAGAMENT/DATA_PAG/FRACCIO supplied by a
 * browser, never writes WEB, emits fiscal documents, records money or SMTP.
 * The caller supplies authenticated SIF query/view closures. This model
 * refuses missing invoices/relations instead of fabricating a zero balance.
 */
final class Uc002LegacyPaymentModalReadModel
{
    public function __construct(
        private readonly Closure $search,
        private readonly Closure $view
    ) {
    }

    public function forEnrollment(mixed $enrollmentId): array
    {
        $id = self::positiveId($enrollmentId);
        $search = ($this->search)([
            'source_type' => 'INSCRIPCIO',
            'source_ids' => [$id],
        ]);
        self::assertResponse($search);
        if (!is_array($search['results'] ?? null)
            || !array_is_list($search['results'])
            || !is_int($search['count'] ?? null)
            || $search['count'] !== count($search['results'])
            || $search['count'] > 50
            || !is_bool($search['has_more'] ?? null)
            || $search['has_more'] === true) {
            throw new RuntimeException('Consulta de factures SIF incompleta', 409);
        }

        $invoices = [];
        $seen = [];
        foreach ($search['results'] as $result) {
            if (!is_array($result)) {
                throw new RuntimeException('Factura de cerca SIF invàlida', 502);
            }
            $uuid = self::uuid($result['uuid_factura'] ?? null);
            if (isset($seen[$uuid])) {
                throw new RuntimeException('Factura SIF duplicada en la consulta', 409);
            }
            $seen[$uuid] = true;
            $raw = ($this->view)($uuid);
            self::assertResponse($raw);
            if (!is_array($raw['invoice'] ?? null)
                || strtolower((string) ($raw['invoice']['uuid_factura'] ?? '')) !== $uuid
                || !is_array($raw['relations'] ?? null)
                || !is_array($raw['lines'] ?? null)
                || !is_array($raw['payments'] ?? null)) {
                throw new RuntimeException('La lectura econòmica SIF és incompleta', 409);
            }

            $relations = $raw['resolved_relations'] ?? $raw['relations'];
            if (!is_array($relations) || !array_is_list($relations)) {
                throw new RuntimeException('Relacions fiscals SIF incompletes', 409);
            }
            $ownerMatched = false;
            foreach ($relations as $relation) {
                if (!is_array($relation)) {
                    throw new RuntimeException('Relació fiscal SIF invàlida', 409);
                }
                if (strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? ''))) === 'INSCRIPCIO'
                    && self::positiveId($relation['SOURCE_ID'] ?? null) === $id
                    && in_array(strtoupper(trim((string) ($relation['RELATION_TYPE'] ?? ''))), ['', 'ORIGIN'], true)
                ) {
                    $ownerMatched = true;
                }
            }
            if (!$ownerMatched) {
                throw new RuntimeException('La factura SIF no acredita aquesta matrícula', 409);
            }

            $snapshot = SifPaymentWorkspace::projectInvoiceView($raw);
            $complete = ($snapshot['read_integrity'] ?? null) === true;
            // Do not expose full raw movements: a shared invoice may contain
            // banking/participant information belonging to other students.
            $invoice = [
                'uuid_factura' => $uuid,
                'num_visible' => self::safeLabel($raw['invoice']['num_visible'] ?? null),
                'estat_factura' => self::safeLabel($raw['invoice']['estat_factura'] ?? null),
                'flow_variant' => self::safeLabel($snapshot['flow_variant'] ?? null),
                'read_integrity' => $complete,
                'requires_review' => !$complete,
                'invoice_before_payment' => $snapshot['invoice_before_payment'] === true,
                'financial' => $complete ? [
                    // INVOICE scope, never a per-student payable amount.
                    'scope' => 'INVOICE_NOT_ENROLLMENT',
                    'total' => $snapshot['financial']['total'],
                    'paid' => $snapshot['financial']['paid'],
                    'outstanding' => $snapshot['financial']['outstanding'],
                ] : null,
            ];
            $invoices[] = $invoice;
        }

        return [
            'ok' => true,
            'resolution' => $invoices === [] ? 'NO_SIF_INVOICE' : 'READ_ONLY_SIF',
            'id_insc' => $id,
            'invoices' => $invoices,
            'count' => count($invoices),
            'has_more' => false,
            'mutation_allowed' => false,
            'legacy_save_allowed' => false,
            'legacy_send_allowed' => false,
            'invoice_issuance_allowed' => false,
            'payment_route' => '/alumnes/pagaments/',
            'notification_route' => 'UC-002_OUTBOX_AFTER_CONFIRMED_RECEIPT',
        ];
    }

    private static function assertResponse(mixed $response): void
    {
        if (!is_array($response)
            || !is_int($response['_http_status'] ?? null)
            || $response['_http_status'] < 200 || $response['_http_status'] >= 300
            || ($response['ok'] ?? null) !== true) {
            throw new RuntimeException('No es pot acreditar la consulta SIF', 502);
        }
    }

    private static function positiveId(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1
            || strlen($value) > strlen((string) PHP_INT_MAX)
            || (strlen($value) === strlen((string) PHP_INT_MAX)
                && strcmp($value, (string) PHP_INT_MAX) > 0)) {
            throw new InvalidArgumentException('ID de matrícula invàlid', 422);
        }
        return (int) $value;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $value) !== 1) {
            throw new RuntimeException('UUID de factura SIF no vàlid', 502);
        }
        return strtolower($value);
    }

    private static function safeLabel(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            return '';
        }
        $label = trim((string) $value);
        if (strlen($label) > 100 || preg_match('/[\x00-\x1f\x7f]/', $label) === 1) {
            throw new RuntimeException('Identitat fiscal de lectura invàlida', 409);
        }
        return $label;
    }
}
