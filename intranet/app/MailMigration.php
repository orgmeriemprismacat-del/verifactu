<?php
/** Expired migration contingency. Permanent mail routing is owned by MailConfig.
 * Kept only for compatibility with any old include; never redirects or sends. */
class MailMigration {
    const ENABLED = false;
    public static function active() { return false; }
    public static function map($address) { return $address; }
    public static function requiresSmtpMigration($username) { return false; }
    public static function smtp($mailer, &$username, &$password, &$from, &$reply, &$to) {}
    public static function native($to, $subject, $body, $headers) {
        require_once __DIR__.'/MailConfig.php';
        return MailConfig::failure('transport temporal retirat; utilitza MailConfig');
    }
}
