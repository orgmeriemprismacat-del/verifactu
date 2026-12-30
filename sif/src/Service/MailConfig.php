<?php
declare(strict_types=1);

namespace Prisma\Mail;

/**
 * PrisMa corporate SMTP policy (same contract as INTRANET MailConfig).
 * Deployed locally on each host: no dependencies on another application's
 * filesystem, no feature switches, no fallback account and no delivery.
 */
// PAY may load its mirror and native service in one request. The release
// parity test requires both copies to have exactly the same bytes.
if (!class_exists(MailConfig::class, false)) {
final class MailConfig
{
    public const WORKSPACE_HOST = 'smtp-relay.gmail.com';
    public const COMVIVE_HOST = 'formacio.prisma.cat';
    public const PORT = 587;

    public static function domain(string $address): string
    {
        $address = trim($address);
        if (!filter_var($address, FILTER_VALIDATE_EMAIL) || strlen($address) > 190) return '';
        return strtolower(substr(strrchr($address, '@'), 1));
    }

    /** Active WEB.params profile: email|password|display name. */
    public static function normalizeSmtpProfile(string $raw, ?string $expectedDomain = null): ?array
    {
        if (strlen($raw) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $raw)) return null;
        $parts = explode('|', $raw);
        if (count($parts) !== 3) return null;
        $user = trim($parts[0]);
        $name = trim($parts[2]);
        $domain = self::domain($user);
        if (!in_array($domain, ['prisma.cat', 'formacio.prisma.cat'], true)
            || ($expectedDomain !== null && $domain !== $expectedDomain)
            || $name === '' || strlen($name) > 255
            || ($domain === 'formacio.prisma.cat' && (trim($parts[1]) === '' || strlen($parts[1]) > 512))) return null;
        return [$user, $domain === 'prisma.cat' ? '' : $parts[1], $name];
    }

    public static function parameterProfile(string $raw, string $key): ?array
    {
        $domain = [
            'autentificacioInscripcioCopiaInscripcionsFormacio' => 'formacio.prisma.cat',
            'autentificacioInscripcio' => 'prisma.cat',
            'autentificacioSecretaria' => 'prisma.cat',
            'autentificacioPagament' => null,
        ];
        return array_key_exists($key, $domain) ? self::normalizeSmtpProfile($raw, $domain[$key]) : null;
    }

    public static function requireParameterProfile(string $raw, string $key): array
    {
        $profile = self::parameterProfile($raw, $key);
        if ($profile === null) throw new \RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
        return $profile;
    }

    /** Existing WEB prepared-statement connection; no new DB connection or writes. */
    public static function readWebProfile($connection, string $key): array
    {
        $stmt = $connection->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
            AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
        if (!$stmt) throw new \RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
        try {
            if (!$stmt->bind_param('s', $key) || !$stmt->execute() || !$stmt->store_result()
                || $stmt->num_rows !== 1 || !$stmt->bind_result($raw) || $stmt->fetch() !== true) {
                throw new \RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE');
            }
            return self::requireParameterProfile((string)$raw, $key);
        } finally { $connection->closeStmt(); }
    }

    /** Resolve transport from the original account and visible From. */
    public static function settings(string $username, string $password, string $from): array
    {
        $domain = self::domain($username);
        if (!in_array($domain, ['prisma.cat', 'formacio.prisma.cat'], true)
            || self::domain($from) !== $domain
            || ($domain === 'formacio.prisma.cat' && (trim($password) === '' || strlen($password) > 512
                || preg_match('/[\x00-\x1f\x7f]/', $password)))) {
            throw new \RuntimeException('SMTP_PROFILE_INVALID');
        }
        $workspace = $domain === 'prisma.cat';
        return [
            'host' => $workspace ? self::WORKSPACE_HOST : self::COMVIVE_HOST,
            'port' => self::PORT,
            'security' => 'tls',
            'smtp_auth' => !$workspace,
            'username' => $workspace ? '' : trim($username),
            'password' => $workspace ? '' : $password,
            'from_email' => trim($from),
        ];
    }

    /**
     * Explicit PAY settings keep their credential source. Corporate senders
     * use the same provider as the dated profile; other explicitly configured
     * providers retain their existing contract.
     */
    public static function corporateSettings(array $config): array
    {
        $from = trim((string)($config['from_email'] ?? ''));
        $domain = self::domain($from);
        if (!in_array($domain, ['prisma.cat', 'formacio.prisma.cat'], true)) return $config;
        if (trim((string)($config['host'] ?? '')) === '') throw new \RuntimeException('SMTP_PROFILE_INVALID');
        $username = trim((string)($config['username'] ?? ''));
        if ($domain === 'prisma.cat' && $username === '') $username = $from;
        return array_replace($config, self::settings($username, (string)($config['password'] ?? ''), $from));
    }

    /** Configure only: PHPMailer 5/6 compatible, no network side effect. */
    public static function applyTransport($mailer, array $settings, bool $devRedirect = false): void
    {
        $mailer->isSMTP();
        $mailer->Host = (string)$settings['host'];
        $mailer->Port = (int)($settings['port'] ?? self::PORT);
        $mailer->SMTPSecure = strtolower((string)($settings['security'] ?? 'tls'));
        $mailer->SMTPAuth = ($settings['smtp_auth'] ?? true) === true;
        $mailer->Username = (string)($settings['username'] ?? '');
        $mailer->Password = (string)($settings['password'] ?? '');
        $mailer->SMTPDebug = 0;
        if (property_exists($mailer, 'SMTPOptions')) {
            $mailer->SMTPOptions = ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]];
        }
        if ($mailer->Host === self::WORKSPACE_HOST) {
            $mailer->Helo = 'prisma.cat';
            $mailer->Sender = (string)$settings['from_email'];
        } elseif ($devRedirect && $mailer->SMTPAuth && self::domain($mailer->Username) !== '') {
            $mailer->Sender = $mailer->Username;
        }
    }

    public static function configure($mailer, string $username, string $password, string $from, string $devMode = ''): void
    {
        $settings = self::settings($username, $password, $from);
        if ($devMode === 'sink') {
            $settings = array_replace($settings, ['host' => '127.0.0.1', 'port' => 1025,
                'security' => '', 'smtp_auth' => false, 'username' => '', 'password' => '']);
        }
        self::applyTransport($mailer, $settings, $devMode === 'redirect');
    }
}

}
