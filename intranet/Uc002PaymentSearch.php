<?php
declare(strict_types=1);

/** Read-only orchestration adapted from codi-drive's payment search. */
final class Uc002PaymentSearch
{
    public function __construct(
        private readonly Closure $search,
        private readonly Closure $enrollments,
        private readonly Closure $gift
    ) {}

    public function run(array $input): array
    {
        $criteria = [];
        foreach (['dni' => ['dni'], 'gift' => ['codi_regal', 'codiRegal'], 'invoice' => ['num_fact', 'numFact']] as $kind => $keys) {
            $values = [];
            foreach ($keys as $key) {
                if (!array_key_exists($key, $input)) continue;
                if (!is_string($input[$key])) throw new InvalidArgumentException('Criteri de cerca no vàlid', 422);
                $value = strtoupper(trim($input[$key]));
                if ($value !== '') $values[$value] = true;
            }
            if (count($values) > 1) throw new InvalidArgumentException('Criteris de cerca contradictoris', 422);
            if ($values !== []) $criteria[$kind] = (string) array_key_first($values);
        }
        if (count($criteria) !== 1) throw new InvalidArgumentException('Indica exactament DNI/NIF, codi regal o número de factura', 422);
        $kind = array_key_first($criteria);
        $value = $criteria[$kind];
        $limit = ['dni' => 32, 'gift' => 80, 'invoice' => 40][$kind];
        if (strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new InvalidArgumentException('Criteri de cerca no vàlid', 422);

        $responses = [];
        $context = ['enrollment_ids' => [], 'gift_factura_relacionada' => null];
        if ($kind === 'dni') {
            $responses[] = ($this->search)(['billing_nif' => $value]);
            $ids = ($this->enrollments)($value);
            if (!is_array($ids) || !array_is_list($ids) || count($ids) > 200) throw new RuntimeException('Consulta WEB incompleta', 502);
            foreach ($ids as $id) if (!is_int($id) || $id <= 0) throw new RuntimeException('Identitat WEB no vàlida', 502);
            $context['enrollment_ids'] = array_values(array_unique($ids));
            if ($ids !== []) $responses[] = ($this->search)(['source_type' => 'INSCRIPCIO', 'source_ids' => $context['enrollment_ids']]);
        } elseif ($kind === 'gift') {
            $gift = ($this->gift)($value);
            if (!is_array($gift) || !array_key_exists('id', $gift) || !array_key_exists('factura_relacionada', $gift)) throw new RuntimeException('Consulta regal incompleta', 502);
            foreach (['id', 'factura_relacionada'] as $key) if ($gift[$key] !== null && (!is_int($gift[$key]) || $gift[$key] <= 0)) throw new RuntimeException('Identitat regal no vàlida', 502);
            $context['gift_id'] = $gift['id'];
            $context['gift_factura_relacionada'] = $gift['factura_relacionada'];
            if ($gift['id'] !== null) $responses[] = ($this->search)(['source_type' => 'REGAL', 'source_ids' => [$gift['id']]]);
            if ($gift['factura_relacionada'] !== null) $responses[] = ($this->search)(['factura_relacionada' => $gift['factura_relacionada']]);
        } else {
            $responses[] = ($this->search)(['num_visible' => $value]);
            if (ctype_digit($value)) {
                $digits = ltrim($value, '0');
                if ($digits !== '') $responses[] = ($this->search)(['factura_relacionada' => self::positiveId($digits)]);
            }
        }
        $merged = self::merge($responses);
        return $merged + [
            'resolution' => $merged['has_more'] ? 'SEARCH_INCOMPLETE' : ($merged['results'] === [] ? 'NO_SIF_INVOICE' : 'SIF_INVOICES'),
            'legacy_context' => $context,
            'must_use_sif_for_mutation' => true,
            'legacy_payment_mutation_allowed' => false,
            // Even a successful empty search does not authorize fiscal issuance.
            'invoice_issuance_allowed' => false,
        ];
    }

    public static function merge(array $responses): array
    {
        $merged = [];
        $hasMore = false;
        foreach ($responses as $response) {
            if (!is_array($response) || !is_int($response['_http_status'] ?? null)
                || $response['_http_status'] < 200 || $response['_http_status'] >= 300
                || ($response['ok'] ?? null) !== true
                || !is_array($response['results'] ?? null) || !array_is_list($response['results'])
                || !is_int($response['count'] ?? null) || $response['count'] > 100 || $response['count'] !== count($response['results'])
                || !is_bool($response['has_more'] ?? null)
            ) throw new RuntimeException('Resposta de cerca SIF incompleta', 502);
            $hasMore = $hasMore || $response['has_more'];
            foreach ($response['results'] as $invoice) {
                if (!is_array($invoice) || !is_string($invoice['uuid_factura'] ?? null)
                    || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $invoice['uuid_factura']) !== 1
                ) throw new RuntimeException('Identitat de factura no vàlida', 502);
                $uuid = strtolower($invoice['uuid_factura']);
                // PHP's loose array comparison treats "100.00" and 100 as equal.
                // Both responses must retain the same *typed* SIF snapshot.
                // Sort object keys recursively so key ordering alone is harmless.
                if (isset($merged[$uuid])) {
                    if (self::normalizedInvoice($merged[$uuid]) !== self::normalizedInvoice($invoice)) {
                        throw new RuntimeException('La factura ha canviat durant la cerca; torna a consultar', 409);
                    }
                    // Preserve the initial canonical snapshot and field order.
                    continue;
                }
                $merged[$uuid] = $invoice;
                if (count($merged) > 300) throw new RuntimeException('Massa resultats; afina la cerca', 422);
            }
        }
        $results = array_values($merged);
        usort($results, static fn (array $a, array $b): int => strcmp((string) ($b['data_emissio'] ?? ''), (string) ($a['data_emissio'] ?? '')) ?: strcmp($a['uuid_factura'], $b['uuid_factura']));
        return ['ok' => true, 'results' => $results, 'count' => count($results), 'has_more' => $hasMore];
    }

    /** Normalize object key order, not values/types nor sequence ordering. */
    private static function normalizedInvoice(array $invoice): array
    {
        $invoice['uuid_factura'] = strtolower($invoice['uuid_factura']);
        return self::sortSearchObject($invoice);
    }

    private static function sortSearchObject(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortSearchObject($item);
            }
        }
        return $value;
    }

    public static function positiveId(mixed $value): int
    {
        if (is_int($value) && $value > 0) return $value;
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1
            || strlen($value) > strlen((string) PHP_INT_MAX)
            || (strlen($value) === strlen((string) PHP_INT_MAX) && strcmp($value, (string) PHP_INT_MAX) > 0)
        ) throw new InvalidArgumentException('Identificador no vàlid', 422);
        return (int) $value;
    }
}
