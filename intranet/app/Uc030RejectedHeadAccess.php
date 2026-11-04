<?php
declare(strict_types=1);

/** Additive UC030 boundary; shared read/edit policy and transport remain independent. */
final class Uc030RejectedHeadAccess
{
    public const CSRF_SCOPE = 'uc030_head_review';
    public const MAX_BODY_BYTES = 8192;

    public static function authorize(bool $ajax): array
    {
        // An inactive or unconfigured proposal cannot open a session/DB connection.
        self::configuredRoles();
        foreach (['InvoiceTreatmentReviewRuntime', 'InvoiceFiscalCaseAccess',
            'IntranetMutationCsrf', 'Uc030RejectedHeadClient'] as $class) {
            if (!class_exists($class, false)) {
                $file = dirname(__DIR__) . '/' . $class . '.php';
                if (!is_file($file)) throw new RuntimeException('Review dependency unavailable', 503);
                require_once $file;
            }
        }
        $identity = InvoiceTreatmentReviewRuntime::authorize($ajax);
        self::assertReviewRole($identity);
        InvoiceFiscalCaseAccess::assertCanEdit($identity);
        if ($ajax) IntranetMutationCsrf::assertValid(self::CSRF_SCOPE, $_SERVER);
        new Uc030RejectedHeadClient(); // Validate fixed target before exposing an active form.
        return [$identity[0], $identity[1], $ajax ? '' : IntranetMutationCsrf::token(self::CSRF_SCOPE)];
    }

    public static function assertReviewRole(array $identity): void
    {
        $allowed = self::configuredRoles();
        if (!is_string($identity[0] ?? null) || trim($identity[0]) === ''
            || strlen($identity[0]) > 120 || preg_match('/[\x00-\x1F\x7F]/', $identity[0]) === 1
            || !is_array($identity[1] ?? null) || $identity[1] === []) {
            throw new RuntimeException('Authenticated review identity required', 401);
        }
        $roles = [];
        foreach ($identity[1] as $role) {
            if (!is_string($role) && !is_int($role)) throw new RuntimeException('Invalid authenticated role', 401);
            $value = strtoupper(trim((string) $role));
            if ($value === '' || strlen($value) > 80 || preg_match('/[,\x00-\x1F\x7F]/', $value) === 1) {
                throw new RuntimeException('Invalid authenticated role', 401);
            }
            $roles[] = $value;
        }
        if (array_intersect($allowed, $roles) === []) throw new RuntimeException('Review role denied', 403);
    }

    public static function normalize(stdClass $object): array
    {
        $request = (array) $object;
        $action = $request['action'] ?? null;
        if (!in_array($action, ['discover', 'preview', 'confirm', 'status'], true)) throw new InvalidArgumentException('Invalid review action', 422);
        if ($action === 'discover') {
            if (array_keys($request) !== ['action']) throw new InvalidArgumentException('Discovery accepts no identifiers or overrides', 422);
            return ['action' => 'discover'];
        }
        $keys = ['action', 'head_queue_id'];
        if ($action !== 'status') array_push($keys, 'successor_queue_id', 'attempt_uuid');
        if ($action === 'confirm') array_push($keys, 'command_id', 'expected_fingerprint', 'reason', 'confirmed');
        if ($action === 'status') $keys[] = 'command_id';
        if (array_diff(array_keys($request), $keys) !== []) throw new InvalidArgumentException('Unexpected review input', 422);
        foreach ($action === 'status' ? ['head_queue_id'] : ['head_queue_id', 'successor_queue_id'] as $key) {
            if (!is_int($request[$key] ?? null) || $request[$key] < 1) throw new InvalidArgumentException('Invalid queue identity', 422);
        }
        if ($action !== 'status' && $request['successor_queue_id'] <= $request['head_queue_id']) {
            throw new InvalidArgumentException('Successor must follow rejected queue entry', 422);
        }
        foreach (['attempt_uuid', 'command_id'] as $key) {
            if (array_key_exists($key, $request)) {
                $version = $key === 'command_id' ? '4' : '[1-5]';
                if (!is_string($request[$key]) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-' . $version
                    . '[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $request[$key]) !== 1) {
                    throw new InvalidArgumentException('Invalid review identity', 422);
                }
                $request[$key] = strtolower($request[$key]);
            }
        }
        if ($action !== 'status' && !isset($request['attempt_uuid'])) throw new InvalidArgumentException('Terminal attempt required', 422);
        if ($action === 'confirm') {
            if (!isset($request['command_id']) || ($request['confirmed'] ?? null) !== true
                || !is_string($request['expected_fingerprint'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $request['expected_fingerprint']) !== 1
                || !is_string($request['reason'] ?? null) || strlen(trim($request['reason'])) < 12
                || strlen($request['reason']) > 2000
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $request['reason']) === 1) {
                throw new InvalidArgumentException('Explicit review confirmation required', 422);
            }
            $request['reason'] = trim($request['reason']);
        }
        return $request;
    }

    public static function error(Throwable $error): array
    {
        $status = (int) $error->getCode();
        if (!in_array($status, [400, 401, 403, 404, 405, 409, 413, 415, 422, 429, 502, 503], true)) $status = 503;
        $message = match ($status) {
            401 => 'La sessió ha caducat. Torna a iniciar sessió i consulta el mateix capçal.',
            403 => 'No tens permís de revisió o la confirmació de sessió ha caducat.',
            404 => 'No s’ha trobat el capçal indicat.',
            409 => 'La revisió, l’evidència o la cua han canviat. Consulta l’estat abans de repetir la mateixa petició.',
            400, 405, 415, 422 => 'Revisa les referències, el motiu i la confirmació explícita.',
            413 => 'La petició de revisió supera la mida permesa.',
            429 => 'Hi ha massa peticions. Consulta l’estat abans de repetir la revisió.',
            default => 'La revisió no està disponible. Conserva la referència i consulta l’estat abans de repetir-la.',
        };
        return [$status, ['ok' => false, 'error' => $message]];
    }

    private static function configuredRoles(): array
    {
        if (getenv('SIF_UC030_HEAD_REVIEW_UI_ENABLED') !== '1') throw new RuntimeException('Rejected-head UI disabled', 503);
        $raw = getenv('SIF_UC030_HEAD_REVIEW_ROLES');
        if (!is_string($raw) || trim($raw) === '' || strlen($raw) > 4096) throw new RuntimeException('Review roles unavailable', 503);
        $roles = [];
        foreach (explode(',', $raw) as $item) {
            $role = strtoupper(trim($item));
            if (preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $role) !== 1) {
                throw new RuntimeException('Review role configuration invalid', 503);
            }
            $roles[$role] = true;
        }
        return array_keys($roles);
    }
}
