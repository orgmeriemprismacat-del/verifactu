<?php

declare(strict_types=1);

require_once __DIR__ . '/LegacyInvoiceReadContext.php';
require_once __DIR__ . '/LegacyInvoiceMutationAuthorization.php';
require_once __DIR__ . '/SifAuthenticatedActor.php';
require_once __DIR__ . '/SifInternalApiClient.php';
require_once __DIR__ . '/EnrollmentCancellationWorkflow.php';
require_once __DIR__ . '/EnrollmentCancellationRuntime.php';

final class EnrollmentCancellationEndpoint
{
    public static function run(bool $complete): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        $user = $intranet = null;
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); throw new RuntimeException('Cal utilitzar POST', 405); }
            if (getenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED') !== '1') { throw new RuntimeException('El circuit de baixa no està habilitat', 503); }
            [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
            LegacyInvoiceMutationAuthorization::assertSameOrigin();
            LegacyInvoiceMutationAuthorization::assertCanEdit($user, $intranet, '/alumnes/mostrar-alumne/');
            $token = $_SESSION['csrf_alumnes_lifecycle'] ?? null;
            $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!is_string($token) || !is_string($provided) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1
                || !hash_equals($token, $provided)) { throw new RuntimeException('Token CSRF no vàlid', 403); }
            // The old standalone/session workflow can execute RETURN/CREDIT
            // and bypass the #2008 journal, PAY revocation and FAC044 handoff.
            // When the existing transitional gate is selected, all new
            // operations and recoveries belong to the dedicated modal.
            if (EnrollmentCancellationRuntime::transitionalEnabled()) {
                throw new RuntimeException('Utilitza Donar de baixa de la Consulta alumne. Si hi ha una baixa anterior iniciada, cal recuperar la mateixa petició amb el circuit transitori o conciliar-la.',409);
            }
            [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
            if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json') { throw new RuntimeException('Cal enviar JSON', 415); }
            $raw = file_get_contents('php://input', false, null, 0, 16385);
            if (!is_string($raw) || strlen($raw) > 16384) { throw new RuntimeException('Petició massa gran', 413); }
            try { $input = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
            catch (JsonException) { throw new RuntimeException('JSON no vàlid', 400); }
            if (!is_array($input) || array_is_list($input)) { throw new RuntimeException('Cal un objecte JSON', 422); }
            $allowed = $complete ? ['id_insc', 'motiu', 'suppress_student_notification'] : ['action', 'id_insc', 'decision'];
            if (array_diff(array_keys($input), $allowed) !== []) { throw new RuntimeException('Camps de baixa no autoritzats', 422); }
            $id = filter_var($input['id_insc'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) { throw new RuntimeException('Inscripció no vàlida', 422); }
            $action = $complete ? 'complete' : ($input['action'] ?? '');
            if (!is_string($action) || (!$complete && !in_array($action, ['preview', 'execute', 'status'], true))) { throw new RuntimeException('Acció no vàlida', 422); }
            $client = new SifInternalApiClient();
            $academic = EnrollmentCancellationRuntime::academic();
            $workflow = new EnrollmentCancellationWorkflow(
                fn (string $a, array $r, array $p): array => $client->manageEnrollmentCancellation($a, $r, $p),
                fn (int $i, string $q, string $a, string $reason): array => $academic->complete($i, $q, $a, $reason),
                fn (int $i) => $academic->assertEligible($i)
            );
            $_SESSION['sif_enrollment_cancellation'] ??= [];
            if (!is_array($_SESSION['sif_enrollment_cancellation'])) { throw new RuntimeException('Sessió de baixa no vàlida', 409); }
            $result = $workflow->handle($action, $id, $actor, $roles, $input, $_SESSION['sif_enrollment_cancellation']);
            http_response_code(200);
            echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            $code = (int) $error->getCode(); $code = $code >= 400 && $code <= 599 ? $code : 500;
            http_response_code($code);
            echo json_encode(['ok' => false, 'error' => $code >= 500 ? 'No s’ha pogut confirmar la baixa. Reintenta la mateixa operació.' : $error->getMessage()], JSON_UNESCAPED_UNICODE);
        } finally { LegacyInvoiceReadContext::persist($user, $intranet); }
    }
}
