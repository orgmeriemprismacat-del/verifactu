<?php
declare(strict_types=1);

require_once __DIR__ . '/Domain.php';
require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';

/** Server-only composition root. No credentials, role IDs or request factories. */
final class Uc130HttpBootstrap
{
    private static ?array $identity = null;

    public static function authenticate(): array
    {
        if (self::$identity !== null) return self::$identity;
        $configOk = false;
        require dirname(__DIR__) . '/inc/comprovarSessio.php';
        if (!$configOk || !isset($_SESSION['usuari'])) {
            throw new RuntimeException('UC130_SESSION_REQUIRED', 401);
        }
        $value = $_SESSION['usuari'];
        $user = is_string($value) ? @unserialize($value, [
            'allowed_classes' => ['Usuari','Text'], 'max_depth' => 64,
        ]) : null;
        if (!$user instanceof Usuari) throw new RuntimeException('UC130_SESSION_REQUIRED', 401);
        $principal = $user->getUsuari();
        $actor = $principal instanceof Text ? trim((string)$principal->get()) : '';
        if ($actor === '' || strlen($actor) > 120 || preg_match('/[\x00-\x1f\x7f]/', $actor)) {
            throw new RuntimeException('UC130_SESSION_REQUIRED', 401);
        }
        $ids = $user->getRols();
        if (!is_array($ids) || $ids === [] || count($ids) > 100) throw new RuntimeException('UC130_ROLE_REQUIRED', 403);
        $db = new ConnexioIntranet();
        $db->connectarBD();
        try {
            // Resolve names from the current DB, never hard-code numeric IDs.
            $stmt = $db->prepare('SELECT ID, ROL FROM rols WHERE ID IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $values = array_map('strval', $ids);
            $stmt->bind_param(str_repeat('s', count($values)), ...$values);
            $stmt->execute();
            $stmt->bind_result($id, $name);
            $rows = [];
            while ($stmt->fetch()) $rows[] = ['ID'=>(string)$id, 'ROL'=>(string)$name];
            self::authorizeResolvedRoles($rows, $ids);
        } finally { $db->desconectarBD(); }
        return self::$identity = ['actor'=>$actor,'authorized'=>true,'role_ids'=>$ids];
    }

    public static function authorizeResolvedRoles(array $roleRows, array $userRoleIds): void
    {
        $authorized = false;
        foreach ($roleRows as $row) {
            if (!is_array($row) || !isset($row['ID'], $row['ROL'])
                || !in_array((string)$row['ID'], array_map('strval', $userRoleIds), true)) continue;
            $role = mb_strtolower(trim((string)$row['ROL']), 'UTF-8');
            if (in_array($role, ['secretaria','gestió'], true)) $authorized = true;
        }
        if (!$authorized) throw new RuntimeException('UC130_ROLE_REQUIRED', 403);
    }

    public static function assertPostRequest(array $server): void
    {
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('UC130_METHOD', 405);
        $fetchSite = $server['HTTP_SEC_FETCH_SITE'] ?? null;
        if ($fetchSite !== null && $fetchSite !== 'same-origin') throw new RuntimeException('UC130_ORIGIN', 403);
        $origin = $server['HTTP_ORIGIN'] ?? '';
        $allowed = array_filter(array_map('trim', explode(',', (string)(getenv('INTRANET_ALLOWED_ORIGINS') ?: ''))));
        // The allowlist is deployment configuration, not the untrusted Host header.
        if (!is_string($origin) || !in_array($origin, $allowed, true)) throw new RuntimeException('UC130_ORIGIN', 403);
        if (!preg_match('~^https://[^/]+$~D', $origin)
            && !(getenv('SIF_ENV') === 'test' && preg_match('~^http://(?:127\.0\.0\.1|localhost)(?::[0-9]+)?$~D', $origin))) {
            throw new RuntimeException('UC130_ORIGIN', 403);
        }
        IntranetMutationCsrf::assertValid('uc130commercial', $server);
    }

    public static function pageContext(): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('UC130_METHOD', 405);
        $identity = self::authenticate();
        return ['csrf_token'=>IntranetMutationCsrf::token('uc130commercial'),
            'actor_label'=>$identity['actor'], 'api_url'=>'ajax/uc130/groups.php',
            'uc107_url'=>'/uc130-enrollment.php'];
    }

