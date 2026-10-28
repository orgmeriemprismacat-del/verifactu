<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalAuditWorkspaceRepository;

/** Search, evidence, transport pages, chain and export; no fiscal writer is reachable. */
final class FiscalAuditWorkspaceService
{
    private FiscalAuditWorkspaceRepository $repository;
    private FiscalAuditReadProjector $projector;

    public function __construct()
    {
        $this->repository = new FiscalAuditWorkspaceRepository();
        $this->projector = new FiscalAuditReadProjector();
    }

    public function query(\PDO $db, array $actor, array $input, array $config): array
    {
        // Malformed actions still use an authenticated, audited invalid-request path.
        $action = is_string($input['action'] ?? null) && in_array($input['action'],
            ['search', 'history', 'record', 'chain', 'export'], true) ? $input['action'] : 'search';
        $attempt = $action === 'export' && is_array($input['query'] ?? null) ? $input['query'] : $input;
        $attemptFilters = is_array($attempt['filters'] ?? null) ? $attempt['filters'] : [];
        return (new FiscalAuditReadService())->read($db, $actor, $config, $action,
            function (array $context) use ($db, $input, $config): array {
                $request = FiscalAuditInput::normalize($input);
                $scope = $context['scope'];
                $cursor = new FiscalAuditCursor(trim((string) ($config['internal_api']['secret'] ?? '')),
                    ['actor_id' => $context['actor_id'], 'roles' => $context['roles'],
                        'environment' => $context['environment'], 'scope' => $scope]);
                $context['scope'] = $scope;
                $data = $request['action'] === 'export'
                    ? $this->export($db, $request, $context, $cursor)
                    : $this->read($db, $request, $context, $cursor);
                $changes = ['contract_version' => 'uc035.v2', 'operation' => $request['action'],
                    'criteria' => $this->criteria($request), 'scope' => $scope,
                    'record_count' => isset($data['export'])
                        ? (string) count($data['export']['selection']['record_ids'])
                        : ($data['chain']['record_count'] ?? (string) count($data['records'] ?? (isset($data['record']) ? [$data['record']] : [])))];
                if (isset($data['chain'])) {
                    $changes['integrity_status'] = $data['chain']['status'];
                    $changes['full_chain_verified'] = $data['chain']['full_chain_verified'];
                }
                if (in_array($request['action'], ['search', 'history', 'record'], true)) {
                    $changes['read_selection'] = $this->readSelection($data);
                }
                if (isset($data['export'])) {
                    $changes['export'] = $data['export'];
                    unset($changes['export']['content']);
                }
                return ['data' => $data, 'audit' => [
                    'resource_type' => $request['action'] === 'export' ? 'FISCAL_QUERY_EXPORT' : 'FISCAL_QUERY',
                    'resource_id' => $request['uuid_factura'] ?? $request['record_id'] ?? null,
                    'changeset' => $changes,
                ]];
            }, $attempt['uuid_factura'] ?? $attempt['record_id']
                ?? $attemptFilters['uuid_factura'] ?? $attemptFilters['record_id'] ?? null);
    }

    private function read(\PDO $db, array $request, array $context, FiscalAuditCursor $cursor): array
    {
        $base = ['contract_version' => 'uc035.v2', 'operation' => $request['action'],
            'queried_at' => $context['queried_at'], 'scope' => $context['scope'], 'warnings' => []];
        return array_replace($base, match ($request['action']) {
            'search', 'history' => $this->records($db, $request, $context, $cursor),
            'record' => $this->record($db, $request, $context, $cursor),
            'chain' => $this->chain($db, $context),
            default => throw SifException::validation('Invalid fiscal audit operation'),
        });
    }

