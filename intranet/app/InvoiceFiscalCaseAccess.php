<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceTreatmentReviewRuntime.php';

/** A separate mutation boundary; existing UC-001/007 read pins remain unchanged. */
final class InvoiceFiscalCaseAccess
{
    private const SCOPE = 'uc074_workflow';

    public static function bootstrap(array $identity): array
    {
        if (getenv('SIF_UC074_WORKFLOW_UI_ENABLED') !== '1') return ['enabled' => false, 'csrf' => ''];
        self::dependencies();
        try {
            self::assertCanEdit($identity);
        } catch (RuntimeException $error) {
            if ($error->getCode() === 403) return ['enabled' => false, 'csrf' => ''];
            throw $error;
        }
        // Validate transport configuration before presenting an active workflow.
        new InvoiceFiscalCaseClient();
        return ['enabled' => true, 'csrf' => IntranetMutationCsrf::token(self::SCOPE)];
    }

    public static function authorize(): array
    {
        if (getenv('SIF_UC074_WORKFLOW_UI_ENABLED') !== '1') throw new RuntimeException('Fiscal workflow disabled', 503);
        self::dependencies();
        // Refresh session and roles for every command; same-origin/AJAX checked here.
        $identity = InvoiceTreatmentReviewRuntime::authorize(true);
        self::assertCanEdit($identity);
        IntranetMutationCsrf::assertValid(self::SCOPE, $_SERVER);
        return $identity;
    }

    public static function assertCanEdit(array $identity, ?callable $connectionFactory = null): void
    {
        if (!is_string($identity[0] ?? null) || $identity[0] === '' || !is_array($identity[1] ?? null)) {
            throw new RuntimeException('Authenticated fiscal actor required', 401);
        }
        if ($connectionFactory === null) {
            if (!class_exists('ConnexioIntranet', false)) {
                $path = dirname(__DIR__) . '/ConnexioIntranet.php';
                if (!is_file($path)) throw new RuntimeException('Fiscal permission dependency unavailable', 503);
                require_once $path;
            }
            $connectionFactory = static fn (): object => new ConnexioIntranet();
        }
        $connection = $connectionFactory();
        try {
            $connection->connectarBD();
            $statement = $connection->prepare('SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
            if (!$statement) throw new RuntimeException('Fiscal permission policy unavailable', 503);
            $page = '/alumnes/factura/';
            $statement->bind_param('s', $page);
            if ($statement->execute() === false) throw new RuntimeException('Fiscal permission policy unavailable', 503);
            $statement->store_result();
            if ((int) $statement->num_rows !== 1) throw new RuntimeException('Fiscal edit policy absent or ambiguous', 403);
            $statement->bind_result($allowedRoles);
            if (!$statement->fetch() || !is_string($allowedRoles)) throw new RuntimeException('Fiscal edit policy unavailable', 403);
            $allowed = array_filter(array_map(static fn (string $role): string => strtoupper(trim($role)), explode('|', $allowedRoles)));
            $actorRoles = [];
            foreach ($identity[1] as $role) {
                if (is_string($role) || is_int($role)) $actorRoles[] = strtoupper(trim((string) $role));
            }
            if ($allowed === [] || array_intersect($allowed, $actorRoles) === []) {
                throw new RuntimeException('Fiscal page edit permission denied', 403);
            }
        } catch (RuntimeException $error) {
            if (in_array($error->getCode(), [401, 403, 503], true)) throw $error;
            throw new RuntimeException('Fiscal permission service unavailable', 503);
        } catch (Throwable $error) {
            throw new RuntimeException('Fiscal permission service unavailable', 503);
        } finally {
            try { $connection->closeStmt(); } catch (Throwable $ignored) {}
            try { $connection->desconectarBD(); } catch (Throwable $ignored) {}
        }
        // Actual UC-074 approval and per-executor scopes are independently derived by SIF.
    }

    public static function error(Throwable $error): array
    {
        $status = (int) $error->getCode();
        if (!in_array($status, [400, 401, 403, 404, 405, 409, 413, 415, 422, 429, 502, 503], true)) $status = 503;
        $message = match ($status) {
            401 => 'La sessió ha caducat. Torna a iniciar sessió.',
            403 => 'No tens permís per fer aquesta operació fiscal o la sessió de confirmació ha caducat.',
            404 => 'No s’ha trobat cap cas fiscal autoritzat amb aquesta referència.',
            409 => 'El cas o la proposta han canviat. Consulta l’estat i revisa una proposta vigent abans de confirmar.',
            413 => 'El contingut del cas fiscal supera la mida permesa.',
            400, 405, 415, 422 => 'Revisa les dades del cas fiscal i torna-ho a provar.',
            429 => 'Hi ha massa peticions. Consulta l’estat abans de tornar-ho a provar.',
            default => 'El circuit fiscal no està disponible. Conserva la referència del cas i consulta’n l’estat abans de repetir una operació.',
        };
        return [$status, ['ok' => false, 'error' => $message]];
    }

    private static function dependencies(): void
    {
        foreach (['IntranetMutationCsrf.php', 'InvoiceFiscalCaseClient.php', 'InvoiceFiscalCaseRequest.php'] as $file) {
            if (!is_file(dirname(__DIR__) . '/' . $file)) throw new RuntimeException('Fiscal workflow dependency unavailable', 503);
            require_once dirname(__DIR__) . '/' . $file;
        }
    }
}
