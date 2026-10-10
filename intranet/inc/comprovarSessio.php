<?php

// Prepared intranet session bootstrap. No active UC-007 endpoint loads this file.
$configOk = false;
$connexioWeb = null;
$connexioIntra = null;

try {
    if (session_status() === PHP_SESSION_NONE && !session_start()) {
        return;
    }

    $root = dirname(__DIR__);
    foreach (['ConnexioIntranet.php', 'ConnexioWeb.php', 'Text.php', 'Usuari.php'] as $dependency) {
        $file = $root . '/' . $dependency;
        if (!is_file($file)) {
            return;
        }
        require_once $file;
    }

    $sessionValue = $_SESSION['usuari'] ?? null;
    if (is_string($sessionValue)) {
        $sessionUser = @unserialize($sessionValue, [
            'allowed_classes' => [Usuari::class, Text::class],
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
    if ($username === '' || $sessionCredential === '') {
        return;
    }

    $connexioWeb = new ConnexioWeb();
    $connexioWeb->connectarBD();
    $keyType = 'keyEncriptar';
    $query = $connexioWeb->prepare(
        'SELECT VALOR FROM params WHERE TIPUS = ? AND DATAI <= CURRENT_TIME '
        . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIME)'
    );
    $query->bind_param('s', $keyType);
    $query->execute();
    $query->store_result();
    if ($query->num_rows() !== 1) {
        return;
    }
    $query->bind_result($encryptionKey);
    if (!$query->fetch() || !is_string($encryptionKey) || $encryptionKey === '') {
        return;
    }
    $connexioWeb->closeStmt();
    $connexioWeb->desconectarBD();
    $connexioWeb = null;

    $connexioIntra = new ConnexioIntranet();
    $connexioIntra->connectarBD();
    $query = $connexioIntra->prepare(
        'SELECT PASSWORD, ROLS, MENU_EXT FROM usuaris WHERE USUARI = ?'
    );
    $query->bind_param('s', $username);
    $query->execute();
    $query->store_result();
    if ($query->num_rows() !== 1) {
        return;
    }
    $query->bind_result($storedCredential, $currentRoles, $menuExt);
    if (!$query->fetch()) {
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

    $storedPlain = $decryptLegacy($storedCredential, $encryptionKey);
    $sessionPlain = $decryptLegacy($sessionCredential, $encryptionKey);
    if ($storedPlain === null || $sessionPlain === null || !hash_equals($storedPlain, $sessionPlain)) {
        return;
    }

    // Only update the serialized user after the credentials and current DB row match.
    $sessionUser->replaceRols(is_string($currentRoles) ? $currentRoles : '');
    $sessionUser->setMenuExt($menuExt);
    $_SESSION['usuari'] = serialize($sessionUser);
    $configOk = true;
} catch (Throwable $exception) {
    // Fail closed; never return a usable session after an exception.
    $configOk = false;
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
