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
    http_response_code($status);
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    exit('Accés no autoritzat o funcionalitat no disponible.');
}
function accessManagerEsc(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function accessManagerDb(): mysqli {
    $db = null;
    try {
        if (getenv('INTRANET_ACCESS_MANAGER_WRITE_ENABLED') === '1') {
            // A dedicated writer with a verified target is required for mutations.
            $dsn = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_DSN') ?: '');
            $user = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_USER') ?: '');
            $pass = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_PASSWORD') ?: '');
            if (!preg_match('/^mysql:host=([^;]+);port=([0-9]+);dbname=intra_dev;charset=utf8mb4$/D', $dsn, $matches)
                || $user === '' || $pass === '' || (int)$matches[2] < 1 || (int)$matches[2] > 65535) {
                throw new RuntimeException('Connexió d’escriptura no configurada', 503);
            }
            $db = new mysqli($matches[1], $user, $pass, 'intra_dev', (int)$matches[2]);
            $db->set_charset('utf8mb4');
        } else {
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
        $scopePath = dirname(__DIR__, 2) . '/private/config/intra-dev-access.json';
        if (is_link($scopePath) || !is_file($scopePath)) {
            throw new RuntimeException('Configuració privada no disponible', 503);
        }
        $scope = json_decode((string) file_get_contents($scopePath), true, 32, JSON_THROW_ON_ERROR);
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
} catch (Throwable) { accessManagerError(503); }
if (getenv('SIF_ENV') !== 'development'
    || getenv('INTRANET_ACCESS_MANAGER_ENABLED') !== '1') {
    accessManagerError(503);
}
require dirname(__DIR__) . '/inc/comprovarSessio.php';
if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE
    || !is_string($_SESSION['usuari'] ?? null)
    || !isset($_SESSION['dev_seen_at']) || !is_int($_SESSION['dev_seen_at'])
    || $_SESSION['dev_seen_at'] > time()
    || time() - $_SESSION['dev_seen_at'] > 1800) {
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
    accessManagerError(403);
}

// SUPERADMIN is stored as a numeric role ID in usuaris.ROLS.
try {
    $db = accessManagerDb();
    // Authorize against the single actual ACL row during the route migration.
    // Never grant permission merely because a URL alias matches.
    $aclRoute = IntranetAccessManagerRoute::databaseUrl($db);
    require_once dirname(__DIR__) . '/LegacyInvoiceReadAuthorization.php';
    LegacyInvoiceReadAuthorization::assertCanView($user, $aclRoute);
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
        accessManagerError(403);
    }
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
    error_log('Intranet access manager authorization/role lookup failed: ' . get_class($exception));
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
$writeEnabled = getenv('INTRANET_ACCESS_MANAGER_WRITE_ENABLED') === '1';
$passwordResetEnabled = $writeEnabled
    && getenv('INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED') === '1';
$users = [];
$apartats = [];
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            accessManagerError(403);
        }
        if (!$writeEnabled) {
            accessManagerError(403);
        }
        $action = $_POST['action'] ?? null;
        if (!is_string($action) || !in_array($action,
            ['roles','reset_password','apartat_permissions'], true)) {
            accessManagerError(403);
        }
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
            $stmt = $db->prepare('INSERT INTO access_manager_audit '
                . '(actor, target_user, action_code, before_value, after_value) '
                . 'VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('sssss', $actor, $target, $detail, $beforeValue, $afterValue);
            $stmt->execute();
            $stmt->close();
            $db->commit();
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
    $query = $db->query('SELECT USUARI, ROLS FROM usuaris ORDER BY USUARI LIMIT 200');
    while ($row = $query->fetch_assoc()) {
        if (!IntranetAccessManagerPolicy::protectedAccount((string)$row['USUARI'])) {
            $users[] = $row;
        }
    }
    $db->close();
} catch (Throwable $exception) {
    error_log('Intranet access manager unavailable: ' . get_class($exception));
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
<div id="gestionar-accessos" class="prisma-access-manager">
  <section class="card card-blau" aria-labelledby="access-manager-title">
    <div class="card-header"><h2 id="access-manager-title">Gestió de rols d'usuari</h2></div>
    <div class="card-body">
      <p class="intro">Consulta i gestiona els rols de la intranet. El rol tècnic
        <strong>SUPERADMIN</strong> està reservat als comptes autoritzats i no concedeix
        permisos fiscals automàticament.</p>
      <?php if (!$writeEnabled): ?>
        <p class="notice" role="status"><strong>Mode de consulta.</strong>
          Pots revisar usuaris i permisos, però les modificacions estan desactivades.</p>
      <?php endif; ?>
      <?php if ($message !== ''): ?>
        <p class="notice" role="status"><?= accessManagerEsc($message) ?></p>
      <?php endif; ?>
      <?php if ($oneTimePassword !== ''): ?>
        <p class="notice" role="status"><strong>Contrasenya generada — visible una única vegada:</strong>
          <code class="credential-value"><?= accessManagerEsc($oneTimePassword) ?></code></p>
      <?php endif; ?>
      <form method="post" action="/developer/gestionar-accessos/" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= accessManagerEsc($csrf) ?>">
        <div class="field">
          <label class="field-label" for="target">Compte de la intranet</label>
          <select id="target" name="target" required>
            <option value="">Selecciona un compte</option>
            <?php foreach ($users as $entry): ?>
              <option value="<?= accessManagerEsc((string)$entry['USUARI']) ?>"
                data-roles="<?= accessManagerEsc((string)$entry['ROLS']) ?>"><?= accessManagerEsc((string)$entry['USUARI']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <h3 class="section-heading">Rols assignables</h3>
        <p class="field-hint">Selecciona un usuari per veure'n els rols. Els rols no marcats es retiraran només
          quan es desin els canvis. SUPERADMIN i les autoritzacions reservades continuen protegits.</p>
        <div class="permissions-grid" role="group" aria-label="Rols assignables">
          <?php foreach ($allowedLabels as $roleId => $roleName): ?>
            <label class="role-option">
              <input type="checkbox" name="roles[]" value="<?= accessManagerEsc((string)$roleId) ?>">
              <span><?= accessManagerEsc($roleName) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="action-row">
          <button class="save-button" name="action" value="roles" type="submit"
            <?= $writeEnabled ? '' : 'disabled' ?>>Desar rols</button>
          <?php if (!$writeEnabled): ?>
            <span class="readonly-hint">Desament desactivat fins a validar l'auditoria.</span>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </section>

  <section class="card card-blau" aria-labelledby="apartats-title">
    <div class="card-header"><h2 id="apartats-title">Permisos dels apartats</h2></div>
    <div class="card-body">
      <p class="section-kicker">Els permisos de visualització, edició i enviament de missatges
        es configuren per separat. El rol SUPERADMIN i aquest apartat no es poden editar aquí.</p>
      <form method="post" action="/developer/gestionar-accessos/" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= accessManagerEsc($csrf) ?>">
        <div class="form-row">
          <div class="field">
            <label class="field-label" for="role_id">Rol</label>
            <select id="role_id" name="role_id" required>
              <option value="">Selecciona un rol</option>
              <?php foreach ($allowedLabels as $roleId => $roleName): ?>
                <option value="<?= accessManagerEsc((string)$roleId) ?>"><?= accessManagerEsc($roleName) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="apartat_id">Apartat</label>
            <select id="apartat_id" name="apartat_id" required>
              <option value="">Selecciona un apartat</option>
              <?php foreach ($apartats as $entry): ?>
                <option value="<?= (int)$entry['ID'] ?>"
                  data-view="<?= accessManagerEsc((string)$entry['ROLS_VISUALITZAR']) ?>"
                  data-edit="<?= accessManagerEsc((string)$entry['ROLS_EDITAR']) ?>"
                  data-send="<?= accessManagerEsc((string)$entry['ROLS_ENVIAR_MSG']) ?>"><?= accessManagerEsc((string)$entry['NOM']) ?> (<?= accessManagerEsc((string)$entry['URL']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <h3 class="section-heading">Permisos del rol per a aquest apartat</h3>
        <div class="permission-options" role="group" aria-label="Permisos sobre l'apartat">
          <label class="permission-option">
            <input type="checkbox" name="allow_read" id="allow_read" value="1"> Visualitzar
          </label>
          <label class="permission-option">
            <input type="checkbox" name="allow_edit" id="allow_edit" value="1"> Editar
          </label>
          <label class="permission-option">
            <input type="checkbox" name="allow_send" id="allow_send" value="1"> Enviar missatges
          </label>
        </div>
        <p class="field-hint">Les caselles es carreguen del registre seleccionat. La resta de rols
          de l'apartat no s'alteren.</p>
        <div class="action-row">
          <button class="save-button" name="action" value="apartat_permissions" type="submit"
            <?= $writeEnabled ? '' : 'disabled' ?>>Desar permisos de l'apartat</button>
          <?php if (!$writeEnabled): ?>
            <span class="readonly-hint">Mode de consulta: cap modificació autoritzada.</span>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </section>

  <section class="card card-blau" aria-labelledby="password-title">
    <div class="card-header"><h2 id="password-title">Contrasenyes</h2></div>
    <div class="card-body">
      <p class="credential-note">El restabliment de contrasenyes està subjecte a una autorització
        independent i continua desactivat fins a validar el procés d'autenticació de DEV.
        Quan s'habiliti, les sessions amb la credencial anterior deixaran de ser vàlides.</p>
      <form method="post" action="/developer/gestionar-accessos/" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= accessManagerEsc($csrf) ?>">
        <div class="field">
          <label class="field-label" for="reset_target">Compte</label>
          <select id="reset_target" name="target" required>
            <option value="">Selecciona un compte</option>
            <?php foreach ($users as $entry): ?>
              <option value="<?= accessManagerEsc((string)$entry['USUARI']) ?>"><?= accessManagerEsc((string)$entry['USUARI']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="action-row">
          <button class="save-button" name="action" value="reset_password" type="submit"
            <?= $passwordResetEnabled ? '' : 'disabled' ?>>Generar contrasenya nova</button>
          <?php if (!$passwordResetEnabled): ?>
            <span class="readonly-hint">Funcionalitat no activada.</span>
          <?php endif; ?>
        </div>
      </form>
      <div class="subtle-divider" aria-hidden="true"></div>
      <p class="footnote">Accés limitat als comptes tècnics titulars. Quan el mode d'escriptura
        estigui habilitat, cada canvi de permisos quedarà registrat a l'auditoria.</p>
    </div>
  </section>
</div>
<?php
$accessManagerContent = ob_get_clean();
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
    error_log('Intranet access manager shared shell failed: ' . get_class($error));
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
