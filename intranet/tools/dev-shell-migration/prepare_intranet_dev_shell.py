#!/usr/bin/env python3
"""Prepare a physically separated, fail-closed INTRANET-DEV shell from public.zip.

OFFLINE / NO-GO: Produces a candidate and SHA proposals, never activates the
private config or deploys. Must be reconciled with complete repository tree.
"""
import argparse
import hashlib
import json
import re
import stat
import sys
import zipfile
from pathlib import Path
from datetime import datetime, timezone

PHP_PRIVATE = (
    'IntranetRbacAuthorization.php', 'IntranetRuntimeEnvironment.php',
    'InvoiceReadDatabaseConnection.php', 'ConnexioIntranet.php', 'ConnexioWeb.php',
    'IntranetDevEnvironmentCheck.php', 'IntranetIdentityEnvironment.php',
    'IntranetDevAccess.php', 'IntranetDevCredentialWriter.php', 'Text.php',
    'Usuari.php', 'IntranetDevHome.php', 'LegacyInvoiceReadAuthorization.php',
    'LegacyMenuRoleVisibility.php',
)
PHP_PUBLIC = ('index.php', 'preparar-acces-dev.php', 'comprovar-entorn-dev.php')
STATIC_LEGACY = ('intra-dev-access.css', 'intra-dev-shell.js')
PIN_RE = re.compile(r"\$expectedFiles = \[(.*?)\];", re.DOTALL)