    private function records(\PDO $db, array $request, array $context, FiscalAuditCursor $cursor): array
    {
        $history = $request['action'] === 'history';
        $filters = $history ? ['uuid_factura' => $request['uuid_factura']] : $request['filters'];
        $scopePolicy = new FiscalAuditScope();
        $filters = $scopePolicy->restrictFilters($filters, $context['scope']);
        $invoiceUuids = $scopePolicy->invoiceUuids($context['scope']);
        $invoice = $history ? $this->repository->invoice($db, $request['uuid_factura']) : null;
        $chain = $this->repository->chain($db);
        $anchorSource = $invoiceUuids === null ? $chain
            : ['latest_record' => $this->repository->scopedLatest($db, $invoiceUuids)];
        $state = $this->state($request, $cursor, 'cursor', $this->anchor($anchorSource), $filters);
        $this->assertAnchor($db, $state['anchor'], $invoiceUuids);
        $after = $state['after'];
        $rows = $this->repository->records($db, $filters, $state['after'], $state['anchor']['fiscal_order'],
            $request['limit'] + 1, !isset($request['cursor']), $state['after_id'], $invoiceUuids);
        $hasMore = count($rows) > $request['limit'];
        if ($hasMore) array_pop($rows);
        $records = [];
        $warnings = [];
        $report = null;
        if ($history) {
            $report = $this->projector->project(['invoice' => $invoice, 'records' => $rows,
                'queues' => [], 'attempts' => []] + $chain);
            $records = $report['records'];
            $warnings = $report['warnings'];
            $report['chain']['scope'] = 'PAGE_AND_GLOBAL_NEIGHBOURS';
            $report['chain'] = $scopePolicy->redactChain($report['chain'], $context['scope']);
        } else {
            foreach ($rows as $row) {
                $rowInvoice = ['UUID_FACTURA' => $row['UUID_FACTURA'], 'NUM_VISIBLE' => $row['INVOICE_NUMBER'],
                    'ESTAT_FACTURA' => $row['INVOICE_STATE'], 'ESTAT_COBRAMENT' => $row['PAYMENT_STATE'],
                    'ESTAT_AEAT' => $row['INVOICE_AEAT_STATE']];
                $item = $this->projector->project(['invoice' => $rowInvoice, 'records' => [$row],
                    'queues' => [], 'attempts' => []] + $chain);
                $records[] = $item['records'][0] + ['UUID_FACTURA' => $item['invoice']['UUID_FACTURA'],
                    'NUM_VISIBLE' => $item['invoice']['NUM_VISIBLE']];
                $warnings = array_merge($warnings, $item['warnings']);
            }
        }
        $next = null;
        if ($hasMore) {
            $state['after'] = $this->signedKey($rows[array_key_last($rows)]['FISCAL_ORDER']);
            $state['after_id'] = $this->signedKey($rows[array_key_last($rows)]['ID']);
            $next = $cursor->issue($state);
        }
        $page = ['next_cursor' => $next, 'has_more' => $hasMore, 'limit' => $request['limit'],
            'after_order' => $after,
            'anchor' => $state['anchor'], 'consistency' => 'FISCAL_HIGH_WATERMARK_LIVE_AEAT',
            'starts_at_beginning' => !isset($request['cursor']),
            'complete_history' => $history && !isset($request['cursor']) && !$hasMore,
            'date_field' => 'factura_registres.DATE_CREATED', 'timezone' => 'STORED_DATETIME_NO_OFFSET'];
        $result = ['records' => $records, 'page' => $page, 'criteria' => $filters,
            'warnings' => array_values(array_unique($warnings)), 'supplemental' => 'OPEN_RECORD_FOR_TRANSPORT'];
        if ($history) $result += ['invoice' => $report['invoice'], 'chain' => $report['chain']];
        return $result;
    }

