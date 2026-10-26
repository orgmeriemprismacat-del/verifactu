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
        if (!is_string($action) || !in_array($action, ['status', 'refresh', 'prepare', 'import', 'approve', 'execute', 'reset'], true)) {
            throw new RuntimeException('Acció d’anul·lació desconeguda', 422);
        }
        $allowed = $action === 'prepare'
            ? ['action', 'uuid_factura', 'invoice_number', 'reason', 'cancellation_mode', 'detail', 'legal_basis', 'business_facts']
            : ($action === 'import' ? ['action', 'handoff']
                : (in_array($action, ['status', 'reset'], true) ? ['action']
                    : ($action === 'refresh' ? ['action', 'operation_id'] : ['action', 'operation_id', 'confirmed'])));
        if (array_diff(array_keys($request), $allowed) !== []) {
            throw new RuntimeException('La petició conté camps no admesos', 422);
        }
        $workspace = $this->session[self::KEY] ?? null;
        if (is_array($workspace) && ($workspace['actor_id'] ?? null) !== $actor['actor_id']) {
            throw new RuntimeException('L’operació pertany a un altre usuari de la sessió', 403);
        }
        if ($action === 'status') {
            if (is_array($workspace) && is_string($workspace['classification_event_uuid'] ?? null)) {
                return $this->refresh($workspace, $actor, $send);
            }
            return ['ok' => true, 'workspace' => $workspace];
        }
        if (in_array($action, ['prepare', 'import', 'reset'], true)) {
            if (is_array($workspace) && in_array($workspace['state'], ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN', 'APPROVED', 'READY_FOR_EXECUTION'], true)) {
                throw new RuntimeException('Cal recuperar o completar la mateixa operació abans de substituir-la', 409);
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
                $workspace = ['operation_id' => bin2hex(random_bytes(16)), 'actor_id' => $actor['actor_id'],
                    // An imported preparation may already have reached SIF. The
                    // conservative UNKNOWN state permits only the same replay.
                    'state' => $recoverApproval ? 'APPROVAL_UNKNOWN' : 'READY_FOR_EXECUTION',
                    'uuid_factura' => $handoff['uuid_factura'],
                    'classification_event_uuid' => $handoff['classification_event_uuid'] ?? null,
                    'approval_evidence' => $handoff['approval_evidence'] ?? null,
                    'approval_request_id' => $handoff['approval_request_id'] ?? null,
                    'approved_review_verified' => false, 'result' => null];
                if ($recoverApproval) {
                    $workspace['input'] = $handoff['input'];
                    $readInvoice = $this->readInvoice($handoff['uuid_factura'], $actor, $send);
                    $workspace['invoice_summary'] = $this->invoiceSummary($readInvoice);
                } else {
                    // An imported UUID is an identifier, never proof or narrative
                    // of an approval. SIF supplies the facts before confirmation.
                    $remote = $send($actor['actor_id'], $actor['roles'], $this->readIdentity($workspace));
                    $workspace = $this->readResult($workspace, $remote);
                }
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
                'classification_event_uuid' => null, 'approved_review_verified' => false, 'result' => null];
            $this->session[self::KEY] = $workspace;
            return ['ok' => true, 'workspace' => $workspace];
        }
        if (!is_array($workspace) || ($request['operation_id'] ?? null) !== $workspace['operation_id']) {
            throw new RuntimeException('Operació absent o canviada; torna a consultar-la', 409);
        }
        if ($action === 'refresh') {
            if (!is_string($workspace['classification_event_uuid'] ?? null)) {
                throw new RuntimeException('Cal recuperar primer l’aprovació amb la mateixa petició', 409);
            }
            return $this->refresh($workspace, $actor, $send);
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
        if (!$approve && ($workspace['approved_review_verified'] ?? false) !== true) {
            throw new RuntimeException('Cal consultar i revisar els fets aprovats a SIF abans de confirmar', 409);
        }
        $payload = ['action' => $approve ? 'approve_record' : 'execute_record',
            'uuid_factura' => $workspace['uuid_factura'], 'record_type' => 'ANULACIO'];
        if ($approve) {
            $payload['input'] = $workspace['input'];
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
            && (in_array($current['state'], ['QUEUED', 'DELIVERED', 'REQUIRES_REVIEW'], true)
                || ($approve && $current['state'] === 'APPROVED'))) {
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
            if (array_key_exists('fiscal_record', $response)) {
                try {
                    $workspace = $this->readResult($workspace, $response);
                    $this->session[self::KEY] = $workspace;
                    return ['ok' => true, 'workspace' => $workspace];
                } catch (Throwable) {
                    return ['ok' => false, 'error_code' => 'REMOTE_RESULT_UNKNOWN', 'workspace' => $workspace];
                }
            }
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
        // Query approval/queue/AEAT separately. A status read never executes a
        // command, including after a successful but lost HTTP response.
        return $this->refresh($workspace, $actor, $send);
    }

    private function readIdentity(array $workspace): array
    {
        return ['action' => 'get_record', 'uuid_factura' => $workspace['uuid_factura'],
            'record_type' => 'ANULACIO', 'classification_event_uuid' => $workspace['classification_event_uuid']];
    }

    private function refresh(array $workspace, array $actor, callable $send): array
    {
        try {
            $remote = $send($actor['actor_id'], $actor['roles'], $this->readIdentity($workspace));
            $workspace = $this->readResult($workspace, $remote);
        } catch (Throwable $error) {
            if ((int) $error->getCode() === 401) throw $error;
            return ['ok' => false, 'error_code' => 'REMOTE_STATUS_NOT_CONFIRMED',
                'error' => 'No es pot consultar l’estat a SIF. Conserva la mateixa operació i torna a consultar-la.',
                'workspace' => $workspace];
        }
        $this->session[self::KEY] = $workspace;
        return ['ok' => true, 'workspace' => $workspace];
    }

    private function readResult(array $workspace, array $remote): array
    {
        if (($remote['ok'] ?? null) !== true || !is_int($remote['_http_status'] ?? null)
            || $remote['_http_status'] < 200 || $remote['_http_status'] >= 300
            || ($remote['decision_event_uuid'] ?? null) !== $workspace['classification_event_uuid']) {
            throw new RuntimeException('SIF no ha confirmat aquesta aprovació', 503);
        }
        $review = $remote['approved_review'] ?? null;
        if (!is_array($review) || ($review['invoice']['uuid_factura'] ?? null) !== $workspace['uuid_factura']
            || !is_array($review['input'] ?? null)) {
            throw new RuntimeException('Fets aprovats no disponibles', 503);
        }
        $input = $review['input'];
        $this->assertInput($input, false);
        if (($review['reason'] ?? null) !== $input['reason']
            || ($review['cancellation_mode'] ?? null) !== $input['cancellation_mode']
            || ($review['detail'] ?? null) !== ($input['detail'] ?? null)) {
            throw new RuntimeException('Fets aprovats incoherents', 503);
        }
        $evidence = $review['approval_evidence'] ?? null;
        if (!is_array($evidence) || array_diff(array_keys($evidence), ['legal_basis', 'business_facts']) !== []) {
            throw new RuntimeException('Justificació aprovada no disponible', 503);
        }
        $workspace['input'] = $input;
        $workspace['invoice_summary'] = ['num_visible' => $this->text($review['invoice'], 'num_visible', 1, 100),
            'total' => $this->text($review['invoice'], 'total', 1, 80)];
        $workspace['approval_evidence'] = [
            'legal_basis' => $this->text($evidence, 'legal_basis', 12, 2000),
            'business_facts' => $this->text($evidence, 'business_facts', 12, 4000),
        ];
        $workspace['approved_by'] = $this->text($review, 'approved_by', 1, 120);
        $workspace['approved_review_verified'] = true;
        $record = $remote['fiscal_record'] ?? null;
        if (($remote['state'] ?? null) === 'APPROVED_PENDING_EXECUTION' && $record === null) {
            // A concurrent command may still commit after this read. Absence
            // never clears UNKNOWN or a previously confirmed fiscal result.
            if ($workspace['state'] !== 'EXECUTION_UNKNOWN' && $workspace['result'] === null
                && $workspace['state'] !== 'READY_FOR_EXECUTION') $workspace['state'] = 'APPROVED';
            return $workspace;
        }
        if (!is_array($record) || ($record['uuid_factura'] ?? null) !== $workspace['uuid_factura']
            || ($record['record_type'] ?? null) !== 'ANULACIO'
            || !is_int($record['fiscal_order'] ?? null) || $record['fiscal_order'] < 1
            || ($record['queue_idempotency_key'] ?? null) !== 'AEAT|ANULACIO|REF:' . $input['reference']
            || !in_array($remote['delivery']['STATUS'] ?? null, ['PENDING', 'PROCESSING', 'RETRY', 'SENT', 'REVIEW', 'DEAD_LETTER'], true)
            || !in_array($remote['aeat']['ESTAT_AEAT'] ?? null, ['PENDING', 'ERROR', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)
            || !is_array($remote['execution_event'] ?? null)
            || !is_string($remote['execution_event']['UUID_EVENT'] ?? null)
            || !self::uuid($remote['execution_event']['UUID_EVENT'])) {
            throw new RuntimeException('Resultat fiscal incoherent', 503);
        }
        if ($workspace['result'] !== null
            && ($workspace['result']['fiscal_order'] !== $record['fiscal_order']
                || $workspace['result']['queue_idempotency_key'] !== $record['queue_idempotency_key'])) {
            throw new RuntimeException('El resultat ha canviat d’identitat', 409);
        }
        if (($workspace['result']['delivery_status'] ?? null) === 'SENT' && $remote['delivery']['STATUS'] !== 'SENT') return $workspace;
        if ($remote['delivery']['STATUS'] === 'SENT'
            && !in_array($remote['aeat']['ESTAT_AEAT'], ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
            throw new RuntimeException('L’enviament no té resposta AEAT terminal confirmada', 503);
        }
        $state = match ($remote['delivery']['STATUS']) {
            'SENT' => $remote['aeat']['ESTAT_AEAT'] === 'REJECTED' ? 'REQUIRES_REVIEW' : 'DELIVERED',
            'REVIEW', 'DEAD_LETTER' => 'REQUIRES_REVIEW', default => 'QUEUED',
        };
        if (($remote['state'] ?? null) !== $state) throw new RuntimeException('Estat fiscal incoherent', 503);
        $workspace['state'] = $state;
        $workspace['result'] = ['fiscal_order' => $record['fiscal_order'],
            'queue_idempotency_key' => $record['queue_idempotency_key'],
            'delivery_status' => $remote['delivery']['STATUS'], 'aeat_status' => $remote['aeat']['ESTAT_AEAT'],
            'execution_event_uuid' => $remote['execution_event']['UUID_EVENT']];
        return $workspace;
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
            || !is_string($value['uuid_factura'] ?? null) || !self::uuid($value['uuid_factura'])) {
            throw new RuntimeException('Paquet de recuperació invàlid', 422);
        }
        if (!$approval) {
            if (!is_string($value['classification_event_uuid'] ?? null) || !self::uuid($value['classification_event_uuid'])) {
                throw new RuntimeException('Identificador d’aprovació invàlid', 422);
            }
            // Older packets contain a narrative input. Reject injected native
            // fields, but never use that narrative as an approved command.
            if (array_key_exists('input', $value)) $this->assertInput($value['input'], false);
            return ['stage' => 'execution', 'uuid_factura' => strtolower($value['uuid_factura']),
                'classification_event_uuid' => strtolower($value['classification_event_uuid'])];
        }
        $input = $value['input'] ?? null;
        $this->assertInput($input, true);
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
        throw new RuntimeException('Paquet de recuperació invàlid', 422);
    }

    private function assertInput(mixed $input, bool $requireCurrentReason): void
    {
        if (!is_array($input) || array_is_list($input)
            || array_diff(array_keys($input), ['reason', 'cancellation_mode', 'reference', 'detail']) !== []
            || !is_string($input['reason'] ?? null) || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $input['reason']) !== 1
            || ($requireCurrentReason && !in_array($input['reason'], $this->config['reason_codes'], true))
            || !in_array($input['cancellation_mode'] ?? null, ['NORMAL', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO'], true)
            || !is_string($input['reference'] ?? null)
            || preg_match($requireCurrentReason ? '/^UC075:[a-f0-9]{32}$/D' : '/^[A-Za-z0-9._:-]{1,48}$/D', $input['reference']) !== 1) {
            throw new RuntimeException('Comanda de recuperació invàlida', 422);
        }
        if (array_key_exists('detail', $input) && $this->text($input, 'detail', 1, 2000) !== $input['detail']) {
            throw new RuntimeException('El detall de la comanda congelada ha canviat', 422);
        }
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
