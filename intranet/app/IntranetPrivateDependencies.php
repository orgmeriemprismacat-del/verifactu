<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetPrivateFilePaths.php';

/** Optional third-party libraries are loaded only when the corresponding operation is requested. */
final class IntranetPrivateDependencies
{
    private static function fail(string $code): never
    {
        error_log($code);
        throw new RuntimeException($code, 503);
    }

    private static function root(): string
    {
        $path = dirname(__DIR__) . '/private/vendor';
        $real = realpath($path);
        $public = realpath(dirname(__DIR__) . '/public');
        if ($real !== $path || !is_dir($path)
            || ($public !== false && str_starts_with($real, $public . DIRECTORY_SEPARATOR))) {
            self::fail('INTRA_PRIVATE_VENDOR_UNAVAILABLE');
        }
        return $real;
    }

    private static function resolve(array $autoloaders, array $classes, string $code): string
    {
        $root = self::root();
        foreach ($autoloaders as $loader) {
            $file = $root . '/' . $loader;
            $real = realpath($file);
            if ($real === false) continue;
            if ($real !== $file || !is_file($file) || !is_readable($file)) self::fail($code);
            try {
                require_once $file;
                foreach ($classes as $class) {
                    if (!class_exists($class)) continue;
                    $source = (new ReflectionClass($class))->getFileName();
                    if (is_string($source) && is_string($resolved = realpath($source))
                        && str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) return $class;
                }
            } catch (Throwable) { self::fail($code); }
        }
        self::fail($code);
    }

    /** Load the private PHPMailer source layout used by PAY/SIF. No Composer
     * command, shared domain path, public fallback or legacy vendor replacement.
     * A partial or unsafe installation must fail before any class is loaded. */
    private static function privateMailerSource(): ?string
    {
        $root = self::root();
        $classes = [
            'Exception.php' => 'PHPMailer\\PHPMailer\\Exception',
            'SMTP.php' => 'PHPMailer\\PHPMailer\\SMTP',
            'PHPMailer.php' => 'PHPMailer\\PHPMailer\\PHPMailer',
        ];
        foreach (['phpmailer/src', 'phpmailer/phpmailer/src'] as $relative) {
            $directory = $root . '/' . $relative;
            if (!file_exists($directory) && !is_link($directory)) continue;
            if (realpath($directory) !== $directory || !is_dir($directory)) {
                self::fail('INTRA_PHPMAILER_SOURCE_UNSAFE');
            }
            foreach ($classes as $filename => $class) {
                $file = $directory . '/' . $filename;
                if (!file_exists($file) && !is_link($file)) self::fail('INTRA_PHPMAILER_SOURCE_INCOMPLETE');
                if (realpath($file) !== $file || !is_file($file) || !is_readable($file)) {
                    self::fail('INTRA_PHPMAILER_SOURCE_UNSAFE');
                }
                if (class_exists($class, false)) {
                    $loaded = (new ReflectionClass($class))->getFileName();
                    if ($loaded === false || realpath($loaded) !== $file) self::fail('INTRA_PHPMAILER_SOURCE_CONFLICT');
                }
            }
            try {
                foreach ($classes as $filename => $class) {
                    if (!class_exists($class, false)) require_once $directory . '/' . $filename;
                    if (!class_exists($class, false)) throw new RuntimeException('PHPMailer source invalid');
                    $loaded = (new ReflectionClass($class))->getFileName();
                    if ($loaded === false || realpath($loaded) !== $directory . '/' . $filename)
                        throw new RuntimeException('PHPMailer class conflict');
                }
            } catch (Throwable) { self::fail('INTRA_PHPMAILER_SOURCE_LOAD_FAILED'); }
            return $classes['PHPMailer.php'];
        }
        return null;
    }

    public static function newMailer(): object
    {
        $class = self::privateMailerSource() ?? self::resolve(['autoload.php', 'PHPMailerAutoload.php'],
            ['PHPMailer\\PHPMailer\\PHPMailer', 'PHPMailer'], 'INTRA_PHPMAILER_UNAVAILABLE');
        try { return new $class(); }
        catch (Throwable) { self::fail('INTRA_PHPMAILER_INITIALIZATION_FAILED'); }
    }

    /** Same per-user OAuth credentials and calendar-readonly scope; never a shared/admin identity. */
    public static function googleCalendarClient(string $username): object
    {
        $class = self::resolve(['autoload.php', 'google-api-php-client/vendor/autoload.php'],
            ['Google\\Client', 'Google_Client'], 'INTRA_GOOGLE_CLIENT_UNAVAILABLE');
        try {
            $client = new $class();
            $client->setApplicationName('CalendarCursosNous');
            $client->setScopes('https://www.googleapis.com/auth/calendar.readonly');
            $client->setAuthConfig(IntranetPrivateFilePaths::googleClientConfig());
            $path = IntranetPrivateFilePaths::googleToken($username);
            if (!is_file($path) || !is_readable($path)) self::fail('INTRA_GOOGLE_TOKEN_MISSING');
            $json = @file_get_contents($path);
            if ($json === false) self::fail('INTRA_GOOGLE_TOKEN_UNREADABLE');
            $token = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($token) || !is_string($token['access_token'] ?? null) || $token['access_token'] === '') {
                self::fail('INTRA_GOOGLE_TOKEN_INVALID');
            }
            $client->setAccessToken($token);
            if ($client->isAccessTokenExpired()) {
                $refresh = $client->getRefreshToken();
                if (!is_string($refresh) || $refresh === '') self::fail('INTRA_GOOGLE_REAUTH_REQUIRED');
                $updated = $client->fetchAccessTokenWithRefreshToken($refresh);
                if (!is_array($updated) || isset($updated['error']) || !is_string($updated['access_token'] ?? null)
                    || $updated['access_token'] === '') self::fail('INTRA_GOOGLE_REFRESH_FAILED');
                $updated['refresh_token'] = $updated['refresh_token'] ?? $refresh;
                $client->setAccessToken($updated);
                // Replace atomically in private storage; never write a refresh token as the access token.
                $temporary = @tempnam(dirname($path), '.google-token-');
                if ($temporary === false) self::fail('INTRA_GOOGLE_TOKEN_WRITE_FAILED');
                try {
                    if (!@chmod($temporary, 0600)
                        || @file_put_contents($temporary, json_encode($updated, JSON_THROW_ON_ERROR), LOCK_EX) === false
                        || !@rename($temporary, $path)) self::fail('INTRA_GOOGLE_TOKEN_WRITE_FAILED');
                } finally { if (is_file($temporary)) @unlink($temporary); }
            }
            return $client;
        } catch (Throwable $error) {
            if ($error instanceof RuntimeException && $error->getCode() === 503
                && str_starts_with($error->getMessage(), 'INTRA_GOOGLE_')) throw $error;
            self::fail('INTRA_GOOGLE_AUTHENTICATION_FAILED');
        }
    }

    public static function newGoogleCalendar(object $client): object
    {
        $class = self::resolve(['autoload.php', 'google-api-php-client/vendor/autoload.php'],
            ['Google\\Service\\Calendar', 'Google_Service_Calendar'], 'INTRA_GOOGLE_CALENDAR_UNAVAILABLE');
        try { return new $class($client); }
        catch (Throwable) { self::fail('INTRA_GOOGLE_CALENDAR_INITIALIZATION_FAILED'); }
    }
}
