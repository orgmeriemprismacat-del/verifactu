<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetRuntimeEnvironment.php';

/** Configuració privada dels tres connectors legacy. Mai usar els comptes de lectura com a writers. */
final class IntranetLegacyDatabaseConfig
{
    private const PROFILES = [
        'WEB' => ['INTRA_LEGACY_WEB_DB', 'parametres-connexio-web.php'],
        'MOODLE' => ['INTRA_LEGACY_MOODLE_DB', 'parametres-connexio-moodle.php'],
        'MOODLE_OLD' => ['INTRA_LEGACY_MOODLE_OLD_DB', 'parametres-connexio-moodle-antic.php'],
    ];

    public static function read(string $profile, bool $studentCampusRead = false): array
    {
        if (!isset(self::PROFILES[$profile])) throw new InvalidArgumentException('INTRA_LEGACY_DB_PROFILE_INVALID');
        [$prefix, $filename] = self::PROFILES[$profile];
        IntranetRuntimeEnvironment::load();
        $settings = [];
        foreach (['HOST','NAME','USER','PASSWORD','PORT'] as $key) {
            $value = getenv($prefix . '_' . $key);
            if ($value !== false) $settings[strtolower($key)] = $value;
        }
        if ($settings === []) {
            // Only a completely absent environment group may use the private compatibility file.
            $settings = self::privateFile($filename);
        }
        foreach (['host','name','user','password'] as $key) {
            if (!isset($settings[$key]) || !is_string($settings[$key]) || trim($settings[$key]) === ''
                || preg_match('/[\x00-\x1F\x7F]/', $settings[$key]) !== 0) self::fail($prefix, 'INCOMPLETE');
        }
        $port = $settings['port'] ?? '3306';
        if ((!is_string($port) && !is_int($port)) || !ctype_digit((string)$port)
            || (int)$port < 1 || (int)$port > 65535
            || str_starts_with(strtolower($settings['host']), 'p:')) self::fail($prefix, 'INVALID');
        $settings['port'] = (int)$port;

        $mode = getenv('SIF_ENV');
        if ($studentCampusRead && ($profile!=='MOODLE' || $mode!=='development'))
            self::fail($prefix,'CAMPUS_READ_SCOPE');
        if ($profile === 'WEB') {
            $expected = match ($mode) {
                'development' => ['web_dev'], 'preproduction' => ['web_pre'], 'production' => ['gestio','web'],
                default => null,
            };
            $test = $mode === 'test' && in_array($settings['host'], ['127.0.0.1','localhost','::1'], true)
                && preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $settings['name']) === 1;
            if (($expected === null || !in_array($settings['name'], $expected, true)) && !$test) self::fail($prefix, 'ENVIRONMENT');
            if ($mode === 'production' && getenv('SIF_LEGACY_DB_DSN') !== false) {
                require_once __DIR__.'/IntranetIdentityEnvironment.php';
                if ($settings['name'] !== IntranetIdentityEnvironment::commercialWebSchema()) self::fail($prefix, 'ENVIRONMENT');
            }
            foreach (['SIF_LEGACY_DB','SIF_LEGACY_INTRANET_DB','SIF_LEGACY_HISTORY_DB','SIF_DB','WEB_DB'] as $other) {
                // DEV transitional hosting may expose only one account for web_dev.
                // Keep the schema binding above and all SIF credential guards intact.
                if ($mode === 'development' && $settings['name'] === 'web_dev'
                    && ($other === 'WEB_DB' || ($other === 'SIF_LEGACY_DB'
                        && self::sameDevWebDsn((string)getenv('SIF_LEGACY_DB_DSN'),$settings)))) {
                    continue;
                }
                $user = getenv($other . '_USER'); $password = getenv($other . '_PASSWORD');
                if ((is_string($user) && $user !== '' && strcasecmp($user, $settings['user']) === 0)
                    || (is_string($password) && $password !== '' && hash_equals($password, $settings['password']))) {
                    @error_log('INTRA_LEGACY_DB_COLLISION profile='.$prefix.' other='.$other);
                    self::fail($prefix, 'CREDENTIALS_NOT_SEPARATE');
                }
            }
        } else {
            // Reuse the explicit environment binding of the current/old campus; no guesses from WEB.
            $campus = $profile === 'MOODLE' ? 'CURRENT' : 'OLD';
            $suffix = match ($mode) {
                'development' => 'DEV', 'preproduction' => 'PRE', 'production' => 'PROD', 'test' => 'TEST',
                default => null,
            };
            $expected = $suffix === null ? false : getenv('INTRA_MOODLE_' . $campus . '_' . $suffix . '_DATABASE');
            if (!is_string($expected) || $expected === '') self::fail($prefix,'CAMPUS_PIN_MISSING');
            if ($settings['name'] !== $expected) self::fail($prefix,'CAMPUS_PIN_MISMATCH');
            // Meriem confirmed that the intended current-campus schema and
            // the DEV pin are both dbmood. The exception is only for the
            // scoped, verified read-only student connection; never a writer
            // or old-campus/pre/prod fallback. Both explicit keys required.
            $currentCampusReadPin=$studentCampusRead && $expected==='dbmood'
                && getenv('INTRA_LEGACY_MOODLE_DB_NAME')==='dbmood';
            if (($mode === 'development' && !$currentCampusReadPin
                    && preg_match('/(?:^|_)dev(?:_|$)/i', $expected) !== 1)
                || ($mode === 'test' && (!in_array($settings['host'], ['127.0.0.1','localhost','::1'], true)
                    || preg_match('/(?:^|_)test(?:_|$)/i', $expected) !== 1))
                || $suffix===null) self::fail($prefix, 'ENVIRONMENT');
            $otherPrefix = $profile === 'MOODLE' ? 'INTRA_LEGACY_MOODLE_OLD_DB' : 'INTRA_LEGACY_MOODLE_DB';
            $otherName = getenv($otherPrefix . '_NAME'); $otherHost = getenv($otherPrefix . '_HOST');
            if ($otherName === $expected && $otherHost === $settings['host']) self::fail($prefix, 'CAMPUS_AMBIGUOUS');
        }
        return $settings;
    }

    private static function sameDevWebDsn(string $dsn,array $settings):bool
    {
        if (!str_starts_with($dsn,'mysql:')) return false;
        $parts=[];
        foreach(explode(';',substr($dsn,6)) as $part){
            if($part==='')continue;
            $pair=explode('=',$part,2);
            if(count($pair)!==2 || isset($parts[strtolower(trim($pair[0]))]))return false;
            $parts[strtolower(trim($pair[0]))]=trim($pair[1]);
        }
        return ($parts['dbname']??null)==='web_dev' && ($parts['host']??null)===$settings['host']
            && !isset($parts['unix_socket']) && (string)($parts['port']??'3306')===(string)$settings['port'];
    }

    private static function privateFile(string $filename): array
    {
        $root = dirname(__DIR__);
        $file = $root . '/private/config/' . $filename;
        $real = realpath($file);
        $public = realpath($root . '/public');
        $document = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $document = is_string($document) && $document !== '' ? realpath($document) : false;
        if ($real !== $file || !is_file($file) || !is_readable($file) || is_link($file)
            || ($public !== false && str_starts_with($real, $public . DIRECTORY_SEPARATOR))
            || ($document !== false && str_starts_with($real, rtrim($document, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('INTRA_LEGACY_DB_PRIVATE_CONFIG_UNAVAILABLE', 503);
        }
        // Isolated scope; do not emit secrets or use a file selected by HTTP.
        $level = ob_get_level();
        ob_start();
        try {
            $servidor = $bbdd = $usuari = $pw = $port = null;
            require $file;
            return ['host'=>$servidor, 'name'=>$bbdd, 'user'=>$usuari, 'password'=>$pw, 'port'=>$port ?? '3306'];
        } catch (Throwable) {
            throw new RuntimeException('INTRA_LEGACY_DB_PRIVATE_CONFIG_INVALID', 503);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
    }

    private static function fail(string $prefix, string $reason): never
    {
        // Constant identifiers only; never credentials, host, schema, SQL or stack.
        @error_log('INTRA_LEGACY_DB_' . $reason . ' profile=' . $prefix);
        throw new RuntimeException('INTRA_LEGACY_DB_' . $reason, 503);
    }
}
