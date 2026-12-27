<?php

declare(strict_types=1);

/** Ordinary cancellation orchestration. SIF remains the economic authority. */
final class EnrollmentCancellationWorkflow
{
    private const APPLIED = ['ECONOMIC_FISCAL_APPLIED', 'ACADEMIC_REVIEW_REQUIRED', 'ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED', 'COMPLETED'];

    public function __construct(private Closure $sif, private Closure $academic, private Closure $eligible, private string $reasonCode = 'ADMIN_CANCELLATION') {}

    public function handle(string $action, int $id, string $actor, array $roles, array $input, array &$requests): array
    {
        if ($id < 1 || $actor === '' || $roles === []) { throw new RuntimeException('Identitat de baixa no vàlida', 422); }
        if (!in_array($action, ['preview', 'execute', 'status', 'complete'], true)) { throw new RuntimeException('Acció de baixa no vàlida', 422); }
        ($this->eligible)($id);
        $request = $requests[$id] ?? null;
        if ($request === null) {
            if ($action !== 'preview') { throw new RuntimeException('Cal preparar la baixa abans de continuar', 409); }
            if (count($requests) >= 100) { throw new RuntimeException('Massa baixes obertes en aquesta sessió', 409); }
            $request = 'CANCEL-' . bin2hex(random_bytes(16));
            $requests[$id] = $request;
        }
        if (!is_string($request) || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $request) !== 1) { throw new RuntimeException('Referència de baixa no vàlida', 409); }
        $base = ['request_id' => $request, 'id_insc' => $id];
        if ($action === 'execute') {
            if (!is_array($input['decision'] ?? null)) { throw new RuntimeException('Cal indicar la decisió de baixa', 422); }
            return $this->call($actor, $roles, $base + ['action' => 'execute', 'decision' => $input['decision']]);
        }
        // Status is consulted before a repeat preview, since the consumed funds
        // must never replace an already committed snapshot.
        $status = $this->call($actor, $roles, $base + ['action' => 'status'], $action === 'preview');
        $case = $status['case'] ?? null;
        if ($case !== null) {
            if (!is_array($case) || ($case['request_id'] ?? '') !== $request || ($case['enrollment_id'] ?? null) !== $id) { throw new RuntimeException('La baixa SIF no correspon a aquesta inscripció', 409); }
        }
        if ($action === 'status') { return $status; }
        if ($action === 'preview') {
            if (is_array($case) && in_array($case['state'] ?? '', self::APPLIED, true)) {
                return ['ok' => true, 'request_id' => $request, 'state' => $case['state'], 'resume' => true,
                    'snapshot' => $case['snapshot'], 'decision' => $case['decision'], 'capabilities' => [
                        'economic_actions' => [$case['decision']['economic_action']],
                        'fiscal_actions' => [$case['decision']['fiscal_action']],
                    ]];
            }
            return $this->call($actor, $roles, $base + ['action' => 'preview', 'reason_code' => $this->reasonCode]);
        }
        if (!is_array($case) || !in_array($case['state'] ?? '', self::APPLIED, true)) { throw new RuntimeException('Cal resoldre l’economia i la fiscalitat abans de la baixa acadèmica', 409); }
        $state = $case['state'];
        if ($state === 'COMPLETED') { return ['ok' => true, 'request_id' => $request, 'state' => $state, 'idempotency_reused' => true]; }
        $reason = trim((string) ($case['decision']['administrative_reason'] ?? ''));
        if ($reason === '' || trim((string) ($input['motiu'] ?? '')) !== $reason) { throw new RuntimeException('El motiu ha de coincidir amb la decisió aplicada', 409); }
        if (in_array($state, ['ECONOMIC_FISCAL_APPLIED', 'ACADEMIC_REVIEW_REQUIRED'], true)) {
            $academic = ($this->academic)($id, $request, $actor, $reason);
            $reply = $this->call($actor, $roles, $base + ['action' => 'academic', 'academic' => $academic]);
            $state = $reply['state'] ?? '';
            if ($state === 'ACADEMIC_REVIEW_REQUIRED') {
                return $reply + ['message' => 'La baixa està registrada; cal reintentar la retirada d’accés al curs.'];
            }
            if ($state !== 'ACADEMIC_APPLIED') { throw new RuntimeException('No s’ha confirmat la fase acadèmica', 502); }
        }
        return $this->call($actor, $roles, $base + ['action' => 'communicate',
            'suppress_student_notification' => filter_var($input['suppress_student_notification'] ?? false, FILTER_VALIDATE_BOOL)]);
    }

    private function call(string $actor, array $roles, array $payload, bool $allowMissing = false): array
    {
        $reply = ($this->sif)($actor, $roles, $payload);
        if (!is_array($reply)) { throw new RuntimeException('Resposta SIF no vàlida', 502); }
        $code = $reply['_http_status'] ?? 0;
        unset($reply['_http_status']);
        if ($allowMissing && $code === 404) { return []; }
        if (!is_int($code) || $code < 200 || $code >= 300 || ($reply['ok'] ?? false) !== true) {
            throw new RuntimeException($code >= 400 && $code < 500 ? (string) ($reply['error'] ?? 'Operació rebutjada pel SIF') : 'El servei SIF no ha confirmat l’operació',
                in_array($code, [403, 409, 422], true) ? $code : 502);
        }
        return $reply;
    }
}
