<?php
declare(strict_types=1);

/** UC106: use current Moodle authentication, never serialized portal objects. */
final class CampusPaymentSession
{
    public static function open(): string
    {
        PrismaPayUrls::base(); // Unknown environments fail before loading credentials.
        $configured = getenv('PRISMA_CAMPUS_CONFIG_FILE');
        $path = is_string($configured) ? realpath($configured) : false;
        if ($path === false || !str_starts_with($path, '/') || !is_file($path)
            || !is_readable($path)) {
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
        $origin = getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
        $parts = is_string($origin) ? parse_url($origin) : false;
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '')
            || ($CFG->wwwroot ?? null) !== $origin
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