    public static function localNavigation(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || !str_starts_with($value, '/') || str_starts_with($value, '//')
            || preg_match('/[\\\\\x00-\x20\x7f]/', $value) || str_contains($value, '#')) return null;
        return $value;
    }

    /** Runtime is trusted private deployment code, not a browser-supplied path. */
    public static function runtime(array $identity): array
    {
        if (getenv('PRISMA_UC130_ENABLED') !== '1' || !in_array(getenv('SIF_ENV'), ['development','test'], true)) {
            throw new RuntimeException('UC130_NOT_ACTIVATED', 503);
        }
        $configured = getenv('PRISMA_UC130_RUNTIME_FILE');
        $path = is_string($configured) ? realpath($configured) : false;
        $public = realpath(dirname(__DIR__));
        if (!$path || !is_file($path) || !is_readable($path) || !$public || str_starts_with($path, $public . '/')) {
            throw new RuntimeException('UC130_RUNTIME_UNAVAILABLE', 503);
        }
        $settings = require $path;
        if (!is_array($settings) || !($settings['intranet'] ?? null) instanceof PDO
            || !($settings['web'] ?? null) instanceof PDO
            || (isset($settings['sif']) && !$settings['sif'] instanceof PDO)) {
            throw new RuntimeException('UC130_RUNTIME_UNAVAILABLE', 503);
        }
        foreach (['intranet','web','sif'] as $key) {
            if (!isset($settings[$key])) continue;
            $db = $settings[$key];
            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') throw new RuntimeException('UC130_RUNTIME_UNAVAILABLE', 503);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
            $database = $db->query('SELECT DATABASE()')->fetchColumn();
            $allowed = getenv('SIF_ENV') === 'development'
                ? ['intranet'=>'intra_dev','web'=>'web_dev','sif'=>'sif_dev']
                : ['intranet'=>'uc130_test','web'=>'uc130_web_test','sif'=>'uc130_sif_test'];
            if ($database !== $allowed[$key]) throw new RuntimeException('UC130_DATABASE_BOUNDARY', 503);
        }
        require_once __DIR__ . '/CommercialRepository.php';
        require_once __DIR__ . '/CommercialService.php';
        require_once __DIR__ . '/LegacyCommercialSources.php';
        require_once __DIR__ . '/WebCommercialReadFence.php';
        require_once __DIR__ . '/Uc107CommercialAssociation.php';
        require_once __DIR__ . '/CommercialPaymentHandoff.php';
        $scope = $settings['authorize_company'] ?? static function (string $actor, array $company) use ($identity): void {
            // Both approved staff roles have global company administration in
            // this Intranet. A narrower existing deployment scope may override.
            if (($identity['authorized'] ?? false) !== true || !hash_equals($identity['actor'], $actor)) {
                throw new RuntimeException('UC130_COMPANY_FORBIDDEN', 403);
            }
        };
        if (!is_callable($scope)) throw new RuntimeException('UC130_RUNTIME_UNAVAILABLE', 503);
        // The shipped runtime only accepts the concrete, attested owner fence.
        // A private no-op callable must not accidentally enable confirmation.
        if (isset($settings['confirmation_fence'])) throw new RuntimeException('UC130_UNATTESTED_FENCE',503);
        $fence=null;
        if (isset($settings['receipt_fence_code'])) {
            $code=realpath((string)$settings['receipt_fence_code']);
            if (!$code || !is_file($code) || !is_readable($code) || str_starts_with($code,$public.'/')
                || !($settings['sif']??null) instanceof PDO) throw new RuntimeException('UC130_FENCE_UNAVAILABLE',503);
            require_once $code;
            if (!class_exists(\Prisma\Sif\Service\Uc130ReceiptFence::class,false)) throw new RuntimeException('UC130_FENCE_UNAVAILABLE',503);
            $ownerFence=new \Prisma\Sif\Service\Uc130ReceiptFence($settings['sif']);
            $webFence=new \Prisma\Intranet\Uc130\WebCommercialReadFence($settings['web']);
            $fence=static fn(string $actor,string $company,array $ids,callable $operation):mixed =>
                $ownerFence($actor,$company,$ids,static fn():mixed=>$webFence->run($ids,$operation));
        }
        $sources = new \Prisma\Intranet\Uc130\LegacyCommercialSources($settings['intranet'], $settings['web'],
            $settings['sif'] ?? null, $scope, $fence);
        $repository = new \Prisma\Intranet\Uc130\CommercialRepository($settings['intranet'], 'WEB');
        $service=new \Prisma\Intranet\Uc130\CommercialService($repository,$sources);
        return ['service'=>$service,'sources'=>$sources,
            'associations'=>new \Prisma\Intranet\Uc130\Uc107CommercialAssociation($settings['intranet'],$settings['web'],$service,$sources),
            'handoffs'=>new \Prisma\Intranet\Uc130\CommercialPaymentHandoff($settings['intranet'],$sources,$settings['sif']??null)];
    }
}
