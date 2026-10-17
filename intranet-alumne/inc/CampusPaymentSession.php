<?php
declare(strict_types=1);

/** UC106: use current Moodle authentication, never serialized portal objects. */
final class CampusPaymentSession
{
    public static function open(): string
    {
        PrismaPayUrls::base(); // Unknown environments fail before loading credentials.
        $environment = getenv('SIF_ENV');
        $origin = getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
        // Runtime enforcement, not only the offline UC106 preflight: do not
        // bootstrap a production Moodle on a DEV/PRE/TEST payment channel or
        // a non-production Moodle on the production payment channel. There
        // is no approved independent campus host for each lower environment.
        if (!is_string($environment)
            || !in_array($environment, ['development', 'test', 'preproduction', 'production'], true)
            || !is_string($origin)
            || (($environment === 'production') !== ($origin === 'https://campus.prisma.cat'))) {
            throw new RuntimeException('CAMPUS_ORIGIN_UNAVAILABLE', 503);
        }
        // Validate the *whole* campus origin before executing the Moodle
        // bootstrap. This matches UC106's offline policy; credentials, ports,
        // paths, host aliases and malformed hostnames are not accepted.
        $parts = parse_url($origin);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
            || $origin !== 'https://' . $parts['host']
            || preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])$/D', $parts['host']) !== 1
            || str_contains($parts['host'], '..')) {
            throw new RuntimeException('CAMPUS_ORIGIN_UNAVAILABLE', 503);
        }
        $configured = getenv('PRISMA_CAMPUS_CONFIG_FILE');
        $path = is_string($configured) ? realpath($configured) : false;
        // The private Moodle bootstrap may be outside the public portal, never
        // a PHP file (or symlink target) inside /intranet-alumnes. The offline
        // UC106 preflight checks this too, but is not a runtime authorization.
        $portalRoot = realpath(dirname(__DIR__));
        if ($path === false || !str_starts_with($path, '/') || !is_file($path)
            || !is_readable($path) || $portalRoot === false
            || $path === $portalRoot || str_starts_with($path, $portalRoot . '/')) {
            throw new RuntimeException('CAMPUS_CONFIGURATION_UNAVAILABLE', 503);
        }
        global $USER, $CFG;
        $level = ob_get_level();
        ob_start();
        try {
            require_once $path;
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        // A Moodle bootstrap must not silently switch either boundary after
        // the environment/origin were vetted before loading its config.
        if (getenv('SIF_ENV') !== $environment
            || getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN') !== $origin) {
            throw new RuntimeException('CAMPUS_ORIGIN_UNAVAILABLE', 503);
        }
        if (($CFG->wwwroot ?? null) !== $origin
            || ($_SERVER['HTTP_HOST'] ?? '') !== $parts['host']) {
            throw new RuntimeException('CAMPUS_ORIGIN_UNAVAILABLE', 503);
        }
        return self::identity(
            function_exists('isloggedin') && isloggedin(),
            !function_exists('isguestuser') || isguestuser(),
            $USER ?? null
        );
    }

    /**
     * Read the stable Moodle account ID from the live authenticated session.
     * NEVER infer WEB.USUARI, a DNI, or an enrollment ID from this number.
     * @return array{origin:string,user_id:string,username:string}
     */
    public static function principal(): array
    {
        $username = self::open();
        global $USER, $CFG;
        $raw = is_object($USER ?? null) ? ($USER->id ?? null) : null;
        $id = (is_int($raw) || is_string($raw)) ? (string) $raw : '';
        if (preg_match('/^[1-9][0-9]*$/D', $id) !== 1
            || (string) (int) $id !== $id
            || !is_object($CFG ?? null) || !is_string($CFG->wwwroot ?? null)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return ['origin' => $CFG->wwwroot, 'user_id' => $id, 'username' => $username];
    }

    public static function identity(bool $loggedIn, bool $guest, mixed $user): string
    {
        $id = is_object($user) ? ($user->id ?? null) : null;
        $name = is_object($user) ? ($user->username ?? null) : null;
        if (!$loggedIn || $guest || (!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]*$/D', (string) $id) !== 1
            || !is_string($name) || $name === '' || strlen($name) > 100
            || trim($name) !== $name || preg_match('/[\x00-\x20\x7f]/', $name)
            || strtolower($name) === 'guest'
            || !empty($user->deleted) || !empty($user->suspended)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 401);
        }
        return $name;
    }
}