    private function record(\PDO $db, array $request, array $context, FiscalAuditCursor $cursor): array
    {
        $scopePolicy = new FiscalAuditScope();
        $invoiceUuids = $scopePolicy->invoiceUuids($context['scope']);
        $row = $this->repository->record($db, $request['record_id'], true, $invoiceUuids)
            ?? throw SifException::notFound('Fiscal record not found');
        $scopePolicy->assertRecord($row, $context['scope']);
        $invoice = $this->repository->invoice($db, (string) $row['UUID_FACTURA']);
        $chain = $this->repository->chain($db);
        $report = $this->projector->project(['invoice' => $invoice, 'records' => [$row],
            'queues' => [], 'attempts' => []] + $chain);
        $report['chain']['scope'] = 'RECORD_AND_GLOBAL_NEIGHBOURS';
        $report['chain'] = $scopePolicy->redactChain($report['chain'], $context['scope']);
        $uuid = (string) $row['UUID_FACTURA'];
        $pages = [];
        $warnings = $report['warnings'];
        foreach (['queues' => 'queue_cursor', 'attempts' => 'attempt_cursor'] as $kind => $key) {
            $upper = $kind === 'queues' ? $this->repository->queueUpper($db, $uuid) : $this->repository->attemptUpper($db, $uuid);
            $anchor = $this->anchor(['latest_record' => $row]) + ['upper_id' => $this->signedKey($upper)];
            $state = $this->state($request, $cursor, $key, $anchor, ['uuid_factura' => $uuid, 'record_id' => $request['record_id']]);
            $this->assertAnchor($db, $state['anchor'], $invoiceUuids);
            $after = $state['after'];
            $raw = $kind === 'queues'
                ? $this->repository->queues($db, $uuid, $state['after'], $state['anchor']['upper_id'], $request['limit'] + 1, !isset($request[$key]))
                : $this->repository->attempts($db, $uuid, $state['after'], $state['anchor']['upper_id'], $request['limit'] + 1, !isset($request[$key]));
            $hasMore = count($raw) > $request['limit'];
            if ($hasMore) array_pop($raw);
            $items = [];
            foreach ($raw as $item) {
                [$projected, $itemWarnings] = $kind === 'queues'
                    ? $this->queueItem($db, $item, $invoice, $row, $chain)
                    : $this->attemptItem($db, $item, $invoice, $row, $chain);
                $items[] = $projected;
                $warnings = array_merge($warnings, $itemWarnings);
            }
            $next = null;
            if ($hasMore) { $state['after'] = $this->signedKey($raw[array_key_last($raw)]['ID']); $next = $cursor->issue($state); }
            $pages[$kind] = ['items' => $items, 'next_cursor' => $next, 'has_more' => $hasMore,
                'limit' => $request['limit'], 'after_id' => $after, 'upper_id' => $state['anchor']['upper_id'],
                'scope' => 'INVOICE_TRANSPORT', 'consistency' => 'ID_HIGH_WATERMARK_LIVE_TRANSPORT',
                'complete' => !isset($request[$key]) && !$hasMore];
        }
        return ['invoice' => $report['invoice'], 'record' => $report['records'][0],
            'technical' => (new FiscalAuditEvidenceProjector())->project($row),
            'chain' => $report['chain'], 'warnings' => array_values(array_unique($warnings))] + $pages;
    }

    private function queueItem(\PDO $db, array $queue, array $invoice, array $selected, array $chain): array
    {
        try { $payload = json_decode((string) $queue['PAYLOAD_JSON'], true, 128, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); }
        catch (\Throwable) { $payload = null; }
        $order = is_array($payload) ? ($payload['fiscal_order'] ?? null) : null;
        $record = null;
        $order = $this->nullableId($order);
        if ($order !== null) {
            $record = $this->repository->recordAt($db, $order);
        }
        if ($record !== null && $record['UUID_FACTURA'] === $invoice['UUID_FACTURA']
            && $this->nullableId($record['ID']) !== null && $this->nullableId($queue['ID']) !== null) {
            $report = $this->projector->project(['invoice' => $invoice, 'records' => [$record],
                'queues' => [$queue], 'attempts' => []] + $chain);
            if (count($report['records'][0]['queues']) === 1) {
                return [$report['records'][0]['queues'][0] + [
                    'binding' => (string) $record['ID'] === (string) $selected['ID'] ? 'BOUND' : 'OTHER_RECORD',
                    'FACTURA_REGISTRE_ID' => $this->id($record['ID'])], $report['warnings']];
            }
        }
        // A corrupt relation remains visible but cannot acquire another record's status.
        return [['ID' => $this->nullableId($queue['ID']), 'binding' => 'INVALID', 'FACTURA_REGISTRE_ID' => null,
            'STATUS' => null, 'ATTEMPTS' => null, 'NEXT_RETRY_AT' => null, 'SENT_AT' => null,
            'AEAT_ERROR_CODE' => null], ['QUEUE_BINDING_INVALID']];
    }

