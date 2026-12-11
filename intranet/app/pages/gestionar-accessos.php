<?php
declare(strict_types=1);

header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

require_once dirname(__DIR__) . '/IntranetAccessManagerPolicy.php';
require_once dirname(__DIR__) . '/IntranetAccessManagerRoute.php';
require_once dirname(__DIR__) . '/SifAuthenticatedActor.php';
require_once dirname(__DIR__) . '/IntranetRuntimeEnvironment.php';

function accessManagerError(int $status): never {
    // Reuse the safe INTRA DEV login error view; never disclose private
    // authorization details or alter the session/ACL outcome.
    require_once dirname(__DIR__) . '/IntranetErrorPage.php';
    IntranetErrorPage::render($status, 'access-manager');
    exit;
}
function accessManagerEsc(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
/**
 * Read access is granted by the actual apartats ACL together with owner and
 * SUPERADMIN checks. Mutations require both independent deployment switches.
 */
function accessManagerWriteEnabled(): bool {
    return getenv('INTRANET_ACCESS_MANAGER_ENABLED') === '1'
        && getenv('INTRANET_ACCESS_MANAGER_WRITE_ENABLED') === '1';
}

/** Dedicated least-privilege writer settings from the private DEV runtime. */
function accessManagerWriterSettings(): ?array {
    $dsn = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_DSN') ?: '');
    $user = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_USER') ?: '');
    $pass = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_PASSWORD') ?: '');
    if (!preg_match('/^mysql:host=([^;]+);port=([0-9]+);dbname=intra_dev;charset=utf8mb4$/D', $dsn, $matches)
        || $user === '' || $pass === '' || (int)$matches[2] < 1 || (int)$matches[2] > 65535) {
        return null;
    }
    return ['host' => $matches[1], 'port' => (int)$matches[2], 'user' => $user, 'password' => $pass];
}

function accessManagerDb(): mysqli {
    $db = null;
    $stage = 'START';
    try {
        // A GET remains a read-only view even when mutations are configured.
        // Never require writer credentials just to open an authorized screen.
        // A POST cannot touch the writer unless both independent switches are on.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && accessManagerWriteEnabled()) {
            $stage = 'WRITER_CONFIGURATION';
            // A dedicated writer with a verified target is required for mutations.
            $writer = accessManagerWriterSettings();
            if ($writer === null) {
                throw new RuntimeException('Connexió d’escriptura no configurada', 503);
            }
            $stage = 'WRITER_CONNECTION';
            $db = new mysqli($writer['host'], $writer['user'], $writer['password'], 'intra_dev', $writer['port']);
            if (!$db->set_charset('utf8mb4')) {
                throw new RuntimeException('Connexió d’escriptura no disponible', 503);
            }
        } else {
            $stage = 'READER_CONNECTION';
            // Use the already configured intranet read channel while every POST
            // is denied by the separate WRITE_ENABLED flag.
            require_once dirname(__DIR__) . '/ConnexioIntranet.php';
            $reader = new ConnexioIntranet();
            $reader->connectarBD();
            $db = $reader->connexio;
            if (!$db instanceof mysqli) {
                throw new RuntimeException('Connexió de consulta no disponible', 503);
            }
            // Server-side defense in depth, not only disabled HTML controls.
            $db->query('SET SESSION TRANSACTION READ ONLY');
        }
        $stage = 'PRIVATE_SCOPE';
        $scopePath = dirname(__DIR__, 2) . '/private/config/intra-dev-access.json';
        if (is_link($scopePath) || !is_file($scopePath)) {
            throw new RuntimeException('Configuració privada no disponible', 503);
        }
        $scope = json_decode((string) file_get_contents($scopePath), true, 32, JSON_THROW_ON_ERROR);
        $stage = 'DATABASE_IDENTITY';
        $identity = $db->query('SELECT DATABASE(), @@server_uuid');
        $row = $identity->fetch_row();
        $identity->free();
        if (!is_array($scope) || ($scope['format'] ?? '') !== 'PRISMA_INTRA_DEV_ACCESS_V2'
            || !is_string($scope['server_uuid'] ?? null)
            || $row !== ['intra_dev', $scope['server_uuid']]) {
            throw new RuntimeException('Destinació BD no verificada', 503);
        }
        return $db;
    } catch (Throwable $error) {
        // Diagnostic code only; no DSN, user, password, UUID or SQL exception text.
        error_log('INTRA_ACCESS_MANAGER_DB_FAILED stage=' . $stage . ' class=' . get_class($error));
        if ($db instanceof mysqli) {
            $db->close();
        }
        throw $error;
    }
}
function accessManagerEncryptionKey(): string {
    require_once dirname(__DIR__) . '/ConnexioWeb.php';
    $db = new ConnexioWeb();
    try {
        $db->connectarBD();
        $statement = $db->prepare(
            'SELECT VALOR FROM params WHERE TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP '
            . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)'
        );
        $type = 'keyEncriptar';
        $statement->bind_param('s', $type);
        $statement->execute();
        $statement->store_result();
        if ($statement->num_rows !== 1) {
            throw new RuntimeException('Clau no disponible');
        }
        $statement->bind_result($key);
        if (!$statement->fetch() || !is_string($key) || $key === '') {
            throw new RuntimeException('Clau no disponible');
        }
        return $key;
    } finally {
        $db->desconectarBD();
    }
}
function accessManagerLegacyPassword(string $password, string $key): string {
    $iv = random_bytes(16);
    $ciphertext = openssl_encrypt($password, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if (!is_string($ciphertext) || $ciphertext === '') {
        throw new RuntimeException('Error de xifrat');
    }
    return base64_encode($iv . hash_hmac('sha256', $ciphertext, $key, true) . $ciphertext);
}

try {
    IntranetRuntimeEnvironment::load();
} catch (Throwable $error) {
    error_log('INTRA_ACCESS_MANAGER_RUNTIME_FAILED class=' . get_class($error));
    accessManagerError(503);
}
if (getenv('SIF_ENV') !== 'development') {
    error_log('INTRA_ACCESS_MANAGER_ENV_NOT_DEV');
    accessManagerError(503);
}
require dirname(__DIR__) . '/inc/comprovarSessio.php';
if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE
    || !is_string($_SESSION['usuari'] ?? null)
    || !isset($_SESSION['dev_seen_at']) || !is_int($_SESSION['dev_seen_at'])
    || $_SESSION['dev_seen_at'] > time()
    || time() - $_SESSION['dev_seen_at'] > 1800) {
    error_log('INTRA_ACCESS_MANAGER_SESSION_NOT_VALID');
    accessManagerError(401);
}
$user = @unserialize($_SESSION['usuari'], [
    'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64
]);
try {
    [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    accessManagerError(in_array($status, [401, 403], true) ? $status : 503);
}
if (!IntranetAccessManagerPolicy::isOwner($actor)) {
    error_log('INTRA_ACCESS_MANAGER_OWNER_DENIED');
    accessManagerError(403);
}

// SUPERADMIN is stored as a numeric role ID in usuaris.ROLS.
$authStage = 'DATABASE';
try {
    $db = accessManagerDb();
    // Authorize against the single actual ACL row during the route migration.
    // Never grant permission merely because a URL alias matches.
    $authStage = 'PROTECTED_ROUTE';
    $aclRoute = IntranetAccessManagerRoute::databaseUrl($db);
    // Same verified intra_dev connection; no second legacy DB lookup.
    $authStage = 'SUPERADMIN_ROLE_LOOKUP';
    $stmt = $db->prepare('SELECT ID FROM rols WHERE UPPER(ROL) = ?');
    $requiredName = IntranetAccessManagerPolicy::ROLE;
    $stmt->bind_param('s', $requiredName);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows !== 1) {
        throw new RuntimeException('Role mapping unavailable');
    }
    $stmt->bind_result($superadminRoleId);
    $stmt->fetch();
    $stmt->close();
    $superadminRoleId = (int)$superadminRoleId;
    if (!IntranetAccessManagerPolicy::allowed($actor, $roles, $superadminRoleId)) {
        error_log('INTRA_ACCESS_MANAGER_SUPERADMIN_ROLE_DENIED');
        accessManagerError(403);
    }
    $authStage = 'ACL_READ';
    $stmt = $db->prepare('SELECT ROLS_VISUALITZAR FROM apartats WHERE URL = ? LIMIT 2');
    $stmt->bind_param('s', $aclRoute);
    try {
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows !== 1) {
            throw new RuntimeException('Política de visualització absent o ambigua', 503);
        }
        $stmt->bind_result($aclView);
        if (!$stmt->fetch() || !is_string($aclView)) {
            throw new RuntimeException('Política de visualització absent o ambigua', 503);
        }
    } finally {
        $stmt->close();
    }
    // Only SUPERADMIN on this particular apartats row may view this page.
    if (!IntranetAccessManagerPolicy::hasProtectedRead($aclView, $superadminRoleId)) {
        error_log('INTRA_ACCESS_MANAGER_PROTECTED_ACL_DENIED');
        accessManagerError(403);
    }
    $authStage = 'ROLE_CATALOG';
    $allowedLabels = [];
    $roleQuery = $db->query('SELECT ID, ROL FROM rols ORDER BY ID');
    while ($row = $roleQuery->fetch_assoc()) {
        $roleId = (string)$row['ID'];
        $roleName = strtoupper(trim((string)$row['ROL']));
        if ((int)$row['ID'] > 0
            && (int)$row['ID'] !== $superadminRoleId
            && $roleName !== IntranetAccessManagerPolicy::ROLE) {
            $allowedLabels[$roleId] = (string)$row['ROL'];
        }
    }
    if ($allowedLabels === []) {
        throw new RuntimeException('No assignable roles found');
    }
    $allowed = array_map('strval', array_keys($allowedLabels));
} catch (Throwable $exception) {
    // Translate only known static exception messages. Never log raw SQL,
    // credentials, database UUIDs or arbitrary third-party exception messages.
    $knownCauses = [
        'Apartat SUPERADMIN absent o duplicat' => 'PROTECTED_ROUTE_NOT_UNIQUE',
        'Ruta SUPERADMIN no vàlida' => 'PROTECTED_ROUTE_INVALID',
        'Role mapping unavailable' => 'SUPERADMIN_MAPPING_NOT_UNIQUE',
        'No assignable roles found' => 'ROLE_CATALOG_EMPTY',
        'Destinació BD no verificada' => 'DATABASE_IDENTITY_NOT_VERIFIED',
        'Configuració privada no disponible' => 'PRIVATE_SCOPE_UNAVAILABLE',
        'Connexió d’escriptura no configurada' => 'WRITER_NOT_CONFIGURED',
        'Connexió de consulta no disponible' => 'READER_UNAVAILABLE',
        'Política de visualització absent o ambigua' => 'VIEW_ACL_NOT_UNIQUE',
        'No tens permisos per consultar factures' => 'VIEW_ACL_DENIED',
    ];
    $reason = $knownCauses[$exception->getMessage()] ?? 'UNCLASSIFIED';
    error_log('INTRA_ACCESS_MANAGER_AUTH_FAILED stage=' . $authStage
        . ' reason=' . $reason . ' class=' . get_class($exception));
    $status = (int)$exception->getCode();
    accessManagerError(in_array($status, [401, 403], true) ? $status : 503);
}
// This is an authenticated page: count activity after owner/role checks.
$_SESSION['dev_seen_at'] = time();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    if (($origin !== null && $origin !== 'https://intranet-dev.prisma.cat')
        || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192
        || strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]))
            !== 'application/x-www-form-urlencoded') {
        accessManagerError(403);
    }
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    accessManagerError(405);
}
if (!isset($_SESSION['csrf_access_manager'])
    || !is_string($_SESSION['csrf_access_manager'])
    || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['csrf_access_manager'])) {
    $_SESSION['csrf_access_manager'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_access_manager'];
$message = '';
$oneTimePassword = '';
$writeEnabled = accessManagerWriteEnabled() && accessManagerWriterSettings() !== null;
$passwordResetEnabled = $writeEnabled
    && getenv('INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED') === '1';
$users = [];
$apartats = [];
$mutationStage = 'READ';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $mutationStage = 'INPUT';
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            accessManagerError(403);
        }
        if (!$writeEnabled) {
            error_log('INTRA_ACCESS_MANAGER_WRITE_DISABLED');
            accessManagerError(403);
        }
        $action = $_POST['action'] ?? null;
        if (!is_string($action) || !in_array($action,
            ['roles','reset_password','apartat_permissions'], true)) {
            accessManagerError(403);
        }
        $mutationStage = 'TRANSACTION';
        $db->begin_transaction();
        try {
            $beforeValue = null;
            $afterValue = null;
            if ($action === 'apartat_permissions') {
                $roleId = $_POST['role_id'] ?? null;
                $apartatRaw = $_POST['apartat_id'] ?? null;
                if (!is_string($roleId) || !array_key_exists($roleId, $allowedLabels)
                    || !is_string($apartatRaw)
                    || preg_match('/^[1-9][0-9]{0,9}$/D', $apartatRaw) !== 1) {
                    throw new InvalidArgumentException('Rol o apartat incorrecte');
                }
                $apartatId = (int) $apartatRaw;
                foreach (['allow_read','allow_edit','allow_send'] as $flag) {
                    if (isset($_POST[$flag]) && $_POST[$flag] !== '1') {
                        throw new InvalidArgumentException('Permís incorrecte');
                    }
                }
                $stmt = $db->prepare('SELECT URL, ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG '
                    . 'FROM apartats WHERE ID = ? FOR UPDATE');
                $stmt->bind_param('i', $apartatId);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) {
                    throw new RuntimeException('Apartat no trobat');
                }
                $stmt->bind_result($apartatUrl, $aclView, $aclEdit, $aclSend);
                if (!$stmt->fetch()) {
                    throw new RuntimeException('Apartat no disponible');
                }
                $stmt->close();
                // Never grant the protected page to ADMIN or another role.
                if (IntranetAccessManagerRoute::isProtected(strtolower(trim((string) $apartatUrl)))) {
                    throw new RuntimeException('Apartat de sistema protegit');
                }
                $updatedView = IntranetAccessManagerPolicy::setAclRole(
                    (string)$aclView, $roleId, isset($_POST['allow_read']));
                $updatedEdit = IntranetAccessManagerPolicy::setAclRole(
                    (string)$aclEdit, $roleId, isset($_POST['allow_edit']));
                $updatedSend = IntranetAccessManagerPolicy::setAclRole(
                    (string)$aclSend, $roleId, isset($_POST['allow_send']));
                $stmt = $db->prepare('UPDATE apartats SET ROLS_VISUALITZAR = ?, '
                    . 'ROLS_EDITAR = ?, ROLS_ENVIAR_MSG = ? WHERE ID = ?');
                $stmt->bind_param('sssi', $updatedView, $updatedEdit, $updatedSend, $apartatId);
                $stmt->execute();
                $stmt->close();
                $target = 'apartat:' . $apartatId . ':rol:' . $roleId;
                $beforeValue = json_encode([
                    'view' => (string)$aclView, 'edit' => (string)$aclEdit,
                    'send' => (string)$aclSend
                ], JSON_THROW_ON_ERROR);
                $afterValue = json_encode([
                    'view' => $updatedView, 'edit' => $updatedEdit, 'send' => $updatedSend
                ], JSON_THROW_ON_ERROR);
                $detail = 'APARTAT_ACL_UPDATED';
                $message = 'Permisos de l’apartat actualitzats.';
            } else {
                $target = $_POST['target'] ?? null;
                if (!is_string($target) || $target === ''
                    || strlen($target) > 100
                    || preg_match('//u', $target) !== 1
                    || preg_match('/[[:cntrl:]]/u', $target) === 1
                    || IntranetAccessManagerPolicy::protectedAccount($target)) {
                    throw new InvalidArgumentException('Compte no autoritzat');
                }
                $stmt = $db->prepare('SELECT USUARI, ROLS FROM usuaris WHERE USUARI = ? FOR UPDATE');
                $stmt->bind_param('s', $target);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) {
                    throw new RuntimeException('Usuari no únic o inexistent');
                }
                $stmt->bind_result($dbTarget, $existing);
                if (!$stmt->fetch()) {
                    throw new RuntimeException('Usuari no trobat');
                }
                $stmt->close();
                if (IntranetAccessManagerPolicy::protectedAccount((string)$dbTarget)
                    || in_array((string)$superadminRoleId, explode('|', (string)$existing), true)) {
                    throw new RuntimeException('Compte protegit o rol reservat');
                }
                if ($action === 'roles') {
                    $selected = $_POST['roles'] ?? [];
                    if (!is_array($selected)) {
                        throw new InvalidArgumentException('Selecció invàlida');
                    }
                    $requested = IntranetAccessManagerPolicy::checkedRoles($selected, $allowed);
                    $current = array_values(array_filter(array_map('trim', explode('|', (string)$existing)),
                        static fn(string $role): bool => $role !== ''));
                    $preserved = array_values(array_filter($current,
                        static fn(string $role): bool => !in_array($role, $allowed, true)
                    ));
                    // Preserve any role outside the configured allowlist.
                    $updated = implode('|', array_values(array_unique(array_merge($preserved, $requested))));
                    if ($updated === '') {
                        throw new InvalidArgumentException('L’usuari ha de conservar almenys un rol');
                    }
                    if (strlen($updated) > 50) {
                        throw new InvalidArgumentException('Rols superen VARCHAR(50) de l’usuari');
                    }
                    $stmt = $db->prepare('UPDATE usuaris SET ROLS = ? WHERE USUARI = ?');
                    $stmt->bind_param('ss', $updated, $target);
                    $stmt->execute();
                    $stmt->close();
                    $beforeValue = (string)$existing;
                    $afterValue = $updated;
                    $detail = 'ROLES_UPDATED';
                    $message = 'Rols de l’usuari actualitzats.';
                } else {
                    if (!$passwordResetEnabled) {
                        throw new RuntimeException('Restabliment de contrasenya deshabilitat');
                    }
                    // Stored only using the already inspected legacy password container;
                    // separately gated until validated on the deployed login.
                    $oneTimePassword = bin2hex(random_bytes(16));
                    $encrypted = accessManagerLegacyPassword(
                        $oneTimePassword, accessManagerEncryptionKey());
                    $stmt = $db->prepare('UPDATE usuaris SET PASSWORD = ? WHERE USUARI = ?');
                    $stmt->bind_param('ss', $encrypted, $target);
                    $stmt->execute();
                    $stmt->close();
                    // Never put password plaintext or ciphertext in the audit log.
                    $detail = 'PASSWORD_RESET';
                    $message = 'Contrasenya nova generada. Copia-la ara; no es tornarà a mostrar.';
                }
            }
            $mutationStage = 'AUDIT';
            $stmt = $db->prepare('INSERT INTO access_manager_audit '
                . '(actor, target_user, action_code, before_value, after_value) '
                . 'VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('sssss', $actor, $target, $detail, $beforeValue, $afterValue);
            $stmt->execute();
            $stmt->close();
            $db->commit();
            $mutationStage = 'RELOAD';
            $_SESSION['csrf_access_manager'] = bin2hex(random_bytes(32));
            $csrf = $_SESSION['csrf_access_manager'];
        } catch (Throwable $exception) {
            $db->rollback();
            $oneTimePassword = '';
            throw $exception;
        }
    }
    $apartatQuery = $db->query('SELECT ID, NOM, URL, NIVELL, ROLS_VISUALITZAR, '
        . 'ROLS_EDITAR, ROLS_ENVIAR_MSG FROM apartats ORDER BY NIVELL, ORDRE, ID');
    while ($entry = $apartatQuery->fetch_assoc()) {
        if (!IntranetAccessManagerRoute::isProtected(strtolower(trim((string)$entry['URL'])))) {
            $apartats[] = $entry;
        }
    }
    $query = $db->query('SELECT USUARI, ROLS FROM usuaris ORDER BY USUARI');
    while ($row = $query->fetch_assoc()) {
        if (!IntranetAccessManagerPolicy::protectedAccount((string)$row['USUARI'])) {
            $users[] = $row;
        }
    }
    $db->close();
} catch (Throwable $exception) {
    error_log('INTRA_ACCESS_MANAGER_ACTION_FAILED stage=' . $mutationStage . ' class=' . get_class($exception));
    accessManagerError(503);
}
// All business and authorization checks above run before the first markup.
// Render the same authenticated DEV shell/sidebar used by other apartats.
if (!is_string($_SESSION['dev_csrf'] ?? null)
    || preg_match('/^[a-f0-9]{64}$/D', $_SESSION['dev_csrf']) !== 1) {
    accessManagerError(401);
}
$logoutField = '<input type="hidden" name="csrf" value="'
    . accessManagerEsc($_SESSION['dev_csrf']) . '">';

