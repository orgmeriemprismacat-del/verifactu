<?php

declare(strict_types=1);

/**
 * Session workspace, with authoritative approval and fiscal writes delegated to SIF.
 * Unknown remote outcomes retain EXACT business IDs and input for a safe replay.
 * The PHP session lock serializes commands in this workspace, never the fiscal DB.
 */
final class Uc075CancellationWorkflow
{
    private const KEY = '_uc075_cancellation';
    private array $session;

    public function __construct(array &$session, private array $config)
    {
        $this->session =& $session;
    }

    /** session_start() replaces the array; bind again after the HTTP boundary. */
    public function rebindSession(array &$session): void
    {
        $this->session =& $session;
    }

    public function handle(array $request, array $actor, callable $send): array
    {
        Uc075CancellationConfig::assertReady($this->config);
        $action = $request['action'] ?? null;
        if (!is_string($action) || !in_array($action, ['status', 'prepare', 'import', 'approve', 'execute', 'reset'], true)) {
            throw new RuntimeException('Acció d’anul·lació desconeguda', 422);
        }
        $allowed = $action === 'prepare'
            ? ['action', 'uuid_factura', 'invoice_number', 'reason', 'cancellation_mode', 'detail', 'legal_basis', 'business_facts']
            : ($action === 'import' ? ['action', 'handoff']
                : ($action === 'status' || $action === 'reset' ? ['action'] : ['action', 'operation_id', 'confirmed']));
        if (array_diff(array_keys($request), $allowed) !== []) {
            throw new RuntimeException('La petició conté camps no admesos', 422);
        }
        $workspace = $this->session[self::KEY] ?? null;
        if (is_array($workspace) && ($workspace['actor_id'] ?? null) !== $actor['actor_id']) {
            throw new RuntimeException('L’operació pertany a un altre usuari de la sessió', 403);
        }
        if ($action === 'status') {
            return ['ok' => true, 'workspace' => $workspace];
        }
        if (in_array($action, ['prepare', 'import', 'reset'], true)) {
            if (is_array($workspace) && in_array($workspace['state'], ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN'], true)) {
                throw new RuntimeException('Cal recuperar el resultat incert amb la mateixa operació', 409);
            }
            if ($action === 'reset') {
                unset($this->session[self::KEY]);
                return ['ok' => true, 'workspace' => null];
            }
            if ($action === 'import') {
                $handoff = $this->handoff($request['handoff'] ?? null);
                $recoverApproval = $handoff['stage'] === 'approval';
                if (($actor[$recoverApproval ? 'can_approve' : 'can_execute'] ?? false) !== true
                    || ($recoverApproval && $handoff['approval_actor_id'] !== $actor['actor_id'])) {
                    throw new RuntimeException('No tens permís per recuperar aquesta fase de l’operació', 403);
                }
                $readInvoice = $this->readInvoice($handoff['uuid_factura'], $actor, $send);
                $workspace = ['operation_id' => bin2hex(random_bytes(16)), 'actor_id' => $actor['actor_id'],
                    // An imported preparation may already have reached SIF. The
                    // conservative UNKNOWN state permits only the same replay.
                    'state' => $recoverApproval ? 'APPROVAL_UNKNOWN' : 'READY_FOR_EXECUTION',
                    'uuid_factura' => $handoff['uuid_factura'], 'input' => $handoff['input'],
                    'classification_event_uuid' => $handoff['classification_event_uuid'] ?? null,
                    'invoice_summary' => $this->invoiceSummary($readInvoice),
                    'approval_evidence' => $handoff['approval_evidence'] ?? null,
                    'approval_request_id' => $handoff['approval_request_id'] ?? null, 'result' => null];
                $this->session[self::KEY] = $workspace;
                return ['ok' => true, 'workspace' => $workspace];
            }
            if (($actor['can_approve'] ?? false) !== true) {
                throw new RuntimeException('Cal permís d’aprovació per preparar una anul·lació', 403);
            }
            $readInvoice = $this->resolveInvoice($request, $actor, $send);
            $invoice = $readInvoice['uuid_factura'];
            $reason = $this->text($request, 'reason', 1, 80);
            if (!in_array($reason, $this->config['reason_codes'], true)) {
                throw new RuntimeException('Motiu fiscal no autoritzat', 422);
            }
            $mode = $request['cancellation_mode'] ?? null;
            if (!is_string($mode) || !in_array($mode, ['NORMAL', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO'], true)) {
                throw new RuntimeException('Modalitat d’anul·lació invàlida', 422);
            }
            if (in_array($readInvoice['estat_factura'], ['HISTORICAL'], true)
                || $readInvoice['estat_aeat_registre'] === 'NO_VERIFACTU'
                || ($readInvoice['is_historical'] ?? false) === true
                || ($readInvoice['estat_factura'] === 'CANCELLED'
                    && ($mode !== 'RECHAZO_PREVIO' || $readInvoice['estat_aeat_registre'] !== 'REJECTED'))
                || ($readInvoice['estat_aeat_registre'] === 'REJECTED' && $mode !== 'RECHAZO_PREVIO')
                || ($mode === 'RECHAZO_PREVIO' && $readInvoice['estat_aeat_registre'] !== 'REJECTED')
                || ($mode === 'SIN_REGISTRO_PREVIO' && $readInvoice['estat_aeat_registre'] !== 'PENDING')) {
                throw new RuntimeException('L’estat de la factura no és compatible amb aquesta modalitat', 409);
            }
            // Keep the generated fiscal reference below the SIF 48-byte key-part limit.
            $operation = bin2hex(random_bytes(16));
            $input = ['reason' => $reason, 'cancellation_mode' => $mode, 'reference' => 'UC075:' . $operation];
            if (array_key_exists('detail', $request) && $request['detail'] !== '') {
                $input['detail'] = $this->text($request, 'detail', 1, 2000);
            }
            $workspace = ['operation_id' => $operation, 'actor_id' => $actor['actor_id'], 'state' => 'PREPARED',
                'uuid_factura' => $invoice, 'input' => $input,
                'invoice_summary' => $this->invoiceSummary($readInvoice),
                'approval_evidence' => [
                    'legal_basis' => $this->text($request, 'legal_basis', 12, 2000),
                    'business_facts' => $this->text($request, 'business_facts', 12, 4000),
                ],
                'approval_request_id' => 'uc075.' . $operation,
                'classification_event_uuid' => null, 'result' => null];
            $this->session[self::KEY] = $workspace;
            return ['ok' => true, 'workspace' => $workspace];
        }
        if (!is_array($workspace) || ($request['operation_id'] ?? null) !== $workspace['operation_id']) {
            throw new RuntimeException('Operació absent o canviada; torna a consultar-la', 409);
        }
        if (($request['confirmed'] ?? false) !== true) {
            throw new RuntimeException('Cal confirmació expressa de l’operació', 422);
        }
        $approve = $action === 'approve';
        if (($actor[$approve ? 'can_approve' : 'can_execute'] ?? false) !== true) {
            throw new RuntimeException('No tens permís per a aquesta acció fiscal', 403);
        }
        $states = $approve ? ['PREPARED', 'APPROVAL_UNKNOWN'] : ['APPROVED', 'READY_FOR_EXECUTION', 'EXECUTION_UNKNOWN'];
        if (!in_array($workspace['state'], $states, true)) {
            throw new RuntimeException('L’estat de l’operació no permet aquesta acció', 409);
        }
        $payload = ['action' => $approve ? 'approve_record' : 'execute_record',
            'uuid_factura' => $workspace['uuid_factura'], 'record_type' => 'ANULACIO', 'input' => $workspace['input']];
        if ($approve) {
            $payload['approval_request_id'] = $workspace['approval_request_id'];
            $payload['approval_evidence'] = $workspace['approval_evidence'];
        } else {
            $payload['classification_event_uuid'] = $workspace['classification_event_uuid'];
        }
        // Persist the uncertainty BEFORE a network call; an interrupted request
        // must not make a fresh reference appear safe on the next page load.
        $priorState = $workspace['state'];
        $workspace['state'] = $approve ? 'APPROVAL_UNKNOWN' : 'EXECUTION_UNKNOWN';
        $this->session[self::KEY] = $workspace;
        try {
            $response = $send($actor['actor_id'], $actor['roles'], $payload);
        } catch (Throwable $error) {
            return ['ok' => false, 'error_code' => 'REMOTE_RESULT_UNKNOWN',
                'error' => 'No es pot confirmar el resultat. Recupera’l amb la mateixa operació.',
                'workspace' => $workspace];
        }
        $current = $this->session[self::KEY] ?? null;
        if (is_array($current) && ($current['operation_id'] ?? null) === $workspace['operation_id']
            && ($current['actor_id'] ?? null) === $actor['actor_id']
            && ($current['state'] === 'QUEUED' || ($approve && $current['state'] === 'APPROVED'))) {
            // A concurrent exact replay may already have recovered this result.
            return ['ok' => true, 'workspace' => $current];
        }
        $status = $response['_http_status'] ?? 0;
        if (!is_int($status) || $status < 200 || $status >= 300 || ($response['ok'] ?? null) !== true) {
            if (is_int($status) && $status >= 400 && $status < 500
                && ($response['ok'] ?? null) === false
                && !in_array($priorState, ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN'], true)) {
                $workspace['state'] = 'REJECTED';
                $this->session[self::KEY] = $workspace;
                return ['ok' => false, 'error_code' => 'REMOTE_REJECTED',
                    'error' => 'SIF ha rebutjat l’operació. Revisa la classificació i les dades abans de preparar-ne una altra.',
                    'workspace' => $workspace];
            }
            // Even a 4xx must not erase an earlier uncertain success. Safe replay
            // remains available, while SIF decides idempotency/source validity.
            return ['ok' => false, 'error_code' => 'REMOTE_RESULT_NOT_CONFIRMED',
                'error' => 'SIF no ha confirmat l’operació. Conserva aquesta referència per recuperar-la.',
                'workspace' => $workspace];
        }
        if ($approve) {
            $decision = $response['decision_event_uuid'] ?? null;
            $classification = $response['classification'] ?? null;
            if (!is_string($decision) || !self::uuid($decision)
                || !is_array($classification)
                || ($classification['decision'] ?? null) !== 'REGISTER_CANCELLATION'
                || ($classification['record_type'] ?? null) !== 'ANULACIO'
                || ($classification['record_mode'] ?? null) !== $workspace['input']['cancellation_mode']
                || ($classification['reason_code'] ?? null) !== $workspace['input']['reason']) {
                return ['ok' => false, 'error_code' => 'REMOTE_RESULT_UNKNOWN', 'workspace' => $workspace];
            }
            $workspace['classification_event_uuid'] = strtolower($decision);
            $workspace['state'] = 'APPROVED';
        } else {
            if (($response['uuid_factura'] ?? null) !== $workspace['uuid_factura']
                || ($response['record_type'] ?? null) !== 'ANULACIO'
                || !is_int($response['fiscal_order'] ?? null) || $response['fiscal_order'] < 1
                || !is_string($response['queue_idempotency_key'] ?? null)
                || $response['queue_idempotency_key'] !== 'AEAT|ANULACIO|REF:' . $workspace['input']['reference']) {
                return ['ok' => false, 'error_code' => 'REMOTE_RESULT_UNKNOWN', 'workspace' => $workspace];
            }
            $workspace['result'] = ['fiscal_order' => $response['fiscal_order'],
                'queue_idempotency_key' => $response['queue_idempotency_key'],
                'idempotency_reused' => ($response['idempotency_reused'] ?? false) === true];
            $workspace['state'] = 'QUEUED';
        }
        $this->session[self::KEY] = $workspace;
        return ['ok' => true, 'workspace' => $workspace];
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', strtolower($value)) === 1;
    }

    private function handoff(mixed $value): array
    {
        $approval = is_array($value) && ($value['stage'] ?? null) === 'approval';
        $allowed = $approval
            ? ['stage', 'uuid_factura', 'input', 'approval_request_id', 'approval_evidence', 'approval_actor_id']
            : ['stage', 'uuid_factura', 'input', 'classification_event_uuid'];
        if (!is_array($value) || array_is_list($value)
            || !in_array($value['stage'] ?? null, ['approval', 'execution'], true)
            || array_diff(array_keys($value), $allowed) !== []
            || !is_string($value['uuid_factura'] ?? null) || !self::uuid($value['uuid_factura'])
            || !is_array($value['input'] ?? null) || array_is_list($value['input'])
            || array_diff(array_keys($value['input']), ['reason', 'cancellation_mode', 'reference', 'detail']) !== []) {
            throw new RuntimeException('Paquet de recuperació invàlid', 422);
        }
        $input = $value['input'];
        if (!is_string($input['reason'] ?? null) || !in_array($input['reason'], $this->config['reason_codes'], true)
            || !in_array($input['cancellation_mode'] ?? null, ['NORMAL', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO'], true)
            || !is_string($input['reference'] ?? null) || preg_match('/^UC075:[a-f0-9]{32}$/D', $input['reference']) !== 1) {
            throw new RuntimeException('Comanda de recuperació invàlida', 422);
        }
        if (array_key_exists('detail', $input)) {
            // Verify exact canonical text; never normalize a frozen approval command.
            if ($this->text($input, 'detail', 1, 2000) !== $input['detail']) {
                throw new RuntimeException('El detall de la comanda congelada ha canviat', 422);
            }
        }
        $result = ['stage' => $value['stage'], 'uuid_factura' => strtolower($value['uuid_factura']), 'input' => $input];
        if ($approval) {
            if (($value['approval_request_id'] ?? null) !== 'uc075.' . substr($input['reference'], 6)
                || !is_string($value['approval_actor_id'] ?? null) || trim($value['approval_actor_id']) === ''
                || !is_array($value['approval_evidence'] ?? null)
                || array_diff(array_keys($value['approval_evidence']), ['legal_basis', 'business_facts']) !== []) {
                throw new RuntimeException('Identitat de recuperació d’aprovació invàlida', 422);
            }
            foreach (['legal_basis' => 2000, 'business_facts' => 4000] as $key => $limit) {
                if ($this->text($value['approval_evidence'], $key, 12, $limit) !== $value['approval_evidence'][$key]) {
                    throw new RuntimeException('L’evidència congelada ha canviat', 422);
                }
            }
            return $result + ['approval_request_id' => $value['approval_request_id'],
                'approval_evidence' => $value['approval_evidence'], 'approval_actor_id' => $value['approval_actor_id']];
        }
        if (!is_string($value['classification_event_uuid'] ?? null) || !self::uuid($value['classification_event_uuid'])) {
            throw new RuntimeException('Identificador d’aprovació invàlid', 422);
        }
        return $result + ['classification_event_uuid' => strtolower($value['classification_event_uuid'])];
    }

    private function readInvoice(string $invoice, array $actor, callable $send): array
    {
        $view = $send($actor['actor_id'], $actor['roles'], ['action' => 'view_invoice', 'uuid_factura' => $invoice]);
        $readInvoice = $view['invoice'] ?? null;
        if (($view['ok'] ?? null) !== true || !is_int($view['_http_status'] ?? null)
            || $view['_http_status'] < 200 || $view['_http_status'] >= 300
            || !is_array($readInvoice) || ($readInvoice['uuid_factura'] ?? null) !== $invoice
            || !is_string($readInvoice['num_visible'] ?? null) || trim($readInvoice['num_visible']) === '') {
            throw new RuntimeException('No es pot consultar la factura SIF autoritzada', 503);
        }
        foreach (['tipus_factura', 'data_emissio', 'estat_factura', 'estat_aeat_registre'] as $field) {
            if (!is_string($readInvoice[$field] ?? null) || trim($readInvoice[$field]) === '') {
                throw new RuntimeException('La consulta SIF no conté les dades de revisió necessàries', 503);
            }
        }
        return $readInvoice;
    }

    private function resolveInvoice(array $request, array $actor, callable $send): array
    {
        $hasUuid = array_key_exists('uuid_factura', $request);
        $hasNumber = array_key_exists('invoice_number', $request);
        if ($hasUuid === $hasNumber) {
            throw new RuntimeException('Cal seleccionar una única factura', 422);
        }
        if ($hasUuid) {
            $invoice = strtolower($this->text($request, 'uuid_factura', 36, 36));
            if (!self::uuid($invoice)) throw new RuntimeException('Identificador de factura invàlid', 422);
            return $this->readInvoice($invoice, $actor, $send);
        }
        $number = strtoupper($this->text($request, 'invoice_number', 1, 40));
        $found = $send($actor['actor_id'], $actor['roles'], ['action' => 'search_invoice', 'num_visible' => $number]);
        $results = $found['results'] ?? null;
        if (($found['ok'] ?? null) !== true || !is_int($found['_http_status'] ?? null)
            || $found['_http_status'] < 200 || $found['_http_status'] >= 300
            || !is_array($results) || !array_is_list($results)
            || ($found['count'] ?? null) !== 1 || count($results) !== 1 || ($found['has_more'] ?? null) !== false
            || !is_array($results[0]) || ($results[0]['num_visible'] ?? null) !== $number
            || !is_string($results[0]['uuid_factura'] ?? null) || !self::uuid($results[0]['uuid_factura'])) {
            throw new RuntimeException('No s’ha trobat una única factura exacta i autoritzada', 409);
        }
        $invoice = $this->readInvoice(strtolower($results[0]['uuid_factura']), $actor, $send);
        if ($invoice['num_visible'] !== $number) {
            throw new RuntimeException('La factura consultada no coincideix amb el número seleccionat', 409);
        }
        return $invoice;
    }

    private function invoiceSummary(array $invoice): array
    {
        return array_intersect_key($invoice, array_flip([
            'num_visible', 'tipus_factura', 'data_emissio', 'estat_factura', 'estat_aeat_registre',
        ]));
    }

    private function text(array $data, string $key, int $min, int $max): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || strlen(trim($value)) < $min || strlen(trim($value)) > $max
            || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new RuntimeException('Camp invàlid: ' . $key, 422);
        }
        return trim($value);
    }
}
