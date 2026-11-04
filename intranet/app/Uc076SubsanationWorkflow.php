<?php
declare(strict_types=1);

/** UC076 consumer. Classification, source verification and all fiscal writes stay in SIF. */
final class Uc076SubsanationWorkflow
{
    public const SESSION_KEY = '_uc076_subsanation';
    private array $session;
    private const MODES = ['SUBSANACION', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO', 'SUBSANACION_RECHAZADA'];

    public function __construct(array &$session, private array $config) { $this->session =& $session; }
    public function rebindSession(array &$session): void { $this->session =& $session; }

    public function handle(array $request, array $actor, callable $send): array
    {
        Uc076SubsanationConfig::assertReady($this->config);
        if (!is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === '' || !is_array($actor['roles'] ?? null)) {
            throw new RuntimeException('Actor no autenticat', 401);
        }
        $approve = array_intersect($actor['roles'], $this->config['approval_roles']) !== [];
        $execute = array_intersect($actor['roles'], $this->config['execution_roles']) !== [];
        if (!$approve && !$execute) throw new RuntimeException('Permís UC-076 revocat', 403);
        $action = $request['action'] ?? null;
        $keys = match ($action) {
            'status', 'reset' => ['action'],
            'prepare' => ['action', 'uuid_factura', 'reason', 'subsanation_kind', 'detail', 'legal_basis', 'business_facts', 'selection_id'],
            'recover' => ['action', 'continuation'],
            'approve', 'execute' => ['action', 'operation_id', 'confirmed'],
            'refresh' => ['action', 'operation_id'],
            default => throw new RuntimeException('Acció UC-076 desconeguda', 422),
        };
        if (array_diff(array_keys($request), $keys) !== []) throw new RuntimeException('Camps no admesos', 422);
        $work = $this->session[self::SESSION_KEY] ?? null;
        $initial = $work;
        if (is_array($work) && ($work['actor_id'] ?? null) !== $actor['actor_id']) {
            throw new RuntimeException('Operació d’un altre usuari', 403);
        }
        if ($action === 'status') return $this->response($work);
        if (in_array($action, ['prepare', 'recover', 'reset'], true)) {
            if (is_array($work) && in_array($work['state'], ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN', 'APPROVED_PENDING_EXECUTION'], true)) {
                throw new RuntimeException('Cal recuperar o completar la mateixa operació abans de substituir-la', 409);
            }
            if ($action === 'reset') {
                unset($this->session[self::SESSION_KEY]);
                return $this->response(null);
            }
            $operation = bin2hex(random_bytes(16));
            $work = ['operation_id' => $operation, 'actor_id' => $actor['actor_id'],
                'classification_event_uuid' => null, 'result' => null];
            if ($action === 'recover') {
                $continuation = $request['continuation'] ?? null;
                if (!is_array($continuation) || array_is_list($continuation)
                    || ($continuation['contract'] ?? null) !== 'UC076_CONTINUATION_V1') {
                    throw new RuntimeException('Paquet de continuació invàlid', 422);
                }
                $work['uuid_factura'] = self::uuid($continuation['uuid_factura'] ?? null);
                if (($continuation['stage'] ?? null) === 'execution') {
                    if (!$execute) throw new RuntimeException('Cal permís d’execució', 403);
                    $this->only($continuation, ['contract', 'stage', 'uuid_factura', 'classification_event_uuid']);
                    $work['classification_event_uuid'] = self::uuid($continuation['classification_event_uuid'] ?? null);
                    $work['state'] = 'APPROVED_PENDING_EXECUTION';
                    // Imported identity is never treated as proof of approval. Read SIF first.
                    $remote = $send($actor['actor_id'], $actor['roles'], $this->identity($work, 'get_record'));
                    $work = $this->readResult($work, $remote);
                } elseif (($continuation['stage'] ?? null) === 'approval') {
                    $this->only($continuation, ['contract', 'stage', 'uuid_factura', 'approval_actor_id',
                        'input', 'approval_request_id', 'approval_evidence', 'expected_proposal_fingerprint']);
                    if (!$approve || ($continuation['approval_actor_id'] ?? null) !== $actor['actor_id']) {
                        throw new RuntimeException('Només l’aprovador original pot recuperar aquesta petició', 403);
                    }
                    $work['input'] = $this->input($continuation['input'] ?? null);
                    $work['approval_evidence'] = $this->evidence($continuation['approval_evidence'] ?? null);
                    $work['approval_request_id'] = self::text($continuation, 'approval_request_id', 1, 120);
                    if (preg_match('/^uc076\.[a-f0-9]{32}$/D', $work['approval_request_id']) !== 1
                        || $work['input']['reference'] !== 'UC076:' . substr($work['approval_request_id'], 6)) {
                        throw new RuntimeException('Referències de continuació incoherents', 422);
                    }
                    $work['proposal_fingerprint'] = self::hash($continuation['expected_proposal_fingerprint'] ?? null);
                    $work['state'] = 'APPROVAL_UNKNOWN';
                } else throw new RuntimeException('Fase de continuació invàlida', 422);
            } else {
                if (!$approve) throw new RuntimeException('Cal permís d’aprovació', 403);
                $work['uuid_factura'] = self::uuid($request['uuid_factura'] ?? null);
                if (array_key_exists('selection_id', $request)) {
                    $selection = Uc076InvoiceSelection::resolve($this->session, $actor, $request['selection_id']);
                    if ($selection['uuid_factura'] !== $work['uuid_factura']) throw new RuntimeException('La factura no correspon a la selecció autoritzada', 409);
                    $work['selection_id'] = $request['selection_id'];
                }
                $work['input'] = $this->input([
                    'reason' => $request['reason'] ?? null, 'subsanation_kind' => $request['subsanation_kind'] ?? null,
                    'reference' => 'UC076:' . $operation,
                ] + (isset($request['detail']) && $request['detail'] !== '' ? ['detail' => $request['detail']] : []));
                $work['approval_evidence'] = $this->evidence(array_intersect_key($request, array_flip(['legal_basis', 'business_facts'])));
                $work['approval_request_id'] = 'uc076.' . $operation;
                try {
                    $preview = $send($actor['actor_id'], $actor['roles'],
                        $this->identity($work, 'preview_record') + ['input' => $work['input']]);
                } catch (Throwable $error) {
                    throw $this->previewFailure((int) $error->getCode());
                }
                if (!$this->remoteOk($preview)) {
                    $status = ($preview['ok'] ?? null) === false && is_int($preview['_http_status'] ?? null)
                        ? $preview['_http_status'] : 503;
                    throw $this->previewFailure($status);
                }
                if (($preview['state'] ?? null) !== 'PROPOSED'
                    || ($preview['record_type'] ?? null) !== 'SUBSANACIO'
                    || !is_array($preview['invoice'] ?? null) || !is_array($preview['source'] ?? null)
                    || ($preview['invoice']['uuid_factura'] ?? null) !== $work['uuid_factura']
                    || ($preview['source']['contract'] ?? null) !== 'FROZEN_INVOICE_V1') {
                    throw $this->previewFailure(503);
                }
                try {
                    $work['proposal_fingerprint'] = self::hash($preview['proposal_fingerprint'] ?? null);
                    $work['invoice_summary'] = ['uuid_factura' => $work['uuid_factura'],
                        'num_visible' => self::text($preview['invoice'], 'num_visible', 1, 100),
                        'total' => self::text($preview['invoice'], 'total', 1, 80)];
                    $work['source'] = ['contract' => 'FROZEN_INVOICE_V1',
                        'snapshot_sha256' => self::hash($preview['source']['snapshot_sha256'] ?? null)];
                } catch (RuntimeException) {
                    throw $this->previewFailure(503);
                }
                $work['state'] = 'PROPOSED';
            }
            if (($this->session[self::SESSION_KEY] ?? null) !== $initial) {
                throw new RuntimeException('L’operació ha canviat mentre es consultava SIF', 409);
            }
            $this->session[self::SESSION_KEY] = $work;
            return $this->response($work);
        }
        if (!is_array($work) || ($request['operation_id'] ?? null) !== $work['operation_id']) {
            throw new RuntimeException('Operació absent o canviada', 409);
        }
        if ($action === 'refresh') {
            if (!$execute) throw new RuntimeException('Cal permís de consulta de l’execució', 403);
            if ($work['classification_event_uuid'] === null) throw new RuntimeException('Cal recuperar primer l’aprovació', 409);
            $remote = $send($actor['actor_id'], $actor['roles'], $this->identity($work, 'get_record'));
            $current = $this->session[self::SESSION_KEY] ?? $work;
            $work = $this->readResult($current, $remote);
        } else {
            $isApproval = $action === 'approve';
            if (!($isApproval ? $approve : $execute)) throw new RuntimeException('Permís fiscal insuficient', 403);
            if (($request['confirmed'] ?? null) !== true) throw new RuntimeException('Cal confirmació expressa', 422);
            $states = $isApproval ? ['PROPOSED', 'APPROVAL_UNKNOWN'] : ['APPROVED_PENDING_EXECUTION', 'EXECUTION_UNKNOWN'];
            if (!in_array($work['state'], $states, true)) throw new RuntimeException('Fase fiscal incompatible', 409);
            $payload = $this->identity($work, $isApproval ? 'approve_record' : 'execute_record');
            if ($isApproval) $payload += ['input' => $work['input'], 'approval_request_id' => $work['approval_request_id'],
                'approval_evidence' => $work['approval_evidence'], 'expected_proposal_fingerprint' => $work['proposal_fingerprint']];
            $wasUnknown = str_ends_with($work['state'], '_UNKNOWN');
            $work['state'] = $isApproval ? 'APPROVAL_UNKNOWN' : 'EXECUTION_UNKNOWN';
            // The adapter must durably close the session before sending this request.
            $this->session[self::SESSION_KEY] = $work;
            try { $remote = $send($actor['actor_id'], $actor['roles'], $payload); }
            catch (Throwable $error) {
                if ((int) $error->getCode() === 401) throw $error;
                return $this->uncertain();
            }
            $current = $this->session[self::SESSION_KEY] ?? null;
            if (!is_array($current) || $current['operation_id'] !== $work['operation_id'] || $current['actor_id'] !== $actor['actor_id']) {
                throw new RuntimeException('La sessió ha canviat durant l’operació', 401);
            }
            // A slower response must not roll back a concurrent successful replay/refresh.
            if ($current['state'] !== $work['state']) return $this->response($current);
            if (!$this->remoteOk($remote)) {
                if (!$wasUnknown && ($remote['ok'] ?? null) === false && is_int($remote['_http_status'] ?? null)
                    && $remote['_http_status'] >= 400 && $remote['_http_status'] < 500) {
                    $work['state'] = 'REJECTED';
                    $this->session[self::SESSION_KEY] = $work;
                    return $this->response($work, false, 'SIF ha rebutjat l’operació. Revisa la proposta i la justificació.');
                }
                return $this->uncertain();
            }
            try {
                if ($isApproval) {
                    $classification = $remote['classification'] ?? [];
                    if (($classification['decision'] ?? null) !== 'REGISTER_SUBSANATION'
                        || ($classification['record_type'] ?? null) !== 'SUBSANACIO'
                        || ($classification['reason_code'] ?? null) !== $work['input']['reason']
                        || ($classification['record_mode'] ?? null) !== $work['input']['subsanation_kind']) {
                        throw new RuntimeException('Aprovació incoherent', 409);
                    }
                    $work['classification_event_uuid'] = self::uuid($remote['decision_event_uuid'] ?? null);
                    $work['state'] = 'APPROVED_PENDING_EXECUTION';
                } else $work = $this->readResult($work, $remote);
            } catch (Throwable) { return $this->uncertain(); }
        }
        $this->session[self::SESSION_KEY] = $work;
        return $this->response($work);
    }

    private function identity(array $work, string $action): array
    {
        $payload = ['action' => $action, 'record_type' => 'SUBSANACIO', 'uuid_factura' => $work['uuid_factura']];
        if (in_array($action, ['get_record', 'execute_record'], true)) $payload['classification_event_uuid'] = $work['classification_event_uuid'];
        return $payload;
    }

    private function readResult(array $work, array $remote): array
    {
        if (!$this->remoteOk($remote) || ($remote['decision_event_uuid'] ?? null) !== $work['classification_event_uuid']) {
            throw new RuntimeException('No es pot confirmar el resultat fiscal', 503);
        }
        $review = $remote['approved_review'] ?? null;
        if (!is_array($review) || ($review['invoice']['uuid_factura'] ?? null) !== $work['uuid_factura']
            || !in_array($review['subsanation_kind'] ?? null, self::MODES, true)) {
            throw new RuntimeException('No es poden consultar els fets aprovats', 503);
        }
        $work['invoice_summary'] = ['uuid_factura' => $work['uuid_factura'],
            'num_visible' => self::text($review['invoice'], 'num_visible', 1, 100), 'total' => self::text($review['invoice'], 'total', 1, 80)];
        $work['business_summary'] = ['reason' => self::text($review, 'reason', 1, 80), 'subsanation_kind' => $review['subsanation_kind']];
        if (($review['detail'] ?? null) !== null) $work['business_summary']['detail'] = self::text($review, 'detail', 1, 2000);
        $work['approval_evidence'] = $this->evidence($review['approval_evidence'] ?? null);
        $work['approved_by'] = self::text($review, 'approved_by', 1, 120);
        $record = $remote['fiscal_record'] ?? null;
        if (($remote['state'] ?? null) === 'APPROVED_PENDING_EXECUTION' && $record === null) {
            // Absence during a concurrent execution cannot prove that nothing committed.
            if ($work['state'] !== 'EXECUTION_UNKNOWN' && $work['result'] === null) $work['state'] = 'APPROVED_PENDING_EXECUTION';
            return $work;
        }
        if (!is_array($record) || ($record['uuid_factura'] ?? null) !== $work['uuid_factura']
            || ($record['record_type'] ?? null) !== 'SUBSANACIO' || !is_int($record['fiscal_order'] ?? null) || $record['fiscal_order'] < 1
            || !is_string($record['queue_idempotency_key'] ?? null)
            || !str_starts_with($record['queue_idempotency_key'], 'AEAT|SUBSANACIO|REF:')
            || (isset($work['input']) && $record['queue_idempotency_key'] !== 'AEAT|SUBSANACIO|REF:' . $work['input']['reference'])
            || !in_array($remote['delivery']['STATUS'] ?? null, ['PENDING', 'PROCESSING', 'RETRY', 'SENT', 'REVIEW', 'DEAD_LETTER'], true)
            || !in_array($remote['aeat']['ESTAT_AEAT'] ?? null, ['PENDING', 'ERROR', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)
            || !is_array($remote['execution_event'] ?? null)) {
            throw new RuntimeException('Resultat de subsanació incoherent', 503);
        }
        $event = self::uuid($remote['execution_event']['UUID_EVENT'] ?? null);
        if ($work['result'] !== null && ($work['result']['fiscal_order'] !== $record['fiscal_order']
            || $work['result']['queue_idempotency_key'] !== $record['queue_idempotency_key'])) {
            throw new RuntimeException('El resultat ha canviat d’identitat', 409);
        }
        if (($work['result']['delivery_status'] ?? null) === 'SENT' && $remote['delivery']['STATUS'] !== 'SENT') return $work;
        if (($work['result']['delivery_status'] ?? null) === 'DEAD_LETTER'
            && ($work['result']['aeat_status'] ?? null) === 'REJECTED'
            && in_array($remote['delivery']['STATUS'], ['PENDING', 'PROCESSING', 'RETRY', 'REVIEW'], true)) {
            return $work; // A delayed nonterminal read cannot erase the known AEAT rejection.
        }
        $work['state'] = match ($remote['delivery']['STATUS']) { 'SENT' => 'DELIVERED', 'REVIEW', 'DEAD_LETTER' => 'REQUIRES_REVIEW', default => 'QUEUED' };
        if (($remote['state'] ?? null) !== $work['state']) throw new RuntimeException('Estat remot incoherent', 503);
        $work['result'] = ['fiscal_order' => $record['fiscal_order'], 'queue_idempotency_key' => $record['queue_idempotency_key'],
            'delivery_status' => $remote['delivery']['STATUS'], 'aeat_status' => $remote['aeat']['ESTAT_AEAT'], 'execution_event_uuid' => $event];
        return $work;
    }

    private function response(?array $work, bool $ok = true, ?string $error = null): array
    {
        $continuation = null;
        if ($work !== null) {
            $continuation = ['contract' => 'UC076_CONTINUATION_V1', 'uuid_factura' => $work['uuid_factura']];
            if ($work['classification_event_uuid'] !== null) {
                $continuation += ['stage' => 'execution', 'classification_event_uuid' => $work['classification_event_uuid']];
            } else {
                $continuation += ['stage' => 'approval', 'approval_actor_id' => $work['actor_id'], 'input' => $work['input'],
                    'approval_evidence' => $work['approval_evidence'], 'approval_request_id' => $work['approval_request_id'],
                    'expected_proposal_fingerprint' => $work['proposal_fingerprint']];
            }
        }
        return ['ok' => $ok, 'workspace' => $work, 'continuation' => $continuation, 'error' => $error];
    }
    private function uncertain(): array
    {
        return $this->response($this->session[self::SESSION_KEY] ?? null, false,
            'Resultat incert. Conserva el paquet de continuació i recupera aquesta mateixa operació.');
    }
    private function remoteOk(array $remote): bool
    {
        return is_int($remote['_http_status'] ?? null) && $remote['_http_status'] >= 200
            && $remote['_http_status'] < 300 && ($remote['ok'] ?? null) === true;
    }
    /** Preview never writes: preserve authorization/availability without exposing upstream text. */
    private function previewFailure(int $status): RuntimeException
    {
        if (!in_array($status, [401, 403, 409, 422, 503], true)) $status = 503;
        $message = match ($status) {
            401 => 'La identitat fiscal de la sessió no és vàlida. Torna a iniciar sessió.',
            403 => 'No tens permís per preparar aquesta subsanació fiscal.',
            409 => 'SIF no ha pogut validar la proposta amb la font i l’estat del registre anterior. Consulta la remissió i revisa el cas abans de continuar.',
            422 => 'Les dades de la proposta de subsanació no són vàlides. Revisa els camps.',
            default => 'No es pot consultar la proposta de subsanació a SIF. Torna a consultar el mateix cas.',
        };
        return new RuntimeException($message, $status);
    }
    private function input(mixed $input): array
    {
        if (!is_array($input) || array_is_list($input)) throw new RuntimeException('Fets de subsanació invàlids', 422);
        $this->only($input, ['reason', 'subsanation_kind', 'reference', 'detail']);
        $reason = self::text($input, 'reason', 1, 80);
        if (!in_array($reason, $this->config['reason_codes'], true) || !in_array($input['subsanation_kind'] ?? null, self::MODES, true)) {
            throw new RuntimeException('Causa o modalitat no admesa', 422);
        }
        $reference = self::text($input, 'reference', 38, 38);
        if (preg_match('/^UC076:[a-f0-9]{32}$/D', $reference) !== 1) throw new RuntimeException('Referència invàlida', 422);
        $result = ['reason' => $reason, 'subsanation_kind' => $input['subsanation_kind'], 'reference' => $reference];
        if (array_key_exists('detail', $input)) $result['detail'] = self::text($input, 'detail', 1, 2000);
        return $result;
    }
    private function evidence(mixed $evidence): array
    {
        if (!is_array($evidence)) throw new RuntimeException('Cal justificació humana', 422);
        $this->only($evidence, ['legal_basis', 'business_facts']);
        return ['legal_basis' => self::text($evidence, 'legal_basis', 12, 2000), 'business_facts' => self::text($evidence, 'business_facts', 12, 4000)];
    }
    private function only(array $value, array $keys): void
    {
        if (array_diff(array_keys($value), $keys) !== []) throw new RuntimeException('Camps no admesos', 422);
    }
    private static function text(array $data, string $key, int $min, int $max): string
    {
        $text = $data[$key] ?? null;
        if (!is_string($text) || strlen(trim($text)) < $min || strlen(trim($text)) > $max
            || preg_match('//u', $text) !== 1 || str_contains($text, "\0")) throw new RuntimeException('Text invàlid: ' . $key, 422);
        return trim($text);
    }
    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new RuntimeException('Identificador fiscal invàlid', 422);
        }
        return strtolower($value);
    }
    private static function hash(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) throw new RuntimeException('Fingerprint invàlid', 422);
        return $value;
    }
}
