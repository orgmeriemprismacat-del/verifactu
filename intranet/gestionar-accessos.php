<?php
declare(strict_types=1);

header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/IntranetAccessManagerPolicy.php';
require_once __DIR__ . '/SifAuthenticatedActor.php';

function accessManagerError(int $status): never {
    http_response_code($status);
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    exit('Accés no autoritzat o funcionalitat no disponible.');
}
function accessManagerEsc(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function accessManagerDb(): mysqli {
    $dsn = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_DSN') ?: '');
    $user = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_USER') ?: '');
    $pass = (string)(getenv('INTRANET_ACCESS_MANAGER_DB_PASSWORD') ?: '');
    if (!preg_match('/^mysql:host=([^;]+);port=([0-9]+);dbname=intra_dev;charset=utf8mb4$/D', $dsn, $matches)
        || $user === '' || (int)$matches[2] < 1 || (int)$matches[2] > 65535) {
        throw new RuntimeException('Connexió d’escriptura no configurada');
    }
    $db = new mysqli($matches[1], $user, $pass, 'intra_dev', (int)$matches[2]);
    $db->set_charset('utf8mb4');
    return $db;
}
function accessManagerEncryptionKey(): string {
    require_once __DIR__ . '/ConnexioWeb.php';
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

if (getenv('SIF_ENV') !== 'development'
    || getenv('INTRANET_ACCESS_MANAGER_ENABLED') !== '1') {
    accessManagerError(503);
}
require __DIR__ . '/inc/comprovarSessio.php';
if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE
    || !is_string($_SESSION['usuari'] ?? null)) {
    accessManagerError(401);
}
$user = @unserialize($_SESSION['usuari'], [
    'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64
]);
try {
    [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
} catch (Throwable) {
    accessManagerError(401);
}
if (!IntranetAccessManagerPolicy::isOwner($actor)) {
    accessManagerError(403);
}

// SUPERADMIN is stored as a numeric role ID in usuaris.ROLS.
try {
    $db = accessManagerDb();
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
    $allowedNames = IntranetAccessManagerPolicy::availableRoleNames();
    if ($allowedNames === []) {
        throw new RuntimeException('Role allowlist not configured');
    }
    $allowedLabels = [];
    $roleQuery = $db->query('SELECT ID, ROL FROM rols ORDER BY ID');
    while ($row = $roleQuery->fetch_assoc()) {
        $roleId = (string)$row['ID'];
        $roleName = strtoupper(trim((string)$row['ROL']));
        if ((int)$row['ID'] > 0
            && (int)$row['ID'] !== $superadminRoleId
            && in_array($roleName, $allowedNames, true)) {
            $allowedLabels[$roleId] = (string)$row['ROL'];
        }
    }
    if ($allowedLabels === []) {
        throw new RuntimeException('No assignable roles found');
    }
    $allowed = array_keys($allowedLabels);
} catch (Throwable $exception) {
    error_log('Intranet access manager role lookup failed: ' . get_class($exception));
    accessManagerError(503);
}
if (!isset($_SESSION['csrf_access_manager'])
    || !is_string($_SESSION['csrf_access_manager'])
    || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['csrf_access_manager'])) {
    $_SESSION['csrf_access_manager'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_access_manager'];
$message = '';
$oneTimePassword = '';
$users = [];
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            accessManagerError(403);
        }
        $target = $_POST['target'] ?? null;
        $action = $_POST['action'] ?? null;
        if (!is_string($target) || $target === '' || strlen($target) > 102
            || preg_match('/[\\x00-\\x1F\\x7F]/', $target) === 1
            || IntranetAccessManagerPolicy::protectedAccount($target)
            || !in_array($action, ['roles', 'reset_password'], true)) {
            accessManagerError(403);
        }
        $db->begin_transaction();
        try {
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
                $current = array_values(array_filter(array_map('trim', explode('|', (string)$existing))));
                $preserved = array_values(array_filter($current,
                    static fn(string $role): bool => !in_array($role, $allowed, true)
                ));
                // Never add privileged roles, and preserve unrelated existing roles.
                $updated = implode('|', array_values(array_unique(array_merge($preserved, $requested))));
                $stmt = $db->prepare('UPDATE usuaris SET ROLS = ? WHERE USUARI = ?');
                $stmt->bind_param('ss', $updated, $target);
                $stmt->execute();
                $stmt->close();
                $detail = 'ROLES_UPDATED';
                $message = 'Permisos actualitzats.';
            } else {
                // Generate rather than accept a chosen password. Display once only.
                $oneTimePassword = bin2hex(random_bytes(16));
                $encrypted = accessManagerLegacyPassword($oneTimePassword, accessManagerEncryptionKey());
                $stmt = $db->prepare('UPDATE usuaris SET PASSWORD = ? WHERE USUARI = ?');
                $stmt->bind_param('ss', $encrypted, $target);
                $stmt->execute();
                $stmt->close();
                $detail = 'PASSWORD_RESET';
                $message = 'Contrasenya nova generada. Copia-la ara; no es tornarà a mostrar.';
            }
            $stmt = $db->prepare('INSERT INTO access_manager_audit (actor, target_user, action_code) VALUES (?, ?, ?)');
            $stmt->bind_param('sss', $actor, $target, $detail);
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
$nonce = base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gestió d'accessos · PrisMa</title>
<style nonce="<?= accessManagerEsc($nonce) ?>">
body{font:16px/1.5 system-ui,sans-serif;background:#f5f7fb;color:#17263a;margin:0;padding:2rem}
main{max-width:900px;margin:auto;background:white;border-radius:16px;padding:2rem;box-shadow:0 2px 24px #13263a12}
h1{margin-top:0}fieldset{border:1px solid #d5deea;border-radius:10px;margin:1.1rem 0;padding:1rem}
label{display:inline-block;margin:.35rem .8rem .35rem 0}
select,input,button{font:inherit;padding:.6rem;border-radius:7px;border:1px solid #a6b3c5}
button{background:#174d83;color:white;border:0;cursor:pointer;margin:.4rem}
.notice{padding:.8rem;border-radius:8px;background:#edf4fc}
code{word-break:break-all}small{color:#516277}
</style></head><body><main>
<h1>Superadministració informàtica</h1>
<p>Rol tècnic exclusiu <strong>SUPERADMIN</strong>, diferent de l'administrador funcional (ADMIN). Permet gestionar usuaris i accessos, però no concedeix automàticament autoritzacions fiscals.</p>
<?php if ($message !== ''): ?><p class="notice" role="status"><?= accessManagerEsc($message) ?></p><?php endif; ?>
<?php if ($oneTimePassword !== ''): ?>
<p class="notice"><strong>Contrasenya nova (visible una única vegada):</strong> <code><?= accessManagerEsc($oneTimePassword) ?></code></p>
<?php endif; ?>
<form method="post" autocomplete="off">
<input type="hidden" name="csrf" value="<?= accessManagerEsc($csrf) ?>">
<fieldset><legend>Usuari</legend>
<label for="target">Compte</label>
<select id="target" name="target" required>
<option value="">Escull l'usuari</option>
<?php foreach ($users as $entry): ?>
<option value="<?= accessManagerEsc((string)$entry['USUARI']) ?>" data-roles="<?= accessManagerEsc((string)$entry['ROLS']) ?>"><?= accessManagerEsc((string)$entry['USUARI']) ?></option>
<?php endforeach; ?></select>
</fieldset>
<fieldset><legend>Permisos assignables</legend>
<p><small>Només rols inclosos expressament a INTRANET_ACCESS_MANAGER_ALLOWED_ROLES. Les altres autoritzacions existents es conserven.</small></p>
<?php foreach ($allowedLabels as $roleId => $roleName): ?>
<label><input type="checkbox" name="roles[]" value="<?= accessManagerEsc((string)$roleId) ?>"> <?= accessManagerEsc($roleName) ?></label>
<?php endforeach; ?>
<p><small>Selecciona els permisos del compte i prem «Desar permisos». Els permisos no seleccionats d'aquesta llista se'n retiraran.</small></p>
<button name="action" value="roles" type="submit">Desar permisos</button>
</fieldset>
<fieldset><legend>Restabliment de contrasenya</legend>
<p><small>Genera una contrasenya aleatòria per a l'usuari seleccionat. No caduca automàticament; el canvi obligatori al primer accés resta pendent. L'anterior deixarà de funcionar i les sessions antigues quedaran invalidades quan es revalidin.</small></p>
<button name="action" value="reset_password" type="submit">Generar contrasenya nova</button>
</fieldset>
</form>
<script nonce="<?= accessManagerEsc($nonce) ?>">
const target=document.getElementById("target");
const boxes=Array.from(document.querySelectorAll('input[name="roles[]"]'));
target.addEventListener("change",()=>{
 const option=target.selectedOptions[0];
 const current=new Set((option?.dataset.roles||"").split("|"));
 for(const box of boxes) box.checked=current.has(box.value);
});
</script>
<p><small>Accés restringit als dos comptes titulars. Cada modificació es registra a l'auditoria.</small></p>
</main></body></html>