def sha(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()


def expect_replace(source, before, after, name):
    n = source.count(before)
    if n != 1:
        raise RuntimeError(f'{name}: expected exactly one match, got {n}')
    return source.replace(before, after)


def relocated_pin(old):
    if old in PHP_PUBLIC:
        return 'public/' + old
    if old == 'intra-dev-access.css':
        return 'public/css/intra-dev-access.css'
    if old == 'intra-dev-shell.js':
        return 'public/js/intra-dev-shell.js'
    if old.startswith('assets/img/profiles/'):
        return 'private/media/' + old
    if old.startswith('assets/'):
        return 'public/' + old
    if old.startswith('inc/') or old in PHP_PRIVATE:
        return 'app/' + old
    raise RuntimeError(f'Unexpected historical pin {old}')


def safe_archive(z):
    seen = set()
    for info in z.infolist():
        name = info.filename
        if not name.startswith('public/') or '\\' in name or '\x00' in name:
            raise RuntimeError(f'Unsafe archive prefix: {name}')
        p = Path(name)
        if p.is_absolute() or '..' in p.parts or name in seen:
            raise RuntimeError(f'Unsafe/duplicate path: {name}')
        seen.add(name)
        if stat.S_ISLNK(info.external_attr >> 16):
            raise RuntimeError(f'Symlink in ZIP: {name}')
        if info.file_size > 20_000_000 and not name.endswith('/'):
            raise RuntimeError(f'Oversized member: {name}')


def migrate_access(path, pins):
    s = path.read_text(encoding='utf8')
    s = expect_replace(s,
        "$root = realpath(__DIR__);$document = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');",
        "$root = realpath(dirname(__DIR__));$document = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');",
        'access: docroot')
    s = expect_replace(s,
        "foreach ([$root, $document] as $public) {\n            if ($path === $public || str_starts_with($path, $public . '/')) throw new RuntimeException('DEV_ACCESS_CONFIGURATION_MUST_BE_PRIVATE');\n        }",
        "if ($document !== realpath($root . '/public')) throw new RuntimeException('DEV_ACCESS_DOCUMENTROOT_MISMATCH');\n"
        "        if ($path === $document || str_starts_with($path, $document . '/')) {\n"
        "            throw new RuntimeException('DEV_ACCESS_CONFIGURATION_MUST_BE_PRIVATE');\n        }",
        'access: private boundary')
    s = expect_replace(s, "'PRISMA_INTRA_DEV_ACCESS_V1'", "'PRISMA_INTRA_DEV_ACCESS_V2'", 'access: manifest contract')
    old_pin_match = PIN_RE.search(s)
    if not old_pin_match:
        raise RuntimeError('Unable to locate fixed pin list')
    expected_pins = re.findall(r"'([^']+)'", old_pin_match.group(1))
    if len(expected_pins) != 46 or len(set(expected_pins)) != len(expected_pins):
        raise RuntimeError('Unexpected original pin count')
    mapped = [relocated_pin(x) for x in expected_pins]
    # A strict new endpoint is also pinned. No private manifest is generated.
    mapped.extend(['public/foto-perfil.php', 'public/.htaccess'])
    if mapped != pins:
        raise RuntimeError('Historical and proposed pins have diverged')
    literal = ', '.join("'" + p + "'" for p in pins)
    s = s[:old_pin_match.start()] + '$expectedFiles = [' + literal + '];' + s[old_pin_match.end():]
    s = expect_replace(s,
        "$file = realpath(__DIR__ . '/' . $name);",
        "$file = realpath($root . '/' . $name);", 'access: file roots')
    s = expect_replace(s,
        "if ($name === 'preparar-acces-dev.php' && $file === false\n                && !file_exists(__DIR__ . '/' . $name) && !is_link(__DIR__ . '/' . $name)) continue;",
        "if ($name === 'public/preparar-acces-dev.php' && $file === false\n"
        "                && !file_exists($root . '/' . $name) && !is_link($root . '/' . $name)) continue;",
        'access: optional setup')
    s = expect_replace(s,
        "|| !str_starts_with($file, $root . '/') || !hash_equals($sha, (string) hash_file('sha256', $file))) {",
        "|| !str_starts_with($file, $root . '/') || !is_file($file)\n"
        "                || is_link($root . '/' . $name) || !hash_equals($sha, (string) hash_file('sha256', $file))) {",
        'access: strict hashes')
    s = expect_replace(s,
        "__DIR__ . '/intra-dev-access.css'",
        "dirname(__DIR__) . '/public/css/intra-dev-access.css'", 'access: css source')
    s = expect_replace(s,
        "href=\"/intra-dev-access.css?v=",
        "href=\"/css/intra-dev-access.css?v=", 'access: css url')
    s = expect_replace(s,
        "src=\"/intra-dev-shell.js\"",
        "src=\"/js/intra-dev-shell.js\"", 'access: js url')
    # Keep original host / TLS / CSRF / account/RBAC/DB constraints. Image
    # delivery uses the very same session bootstrap and a fixed set of hashes.
    avatar = r'''
    public static function serveAvatar(): never
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        try {
            if (!in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)) {
                self::fail('DEV_ACCESS_HOST_ONLY', 404);
            }
            if (!in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
                && (string) ($_SERVER['SERVER_PORT'] ?? '') !== '443') self::fail('DEV_ACCESS_HTTPS_REQUIRED', 426);
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                header('Allow: GET');self::fail('DEV_ACCESS_METHOD_NOT_ALLOWED', 405);
            }
            $scope = self::scope();
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            self::session();
            require_once __DIR__ . '/Text.php';
            require_once __DIR__ . '/Usuari.php';
            if (!isset($_SESSION['usuari']) || time() - (int) ($_SESSION['dev_seen_at'] ?? 0) > 1800) {
                self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            }
            $reader = self::intra($scope);
            $identityOk = false;
            try {
                $q = $reader->prepare('SELECT ID,USUARI FROM usuaris WHERE USUARI=?');
                $username = $scope['username'];
                $q->bind_param('s', $username);$q->execute();$q->store_result();
                if ($q->num_rows === 1) {
                    $q->bind_result($id, $actualUsername);$q->fetch();
                    $identityOk = (int) $id === $scope['account_id'] && $actualUsername === $username;
                }
            } finally { $reader->desconectarBD(); }
            if (!$identityOk) self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            $configOk = false;
            require __DIR__ . '/inc/comprovarSessio.php';
            if (!$configOk) self::fail('DEV_ACCESS_AUTH_REQUIRED', 401);
            $filename = $_GET['file'] ?? null;
            if (!is_string($filename) || !preg_match('/^[a-zA-Z0-9_-]+\\.(?:jpg|png)$/D', $filename)) {
                self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            }
            $name = 'private/media/assets/img/profiles/' . $filename;
            if (!array_key_exists($name, $scope['files'])) self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            $path = dirname(__DIR__) . '/' . $name;
            if (is_link($path) || !is_file($path) || filesize($path) > 2097152) {
                self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
            if (!in_array($mime, ['image/jpeg', 'image/png'], true)) self::fail('DEV_ACCESS_IMAGE_NOT_FOUND', 404);
            $_SESSION['dev_seen_at'] = time();
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($path));
            readfile($path);exit;
        } catch (Throwable $error) {
            self::fail('DEV_ACCESS_IMAGE_UNAVAILABLE', 503);
        }
    }
'''
    # Edit one discovered bug in the reviewed image path regex, already
    # correctly anchored but introduced here from a literal Python raw string.
    avatar = avatar.replace("[a-zA-Z0-9_-]+\\\\.", "[a-zA-Z0-9_-]+\\.")
    pos = s.rfind('\n}')
    if pos < 0:
        raise RuntimeError('Unable to append avatar method')
    s = s[:pos] + '\n' + avatar + s[pos:]
    path.write_text(s, encoding='utf8')
    return expected_pins


def migrate_check(path):
    s = path.read_text(encoding='utf8')
    before = "'comprovar-entorn-dev.php', 'IntranetDevEnvironmentCheck.php',\n        'IntranetRuntimeEnvironment.php', 'InvoiceReadDatabaseConnection.php',\n        'ConnexioIntranet.php', 'ConnexioWeb.php',\n        'IntranetIdentityEnvironment.php', 'IntranetRbacAuthorization.php',"
    after = "'public/comprovar-entorn-dev.php', 'app/IntranetDevEnvironmentCheck.php',\n        'app/IntranetRuntimeEnvironment.php', 'app/InvoiceReadDatabaseConnection.php',\n        'app/ConnexioIntranet.php', 'app/ConnexioWeb.php',\n        'app/IntranetIdentityEnvironment.php', 'app/IntranetRbacAuthorization.php',"
    s = expect_replace(s, before, after, 'check: expected path list')
    s = expect_replace(s,
        "$public = realpath(__DIR__);",
        "$public = realpath(dirname(__DIR__) . '/public');", 'check: public root')
    s = expect_replace(s,
        "'PRISMA_INTRA_DEV_CHECK_ACCESS_V1'",
        "'PRISMA_INTRA_DEV_CHECK_ACCESS_V2'", 'check: V2')
    s = expect_replace(s,
        "$path = realpath(__DIR__ . '/' . $file);",
        "$path = realpath(dirname(__DIR__) . '/' . $file);", 'check: file roots')
    s = expect_replace(s,
        "!str_starts_with($path, realpath(__DIR__) . '/')",
        "!str_starts_with($path, realpath(dirname(__DIR__)) . '/') || is_link(dirname(__DIR__) . '/' . $file)", 'check: confine')
    path.write_text(s, encoding='utf8')


def migrate_home(path):
    s = path.read_text(encoding='utf8')
    # The existing private file map is preserved as an exact allowlist.
    a = s.index('    private const PROFILE_IMAGES = [')
    b = s.index('    private const CALENDARS = [', a)
    block = s[a:b]
    block = block.replace("'assets/img/profiles/", "'")
    s = s[:a] + block + s[b:]
    s = expect_replace(s,
        "if ($local !== null && is_file(__DIR__ . '/' . $local) && !is_link(__DIR__ . '/' . $local)) {\n                $version = substr((string) hash_file('sha256', __DIR__ . '/' . $local), 0, 12);\n                return '<img class=\"' . $class . '\" src=\"/' . self::e($local) . '?v=' . $version . '\" alt=\"' . self::e('Fotografia de ' . $name) . '\" width=\"' . ($large ? '100' : '46') . '\" height=\"' . ($large ? '100' : '46') . '\">';\n            }",
        "if ($local !== null && is_file(dirname(__DIR__) . '/private/media/assets/img/profiles/' . $local)\n"
        "                && !is_link(dirname(__DIR__) . '/private/media/assets/img/profiles/' . $local)) {\n"
        "                return '<img class=\"' . $class . '\" src=\"/foto-perfil.php?file=' . rawurlencode($local)\n"
        "                    . '\" alt=\"' . self::e('Fotografia de ' . $name) . '\" width=\"'\n"
        "                    . ($large ? '100' : '46') . '\" height=\"' . ($large ? '100' : '46') . '\">';\n            }",
        'home: authenticated images')
    path.write_text(s, encoding='utf8')


def produce(input_zip: Path, output: Path):
    if output.exists():
        raise RuntimeError('Output already exists; never overwrite a staged package')
    output.mkdir(parents=True)
    with zipfile.ZipFile(input_zip) as z:
        safe_archive(z)
        entries = {x.filename for x in z.infolist() if not x.is_dir()}
        access_text = z.read('public/IntranetDevAccess.php').decode('utf8')
        match = PIN_RE.search(access_text)
        if match is None:
            raise RuntimeError('Original expectedFiles missing')
        old_pins = re.findall(r"'([^']+)'", match.group(1))
        expected = set('public/' + p for p in (*PHP_PRIVATE, *PHP_PUBLIC, *STATIC_LEGACY))
        expected.add('public/inc/comprovarSessio.php')
        expected.add('public/IntranetDevEnvironmentCheck.php')
        expected.update('public/' + p for p in old_pins if p.startswith('assets/'))
        absent = sorted(expected - entries)
        if absent:
            raise RuntimeError(f'Snapshot incomplete for DEV shell: {absent}')
        moved = []
        copied = []
        for source in sorted(expected):
            rel = source[len('public/'):]
            if rel == 'comprovar-entorn-dev.php': target = 'public/' + rel
            elif rel in PHP_PUBLIC: target = 'public/' + rel
            elif rel == 'intra-dev-access.css': target = 'public/css/intra-dev-access.css'
            elif rel == 'intra-dev-shell.js': target = 'public/js/intra-dev-shell.js'
            elif rel.startswith('assets/img/profiles/'):
                target = 'private/media/' + rel
            elif rel.startswith('assets/'): target = 'public/' + rel
            else: target = 'app/' + rel
            dest = output / target
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_bytes(z.read(source))
            moved.append((source, target))
            if target.startswith('private/media/'):
                copied.append(target)

    # Class source and credentials stay private and are never rewritten wholesale.
    pin_list = [relocated_pin(p) for p in old_pins] + ['public/foto-perfil.php', 'public/.htaccess']
    got = migrate_access(output / 'app/IntranetDevAccess.php', pin_list)
    if got != old_pins:
        raise RuntimeError('Pins mismatch')
    migrate_check(output / 'app/IntranetDevEnvironmentCheck.php')
    migrate_home(output / 'app/IntranetDevHome.php')
    # Existing private require stays adjacent after relocation.
    for name in ('index.php', 'preparar-acces-dev.php'):
        path = output / 'public' / name
        content = path.read_text(encoding='utf8')
        content = expect_replace(content, "__DIR__ . '/IntranetDevAccess.php'",
                    "dirname(__DIR__) . '/app/IntranetDevAccess.php'", 'bootstrap '+name)
        path.write_text(content, encoding='utf8')
    path = output / 'public/comprovar-entorn-dev.php'
    content = path.read_text(encoding='utf8')
    content = content.replace("__DIR__ . '/IntranetDevEnvironmentCheck.php'",
                              "dirname(__DIR__) . '/app/IntranetDevEnvironmentCheck.php'")
    path.write_text(content, encoding='utf8')
    (output / 'public/foto-perfil.php').write_text(
        "<?php\ndeclare(strict_types=1);\n"
        "require_once dirname(__DIR__) . '/app/IntranetDevAccess.php';\n"
        "IntranetDevAccess::serveAvatar();\n", encoding='utf8')
    (output / 'public/.htaccess').write_text(
        '# Candidate, NOT validated on hosting. DocumentRoot MUST be htdocs/public.\n'
        'Options -Indexes -MultiViews\n'
        'RewriteEngine On\n'
        'RewriteRule (^|/)\\.(?!well-known/acme-challenge/) - [R=404,END]\n'
        'RewriteRule ^(?:app|private|templates|config|database|tests)(?:/|$) - [R=404,END,NC]\n'
        'RewriteRule \\.(?:env|ini|log|sql|bak|backup|old|orig|save|swp|zip|gz|tar|7z|md|csv)(?:$|/) - [R=404,END,NC]\n',
        encoding='utf8')
    # Intentionally exclude BACKUPS, diagnostics, all .ini, and config secrets.
    hashes = {p: sha(output / p) for p in pin_list}
    proposal = {
        'format': 'PRISMA_INTRA_DEV_ACCESS_V2',
        'account_id': 17,
        'username': 'meriem_developer',
        'server_uuid': '<COPIAR_DE_MANIFEST_PRIVAT_VIGENT_I_VALIDAR>',
        'operator_sha256': '<COPIAR_DE_MANIFEST_PRIVAT_VIGENT_I_VALIDAR>',
        'setup_expires_at': '<COPIAR_DE_MANIFEST_PRIVAT_VIGENT_I_VALIDAR>',
        'files': hashes,
        'activation': 'NO_GO_PRIVATE_MANIFEST_MISSING'
    }
    (output / 'REVIEW').mkdir()
    (output / 'REVIEW/manifest-proposal-NO-ACTIVAR.json').write_text(
        json.dumps(proposal, indent=2, ensure_ascii=False) + '\n', encoding='utf8')
    (output / 'REVIEW/inventari-trasllat.json').write_text(json.dumps({
        'created_utc': datetime.now(timezone.utc).isoformat(),
        'source': input_zip.name, 'transfers': [{'source': a, 'dest': b} for a,b in moved],
        'private_photos_count': len(copied),
        'old_pins': len(old_pins), 'new_pins': len(pin_list),
        'exclude_from_documentroot': ['app', 'private', 'REVIEW'],
        'warning': 'DO NOT DEPLOY; partial archive; private manifest and full AJAX/tree absent'
    }, ensure_ascii=False, indent=2) + '\n', encoding='utf8')
    (output / 'REVIEW/NO_DESPLEGAR.txt').write_text(
        'NO DESPLEGAR. Aquesta es una maqueta verificable del shell DEV parcial.\n'
        'Falten la resta del repositori, el manifest privat vigent, validacio FTP i HTTP.\n'
        'Una substitucio de public/ amb aquest ZIP causaria un tall de servei.\n'
        'Les fotos es guarden nomes a private/media i es lliuren per foto-perfil.php amb sessio validada.\n'
        'El manifest proposal NO es operatiu, conte marcadors i NO s ha de copiar a private/config.\n', encoding='utf8')
    return len(moved), len(pin_list)


if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('input_zip', type=Path)
    ap.add_argument('output_dir', type=Path)
    a = ap.parse_args()
    try:
        count, pins = produce(a.input_zip, a.output_dir)
    except Exception as e:
        print('ERROR:', e, file=sys.stderr);sys.exit(2)
    print(f'PREPARED (NO-GO): {count} source files moved; {pins} V2 pinned destinations')