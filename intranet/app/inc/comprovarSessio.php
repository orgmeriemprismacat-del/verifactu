<?php

// Prepared DEV/TEST session bootstrap for the explicitly gated read channel.
$configOk = false;
// Fixed, non-sensitive stage for callers; never include credentials or SQL.
$intraSessionStage = 'SESSION_START';
$intraSessionFailureStatus = 503;
$intraSessionError = null;
$connexioWeb = null;
$connexioIntra = null;

try {
    // DEV uses the exact home identity, cookie and storage; other hosts retain
    // their existing reviewed authentication and environment gates.
    $intraSessionDevIdentity = null;
    if (in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)) {
        require_once dirname(__DIR__) . '/IntranetDevAccess.php';
        $intraSessionDevIdentity = IntranetDevAccess::prepareBrowserSession($intraSessionStage, $intraSessionFailureStatus);
        if ($intraSessionDevIdentity === null) return;
    } elseif (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        if (!session_start()) return;
    }

    $intraSessionStage = 'SESSION_DEPENDENCIES';
    $intraSessionFailureStatus = 503;
    $intraSessionAppRoot = dirname(__DIR__);
    if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
        require_once $intraSessionAppRoot . '/IntranetRbacAuthorization.php';
        IntranetRbacAuthorization::assertLabMode();
    }
    foreach (['ConnexioIntranet.php', 'ConnexioWeb.php', 'Text.php', 'Usuari.php'] as $dependency) {
        $file = $intraSessionAppRoot . '/' . $dependency;
        if (!is_file($file)) {
            return;
        }
        require_once $file;
    }

    $intraSessionStage = 'SESSION_PRINCIPAL';
    $intraSessionFailureStatus = 401;
    $sessionValue = $_SESSION['usuari'] ?? null;
    if (is_string($sessionValue) && strlen($sessionValue) <= 65536) {
        $sessionUser = @unserialize($sessionValue, [
            'allowed_classes' => [Usuari::class, Text::class],
            'max_depth' => 64,
        ]);
    } else {
        $sessionUser = $sessionValue;
    }
    if (!$sessionUser instanceof Usuari || !method_exists($sessionUser, 'replaceRols')) {
        return;
    }

    $usernameValue = $sessionUser->getUsuari();
    $passwordValue = $sessionUser->getHashPass();
    if (!$usernameValue instanceof Text || !$passwordValue instanceof Text) {
        return;
    }
    $username = trim((string) $usernameValue->get());
    $sessionCredential = (string) $passwordValue->get();
    if ($username === '' || $sessionCredential === ''
        || ($intraSessionDevIdentity !== null && $username !== $intraSessionDevIdentity['username'])) {
        return;
    }

    $intraSessionFailureStatus = 503;
    $intraSessionStage = 'SESSION_WEB_CONNECTION';
    $connexioWeb = new ConnexioWeb();
    $connexioWeb->connectarBD();
    $intraSessionStage = 'SESSION_WEB_KEY_QUERY';
    $keyType = 'keyEncriptar';
    $query = $connexioWeb->prepare(
        'SELECT VALOR FROM params WHERE TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP '
        . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)'
    );
    $query->bind_param('s', $keyType);
    if ($query->execute() === false || $query->store_result() === false) {
        return;
    }
    $intraSessionStage = 'SESSION_WEB_KEY_CARDINALITY';
    if ($query->num_rows !== 1) {
        return;
    }
    $intraSessionStage = 'SESSION_WEB_KEY_VALUE';
    $query->bind_result($encryptionKey);
    if (!$query->fetch() || !is_string($encryptionKey) || $encryptionKey === '') {
        return;
    }
    $connexioWeb->closeStmt();
    $connexioWeb->desconectarBD();
    $connexioWeb = null;

    $intraSessionStage = 'SESSION_INTRA_CONNECTION';
    $connexioIntra = new ConnexioIntranet();
    $connexioIntra->connectarBD();
    $intraSessionStage = 'SESSION_INTRA_USER_QUERY';
    $query = $connexioIntra->prepare(
        'SELECT PASSWORD, ROLS, MENU_EXT, NOM, COGNOMS, DEPARTAMENT FROM usuaris WHERE USUARI = ?'
    );
    $query->bind_param('s', $username);
    if ($query->execute() === false || $query->store_result() === false) {
        return;
    }
    $intraSessionStage = 'SESSION_INTRA_USER_CARDINALITY';
    $intraSessionFailureStatus = 401;
    if ($query->num_rows !== 1) {
        return;
    }
    $intraSessionStage = 'SESSION_INTRA_USER_FETCH';
    $query->bind_result($storedCredential, $currentRoles, $menuExt, $currentName, $currentSurname, $currentDepartment);
    if (!$query->fetch()) {
        return;
    }

    // The inspected login stores this exact DB container in the session.
    // Bind it to the current row, including IV; credential rotation invalidates
    // the session. This does not migrate or certify the legacy cipher format.
    $intraSessionStage = 'SESSION_CREDENTIAL_MATCH';
    if (!is_string($storedCredential) || !hash_equals($storedCredential, $sessionCredential)) {
        return;
    }

    // Legacy container: IV (16 bytes) + 32-byte tag + AES-128-CBC ciphertext.
    // Historical writer signs ciphertext with HMAC-SHA256 keyed by keyEncriptar.
    // The legacy format does not authenticate the IV; security review remains required.
    $decryptLegacy = static function (mixed $encoded, string $key): ?string {
        if (!is_string($encoded) || $encoded === '') {
            return null;
        }
        $bytes = base64_decode($encoded, true);
        $ivLength = openssl_cipher_iv_length('AES-128-CBC');
        if ($bytes === false || $ivLength === false || strlen($bytes) <= $ivLength + 32) {
            return null;
        }
        $iv = substr($bytes, 0, $ivLength);
        $providedTag = substr($bytes, $ivLength, 32);
        $ciphertext = substr($bytes, $ivLength + 32);
        $expectedTag = hash_hmac('sha256', $ciphertext, $key, true);
        if (!hash_equals($expectedTag, $providedTag)) {
            return null;
        }
        $plaintext = openssl_decrypt($ciphertext, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return is_string($plaintext) && $plaintext !== '' ? $plaintext : null;
    };

    $intraSessionStage = 'SESSION_CREDENTIAL_INTEGRITY';
    $storedPlain = $decryptLegacy($storedCredential, $encryptionKey);
    $sessionPlain = $decryptLegacy($sessionCredential, $encryptionKey);
    if ($storedPlain === null || $sessionPlain === null || !hash_equals($storedPlain, $sessionPlain)) {
        return;
    }

    $intraSessionStage = 'SESSION_ROLES_REFRESH';
    $intraSessionFailureStatus = 503;
    // Only update the serialized user after the credentials and current DB row match.
    if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
        require_once $intraSessionAppRoot . '/IntranetRbacAuthorization.php';
        if (!$connexioIntra->connexio instanceof mysqli) return;
        $reader = new IntranetRbacAuthorization($connexioIntra->connexio);
        $currentRoles = implode('|', $reader->rolesForUsername($username));
    }
    $sessionUser->replaceRols(is_string($currentRoles) ? $currentRoles : '');
    $sessionUser->setMenuExt($menuExt);
    // The DEV login intentionally stores only the principal and credential.
    // Refresh signature metadata from the same verified account row; never
    // trust an old session profile or a display name supplied by the browser.
    $sessionUser->replaceProfile($currentName, $currentSurname, $currentDepartment);
    $_SESSION['usuari'] = serialize($sessionUser);
    if ($intraSessionDevIdentity !== null) $_SESSION['dev_seen_at'] = time();
    $configOk = true;
    $intraSessionStage = 'SESSION_OK';
    $intraSessionFailureStatus = 200;
} catch (Throwable $exception) {
    // Fail closed; never return a usable session after an exception.
    $configOk = false;
    $intraSessionError = $exception;
} finally {
    if ($connexioIntra !== null) {
        try { $connexioIntra->closeStmt(); } catch (Throwable $ignored) {}
        try { $connexioIntra->desconectarBD(); } catch (Throwable $ignored) {}
    }
    if ($connexioWeb !== null) {
        try { $connexioWeb->closeStmt(); } catch (Throwable $ignored) {}
        try { $connexioWeb->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