    private function attemptItem(\PDO $db, array $attempt, array $invoice, array $selected, array $chain): array
    {
        $recordId = $this->nullableId($attempt['FACTURA_REGISTRE_ID']);
        $queueId = $this->nullableId($attempt['FISCAL_QUEUE_ID']);
        $record = $recordId === null ? null : $this->repository->record($db, $recordId);
        $queue = $queueId === null ? null : $this->repository->queue($db, $queueId);
        if ($record !== null && $queue !== null && $this->nullableId($attempt['ID']) !== null
            && $record['UUID_FACTURA'] === $invoice['UUID_FACTURA']
            && $queue['UUID_FACTURA'] === $invoice['UUID_FACTURA']) {
            $report = $this->projector->project(['invoice' => $invoice, 'records' => [$record],
                'queues' => [$queue], 'attempts' => [$attempt]] + $chain);
            if (count($report['records'][0]['attempts']) === 1) {
                return [$report['records'][0]['attempts'][0] + ['ID' => $this->id($attempt['ID']),
                    'FISCAL_QUEUE_ID' => $this->id($queue['ID']), 'FACTURA_REGISTRE_ID' => $this->id($record['ID']),
                    'binding' => (string) $record['ID'] === (string) $selected['ID'] ? 'BOUND' : 'OTHER_RECORD'], $report['warnings']];
            }
        }
        return [['ID' => $this->nullableId($attempt['ID']), 'binding' => 'INVALID', 'UUID_ATTEMPT' => null,
            'FACTURA_REGISTRE_ID' => null, 'FISCAL_QUEUE_ID' => null, 'ATTEMPT_NO' => null,
            'STATUS' => null, 'ENVIRONMENT' => null, 'ENDPOINT_CODE' => null, 'RESPONSE_CODE' => null,
            'RESPONSE_CSV' => null, 'ERROR_CODE' => null, 'STARTED_AT' => null, 'FINISHED_AT' => null],
            ['ATTEMPT_BINDING_INVALID']];
    }

    private function chain(\PDO $db, array $context): array
    {
        if ($context['scope']['kind'] !== 'INTERNAL') throw SifException::forbidden('Global chain requires global read scope');
        return ['chain' => (new FiscalAuditChainVerifier())->verify($db)];
    }

    private function export(\PDO $db, array $request, array $context, FiscalAuditCursor $cursor): array
    {
        (new FiscalAuditScope())->assertExport($context['scope']);
        $data = $this->read($db, $request['query'], $context, $cursor);
        $grant = $context['scope']['kind'] === 'AUDITOR_GRANT';
        $metadata = ['filename' => 'uc035-' . $context['request_id'] . '.json', 'mime' => 'application/json',
            'scope' => 'SELECTED_QUERY_PAGE', 'criteria' => $this->criteria($request['query']),
            'selection' => [
                'record_ids' => array_column($data['records'] ?? (isset($data['record']) ? [$data['record']] : []), 'ID'),
                'queue_ids' => array_column($data['queues']['items'] ?? [], 'ID'),
                'attempt_ids' => array_column($data['attempts']['items'] ?? [], 'ID'),
                'record_page' => isset($data['page']) ? $this->withoutCursors($data['page']) : null,
                'queues_have_more' => $data['queues']['has_more'] ?? false,
                'attempts_have_more' => $data['attempts']['has_more'] ?? false,
                'queues_after_id' => $data['queues']['after_id'] ?? null,
                'attempts_after_id' => $data['attempts']['after_id'] ?? null,
                'query_sha256' => hash('sha256', json_encode($this->canonical($request['query']), JSON_THROW_ON_ERROR)),
            ],
            'reason' => $request['reason'], 'actor_id' => $context['actor_id'],
            'authorized_by' => $grant ? $context['scope']['granted_by'] : $context['actor_id'],
            'authorization_basis' => $grant ? 'TEMPORARY_AUDITOR_GRANT' : 'INTERNAL_READ_ROLE',
            'authorization_role' => $context['effective_role'], 'created_at' => $context['queried_at'],
            'request_id' => $context['request_id']];
        // The file never contains cursor authenticators, private paths or raw fiscal payloads.
        $exportData = $this->withoutCursors($data);
        $content = json_encode(['contract_version' => 'uc035.export.v1', 'metadata' => $metadata,
            'data' => $exportData], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        return ['contract_version' => 'uc035.v2', 'operation' => 'export', 'scope' => $context['scope'],
            'warnings' => $data['warnings'], 'export' => $metadata + [
                'content' => $content, 'sha256' => hash('sha256', $content), 'bytes' => strlen($content)]];
    }

    private function withoutCursors(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        foreach ($value as $key => $item) {
            if (in_array($key, ['cursor', 'next_cursor', 'queue_cursor', 'attempt_cursor'], true)) unset($value[$key]);
            else $value[$key] = $this->withoutCursors($item);
        }
        return $value;
    }

    private function readSelection(array $data): array
    {
        $records = $data['records'] ?? (isset($data['record']) ? [$data['record']] : []);
        $ids = [];
        $invoices = [];
        foreach ($records as $record) {
            $id = $this->nullableId($record['ID'] ?? null);
            if ($id !== null) $ids[] = $id;
            $uuid = $record['UUID_FACTURA'] ?? $data['invoice']['UUID_FACTURA'] ?? null;
            if (is_string($uuid) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid)) {
                $invoices[] = $uuid;
            }
        }
        // These identifiers come only from the redacted, authorized result.
        return ['record_ids' => array_values(array_unique($ids)),
            'invoice_uuids' => array_values(array_unique($invoices))];
    }

