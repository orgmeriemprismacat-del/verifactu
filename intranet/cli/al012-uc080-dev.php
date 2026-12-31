<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__).'/app/IntranetRuntimeEnvironment.php';

// DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01. Never derive approvals from the mirror.
const AL012_PINS = [
    'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB' => [
        'app/inc/comprovarSessio.php', '5852b3560787d877a6c6a3373c72fe26097bf46d',
        '1df68d071c4837a0b1082a666c3402937725b0fa4e125c831e72d2579c394e4e'],
    'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB' => [
        'app/SifInvoiceReadContext.php', '14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d',
        'f0b4c0e731daf0d0d145707089a9e00d33111671d662556219ad52500efedacd'],
];

function al012CheckMirror(string $root, bool $prepare): string
{
    $root = realpath($root) ?: throw new RuntimeException('MIRROR');
    $repo = dirname(__DIR__, 2);
    if ($root === $repo || str_starts_with($root, $repo.DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('PRIVATE_MIRROR_OUTSIDE_REPO_REQUIRED');
    }
    $ini = $root.'/private/config/runtime-secrets.ini';
    foreach ([$ini, ...array_map(fn($pin) => $root.'/'.$pin[0], AL012_PINS)] as $path) {
        if (!is_file($path) || realpath($path) !== str_replace('/', DIRECTORY_SEPARATOR, $path)) {
            throw new RuntimeException('MIRROR_FILE');
        }
    }
    $explicit = getenv('INTRA_RUNTIME_SECRETS_FILE');
    if ($explicit !== false && realpath($explicit) !== realpath($ini)) throw new RuntimeException('OTHER_INI');
    $required = ['SIF_ENV'=>'development', 'SIF_UC080_DOCUMENT_ENABLED'=>'1'];
    foreach ($required as $key => $expected) {
        $value = getenv($key);
        if ($value !== false && $value !== $expected) throw new RuntimeException('PROCESS_ENV');
    }
    foreach (AL012_PINS as $key => [$file, $blob, $digest]) {
        if (@hash_file('sha256', $root.'/'.$file) !== $digest) throw new RuntimeException('BYTES_'.$key);
        if (getenv($key) !== false && getenv($key) !== $blob) throw new RuntimeException('PROCESS_'.$key);
    }
    $raw = @file_get_contents($ini, false, null, 0, 65537);
    if (!is_string($raw) || strlen($raw)>65536) throw new RuntimeException('INI');
    $values = @parse_ini_string($raw, false, INI_SCANNER_RAW);
    if (!is_array($values) || array_diff_assoc($required, $values)) throw new RuntimeException('DEV_CHANNEL_REQUIRED');
    $candidate = $raw;
    foreach (AL012_PINS as $key => [, $blob]) {
        $pattern = '/^([ \t]*'.$key.'[ \t]*=[ \t]*)("?)[a-f0-9]{40}\2(?=[ \t]*(?:;[^\r\n]*)?\r?$)/m';
        $candidate = preg_replace_callback($pattern, fn($m) => $m[1].$m[2].$blob.$m[2], $candidate, -1, $count);
        if ($count !== 1) throw new RuntimeException('INVALID_'.$key);
        $values[$key] = $blob;
    }
    if (@parse_ini_string($candidate, false, INI_SCANNER_RAW) !== $values) throw new RuntimeException('INI_DIFF');
    if (!IntranetRuntimeEnvironment::load($ini) || @file_get_contents($ini) !== $raw) throw new RuntimeException('INI_CHANGED');
    if ($candidate === $raw) return 'PINS_OK';
    if (!$prepare) return 'PINS_PENDING';
    $out = $ini.'.al012-candidate.ini';
    $mask = umask(0077);
    try {
        $stream = @fopen($out, 'xb');
        if (!$stream) throw new RuntimeException('CANNOT_CREATE_CANDIDATE');
        try {
            if (DIRECTORY_SEPARATOR === "/" && (!@chmod($out, 0600) || (fileperms($out) & 0077) !== 0)) {
                fclose($stream);
                @unlink($out);
                throw new RuntimeException("PRIVATE_PERMISSIONS");
            }
            $ok = @fwrite($stream, $candidate) === strlen($candidate) && @fflush($stream);
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
        if (!$ok || @file_get_contents($out) !== $candidate) {
            @unlink($out);
            throw new RuntimeException('CANDIDATE_WRITE');
        }
    } finally {
        umask($mask);
    }
    return 'PRIVATE_CANDIDATE_CREATED';
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if ($argc !== 3 || !in_array($argv[1], ['--check','--prepare-dev'], true)) {
        fwrite(STDERR, "Usage: php al012-uc080-dev.php --check|--prepare-dev PRIVATE_DEV_MIRROR\n");
        exit(1);
    }
    try {
        $status = al012CheckMirror($argv[2], $argv[1] === '--prepare-dev');
        echo $status.PHP_EOL;
        exit($status === 'PINS_PENDING' ? 2 : 0);
    } catch (Throwable $e) {
        $reason = $e instanceof RuntimeException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'INVALID_MIRROR';
        fwrite(STDERR, 'BLOCKED '.$reason.PHP_EOL);
        exit(1);
    }
}