ob_start();
?>
<section id="gestionar-accessos" class="prisma-access-manager w-100">
  <div class="card card-blau mt-5 w-100">
    <div class="d-flex flex-column justify-content-center align-items-center w-100 text-center border-bottom card-header">
      <h2 id="manager-main-title" class="title font-weight-bold text-center py-3 mb-0 d-flex justify-content-center align-items-center">
        GESTIONAR ACCESSOS <i class="material-icons ms-2" aria-hidden="true">admin_panel_settings</i>
      </h2>
    </div>
    <div class="card-body px-2 px-md-4 py-3 w-100">
      <p class="manager-intro text-center mx-auto mb-3">
        Consulta els rols dels usuaris i els permisos de cada apartat.
        El rol <strong>SUPERADMIN</strong> és exclusiu dels comptes tècnics autoritzats.
      </p>
      <?php if (!$writeEnabled): ?>
        <p class="manager-state text-center mx-auto" role="status">
          <i class="material-icons" aria-hidden="true">visibility</i>
          <span><strong>Mode de consulta.</strong> Per desar cal habilitar les escriptures i configurar el compte SQL privat per a intra_dev.</span>
        </p>
      <?php endif; ?>
      <?php if ($message !== ''): ?>
        <p class="manager-state text-center mx-auto" role="status"><?= accessManagerEsc($message) ?></p>
      <?php endif; ?>
      <?php if ($oneTimePassword !== ''): ?>
        <p class="manager-state text-center mx-auto" role="status">
          <strong>Contrasenya nova (visible una única vegada):</strong>
          <code class="manager-credential"><?= accessManagerEsc($oneTimePassword) ?></code>
        </p>
      <?php endif; ?>

      <div class="apartat d-flex flex-column justify-content-center align-items-center w-100 my-2 manager-section">
        <h3 class="titol-apartat d-flex font-weight-bold justify-content-center mt-3 mb-3">ROLS D'USUARI</h3>
        <form method="post" action="/developer/gestionar-accessos/" autocomplete="off" class="w-100">
          <input type="hidden" name="csrf" value="<?= accessManagerEsc($csrf) ?>">
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="target">COMPTE DE LA INTRANET</label>
            <select id="target" name="target" class="form-control" required>
              <option value="">Selecciona un compte</option>
              <?php foreach ($users as $entry): ?>
                <option value="<?= accessManagerEsc((string)$entry['USUARI']) ?>"
                  data-roles="<?= accessManagerEsc((string)$entry['ROLS']) ?>"><?= accessManagerEsc((string)$entry['USUARI']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <h4 class="titol-apartat d-flex justify-content-center mt-4 mb-2">ROLS ASSIGNABLES</h4>
          <p class="manager-hint text-center mb-2">Selecciona un compte per consultar els rols. Els rols desmarcats només es retiraran quan es guardin els canvis. SUPERADMIN no es pot modificar aquí.</p>
          <div class="d-flex flex-wrap justify-content-center align-items-center w-100 my-2 manager-options" role="group" aria-label="Rols assignables">
            <?php foreach ($allowedLabels as $roleId => $roleName): ?>
              <label class="label lightBlue manager-option">
                <input type="checkbox" name="roles[]" value="<?= accessManagerEsc((string)$roleId) ?>">
                <span><?= accessManagerEsc($roleName) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 manager-actions">
            <button class="boto-blau px-4 py-2" name="action" value="roles" type="submit"
              <?= $writeEnabled ? '' : 'disabled' ?>>Desar rols</button>
            <?php if (!$writeEnabled): ?>
              <span class="manager-hint">Desament pendent de validar l'auditoria.</span>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <hr class="manager-divider" aria-hidden="true">
      <div class="apartat d-flex flex-column justify-content-center align-items-center w-100 my-2 manager-section">
        <h3 class="titol-apartat d-flex font-weight-bold justify-content-center mt-3 mb-3">PERMISOS DELS APARTATS</h3>
        <p class="manager-hint text-center mb-3">Selecciona un rol i un apartat. Els permisos de visualització, edició i enviament de missatges són independents i es conserven els altres rols.</p>
        <form method="post" action="/developer/gestionar-accessos/" autocomplete="off" class="w-100">
          <input type="hidden" name="csrf" value="<?= accessManagerEsc($csrf) ?>">
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="role_id">ROL</label>
            <select id="role_id" name="role_id" class="form-control" required>
              <option value="">Selecciona un rol</option>
              <?php foreach ($allowedLabels as $roleId => $roleName): ?>
                <option value="<?= accessManagerEsc((string)$roleId) ?>"><?= accessManagerEsc($roleName) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="apartat_id">APARTAT</label>
            <select id="apartat_id" name="apartat_id" class="form-control" required>
              <option value="">Selecciona un apartat</option>
              <?php foreach ($apartats as $entry): ?>
                <option value="<?= (int)$entry['ID'] ?>"
                  data-view="<?= accessManagerEsc((string)$entry['ROLS_VISUALITZAR']) ?>"
                  data-edit="<?= accessManagerEsc((string)$entry['ROLS_EDITAR']) ?>"
                  data-send="<?= accessManagerEsc((string)$entry['ROLS_ENVIAR_MSG']) ?>"><?= accessManagerEsc((string)$entry['NOM']) ?> (<?= accessManagerEsc((string)$entry['URL']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <h4 class="titol-apartat d-flex justify-content-center mt-4 mb-2">PERMISOS DEL ROL</h4>
          <div class="d-flex flex-wrap justify-content-center align-items-center w-100 my-2 manager-options" role="group" aria-label="Permisos sobre l'apartat">
            <label class="label lightBlue manager-option">
              <input type="checkbox" name="allow_read" id="allow_read" value="1">
              <span>Visualitzar</span>
            </label>
            <label class="label lightGreen manager-option">
              <input type="checkbox" name="allow_edit" id="allow_edit" value="1">
              <span>Editar</span>
            </label>
            <label class="label lightOrange manager-option">
              <input type="checkbox" name="allow_send" id="allow_send" value="1">
              <span>Enviar missatges</span>
            </label>
          </div>
          <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 manager-actions">
            <button class="boto-blau px-4 py-2" name="action" value="apartat_permissions" type="submit"
              <?= $writeEnabled ? '' : 'disabled' ?>>Desar permisos de l'apartat</button>
            <?php if (!$writeEnabled): ?>
              <span class="manager-hint">Mode de consulta: no es pot desar.</span>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <hr class="manager-divider" aria-hidden="true">
      <div class="apartat d-flex flex-column justify-content-center align-items-center w-100 my-2 manager-section">
        <h3 class="titol-apartat d-flex font-weight-bold justify-content-center mt-3 mb-3">CONTRASENYES</h3>
        <p class="manager-hint text-center mb-3">El restabliment de contrasenyes es manté desactivat fins a validar el procediment segur d'autenticació de DEV.</p>
        <form method="post" action="/developer/gestionar-accessos/" autocomplete="off" class="w-100">
          <input type="hidden" name="csrf" value="<?= accessManagerEsc($csrf) ?>">
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="reset_target">COMPTE</label>
            <select id="reset_target" name="target" class="form-control" required>
              <option value="">Selecciona un compte</option>
              <?php foreach ($users as $entry): ?>
                <option value="<?= accessManagerEsc((string)$entry['USUARI']) ?>"><?= accessManagerEsc((string)$entry['USUARI']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 manager-actions">
            <button class="boto-blau px-4 py-2" name="action" value="reset_password" type="submit"
              <?= $passwordResetEnabled ? '' : 'disabled' ?>>Generar contrasenya nova</button>
            <?php if (!$passwordResetEnabled): ?>
              <span class="manager-hint">Funcionalitat no activada.</span>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <p class="manager-footer text-center mt-4 mb-0">
        Accés restringit a SUPERADMIN. Les modificacions autoritzades quedaran registrades a l'auditoria.
      </p>
    </div>
  </div>
</section>
<?php
$accessManagerContent = ob_get_clean();
// Existing owner + live SUPERADMIN role + exact apartats ACL already checked.
require_once dirname(__DIR__) . '/IntranetDevPresence.php';
$accessManagerContent = IntranetDevPresence::renderPanel() . $accessManagerContent;
if (!is_string($accessManagerContent) || $accessManagerContent === '') {
    accessManagerError(503);
}

require_once dirname(__DIR__) . '/IntranetDevHome.php';
require_once dirname(__DIR__) . '/IntranetDevAccess.php';

$portalReader = new ConnexioIntranet();
try {
    $portalReader->connectarBD();
    $portalHtml = IntranetDevHome::render(
        $portalReader, $user, '', $logoutField, $accessManagerContent
    );
} catch (Throwable $error) {
    $reason = $error instanceof RuntimeException
        && $error->getMessage() === 'DEV_ACCESS_MANAGER_SHELL_FORBIDDEN'
        ? 'SHELL_MENU_PERMISSION_MISMATCH' : 'UNCLASSIFIED';
    error_log('INTRA_ACCESS_MANAGER_SHELL_FAILED reason=' . $reason
        . ' class=' . get_class($error));
    $status = (int)$error->getCode();
    accessManagerError(in_array($status, [401, 403], true) ? $status : 503);
} finally {
    try {
        $portalReader->desconectarBD();
    } catch (Throwable $ignored) {
        // No change to the already determined response.
    }
}
IntranetDevAccess::renderAccessManagerPortal($portalHtml);