    private function criteria(array $request): array
    {
        return $this->withoutCursors($request);
    }

    private function anchor(array $chain): array
    {
        $latest = $chain['latest_record'];
        $hash = $latest['HASH_FACT'] ?? null;
        $validHash = is_string($hash) && preg_match('/^[a-f0-9]{64}$/Di', $hash) === 1;
        return ['fiscal_order' => $latest === null ? '0' : $this->signedKey($latest['FISCAL_ORDER']),
            'hash' => $validHash ? $hash : null,
            'hash_fingerprint' => $latest === null ? null : hash('sha256', json_encode($hash, JSON_THROW_ON_ERROR)),
            'record_id' => $latest === null ? null : $this->signedKey($latest['ID']),
            'valid' => $latest === null || ($validHash && $this->nullableId($latest['FISCAL_ORDER']) !== null
                && $this->nullableId($latest['ID']) !== null)];
    }

    private function state(array $request, FiscalAuditCursor $cursor, string $key, array $anchor, array $filters): array
    {
        $criteria = ['operation' => $request['action'], 'collection' => $key,
            'filters' => $filters, 'limit' => $request['limit']];
        if (!isset($request[$key])) return $criteria + ['after' => '0', 'after_id' => '0', 'anchor' => $anchor];
        $state = $cursor->read($request[$key]);
        foreach ($criteria as $field => $value) {
            if (!array_key_exists($field, $state) || $this->canonical($state[$field]) !== $this->canonical($value)) {
                throw SifException::validation('Cursor does not match this query');
            }
        }
        $this->signedKey($state['after'] ?? null);
        $this->signedKey($state['after_id'] ?? null);
        if (!is_array($state['anchor'] ?? null)) throw SifException::validation('Invalid cursor anchor');
        return $state;
    }

    private function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value);
        foreach ($value as $key => $item) $value[$key] = $this->canonical($item);
        return $value;
    }

    private function assertAnchor(\PDO $db, array $anchor, ?array $invoiceUuids = null): void
    {
        if (($anchor['fiscal_order'] ?? null) === '0' && ($anchor['record_id'] ?? null) === null) return;
        $record = $this->repository->record($db, $this->signedKey($anchor['record_id'] ?? null), false, $invoiceUuids);
        if ($record === null || (string) $record['ID'] !== ($anchor['record_id'] ?? null)
            || (string) $record['FISCAL_ORDER'] !== ($anchor['fiscal_order'] ?? null)
            || !is_string($anchor['hash_fingerprint'] ?? null)
            || !hash_equals(hash('sha256', json_encode($record['HASH_FACT'], JSON_THROW_ON_ERROR)), $anchor['hash_fingerprint'])) {
            throw SifException::conflict('Fiscal query anchor changed; start a new query');
        }
    }

    private function id(mixed $id, bool $zero = false): string
    {
        return $this->nullableId($id, $zero)
            ?? throw SifException::unavailable('Fiscal audit identity is invalid');
    }

    private function signedKey(mixed $value): string
    {
        if (!is_int($value) && !is_string($value)) throw SifException::unavailable('Fiscal audit key is invalid');
        $value = (string) $value;
        if (!preg_match('/^(0|-?[1-9][0-9]*)$/D', $value)) throw SifException::unavailable('Fiscal audit key is invalid');
        $negative = str_starts_with($value, '-');
        $digits = $negative ? substr($value, 1) : $value;
        $maximum = $negative ? '9223372036854775808' : '9223372036854775807';
        if (strlen($digits) > 19 || (strlen($digits) === 19 && strcmp($digits, $maximum) > 0)) {
            throw SifException::unavailable('Fiscal audit key is outside the canonical integer domain');
        }
        return $value;
    }

    private function nullableId(mixed $id, bool $zero = false): ?string
    {
        if ((!is_string($id) && !is_int($id)) || !preg_match($zero ? '/^(0|[1-9][0-9]*)$/D' : '/^[1-9][0-9]*$/D', (string) $id)
            || strlen((string) $id) > 19 || (strlen((string) $id) === 19 && strcmp((string) $id, '9223372036854775807') > 0)) {
            return null;
        }
        return (string) $id;
    }
}
